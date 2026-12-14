<?php

use App\Models\VehicleType;
use Illuminate\Database\Migrations\Migration;

/**
 * Directors, 14 Dec 2026: add S Class as a vehicle type for the OFFICE only —
 * customers (website, widget, corporate portal) never see it. Priced by hand.
 * Skipped under testing (tests create it themselves).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('testing')) {
            return;
        }

        VehicleType::ensureSClass();
    }

    public function down(): void
    {
        // Left in place: bookings may already use it.
    }
};
