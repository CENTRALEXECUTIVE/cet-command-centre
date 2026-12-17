<?php

namespace App\Services\Outreach;

use App\Models\Prospect;
use App\Models\ProspectContact;
use Illuminate\Support\Str;

/**
 * Prepares LinkedIn approaches for a PERSON to send (directors, 17 Dec 2026).
 * Nothing here touches LinkedIn: it builds people-search links and drafts the
 * connection note and the follow-up message. LinkedIn restricts accounts that
 * are searched or messaged by software, so a human does the clicking.
 */
class LinkedInOutreach
{
    /** LinkedIn's limit for a connection note on a free account. */
    public const NOTE_LIMIT = 200;

    /** The roles that book visitor travel, to search for at each company. */
    public const ROLES = [
        'Commercial Director', 'Managing Director', 'Executive Assistant', 'PA',
        'Office Manager', 'Operations Director', 'HR Manager', 'Travel',
    ];

    public function peopleSearchUrl(string $keywords): string
    {
        return 'https://www.linkedin.com/search/results/people/?keywords='.rawurlencode(trim($keywords));
    }

    /** @return array<string, string> role => search link at this company */
    public function roleSearches(Prospect $p): array
    {
        $company = $this->companyName($p);
        $out = [];
        foreach (self::ROLES as $role) {
            $out[$role] = $this->peopleSearchUrl($role.' '.$company);
        }

        return $out;
    }

    public function personSearchUrl(ProspectContact $c): string
    {
        return $this->peopleSearchUrl($c->name.' '.$this->companyName($c->prospect));
    }

    /** Short, personal connection note (≤ 200 characters). Never says the directors drive. */
    public function connectionNote(ProspectContact $c): string
    {
        $p = $c->prospect;
        $first = $c->firstName() ?: 'there';
        $place = $this->place($p);
        $notes = [
            "Hi {$first}, I'm with Central Executive Transfers in Sheffield. We look after airport and executive travel for businesses{$place}, and would be glad to connect.",
            "Hi {$first}, I'm with Central Executive Transfers, Sheffield. We handle airport transfers and executive travel{$place}. Would be good to connect.",
            "Hi {$first}, Central Executive Transfers here. Airport and executive travel for businesses{$place}. Happy to connect.",
        ];
        foreach ($notes as $n) {
            if (mb_strlen($n) <= self::NOTE_LIMIT) {
                return $n;
            }
        }

        return Str::limit($notes[2], self::NOTE_LIMIT - 1, '');
    }

    /** The message to send once they've accepted. House tone; ends at "Kind regards,". */
    public function followUpMessage(ProspectContact $c): string
    {
        $p = $c->prospect;
        $first = $c->firstName() ?: 'there';
        $company = $this->companyName($p);
        $angle = trim((string) ($p->angle ?: ''));
        $line = $angle !== '' ? Str::finish(Str::ucfirst(Str::limit($angle, 220, '')), '.') : '';

        return "Hi {$first},\n\n"
            ."Thank you for connecting. I'm reaching out from Central Executive Transfers, a Sheffield-based executive chauffeur company"
            .($company !== '' ? ", as we support businesses like {$company} with visitor and team travel." : '.')
            .($line !== '' ? "\n\n{$line}" : '')
            ."\n\n• Meet & greet at Manchester, Leeds Bradford, East Midlands and the London airports, with flight tracking"
            ."\n• Executive saloons, V-Class and minibuses"
            ."\n• A business account with one monthly VAT invoice"
            ."\n\nWould it be helpful if I sent over our business rates?"
            ."\n\nKind regards,";
    }

    private function companyName(?Prospect $p): string
    {
        $name = trim((string) ($p?->company ?? ''));
        // "Ardagh Glass Packaging - Barnsley (Monk Bretton)" → "Ardagh Glass Packaging"
        $name = preg_replace('/\s*[(\-–].*$/u', '', $name) ?: $name;

        return trim((string) preg_replace('/\b(ltd|limited|plc|llp)\.?$/i', '', $name));
    }

    private function place(?Prospect $p): string
    {
        $town = trim((string) Str::before((string) ($p?->town ?? ''), '('));
        $town = trim((string) Str::before($town, ','));

        return $town !== '' && mb_strlen($town) <= 30 ? " in and around {$town}" : ' across South Yorkshire';
    }
}
