<?php

namespace App\Support;

use App\Models\Mixing;
use App\Models\MixingReview;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * Mixing rows that wait for the user, shown beside trials in the
 * Need Review / Need Approval queues. Authorization is delegated to the
 * Mixing policies so the queue never lists what the user cannot act on.
 */
class MixingQueue
{
    /** @return list<array<string, mixed>> */
    public static function forReview(User $user, string $q = ''): array
    {
        $reviews = MixingReview::query()
            ->where('status', 'Pending')
            ->whereHas('mixing', fn ($m) => $m->whereNull('deleted_at')->where('progress_status', 'In Review'))
            ->with('mixing')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->filter(fn (MixingReview $r) => Gate::forUser($user)->allows('review', $r));

        return self::rows($reviews->pluck('mixing')->unique('id'), $q);
    }

    /** @return list<array<string, mixed>> */
    public static function forApproval(User $user, string $q = ''): array
    {
        $mixings = Mixing::query()
            ->whereNull('deleted_at')
            ->where('progress_status', 'Ready for Approval')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get()
            ->filter(fn (Mixing $m) => Gate::forUser($user)->allows('approve', $m));

        return self::rows($mixings, $q);
    }

    /**
     * @param  iterable<Mixing>  $mixings
     * @return list<array<string, mixed>>
     */
    private static function rows(iterable $mixings, string $q): array
    {
        $out = [];
        foreach ($mixings as $m) {
            if ($q !== '' && ! str_contains(mb_strtolower($m->mixing_code.' '.$m->product_name.' '.$m->batch_no), mb_strtolower($q))) {
                continue;
            }
            $out[] = [
                'id' => $m->id,
                'mixing_code' => $m->mixing_code,
                'product_name' => $m->product_name,
                'batch_no' => $m->batch_no,
                'progress_status' => $m->progress_status,
                'pending_with' => $m->pending_with,
            ];
        }

        return $out;
    }
}
