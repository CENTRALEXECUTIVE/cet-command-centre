<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer account balance (directors, 2 Dec 2026): money we hold as credit for a
 * customer (+) or money they owe us (−), e.g. a cancelled job kept as credit, a
 * price deposit paid ahead, or an unpaid soiling charge.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('customer_balance_entries')) {
            return;
        }
        Schema::create('customer_balance_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('customer_id');
            $table->decimal('amount', 10, 2);              // + credit we hold · − they owe us
            $table->string('reason', 255);
            $table->unsignedBigInteger('booking_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_balance_entries');
    }
};
