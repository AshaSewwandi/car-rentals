<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\GpsLog;
use App\Services\BusinessFinance\BusinessVehicles;
use App\Services\BusinessFinance\DashboardService;
use App\Services\BusinessFinance\ServiceSchedule;
use Carbon\CarbonImmutable;

/** Services follow the DAGPS KM Logs Service Tracker. "Now" is 15 June 2026. */
class ServiceScheduleTest extends BusinessFinanceTestCase
{
    private function schedule($vehicle): array
    {
        return (new ServiceSchedule())->forVehicle((new BusinessVehicles())->find($vehicle->id));
    }

    private function alerts(): \Illuminate\Support\Collection
    {
        return collect(app(DashboardService::class)->alerts(collect()))->mapWithKeys(fn ($a) => [$a[1] => $a[2]]);
    }

    private function markService($vehicle, string $date): void
    {
        GpsLog::create(['vehicle_id' => $vehicle->id, 'log_date' => $date, 'opening_km' => 0, 'closing_km' => 0,
            'source' => 'manual', 'note' => 'Service: Full service | Cost: 15000']);
    }

    private function logKm($vehicle, string $from, int $days, float $kmPerDay): void
    {
        $d = CarbonImmutable::parse($from);
        foreach (range(0, $days - 1) as $i) {
            GpsLog::create(['vehicle_id' => $vehicle->id, 'log_date' => $d->addDays($i)->toDateString(),
                'opening_km' => 0, 'closing_km' => $kmPerDay, 'source' => 'manual']);
        }
    }

    public function test_overdue_by_km_like_the_dagps_service_tracker(): void
    {
        $this->markService($this->v8043, '2026-05-01');
        $this->logKm($this->v8043, '2026-05-02', 44, 200); // 8,800 km, last log 14 Jun

        $s = $this->schedule($this->v8043);
        $this->assertSame('2026-05-01', $s['last_date']->toDateString());
        $this->assertSame('Full service', $s['last_type']);
        $this->assertEqualsWithDelta(8800, $s['km_since'], 0.001);
        $this->assertSame('2026-06-14', $s['next']->toDateString()); // latest log date once overdue
        $this->assertTrue($s['overdue']);
        $this->assertStringContainsString('8,800 of 5,000 km', $this->alerts()['Service overdue - CAK 8043']);
    }

    public function test_uses_the_vehicles_own_km_interval_and_projects_the_date(): void
    {
        $this->v9792->forceFill(['tracker_maintenance_mileage' => 10000])->save();
        $this->markService($this->v9792, '2026-05-01');
        $this->logKm($this->v9792, '2026-05-02', 44, 200); // 8,800 of 10,000 km

        $s = $this->schedule($this->v9792);
        $this->assertSame(10000, $s['interval_km']);
        $this->assertEqualsWithDelta(1200, $s['remaining_km'], 0.001);
        $this->assertSame('2026-06-20', $s['next']->toDateString()); // 14 Jun + 1,200 / 200 days
        $this->assertFalse($s['overdue']);
        $this->assertArrayHasKey('Service due - CAK 9792', $this->alerts()->all());
    }

    public function test_without_km_logs_since_the_service_the_date_is_estimated(): void
    {
        $this->markService($this->v9010, '2026-04-01');

        $s = $this->schedule($this->v9010);
        $this->assertSame('date', $s['basis']);
        $this->assertSame('2026-07-01', $s['next']->toDateString());
    }

    public function test_cars_without_a_mark_and_newer_maintenance_services_are_flagged(): void
    {
        $this->markService($this->v8043, '2026-01-10');
        $this->cost($this->v8043, '2026-05-20', 'Full service', 15000);

        $alerts = $this->alerts();
        $this->assertArrayHasKey('No service marked - CAK 9010', $alerts->all());
        $this->assertArrayNotHasKey('No service marked - CAV-3227', $alerts->all());
        $this->assertStringContainsString('20 May 2026 is on the Maintenance page but not marked on DAGPS KM Logs', $alerts['Service overdue - CAK 8043']);
    }

    public function test_car_page_shows_the_service_tracker(): void
    {
        $this->markService($this->v8043, '2026-05-01');
        $this->logKm($this->v8043, '2026-05-02', 10, 100);

        $this->actingAs($this->user('super_admin'))->get(route('business-finance.vehicles.show', $this->v8043->id))
            ->assertOk()->assertSee('Next service')->assertSee('1,000 of 5,000 km driven')->assertSee('Open DAGPS KM Logs');
    }
}
