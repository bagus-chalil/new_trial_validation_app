<?php

namespace App\Services\ImRules;

use App\Models\FillingCheckRevisionSample;
use App\Models\ImOutcome;
use App\Models\ImSnapshot;
use App\Models\IpcBatch;
use App\Services\Vision\ExpDateCalculator;

/**
 * Trial Validation v2.0 Tahap 7c: PASS / FAIL / REVIEW per IM rule, computed from the batch's pinned
 * snapshot (never the live IM). Only two rules are automatic: filling weight and EXP = mixing + shelf
 * life; anything that cannot be compared safely is REVIEW. Advisory: nothing blocks the operator.
 */
class ImRuleEvaluator
{
    private const GRAM_UNITS = ['g', 'gr', 'gram', 'gm'];

    /** @return list<ImOutcome> */
    public function recompute(IpcBatch $batch): array
    {
        $snapshot = ImSnapshot::query()->where('ipc_batch_id', $batch->id)->first();
        if (! $snapshot) {
            return [];
        }
        $batch->loadMissing(['masterProduct', 'bulkCodes']);

        $results = [$this->weightRule($batch, $snapshot), $this->expRule($batch)];
        $saved = [];
        foreach ($results as $result) {
            $outcome = ImOutcome::query()->firstOrNew(['ipc_batch_id' => $batch->id, 'rule_key' => $result['rule_key']]);
            $outcome->fill($result + ['evaluated_at' => now()])->save();
            $saved[] = $outcome;
        }

        return $saved;
    }

    /** @return array<string, mixed> */
    private function weightRule(IpcBatch $batch, ImSnapshot $snapshot): array
    {
        $base = ['rule_key' => 'weight_filling', 'label' => 'Berat filling vs batas IM (A.3)'];
        $rows = collect($snapshot->payload['parameters'] ?? [])->where('section', 'weight')->values();

        $codes = collect([$batch->masterProduct?->fg_code, ...$batch->bulkCodes->pluck('bulk_code')->all()])
            ->filter()->map(fn ($c) => mb_strtoupper(trim((string) $c)))->all();
        $matched = $rows->filter(fn ($r) => in_array(mb_strtoupper(trim((string) ($r['code'] ?? ''))), $codes, true)
            || in_array(mb_strtoupper(trim((string) ($r['category'] ?? ''))), $codes, true))->values();
        $row = $matched->count() === 1 ? $matched->first() : ($rows->count() === 1 ? $rows->first() : null);

        if ($rows->isEmpty()) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => null, 'actual' => null, 'detail' => 'IM tidak memuat batas berat.'];
        }
        if (! $row) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => null, 'actual' => null, 'detail' => 'IM memuat beberapa batas berat dan tidak ada yang cocok dengan FG/bulk batch ini; cek manual.'];
        }
        if ($row['value_min'] === null || $row['value_max'] === null) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => null, 'actual' => null, 'detail' => 'Batas berat di IM tidak lengkap.'];
        }

        $min = (float) $row['value_min'];
        $max = (float) $row['value_max'];
        $expected = $this->num($min).' – '.$this->num($max).' '.($row['unit'] ?: 'g');
        if (! in_array(mb_strtolower(trim((string) $row['unit'])), self::GRAM_UNITS, true)) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => $expected, 'actual' => null, 'detail' => 'Satuan batas IM bukan gram; tidak dibandingkan otomatis.'];
        }

        $weights = FillingCheckRevisionSample::query()
            ->whereHas('revision.fillingCheck', fn ($q) => $q->where('ipc_batch_id', $batch->id))
            ->whereNotNull('weight_value')->pluck('weight_value')->map(fn ($w) => (float) $w);
        if ($weights->isEmpty()) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => $expected, 'actual' => null, 'detail' => 'Belum ada sampel berat Filling.'];
        }

        $outside = $weights->filter(fn ($w) => $w < $min || $w > $max)->count();
        $actual = $weights->count().' sampel, '.$this->num($weights->min()).' – '.$this->num($weights->max());

        return $base + [
            'outcome' => $outside > 0 ? ImOutcome::FAIL : ImOutcome::PASS,
            'expected' => $expected,
            'actual' => $actual,
            'detail' => $outside > 0 ? "{$outside} sampel di luar batas IM." : 'Semua sampel dalam batas IM.',
        ];
    }

    /** @return array<string, mixed> */
    private function expRule(IpcBatch $batch): array
    {
        $base = ['rule_key' => 'exp_formula', 'label' => 'EXP = Mixing Date + umur simpan'];
        $mixing = $batch->mixing_date?->format('Y-m-d');
        $exp = $batch->exp_date?->format('Y-m-d');
        if (! $mixing || ! $exp || ! $batch->shelf_life_months) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => null, 'actual' => $exp, 'detail' => 'Mixing Date, EXP Date atau umur simpan belum lengkap.'];
        }

        $expected = app(ExpDateCalculator::class)->expDateFromMixing($mixing, (int) $batch->shelf_life_months);
        if ($expected === null) {
            return $base + ['outcome' => ImOutcome::REVIEW, 'expected' => null, 'actual' => $exp, 'detail' => 'EXP tidak dapat dihitung dari data batch.'];
        }

        // The IM has no official shelf-life field, so this only checks the batch's own consistency.
        return $base + [
            'outcome' => $expected === $exp ? ImOutcome::PASS : ImOutcome::FAIL,
            'expected' => $expected,
            'actual' => $exp,
            'detail' => $expected === $exp ? 'EXP sesuai Mixing Date + umur simpan batch (IM belum memuat umur simpan resmi).' : 'EXP berbeda dari Mixing Date + umur simpan batch.',
        ];
    }

    private function num(float $value): string
    {
        return rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }
}
