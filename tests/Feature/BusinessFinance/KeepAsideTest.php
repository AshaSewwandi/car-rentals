<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\BusinessFinance\VehiclePlan;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\ReserveBalanceService;

class KeepAsideTest extends BusinessFinanceTestCase
{
    // "Now" is 15 June 2026 (see BusinessFinanceTestCase).

    public function test_insurance_due_next_month_is_split_over_the_months_left(): void
    {
        $this->v9792->update(['tracker_insurance_expires' => '2026-07-20']);

        $item = app(DashboardService::class)->upcomingPayments(12)
            ->first(fn ($i) => $i['type'] === 'insurance' && $i['vehicle'] === 'CAK 9792');

        $this->assertEqualsWithDelta(44000, $item['amount'], 0.001);
        $this->assertEqualsWithDelta(44000, $item['to_hold'], 0.001);
        $this->assertSame(2, $item['months_left']); // June + July
        $this->assertEqualsWithDelta(22000, $item['per_month'], 0.001);
    }

    public function test_reserve_balance_covers_the_earliest_payments_first(): void
    {
        $this->v9792->update(['tracker_insurance_expires' => '2026-07-20']);
        $this->v9010->update(['tracker_insurance_expires' => '2026-11-20']);
        $reserves = app(ReserveBalanceService::class);
        $fund = $reserves->funds()->firstWhere('key', 'insurance');
        $reserves->record(['reserve_fund_id' => $fund->id, 'type' => 'contribution', 'date' => '2026-06-01', 'amount' => 50000], null);

        $items = app(DashboardService::class)->upcomingPayments(12)->where('type', 'insurance')->keyBy('vehicle');

        $this->assertEqualsWithDelta(44000, $items['CAK 9792']['covered'], 0.001);
        $this->assertEqualsWithDelta(0, $items['CAK 9792']['to_hold'], 0.001);
        $this->assertEqualsWithDelta(6000, $items['CAK 9010']['covered'], 0.001);
        $this->assertEqualsWithDelta(47000, $items['CAK 9010']['to_hold'], 0.001);
    }

    public function test_remaining_lease_installments_are_listed(): void
    {
        $new = $this->vehicle('CBA 1234');
        $plan = VehiclePlan::create([
            'name' => 'Test', 'vehicle_price' => 1000000, 'down_payment' => 400000, 'monthly_installment' => 50000,
            'installment_months' => 3, 'expected_monthly_rent' => 70000, 'insurance_premium' => 0, 'licence_annual_cost' => 0,
        ]);
        $planner = app(GrowthPlanner::class);
        $planner->markPurchased($plan, ['vehicle_id' => $new->id, 'finance_start_date' => '2026-06-05', 'insurance_renewal_month' => 6, 'licence_renewal_month' => 9], null);
        $planner->recordInstallment($plan->fresh(), ['date' => '2026-06-05', 'amount' => 50000], null);

        $lease = app(DashboardService::class)->upcomingPayments(12)->where('type', 'finance')->values();

        $this->assertCount(2, $lease);
        $this->assertSame(['2026-07-05', '2026-08-05'], $lease->map(fn ($i) => $i['due']->toDateString())->all());
    }

    public function test_emergency_fund_suggests_the_largest_repair_and_reports_shortfall(): void
    {
        $this->cost($this->v8043, '2026-01-14', 'Axle replacement', 48500);
        $this->cost($this->v8043, '2026-03-01', 'Brake repair', 12800);
        $this->cost($this->v8043, '2026-01-02', 'Renewal full insurance', 90000); // not a repair

        $buffer = app(DashboardService::class)->emergencyBuffer();

        $this->assertFalse($buffer['is_set']);
        $this->assertEqualsWithDelta(50000, $buffer['target'], 0.001); // 48,500 rounded up to 5,000
        $this->assertEqualsWithDelta(50000, $buffer['short'], 0.001);

        $reserves = app(ReserveBalanceService::class);
        $fund = $reserves->funds()->firstWhere('key', 'emergency');
        $fund->update(['low_balance_threshold' => 75000]);
        $reserves->record(['reserve_fund_id' => $fund->id, 'type' => 'contribution', 'date' => '2026-06-01', 'amount' => 30000], null);

        $buffer = app(DashboardService::class)->emergencyBuffer();
        $this->assertTrue($buffer['is_set']);
        $this->assertEqualsWithDelta(45000, $buffer['short'], 0.001);
        $this->assertEqualsWithDelta(15000, $buffer['per_month'], 0.001);
    }

    public function test_simple_overview_is_the_default_and_full_details_are_one_click_away(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('business-finance.dashboard'))
            ->assertOk()
            ->assertSee('Keep this money aside')
            ->assertSee('Emergency fund for breakdowns')
            ->assertSee('Show full details')
            ->assertSee('CAK 8043')
            ->assertDontSee('CAV-3227');

        $this->actingAs($admin)->get(route('business-finance.dashboard', ['view' => 'full']))
            ->assertOk()
            ->assertSee('Money to keep aside')
            ->assertSee('Each vehicle');
    }

    public function test_savings_funds_page_has_a_simple_and_a_full_view(): void
    {
        $reserves = app(\App\Services\BusinessFinance\ReserveBalanceService::class);
        $emergency = $reserves->funds()->firstWhere('key', 'emergency');
        $reserves->record(['reserve_fund_id' => $emergency->id, 'type' => 'contribution', 'date' => '2026-06-10', 'amount' => 12000], null);

        $super = $this->user('super_admin');
        $this->actingAs($super)->get(route('business-finance.reserves.index'))
            ->assertOk()
            ->assertSee('Savings funds')
            ->assertSee('Put money in')
            ->assertSee('I used fund money for a bill')
            ->assertSee('Put in · Emergency')
            ->assertSee('12,000');

        $this->actingAs($super)->get(route('business-finance.reserves.index', ['view' => 'full']))
            ->assertOk()
            ->assertSee('Fund balances')
            ->assertSee('Simple view');

        // Admins can look but not record.
        $this->actingAs($this->user('admin'))->get(route('business-finance.reserves.index'))
            ->assertOk()
            ->assertDontSee('Record money in or out of a fund');
    }
}
