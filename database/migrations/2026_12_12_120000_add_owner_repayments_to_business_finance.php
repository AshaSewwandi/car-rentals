<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Owner repayments: money the owner puts back into the business after a
 * personal withdrawal (in full or in part). Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bf_owner_drawings', function (Blueprint $table) {
            // A withdrawal the owner means to put back (a loan from the business).
            $table->boolean('to_repay')->default(false)->after('purpose');
        });

        Schema::create('bf_owner_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_drawing_id')->nullable()->constrained('bf_owner_drawings')->nullOnDelete();
            $table->date('date');
            $table->decimal('amount', 12, 2);
            $table->enum('destination', ['cash', 'reserve'])->default('cash');
            $table->foreignId('reserve_fund_id')->nullable()->constrained('bf_reserve_funds')->nullOnDelete();
            $table->foreignId('reserve_movement_id')->nullable()->constrained('bf_reserve_movements')->nullOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bf_owner_repayments');

        Schema::table('bf_owner_drawings', function (Blueprint $table) {
            $table->dropColumn('to_repay');
        });
    }
};
