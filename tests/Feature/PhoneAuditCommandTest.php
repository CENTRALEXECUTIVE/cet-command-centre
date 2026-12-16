<?php

namespace Tests\Feature;

use App\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** cet:phone-audit lists numbers saved in the old broken "(0)" form and changes nothing. */
class PhoneAuditCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_lists_broken_numbers_without_changing_them(): void
    {
        $bad = Customer::create(['name' => 'Irish Guest', 'phone' => '+3530850123456']);
        Customer::create(['name' => 'Fine', 'phone' => '+447800799157']);
        Customer::create(['name' => 'National', 'phone' => '07800 799157']);

        $this->artisan('cet:phone-audit')
            ->expectsOutputToContain('+353850123456')
            ->expectsOutputToContain('1 number(s) to check')
            ->assertSuccessful();

        $this->assertSame('+3530850123456', $bad->fresh()->phone, 'read-only: nothing changed');
    }

    public function test_it_says_so_when_all_is_well(): void
    {
        Customer::create(['name' => 'Fine', 'phone' => '+447800799157']);
        $this->artisan('cet:phone-audit')->expectsOutputToContain('No stored numbers need correcting')->assertSuccessful();
    }
}
