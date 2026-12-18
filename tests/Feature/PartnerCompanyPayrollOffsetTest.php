<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\CoverDriver;
use App\Models\User;
use Database\Seeders\VehicleTypeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Directors, 18 Dec 2026: Silverline's drivers (Naveed, Hamza Mazhar) do jobs for us and
 * Silverline owes us for cover jobs. Their pay goes to Silverline, less what it owes us,
 * shown on the statement we send.
 */
class PartnerCompanyPayrollOffsetTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Booking $a;

    private Booking $b;

    private Booking $cover1;

    private Booking $cover2;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(VehicleTypeSeeder::class);
        $this->admin = User::factory()->admin()->create();
        $naveed = User::factory()->create(['role' => 'driver', 'name' => 'Naveed Mazhar']);
        $hamza = User::factory()->create(['role' => 'driver', 'name' => 'Hamza Mazhar']);
        CoverDriver::create(['user_id' => $naveed->id, 'name' => 'Naveed Mazhar', 'vehicle' => 'Mercedes EQS', 'company' => 'Silverline', 'is_active' => true]);
        CoverDriver::create(['user_id' => $hamza->id, 'name' => 'Hamza Mazhar', 'vehicle' => 'Mercedes EQS', 'company' => 'Silverline', 'is_active' => true]);
        Booking::forgetDriverCompanies();

        $job = fn (User $d, float $pay) => Booking::factory()->create(['driver_id' => $d->id, 'status' => BookingStatus::Complete,
            'pickup_at' => Carbon::parse('2026-12-10 09:00'), 'meta' => ['payroll' => ['pay' => $pay, 'paid' => 0, 'history' => []]]]);
        $this->a = $job($naveed, 200);
        $this->b = $job($hamza, 150);

        $cover = fn (float $amt, string $at) => Booking::factory()->create(['status' => BookingStatus::Complete, 'pickup_at' => Carbon::parse($at),
            'meta' => ['cover_for' => ['name' => 'Silverline Ltd', 'amount' => $amt]]]);
        $this->cover1 = $cover(60, '2026-12-05 20:30');
        $this->cover2 = $cover(130, '2026-12-08 09:00');
    }

    public function test_silverline_drivers_are_paid_to_one_silverline_card_less_what_it_owes_us(): void
    {
        $this->assertSame('Silverline', $this->a->fresh()->payrollPayeeName());
        $this->assertSame('Silverline', $this->b->fresh()->payrollPayeeName());

        $res = $this->actingAs($this->admin)->get(route('payroll.index', ['from' => '2026-12-01', 'to' => '2026-12-31']))->assertOk();
        $res->assertSee('less £190.00 they owe us')->assertSee('pay £160.00');
        // The statement lists each cover job and the net.
        $res->assertSee('Less what Silverline owes us', false)->assertSee($this->cover1->reference)->assertSee('To pay now: £160.00', false);
    }

    public function test_mark_all_paid_settles_their_cover_jobs_by_offset(): void
    {
        $this->actingAs($this->admin)->post(route('payroll.mark-driver-paid'), ['payee' => 'Silverline', 'from' => '2026-12-01', 'to' => '2026-12-31'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'pay them £160.00'));
        $this->assertTrue($this->cover1->fresh()->isCoverPaid());
        $this->assertTrue($this->cover2->fresh()->isCoverPaid());
        $this->assertSame('offset', $this->cover1->fresh()->coverPaidInfo()['provider']);
        $this->assertEqualsWithDelta(0.0, $this->a->fresh()->driverPayRemaining(), 0.01);
    }

    public function test_never_offsets_more_than_we_are_paying(): void
    {
        $this->b->delete();
        $this->a->forceFill(['meta' => ['payroll' => ['pay' => 100, 'paid' => 0, 'history' => []]]])->save();
        $this->actingAs($this->admin)->post(route('payroll.mark-driver-paid'), ['payee' => 'Silverline', 'from' => '2026-12-01', 'to' => '2026-12-31']);
        $this->assertTrue($this->cover1->fresh()->isCoverPaid(), '£60 fits in £100');
        $this->assertFalse($this->cover2->fresh()->isCoverPaid(), '£130 does not: still owed');
    }

    public function test_our_own_drivers_are_unchanged(): void
    {
        $own = User::factory()->create(['role' => 'driver', 'name' => 'Kash Ahmed']);
        $j = Booking::factory()->create(['driver_id' => $own->id, 'status' => BookingStatus::Complete, 'pickup_at' => Carbon::parse('2026-12-10 09:00'),
            'meta' => ['payroll' => ['pay' => 90, 'paid' => 0, 'history' => []]]]);
        $this->assertSame('Kash Ahmed', $j->payrollPayeeName());
        $this->assertTrue(Booking::sameCompany('Silverline Ltd', 'silverline'));
        $this->assertFalse(Booking::sameCompany('Silverline', 'Kash Ahmed'));
    }

    public function test_directory_saves_the_company(): void
    {
        $this->actingAs($this->admin)->post(route('cover-drivers.store'), ['name' => 'New Partner Driver', 'company' => 'Acme Cars']);
        $this->assertSame('Acme Cars', CoverDriver::firstWhere('name', 'New Partner Driver')->company);
    }
}
