<?php

namespace App\Services\Pricing;

use App\Models\VehicleType;

/**
 * Turns pickup + destination + vehicle into a fare, the CET way:
 *   - A route in the fixed-price matrix (airports, ports, London — from the ETO
 *     screenshots) → the FIXED price, honouring the pickup zone (S20/Chesterfield
 *     differ from Sheffield/Rotherham/Barnsley).
 *   - Anything else ("free roam") → distance-based from FreeRoamPricer.
 *   - Rolls Royce (Luxury) → always price-on-request.
 *
 * Fixed prices are "both ways", so the matrix applies whether the special
 * destination is the pickup or the drop-off; the zone is taken from the other end.
 */
class QuoteService
{
    public function __construct(
        private readonly DistanceService $distance,
        private readonly FreeRoamPricer $freeRoam,
    ) {}

    /**
     * Destination detection: canonical key => alias phrases. Airports/ports are
     * matched before the generic "london" so "London Heathrow" reads as Heathrow.
     *
     * @var array<string, list<string>>
     */
    private const DEST_ALIASES = [
        'liverpool' => ['liverpool john lennon', 'liverpool airport', 'port of liverpool'],
        'humberside' => ['humberside airport'],
        'birmingham' => ['birmingham airport', 'birmingham international'],
        'east-midlands' => ['east midlands airport', '(ema)'],
        'south-ports' => ['port of bournemouth', 'port of southampton', 'port of portsmouth',
            'bournemouth airport', 'southampton airport', 'southampton cruise', 'southampton docks',
            'portsmouth harbour', 'portsmouth port'],
        'exeter' => ['exeter airport'],
        'bristol' => ['bristol airport', 'port of bristol'],
        'glasgow' => ['glasgow airport'],
        'gatwick' => ['gatwick'],       // only ever the airport
        'southend' => ['southend airport'],
        'stansted' => ['stansted'],     // only ever the airport
        'luton' => ['luton airport'],
        'newcastle' => ['newcastle airport', 'newcastle international', 'port of newcastle'],
        'heathrow' => ['heathrow'],     // only ever the airport
        'leeds-bradford' => ['leeds bradford'], // only ever the airport
        'manchester' => ['manchester airport'],
        'london-core' => ['central london'],
    ];

    /**
     * Fixed-price rules mirrored 1:1 from the live ETO "Fixed Prices" matrix. Each
     * row: destination keys, the pickup zones it applies to, and the price per
     * vehicle slug — executive, 8-Seater (minibus-8), 8-Seater XL (minibus-8-xl)
     * and Executive 8-Seater (v-class, the Mercedes V-Class). Rolls Royce / Luxury
     * omitted = on request.
     *
     * These prices are the customer-facing (VAT-inclusive) standard fares, exactly
     * as ETO quotes them. Estate is NOT stored — it is derived as Executive + £10
     * at runtime in fixedPrice() (config cet.estate_over_executive), so the two can
     * never drift. A business that needs a VAT invoice has 20% added on top by the
     * widget; free-roam fares are handled separately by FreeRoamPricer.
     *
     * @var list<array{dests: list<string>, zones: list<string>, prices: array<string, float>}>
     */
    private const RULES = [
        // ---- Manchester Airport ----
        ['dests' => ['manchester'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 105, 'minibus-8' => 140, 'minibus-8-xl' => 155, 'v-class' => 165]],
        ['dests' => ['manchester'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 110, 'minibus-8' => 150, 'minibus-8-xl' => 170, 'v-class' => 175]],
        ['dests' => ['manchester'], 'zones' => ['doncaster'], 'prices' => ['executive' => 140, 'minibus-8' => 185, 'minibus-8-xl' => 200, 'v-class' => 215]],
        ['dests' => ['manchester'], 'zones' => ['worksop'], 'prices' => ['executive' => 125, 'minibus-8' => 160, 'minibus-8-xl' => 180, 'v-class' => 200]],
        ['dests' => ['manchester'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 150, 'minibus-8' => 190, 'minibus-8-xl' => 205, 'v-class' => 215]],

        // ---- Leeds Bradford Airport ----
        ['dests' => ['leeds-bradford'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 105, 'minibus-8' => 140, 'minibus-8-xl' => 155, 'v-class' => 165]],
        ['dests' => ['leeds-bradford'], 'zones' => ['s20'], 'prices' => ['executive' => 105, 'minibus-8' => 145, 'minibus-8-xl' => 160, 'v-class' => 170]],
        ['dests' => ['leeds-bradford'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 115, 'minibus-8' => 155, 'minibus-8-xl' => 160, 'v-class' => 170]],
        ['dests' => ['leeds-bradford'], 'zones' => ['doncaster'], 'prices' => ['executive' => 140, 'minibus-8' => 185, 'minibus-8-xl' => 200, 'v-class' => 215]],
        ['dests' => ['leeds-bradford'], 'zones' => ['mansfield'], 'prices' => ['executive' => 140, 'minibus-8' => 170, 'minibus-8-xl' => 190, 'v-class' => 200]],
        ['dests' => ['leeds-bradford'], 'zones' => ['matlock'], 'prices' => ['executive' => 155, 'minibus-8' => 175, 'minibus-8-xl' => 195, 'v-class' => 205]],
        ['dests' => ['leeds-bradford'], 'zones' => ['worksop'], 'prices' => ['executive' => 110, 'minibus-8' => 150, 'minibus-8-xl' => 165, 'v-class' => 170]],

        // ---- East Midlands Airport ---- (S20/Chesterfield are closer = cheaper)
        ['dests' => ['east-midlands'], 'zones' => ['s20', 'chesterfield'], 'prices' => ['executive' => 90, 'minibus-8' => 140, 'minibus-8-xl' => 150, 'v-class' => 155]],
        ['dests' => ['east-midlands'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 105, 'minibus-8' => 140, 'minibus-8-xl' => 155, 'v-class' => 165]],
        ['dests' => ['east-midlands'], 'zones' => ['doncaster'], 'prices' => ['executive' => 120, 'minibus-8' => 150, 'minibus-8-xl' => 170, 'v-class' => 180]],
        ['dests' => ['east-midlands'], 'zones' => ['worksop', 'mansfield', 'matlock'], 'prices' => ['executive' => 100, 'minibus-8' => 130, 'minibus-8-xl' => 150, 'v-class' => 160]],

        // ---- Birmingham Airport ----
        ['dests' => ['birmingham'], 'zones' => ['s20', 'chesterfield'], 'prices' => ['executive' => 140, 'minibus-8' => 180, 'minibus-8-xl' => 195, 'v-class' => 205]],
        ['dests' => ['birmingham'], 'zones' => ['sheffield', 'rotherham'], 'prices' => ['executive' => 150, 'minibus-8' => 190, 'minibus-8-xl' => 205, 'v-class' => 215]],
        ['dests' => ['birmingham'], 'zones' => ['barnsley'], 'prices' => ['executive' => 165, 'minibus-8' => 190, 'minibus-8-xl' => 210, 'v-class' => 220]],
        ['dests' => ['birmingham'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 145, 'minibus-8' => 185, 'minibus-8-xl' => 200, 'v-class' => 220]],
        ['dests' => ['birmingham'], 'zones' => ['worksop'], 'prices' => ['executive' => 145, 'minibus-8' => 180, 'minibus-8-xl' => 200, 'v-class' => 220]],
        ['dests' => ['birmingham'], 'zones' => ['doncaster'], 'prices' => ['executive' => 185, 'minibus-8' => 200, 'minibus-8-xl' => 220, 'v-class' => 240]],

        // ---- Heathrow ----
        ['dests' => ['heathrow'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 290, 'minibus-8' => 340, 'minibus-8-xl' => 360, 'v-class' => 450]],
        ['dests' => ['heathrow'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 285, 'minibus-8' => 330, 'minibus-8-xl' => 340, 'v-class' => 420]],
        ['dests' => ['heathrow'], 'zones' => ['doncaster'], 'prices' => ['executive' => 320, 'minibus-8' => 370, 'minibus-8-xl' => 390, 'v-class' => 450]],
        ['dests' => ['heathrow'], 'zones' => ['worksop'], 'prices' => ['executive' => 320, 'minibus-8' => 385, 'minibus-8-xl' => 400, 'v-class' => 460]],
        ['dests' => ['heathrow'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 285, 'minibus-8' => 335, 'minibus-8-xl' => 355, 'v-class' => 450]],

        // ---- Gatwick / Southend ----
        ['dests' => ['gatwick', 'southend'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 350, 'minibus-8' => 420, 'minibus-8-xl' => 435, 'v-class' => 550]],
        ['dests' => ['gatwick', 'southend'], 'zones' => ['chesterfield', 'worksop'], 'prices' => ['executive' => 340, 'minibus-8' => 410, 'minibus-8-xl' => 430, 'v-class' => 540]],
        ['dests' => ['gatwick', 'southend'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 360, 'minibus-8' => 430, 'minibus-8-xl' => 450, 'v-class' => 560]],
        ['dests' => ['gatwick', 'southend'], 'zones' => ['doncaster'], 'prices' => ['executive' => 365, 'minibus-8' => 420, 'minibus-8-xl' => 440, 'v-class' => 550]],

        // ---- Stansted ----
        ['dests' => ['stansted'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 280, 'minibus-8' => 330, 'minibus-8-xl' => 345, 'v-class' => 450]],
        ['dests' => ['stansted'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 295, 'minibus-8' => 330, 'minibus-8-xl' => 340, 'v-class' => 440]],
        ['dests' => ['stansted'], 'zones' => ['mansfield'], 'prices' => ['executive' => 280, 'minibus-8' => 330, 'minibus-8-xl' => 350, 'v-class' => 450]],
        ['dests' => ['stansted'], 'zones' => ['worksop', 'matlock'], 'prices' => ['executive' => 320, 'minibus-8' => 380, 'minibus-8-xl' => 395, 'v-class' => 460]],
        ['dests' => ['stansted'], 'zones' => ['doncaster'], 'prices' => ['executive' => 320, 'minibus-8' => 370, 'minibus-8-xl' => 385, 'v-class' => 450]],

        // ---- Luton / Newcastle (Airport & Port of Newcastle) ----
        ['dests' => ['luton', 'newcastle'], 'zones' => ['sheffield', 'rotherham', 'barnsley', 'mansfield'], 'prices' => ['executive' => 255, 'minibus-8' => 295, 'minibus-8-xl' => 315, 'v-class' => 405]],
        ['dests' => ['luton', 'newcastle'], 'zones' => ['matlock', 'worksop'], 'prices' => ['executive' => 240, 'minibus-8' => 290, 'minibus-8-xl' => 310, 'v-class' => 390]],
        ['dests' => ['luton', 'newcastle'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 250, 'minibus-8' => 290, 'minibus-8-xl' => 305, 'v-class' => 390]],
        ['dests' => ['luton'], 'zones' => ['doncaster'], 'prices' => ['executive' => 280, 'minibus-8' => 300, 'minibus-8-xl' => 330, 'v-class' => 420]],

        // ---- Humberside ----
        ['dests' => ['humberside'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 110, 'minibus-8' => 150, 'minibus-8-xl' => 165, 'v-class' => 175]],
        ['dests' => ['humberside'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 145, 'minibus-8' => 170, 'minibus-8-xl' => 180, 'v-class' => 190]],
        ['dests' => ['humberside'], 'zones' => ['doncaster'], 'prices' => ['executive' => 120, 'minibus-8' => 140, 'minibus-8-xl' => 155, 'v-class' => 160]],

        // ---- Liverpool (Airport & Port) ----
        // Liverpool John Lennon — raised (directors, 20 Nov 2026): Sheffield/Rotherham £170,
        // S20 / Deep Rotherham (S62–S66) / Deep Barnsley (S71, S72, S75) £175, Barnsley £170. The
        // larger vehicles go up by the same £ as Executive on each zone.
        ['dests' => ['liverpool'], 'zones' => ['sheffield', 'rotherham'], 'prices' => ['executive' => 170, 'minibus-8' => 210, 'minibus-8-xl' => 225, 'v-class' => 235]],
        ['dests' => ['liverpool'], 'zones' => ['rotherham-deep'], 'prices' => ['executive' => 175, 'minibus-8' => 215, 'minibus-8-xl' => 230, 'v-class' => 240]],
        ['dests' => ['liverpool'], 'zones' => ['barnsley'], 'prices' => ['executive' => 170, 'minibus-8' => 195, 'minibus-8-xl' => 215, 'v-class' => 225]],
        ['dests' => ['liverpool'], 'zones' => ['barnsley-deep'], 'prices' => ['executive' => 175, 'minibus-8' => 200, 'minibus-8-xl' => 220, 'v-class' => 230]],
        ['dests' => ['liverpool'], 'zones' => ['s20'], 'prices' => ['executive' => 175, 'minibus-8' => 215, 'minibus-8-xl' => 230, 'v-class' => 240]],
        ['dests' => ['liverpool'], 'zones' => ['chesterfield'], 'prices' => ['executive' => 185, 'minibus-8' => 230, 'minibus-8-xl' => 235, 'v-class' => 260]],
        ['dests' => ['liverpool'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 190, 'minibus-8' => 260, 'minibus-8-xl' => 280, 'v-class' => 290]],
        ['dests' => ['liverpool'], 'zones' => ['worksop'], 'prices' => ['executive' => 190, 'minibus-8' => 250, 'minibus-8-xl' => 270, 'v-class' => 280]],
        ['dests' => ['liverpool'], 'zones' => ['doncaster'], 'prices' => ['executive' => 210, 'minibus-8' => 260, 'minibus-8-xl' => 275, 'v-class' => 295]],

        // ---- Central London ----
        ['dests' => ['central-london'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 300, 'minibus-8' => 350, 'minibus-8-xl' => 365, 'v-class' => 450]],
        ['dests' => ['central-london'], 'zones' => ['chesterfield', 'worksop'], 'prices' => ['executive' => 330, 'minibus-8' => 350, 'minibus-8-xl' => 360, 'v-class' => 450]],
        ['dests' => ['central-london'], 'zones' => ['mansfield', 'matlock', 'doncaster'], 'prices' => ['executive' => 330, 'minibus-8' => 370, 'minibus-8-xl' => 390, 'v-class' => 460]],

        // ---- South ports (Bournemouth / Southampton / Portsmouth) ----
        ['dests' => ['south-ports'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 410, 'minibus-8' => 465, 'minibus-8-xl' => 485, 'v-class' => 495]],
        ['dests' => ['south-ports'], 'zones' => ['worksop'], 'prices' => ['executive' => 380, 'minibus-8' => 450, 'minibus-8-xl' => 470, 'v-class' => 480]],
        ['dests' => ['south-ports'], 'zones' => ['doncaster'], 'prices' => ['executive' => 400, 'minibus-8' => 480, 'minibus-8-xl' => 500, 'v-class' => 510]],
        ['dests' => ['south-ports'], 'zones' => ['chesterfield', 'sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 400, 'minibus-8' => 500, 'minibus-8-xl' => 515, 'v-class' => 525]],

        // ---- Exeter ----
        ['dests' => ['exeter'], 'zones' => ['chesterfield', 'mansfield', 'matlock'], 'prices' => ['executive' => 405, 'minibus-8' => 450, 'minibus-8-xl' => 470, 'v-class' => 480]],
        ['dests' => ['exeter'], 'zones' => ['worksop'], 'prices' => ['executive' => 420, 'minibus-8' => 480, 'minibus-8-xl' => 500, 'v-class' => 510]],
        ['dests' => ['exeter'], 'zones' => ['doncaster'], 'prices' => ['executive' => 405, 'minibus-8' => 595, 'minibus-8-xl' => 615, 'v-class' => 625]],
        ['dests' => ['exeter'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 430, 'minibus-8' => 510, 'minibus-8-xl' => 525, 'v-class' => 535]],

        // ---- Bristol (Airport & Port) ----
        ['dests' => ['bristol'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 325, 'minibus-8' => 375, 'minibus-8-xl' => 395, 'v-class' => 405]],
        ['dests' => ['bristol'], 'zones' => ['worksop', 'doncaster'], 'prices' => ['executive' => 320, 'minibus-8' => 365, 'minibus-8-xl' => 385, 'v-class' => 395]],
        ['dests' => ['bristol'], 'zones' => ['chesterfield', 'sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 330, 'minibus-8' => 430, 'minibus-8-xl' => 445, 'v-class' => 455]],

        // ---- Glasgow ----
        ['dests' => ['glasgow'], 'zones' => ['mansfield', 'matlock'], 'prices' => ['executive' => 515, 'minibus-8' => 565, 'minibus-8-xl' => 585, 'v-class' => 595]],
        ['dests' => ['glasgow'], 'zones' => ['worksop', 'chesterfield'], 'prices' => ['executive' => 500, 'minibus-8' => 550, 'minibus-8-xl' => 570, 'v-class' => 580]],
        ['dests' => ['glasgow'], 'zones' => ['doncaster'], 'prices' => ['executive' => 490, 'minibus-8' => 540, 'minibus-8-xl' => 560, 'v-class' => 570]],
        ['dests' => ['glasgow'], 'zones' => ['sheffield', 'rotherham', 'barnsley'], 'prices' => ['executive' => 450, 'minibus-8' => 530, 'minibus-8-xl' => 545, 'v-class' => 555]],
    ];

    /**
     * @return array{price: float|null, price_with_vat?: float|null, basis: string, miles: float|null, fixed: bool, dead_mileage?: float, dead_mileage_miles?: float|null, surcharge?: float, surcharge_label?: string|null}
     */
    public function quote(string $pickup, string $destination, VehicleType $vehicleType, ?\Illuminate\Support\Carbon $pickupAt = null): array
    {
        $slug = (string) $vehicleType->slug;

        // Which end is the special destination, and which is the local (zoned) end.
        [$destKey, $localText] = $this->detectDestination($pickup, $destination);
        $localFar = $destKey !== null ? $this->localEndIsOutOfArea($localText) : false;
        // No full postcode, so the zone is only a town-word / default guess, AND Google
        // couldn't measure how far it really is → don't guess a price: office confirms.
        // …unless the address plainly NAMES a home town as its locality ("Leopold Hotel,
        // Leopold Street, Sheffield, UK"): that is a Sheffield fixed fare, Google or not.
        // 26 Nov 2026: a JELD-WEN Manchester Airport → Sheffield return became a quote
        // request because Google didn't answer for a hotel address with no postcode.
        if ($destKey !== null && $localFar === null && ! $this->hasFullPostcode($localText)
            && $this->distance->configured() && ! $this->namesHomeTown($localText)) {
            return $this->officeToConfirm();
        }
        if ($destKey !== null && $localFar !== true) {
            $price = $this->fixedPrice($destKey, $this->zonesFor($localText), $slug);
            if ($price !== null) {
                $price += $this->localUplift($localText, $destKey, $slug);
                return $this->withTimeSurcharge(
                    ['price' => $price, 'basis' => 'Fixed price', 'miles' => null, 'fixed' => true],
                    $pickupAt,
                );
            }
        }

        // Free roam → distance-based.
        if (! $this->freeRoam->hasRate($slug)) {
            return ['price' => null, 'price_with_vat' => null, 'basis' => 'Price on request', 'miles' => null, 'fixed' => false];
        }
        // One Google lookup per route per day: the widget re-quotes every vehicle (and
        // both legs of a return) as the customer changes options, and the route doesn't
        // change. Only a MEASURED distance is cached — never the fallback estimate.
        $routeKey = 'route:'.md5(strtolower(trim($pickup)).'|'.strtolower(trim($destination)));
        $d = \Illuminate\Support\Facades\Cache::get($routeKey);
        if (! is_array($d)) {
            $d = $this->distance->resolve($pickup, $destination);
            if (($d['source'] ?? null) !== 'estimate') {
                \Illuminate\Support\Facades\Cache::put($routeKey, $d, now()->addDay());
            }
        }
        // Google is set up but couldn't measure this journey (outage, unknown address):
        // never auto-price on the 10-mile fallback guess — the office confirms it.
        if (($d['source'] ?? null) === 'estimate' && $this->distance->configured()) {
            return $this->officeToConfirm();
        }
        $price = $this->freeRoam->price($slug, $d['miles']);

        // Out-of-area dead mileage ("drag"), measured to whichever end of the journey is
        // FURTHEST from base. The driver runs empty out to the pickup AND home from the
        // drop-off, so A→B and B→A cost the same real miles — the directors chose the
        // SAME price both ways (Nov 2026): Kidderminster→MAN and MAN→Kidderminster both
        // carry the 113.9 mi drag. Only when we can price the journey and have a base.
        // A journey that STARTS or ENDS in the home catchment carries no drag (directors,
        // 11 Nov 2026: Sheffield → London V-Class was quoted £685 = 165 mi + 166 mi
        // "out-of-area"). The per-mile rate already prices a long run from home; drag
        // is only for jobs where BOTH ends are away (Kidderminster → MAN).
        $dead = 0.0;
        $deadMiles = null;
        $nearest = null;
        if ($price !== null && filled($base = (string) config('cet.base.address'))) {
            $deadMiles = 0.0;
            $legMiles = [];
            foreach ([$pickup, $destination] as $end) {
                // Cached per address per day (base is fixed; the widget re-quotes often).
                $leg = \Illuminate\Support\Facades\Cache::remember(
                    'deadleg:'.md5(strtolower(trim($end))),
                    now()->addDay(),
                    fn () => $this->distance->resolve($base, $end),
                );
                // Couldn't measure → the drag could silently be £0 on a far job. Office confirms.
                if (($leg['source'] ?? null) === 'estimate' && $this->distance->configured()) {
                    return $this->officeToConfirm();
                }
                $legMiles[] = (float) ($leg['miles'] ?? 0);
                $deadMiles = max($deadMiles, (float) ($leg['miles'] ?? 0));
                $nearest = min($nearest ?? INF, (float) ($leg['miles'] ?? 0));
            }
            if ($nearest !== null && $nearest <= $this->freeRoam->deadMileageFreeRadius()) {
                $dead = 0.0;
            } elseif ($nearest !== null && $nearest <= (float) config('cet.fixed_zone_max_miles', 35)) {
                // One end is just outside the radius (Doncaster, Worksop, Matlock…): the only
                // extra over a home job is the empty run out to that end, so drag = those
                // miles (directors, 11 Nov 2026: Doncaster → Heathrow £350 + £20 = £370, not
                // £515). The long run home from the far end is already what a home job absorbs.
                $deadMiles = $nearest;
                $dead = $this->freeRoam->deadMileageCharge($deadMiles);
            } else {
                // Both ends genuinely away (Kidderminster → MAN): drag to the furthest end,
                // EXCEPT that an airport/destination we already cover (Heathrow, MAN, London…)
                // never carries the drag: we work there anyway, so only the run out to the
                // OTHER end counts (directors, 7 Dec 2026: Langar Hall → Heathrow dragged to
                // Heathrow and back, £570 instead of ~£330). Kidderminster → MAN is unchanged:
                // Kidderminster is the far end either way.
                $covered = [$this->airportKeyIn($pickup) !== null, $this->airportKeyIn($destination) !== null];
                if ($covered[0] xor $covered[1]) {
                    $deadMiles = $covered[0] ? $legMiles[1] : $legMiles[0];
                }
                $dead = $this->freeRoam->deadMileageCharge($deadMiles);
            }
            $price += $dead;
        }
        // Far from home at BOTH ends (drag of 40+ miles, e.g. Kidderminster → MAN): the
        // website takes the details as a quote REQUEST and the office prices it
        // (directors, 20 Nov 2026). The figure stays here as the office's guide.
        $officeQuote = $dead > 0 && $deadMiles !== null
            && $deadMiles >= (float) config('cet.office_quote_drag_miles', 40);

        $basis = $d['miles'].' miles'.($d['source'] === 'estimate' ? ' (est.)' : '');
        if ($dead > 0) {
            $basis .= ' + '.rtrim(rtrim(number_format((float) $deadMiles, 1), '0'), '.').'mi out-of-area';
        }

        return $this->withTimeSurcharge([
            'price' => $price,
            // Customer-facing label — no internal "free roam" jargon; just the distance.
            'basis' => $basis,
            'miles' => $d['miles'],
            'dead_mileage' => $dead,
            'office_quote' => $officeQuote ?? false,
            'dead_mileage_miles' => $dead > 0 ? $deadMiles : null,
            'fixed' => false,
        ], $pickupAt);
    }

    /**
     * Add the time-based surcharge for the pickup time to a quote: the festive table
     * AND the office night/date rules, on the standard fare (trip + drag), via the one
     * shared rule (TimeSurcharges::forStandardFare). Both the customer widget and the
     * admin form (FareCalculator) get it from here, so they can never disagree.
     */
    private function withTimeSurcharge(array $quote, ?\Illuminate\Support\Carbon $pickupAt): array
    {
        $s = \App\Support\TimeSurcharges::forStandardFare($pickupAt, (float) ($quote['price'] ?? 0));
        $surcharge = $s['amount'];
        $quote['surcharge'] = $surcharge;
        $quote['surcharge_label'] = $surcharge > 0 ? $s['label'] : null;
        $quote['surcharge_factor'] = $surcharge > 0 ? $s['factor'] : null;
        if ($surcharge > 0 && $quote['price'] !== null) {
            $quote['price'] = round((float) $quote['price'] + $surcharge, 2);
        }

        // Show BOTH prices: the standard price is VAT-EXCLUSIVE, and price_with_vat
        // is the same figure with VAT on top for when a VAT invoice is requested.
        // VAT is never baked into the headline price.
        $quote['price_with_vat'] = $quote['price'] === null
            ? null
            : app(\App\Services\Payments\VatService::class)->fromNet((float) $quote['price'])['gross'];

        return $quote;
    }

    /** The built-in matrix, exposed so the seeder can mirror it into the editable DB. */
    public static function rules(): array
    {
        static $rules = null;
        if ($rules !== null) {
            return $rules;
        }

        // Deep Doncaster (DN6, DN7, DN8, DN9, DN12 — Askern, Hatfield, Stainforth, Thorne,
        // Epworth, Conisbrough) = every Doncaster fare + £10 on every vehicle (directors,
        // 20 Nov 2026: "DN7 is too far" for the town fare). Derived, so it tracks the table.
        $rules = self::RULES;
        foreach (self::RULES as $rule) {
            if (in_array('doncaster', $rule['zones'], true)) {
                $rules[] = [
                    'dests' => $rule['dests'],
                    'zones' => ['doncaster-deep'],
                    'prices' => array_map(fn ($p) => $p + self::DEEP_DONCASTER_EXTRA, $rule['prices']),
                ];
            }
        }

        return $rules;
    }

    /** Deep Doncaster's extra over the Doncaster fare, every vehicle (directors, 20 Nov 2026). */
    public const DEEP_DONCASTER_EXTRA = 10;

    /** Pretty display names for the destination keys (for the pricing editor). */
    public static function destinationNames(): array
    {
        return [
            'manchester' => 'Manchester Airport', 'leeds-bradford' => 'Leeds Bradford Airport',
            'east-midlands' => 'East Midlands Airport', 'birmingham' => 'Birmingham Airport',
            'heathrow' => 'Heathrow Airport', 'gatwick' => 'Gatwick Airport', 'southend' => 'Southend Airport',
            'stansted' => 'Stansted Airport', 'luton' => 'Luton Airport', 'newcastle' => 'Newcastle Airport',
            'humberside' => 'Humberside Airport', 'liverpool' => 'Liverpool Airport',
            'central-london' => 'Central London', 'south-ports' => 'South Coast Ports',
            'exeter' => 'Exeter Airport', 'bristol' => 'Bristol Airport', 'glasgow' => 'Glasgow Airport',
        ];
    }

    /** Zone display names + the postcode outcodes they cover (for the zones editor). */
    public static function zoneDefinitions(): array
    {
        return [
            'sheffield' => ['name' => 'Sheffield', 'prefixes' => ['S1', 'S2', 'S3', 'S4', 'S5', 'S6', 'S7', 'S8', 'S9', 'S10', 'S11', 'S12', 'S13', 'S14', 'S17', 'S18', 'S19', 'S35', 'S36']],
            's20' => ['name' => 'Sheffield S20', 'prefixes' => ['S20']],
            'rotherham' => ['name' => 'Rotherham', 'prefixes' => ['S60', 'S61']],
            'rotherham-deep' => ['name' => 'Deep Rotherham', 'prefixes' => ['S62', 'S63', 'S64', 'S65', 'S66']],
            'barnsley' => ['name' => 'Barnsley', 'prefixes' => ['S70', 'S73', 'S74']],
            'barnsley-deep' => ['name' => 'Deep Barnsley', 'prefixes' => ['S71', 'S72', 'S75']],
            'chesterfield' => ['name' => 'Chesterfield', 'prefixes' => ['S40', 'S41', 'S42', 'S43', 'S44', 'S45', 'S49']],
            'worksop' => ['name' => 'Worksop', 'prefixes' => ['S80', 'S81']],
            'doncaster' => ['name' => 'Doncaster', 'prefixes' => ['DN1', 'DN2', 'DN3', 'DN4', 'DN5', 'DN10', 'DN11']],
            'doncaster-deep' => ['name' => 'Deep Doncaster', 'prefixes' => ['DN6', 'DN7', 'DN8', 'DN9', 'DN12']],
            'mansfield' => ['name' => 'Mansfield', 'prefixes' => ['NG18', 'NG19', 'NG20', 'NG21']],
            'matlock' => ['name' => 'Matlock', 'prefixes' => ['DE4']],
        ];
    }

    /** The fixed price for a destination, preferring the most specific pickup zone. */
    private function fixedPrice(string $destKey, array $zones, string $slug): ?float
    {
        // ALL of London = the ETO Central London fare with £20 built in (directors' final
        // decision, 11 Nov 2026: V-Class £450 → £470). One fare; the £20 is never shown.
        if ($destKey === 'london-core') {
            $central = $this->fixedPrice('central-london', $zones, $slug);

            return $central === null ? null : $central + (float) config('cet.london_core_uplift', 20);
        }

        // The EDITABLE matrix (office-managed in /pricing) wins, so staff can change a
        // customer-facing fare themselves. The built-in RULES below are the fallback /
        // seed — identical values, so nothing changes until a price is actually edited.
        $db = $this->dbPrice($destKey, $zones, $slug);
        if ($db !== null) {
            return $db;
        }

        // Estate is always Executive + uplift (default £10) — derived, never the
        // stored figure, so it can't drift (see FixedPriceService for the same rule).
        if ($slug === 'estate') {
            $executive = $this->fixedPrice($destKey, $zones, 'executive');

            return $executive !== null
                ? round($executive + (float) config('cet.estate_over_executive', 10), 2)
                : null;
        }

        foreach ($zones as $zone) { // most specific first (e.g. s20 before sheffield)
            foreach (self::rules() as $rule) {
                if (in_array($destKey, $rule['dests'], true) && in_array($zone, $rule['zones'], true)) {
                    return isset($rule['prices'][$slug]) ? (float) $rule['prices'][$slug] : null;
                }
            }
        }

        return null;
    }

    /**
     * An office-edited fixed price from the DB (the /pricing editor), or null when
     * there's no row — then the built-in matrix takes over. Zones are tried most-
     * specific first (s20 before sheffield). Estate is derived from Executive by
     * FixedPriceService, same rule as the built-in matrix.
     */
    private function dbPrice(string $destKey, array $zones, string $slug): ?float
    {
        $vt = VehicleType::where('slug', $slug)->first();
        if (! $vt) {
            return null;
        }

        // Look the row up by the SAME destination name the seeder stored it under, so
        // the slug (Str::slug) matches.
        $dest = self::destinationNames()[$destKey] ?? ucwords(str_replace('-', ' ', $destKey));

        $service = app(FixedPriceService::class);
        foreach ($zones as $zoneSlug) {
            $zone = \App\Models\PricingZone::where('slug', $zoneSlug)->where('is_active', true)->first();
            if (! $zone) {
                continue;
            }
            $row = $service->lookup($zone, $dest, $vt);
            if ($row) {
                return (float) $row->price;
            }
        }

        return null;
    }

    /**
     * Airport POSTCODE prefixes — the reliable signal. Google names airports all
     * sorts of ways ("Terminal 3, Manchester", "Melbourne Ave", "MAN"…) but the
     * postcode is stable, so we detect the airport from it when the name misses.
     *
     * @var array<string, list<string>>
     */
    private const AIRPORT_POSTCODES = [
        'manchester' => ['M90'],
        'heathrow' => ['TW6'],
        'gatwick' => ['RH6'],
        'stansted' => ['CM24', 'CM22'],
        'luton' => ['LU2'],
        'birmingham' => ['B26'],
        'east-midlands' => ['DE74'],
        'leeds-bradford' => ['LS19'],
        'liverpool' => ['L24'],
        'newcastle' => ['NE13'],
        'bristol' => ['BS48'],
        'humberside' => ['DN39'],
        'glasgow' => ['PA3'],
        'exeter' => ['EX5'],
        'southend' => ['SS2'],
        // Core central London (West End / City / Westminster) — the standard London fare
        // with £20 built in (directors, 11 Nov 2026). Shown as one fare, never itemised.
        'london-core' => ['EC1', 'EC2', 'EC3', 'EC4', 'WC1', 'WC2', 'SW1', 'W1'],
    ];

    /** Postcode areas wholly in Greater London → the London fixed fare. */
    private const LONDON_AREAS = ['E', 'EC', 'N', 'NW', 'SE', 'SW', 'W', 'WC', 'BR', 'CR', 'EN', 'HA', 'IG', 'SM', 'UB'];

    /** Areas that straddle London and the Home Counties: London fare only when the address says London. */
    private const LONDON_MIXED_AREAS = ['TW', 'KT', 'DA', 'RM'];

    /**
     * Find the special destination in either end; returns [destKey, otherEndText].
     * Drop-off is checked first, then pickup (an airport arrival).
     *
     * @return array{0: string|null, 1: string}
     */
    private function detectDestination(string $pickup, string $destination): array
    {
        if ($key = $this->airportKeyIn($destination)) {
            return [$key, $pickup]; // special is the drop-off → zone from the pickup
        }
        if ($key = $this->airportKeyIn($pickup)) {
            return [$key, $destination]; // special is the pickup → zone from the drop-off
        }

        return [null, $destination];
    }

    /**
     * The fixed-price destination key an address refers to, by name alias, then by
     * airport postcode, then by "Terminal N … Manchester" (Google's common name for
     * Manchester Airport, which contains no "airport"). Null when it's an ordinary
     * address.
     */
    private function airportKeyIn(string $text): ?string
    {
        $t = strtolower($text);

        // 1) Name aliases (airports/ports before the generic "london").
        foreach (self::DEST_ALIASES as $key => $aliases) {
            foreach ($aliases as $alias) {
                if (str_contains($t, $alias)) {
                    return $key;
                }
            }
        }

        // 2) Airport postcode (stable even when the name is odd).
        $outward = $this->outward($text);
        if ($outward !== null) {
            foreach (self::AIRPORT_POSTCODES as $key => $codes) {
                foreach ($codes as $code) {
                    // Exact district: PA3 is Glasgow Airport, PA30–PA38 is Oban/Mull.
                    if ($outward === $code) {
                        return $key;
                    }
                }
            }
        }

        // 2b) Anywhere in London = the ETO Central London fare + £20 built in (directors'
        //     final decision, 11 Nov 2026). Only the core codes used to match, so Canary
        //     Wharf, Wembley, Croydon… fell to mileage + drag (£685 V-Class).
        //     Airports are matched above first (TW6 Heathrow, City Airport by name).
        if ($outward !== null && preg_match('/^([A-Z]{1,2})\d/', $outward, $m)) {
            $area = $m[1];
            if (in_array($area, self::LONDON_AREAS, true)
                || (in_array($area, self::LONDON_MIXED_AREAS, true) && str_contains($t, 'london'))) {
                return 'london-core';
            }
        }
        if ($outward === null && preg_match('/(^|,)\s*london\s*(,|$|uk|united kingdom)/', $t)
            && ! preg_match('/london\s+(road|rd|street|st|lane|way|colney)\b/', $t)) {
            return 'london-core';
        }

        // 3) "Terminal N, Manchester" → Manchester Airport (Google drops "airport").
        if (str_contains($t, 'terminal') && str_contains($t, 'manchester')) {
            return 'manchester';
        }

        return null;
    }

    /**
     * Pickup zone slugs, most-specific first. The proven built-in detection always
     * provides a base zone; any office-defined DB zone whose postcode list contains
     * this exact outcode is PREPENDED (more specific), so staff can carve out a
     * dearer "deep" area (e.g. S71 Barnsley Deep) without ever losing the base zone
     * — so a fixed price always still resolves.
     */
    private function zonesFor(string $text): array
    {
        $base = $this->builtinZonesFor($text);
        $outward = $this->outward($text);
        if ($outward === null) {
            return $base;
        }

        $extra = \App\Models\PricingZone::where('is_active', true)->get()
            ->filter(fn ($z) => collect($z->postcode_prefixes ?? [])
                ->contains(fn ($p) => strtoupper(trim((string) $p)) === $outward))
            ->sortBy(fn ($z) => count($z->postcode_prefixes ?? [])) // fewest prefixes = most specific
            ->pluck('slug')
            ->reject(fn ($slug) => in_array($slug, $base, true) || in_array($slug, self::MILEAGE_TOWNS, true))
            ->values()
            ->all();

        return array_merge($extra, $base);
    }

    /**
     * Towns that USED to have their own fixed-fare zone and are now priced by the
     * mileage guide (+ drag only when both ends are away) — directors, 11 Nov 2026:
     * "Bakewell, Matlock and them lot should have mileage calculation, not fixed
     * pricing". Fixed fares: Sheffield, S20, Rotherham (+ Deep), Barnsley (+ Deep),
     * Chesterfield on Sheffield's prices, and Doncaster DN1–DN12 (fixed fares
     * re-activated by the directors, 20 Nov 2026: "Doncaster fixed pricing is right").
     */
    private const MILEAGE_TOWNS = ['worksop', 'mansfield', 'matlock'];

    /** The built-in (code) zone detection — the reliable base, DB layered on top. */
    private function builtinZonesFor(string $text): array
    {
        $outward = $this->outward($text);
        if ($outward !== null) {
            if (str_starts_with($outward, 'S20')) {
                return ['s20', 'sheffield'];
            }
            if (preg_match('/^S4\d$/', $outward)) {   // Chesterfield: same fares as Sheffield (directors, 11 Nov 2026)
                return ['sheffield'];
            }
            // Deep Rotherham (S62–S66) and Deep Barnsley (S71, S72, S75) — dearer on the routes
            // that carry their own fare (Liverpool, 20 Nov 2026); every other route falls
            // back to the base town's fare.
            if (preg_match('/^S6[2-6]$/', $outward)) {
                return ['rotherham-deep', 'rotherham'];
            }
            if (preg_match('/^S6[01]$/', $outward)) {
                return ['rotherham'];
            }
            if (in_array($outward, ['S71', 'S72', 'S75'], true)) {
                return ['barnsley-deep', 'barnsley'];
            }
            if (preg_match('/^S7[0-5]$/', $outward)) {
                return ['barnsley'];
            }
            if (preg_match('/^S8[01]$/', $outward)) {   // Worksop (S80/S81) → mileage guide
                return [];
            }
            // Doncaster is DN1–DN12 ONLY. The rest of the DN area is far away — Goole
            // (DN14), Scunthorpe/Brigg (DN15–20), Gainsborough (DN21), Retford (DN22),
            // Grimsby/Immingham (DN31–41) — and must NOT get the Doncaster fixed fare.
            // Doncaster fixed fares are back on (directors, 20 Nov 2026).
            if (in_array($outward, ['DN6', 'DN7', 'DN8', 'DN9', 'DN12'], true)) {
                return ['doncaster-deep', 'doncaster'];   // Deep Doncaster = Doncaster + £10
            }
            if (preg_match('/^DN(\d{1,2})$/', $outward, $dn) && (int) $dn[1] >= 1 && (int) $dn[1] <= 12) {
                return ['doncaster'];
            }
            // Mansfield and Matlock/Bakewell stay on the mileage guide (11 Nov 2026).

            // Sheffield is "S" + digits (S1–S99). NOT any code that merely starts with S —
            // ST (Stoke), SO (Southampton), SA (Swansea), SE (London), SK (Stockport)…
            if (preg_match('/^S\d{1,2}$/', $outward)) {
                return ['sheffield'];
            }

            // A real postcode that ISN'T one of our zones (e.g. DY11 Kidderminster) is
            // OUT OF AREA: no fixed zone at all, so the quote falls through to distance
            // pricing + the out-of-area dead-mileage charge. (This used to fall to the
            // Sheffield default below and get the cheap local fixed fare — a far-away
            // Kidderminster → Manchester Airport job was quoted the Sheffield £105.)
            return [];
        }

        // Fall back to a town name in the text.
        $t = strtolower($text);
        return match (true) {
            str_contains($t, 'chesterfield') => ['sheffield'],
            str_contains($t, 'rotherham') => ['rotherham'],
            str_contains($t, 'barnsley') => ['barnsley'],
            str_contains($t, 'sheffield') => ['sheffield'],
            // No postcode and no home-town name ("Huddersfield", "12 High Street"): it only
            // gets the Sheffield fare if Google measures it inside the home radius. Was a
            // blind Sheffield default — "Huddersfield" → Heathrow was quoted £290 not ~£555.
            default => $this->withinHomeRadius($text) ? ['sheffield'] : [],
        };
    }

    /**
     * DISTANCE BACKSTOP for every local fixed fare. Fixed airport fares are only for
     * pickups (or drop-offs) in our home catchment, and they skip the out-of-area
     * dead-mileage charge — so a far address wrongly matched to a local zone gets a
     * badly under-priced job (Kidderminster → Manchester Airport was quoted the Sheffield
     * £105). Whatever the address text says (postcode, a town name in a street like
     * "Sheffield Road, Birmingham", a stray "S3", or the default guess), check the REAL
     * distance from base: beyond cet.fixed_zone_max_miles (default 35) it is out of area
     * and gets distance pricing + dead mileage instead. One cached Maps lookup per
     * address per day; with no Maps key it can't tell and the zone rules alone decide.
     */
    /**
     * "Price on request" because the distance couldn't be measured — the widget turns
     * a null price into a quote request the office prices by hand (never a guess).
     */
    private function officeToConfirm(): array
    {
        return [
            'price' => null, 'price_with_vat' => null,
            'basis' => 'Price on request — our office will confirm the price',
            'miles' => null, 'fixed' => false, 'unmeasured' => true,
        ];
    }

    /**
     * True when a comma-separated part of the address IS a home town — Google's locality
     * ("…, Sheffield, UK", "…, Rotherham S60 1AA, UK"). A street like "Sheffield Road,
     * Birmingham" doesn't count: the part must be the town name alone.
     */
    private function namesHomeTown(string $text): bool
    {
        foreach (array_map('trim', explode(',', strtolower($text))) as $part) {
            $part = trim(preg_replace('/\s+[a-z]{1,2}\d[a-z\d]?(\s*\d[a-z]{2})?$/', '', $part));
            if (in_array($part, ['sheffield', 'rotherham', 'barnsley', 'chesterfield'], true)) {
                return true;
            }
        }

        return false;
    }

    /** True when the text holds a full UK postcode (e.g. "DY11 7RA"), not just "S3". */
    private function hasFullPostcode(string $text): bool
    {
        return (bool) preg_match('/\b[A-Z]{1,2}\d{1,2}[A-Z]?\s*\d[A-Z]{2}\b/i', $text);
    }

    /** @return bool|null true = far, false = local, null = couldn't measure */
    private function localEndIsOutOfArea(string $text): ?bool
    {
        $base = (string) config('cet.base.address');
        if ($base === '' || trim($text) === '') {
            return null;
        }

        // One cached lookup per address per day (keeps the Maps bill down). A Maps/DNS
        // failure must never break quoting — fall back to the zone rules alone.
        try {
            $d = \Illuminate\Support\Facades\Cache::remember(
                'zoneguard:'.md5(strtolower(trim($text))),
                now()->addDay(),
                fn () => $this->distance->resolve($base, $text),
            );
        } catch (\Throwable) {
            return null;
        }
        if (($d['source'] ?? null) === 'estimate' || ! isset($d['miles'])) {
            return null; // couldn't measure — the zone rules decide (or the office, if it's only a guess)
        }

        return (float) $d['miles'] > (float) config('cet.fixed_zone_max_miles', 35);
    }

    /**
     * True only when the address is MEASURED within the no-drag home radius of base.
     * Unknown / unmeasurable = false, so it never gets a home fixed fare by guesswork.
     */
    private function withinHomeRadius(string $text): bool
    {
        $base = (string) config('cet.base.address');
        if ($base === '' || trim($text) === '') {
            return false;
        }
        try {
            // (No Maps key → resolve() gives an 'estimate' → false below.)
            $d = \Illuminate\Support\Facades\Cache::remember(
                'zoneguard:'.md5(strtolower(trim($text))),
                now()->addDay(),
                fn () => $this->distance->resolve($base, $text),
            );
        } catch (\Throwable) {
            return false;
        }
        if (($d['source'] ?? null) === 'estimate' || ! isset($d['miles'])) {
            return false;
        }

        return (float) $d['miles'] <= $this->freeRoam->deadMileageFreeRadius();
    }

    /**
     * Extra on the MANCHESTER AIRPORT fixed fare for the further-out districts S25
     * (Dinnington/North Anston) and S26 (Kiveton/Aston/Swallownest), directors 11 Nov
     * 2026: Executive £125 (+£20, Estate follows at Executive + £10), Minibus £165,
     * Minibus XL £180, V-Class £190 (+£25). Every other route unchanged.
     */
    private function localUplift(string $text, string $destKey, string $slug): float
    {
        // S36 (Penistone, Stocksbridge, Deepcar) is on Sheffield's fares, +£30 to
        // Heathrow only (directors, 10 Dec 2026: Penistone → Heathrow Executive £320).
        if ($destKey === 'heathrow' && $this->outward($text) === 'S36') {
            return 30.0;
        }
        if ($destKey !== 'manchester' || ! in_array($this->outward($text), ['S25', 'S26'], true)) {
            return 0.0;
        }

        return in_array($slug, ['executive', 'estate'], true) ? 20.0 : 25.0;
    }

    /** The outward code (e.g. "S20") from an address, if present. */
    private function outward(string $text): ?string
    {
        if (preg_match('/\b([A-Z]{1,2}\d{1,2}[A-Z]?)\s*\d[A-Z]{2}\b/i', $text, $m)) {
            return strtoupper($m[1]);
        }
        if (preg_match('/\b(S\d{1,2}[A-Z]?)\b/i', $text, $m)) {
            return strtoupper($m[1]);
        }

        return null;
    }
}
