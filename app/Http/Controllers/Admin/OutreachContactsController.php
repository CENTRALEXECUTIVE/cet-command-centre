<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Prospect;
use App\Models\ProspectContact;
use App\Services\Outreach\CompaniesHouseClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * People to reach at a prospect, approached on LinkedIn by hand (directors,
 * 17 Dec 2026): find the officers on Companies House, add the roles that book
 * travel (PA, Commercial Director, Office Manager…), track each approach.
 */
class OutreachContactsController extends Controller
{
    /** Find the company on Companies House and add its current officers. */
    public function companiesHouse(Request $request, Prospect $prospect, CompaniesHouseClient $ch): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        if (! $ch->configured()) {
            return back()->with('error', 'Add the free Companies House key in Settings → Companies House first.');
        }

        $number = trim((string) $request->input('number', $prospect->companies_house_number));
        if ($number === '') {
            $matches = $ch->search(self::searchName($prospect->company));
            $exact = collect($matches)->first(fn ($m) => self::norm($m['name']) === self::norm(self::searchName($prospect->company)) && $m['status'] === 'active');
            if (! $exact) {
                return back()->with('ch_matches', $matches)->with('status', $matches
                    ? 'Pick the right company below.'
                    : 'No company found on Companies House for that name. Add people by hand below.');
            }
            $number = $exact['number'];
        }

        $prospect->forceFill(['companies_house_number' => $number])->save();
        $added = 0;
        foreach ($ch->officers($number) as $o) {
            $c = ProspectContact::firstOrCreate(
                ['prospect_id' => $prospect->id, 'name' => $o['name']],
                ['role' => $o['role'], 'source' => 'companies_house', 'appointed_on' => $o['appointed_on']],
            );
            $added += $c->wasRecentlyCreated ? 1 : 0;
        }
        $prospect->log('note', "Companies House {$number}: {$added} officer(s) added", $request->user()->id);

        return back()->with('status', $added ? "Added {$added} people from Companies House." : 'No new officers on Companies House.');
    }

    /** Add someone by hand (e.g. the MD's PA, a Transport Manager found on LinkedIn). */
    public function store(Request $request, Prospect $prospect): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'role' => ['nullable', 'string', 'max:200'],
            'linkedin_url' => ['nullable', 'url', 'max:500'],
        ]);
        ProspectContact::firstOrCreate(
            ['prospect_id' => $prospect->id, 'name' => trim($data['name'])],
            ['role' => $data['role'] ?? null, 'source' => 'manual', 'linkedin_url' => $data['linkedin_url'] ?? null,
                'status' => filled($data['linkedin_url'] ?? null) ? 'found' : 'to_find'],
        );

        return back()->with('status', 'Added '.trim($data['name']).'.');
    }

    /** Save their LinkedIn profile and where the approach is up to. */
    public function update(Request $request, ProspectContact $contact): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $data = $request->validate([
            'linkedin_url' => ['nullable', 'url', 'max:500'],
            'status' => ['nullable', Rule::in(array_keys(ProspectContact::STATUSES))],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $before = $contact->status;
        $contact->fill(array_filter($data, fn ($v) => $v !== null));
        if (filled($data['linkedin_url'] ?? null) && $contact->status === 'to_find') {
            $contact->status = 'found';
        }
        $contact->last_action_at = now();
        $contact->save();
        if ($contact->status !== $before) {
            $contact->prospect->log('status', "LinkedIn — {$contact->name}: ".$contact->statusLabel(), $request->user()->id);
        }

        return back()->with('status', "{$contact->name}: ".$contact->statusLabel().'.');
    }

    public function destroy(Request $request, ProspectContact $contact): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);
        $name = $contact->name;
        $contact->delete();

        return back()->with('status', "Removed {$name}.");
    }

    /** "Ardagh Glass Packaging - Barnsley (Monk Bretton)" → "Ardagh Glass Packaging". */
    private static function searchName(string $company): string
    {
        return trim((string) (preg_replace('/\s*(?:\(|–|\s-\s|\/).*$/u', '', $company) ?: $company));
    }

    private static function norm(string $s): string
    {
        return preg_replace('/[^a-z0-9]/', '', preg_replace('/\b(ltd|limited|plc|llp|uk|the)\b/', '', mb_strtolower($s)));
    }
}
