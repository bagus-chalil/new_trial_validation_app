<?php

namespace App\Actions\Improvements;

use App\Actions\Validation\AssignImprovementNumber;
use App\Models\Improvement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SaveImprovement
{
    public function __construct(private readonly LogImprovementActivity $log) {}

    /**
     * @param  array<string, mixed>  $data  validated input from SaveImprovementRequest
     * @param  array{source?: string, source_trial_id?: int|null}  $meta  decided by the server, never by the client (create only)
     */
    public function __invoke(?Improvement $improvement, array $data, User $user, array $meta = []): Improvement
    {
        return DB::transaction(function () use ($improvement, $data, $user, $meta) {
            $links = collect(preg_split('/\R/', (string) ($data['links'] ?? '')) ?: [])
                ->map(fn ($l) => trim((string) $l))
                ->filter()
                ->values()
                ->all();

            $attributes = [
                'title' => trim($data['title']),
                'department' => trim((string) ($data['department'] ?? '')),
                'type' => trim((string) ($data['type'] ?? '')),
                'issue' => $data['issue'] ?? null,
                'background' => $data['background'] ?? null,
                'purpose' => $data['purpose'] ?? null,
                'goals' => $data['goals'] ?? null,
                'saving_mp' => trim((string) ($data['saving_mp'] ?? '')),
                'quality_metric' => trim((string) ($data['quality_metric'] ?? '')),
                'links' => $links,
                'updated_by_name' => $user->name,
            ];

            if (! $improvement) {
                $improvement = new Improvement;
                $improvement->fill($attributes + [
                    'source' => $meta['source'] ?? Improvement::SOURCE_OTHER_DEPARTMENT,
                    'source_trial_id' => $meta['source_trial_id'] ?? null,
                    'submitted_by_user_id' => $user->id,
                    'submitted_by_name' => $user->name,
                    'submitted_at' => Carbon::now(),
                    'status' => 'Baru',
                    'decision' => 'Pending',
                    'feedback_log' => [],
                ])->save();
                ($this->log)($user, 'CREATE', $improvement, null, ['title' => $improvement->title]);
                AssignImprovementNumber::safely($improvement);

                return $improvement;
            }

            $old = $improvement->only(['title', 'type', 'department']);
            $improvement->fill($attributes)->save();
            ($this->log)($user, 'UPDATE', $improvement, $old, $improvement->only(array_keys($old)));

            return $improvement;
        });
    }
}
