<?php

namespace App\Http\Controllers;

use App\Models\ValidationCase;
use App\Services\Ai\QualityOverviewAnalyzer;
use App\Services\Validation\QualityOverview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Quality Overview: one derived, read-only screen over PIE / Trial / IM / IPC with an optional
 * written AI reading of the same numbers. Same visibility as the Readiness matrix.
 */
class ValidationOverviewController extends Controller
{
    public function index(Request $request, QualityOverview $overview): Response
    {
        Gate::authorize('viewAny', ValidationCase::class);

        return Inertia::render('validation/overview/index', [
            'overview' => $overview->build($request->user()),
            'aiEnabled' => (bool) config('ai.insights.enabled'),
            'generatedAt' => now()->toIso8601String(),
        ]);
    }

    public function summary(Request $request, QualityOverviewAnalyzer $analyzer): JsonResponse
    {
        abort_unless(config('ai.insights.enabled'), 404);
        Gate::authorize('viewAny', ValidationCase::class);

        // The Ollama server is serial: never stack a second long request on a double click.
        $lock = Cache::lock('quality-overview-ai', 200);
        if (! $lock->get()) {
            return response()->json(['ok' => false, 'error' => __('insight.errors.busy')], 429);
        }

        try {
            return response()->json($analyzer->analyze($request->user(), app()->getLocale()));
        } finally {
            $lock->release();
        }
    }
}
