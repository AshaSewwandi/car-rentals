<?php

namespace Tests\Feature\BusinessFinance;

use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\FreshStart;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;

class FreshStartTest extends BusinessFinanceTestCase
{
    // "Now" is 15 June 2026; the fresh start is 10 June 2026.

    protected function setUp(): void
    {
        parent::setUp();
        FreshStart::set('2026-06-10', 0);
    }

    private function pl(Period $period): array
    {
        return app(ProfitLossService::class)->build((new BusinessVehicles())->all(), $period);
    }

    public function test_only_money_from_the_fresh_start_date_counts(): void
    {
        $rental = $this->rental($this->v8043);
        $this->cost($this->v8043, '2026-06-02', 'Brake repair', 12000);   // before: history
        $this->cost($this->v8043, '2026-06-12', 'Full service', 15000);   // after: counts
        $this->payment($rental, '2026-06', 60000, 60000, '2026-06-11');  // after: counts

        $june = $this->pl(new Period(2026, 6))['total'];

        $this->assertEqualsWithDelta(15000, $june['cash_out'], 0.001);
        $this->assertEqualsWithDelta(60000, $june['cash_in'], 0.001);
        $this->assertEqualsWithDelta(60000 - 15000, $june['cash_net'], 0.001);
    }

    public function test_months_before_the_fresh_start_get_no_target_or_allocation(): void
    {
        $year = $this->pl(new Period(2026))['total'];

        // Only June counts (fresh start month); "now" is June so later months have not started.
        $this->assertEqualsWithDelta(3 * 60000, $year['target'], 0.001);
        $this->assertEqualsWithDelta((55000 + 44000 + 53000) / 12, $year['insurance_alloc'], 0.001);
    }

    public function test_old_rent_paid_after_the_fresh_start_is_new_cash_but_not_new_earnings(): void
    {
        $this->payment($this->rental($this->v9010), '2026-03', 60000, 60000, '2026-06-12');

        $june = $this->pl(new Period(2026, 6))['total'];
        $march = $this->pl(new Period(2026, 3))['total'];

        $this->assertEqualsWithDelta(60000, $june['cash_in'], 0.001);
        $this->assertEqualsWithDelta(0, $june['earned'], 0.001);
        // March is history: its figures are shown unchanged.
        $this->assertTrue($this->pl(new Period(2026, 3))['history']);
        $this->assertEqualsWithDelta(60000, $march['earned'], 0.001);
    }

    public function test_old_unpaid_rent_is_listed_separately_from_new_unpaid_rent(): void
    {
        $rental = $this->rental($this->v9792);
        $this->payment($rental, '2026-04', 60000);           // old, unpaid
        $this->payment($rental, '2026-06', 60000)->update(['due_date' => '2026-06-12']); // new, overdue

        $titles = collect(app(DashboardService::class)->alerts(collect()))->map(fn ($a) => [$a[1], $a[2]]);

        $this->assertTrue($titles->contains(fn ($a) => $a[0] === 'Outstanding rent' && str_contains($a[1], '1 rental payment')));
        $this->assertTrue($titles->contains(fn ($a) => str_starts_with($a[0], 'Old unpaid rent')));
    }

    public function test_business_cash_starts_from_opening_cash_and_splits_reserves(): void
    {
        FreshStart::set('2026-06-10', 5000);
        $this->payment($this->rental($this->v8043), '2026-06', 60000, 60000, '2026-06-11');
        $this->cost($this->v8043, '2026-06-12', 'Full service', 15000);
        $this->cost($this->v8043, '2026-05-01', 'Old repair', 99999); // history, ignored

        $planner = app(GrowthPlanner::class);
        $planner->recordDrawing(['date' => '2026-06-13', 'amount' => 10000, 'source' => 'cash', 'purpose' => 'Household'], null);

        $reserves = app(ReserveBalanceService::class);
        $emergency = $reserves->funds()->firstWhere('key', 'emergency');
        $reserves->record(['reserve_fund_id' => $emergency->id, 'type' => 'contribution', 'date' => '2026-06-14', 'amount' => 20000], null);

        $cash = app(DashboardService::class)->businessCash();

        // 5,000 + 60,000 - 15,000 - 10,000
        $this->assertEqualsWithDelta(40000, $cash['cash'], 0.001);
        $this->assertEqualsWithDelta(20000, $cash['reserves'], 0.001);
        $this->assertEqualsWithDelta(20000, $cash['free'], 0.001);
    }

    public function test_saving_rate_ignores_history_before_the_fresh_start(): void
    {
        // Big old cash gain in May must not count as savings ability.
        $this->payment($this->rental($this->v8043), '2026-05', 60000, 60000, '2026-05-05');

        $analysis = app(GrowthPlanner::class)->analysis();

        $this->assertSame(0, $analysis['saving_months']);
        $this->assertEqualsWithDelta(0, $analysis['avg_monthly_cash_kept'], 0.001);
    }

    public function test_only_super_admin_can_set_a_fresh_start_and_not_in_the_future(): void
    {
        $this->actingAs($this->user('admin'))
            ->put(route('business-finance.fresh-start.update'), ['start_date' => '2026-06-01', 'opening_cash' => 0])
            ->assertForbidden();

        $super = $this->user('super_admin');
        $this->actingAs($super)
            ->put(route('business-finance.fresh-start.update'), ['start_date' => '2026-07-01', 'opening_cash' => 0])
            ->assertSessionHasErrors('start_date');

        $this->actingAs($super)
            ->put(route('business-finance.fresh-start.update'), ['start_date' => '2026-06-01', 'opening_cash' => 2500])
            ->assertRedirect(route('business-finance.dashboard'));
        $this->assertSame('2026-06-01', FreshStart::date()->toDateString());
        $this->assertEqualsWithDelta(2500, FreshStart::openingCash(), 0.001);

        $this->actingAs($super)->get(route('business-finance.dashboard'))
            ->assertOk()->assertSee('Business cash since the fresh start');
        $this->actingAs($super)->get(route('business-finance.dashboard', ['year' => 2026, 'month' => 3]))
            ->assertOk()->assertSee('History');
    }
}
