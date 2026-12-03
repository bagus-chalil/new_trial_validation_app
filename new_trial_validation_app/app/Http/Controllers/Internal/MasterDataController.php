<?php

namespace App\Http\Controllers\Internal;

use App\Actions\MasterData\SaveFinishedGood;
use App\Http\Controllers\Controller;
use App\Services\MasterData\MasterActor;
use App\Services\MasterData\MasterCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Server-to-server master-data writes for the IPC app (which has no Trial
 * Validation account and no SSO). Same Action as the Master Data page, so
 * validation and the change log are identical; `actor` is the IPC user's name,
 * recorded with source_app = ipc.
 *
 * Deliberately narrow: only FG identity (code, name, active) and its bulk
 * codes. Brand/customer and Packaging Material links are not accepted here,
 * and shelf life / coding formula are IPC's own columns that never leave IPC.
 */
class MasterDataController extends Controller
{
    private const MAX_BATCH = 500;

    public function upsertFinishedGood(Request $request, SaveFinishedGood $action): JsonResponse
    {
        $actor = MasterActor::ipc((string) $request->input('actor', ''));
        $row = $this->validateRow((array) $request->all());

        if ($row['errors'] !== []) {
            return response()->json(['message' => 'Invalid data', 'errors' => $row['errors']], 422);
        }

        $result = $action($row['data'], $actor);

        return response()->json(['fg_code' => $result['fg']->fg_code, 'action' => $result['action']]);
    }

    public function upsertFinishedGoodsBatch(Request $request, SaveFinishedGood $action): JsonResponse
    {
        $rows = $request->input('rows');
        if (! is_array($rows) || $rows === [] || count($rows) > self::MAX_BATCH) {
            return response()->json(['message' => 'rows must be a list of 1-'.self::MAX_BATCH.' items'], 422);
        }

        $actor = MasterActor::ipc((string) $request->input('actor', ''));
        $summary = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];

        foreach (array_values($rows) as $index => $raw) {
            $row = $this->validateRow(is_array($raw) ? $raw : []);
            if ($row['errors'] !== []) {
                $summary['errors'][] = ['row' => $index, 'fg_code' => (string) ($row['data']['fg_code'] ?? ''), 'messages' => $row['errors']];

                continue;
            }

            $result = $action($row['data'], $actor);
            $summary[$result['action'] === 'create' ? 'created' : ($result['action'] === 'update' ? 'updated' : 'unchanged')]++;
        }

        return response()->json($summary);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{data: array<string, mixed>, errors: array<string, list<string>>}
     */
    private function validateRow(array $input): array
    {
        $bulk = $input['bulk_codes'] ?? null;
        $data = [
            'fg_code' => MasterCode::normalize((string) ($input['fg_code'] ?? '')),
            'name' => isset($input['name']) ? trim((string) $input['name']) : null,
        ];
        if (array_key_exists('is_active', $input)) {
            $data['is_active'] = filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN);
        }
        if (is_array($bulk)) {
            $data['bulk_codes'] = array_values(array_unique(array_map(fn ($c) => MasterCode::normalize((string) $c), $bulk)));
        }
        foreach (['add_bulk_codes', 'remove_bulk_codes'] as $key) {
            if (isset($input[$key]) && is_array($input[$key])) {
                $data[$key] = array_values(array_unique(array_map(fn ($c) => MasterCode::normalize((string) $c), $input[$key])));
            }
        }
        if (isset($input['primary_bulk_code'])) {
            $data['primary_bulk_code'] = MasterCode::normalize((string) $input['primary_bulk_code']);
        }

        $validator = Validator::make($data, [
            'fg_code' => ['required', 'string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'bulk_codes' => ['sometimes', 'array', 'max:60'],
            'bulk_codes.*' => ['string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'primary_bulk_code' => ['sometimes', 'string', 'max:60'],
            'add_bulk_codes' => ['sometimes', 'array', 'max:60'],
            'add_bulk_codes.*' => ['string', 'max:60', 'regex:'.MasterCode::PATTERN],
            'remove_bulk_codes' => ['sometimes', 'array', 'max:60'],
            'remove_bulk_codes.*' => ['string', 'max:60', 'regex:'.MasterCode::PATTERN],
        ]);
        $validator->after(function ($v) use ($data) {
            if (MasterCode::isDummyFg((string) $data['fg_code'])) {
                $v->errors()->add('fg_code', 'Dummy FG codes are not part of the master.');
            }
        });

        /** @var array<string, list<string>> $errors */
        $errors = $validator->errors()->toArray();

        return ['data' => $data, 'errors' => $errors];
    }
}
