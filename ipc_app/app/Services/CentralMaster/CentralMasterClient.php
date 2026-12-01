<?php

namespace App\Services\CentralMaster;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Writes FG identity + bulk codes to the central master through
 * new_trial_validation_app's internal API (never to its DB). The IPC user's
 * name goes along as `actor` and ends up in md_change_logs (source_app = ipc).
 * Any failure throws CentralMasterUnavailable so the caller saves nothing.
 */
class CentralMasterClient
{
    public const BATCH_SIZE = 500;

    /**
     * @param  array<string, mixed>  $fields  name, is_active, bulk_codes[], add_bulk_codes[], remove_bulk_codes[]
     * @return array{fg_code: string, action: string}
     */
    public function saveFinishedGood(string $fgCode, array $fields, string $actor): array
    {
        $json = $this->post('/api/internal/master-data/finished-goods', ['actor' => $actor, 'fg_code' => $fgCode] + $fields);

        return ['fg_code' => (string) ($json['fg_code'] ?? $fgCode), 'action' => (string) ($json['action'] ?? 'unchanged')];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{created: int, updated: int, unchanged: int, errors: list<mixed>}
     */
    public function saveBatch(array $rows, string $actor): array
    {
        $sum = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => []];
        foreach (array_chunk($rows, self::BATCH_SIZE) as $chunk) {
            $json = $this->post('/api/internal/master-data/finished-goods/batch', ['actor' => $actor, 'rows' => $chunk]);
            foreach (['created', 'updated', 'unchanged'] as $k) {
                $sum[$k] += (int) ($json[$k] ?? 0);
            }
            $sum['errors'] = array_merge($sum['errors'], (array) ($json['errors'] ?? []));
        }

        return $sum;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        $token = (string) config('services.trial_app.token');
        if ($token === '') {
            throw new CentralMasterUnavailable('Token master pusat (TRIAL_API_TOKEN) belum diatur.');
        }

        try {
            /** @var PendingRequest $http */
            $http = Http::baseUrl((string) config('services.trial_app.url'))
                ->withHeaders(['X-Internal-Token' => $token])
                ->acceptJson()
                ->timeout(max(10, (int) config('services.trial_app.timeout')));
            $response = $http->post($path, $body);
        } catch (Throwable) {
            throw new CentralMasterUnavailable('Master pusat tidak dapat dihubungi. Tidak ada yang disimpan.');
        }

        if ($response->status() === 422) {
            $errors = collect((array) $response->json('errors'))->flatten()->implode(' ');
            throw new CentralMasterUnavailable('Master pusat menolak data: '.($errors !== '' ? $errors : (string) $response->json('message')));
        }
        if (! $response->successful()) {
            throw new CentralMasterUnavailable('Master pusat menjawab galat '.$response->status().'. Tidak ada yang disimpan.');
        }

        return (array) $response->json();
    }
}
