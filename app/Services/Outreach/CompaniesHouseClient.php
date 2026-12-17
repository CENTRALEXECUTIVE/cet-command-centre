<?php

namespace App\Services\Outreach;

use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Companies House public data API (free; key from
 * developer.company-information.service.gov.uk, saved in Settings). Finds a
 * prospect's company and its CURRENT officers by name, so the office knows who
 * to look for on LinkedIn (directors, 17 Dec 2026). Read-only, no cost.
 */
class CompaniesHouseClient
{
    private const BASE = 'https://api.company-information.service.gov.uk';

    public function key(): ?string
    {
        $k = trim((string) (Setting::get('companies_house_key') ?: config('services.companies_house.key')));

        return $k !== '' ? $k : null;
    }

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * Matching companies: [['number','name','status','address'], …], best first.
     *
     * @return list<array{number: string, name: string, status: string, address: string}>
     */
    public function search(string $company): array
    {
        $json = $this->get('/search/companies', ['q' => $company, 'items_per_page' => 8]);

        return collect($json['items'] ?? [])->map(fn ($i) => [
            'number' => (string) ($i['company_number'] ?? ''),
            'name' => (string) ($i['title'] ?? ''),
            'status' => (string) ($i['company_status'] ?? ''),
            'address' => (string) ($i['address_snippet'] ?? ''),
        ])->filter(fn ($i) => $i['number'] !== '')->values()->all();
    }

    /**
     * Current (not resigned) people officers: [['name','role','appointed_on'], …].
     * Corporate officers (another company acting as director) are left out.
     *
     * @return list<array{name: string, role: string, appointed_on: ?string}>
     */
    public function officers(string $number): array
    {
        $json = $this->get('/company/'.rawurlencode($number).'/officers', ['items_per_page' => 50]);

        return collect($json['items'] ?? [])
            ->filter(fn ($o) => empty($o['resigned_on']) && ! str_starts_with((string) ($o['officer_role'] ?? ''), 'corporate'))
            ->map(fn ($o) => [
                'name' => self::personName((string) ($o['name'] ?? '')),
                'role' => Str::of((string) ($o['officer_role'] ?? 'officer'))->replace('-', ' ')->title()->toString(),
                'appointed_on' => $o['appointed_on'] ?? null,
            ])
            ->filter(fn ($o) => $o['name'] !== '')
            ->values()->all();
    }

    /** "WEBSTER, Steven John" → "Steven John Webster" (titles like Mr/Dr dropped). */
    public static function personName(string $raw): string
    {
        // Titles can sit anywhere ("Mrs LEE, Anne", "LEE, Anne, Dr"): drop them first.
        $raw = trim((string) preg_replace('/\b(mr|mrs|ms|miss|dr|sir|prof|professor)\b\.?/i', '', $raw));
        $parts = array_values(array_filter(array_map('trim', explode(',', $raw)), fn ($x) => $x !== ''));
        if (count($parts) >= 2) {
            $raw = $parts[1].' '.$parts[0];
        }

        return Str::of(mb_strtolower((string) $raw))->title()->squish()->toString();
    }

    /** @return array<string, mixed> */
    private function get(string $path, array $query): array
    {
        if (! $this->configured()) {
            return [];
        }
        try {
            $r = Http::withBasicAuth((string) $this->key(), '')->timeout(15)->acceptJson()->get(self::BASE.$path, $query);

            return $r->successful() ? (array) $r->json() : [];
        } catch (\Throwable $e) {
            Log::warning('Companies House lookup failed', ['path' => $path, 'error' => $e->getMessage()]);

            return [];
        }
    }
}
