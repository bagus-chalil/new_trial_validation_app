<?php

namespace App\Services\Validation;

use App\Models\MasterOption;
use App\Models\MdFinishedGood;
use App\Models\Tooling;
use App\Models\ValidationAssessment;
use App\Models\ValidationCase;
use App\Models\ValidationCaseLink;
use App\Services\Machines\TrialMachineChoices;
use App\Support\ValidationCaseType;
use Illuminate\Support\Facades\Schema;

/**
 * Pre-fills the trial form from a Case and its Assessment (Tahap 2: "create
 * Trial from Case"). Only values that still exist as active master options
 * are returned, so the form never starts with a value the server would
 * reject. Same idea as the Project-stage pre-fill of Fase 4.
 */
class CaseTrialPrefill
{
    /**
     * @return array{product_id: int|null, machine_used: array<int, string>, recommendation_line: string|null, validation_scope: array<int, string>, product_type: string|null, validation_category: string|null, risk_level: string|null, pm_ready_date: string|null, bulk_ready_date: string|null, bulk_ready_na: bool, bulk_code: string|null, bom: string|null, reason: string|null}
     */
    public function build(ValidationCase $case): array
    {
        $case->loadMissing('product');
        $assessment = ValidationAssessment::query()->whereNull('deleted_at')->where('case_id', $case->id)->first();

        $product = $case->product;
        $productId = $product && $product->is_active && $product->deleted_at === null ? $product->id : null;

        $machines = $assessment === null
            ? []
            : TrialMachineChoices::resolve(preg_split('/[,;\n]+/', $assessment->recommended_machine) ?: []);

        // Check Tooling linked to the Case fills what the Assessment left empty.
        $tooling = $this->linkedTooling($case);

        if ($machines === [] && $tooling !== null) {
            $machines = TrialMachineChoices::resolve(preg_split('/[,;\n]+/', $tooling->recommended_machine) ?: []);
        }

        $productType = $assessment === null ? null : ($this->onlyActive('product_type', [$assessment->packaging_type])[0] ?? null);
        if ($productType === null && $tooling !== null) {
            $productType = $this->onlyActive('product_type', [$tooling->product_type, $tooling->packaging_type])[0] ?? null;
        }

        [$bulkCodes, $pmCodes] = $this->codes($assessment);

        return [
            'product_id' => $productId,
            'machine_used' => $machines,
            // Piloting #6: the Assessment's / Check Tooling's recommended line seeds the trial's Recommendation Line.
            'recommendation_line' => $machines === [] ? null : implode(', ', $machines),
            'validation_scope' => $assessment === null ? [] : $this->onlyActive('validation_scope', $assessment->validation_scope ?? []),
            'product_type' => $productType,
            'validation_category' => $this->category($case->case_type),
            'risk_level' => $assessment !== null ? $assessment->risk_level : $tooling?->risk_level,
            'pm_ready_date' => $assessment?->pm_na ? null : $assessment?->pm_received_date?->toDateString(),
            'bulk_ready_date' => $assessment?->bulk_na ? null : $assessment?->bulk_received_date?->toDateString(),
            'bulk_ready_na' => (bool) $assessment?->bulk_na,
            'bulk_code' => $bulkCodes === [] ? null : implode(', ', $bulkCodes),
            'bom' => $pmCodes === [] ? null : implode(', ', $pmCodes),
            'reason' => $this->reason($assessment, $tooling),
        ];
    }

    /** The newest live Check Tooling linked to the Case, if any. */
    private function linkedTooling(ValidationCase $case): ?Tooling
    {
        if (! Schema::hasTable('pm_toolings')) {
            return null;
        }

        $ids = ValidationCaseLink::query()->where('case_id', $case->id)->where('kind', 'tooling')->pluck('ref_id');

        return $ids->isEmpty() ? null : Tooling::query()->whereNull('deleted_at')->whereIn('id', $ids)->orderByDesc('id')->first();
    }

    /**
     * Bulk and PM codes typed on the Assessment; when none were typed, the ones
     * the central master links to the Assessment's FG code.
     *
     * @return array{0: array<int, string>, 1: array<int, string>}
     */
    private function codes(?ValidationAssessment $assessment): array
    {
        if ($assessment === null) {
            return [[], []];
        }

        $assessment->loadMissing(['items', 'extra']);
        $bulk = $assessment->items->where('kind', 'bulk')->pluck('code')->map(fn ($c) => (string) $c)->values()->all();
        $pm = $assessment->items->where('kind', 'pm')->pluck('code')->map(fn ($c) => (string) $c)->values()->all();

        $fgCode = $assessment->extra?->fg_code;
        if (($bulk === [] || $pm === []) && $fgCode) {
            $fg = MdFinishedGood::query()->where('fg_code', $fgCode)->first();
            if ($fg !== null) {
                if ($bulk === []) {
                    $bulk = $fg->bulks()->pluck('md_bulks.bulk_code')->map(fn ($c) => (string) $c)->values()->all();
                }
                if ($pm === []) {
                    $pm = $fg->packagingMaterials()->pluck('md_packaging_materials.pm_code')->map(fn ($c) => (string) $c)->values()->all();
                }
            }
        }

        return [$bulk, $pm];
    }

    private function reason(?ValidationAssessment $assessment, ?Tooling $tooling): ?string
    {
        $notes = $assessment?->notes ? trim((string) $assessment->notes) : null;
        // An Assessment created from the tooling already names it in its notes.
        $toolingNo = $tooling?->npd_no ? (string) $tooling->npd_no : null;
        $parts = array_filter([
            $notes,
            $toolingNo !== null && ($notes === null || ! str_contains($notes, $toolingNo)) ? 'Check Tooling '.$toolingNo : null,
        ]);

        return $parts === [] ? null : implode("\n", $parts);
    }

    /** NPD Cases suggest the first active category with "NPD" in its name; others stay open. */
    private function category(string $caseType): ?string
    {
        if ($caseType !== ValidationCaseType::NPD) {
            return null;
        }

        return MasterOption::query()
            ->where('type', 'validation_category')
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->where('name', 'like', '%NPD%')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->value('name');
    }

    /**
     * @param  iterable<int, mixed>  $values
     * @return array<int, string>
     */
    private function onlyActive(string $type, iterable $values): array
    {
        $wanted = collect($values)->map(fn ($v) => trim((string) $v))->filter()->unique()->values();
        if ($wanted->isEmpty()) {
            return [];
        }

        $active = MasterOption::query()
            ->where('type', $type)
            ->where('is_active', 1)
            ->whereNull('deleted_at')
            ->whereIn('name', $wanted->all())
            ->pluck('name');

        return $wanted->filter(fn (string $v) => $active->contains($v))->values()->all();
    }
}
