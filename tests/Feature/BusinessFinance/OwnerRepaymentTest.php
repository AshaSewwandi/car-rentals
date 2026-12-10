<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\BusinessFinance\OwnerDrawing;
use App\Models\BusinessFinance\OwnerRepayment;
use App\Models\BusinessFinance\ReserveMovement;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\FreshStart;
use App\Services\BusinessFinance\GrowthPlanner;
use App\Services\BusinessFinance\ReserveBalanceService;

class OwnerRepaymentTest extends BusinessFinanceTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        FreshStart::set('2026-06-01', 50000);
    }

    private function loan(float $amount = 30000, string $source = 'cash', ?int $fundId = null): OwnerDrawing
    {
        return app(GrowthPlanner::class)->recordDrawing([
            'date' => '2026-06-05', 'amount' => $amount, 'source' => $source,
            'reserve_fund_id' => $fundId, 'purpose' => 'Hospital', 'to_repay' => 1,
        ], null);
    }

    public function test_part_repayment_raises_business_cash_and_leaves_the_rest_owed(): void
    {
        $loan = $this->loan();
        $super = $this->user('super_admin');

        $this->actingAs($super)->post(route('business-finance.drawings.repayments.store'), [
            'owner_drawing_id' => $loan->id, 'date' => '2026-06-12', 'amount' => 10000, 'destination' => 'cash',
        ])->assertSessionHasNoErrors();

        $this->assertEqualsWithDelta(20000, $loan->fresh('repayments')->outstanding(), 0.001);

        // 50,000 opening - 30,000 taken + 10,000 put back
        $cash = app(DashboardService::class)->businessCash();
        $this->assertEqualsWithDelta(30000, $cash['cash'], 0.001);
        $this->assertEqualsWithDelta(20000, $cash['drawings'], 0.001);

        $this->actingAs($super)->get(route('business-finance.drawings.index'))
            ->assertOk()->assertSee('Still to put back')->assertSee('LKR 20,000 left')->assertSee('Put back · Hospital');
    }

    public function test_cannot_put_back_more_than_is_owed_on_a_loan(): void
    {
        $loan = $this->loan(5000);

        $this->actingAs($this->user('super_admin'))->post(route('business-finance.drawings.repayments.store'), [
            'owner_drawing_id' => $loan->id, 'date' => '2026-06-12', 'amount' => 6000, 'destination' => 'cash',
        ])->assertSessionHasErrors('amount');

        $this->assertSame(0, OwnerRepayment::count());
    }

    public function test_money_taken_from_a_fund_can_go_back_into_that_fund(): void
    {
        $reserves = app(ReserveBalanceService::class);
        $emergency = $reserves->funds()->firstWhere('key', 'emergency');
        $reserves->record(['reserve_fund_id' => $emergency->id, 'type' => 'contribution', 'date' => '2026-06-02', 'amount' => 40000], null);
        $balance = fn () => (float) $reserves->summary(new \App\Services\BusinessFinance\Period(2026))->firstWhere('fund.key', 'emergency')['current'];

        $loan = $this->loan(25000, 'reserve', $emergency->id);
        $this->assertEqualsWithDelta(15000, $balance(), 0.001);

        $planner = app(GrowthPlanner::class);
        $repayment = $planner->recordRepayment([
            'owner_drawing_id' => $loan->id, 'date' => '2026-06-14', 'amount' => 25000,
            'destination' => 'reserve', 'reserve_fund_id' => $emergency->id,
        ], null);
        $this->assertEqualsWithDelta(40000, $balance(), 0.001);
        $this->assertSame(0.0, $loan->fresh('repayments')->outstanding());

        // The fund entry can only be removed from the Personal Money page.
        $this->actingAs($this->user('super_admin'))
            ->delete(route('business-finance.reserves.movements.destroy', $repayment->reserve_movement_id))
            ->assertSessionHas('error');

        $planner->deleteRepayment($repayment);
        $this->assertEqualsWithDelta(15000, $balance(), 0.001);
        $this->assertSame(0, ReserveMovement::where('type', 'contribution')->where('note', 'Owner put money back')->count());
    }

    public function test_only_super_admin_can_record_money_put_back(): void
    {
        $this->actingAs($this->user('admin'))->post(route('business-finance.drawings.repayments.store'), [
            'date' => '2026-06-12', 'amount' => 1000, 'destination' => 'cash',
        ])->assertForbidden();
    }
}
