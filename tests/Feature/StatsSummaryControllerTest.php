<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\Profile;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StatsSummaryControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_summarises_the_users_stock_margin_and_this_months_sales(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 12:00:00', 'UTC'));
        $profile = Profile::factory()->create(['currency' => 'PHP']);
        $owned = Item::factory()->for($profile, 'owner');

        $owned->create(['bought_price_cents' => 95000, 'asking_price_cents' => 485000]);
        $owned->draft()->create(['bought_price_cents' => 38000, 'asking_price_cents' => 165000]);
        $owned->sold(soldPriceCents: 300000, soldAt: now()->subDays(2))
            ->create(['bought_price_cents' => 72000, 'asking_price_cents' => 320000]);
        $owned->sold(soldPriceCents: 200000, soldAt: Carbon::parse('2026-10-20 09:00:00', 'UTC'))
            ->create(['bought_price_cents' => 50000, 'asking_price_cents' => 245000]);
        // Ignored: deleted, or someone else's.
        $owned->create(['asking_price_cents' => 500000])->delete();
        Item::factory()->create(['asking_price_cents' => 999900]);

        // Margins: 390000/485000, 127000/165000, 228000/300000, 150000/200000 → mean 0.77096.
        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/stats/summary')
            ->assertOk()
            ->assertExactJson(['data' => [
                'currency' => 'PHP',
                'inventory_value_cents' => 650000,
                'items_in_stock' => 2,
                'average_margin' => 0.771,
                'sales_this_month_cents' => 300000,
                'items_sold_this_month' => 1,
                'month_starts_at' => '2026-11-01T00:00:00+00:00',
            ]]);
    }

    public function test_counts_sales_in_the_month_of_the_requested_timezone(): void
    {
        // 20:00 UTC on Nov 30 is already 04:00 on Dec 1 in Manila.
        $this->travelTo(Carbon::parse('2026-11-30 20:00:00', 'UTC'));
        $profile = Profile::factory()->create();
        // 15:00 UTC = 23:00 Nov 30 in Manila: this month in UTC, last month in Manila.
        Item::factory()->for($profile, 'owner')
            ->sold(soldPriceCents: 100000, soldAt: Carbon::parse('2026-11-30 15:00:00', 'UTC'))
            ->create();

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/stats/summary?timezone=UTC')
            ->assertJsonPath('data.items_sold_this_month', 1);

        $this->actingAs($profile, 'supabase')
            ->getJson('/api/v1/stats/summary?timezone=Asia/Manila')
            ->assertJsonPath('data.items_sold_this_month', 0)
            ->assertJsonPath('data.month_starts_at', '2026-12-01T00:00:00+08:00');
    }

    public function test_returns_zeros_and_no_margin_for_an_empty_inventory(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->getJson('/api/v1/stats/summary')
            ->assertOk()
            ->assertJsonPath('data.inventory_value_cents', 0)
            ->assertJsonPath('data.items_in_stock', 0)
            ->assertJsonPath('data.average_margin', null)
            ->assertJsonPath('data.sales_this_month_cents', 0);
    }

    public function test_rejects_an_unknown_timezone_with_422(): void
    {
        $this->actingAs(Profile::factory()->create(), 'supabase')
            ->getJson('/api/v1/stats/summary?timezone=Mars/Olympus')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['timezone' => 'The timezone field must be a valid timezone.']);
    }

    public function test_returns_401_without_a_token(): void
    {
        $this->getJson('/api/v1/stats/summary')->assertUnauthorized();
    }
}
