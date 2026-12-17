<?php

namespace App\Services\Flight;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin client for a flight-status API (AviationStack-shaped by default).
 * Returns the live arrival status for a flight, or null when unconfigured or on
 * failure so the monitor degrades gracefully.
 */
class FlightStatusClient
{
    /** The API key: Settings (super admin, Integrations) wins over the server .env. */
    public function key(): ?string
    {
        $k = trim((string) (\App\Models\Setting::get('flight_api_key') ?: config('services.flight.key')));

        return $k !== '' ? $k : null;
    }

    public function configured(): bool
    {
        return $this->key() !== null;
    }

    /**
     * Whether the DELAY watcher (cet:check-flights, every 15 min, moves pickup times)
     * may use the API. Off unless a director ticks it in Settings — it uses many
     * lookups, and the key may be there only for codeshare lookups. A key that was
     * set in the server .env before this switch existed keeps its old behaviour.
     */
    public function monitoringEnabled(): bool
    {
        if (! $this->configured()) {
            return false;
        }
        $flag = \App\Models\Setting::get('flight_monitoring_enabled');

        return $flag === null ? filled(config('services.flight.key')) && blank(\App\Models\Setting::get('flight_api_key')) : $flag === '1';
    }

    /**
     * The flight that actually flies a codeshare number: "VS128" for "DL5980".
     * Null when the number is its own operating flight (not a codeshare) or the
     * API doesn't know it; false on an error/quota problem (so it's retried later).
     */
    public function operatingFlight(string $flightNumber): string|false|null
    {
        if (! $this->configured()) {
            return false;
        }
        try {
            $response = Http::timeout(15)->get(rtrim(config('services.flight.base_url'), '/').'/flights', [
                'access_key' => $this->key(),
                'flight_iata' => $flightNumber,
            ]);
            if (! $response->successful() || $response->json('error')) {
                Log::warning('Codeshare lookup failed', ['flight' => $flightNumber, 'error' => $response->json('error.code') ?? $response->status()]);

                return false;
            }
            $want = strtoupper(preg_replace('/\s+/', '', $flightNumber));
            foreach ((array) $response->json('data') as $f) {
                // Only the record FOR this number counts (the API also lists other
                // airlines' codeshares of the same plane), and only when it's flown
                // under a different number.
                if (strtoupper((string) ($f['flight']['iata'] ?? '')) !== $want) {
                    continue;
                }
                $op = strtoupper((string) ($f['flight']['codeshared']['flight_iata'] ?? ''));
                if ($op !== '' && $op !== $want) {
                    return $op;
                }
            }

            return null;
        } catch (\Throwable $e) {
            Log::warning('Codeshare lookup failed', ['flight' => $flightNumber, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /**
     * @return array{status:?string, scheduled_arrival:?Carbon, estimated_arrival:?Carbon, delay_minutes:int}|null
     */
    public function arrival(string $flightNumber, ?Carbon $date = null): ?array
    {
        if (! $this->configured()) {
            return null;
        }

        try {
            $response = Http::timeout(15)->get(rtrim(config('services.flight.base_url'), '/').'/flights', [
                'access_key' => $this->key(),
                'flight_iata' => $flightNumber,
                'flight_date' => $date?->toDateString(),
            ]);

            $flight = $response->json('data.0');
            if (! $response->successful() || ! $flight) {
                return null;
            }

            $arrival = $flight['arrival'] ?? [];

            return [
                'status' => $flight['flight_status'] ?? null,
                'scheduled_arrival' => $this->parse($arrival['scheduled'] ?? null),
                'estimated_arrival' => $this->parse($arrival['estimated'] ?? $arrival['scheduled'] ?? null),
                'delay_minutes' => (int) ($arrival['delay'] ?? 0),
            ];
        } catch (\Throwable $e) {
            Log::warning('Flight status fetch failed', ['flight' => $flightNumber, 'error' => $e->getMessage()]);

            return null;
        }
    }

    private function parse(?string $value): ?Carbon
    {
        if (blank($value)) {
            return null;
        }
        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
