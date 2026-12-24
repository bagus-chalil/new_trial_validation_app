<?php

namespace App\Services\Ai\Bot\Data;

use App\Services\Pdf\ExportFormat;

/** Display labels for stored values (statuses, months, IPC stages) in the UI language. */
class DataLabels
{
    public static function value(string $dataset, string $dimension, mixed $value): string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return __('data_query.empty_value');
        }

        if (in_array($dimension, ['month', 'sales_month'], true) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $text) === 1) {
            return DataPeriod::monthName($text, 'M Y');
        }

        return match (true) {
            $dimension === 'status' && in_array($dataset, ['trials', 'mixings'], true) => ExportFormat::trialStatus($text),
            $dimension === 'review_status' => ExportFormat::reviewStatus($text),
            $dataset === 'ipc_batches' && in_array($dimension, ['stage', 'status'], true) && trans()->has('data_query.ipc_stages.'.$text) => __('data_query.ipc_stages.'.$text),
            default => $text,
        };
    }

    public static function number(float $value, string $unit): string
    {
        $comma = app()->getLocale() === 'id';
        $decimals = $unit === 'count' ? 0 : 1;
        $text = number_format($value, $decimals, $comma ? ',' : '.', $comma ? '.' : ',');

        return match ($unit) {
            'percent' => $text.'%',
            'days' => __('data_query.days', ['n' => $text]),
            default => $text,
        };
    }
}
