<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\ImpersonationController;
use App\Models\Improvement;
use App\Models\User;
use App\Services\Localization\Locales;
use App\Services\Projects\ToolingWorkflow;
use App\Services\Validation\ValidationRoles;
use App\Services\Work\PendingActions;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * Skipped in local development: the default implementation hashes
     * public/build/manifest.json, a stale leftover from any earlier `npm run
     * build` (e.g. another session's CI-check pass, run while this app was
     * still being served by `npm run dev`/Vite HMR — HMR never touches that
     * file itself). If that file's hash changes while a page is already
     * open, the next Inertia request on that page gets treated as a version
     * mismatch: Inertia silently hard-reloads the current URL instead of
     * following the server's redirect, discarding whatever the user just
     * submitted and making a real "Save & Next" click look like it did
     * nothing. Asset versioning only matters for deployed builds, so this
     * class of dev-only spurious reload doesn't apply in local.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        if (app()->environment('local')) {
            return null;
        }

        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'portalUrl' => fn () => config('services.portal.url') ?: $request->getScheme().'://'.$request->getHost(),
            'auth' => [
                'user' => $request->user(),
            ],
            'impersonator' => fn () => $this->impersonator($request),
            'canReviewTrials' => $request->user()?->isReviewer() ?? false,
            'canManageMasterData' => $request->user()?->can('manage-master-data') ?? false,
            'canManageSetupMasters' => $request->user() !== null && ValidationRoles::canManageSetupMasters($request->user()),
            'canApproveTrials' => $request->user()?->canApproveTrials() ?? false,
            'canAccessFinance' => $request->user()?->can('access-finance') ?? false,
            // Departments outside PIE (never Viewers) file improvement requests; PIE opens a Project instead.
            'canSubmitImprovement' => $request->user() !== null
                && $request->user()->can('create', Improvement::class)
                && ! ValidationRoles::isPie($request->user()),
            'canViewProjects' => $request->user() !== null && ValidationRoles::inPieUnit($request->user()),
            'canViewToolings' => $request->user() !== null && ToolingWorkflow::canSeeAll($request->user()),
            'pendingCounts' => fn () => $request->user() ? PendingActions::counts($request->user()) : null,
            'locale' => app()->getLocale(),
            'translations' => fn () => Locales::frontendStrings(app()->getLocale()),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }

    /**
     * The admin behind a "Login as User" session, for the banner.
     *
     * @return array{name: string, email: string}|null
     */
    private function impersonator(Request $request): ?array
    {
        $id = $request->hasSession() ? $request->session()->get(ImpersonationController::SESSION_KEY) : null;
        $admin = is_int($id) ? User::find($id) : null;

        return $admin ? ['name' => $admin->name, 'email' => $admin->email] : null;
    }
}
