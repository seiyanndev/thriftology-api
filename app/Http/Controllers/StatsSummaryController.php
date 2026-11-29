<?php

namespace App\Http\Controllers;

use App\Http\Requests\ShowStatsSummaryRequest;
use App\ItemStatus;
use Illuminate\Http\JsonResponse;

/**
 * Dashboard numbers for the signed-in user, computed in one query.
 */
class StatsSummaryController extends Controller
{
    public function __invoke(ShowStatsSummaryRequest $request): JsonResponse
    {
        $profile = $request->user();
        $timezone = $request->validated('timezone') ?? config('app.timezone');

        $monthStart = now($timezone)->startOfMonth();
        $storedStart = $monthStart->copy()->setTimezone(config('app.timezone'))->toDateTimeString();
        $storedEnd = $monthStart->copy()->addMonth()->setTimezone(config('app.timezone'))->toDateTimeString();
        $sold = ItemStatus::Sold->value;
        $price = 'coalesce(sold_price_cents, asking_price_cents)';

        $totals = $profile->items()->toBase()->selectRaw(
            'sum(case when status <> ? then asking_price_cents else 0 end) as inventory_value_cents,'
            .' sum(case when status <> ? then 1 else 0 end) as items_in_stock,'
            ." avg(case when {$price} > 0 then ({$price} - bought_price_cents) * 1.0 / {$price} end) as average_margin,"
            .' sum(case when status = ? and sold_at >= ? and sold_at < ? then sold_price_cents else 0 end) as sales_this_month_cents,'
            .' sum(case when status = ? and sold_at >= ? and sold_at < ? then 1 else 0 end) as items_sold_this_month',
            [$sold, $sold, $sold, $storedStart, $storedEnd, $sold, $storedStart, $storedEnd],
        )->first();

        return response()->json(['data' => [
            'currency' => $profile->currency,
            'inventory_value_cents' => (int) $totals->inventory_value_cents,
            'items_in_stock' => (int) $totals->items_in_stock,
            // Across all items, using the sold price where there is one; null with no priced items.
            'average_margin' => $totals->average_margin === null ? null : round((float) $totals->average_margin, 4),
            'sales_this_month_cents' => (int) $totals->sales_this_month_cents,
            'items_sold_this_month' => (int) $totals->items_sold_this_month,
            'month_starts_at' => $monthStart->toIso8601String(),
        ]]);
    }
}
