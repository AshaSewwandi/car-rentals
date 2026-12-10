<?php

namespace Tests\Feature\BusinessFinance;

use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\Period;
use App\Services\BusinessFinance\ProfitLossService;

class VehicleIsolationTest extends BusinessFinanceTestCase
{
    public function test_only_the_three_business_vehicles_are_selected_in_config_order(): void
    {
        $plates = app(BusinessVehicles::class)->all()->pluck('plate_no')->all();

        $this->assertSame(['CAK 8043', 'CAK 9792', 'CAK 9010'], $plates);
    }

    public function test_personal_aqua_is_excluded_even_if_added_to_the_business_list(): void
    {
        config(['business_finance.vehicles.CAV-3227' => config('business_finance.vehicles.CAK-8043')]);

        $ids = (new BusinessVehicles())->ids();

        $this->assertNotContains($this->aqua->id, $ids);
        $this->assertCount(3, $ids);
    }

    public function test_aqua_income_and_costs_never_reach_business_totals(): void
    {
        $this->payment($this->rental($this->aqua), '2026-05', 90000, 90000, '2026-05-05');
        $this->cost($this->aqua, '2026-05-10', 'Full service', 25000);
        $this->payment($this->rental($this->v8043), '2026-05', 60000, 60000, '2026-05-05');

        $pl = app(ProfitLossService::class)->build(app(BusinessVehicles::class)->all(), new Period(2026, 5));

        $this->assertEqualsWithDelta(60000, $pl['total']['cash_in'], 0.001);
        $this->assertEqualsWithDelta(0, $pl['total']['cash_out'], 0.001);
        $this->assertArrayNotHasKey($this->aqua->id, $pl['vehicles']);
    }

    public function test_dashboard_never_shows_the_aqua(): void
    {
        $this->payment($this->rental($this->aqua), '2026-06', 90000, 90000, '2026-06-05');

        $response = $this->actingAs($this->user('admin'))->get(route('business-finance.dashboard', ['year' => 2026, 'month' => '']));

        $response->assertOk()
            ->assertSee('CAK 8043')
            ->assertSee('CAK 9010')
            ->assertDontSee('CAV-3227')
            ->assertDontSee('90,000');
    }

    public function test_aqua_detail_page_is_not_found(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get(route('business-finance.vehicles.show', $this->v8043->id))->assertOk();
        $this->actingAs($admin)->get(route('business-finance.vehicles.show', $this->aqua->id))->assertNotFound();
    }

    public function test_aqua_cannot_be_picked_in_the_dashboard_vehicle_filter(): void
    {
        $this->actingAs($this->user('admin'))
            ->get(route('business-finance.dashboard', ['vehicle' => $this->aqua->id]))
            ->assertSessionHasErrors('vehicle');
    }

    public function test_only_admins_can_open_business_finance(): void
    {
        foreach (['customer', 'customer_portal', 'partner'] as $role) {
            $this->actingAs($this->user($role))->get(route('business-finance.dashboard'))->assertForbidden();
        }

        $this->actingAs($this->user('super_admin'))->get(route('business-finance.dashboard'))->assertOk();
        $this->actingAs($this->user('super_admin'))->get(route('business-finance.reserves.index'))->assertOk();
        $this->actingAs($this->user('super_admin'))->get(route('business-finance.renewals.index'))->assertOk();
    }

    public function test_only_super_admin_can_change_settings(): void
    {
        $payload = [
            'monthly_rent_target' => 65000, 'insurance_premium' => 50000, 'insurance_renewal_month' => 1,
            'licence_annual_cost' => 5000, 'licence_renewal_month' => 9,
        ];

        $this->actingAs($this->user('admin'))
            ->put(route('business-finance.renewals.settings.update', $this->v8043->id), $payload)
            ->assertForbidden();

        $this->actingAs($this->user('super_admin'))
            ->put(route('business-finance.renewals.settings.update', $this->v8043->id), $payload)
            ->assertRedirect();

        $this->assertSame(65000.0, (new BusinessVehicles())->find($this->v8043->id)->bf_settings['monthly_rent_target']);

        $this->actingAs($this->user('super_admin'))
            ->put(route('business-finance.renewals.settings.update', $this->aqua->id), $payload)
            ->assertNotFound();
    }

    public function test_existing_all_vehicles_dashboard_still_loads(): void
    {
        $this->actingAs($this->user('admin'))->get(route('dashboard'))->assertOk();
    }
}
