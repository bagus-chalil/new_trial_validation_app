<?php

namespace App\Services\CentralMaster;

use App\Models\IpcBatch;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only view of the QA IM master (`vd_im_*`, owned by new_trial_validation_app,
 * v2.0 Tahap 6). Same read-only `machine_master` connection as the Master Line
 * and central FG sync; never writes. Joined to IPC only by business key (FG code
 * + IM number). Advisory in 7b: nothing here blocks the operator.
 */
class ImDirectory
{
    public const MATCH_EFFECTIVE = 'effective';

    public const MATCH_SUPERSEDED = 'superseded';

    /** Number exists in the master but its revision is not Effective/Superseded (Draft, Scheduled, ...). */
    public const MATCH_NOT_EFFECTIVE = 'not_effective';

    public const MATCH_UNKNOWN_NUMBER = 'unknown_number';

    public const MATCH_NO_MASTER = 'no_master';

    public const MATCH_UNAVAILABLE = 'unavailable';

    /** Nothing typed yet. */
    public const MATCH_EMPTY = 'empty';

    /** Weight-section parameters first: they are the limits operators care about at Startup. */
    private const KEY_SECTIONS = ['weight', 'coding'];

    public static function normalize(?string $number): string
    {
        return mb_strtoupper(trim((string) preg_replace('/\s+/', ' ', (string) $number)));
    }

    /**
     * @return array{
     *   available: bool,
     *   has_master: bool,
     *   effective: array{number: string, revision_no: int, effective_from: ?string, description: string, key_parameters: list<array{section: string, code: ?string, name: string, min: ?string, max: ?string, unit: ?string, specification: ?string}>}|null,
     *   known: array<string, array{status: string, revision_no: int}>
     * }
     */
    public static function forFg(?string $fgCode): array
    {
        $empty = ['available' => false, 'has_master' => false, 'effective' => null, 'known' => []];
        $fgCode = trim((string) $fgCode);
        if ($fgCode === '') {
            return $empty;
        }

        try {
            $connection = DB::connection((string) config('database.machine_master_connection', 'machine_master'));
            $schema = $connection->getSchemaBuilder();
            if (! $schema->hasTable('vd_im_masters') || ! $schema->hasTable('vd_im_revisions')) {
                return $empty;
            }

            return self::read($connection, $fgCode);
        } catch (Throwable) {
            return $empty;
        }
    }

    /**
     * Props for the Startup Check / Detail Batch IM card: the master info for the batch's FG
     * plus the match of the number saved on the Startup Check.
     *
     * @return array{info: array<string, mixed>, saved_status: string, fg_code: string}
     */
    public static function panelFor(IpcBatch $batch): array
    {
        $fgCode = (string) $batch->masterProduct?->fg_code;
        $info = self::forFg($fgCode);

        return [
            'info' => $info,
            'saved_status' => self::match($info, $batch->startupCheck?->im_document_number),
            'fg_code' => $fgCode,
        ];
    }

    /**
     * Compares what was typed / read by OCR with the master.
     *
     * @param  array<string, mixed>  $info  result of forFg()
     */
    public static function match(array $info, ?string $typed): string
    {
        $number = self::normalize($typed);
        if (! $info['available']) {
            return self::MATCH_UNAVAILABLE;
        }
        if (! $info['has_master']) {
            return self::MATCH_NO_MASTER;
        }
        if ($number === '') {
            return self::MATCH_EMPTY;
        }
        if (self::normalize($info['effective']['number'] ?? '') === $number) {
            return self::MATCH_EFFECTIVE;
        }

        $known = $info['known'][$number] ?? null;
        if ($known === null) {
            return self::MATCH_UNKNOWN_NUMBER;
        }

        return $known['status'] === 'Superseded' ? self::MATCH_SUPERSEDED : ($known['status'] === 'Effective' ? self::MATCH_EFFECTIVE : self::MATCH_NOT_EFFECTIVE);
    }

    /** @return array<string, mixed> */
    private static function read(Connection $connection, string $fgCode): array
    {
        $master = $connection->table('vd_im_masters')->whereRaw('UPPER(fg_code) = ?', [mb_strtoupper($fgCode)])->first(['id']);
        if (! $master) {
            return ['available' => true, 'has_master' => false, 'effective' => null, 'known' => []];
        }

        $revisions = $connection->table('vd_im_revisions')
            ->where('master_id', $master->id)
            ->orderBy('revision_no')
            ->get(['id', 'im_number', 'revision_no', 'status', 'effective_from', 'effective_at', 'description']);

        $known = [];
        $effective = null;
        foreach ($revisions as $revision) {
            $known[self::normalize($revision->im_number)] = ['status' => (string) $revision->status, 'revision_no' => (int) $revision->revision_no];
            // Same meaning as ImRevision::scopeEffective in Trial Validation: status = 'Effective'.
            if ($revision->status === 'Effective') {
                $effective = $revision;
            }
        }

        return [
            'available' => true,
            'has_master' => true,
            'effective' => $effective ? [
                'number' => (string) $effective->im_number,
                'revision_no' => (int) $effective->revision_no,
                'effective_from' => ($effective->effective_from ?? $effective->effective_at) !== null
                    ? substr((string) ($effective->effective_from ?? $effective->effective_at), 0, 10)
                    : null,
                'description' => (string) $effective->description,
                'key_parameters' => self::keyParameters($connection, (int) $effective->id),
            ] : null,
            'known' => $known,
        ];
    }

    /** @return list<array{section: string, code: ?string, name: string, min: ?string, max: ?string, unit: ?string, specification: ?string}> */
    private static function keyParameters(Connection $connection, int $revisionId): array
    {
        if (! $connection->getSchemaBuilder()->hasTable('vd_im_parameters')) {
            return [];
        }

        return $connection->table('vd_im_parameters')
            ->where('revision_id', $revisionId)
            ->whereIn('section', self::KEY_SECTIONS)
            ->orderBy('section')->orderBy('sort_order')->orderBy('id')
            ->limit(12)
            ->get(['section', 'code', 'name', 'value_min', 'value_max', 'unit', 'specification'])
            ->map(fn ($p) => [
                'section' => (string) $p->section,
                'code' => $p->code,
                'name' => (string) $p->name,
                'min' => self::trimNumber($p->value_min),
                'max' => self::trimNumber($p->value_max),
                'unit' => $p->unit,
                'specification' => $p->specification,
            ])
            ->all();
    }

    /**
     * The full Effective revision of an FG (header + every parameter), the source of a batch's IM snapshot.
     * null when there is no master / no Effective revision / the master cannot be read.
     *
     * @return array{revision_id: int, im_number: string, revision_no: int, effective_from: ?string, description: string, parameters: list<array<string, mixed>>}|null
     */
    public static function effectiveRevision(?string $fgCode): ?array
    {
        $fgCode = trim((string) $fgCode);
        if ($fgCode === '') {
            return null;
        }

        try {
            $connection = DB::connection((string) config('database.machine_master_connection', 'machine_master'));
            $schema = $connection->getSchemaBuilder();
            if (! $schema->hasTable('vd_im_masters') || ! $schema->hasTable('vd_im_revisions')) {
                return null;
            }

            $master = $connection->table('vd_im_masters')->whereRaw('UPPER(fg_code) = ?', [mb_strtoupper($fgCode)])->first(['id']);
            if (! $master) {
                return null;
            }
            $revision = $connection->table('vd_im_revisions')
                ->where('master_id', $master->id)->where('status', 'Effective')
                ->orderByDesc('revision_no')->first();
            if (! $revision) {
                return null;
            }

            $parameters = $schema->hasTable('vd_im_parameters')
                ? $connection->table('vd_im_parameters')->where('revision_id', $revision->id)
                    ->orderBy('section')->orderBy('sort_order')->orderBy('id')
                    ->get(['section', 'code', 'name', 'category', 'description', 'specification', 'frequency', 'value_min', 'value_max', 'unit'])
                    ->map(fn ($p) => (array) $p)->all()
                : [];

            return [
                'revision_id' => (int) $revision->id,
                'im_number' => (string) $revision->im_number,
                'revision_no' => (int) $revision->revision_no,
                'effective_from' => ($revision->effective_from ?? $revision->effective_at) !== null
                    ? substr((string) ($revision->effective_from ?? $revision->effective_at), 0, 10) : null,
                'description' => (string) $revision->description,
                'parameters' => $parameters,
            ];
        } catch (Throwable) {
            return null;
        }
    }

    /** 1330.000 -> 1330, 2.500 -> 2.5; integers without a decimal point are left alone. */
    private static function trimNumber(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $text = (string) $value;

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }
}
