<?php

namespace Tests\Feature\BusinessFinance;

use App\Models\Customer;
use App\Models\Payment;
use App\Models\Rental;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Shared fixtures. Synthetic data only.
 *
 * Refuses to run unless the test database is car_rentals_test, so
 * RefreshDatabase can never wipe the development database.
 */
abstract class BusinessFinanceTestCase extends TestCase
{
    use RefreshDatabase;

    protected Vehicle $v8043;
    protected Vehicle $v9792;
    protected Vehicle $v9010;
    protected Vehicle $aqua;
    protected Customer $customer;

    protected function setUp(): void
    {
        if (getenv('DB_DATABASE') !== 'car_rentals_test') {
            $this->markTestSkipped('Business Finance tests only run against the car_rentals_test database (see phpunit.xml).');
        }

        parent::setUp();

        Carbon::setTestNow('2026-06-15 10:00:00');

        // Plates stored the way the live data stores them (space, not hyphen).
        $this->v8043 = $this->vehicle('CAK 8043');
        $this->v9792 = $this->vehicle('CAK 9792');
        $this->v9010 = $this->vehicle('CAK 9010');
        $this->aqua = $this->vehicle('CAV-3227', 'Toyota Aqua');

        $this->customer = Customer::forceCreate(['name' => 'Test Tenant']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function vehicle(string $plate, string $name = 'Suzuki Alto'): Vehicle
    {
        return Vehicle::forceCreate(['name' => $name, 'plate_no' => $plate, 'status' => 'rented']);
    }

    protected function rental(Vehicle $vehicle, float $rent = 60000): Rental
    {
        return Rental::forceCreate([
            'vehicle_id' => $vehicle->id,
            'customer_id' => $this->customer->id,
            'start_date' => '2025-01-01',
            'monthly_rent' => $rent,
            'status' => 'active',
        ]);
    }

    protected function payment(Rental $rental, string $month, float $amount, ?float $paid = null, ?string $paidDate = null): Payment
    {
        return Payment::forceCreate([
            'rental_id' => $rental->id,
            'month' => $month,
            'due_date' => $month . '-05',
            'amount' => $amount,
            'paid_amount' => $paid,
            'paid_date' => $paidDate,
            'method' => $paid !== null ? 'cash' : null,
            'status' => $paid !== null ? 'paid' : 'pending',
        ]);
    }

    protected function cost(Vehicle $vehicle, string $date, string $description, float $amount): VehicleMaintenance
    {
        return VehicleMaintenance::forceCreate([
            'vehicle_id' => $vehicle->id,
            'service_date' => $date,
            'part_name' => $description,
            'amount' => $amount,
        ]);
    }

    protected function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }
}
