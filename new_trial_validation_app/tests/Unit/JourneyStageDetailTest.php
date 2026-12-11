<?php

use App\Services\Validation\JourneyStages;

function stageDetails(array $d): array
{
    $out = [];
    foreach ((new JourneyStages)->build($d) as $s) {
        $out[$s['key']] = $s['detail'] ?? null;
    }

    return $out;
}

it('shows the effective IM, the latest IPC outcome and open loops', function () {
    $d = stageDetails([
        'assessment' => ['id' => 1],
        'summary' => ['total' => 1, 'last_result' => 'pass'],
        'numbers' => ['im' => [['number' => 'IM-X-1', 'status' => 'Issued'], ['number' => 'IM-X-2', 'status' => 'Effective']]],
        'ipc' => ['batches' => [
            ['no_batch' => 'B2', 'im_outcomes' => [['outcome' => 'pass'], ['outcome' => 'fail']]],
            ['no_batch' => 'B1', 'im_outcomes' => [['outcome' => 'PASS']]],
        ]],
        'feedbackLoops' => [['status' => 'Open'], ['status' => 'Closed']],
        'improvements' => [['id' => 1]],
    ]);

    expect($d['im'])->toBe(['code' => 'effective', 'number' => 'IM-X-2'])
        ->and($d['ipc'])->toBe(['code' => 'runs', 'count' => 2, 'outcome' => 'FAIL', 'batch' => 'B2'])
        ->and($d['surveillance'])->toBe(['code' => 'loops', 'open' => 1, 'improvements' => 1]);
});

it('offers the next step when the trial passed but nothing follows yet', function () {
    $d = stageDetails([
        'assessment' => ['id' => 1],
        'summary' => ['total' => 1, 'last_result' => 'pass'],
    ]);

    expect($d['im']['code'])->toBe('ready')->and($d['ipc']['code'])->toBe('waiting_im')
        ->and($d['surveillance']['code'])->toBe('waiting_ipc');
});

it('reports no open loop once IPC batches exist', function () {
    $d = stageDetails(['ipc' => ['batches' => [['no_batch' => 'B1', 'im_outcomes' => []]]]]);

    expect($d['ipc']['outcome'])->toBeNull()->and($d['surveillance']['code'])->toBe('clear');
});

it('has five stages and folds Formula & NPD Confirmation into the QCO stage', function () {
    // A QCO stage that is otherwise done (final Risk Assessment + a trial ran).
    $status = function (?array $form): string {
        $stages = (new JourneyStages)->build([
            'qcoForm' => $form,
            'riskAssessment' => ['exists' => true, 'status' => 'final'],
            'summary' => ['total' => 1],
        ]);

        return count($stages).':'.$stages[0]['key'].':'.$stages[0]['status'];
    };

    $rows = fn (array $done) => ['validation_stage' => array_map(
        fn ($d) => ['checked' => true, 'done' => $d],
        $done,
    )];

    expect($status(null))->toBe('5:qco:done')
        ->and($status($rows([false, false])))->toBe('5:qco:active')
        ->and($status($rows([true, false])))->toBe('5:qco:active')
        ->and($status($rows([true, true])))->toBe('5:qco:done');
});
