<?php

namespace App\Services\Reports;

use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportPeriod
{
    /**
     * Resolve a report date range.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    public static function fromRequest(Request $request, string $defaultPeriod = 'monthly'): array
    {
        $period = $request->input('period', $defaultPeriod) ?: $defaultPeriod;
        $startInput = $request->input('start_date') ?: $request->input('date_from');
        $endInput = $request->input('end_date') ?: $request->input('date_to');

        [$start, $end] = self::range($period, $startInput, $endInput);

        return [$start, $end, $period];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    public static function range(string $period, $startDate = null, $endDate = null): array
    {
        $now = Carbon::now();

        return match ($period) {
            'daily' => [
                $startDate ? Carbon::parse($startDate)->startOfDay() : $now->copy()->startOfDay(),
                $endDate ? Carbon::parse($endDate)->endOfDay() : $now->copy()->endOfDay(),
            ],
            'weekly' => [
                $now->copy()->startOfWeek(),
                $now->copy()->endOfWeek(),
            ],
            'monthly' => [
                $now->copy()->startOfMonth(),
                $now->copy()->endOfMonth(),
            ],
            'yearly' => [
                $now->copy()->startOfYear(),
                $now->copy()->endOfYear(),
            ],
            'custom' => [
                $startDate ? Carbon::parse($startDate)->startOfDay() : $now->copy()->startOfMonth(),
                $endDate ? Carbon::parse($endDate)->endOfDay() : $now->copy()->endOfMonth(),
            ],
            default => [
                $startDate ? Carbon::parse($startDate)->startOfDay() : $now->copy()->startOfMonth(),
                $endDate ? Carbon::parse($endDate)->endOfDay() : $now->copy()->endOfMonth(),
            ],
        };
    }
}
