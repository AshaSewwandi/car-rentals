<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\BusinessFinance\ReserveMovement;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\ExpenseClassifier;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;
use App\Services\BusinessFinance\ReserveBalanceService;

class ProfitLossTest extends BusinessFinanceTestCase
{
    private function pl(Period $period, ?string $category = null): array
    {
        return app(ProfitLossService::class)->build((new BusinessVehicles())->all(), $period, $category);
    }

    public function test_months_without_repairs_show_no_repair_expense(): void
    {
        $this->cost($this->v9792, '2026-02-02', 'Engine tune-up and racer repair', 23000);

        $pl = $this->pl(new Period(2026));
        $march = $pl['monthly']['2026-03'];

        $this->assertEqualsWithDelta(0, $march['operating'], 0.001);
        $this->assertEqualsWithDelta(0, $march['cash_out'], 0.001);
        $this->assertSame([], $march['categories']);
        $this->assertEqualsWithDelta(23000, $pl['monthly']['2026-02']['operating'], 0.001);
        $this->assertCount(1, $pl['expenses']);
    }

    public function test_insurance_payment_is_cash_only_and_not_double_counted_in_management_pl(): void
    {
        $rental = $this->rental($this->v8043);
        $this->payment($rental, '2026-01', 60000, 60000, '2026-01-05');
        $this->cost($this->v8043, '2026-01-02', 'Renewal full insurance', 55000);

        $jan = $this->pl(new Period(2026, 1))['vehicles'][$this->v8043->id]['total'];

        // Cash View: the full premium left the bank in January.
        $this->assertEqualsWithDelta(55000, $jan['cash_out'], 0.001);
        $this->assertEqualsWithDelta(5000, $jan['cash_net'], 0.001);

        // Management P&L: only one month of allocation, the payment itself is not an operating cost.
        $this->assertEqualsWithDelta(0, $jan['operating'], 0.001);
        $this->assertEqualsWithDelta(55000 / 12, $jan['insurance_alloc'], 0.001);
        $this->assertEqualsWithDelta(5000 / 12, $jan['licence_alloc'], 0.001);
        $this->assertEqualsWithDelta(60000 - 55000 / 12 - 5000 / 12, $jan['mgmt_net'], 0.001);
    }

    public function test_full_year_allocations_equal_the_annual_amounts(): void
    {
        $year = $this->pl(new Period(2025))['total'];

        $this->assertEqualsWithDelta(55000 + 44000 + 53000, $year['insurance_alloc'], 0.001);
        $this->assertEqualsWithDelta(15000, $year['licence_alloc'], 0.001);
        $this->assertEqualsWithDelta(2160000, $year['target'], 0.001);
    }

    public function test_future_months_get_no_target_or_allocation(): void
    {
        // "Now" is 15 June 2026.
        $july = $this->pl(new Period(2026, 7))['total'];

        $this->assertEqualsWithDelta(0, $july['target'], 0.001);
        $this->assertEqualsWithDelta(0, $july['insurance_alloc'], 0.001);
        $this->assertEqualsWithDelta(0, $july['mgmt_net'], 0.001);
    }

    public function test_late_payment_is_earned_in_its_rent_month_and_received_in_its_paid_month(): void
    {
        $this->payment($this->rental($this->v9010), '2026-03', 60000, 60000, '2026-04-20');

        $pl = $this->pl(new Period(2026));

        $this->assertEqualsWithDelta(60000, $pl['monthly']['2026-03']['earned'], 0.001);
        $this->assertEqualsWithDelta(0, $pl['monthly']['2026-03']['cash_in'], 0.001);
        $this->assertEqualsWithDelta(60000, $pl['monthly']['2026-04']['cash_in'], 0.001);
        $this->assertEqualsWithDelta(0, $pl['monthly']['2026-04']['earned'], 0.001);
    }

    public function test_partial_and_overdue_payments(): void
    {
        $rental = $this->rental($this->v9792);
        $this->payment($rental, '2026-04', 60000, 40000, '2026-04-06');
        $this->payment($rental, '2026-05', 60000);
        $this->payment($rental, '2026-07', 60000); // not yet due

        $pl = $this->pl(new Period(2026));
        $statuses = $pl['payments']->pluck('bf_status', 'month')->all();

        $this->assertSame(['2026-04' => 'partial', '2026-05' => 'overdue', '2026-07' => 'pending'], $statuses);
        $this->assertEqualsWithDelta(20000 + 60000, $pl['total']['outstanding'], 0.001);
        $this->assertEqualsWithDelta(40000, $pl['total']['cash_in'], 0.001);
    }

    public function test_expected_income_uses_the_target_not_payments(): void
    {
        $this->payment($this->rental($this->v9010, 65000), '2026-05', 65000, 65000, '2026-05-05');

        $may = $this->pl(new Period(2026, 5))['vehicles'][$this->v9010->id]['total'];

        $this->assertEqualsWithDelta(60000, $may['target'], 0.001);
        $this->assertEqualsWithDelta(65000, $may['earned'], 0.001);
    }

    public function test_category_filter_only_narrows_the_expense_list(): void
    {
        $this->cost($this->v8043, '2026-02-02', 'Weel alignment', 2900);
        $this->cost($this->v8043, '2026-02-15', 'Left and right rack hand replacement', 23000);

        $pl = $this->pl(new Period(2026, 2), 'tyres');

        $this->assertCount(1, $pl['expenses']);
        $this->assertEqualsWithDelta(2900, $pl['filtered_expense_total'], 0.001);
        $this->assertEqualsWithDelta(25900, $pl['total']['operating'], 0.001);
    }

    public function test_reserve_movements_are_not_expenses_and_balances_reconcile(): void
    {
        $service = app(ReserveBalanceService::class);
        $funds = $service->funds()->keyBy('key');
        $funds['insurance']->update(['opening_balance' => 10000]);

        $service->record(['reserve_fund_id' => $funds['insurance']->id, 'type' => 'contribution', 'date' => '2026-02-01', 'amount' => 12666.67], null);
        $service->record(['reserve_fund_id' => $funds['insurance']->id, 'type' => 'withdrawal', 'date' => '2026-03-01', 'amount' => 5000], null);
        $service->record(['reserve_fund_id' => $funds['emergency']->id, 'to_fund_id' => $funds['insurance']->id, 'type' => 'transfer', 'date' => '2026-03-02', 'amount' => 1000], null);

        $line = $service->summary(new Period(2026))->firstWhere('fund.key', 'insurance');
        $this->assertEqualsWithDelta(10000, $line['opening'], 0.001);
        $this->assertEqualsWithDelta(10000 + 12666.67 + 1000 - 5000, $line['closing'], 0.001);
        $this->assertEqualsWithDelta(
            $line['opening'] + $line['contributions'] + $line['transfers_in'] - $line['withdrawals'] - $line['transfers_out'],
            $line['closing'],
            0.001
        );

        // None of it shows up as an expense or as cash movement.
        $pl = $this->pl(new Period(2026));
        $this->assertEqualsWithDelta(0, $pl['total']['cash_out'], 0.001);
        $this->assertEqualsWithDelta(0, $pl['total']['operating'], 0.001);

        // Deleting one side of a transfer removes both sides.
        $service->delete(ReserveMovement::where('type', 'transfer_in')->firstOrFail());
        $this->assertSame(0, ReserveMovement::whereNotNull('transfer_group')->count());
    }

    public function test_expense_classifier(): void
    {
        $cases = [
            'Renewal full insurance' => 'insurance',
            'Insurance: Renewal Insurance' => 'insurance',
            'Renewal licence' => 'licence',
            'new two tyre replacement' => 'tyres',
            'Weel alignment' => 'tyres',
            'Full service' => 'service',
            'T-belt replacement, change break oil and full service' => 'service',
            'GPS sim reload' => 'other',
            'break repair' => 'repairs',
            'Left-hand and right-hand axle replacement' => 'repairs',
        ];

        foreach ($cases as $description => $expected) {
            $this->assertSame($expected, ExpenseClassifier::classify($description), $description);
        }
    }

    public function test_late_rent_is_earned_in_its_rent_month_and_cash_in_the_month_received(): void
    {
        // April rent, due 5 April, paid 20 May (45 days late).
        $this->payment($this->rental($this->v8043), '2026-04', 60000, 60000, '2026-05-20');

        $april = $this->pl(new Period(2026, 4))['total'];
        $may = $this->pl(new Period(2026, 5));

        $this->assertEqualsWithDelta(60000, $april['earned'], 0.001);
        $this->assertEqualsWithDelta(0, $april['cash_in'], 0.001);

        $this->assertEqualsWithDelta(0, $may['total']['earned'], 0.001);
        $this->assertEqualsWithDelta(60000, $may['total']['cash_in'], 0.001);
        $this->assertEqualsWithDelta(60000, $may['total']['late_cash_in'], 0.001);

        // The May list shows the April payment, marked as late rent for an earlier month.
        $row = $may['payments']->first();
        $this->assertSame('2026-04', $row->month);
        $this->assertTrue($row->bf_paid_for_earlier_month);
        $this->assertSame(45, $row->bf_days_late);
        $this->assertSame('paid', $row->bf_status);
    }

    public function test_days_late_counts_to_today_while_unpaid_and_zero_when_on_time(): void
    {
        $this->assertSame(0, ProfitLossService::daysLate('2026-06-05', '2026-06-05', true, '2026-06-15'));
        $this->assertSame(0, ProfitLossService::daysLate('2026-06-05', '2026-06-01', true, '2026-06-15'));
        $this->assertSame(10, ProfitLossService::daysLate('2026-06-05', null, false, '2026-06-15'));
        $this->assertSame(0, ProfitLossService::daysLate('2026-06-20', null, false, '2026-06-15'));
    }
}
