<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\BusinessFinance\ReserveMovement;
use App\Models\VehicleMaintenance;
use App\Services\BusinessFinance\ReserveBalanceService;

class RenewalTest extends BusinessFinanceTestCase
{
    public function test_mark_as_renewed_moves_the_date_adds_the_cost_and_uses_the_fund(): void
    {
        $this->v9010->forceFill(['tracker_insurance_expires' => '2026-05-25'])->save();
        $reserves = app(ReserveBalanceService::class);
        $fund = $reserves->funds()->firstWhere('key', 'insurance');
        $reserves->record(['reserve_fund_id' => $fund->id, 'type' => 'contribution', 'date' => '2026-06-01', 'amount' => 20000], null);

        $this->actingAs($this->user('super_admin'))
            ->post(route('business-finance.renewals.renewed', $this->v9010->id), [
                'type' => 'insurance', 'paid_date' => '2026-06-14', 'new_expiry' => '2027-05-25',
                'amount' => 53000, 'record_cost' => 1, 'from_fund' => 1,
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'rest came from business cash'));

        $this->assertSame('2027-05-25', $this->v9010->fresh()->tracker_insurance_expires->toDateString());

        $cost = VehicleMaintenance::query()->where('vehicle_id', $this->v9010->id)->sole();
        $this->assertSame('Insurance renewal', $cost->part_name);
        $this->assertEqualsWithDelta(53000, (float) $cost->amount, 0.001);

        // Only what the fund held is taken from it, and it is linked to the cost.
        $withdrawal = ReserveMovement::query()->where('type', 'withdrawal')->sole();
        $this->assertEqualsWithDelta(20000, (float) $withdrawal->amount, 0.001);
        $this->assertSame($cost->id, $withdrawal->vehicle_maintenance_id);
    }

    public function test_date_only_update_records_no_cost(): void
    {
        $this->actingAs($this->user('super_admin'))
            ->post(route('business-finance.renewals.renewed', $this->v8043->id), [
                'type' => 'licence', 'paid_date' => '2026-06-01', 'new_expiry' => '2027-06-01',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('2027-06-01', $this->v8043->fresh()->tracker_license_expires->toDateString());
        $this->assertSame(0, VehicleMaintenance::count());
        $this->assertSame(0, ReserveMovement::count());
    }

    public function test_only_super_admin_and_never_the_personal_vehicle(): void
    {
        $payload = ['type' => 'licence', 'paid_date' => '2026-06-01', 'new_expiry' => '2027-06-01'];

        $this->actingAs($this->user('admin'))
            ->post(route('business-finance.renewals.renewed', $this->v8043->id), $payload)->assertForbidden();
        $this->actingAs($this->user('super_admin'))
            ->post(route('business-finance.renewals.renewed', $this->aqua->id), $payload)->assertNotFound();
    }

    public function test_simple_and_full_pages_load(): void
    {
        $this->v9010->forceFill(['tracker_insurance_expires' => '2026-05-25'])->save();
        $super = $this->user('super_admin');

        $this->actingAs($super)->get(route('business-finance.renewals.index'))
            ->assertOk()->assertSee('Mark as renewed')->assertSee('Overdue since 25 May 2026')->assertDontSee('CAV-3227');
        $this->actingAs($super)->get(route('business-finance.renewals.index', ['view' => 'full']))
            ->assertOk()->assertSee('Per-vehicle settings')->assertSee('Simple view');
    }

    public function test_car_page_has_a_simple_and_a_full_view(): void
    {
        $this->payment($this->rental($this->v8043), '2026-05', 60000, 60000, '2026-06-03');
        $this->cost($this->v8043, '2026-06-08', 'Front brake pads', 8500);
        $super = $this->user('super_admin');

        // Simple view opens on this month (June 2026 in tests).
        $this->actingAs($super)->get(route('business-finance.vehicles.show', $this->v8043->id))
            ->assertOk()
            ->assertSee('June 2026')
            ->assertSee('Rent for May 2026')
            ->assertSee('Paid late')
            ->assertSee('Front brake pads')
            ->assertSee('late rent for earlier months')
            ->assertSee('Coming up for this car');

        $this->actingAs($super)->get(route('business-finance.vehicles.show', ['vehicle' => $this->v8043->id, 'view' => 'full']))
            ->assertOk()->assertSee('Month by month')->assertSee('Simple view');

        $this->actingAs($super)->get(route('business-finance.vehicles.show', $this->aqua->id))->assertNotFound();
    }
}
