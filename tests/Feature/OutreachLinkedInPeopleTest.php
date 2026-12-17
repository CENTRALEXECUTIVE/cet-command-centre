<?php

namespace Tests\Feature;

use App\Models\Prospect;
use App\Models\ProspectContact;
use App\Models\Setting;
use App\Models\User;
use App\Services\Outreach\CompaniesHouseClient;
use App\Services\Outreach\LinkedInOutreach;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Directors, 17 Dec 2026: find who books travel at each prospect (Companies House
 * officers + roles), then approach them on LinkedIn BY HAND. The system never
 * calls LinkedIn; it builds searches and drafts. No real API is called here.
 */
class OutreachLinkedInPeopleTest extends TestCase
{
    use RefreshDatabase;

    private function prospect(array $o = []): Prospect
    {
        return Prospect::create(array_merge([
            'company' => 'Melett Ltd', 'town' => 'Barnsley', 'dedupe_key' => Prospect::dedupeKey('Melett Ltd', 'Barnsley'),
            'fit_score' => 5, 'status' => 'new', 'angle' => 'overseas engineers and directors visiting Zenith Park',
        ], $o));
    }

    private function fakeCompaniesHouse(): void
    {
        Http::fake([
            'api.company-information.service.gov.uk/search/companies*' => Http::response(['items' => [
                ['company_number' => '01234567', 'title' => 'MELETT LIMITED', 'company_status' => 'active', 'address_snippet' => 'Zenith Park, Barnsley'],
            ]]),
            'api.company-information.service.gov.uk/company/01234567/officers*' => Http::response(['items' => [
                ['name' => 'SMITH, Jane Anne', 'officer_role' => 'director', 'appointed_on' => '2019-01-01'],
                ['name' => 'JONES, Old', 'officer_role' => 'director', 'resigned_on' => '2020-01-01'],
                ['name' => 'HOLDCO LIMITED', 'officer_role' => 'corporate-director'],
                ['name' => 'BROWN, Peter', 'officer_role' => 'secretary'],
            ]]),
        ]);
    }

    public function test_companies_house_finds_the_current_people_officers(): void
    {
        Setting::set('companies_house_key', 'test', 'string', 'integrations');
        $this->fakeCompaniesHouse();
        $p = $this->prospect();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('outreach.companies-house', $p))->assertRedirect();

        $p->refresh();
        $this->assertSame('01234567', $p->companies_house_number);
        $names = $p->contacts->pluck('name')->all();
        $this->assertSame(['Jane Anne Smith', 'Peter Brown'], $names, 'resigned and corporate officers left out');
        $this->assertSame('companies_house', $p->contacts->first()->source);
    }

    public function test_an_unsure_match_is_left_for_the_office_to_pick(): void
    {
        Setting::set('companies_house_key', 'test', 'string', 'integrations');
        Http::fake(['api.company-information.service.gov.uk/search/companies*' => Http::response(['items' => [
            ['company_number' => '999', 'title' => 'MELETT HOLDINGS LIMITED', 'company_status' => 'active', 'address_snippet' => 'x'],
        ]])]);
        $p = $this->prospect();

        $this->actingAs(User::factory()->admin()->create())->post(route('outreach.companies-house', $p))
            ->assertRedirect()->assertSessionHas('ch_matches');
        $this->assertNull($p->fresh()->companies_house_number);
        $this->assertCount(0, $p->fresh()->contacts);
    }

    public function test_drafts_are_short_personal_and_on_brand_and_nothing_calls_linkedin(): void
    {
        Http::fake();
        $p = $this->prospect();
        $c = ProspectContact::create(['prospect_id' => $p->id, 'name' => 'Jane Anne Smith', 'role' => 'Director']);
        $li = app(LinkedInOutreach::class);

        $note = $li->connectionNote($c->fresh('prospect'));
        $this->assertLessThanOrEqual(LinkedInOutreach::NOTE_LIMIT, mb_strlen($note));
        $this->assertStringStartsWith('Hi Jane,', $note);
        $msg = $li->followUpMessage($c->fresh('prospect'));
        $this->assertStringContainsString('Melett', $msg);
        $this->assertStringEndsWith('Kind regards,', $msg);
        foreach ([$note, $msg] as $t) {
            $this->assertDoesNotMatchRegularExpression('/directors? drive|owner[- ]run/i', $t);
        }
        $this->assertStringStartsWith('https://www.linkedin.com/search/results/people/?keywords=', $li->personSearchUrl($c->fresh('prospect')));
        Http::assertNothingSent();
    }

    public function test_the_office_tracks_each_approach_on_the_prospect_page(): void
    {
        $admin = User::factory()->admin()->create();
        $p = $this->prospect();

        $this->actingAs($admin)->post(route('outreach.contacts.store', $p), ['name' => 'Sarah Lee', 'role' => 'PA to the MD'])->assertRedirect();
        $c = $p->contacts()->first();
        $this->assertSame('to_find', $c->status);

        $this->actingAs($admin)->put(route('outreach.contacts.update', $c), [
            'linkedin_url' => 'https://www.linkedin.com/in/sarah-lee', 'status' => 'request_sent',
        ])->assertRedirect();
        $this->assertSame('request_sent', $c->fresh()->status);
        $this->assertDatabaseHas('prospect_activities', ['prospect_id' => $p->id, 'body' => 'LinkedIn — Sarah Lee: Connection request sent']);

        $this->actingAs($admin)->get(route('outreach.show', $p))->assertOk()
            ->assertSee('People to reach on LinkedIn')->assertSee('Sarah Lee')->assertSee('Copy note')
            ->assertSee('linkedin.com/in/sarah-lee', false);
    }

    public function test_bulk_command_uses_only_exact_matches(): void
    {
        Setting::set('companies_house_key', 'test', 'string', 'integrations');
        $this->fakeCompaniesHouse();
        $this->prospect();
        $this->prospect(['company' => 'Unknown Widgets', 'dedupe_key' => 'unknown|x']);

        $this->artisan('cet:outreach-find-directors')->expectsOutputToContain('Found directors for 1')->assertSuccessful();
        $this->assertSame(2, ProspectContact::count());
    }

    public function test_names_are_tidied(): void
    {
        $this->assertSame('Steven John Webster', CompaniesHouseClient::personName('WEBSTER, Steven John'));
        $this->assertSame('Anne Lee', CompaniesHouseClient::personName('Mrs LEE, Anne'));
    }

    public function test_the_reach_on_linkedin_view_lists_open_prospects_never_emailed(): void
    {
        $admin = User::factory()->admin()->create();
        $this->prospect(['company' => 'Never Emailed Co', 'dedupe_key' => 'never|x']);
        $this->prospect(['company' => 'Already Emailed Co', 'dedupe_key' => 'emailed|x', 'status' => 'emailed', 'last_contacted_at' => now()]);
        $this->prospect(['company' => 'Opted Out Co', 'dedupe_key' => 'dnc|x', 'status' => 'do_not_contact']);

        $this->actingAs($admin)->get(route('outreach.index', ['view' => 'linkedin']))->assertOk()
            ->assertSee('Reach on LinkedIn')
            ->assertSee('Never Emailed Co')->assertDontSee('Already Emailed Co')->assertDontSee('Opted Out Co');
    }
}
