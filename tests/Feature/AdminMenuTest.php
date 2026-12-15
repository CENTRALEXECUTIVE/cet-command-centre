<?php

namespace Tests\Feature;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Support\AdminNav;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Directors, 15 Dec 2026: "a lot of unnecessary sections — they could be combined".
 * Pages doing the same job are one menu item with tabs; the menu is ordered by daily
 * use, shows "needs you" counts, can be searched, pinned and the phone bar chosen.
 * No page was removed — every old page is still one tap away.
 */
class AdminMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_is_combined_and_every_page_is_still_reachable(): void
    {
        $admin = User::factory()->admin()->create(['is_super_admin' => true]);
        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

        $count = substr_count($html, 'data-nav-key=');
        $this->assertLessThanOrEqual(28, $count, 'menu should be about 25 items, not ~47');
        foreach (['Invoices &amp; payments', 'Documents &amp; compliance', 'Outreach &amp; leads', 'Google &amp; SEO', 'Imports &amp; audit', 'Customise menu'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        // Calendar stays exactly where it was.
        $this->assertStringContainsString('href="'.route('calendar.index').'"', $html);

        // Every page from the old menu is a tab of some item.
        $tabRoutes = collect(AdminNav::itemsFor($admin))->flatMap(fn ($i) => collect($i['tabs'])->pluck('route'))->all();
        foreach (['compliance.index', 'driver-documents.index', 'driver.documents', 'cover-drivers.index', 'rotation.index',
            'vehicles.index', 'fleet-photos.index', 'customers.index', 'accounts.index', 'invoices.index', 'cover-invoices.index',
            'payments.index', 'pricing.index', 'waiting-list.index', 'outreach.index', 'enquiries.index', 'marketing.growth',
            'social.index', 'marketing.studio', 'review.index', 'marketing.ads', 'marketing.keywords', 'marketing.seo',
            'reports.profit', 'reports.owed', 'reports.revenue', 'reports.customers', 'reports.sources', 'reports.vat',
            'imports.index', 'booking-log.index', 'business-leads.index', 'audit.index', 'users.index', 'settings.hub',
            'web-widgets.index', 'notifications.index', 'gdpr.erasure', 'payroll.index', 'payroll.daily', 'calendar.index'] as $r) {
            $this->assertContains($r, $tabRoutes, $r);
        }
    }

    public function test_combined_pages_show_their_tabs(): void
    {
        $admin = User::factory()->admin()->create();
        $html = $this->actingAs($admin)->get(route('payments.index'))->assertOk()->getContent();

        $this->assertStringContainsString('class="page-tabs"', $html);
        $this->assertStringContainsString('href="'.route('cover-invoices.index').'"', $html);
        $this->assertStringContainsString('href="'.route('invoices.index').'"', $html);

        // A single page (Dispatch) gets no tab strip.
        $this->assertStringNotContainsString('class="page-tabs"',
            $this->actingAs($admin)->get(route('despatch.board'))->assertOk()->getContent());
    }

    public function test_unallocated_jobs_show_a_count_on_dispatch(): void
    {
        $admin = User::factory()->admin()->create();
        Booking::factory()->create(['status' => BookingStatus::Pending, 'driver_id' => null, 'pickup_at' => now()->addHours(5)]);
        Booking::factory()->create(['status' => BookingStatus::Pending, 'driver_id' => null, 'pickup_at' => now()->addDays(10)]);
        Cache::forget('admin_nav_badges');

        $this->assertSame(1, AdminNav::badges()['unallocated']);
        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/data-nav-key="dispatch".*?<span class="nav-badge"[^>]*>1<\/span>/s', $html);
    }

    public function test_search_finds_pages(): void
    {
        $admin = User::factory()->admin()->create();
        $groups = collect($this->actingAs($admin)->getJson(route('quick-search', ['q' => 'vat']))->assertOk()->json('groups'))->keyBy('label');

        $this->assertArrayHasKey('Pages', $groups->all());
        $this->assertSame(route('reports.vat'), $groups['Pages']['items'][0]['url']);

        $rot = collect($this->actingAs($admin)->getJson(route('quick-search', ['q' => 'rotation']))->json('groups'))->keyBy('label');
        $this->assertSame(route('rotation.index'), $rot['Pages']['items'][0]['url']);
    }

    public function test_director_can_pin_pages_and_choose_the_phone_bar(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('menu.customise'))->assertOk()->assertSee('Phone bottom bar');
        $this->actingAs($admin)->post(route('menu.update'), [
            'pins' => ['payroll', 'reports'],
            'bar' => ['dashboard', 'bookings', 'newbooking', 'payroll'],
        ])->assertRedirect(route('menu.customise'));

        $prefs = AdminNav::prefs($admin->fresh());
        $this->assertSame(['payroll', 'reports'], $prefs['pins']);
        $this->assertSame(['dashboard', 'bookings', 'newbooking', 'payroll'], $prefs['bar']);

        $html = $this->actingAs($admin)->get(route('dashboard'))->getContent();
        $this->assertStringContainsString('⭐ Pinned', $html);
        $this->assertMatchesRegularExpression('/class="tabbar".*?Payroll/s', $html);

        // Only changes what THAT director sees.
        $this->assertSame(AdminNav::DEFAULT_BAR, AdminNav::prefs($other)['bar']);
        $this->assertStringNotContainsString('⭐ Pinned', $this->actingAs($other)->get(route('dashboard'))->getContent());

        // Four different shortcuts are required.
        $this->actingAs($admin)->post(route('menu.update'), ['bar' => ['dashboard', 'dashboard', 'bookings', 'payroll']])
            ->assertSessionHasErrors();
    }

    public function test_drivers_keep_their_short_menu(): void
    {
        $driver = User::factory()->create(['role' => 'driver']);
        $html = $this->actingAs($driver)->get(route('driver.jobs'))->assertOk()->getContent();

        $this->assertStringNotContainsString('data-nav-key=', $html);
        $this->assertStringContainsString('My jobs', $html);
        $this->actingAs($driver)->get(route('menu.customise'))->assertForbidden();
    }
}
