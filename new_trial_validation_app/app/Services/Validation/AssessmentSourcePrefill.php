<?php

namespace App\Services\Validation;

use App\Models\Improvement;
use App\Models\MasterOption;
use App\Models\Tooling;
use App\Models\User;
use App\Models\ValidationCaseLink;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;

/**
 * "Buat Assessment dari Check Tooling / Improvement": the values the Assessment
 * dialog starts with, taken from the source document, and the Case the source
 * already belongs to (a source joins one Case only, so it can't start a second).
 */
class AssessmentSourcePrefill
{
    /**
     * @return array{kind: string, id: int, label: string, existing_case_id: int|null, values: array<string, mixed>}|null
     */
    public function build(string $kind, int $id, User $user): ?array
    {
        if ($id <= 0 || ! Schema::hasTable('vd_case_links')) {
            return null;
        }

        return match ($kind) {
            'tooling' => $this->fromTooling($id, $user),
            'improvement' => $this->fromImprovement($id, $user),
            default => null,
        };
    }

    /** @return array{kind: string, id: int, label: string, existing_case_id: int|null, values: array<string, mixed>}|null */
    private function fromTooling(int $id, User $user): ?array
    {
        $tooling = Tooling::query()->whereNull('deleted_at')->find($id);
        if ($tooling === null || ! Gate::forUser($user)->allows('view', $tooling)) {
            return null;
        }

        $qty = preg_replace('/\D+/', '', (string) $tooling->quantity_po) ?? '';
        $packaging = $this->onlyActive('product_type', [$tooling->packaging_type, $tooling->product_type]);

        return [
            'kind' => 'tooling',
            'id' => $tooling->id,
            'label' => trim(($tooling->npd_no !== '' ? $tooling->npd_no : $tooling->doc_code).' · '.$tooling->product_name),
            'existing_case_id' => $this->existingCase('tooling', $tooling->id),
            'values' => [
                'sku_name' => $tooling->product_name,
                'client' => trim((string) $tooling->client_name) !== '' ? $tooling->client_name : $tooling->client_code,
                'receive_date' => $tooling->request_date?->toDateString(),
                'qty_po' => $qty === '' ? null : (int) $qty,
                'packaging_type' => $packaging[0] ?? '',
                'recommended_machine' => $tooling->recommended_machine,
                'risk_level' => in_array($tooling->risk_level, ['Low', 'Medium', 'High'], true) ? $tooling->risk_level : 'Medium',
                'notes' => trim('Dari Check Tooling '.$tooling->npd_no.($tooling->production_note ? "\n".$tooling->production_note : '')),
            ],
        ];
    }

    /** @return array{kind: string, id: int, label: string, existing_case_id: int|null, values: array<string, mixed>}|null */
    private function fromImprovement(int $id, User $user): ?array
    {
        $improvement = Improvement::query()->whereNull('deleted_at')->find($id);
        if ($improvement === null || ! Gate::forUser($user)->allows('view', $improvement)) {
            return null;
        }

        return [
            'kind' => 'improvement',
            'id' => $improvement->id,
            'label' => $improvement->title,
            'existing_case_id' => $this->existingCase('improvement', $improvement->id),
            'values' => [
                'sku_name' => '',
                'client' => '',
                'receive_date' => null,
                'qty_po' => null,
                'packaging_type' => '',
                'recommended_machine' => '',
                'risk_level' => 'Medium',
                'notes' => trim('Dari Improvement '.$improvement->title.($improvement->issue ? "\n".$improvement->issue : '')),
            ],
        ];
    }

    private function existingCase(string $kind, int $id): ?int
    {
        $caseId = ValidationCaseLink::query()->where('kind', $kind)->where('ref_key', (string) $id)->value('case_id');

        return $caseId === null ? null : (int) $caseId;
    }

    /**
     * @param  array<int, mixed>  $values
     * @return array<int, string>
     */
    private function onlyActive(string $type, array $values): array
    {
        $wanted = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $values)));
        if ($wanted === []) {
            return [];
        }

        $active = MasterOption::query()->where('type', $type)->where('is_active', 1)->whereNull('deleted_at')
            ->whereIn('name', $wanted)->pluck('name')->all();

        return array_values(array_filter($wanted, fn (string $v) => in_array($v, $active, true)));
    }
}
