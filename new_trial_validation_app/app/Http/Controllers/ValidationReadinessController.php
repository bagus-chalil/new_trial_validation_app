<?php

namespace App\Http\Controllers;

use App\Models\ValidationCase;
use App\Services\Validation\FgReadiness;
use App\Support\CaseCohort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Trial Validation v2.0 Tahap 9: product readiness matrix per FG Code
 * (PIE / Trial / IM / IPC) with drill-down to the source documents. Read-only.
 */
class ValidationReadinessController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request, FgReadiness $readiness): Response
    {
        Gate::authorize('viewAny', ValidationCase::class);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'pie' => $this->option($request, 'pie', FgReadiness::PIE),
            'trial' => $this->option($request, 'trial', FgReadiness::TRIAL),
            'im' => $this->option($request, 'im', FgReadiness::IM),
            'ipc' => $this->option($request, 'ipc', FgReadiness::IPC),
            'risk' => $this->option($request, 'risk', ['High', 'Medium', 'Low']),
            'cohort' => $this->option($request, 'cohort', [CaseCohort::ELIGIBLE, CaseCohort::HISTORICAL]),
        ];

        $built = $readiness->build($request->user(), $filters);

        $total = count($built['rows']);
        $lastPage = max(1, (int) ceil($total / self::PER_PAGE));
        $page = min(max(1, (int) $request->query('page', 1)), $lastPage);

        return Inertia::render('validation/readiness/index', [
            'cards' => $built['cards'],
            'lowRisk' => $built['lowRisk'],
            'ipcAvailable' => $built['ipcAvailable'],
            'rows' => [
                'data' => array_slice($built['rows'], ($page - 1) * self::PER_PAGE, self::PER_PAGE),
                'current_page' => $page,
                'last_page' => $lastPage,
                'total' => $total,
            ],
            'filters' => $filters,
            'options' => [
                'pie' => FgReadiness::PIE,
                'trial' => FgReadiness::TRIAL,
                'im' => FgReadiness::IM,
                'ipc' => FgReadiness::IPC,
            ],
        ]);
    }

    /**
     * @param  list<string>  $allowed
     */
    private function option(Request $request, string $key, array $allowed): string
    {
        $value = trim((string) $request->query($key, ''));

        return in_array($value, $allowed, true) ? $value : '';
    }
}
