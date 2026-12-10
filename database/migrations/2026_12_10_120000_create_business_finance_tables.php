<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: new bf_* tables for the Business Finance module.
 * No existing table or row is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bf_vehicle_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->unique()->constrained('vehicles')->cascadeOnDelete();
            $table->decimal('monthly_rent_target', 12, 2);
            $table->decimal('insurance_premium', 12, 2);
            $table->unsignedTinyInteger('insurance_renewal_month');
            $table->decimal('licence_annual_cost', 12, 2);
            $table->unsignedTinyInteger('licence_renewal_month');
            $table->timestamps();
        });

        Schema::create('bf_reserve_funds', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->unique();
            $table->string('name');
            $table->decimal('opening_balance', 12, 2)->default(0);
            $table->date('opening_date')->nullable();
            $table->decimal('monthly_target', 12, 2)->nullable();
            $table->decimal('low_balance_threshold', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('bf_reserve_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reserve_fund_id')->constrained('bf_reserve_funds')->cascadeOnDelete();
            $table->date('date');
            $table->enum('type', ['contribution', 'withdrawal', 'transfer_in', 'transfer_out']);
            $table->decimal('amount', 12, 2);
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->foreignId('vehicle_maintenance_id')->nullable()->constrained('vehicle_maintenances')->nullOnDelete();
            $table->uuid('transfer_group')->nullable()->index();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['reserve_fund_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bf_reserve_movements');
        Schema::dropIfExists('bf_reserve_funds');
        Schema::dropIfExists('bf_vehicle_settings');
    }
};
