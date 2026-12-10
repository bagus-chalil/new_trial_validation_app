@extends('pdf.layout')

@php($plan = \App\Services\Validation\ValidationPlanTable::class)

@section('content')
    <table>
        <thead>
            <tr>
                <th>{{ __('assessment.plan.columns.no') }}</th>
                <th>{{ __('assessment.plan.columns.week') }}</th>
                <th>{{ __('assessment.plan.columns.sales_month') }}</th>
                <th>{{ __('assessment.plan.columns.client') }}</th>
                <th>{{ __('assessment.plan.columns.product') }}</th>
                <th>{{ __('assessment.plan.columns.qty') }}</th>
                <th>{{ __('assessment.plan.columns.pm') }}</th>
                <th>{{ __('assessment.plan.columns.bulk') }}</th>
                <th>{{ __('assessment.plan.columns.status') }}</th>
                <th>{{ __('assessment.plan.columns.remark') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $i => $row)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $row['week_label'] }}</td>
                    <td>{{ $row['sales_month'] }}</td>
                    <td>{{ $row['client'] }}</td>
                    <td>{{ $row['product_name'] }}</td>
                    <td>{{ $row['qty'] }}</td>
                    <td>{{ $plan::readinessText($row['pm']) }}</td>
                    <td>{{ $plan::readinessText($row['bulk']) }}</td>
                    <td>{{ __('assessment.plan.status.'.$row['status']) }}</td>
                    <td>{{ $row['remark'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="10" class="muted">{{ __('assessment.plan.empty') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
@endsection
