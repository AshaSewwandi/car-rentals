<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\BusinessFinance\OwnerDrawing;
use App\Models\BusinessFinance\ReserveMovement;
use App\Models\BusinessFinance\VehiclePlan;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;

class GrowthAndDrawingsTest extends BusinessFinanceTestCase
{
    private function plan(array $overrides = []): VehiclePlan
    {
        return VehiclePlan::create($overrides + [
            'name' => 'Test hatchback',
            'vehicle_price' => 3000000,
            'down_payment' => 900000,
            'monthly_installment' => 55000,
            'installment_months' => 48,
            'expected_monthly_rent' => 75000,
            'expected_monthly_running_cost' => 10000,
            'insurance_premium' => 60000,
            'licence_annual_cost' => 6000,
        ]);
    }

    private function pl(Period $period): array
    {
        return app(ProfitLossService::class)->build((new BusinessVehicles())->all(), $period);
    }

    public function test_plan_costs_and_monthly_picture(): void
    {
        $plan = $this->plan();
        $planner = app(GrowthPlanner::class);
        $e = $planner->evaluate($plan->load('payments'), $planner->analysis(), $planner->growthFund());

        $this->assertEqualsWithDelta(2100000, $e['financed'], 0.001);
        $this->assertEqualsWithDelta(2640000, $e['total_repayable'], 0.001);
        $this->assertEqualsWithDelta(540000, $e['total_interest'], 0.001);
        $this->assertEqualsWithDelta(11250, $e['interest_per_month'], 0.001);
        // 75,000 - 55,000 - 10,000 - 5,000 - 500
        $this->assertEqualsWithDelta(4500, $e['monthly_left_with_finance'], 0.001);
        $this->assertEqualsWithDelta(70500, $e['break_even_rent'], 0.001);
    }

    public function test_down_payment_saving_uses_growth_fund_and_its_monthly_target(): void
    {
        $reserves = app(ReserveBalanceService::class);
        $growth = $reserves->funds()->firstWhere('key', 'growth');
        $growth->update(['monthly_target' => 100000]);
        $reserves->record(['reserve_fund_id' => $growth->id, 'type' => 'contribution', 'date' => '2026-06-01', 'amount' => 300000], null);

        $planner = app(GrowthPlanner::class);
        $e = $planner->evaluate($this->plan()->load('payments'), $planner->analysis(), $planner->growthFund());

        $this->assertEqualsWithDelta(300000, $e['saved'], 0.001);
        $this->assertEqualsWithDelta(600000, $e['remaining_to_save'], 0.001);
        $this->assertSame(6, $e['months_to_save']);
        $this->assertSame('2026-12', $e['ready_date']->format('Y-m'));
    }

    public function test_purchase_adds_vehicle_from_its_start_month_and_takes_down_payment(): void
    {
        $new = $this->vehicle('CBA 1234');
        $plan = $this->plan();

        $this->actingAs($this->user('super_admin'))->post(route('business-finance.growth.plans.purchase', $plan), [
            'vehicle_id' => $new->id,
            'purchase_date' => '2026-05-20',
            'finance_start_date' => '2026-06-05',
            'insurance_renewal_month' => 5,
            'licence_renewal_month' => 9,
            'take_from_growth_fund' => 1,
        ])->assertSessionHasNoErrors();

        $this->assertContains($new->id, (new BusinessVehicles())->ids());
        $this->assertSame('purchased', $plan->fresh()->status);

        $withdrawal = ReserveMovement::where('type', 'withdrawal')->firstOrFail();
        $this->assertEqualsWithDelta(900000, (float) $withdrawal->amount, 0.001);

        // No target or allocation before it joined (June 2026).
        $pl = $this->pl(new Period(2026));
        $this->assertEqualsWithDelta(0, $pl['vehicles'][$new->id]['months']['2026-05']['target'], 0.001);
        $this->assertEqualsWithDelta(75000, $pl['vehicles'][$new->id]['months']['2026-06']['target'], 0.001);
        // A down payment is a reserve movement, not an expense.
        $this->assertEqualsWithDelta(0, $pl['total']['cash_out'], 0.001);
    }

    public function test_aqua_can_never_be_purchased_or_added(): void
    {
        $admin = $this->user('super_admin');

        $this->actingAs($admin)->post(route('business-finance.growth.plans.purchase', $this->plan()), [
            'vehicle_id' => $this->aqua->id, 'purchase_date' => '2026-06-01', 'finance_start_date' => '2026-06-05',
            'insurance_renewal_month' => 6, 'licence_renewal_month' => 9,
        ])->assertSessionHasErrors('vehicle_id');

        $this->actingAs($admin)->post(route('business-finance.renewals.vehicles.add'), [
            'vehicle_id' => $this->aqua->id, 'business_since' => '2026-06-01', 'monthly_rent_target' => 60000,
            'insurance_premium' => 0, 'insurance_renewal_month' => 6, 'licence_annual_cost' => 0, 'licence_renewal_month' => 9,
        ])->assertSessionHasErrors('vehicle_id');

        $this->assertNotContains($this->aqua->id, (new BusinessVehicles())->ids());
    }

    public function test_installment_is_cash_out_but_only_interest_reduces_profit(): void
    {
        $new = $this->vehicle('CBA 1234');
        $plan = $this->plan();
        $planner = app(GrowthPlanner::class);
        $planner->markPurchased($plan, [
            'vehicle_id' => $new->id, 'finance_start_date' => '2026-06-05',
            'insurance_renewal_month' => 6, 'licence_renewal_month' => 9,
        ], null);
        $planner->recordInstallment($plan->fresh(), ['date' => '2026-06-05', 'amount' => 55000], null);

        $june = $this->pl(new Period(2026, 6))['vehicles'][$new->id]['total'];

        $this->assertEqualsWithDelta(55000, $june['finance_paid'], 0.001);
        $this->assertEqualsWithDelta(-55000, $june['cash_net'], 0.001);
        $this->assertEqualsWithDelta(11250, $june['finance_interest'], 0.001);
        // -11,250 interest - 5,000 insurance share - 500 licence share
        $this->assertEqualsWithDelta(-16750, $june['mgmt_net'], 0.001);
    }

    public function test_owner_withdrawals_never_change_profit_or_cash_gain(): void
    {
        $this->payment($this->rental($this->v8043), '2026-05', 60000, 60000, '2026-05-05');
        $before = $this->pl(new Period(2026, 5))['total'];

        $planner = app(GrowthPlanner::class);
        $planner->recordDrawing(['date' => '2026-05-10', 'amount' => 25000, 'source' => 'cash', 'purpose' => 'Household'], null);

        $after = $this->pl(new Period(2026, 5))['total'];
        $this->assertEqualsWithDelta($before['mgmt_net'], $after['mgmt_net'], 0.001);
        $this->assertEqualsWithDelta($before['cash_net'], $after['cash_net'], 0.001);
        $this->assertEqualsWithDelta(25000, app(ProfitLossService::class)->ownerDrawings(new Period(2026, 5))->sum('amount'), 0.001);
    }

    public function test_withdrawal_from_a_reserve_reduces_that_fund_and_is_removed_together(): void
    {
        $reserves = app(ReserveBalanceService::class);
        $emergency = $reserves->funds()->firstWhere('key', 'emergency');
        $reserves->record(['reserve_fund_id' => $emergency->id, 'type' => 'contribution', 'date' => '2026-01-01', 'amount' => 50000], null);

        $drawing = app(GrowthPlanner::class)->recordDrawing([
            'date' => '2026-06-01', 'amount' => 20000, 'source' => 'reserve', 'reserve_fund_id' => $emergency->id, 'purpose' => 'Medical',
        ], null);

        $balance = fn () => $reserves->summary(new Period(2026))->firstWhere('fund.key', 'emergency')['current'];
        $this->assertEqualsWithDelta(30000, $balance(), 0.001);

        // The linked reserve withdrawal cannot be deleted on its own.
        $this->actingAs($this->user('super_admin'))
            ->delete(route('business-finance.reserves.movements.destroy', $drawing->reserve_movement_id))
            ->assertSessionHas('error');
        $this->assertEqualsWithDelta(30000, $balance(), 0.001);

        app(GrowthPlanner::class)->deleteDrawing($drawing);
        $this->assertSame(0, OwnerDrawing::count());
        $this->assertEqualsWithDelta(50000, $balance(), 0.001);
    }

    public function test_pages_load_and_only_super_admin_can_record(): void
    {
        $this->plan();
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('business-finance.growth.index'))->assertOk()
            ->assertSee('Grow the business')->assertSee('Test hatchback')->assertSee('Will its rent pay for it?')
            ->assertDontSee('CAV-3227')->assertDontSee('Plan a new vehicle');
        $this->actingAs($admin)->get(route('business-finance.growth.index', ['view' => 'full']))->assertOk()
            ->assertSee('How each vehicle is doing')->assertSee('Test hatchback')->assertDontSee('CAV-3227');
        $this->actingAs($this->user('super_admin'))->get(route('business-finance.growth.index'))->assertOk()
            ->assertSee('Plan a new vehicle');
        $this->actingAs($admin)->get(route('business-finance.drawings.index'))->assertOk();
        $this->actingAs($admin)->get(route('business-finance.dashboard'))->assertOk();

        $this->actingAs($admin)->post(route('business-finance.drawings.store'), [
            'date' => '2026-06-01', 'amount' => 1000, 'source' => 'cash', 'purpose' => 'Test',
        ])->assertForbidden();
        $this->actingAs($admin)->post(route('business-finance.growth.plans.store'), [])->assertForbidden();
    }

    public function test_all_year_means_the_whole_year_not_december_of_last_year(): void
    {
        $request = \Illuminate\Http\Request::create('/', 'GET', ['year' => 2026]);
        $request->merge(['month' => '']);
        $period = \App\Services\BusinessFinance\Period::fromRequest($request);

        $this->assertNull($period->month);
        $this->assertSame('2026-01-01', $period->start()->toDateString());
        $this->assertSame('2026-12-31', $period->end()->toDateString());
        $this->assertNull((new \App\Services\BusinessFinance\Period(2026, 0))->month);
    }

    public function test_personal_money_page_has_a_simple_and_a_full_view(): void
    {
        \App\Services\BusinessFinance\FreshStart::set('2026-06-01', 0);
        app(GrowthPlanner::class)->recordDrawing(['date' => '2026-06-10', 'amount' => 7500, 'source' => 'cash', 'purpose' => 'School fees'], null);
        $super = $this->user('super_admin');

        $this->actingAs($super)->get(route('business-finance.drawings.index'))
            ->assertOk()->assertSee('Personal money')->assertSee('School fees')
            ->assertSee('7,500')->assertSee('Safe to take now')->assertSee('I took money')->assertSee('I put money back');

        $this->actingAs($super)->get(route('business-finance.drawings.index', ['view' => 'full', 'year' => 2026, 'month' => '']))
            ->assertOk()->assertSee('Record a withdrawal')->assertSee('01 Jan 2026')->assertDontSee('01 Dec 2025');

        $this->actingAs($this->user('admin'))->get(route('business-finance.drawings.index'))
            ->assertOk()->assertDontSee('I put money back');
    }
}
