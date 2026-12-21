<?php

namespace App\Actions\Improvements;

use App\Models\Improvement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** PI review: status, decision and feedback; every change is appended to `feedback_log`. */
class ReviewImprovement
{
    public function __construct(private readonly LogImprovementActivity $log) {}

    /**
     * @param  array<string, mixed>  $data  validated input from ReviewImprovementRequest
     */
    public function __invoke(Improvement $improvement, array $data, User $user): Improvement
    {
        return DB::transaction(function () use ($improvement, $data, $user) {
            $old = $improvement->only(['status', 'decision']);

            // Legacy rule: deciding "To Project" approves the improvement,
            // unless it already reached a final status.
            if ($data['decision'] === 'To Project' && in_array($data['status'], ['Baru', 'Review PI', 'Menunggu Data'], true)) {
                $data['status'] = 'Disetujui';
            }

            $improvement->fill([
                'status' => $data['status'],
                'decision' => $data['decision'],
                'pi_owner' => trim((string) ($data['pi_owner'] ?? '')) ?: $user->name,
                'pi_feedback' => $data['pi_feedback'] ?? null,
                'pi_suggestion' => $data['pi_suggestion'] ?? null,
                'pi_action' => $data['pi_action'] ?? null,
                'pi_reason' => $data['pi_reason'] ?? null,
                'updated_by_name' => $user->name,
            ]);
            // Result after the improvement was carried out (old app: after* fields).
            foreach (['after_condition', 'after_result', 'after_date'] as $field) {
                if (array_key_exists($field, $data)) {
                    $improvement->{$field} = filled($data[$field]) ? $data[$field] : null;
                }
            }
            if (array_key_exists('after_links_text', $data)) {
                $improvement->after_links = $this->parseLinks((string) $data['after_links_text']);
            }
            if (array_key_exists('after_pic', $data)) {
                $improvement->after_pic = trim((string) $data['after_pic']);
            }

            $log = $improvement->feedback_log ?? [];
            $log[] = [
                'at' => Carbon::now()->toDateTimeString(),
                'by' => $user->name,
                'status' => $data['status'],
                'decision' => $data['decision'],
                'text' => (string) ($data['pi_feedback'] ?? ''),
            ];
            $improvement->feedback_log = $log;
            $improvement->save();

            ($this->log)($user, 'REVIEW', $improvement, $old, $improvement->only(['status', 'decision']));

            return $improvement;
        });
    }

    /**
     * "Title | URL" or a bare URL per line; anything that is not http(s) is dropped.
     *
     * @return list<array{title: string, url: string}>
     */
    private function parseLinks(string $text): array
    {
        $links = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $parts = array_map('trim', explode('|', $line, 2));
            $url = count($parts) === 2 ? $parts[1] : $parts[0];
            $title = count($parts) === 2 ? $parts[0] : '';

            if (preg_match('#^https?://\S+$#i', $url) === 1) {
                $links[] = ['title' => mb_substr($title, 0, 200), 'url' => mb_substr($url, 0, 1000)];
            }
        }

        return array_slice($links, 0, 20);
    }
}
