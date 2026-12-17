<?php

namespace App\Http\Controllers\Driver;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Driver mobile app (mobile-browser, no app store). Today / tomorrow / this
 * week filters and one-tap status updates that capture the driver's GPS
 * position at the moment of each change.
 */
class JobController extends Controller
{
    public function __construct(private readonly BookingStatusService $status) {}

    public function index(Request $request): View
    {
        $filter = $request->query('filter', 'today');
        $driverId = $request->user()->id;

        [$from, $to, $label] = match ($filter) {
            'tomorrow' => [today()->addDay()->startOfDay(), today()->addDay()->endOfDay(), 'Tomorrow'],
            'week' => [today()->startOfDay(), today()->endOfWeek(), 'This Week'],
            default => [today()->startOfDay(), today()->endOfDay(), 'Today'],
        };

        // A job that started before midnight and isn't finished yet (late-night
        // run still on the road) must stay on Today/This Week — otherwise the
        // driver loses it at 00:00 and can't mark Arrived/POB/Complete.
        $carryOver = $filter !== 'tomorrow';
        $finished = [BookingStatus::Complete->value, BookingStatus::Cancelled->value, BookingStatus::NoShow->value];

        $jobs = Booking::with(['customer', 'vehicleType', 'airport', 'stops'])
            ->forDriver($driverId)
            ->where(function ($q) use ($from, $to, $carryOver, $finished) {
                $q->whereBetween('pickup_at', [$from, $to]);
                if ($carryOver) {
                    $q->orWhere(fn ($o) => $o->whereBetween('pickup_at', [$from->copy()->subDay(), $from])
                        ->whereNotIn('status', $finished));
                }
            })
            ->whereNotIn('status', [BookingStatus::Cancelled->value])
            ->orderBy('pickup_at')
            ->get();

        $extraCars = $this->extraCarsFor($request->user(), $from, $to);

        return view('driver.jobs', compact('jobs', 'filter', 'label', 'extraCars'));
    }

    /**
     * Jobs where this driver is an EXTRA car on someone else's multi-car job
     * (directors, 9 Dec 2026: Maj couldn't see his Car 2 job in the app). Matched
     * on the driver's phone (account or Drivers directory), last 10 digits, so a
     * same-named driver never picks up someone else's car. Each opens that car's
     * own link sheet.
     *
     * @return array<int, array{booking: Booking, token: string, car: int}>
     */
    private function extraCarsFor(\App\Models\User $user, $from, $to): array
    {
        $tail = fn (?string $p) => substr(preg_replace('/\D+/', '', (string) $p), -10);
        $mine = array_filter(array_unique([$tail($user->phone), $tail($user->coverDriver?->phone)]), fn ($t) => strlen($t) === 10);
        if ($mine === []) {
            return [];
        }

        $out = [];
        Booking::with(['customer', 'vehicleType', 'airport'])
            ->whereBetween('pickup_at', [$from->copy()->subDay(), $to])
            ->whereNotIn('status', [BookingStatus::Cancelled->value, BookingStatus::NoShow->value])
            ->where('meta', 'like', '%extra_drivers%')
            ->orderBy('pickup_at')
            ->get()
            ->each(function (Booking $b) use (&$out, $mine, $tail, $from, $to) {
                foreach ($b->extraDrivers() as $i => $d) {
                    if (! in_array($tail($d['phone'] ?? ''), $mine, true)) {
                        continue;
                    }
                    $done = in_array($d['status'] ?? '', ['complete', 'cancelled', 'no_show'], true);
                    $inRange = $b->pickup_at->between($from, $to) || (! $done && $b->pickup_at->lt($from));
                    if ($inRange) {
                        $out[] = ['booking' => $b, 'token' => $d['token'], 'car' => $i + 2, 'status' => $d['status'] ?? 'allocated'];
                    }
                }
            });

        return $out;
    }

    public function show(Request $request, Booking $booking): View
    {
        $this->authoriseOwnership($request, $booking);
        $booking->load(['customer', 'vehicleType', 'airport', 'stops', 'calendarEvent']);

        // Keep the job screen in step with the LIVE calendar (read-only).
        app(\App\Services\Calendar\LiveCalendarRefresh::class)->refresh($booking);

        return view('driver.job', compact('booking'));
    }

    public function updateStatus(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);

        $data = $request->validate([
            'status' => ['required', Rule::in(BookingStatus::values())],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric'],
        ]);

        // GPS is MANDATORY for a DRIVER on every forward stage — no negotiation, no
        // override. Set off needs location ON; Arrived/POB need the driver AT the
        // pickup and Complete AT the drop-off (within the arrival radius). Anything
        // off or too far is refused and the office flagged. (The office acting on
        // someone else's job is exempt; a point CET can't geocode fails OPEN.)
        $actorIsDriver = $request->user()->id === $booking->driver_id;
        $target = BookingStatus::from($data['status']);
        if ($actorIsDriver && self::locationRequired($target)) {
            [$reason, $label, $msg] = self::locationGate($booking, $target, $data);
            if ($reason !== null) {
                $booking->flagLocationBlocked($label, $reason);

                return back()->with('arriveError', $msg);
            }
        }

        try {
            // Complete from the drop-off always works, even if an intermediate tap
            // (e.g. "Passenger on board") was missed on a long job — the only rule
            // is the within-1-mile-of-drop-off check above. Everything else follows
            // the normal sequential flow.
            if ($target === BookingStatus::Complete && $actorIsDriver) {
                $this->status->completeByDriver($booking, $request->user(), $data['lat'] ?? null, $data['lng'] ?? null);
            } else {
                $this->status->transition(
                    $booking,
                    $target,
                    $request->user(),
                    lat: $data['lat'] ?? null,
                    lng: $data['lng'] ?? null,
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }

        // On set off, work out the ETA to the pickup from where they are now; on
        // complete, flag the office if the whole timeline looks batch-updated.
        if ($target === BookingStatus::EnRoute) {
            $booking->recordEnRouteEta($data['lat'] ?? null, $data['lng'] ?? null);
        } elseif ($target === BookingStatus::Complete) {
            $booking->flagBatchUpdate();
        }

        return back()->with('status', 'Status updated to '.$target->label().'.');
    }

    /**
     * Multi-stop journeys: at each via stop the driver taps "Arrived at stop"
     * (starts a waiting clock we record) and then "Picked up" (stops it and
     * advances to the next stop). Only acts while a stop is still outstanding.
     */
    public function reachStop(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);

        return $this->handleStopEvent($booking, $request->input('event', 'picked_up'), $request);
    }

    /** Shared arrive/pick-up handling for a via stop (used by the link too). */
    public static function handleStopEvent(Booking $booking, string $event, ?Request $request = null): RedirectResponse
    {
        if ($booking->status !== BookingStatus::Collected || $booking->allViaStopsReached()) {
            return back();
        }

        $i = $booking->currentStopIndex();
        if ($i === null) {
            return back();
        }

        if ($event === 'arrived') {
            // GPS-verify the driver is actually AT this stop — so "arrived" can't
            // be stamped while they're still at the pickup (or anywhere else).
            $lat = $request?->filled('lat') ? (float) $request->input('lat') : null;
            $lng = $request?->filled('lng') ? (float) $request->input('lng') : null;
            $acc = $request?->filled('accuracy') ? (float) $request->input('accuracy') : null;
            $where = $booking->checkDriverAtStop($i, $lat, $lng, $acc);

            if ($where === 'far') {
                return back()->with('stopError',
                    'You don’t look like you’re at stop '.($i + 1).' yet — tap “I’ve arrived” once you’re there.');
            }

            $booking->markStopArrived($i, gpsVerified: $where === 'ok');

            return back()->with('status', 'Arrived at stop '.($i + 1).' — waiting time is now running.');
        }

        $booking->markStopPickedUp($i);

        // Shared/multi-pickup: this passenger is now aboard — move the masked line
        // on to the next pickup party (their number goes live, this one's drops).
        // Best-effort; a telephony hiccup must never block the driver's tap. The
        // switchboard follows the current party automatically; this re-points a
        // Twilio Proxy session.
        try {
            app(\App\Services\Telephony\TwilioProxyService::class)->syncCustomerParticipant($booking->fresh());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Proxy resync after stop pickup failed', [
                'booking' => $booking->reference, 'error' => $e->getMessage(),
            ]);
        }

        $verb = $booking->stopActionVerb(); // "Picked up" (outbound) / "Dropped off" (return)

        return back()->with('status', $booking->allViaStopsReached()
            ? $verb.' — that was the last stop. Head to the drop-off.'
            : $verb.' at stop '.($i + 1).' — head to the next one.');
    }

    /** Driver OKs the "collect the cash" reminder on a cash job. */
    public function acknowledgeCash(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        $booking->acknowledgeCashCollect($request->user());

        return back()->with('status', 'Thanks — noted you’ll collect the cash.');
    }

    /**
     * Driver records the actual cash they collected (£). Logs a tracked cash
     * transaction so the office always knows what's been paid and what's left.
     * Admin-side only — the customer is never emailed about cash.
     */
    public function recordCash(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);
        $booking->recordCashCollected((float) $data['amount'], $request->user());

        return back()->with('status', 'Cash recorded: £'.number_format((float) $data['amount'], 2).'. Thanks.');
    }

    /** Driver confirms they've collected the child seat(s) from the office. */
    public function confirmChildSeats(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        $booking->confirmChildSeatsCollected($request->user());

        return back()->with('status', 'Thanks — child seat collection confirmed.');
    }

    /** Driver confirms they've read the office notes for this job. */
    public function confirmNotes(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        $booking->confirmDriverNotesRead($request->user());

        return back()->with('status', 'Thanks — noted you’ve read the job notes.');
    }

    /**
     * Driver taps "I'm on it" at the ~30-min checkpoint — tells the office the
     * job's covered so the emergency escalation doesn't fire. No decline option.
     */
    /** The driver's phone reports its location state for this job (allowed / declined / off …). */
    public function locationState(Request $request, Booking $booking): \Illuminate\Http\JsonResponse
    {
        $this->authoriseOwnership($request, $booking);
        $data = $request->validate(['state' => ['required', Rule::in(Booking::LOC_STATES)]]);
        $booking->recordLocationState($data['state']);

        return response()->json(['ok' => true]);
    }

    public function confirmGettingReady(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        $booking->confirmGettingReady($request->user());

        return back()->with('status', 'Thanks — you’re marked as on it. Drive safe.');
    }

    /**
     * Answer an office "request location": record a one-off position for this
     * job (works even before Set off) so the office can see where the driver is.
     */
    public function shareLocation(Request $request, Booking $booking, \App\Services\DriverLocationService $locations): \Illuminate\Http\JsonResponse
    {
        $this->authoriseOwnership($request, $booking);

        $data = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'heading' => ['nullable', 'numeric'],
            'speed' => ['nullable', 'numeric'],
            'accuracy' => ['nullable', 'numeric'],
        ]);

        $ping = $locations->recordRequestedPing($request->user(), $booking, (float) $data['lat'], (float) $data['lng'], $data);

        return response()->json(['shared' => $ping !== null]);
    }

    /** Driver declines an offered job — it returns to the office pool. */
    public function decline(Request $request, Booking $booking): RedirectResponse
    {
        $this->authoriseOwnership($request, $booking);
        try {
            $this->status->declineJob($booking, $request->user());
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('driver.jobs')->with('status', 'Job declined and returned to the office.');
    }

    /**
     * Driver earnings — completed jobs and THEIR PAY (from the payroll set per
     * job), never the customer fare. Drivers must not see booking prices.
     */
    public function earnings(Request $request): View
    {
        $driverId = $request->user()->id;

        $base = Booking::forDriver($driverId)->where('status', BookingStatus::Complete->value);
        $pay = fn ($q) => (float) $q->get()->sum(fn (Booking $b) => $b->driverPay() ?? 0);

        return view('driver.earnings', [
            'today' => [
                'jobs' => (clone $base)->whereDate('pickup_at', today())->count(),
                'earnings' => $pay((clone $base)->whereDate('pickup_at', today())),
            ],
            'week' => [
                'jobs' => (clone $base)->whereBetween('pickup_at', [today()->startOfWeek(), today()->endOfWeek()])->count(),
                'earnings' => $pay((clone $base)->whereBetween('pickup_at', [today()->startOfWeek(), today()->endOfWeek()])),
            ],
            'recent' => (clone $base)->with('vehicleType')->orderByDesc('pickup_at')->limit(20)->get(),
        ]);
    }

    /** JSON: count of offered (allocated, unaccepted) jobs — for live polling. */
    public function offersCount(Request $request)
    {
        return response()->json([
            'offers' => Booking::forDriver($request->user()->id)
                ->where('status', BookingStatus::Allocated->value)->count(),
        ]);
    }

    private function authoriseOwnership(Request $request, Booking $booking): void
    {
        abort_unless($booking->driver_id === $request->user()->id, 403);
    }

    /**
     * Status changes a DRIVER may only make with location on — the whole job from
     * SET OFF through completion. Accept is excluded (a driver may accept a job
     * days ahead, when location is irrelevant); cancel/no-show are office-only.
     */
    public static function locationRequired(BookingStatus $status): bool
    {
        return in_array($status, [
            BookingStatus::EnRoute,
            BookingStatus::Arrived,
            BookingStatus::Collected,
            BookingStatus::Complete,
        ], true);
    }

    /**
     * Decide whether a forward-stage tap has a location problem, shared by the
     * logged-in driver app and the shareable link. GPS is mandatory and there is no
     * override, so a non-null reason always means BLOCK. Returns [reason, label,
     * message]; reason is null when the fix is fine. "Set off" only needs location
     * ON; Arrived/POB need the driver at the pickup, Complete at the drop-off. A
     * point CET can't geocode fails OPEN (not the driver's fault).
     *
     * @param  array{lat?:float|null,lng?:float|null,accuracy?:float|null}  $data
     * @return array{0:?string,1:string,2:?string}
     */
    public static function locationGate(Booking $booking, BookingStatus $target, array $data): array
    {
        $lat = $data['lat'] ?? null;
        $lng = $data['lng'] ?? null;
        $acc = $data['accuracy'] ?? null;
        $place = $target === BookingStatus::Complete ? 'drop-off' : 'pickup';

        if ($lat === null || $lng === null) {
            return ['no_location', $target->label(),
                'Turn your location on to mark this — CET needs to see you. GPS has to be on'
                .($target === BookingStatus::EnRoute ? '.' : ' and you at the '.$place.'.')];
        }
        if (in_array($target, [BookingStatus::Arrived, BookingStatus::Collected], true)
            && $booking->checkDriverAtPickup($lat, $lng, $acc) === 'far') {
            return $target === BookingStatus::Arrived
                ? ['far', 'Arrived', 'You’re not at the pickup yet — you can mark Arrived once you’re there (within about 1.5 miles).']
                : ['far', 'Passenger on board', 'Mark “Passenger on board” at the pickup — you’re not close enough yet.'];
        }
        if ($target === BookingStatus::Complete
            && $booking->checkDriverAtDropoff($lat, $lng, $acc) === 'far') {
            return ['far', 'Complete', 'You’re not at the drop-off yet — complete the job once you’ve actually dropped the passenger off.'];
        }

        return [null, $target->label(), null];
    }
}
