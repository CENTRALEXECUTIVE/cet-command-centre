<?php

use App\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Follow-up to the Claire Green merge (4 Dec 2026): a retired "(merged into #N)" record
 * kept its phone (so a phone match could land on it) and its website login (lost with
 * its email). Move the login to the live record and take the phone off the retired one.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }
        try {
            foreach (Customer::where('name', 'like', '%(merged into #%')->get() as $old) {
                $live = $old->canonical();
                if ($live->id === $old->id) {
                    continue;
                }
                if (Customer::passwordLoginAvailable() && filled($old->getRawOriginal('password')) && blank($live->getRawOriginal('password'))) {
                    DB::table('customers')->where('id', $live->id)->update(['password' => $old->getRawOriginal('password')]);
                }
                DB::table('customers')->where('id', $old->id)->update(['phone' => null]);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('merged customer fix skipped: '.$e->getMessage());
        }
    }

    public function down(): void {}
};
