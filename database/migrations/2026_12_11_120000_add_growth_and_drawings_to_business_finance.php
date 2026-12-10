<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive only: vehicle growth plans, finance installments, owner withdrawals,
 * and the ability to add a purchased vehicle to Business Finance.
 * Touches bf_* tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bf_vehicle_settings', function (Blueprint $table) {
            $table->boolean('added_manually')->default(false)->after('licence_renewal_month');
            $table->date('business_since')->nullable()->after('added_manually');
        });

        Schema::create('bf_vehicle_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('vehicle_price', 12, 2);
            $table->decimal('down_payment', 12, 2);
            $table->decimal('monthly_installment', 12, 2);
            $table->unsignedSmallInteger('installment_months');
            $table->decimal('expected_monthly_rent', 12, 2);
            $table->decimal('expected_monthly_running_cost', 12, 2)->nullable();
            $table->decimal('insurance_premium', 12, 2)->default(0);
            $table->decimal('licence_annual_cost', 12, 2)->default(0);
            $table->enum('status', ['planning', 'purchased', 'cancelled'])->default('planning');
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->date('finance_start_date')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bf_finance_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_plan_id')->constrained('bf_vehicle_plans')->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['vehicle_id', 'date']);
        });

        Schema::create('bf_owner_drawings', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->enum('source', ['cash', 'reserve'])->default('cash');
            $table->foreignId('reserve_fund_id')->nullable()->constrained('bf_reserve_funds')->nullOnDelete();
            $table->foreignId('reserve_movement_id')->nullable()->constrained('bf_reserve_movements')->nullOnDelete();
            $table->string('purpose');
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bf_owner_drawings');
        Schema::dropIfExists('bf_finance_payments');
        Schema::dropIfExists('bf_vehicle_plans');

        Schema::table('bf_vehicle_settings', function (Blueprint $table) {
            $table->dropColumn(['added_manually', 'business_since']);
        });
    }
};
