<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Directors, 18 Dec 2026: "no one owes us anything at the moment, only Silverline".
 * Until today there was no way to mark a monthly account invoice paid, so every old
 * one read unpaid and the new overdue check alerted on them (JELD-WEN). Mark every
 * account invoice issued before today paid (except any for Silverline), its jobs paid
 * too, and clear the overdue alerts it raised. No emails. Cover invoices untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('invoices')) {
            return;
        }

        $silverline = DB::table('corporate_accounts')->whereRaw('LOWER(name) LIKE ?', ['%silver%line%'])->pluck('id');
        $ids = DB::table('invoices')->whereIn('status', ['issued', 'overdue'])
            ->whereDate('issued_at', '<', '2026-12-18')
            ->whereNotIn('corporate_account_id', $silverline)
            ->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        DB::table('invoices')->whereIn('id', $ids)->update(['status' => 'paid', 'paid_at' => '2026-12-18', 'updated_at' => now()]);
        $bookingIds = DB::table('invoice_items')->whereIn('invoice_id', $ids)->pluck('booking_id');
        DB::table('bookings')->whereIn('id', $bookingIds)->where('payment_status', 'invoiced')->update(['payment_status' => 'paid']);

        if (Schema::hasTable('watchdog_events')) {
            DB::table('watchdog_events')->where('event_type', 'invoice_overdue')->whereNull('acknowledged_at')
                ->update(['acknowledged_at' => now()]);
        }
    }

    public function down(): void {}
};
