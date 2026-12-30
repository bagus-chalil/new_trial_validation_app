<?php

namespace App\Http\Controllers;

use App\Models\SsoTicket;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SsoController extends Controller
{
    /**
     * Consume an old-app -> new-app ticket and log the user in.
     *
     * One way only: the legacy app stopped accepting logins on 2026-12-30.
     * This stays so someone still in an open legacy session can move over.
     */
    public function exchange(Request $request): RedirectResponse
    {
        $token = (string) $request->query('ticket', '');

        $claimed = $token !== '' && DB::table('sso_tickets')
            ->where('token', $token)
            ->where('direction', 'old_to_new')
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->update(['used_at' => now()]) === 1;

        $userId = $claimed ? SsoTicket::where('token', $token)->value('user_id') : null;
        $user = $userId !== null ? User::find((int) $userId) : null;

        if (! $user) {
            return redirect()->route('login')->withErrors([
                'email' => 'Sesi SSO tidak valid atau kedaluwarsa.',
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('dashboard');
    }
}
