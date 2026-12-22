<?php

namespace App\Providers;

use App\Listeners\RecordLogin;
use App\Models\ImSignoff;
use App\Models\LineConfigurationLane;
use App\Models\MdFinishedGood;
use App\Models\User;
use App\Policies\ImRevisionPolicy;
use App\Services\MasterData\FgProductMirror;
use App\Services\Pdf\BrowsershotPdfRenderer;
use App\Services\Pdf\PdfRenderer;
use App\Services\Projects\ToolingWorkflow;
use App\Services\Validation\ValidationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(PdfRenderer::class, BrowsershotPdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureGates();

        Event::listen(Login::class, RecordLogin::class);

        // Central FG master is the source of truth; keep the legacy products mirror in step.
        MdFinishedGood::saved(function (MdFinishedGood $fg): void {
            if (! FgProductMirror::paused() && ! in_array($fg->source, FgProductMirror::SKIP_SOURCES, true)) {
                FgProductMirror::ensure($fg);
            }
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }

    /**
     * Gates for capabilities that aren't tied to a specific model instance
     * (no Policy subject to attach them to yet). Ported from the legacy
     * app's app/bootstrap.php: can_manage_settings(), can_manage_master(),
     * can_manage_parameters(), can_view_products_template(),
     * can_manage_templates(). Fase 1 (Products/Parameters/Masters modules)
     * may replace these with proper model Policies once those models exist.
     */
    protected function configureGates(): void
    {
        Gate::define('manage-settings', fn (User $user) => $user->isAdmin());
        // isStaff() covers isAdmin() too and is now effectiveRole()-aware
        // (Phase 2 of the RBAC/Team-master redesign) — equivalent to the
        // previous isAdmin() || role==='Staff', just correct for a user
        // whose app_role diverges from the legacy-shared `role` column.
        // Setup masters (Masters, Parameters, Production Line / Equipment):
        // PIE and PROD editors only (plus Admin), tightened 2026-12-11. A plain
        // Staff role is no longer enough.
        Gate::define('manage-master', fn (User $user) => ValidationRoles::canManageSetupMasters($user));
        Gate::define('manage-machines', fn (User $user) => ValidationRoles::canManageSetupMasters($user));
        Gate::define('manage-parameters', fn (User $user) => ValidationRoles::canManageSetupMasters($user));
        Gate::define('view-products-template', fn (User $user) => ValidationRoles::canManageSetupMasters($user));
        Gate::define('manage-templates', fn (User $user) => ValidationRoles::canManageSetupMasters($user));
        // Port of the `is_super_admin()` check guarding legacy's
        // /admin/access-rights screen (role/department reassignment,
        // reviewer-department master, draft-trial edit-permission
        // grant/revoke) — Super Admin only, no Admin fallback.
        Gate::define('manage-access-rights', fn (User $user) => $user->isSuperAdmin());
        // Port of can_approve_trials() guarding legacy's /approvals queue —
        // who may open the approval queue at all (User::canApproveTrials()
        // already existed from the Fase 0 RBAC port, unused until now).
        Gate::define('view-approval-queue', fn (User $user) => $user->canApproveTrials());
        // Who may fill in/edit a trial's Line Configuration Report — the
        // team currently configured for the 'approved_pie' stage (PIE makes
        // the report; PROD only agrees or returns it — decided 2026-10-12.
        // Admin-editable via Lane Configuration, not a hardcoded literal), plus
        // Admin/Super Admin as a general override (same "admin can do
        // anything" shape as manage-master/manage-parameters above).
        // Deliberately not tied to a specific Trial instance or its status:
        // the report has no lock of any kind, see
        // TrialLineConfigurationReport's doc comment.
        // Projects module admin override (delete, any-project edit, master data
        // such as stage templates). Per-project/improvement rules live in
        // ProjectPolicy / ImprovementPolicy.
        Gate::define('manage-projects', fn (User $user) => $user->isAdmin());
        // IM master (Tahap 6): the sign-off row is authorised by the same policy as its revision.
        Gate::policy(ImSignoff::class, ImRevisionPolicy::class);
        // Finance (Quotation & PO): Admin and PIE/PI only (decision 2026-11-25).
        // Central FG / Bulk / PM master and Customer & Brand: QA editors and Admin edit
        // (changed from PIE on 2026-12-11), everybody logged in reads.
        Gate::define('manage-master-data', fn (User $user) => ValidationRoles::isQaEditor($user));
        // PRNI may add a new customer (needed when submitting a Check Tooling), but
        // changing or switching off an existing one stays with manage-master-data.
        Gate::define('add-customers', fn (User $user) => ValidationRoles::isQaEditor($user) || ValidationRoles::isPrni($user));
        Gate::define('access-finance', fn (User $user) => $user->isAdmin() || ToolingWorkflow::hasRole($user, 'pi'));
        Gate::define('manage-line-configuration-report', fn (User $user) => $user->isAdmin()
            || LineConfigurationLane::userEligibleForStage($user, 'approved_pie'));
    }
}
