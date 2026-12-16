<?php

namespace App\Http\Controllers;

use App\Enums\BookingStatus;
use App\Models\Booking;
use App\Models\User;
use App\Services\BookingStatusService;
use App\Services\Compliance\DriverComplianceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Live despatch board (admin). One-tap driver allocation (manual or rotation
 * auto-allocate) and one-tap job status changes across the full lifecycle.
 */
class DespatchController extends Controller
{
    public function __construct(
        private readonly BookingStatusService $status,
        private readonly DriverComplianceService $compliance,
    ) {}

    public function index(Request $request, \App\Services\RotationService $rotation): View
    {
        $date = $request->date('date') ?? today();

        $bookings = Booking::with(['customer', 'vehicleType', 'driver', 'airport', 'calendarEvent'])
            ->whereDate('pickup_at', $date)
            ->orderBy('pickup_at')
            ->get();

        // Group by status for the board columns.
        $columns = collect(BookingStatus::cases())
            ->mapWithKeys(fn (BookingStatus $s) => [$s->value => $bookings->where('status', $s)->values()]);

        $drivers = $this->drivers();
        $blockedDrivers = $drivers
            ->map(fn (User $d) => ['name' => $d->name, 'reason' => $this->compliance->blockReason($d)])
            ->filter(fn ($d) => $d['reason'] !== null)
            ->values();

        // Last GPS ping age (seconds) per tracked job — the board shows it as a
        // live-ticking chip that ambers then reds as the signal stales.
        $pingAges = \App\Models\DriverLocation::query()
            ->whereIn('booking_id', $bookings->pluck('id'))
            ->selectRaw('booking_id, MAX(captured_at) as last_at')
            ->groupBy('booking_id')
            ->pluck('last_at', 'booking_id')
            ->map(fn ($at) => (int) abs(now()->diffInSeconds(\Illuminate\Support\Carbon::parse($at))));

        // Rotation at a glance — whose turn it is next and who did the last job,
        // per airport × executive vehicle type, so dispatch can allocate the right
        // driver without opening the rotation page. Read-only; advances nothing.
        $overview = $rotation->overview();
        $rotationTurns = collect($overview['rows'])->filter(fn ($r) => $r['seeded'] || $r['last_booking'])->values();
        $multipleRotationVehicles = collect($overview['rows'])->pluck('vehicle_type.id')->unique()->count() > 1;

        return view('despatch.board', [
            'date' => $date,
            'columns' => $columns,
            'statuses' => BookingStatus::cases(),
            'drivers' => $drivers,
            'blockedDrivers' => $blockedDrivers,
            'pingAges' => $pingAges,
            'rotationTurns' => $rotationTurns,
            'rotationDrivers' => $overview['drivers'],
            'multipleRotationVehicles' => $multipleRotationVehicles,
            'totals' => [
                'all' => $bookings->count(),
                'unallocated' => $bookings->where('status', BookingStatus::Pending)->count(),
                'active' => $bookings->whereIn('status', [BookingStatus::Accepted, BookingStatus::EnRoute, BookingStatus::Arrived, BookingStatus::Collected])->count(),
            ],
        ]);
    }

    public function allocate(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'driver_id' => ['required', Rule::exists('users', 'id')],
        ]);

        $driver = User::findOrFail($data['driver_id']);

        // Compliance gate: never dispatch a driver with an expired required
        // document (protects the operator licence).
        if ($reason = $this->compliance->blockReason($driver)) {
            throw ValidationException::withMessages([
                'driver_id' => "Cannot allocate to {$driver->name}: {$reason}. Update the document first.",
            ]);
        }

        $this->status->allocateDriver($booking, $driver, $request->user());
        // A human picked this driver — lock it so the calendar-tag auto-reconcile
        // never moves it back.
        $booking->fresh()->lockDriverChoice();

        return back()->with('status', "{$booking->reference} allocated to {$driver->name}.");
    }

    public function autoAllocate(Request $request, Booking $booking): RedirectResponse
    {
        $booking = $this->status->autoAllocate($booking, $request->user());

        // If rotation landed on a non-compliant driver, undo it and flag — don't
        // silently dispatch an expired driver.
        if ($booking->driver && ($reason = $this->compliance->blockReason($booking->driver))) {
            $blocked = $booking->driver->name;
            $booking->forceFill(['driver_id' => null, 'status' => BookingStatus::Pending->value])->save();

            return back()->with('status', "{$booking->reference}: {$blocked} is blocked ({$reason}). Left unallocated — allocate a compliant driver.");
        }

        $message = $booking->driver
            ? "{$booking->reference} auto-allocated to {$booking->driver->name}."
            : "{$booking->reference} uses a non-rotation vehicle — allocate a driver manually.";

        return back()->with('status', $message);
    }

    public function updateStatus(Request $request, Booking $booking): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(BookingStatus::values())],
        ]);

        try {
            $this->status->transition($booking, BookingStatus::from($data['status']), $request->user());
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['status' => $e->getMessage()]);
        }

        return back()->with('status', "{$booking->reference} → ".BookingStatus::from($data['status'])->label().'.');
    }

    /**
     * Admin override from the board: set a job to ANY status in one tap —
     * quick-close (Completed / No Show / Cancelled) or wind it BACK when a
     * driver taps the wrong button (e.g. En Route by accident → back to
     * Accepted). Bypasses the normal step order, still logged with the actor.
     */
    public function quickStatus(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'status' => ['required', Rule::in(BookingStatus::values())],
        ]);

        $to = BookingStatus::from($data['status']);
        $this->status->forceTransition($booking, $to, $request->user(), note: 'Admin override from the dispatch board');

        // Back to PENDING = back in the pool: no driver on it (QA 25 Nov 2026 — the
        // driver stayed attached and saw "Pending — no further action").
        if ($to === BookingStatus::Pending && $booking->fresh()->driver_id) {
            $booking->fresh()->forceFill(['driver_id' => null])->save();
            app(\App\Services\Telephony\TwilioProxyService::class)->closeSession($booking->fresh(), 'returned to pending');
        }

        return back()->with('status', "{$booking->reference} → {$to->label()}.");
    }

    /**
     * Admin re-tie / un-tie: move a job to a different driver at ANY stage, or
     * remove the driver entirely (job returns to Pending for reallocation).
     * Compliance-gated and written to the booking's history.
     */
    public function reassign(Request $request, Booking $booking): RedirectResponse
    {
        abort_unless($request->user()->isAdmin(), 403);

        $data = $request->validate([
            'driver_id' => ['nullable', Rule::exists('users', 'id')],
        ]);

        $from = $booking->driver?->name ?? 'unassigned';

        // Un-tie: clear the driver and put the job back in the pending pool.
        if (blank($data['driver_id'] ?? null)) {
            $booking->statusHistory()->create([
                'from_status' => $booking->status->value,
                'to_status' => BookingStatus::Pending->value,
                'changed_by' => $request->user()->id,
                'note' => "Driver removed (was {$from})",
                'created_at' => now(),
            ]);
            $booking->forceFill(['driver_id' => null, 'status' => BookingStatus::Pending->value])->save();
            // A human deliberately unassigned it — don't let auto-reconcile refill it.
            $booking->lockDriverChoice();

            // Untied → the removed driver loses the masked line immediately.
            app(\App\Services\Telephony\TwilioProxyService::class)->closeSession($booking, 'driver removed');

            return back()->with('status', "{$booking->reference}: driver removed — back in Unallocated.");
        }

        $driver = User::findOrFail($data['driver_id']);

        // Never dispatch a driver with expired documents.
        if ($reason = $this->compliance->blockReason($driver)) {
            throw ValidationException::withMessages([
                'driver_id' => "Cannot reassign to {$driver->name}: {$reason}. Update the document first.",
            ]);
        }

        $oldDriverId = $booking->driver_id;
        $this->assignTo($booking, $driver, $request->user(), $from);

        // The return leg follows its outbound (directors, 4 Dec 2026: "the Guillaume job is
        // mine, so obviously the return is mine as well"). Only when the return was on the
        // same driver as before (or nobody), so a deliberately different return is kept.
        $alsoReturn = '';
        if (! $booking->is_return_leg && $booking->linked_booking_id
            && ($ret = Booking::find($booking->linked_booking_id)) && ! $ret->status->isTerminal()
            && ($ret->driver_id === null || (int) $ret->driver_id === (int) $oldDriverId)
            && (int) $ret->driver_id !== (int) $driver->id) {
            $this->assignTo($ret, $driver, $request->user(), $ret->driver?->name ?? 'unassigned');
            $ret->fresh()->lockDriverChoice();
            $alsoReturn = ' The return '.$ret->reference.' moved too.';
        }

        // A human chose this driver — lock it against the calendar-tag reconcile.
        $booking->fresh()->lockDriverChoice();

        return back()->with('status', "{$booking->reference} reassigned to {$driver->name}.{$alsoReturn}");
    }

    /** Put $driver on $booking: allocate from the pool, or swap mid-flow keeping its status. */
    private function assignTo(Booking $booking, User $driver, User $by, string $from): void
    {
        if ($booking->status === BookingStatus::Pending) {
            // From the pool this is just a normal allocation.
            $this->status->allocateDriver($booking, $driver, $by);
        } else {
            // Mid-flow swap: keep the job's current status, change the person.
            // An ACCEPTED job goes back to an offer: the new driver never accepted it
            // (QA 25 Nov 2026: it stayed "Accepted" under someone who'd never seen it).
            $wasAccepted = $booking->status === BookingStatus::Accepted;
            $toStatus = $wasAccepted ? BookingStatus::Allocated : $booking->status;
            $booking->statusHistory()->create([
                'from_status' => $booking->status->value,
                'to_status' => $toStatus->value,
                'changed_by' => $by->id,
                'note' => "Reassigned from {$from} to {$driver->name}"
                    .($wasAccepted ? ' — acceptance cleared, new driver must accept' : ''),
                'created_at' => now(),
            ]);
            $booking->forceFill(['driver_id' => $driver->id, 'status' => $toStatus->value])->save();

            // Fresh masked session for the new driver; the old one dies now.
            app(\App\Services\Telephony\TwilioProxyService::class)->reassignDriver($booking->fresh(['customer']), $driver);

            // Tell the new driver straight away.
            try {
                app(\App\Services\Push\WebPushService::class)->sendToUser($driver,
                    'Job moved to you — '.$booking->pickup_at->timezone(config('app.timezone'))->format('D d M, H:i'),
                    $booking->reference.' · '.\Illuminate\Support\Str::before((string) $booking->displayPickupAddress(), ','),
                    ['url' => route('driver.job', $booking), 'tag' => 'job-'.$booking->id]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('Reassign push failed: '.$e->getMessage());
            }
        }

    }

    /** @return Collection<int, User> */
    private function drivers()
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('driverProfile')
            ->with('driverProfile.defaultVehicle')
            ->orderBy('name')
            ->get();
    }
}
