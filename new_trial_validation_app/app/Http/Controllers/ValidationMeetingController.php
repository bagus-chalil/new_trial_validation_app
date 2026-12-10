<?php

namespace App\Http\Controllers;

use App\Models\ValidationCase;
use App\Services\Validation\RiskAssessmentAgenda;
use App\Services\Validation\RiskAssessmentRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Product Journey phase 3: "Mode Meeting" (Meeting by Exception). Lists only the
 * Journeys whose Risk Assessment needs discussion; PIE adjusts the trial
 * recommendations and confirms from the same screen.
 */
class ValidationMeetingController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', ValidationCase::class);

        $agenda = RiskAssessmentAgenda::build($request->user());

        return Inertia::render('validation/meeting/index', [
            'meeting' => $agenda['meeting'],
            'direct' => $agenda['direct'],
            'waitingCt' => $agenda['waiting_ct'],
            'incomplete' => $agenda['incomplete'],
            'canConfirm' => RiskAssessmentRules::canConfirm($request->user()),
            'levels' => RiskAssessmentRules::LEVELS,
        ]);
    }
}
