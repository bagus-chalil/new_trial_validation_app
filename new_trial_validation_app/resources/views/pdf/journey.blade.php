@extends('pdf.layout')

@php
    $fmt = \App\Services\Pdf\ExportFormat::class;
    $resultKeys = ['Pass' => 'pass', 'Pass with Client Approval' => 'pass_client', 'Waiting Client' => 'waiting_client', 'Fail' => 'fail', 'Pending' => 'pending'];
    $resultLabel = fn ($r) => isset($resultKeys[$r]) ? __('journey.result.'.$resultKeys[$r]) : $r;
@endphp

@section('content')
    <h3 class="section-title">{{ $case['case_no'] }} · {{ $case['product_name'] }}</h3>

    <table>
        <tbody>
            <tr>
                <th>{{ __('exports.journey.case') }}</th><td>{{ $case['case_no'] }}</td>
                <th>{{ __('exports.journey.type') }}</th><td>{{ $case['case_type'] }}</td>
                <th>{{ __('exports.journey.cohort') }}</th><td>{{ $cohort }}</td>
            </tr>
            <tr>
                <th>{{ __('exports.journey.product') }}</th><td>{{ $case['product_name'] }}</td>
                <th>{{ __('exports.journey.fg') }}</th><td>{{ $case['finish_good_code'] ?: '-' }}</td>
                <th>{{ __('exports.journey.risk') }}</th><td>{{ $risk ?: '-' }}</td>
            </tr>
        </tbody>
    </table>

    <h4 class="section-title" style="margin-top: 10px">{{ __('exports.journey.summary') }}</h4>
    <table>
        <tbody>
            <tr>
                <th>{{ __('exports.journey.attempts') }}</th><td>{{ $summary['total'] }}</td>
                <th>{{ __('exports.journey.avg') }}</th><td>{{ $summary['avg_lead_time_days'] ?? '-' }}</td>
                <th>{{ __('exports.journey.first') }}</th><td>{{ $summary['first_trial_date'] ? $fmt::date($summary['first_trial_date']) : '-' }}</td>
            </tr>
            <tr>
                <th>{{ __('exports.journey.results') }}</th>
                <td colspan="5">
                    @forelse ($summary['counts'] as $result => $count)
                        {{ $count }} × {{ $resultLabel($result) }}@if (! $loop->last), @endif
                    @empty
                        -
                    @endforelse
                </td>
            </tr>
        </tbody>
    </table>

    <h4 class="section-title" style="margin-top: 10px">{{ __('exports.journey.trials') }}</h4>
    <table>
        <thead>
            <tr>
                <th>#</th>
                <th>Trial</th>
                <th>{{ __('exports.journey.date') }}</th>
                <th>{{ __('exports.journey.st') }}</th>
                <th>{{ __('exports.journey.results') }}</th>
                <th>{{ __('exports.journey.line') }}</th>
                <th>{{ __('exports.journey.lead') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($attempts as $a)
                <tr>
                    <td>{{ $a['attempt_no'] }}</td>
                    <td>{{ $a['trial_code'] }}</td>
                    <td>{{ $a['validation_date'] ? $fmt::date($a['validation_date']) : '-' }}</td>
                    <td>{{ $a['status'] }}</td>
                    <td>{{ $resultLabel($a['result']) }}</td>
                    <td>{{ $a['line_config'] ?? '-' }}</td>
                    <td>{{ $a['lead_time_days'] ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">{{ __('exports.journey.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <h4 class="section-title" style="margin-top: 10px">{{ __('exports.journey.timeline') }}</h4>
    <table>
        <thead>
            <tr>
                <th>{{ __('exports.journey.date') }}</th>
                <th>{{ __('exports.journey.module') }}</th>
                <th>{{ __('exports.journey.item') }}</th>
                <th>{{ __('exports.journey.st') }}</th>
                <th>{{ __('exports.journey.detail') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($timeline as $e)
                <tr>
                    <td>{{ $e['date'] ? $fmt::date($e['date']) : '-' }}</td>
                    <td>{{ __('exports.journey.kinds.'.$e['kind']) }}</td>
                    <td>{{ $e['title'] }}</td>
                    <td>{{ $e['kind'] === 'trial' ? $resultLabel($e['status']) : ($e['status'] ?? '-') }}</td>
                    <td>{{ $e['detail'] ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">{{ __('exports.journey.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>

    <p class="muted" style="margin-top: 10px">{{ __('exports.journey.note') }}</p>
@endsection
