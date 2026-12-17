<?php

namespace App\Console\Commands;

use App\Models\Prospect;
use App\Models\ProspectContact;
use App\Services\Outreach\CompaniesHouseClient;
use Illuminate\Console\Command;

/**
 * Bulk "find directors on Companies House" for open prospects (directors,
 * 17 Dec 2026). Only an EXACT, active name match is used — anything unsure is
 * left for the office to pick on the prospect page, so no wrong company is
 * attached. Free API; read-only; contacts nobody.
 *
 * Usage: php artisan cet:outreach-find-directors --limit=50
 */
class OutreachFindDirectors extends Command
{
    protected $signature = 'cet:outreach-find-directors {--limit=50 : most prospects to look up this run}';

    protected $description = 'Find directors on Companies House for prospects that have none yet';

    public function handle(CompaniesHouseClient $ch): int
    {
        if (! $ch->configured()) {
            $this->warn('No Companies House key — add it in Settings → Companies House.');

            return self::SUCCESS;
        }

        $done = 0;
        $unsure = [];
        $prospects = Prospect::query()
            ->whereNull('companies_house_number')
            ->whereNotIn('status', array_merge(Prospect::CLOSED, ['closed_no_reply']))
            ->doesntHave('contacts')
            ->orderByDesc('fit_score')
            ->limit((int) $this->option('limit'))
            ->get();

        foreach ($prospects as $p) {
            $name = trim((string) (preg_replace('/\s*(?:\(|–|\s-\s|\/).*$/u', '', $p->company) ?: $p->company));
            $norm = fn ($s) => preg_replace('/[^a-z0-9]/', '', preg_replace('/\b(ltd|limited|plc|llp|uk|the)\b/', '', mb_strtolower($s)));
            $match = collect($ch->search($name))->first(fn ($m) => $norm($m['name']) === $norm($name) && $m['status'] === 'active');
            if (! $match) {
                $unsure[] = $p->company;

                continue;
            }
            $p->forceFill(['companies_house_number' => $match['number']])->save();
            $added = 0;
            foreach ($ch->officers($match['number']) as $o) {
                $c = ProspectContact::firstOrCreate(['prospect_id' => $p->id, 'name' => $o['name']],
                    ['role' => $o['role'], 'source' => 'companies_house', 'appointed_on' => $o['appointed_on']]);
                $added += $c->wasRecentlyCreated ? 1 : 0;
            }
            $p->log('note', "Companies House {$match['number']}: {$added} officer(s) added (bulk)");
            $this->line("{$p->company}: {$added} people");
            $done++;
        }

        $this->info("Found directors for {$done} prospect(s).");
        if ($unsure) {
            $this->warn(count($unsure).' need picking by hand on the prospect page (no exact match): '.implode('; ', array_slice($unsure, 0, 15)).(count($unsure) > 15 ? '…' : ''));
        }

        return self::SUCCESS;
    }
}
