<?php

namespace Tests\Feature;

use App\Models\Booking;
use Tests\TestCase;

/** Who booked it, the passenger line and discount codes are office-only (7 Dec 2026). */
class DriverNotesAdminLinesTest extends TestCase
{
    public function test_admin_lines_are_stripped_from_what_the_driver_sees(): void
    {
        $b = new Booking();
        $b->meta = ['driver_notes' => "Passenger: Jason Bowlin (+4126782928528) · Booked by Abi Atkin\nMeet & greet\nDiscount code: SAVE10"];
        $b->special_requests = "Booked by Abi Atkin. Please use the side entrance";

        $this->assertSame('Meet & greet', $b->driverReadNotes());
        $this->assertSame('Meet & greet', $b->driverSafeText($b->driverNotes()));
        $this->assertSame('Please use the side entrance', $b->driverFacing($b->special_requests));
        // The office still sees everything.
        $this->assertStringContainsString('Booked by Abi Atkin', $b->officeNotes());
    }

    public function test_a_note_that_is_only_admin_lines_shows_nothing_to_the_driver(): void
    {
        $b = new Booking();
        $b->meta = ['driver_notes' => 'Passenger: Jason Bowlin (07999888777) · Booked by Abi Atkin'];
        $b->special_requests = 'Passenger: Jason Bowlin (07999888777) · Booked by Abi Atkin';

        $this->assertNull($b->driverReadNotes());
        $this->assertNull($b->driverFacing($b->special_requests));
        $this->assertSame('', $b->driverSafeText($b->driverNotes())); // no "(notes via the office)" either
    }
}
