<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\ConsentController;
use App\Http\Controllers\CorporateController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DespatchController;
use App\Http\Controllers\Driver\JobController;
use App\Http\Controllers\Driver\LocationController;
use App\Http\Controllers\ErasureController;
use App\Http\Controllers\FixedPriceController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TrackingController;
use App\Http\Controllers\WaitingListController;
use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

// Public landing → send to login (or dashboard if already authenticated).
Route::get('/', function () {
    return redirect()->route(auth()->check() ? 'dashboard' : 'login');
});

// Deploy helper: reset the WEB PHP OPcache so a git deploy is picked up
// immediately (php artisan optimize:clear does NOT touch OPcache, so stale
// bytecode could otherwise be served to some requests after a deploy). Guarded
// by a token derived from APP_KEY — no extra env needed. Called by
// `php artisan cet:opcache-clear`.
Route::get('__cet/opcache/{token}', function (string $token) {
    $key = (string) config('app.key');
    $expected = $key !== '' ? hash_hmac('sha256', 'opcache-reset', $key) : '';
    abort_unless($expected !== '' && hash_equals($expected, $token), 404);

    $reset = function_exists('opcache_reset') ? (bool) opcache_reset() : false;

    return response()->json(['opcache_reset' => $reset, 'at' => now()->toIso8601String()]);
})->name('cet.opcache');

// ----- PWA assets ----------------------------------------------------------
// Served as static files by the webserver in production; these routes make
// them available under any server config (and in tests). No auth — the
// manifest/worker/offline page contain no data.
Route::get('manifest.webmanifest', fn () => response()->file(
    public_path('manifest.webmanifest'), ['Content-Type' => 'application/manifest+json']
))->name('pwa.manifest');
Route::get('sw.js', fn () => response()->file(
    public_path('sw.js'), ['Content-Type' => 'application/javascript', 'Service-Worker-Allowed' => '/']
))->name('pwa.sw');
Route::get('offline.html', fn () => response()->file(public_path('offline.html')))->name('pwa.offline');

// ----- Authentication ----------------------------------------------------
// Login is rate limited at the form-request level (5 attempts / email+IP).
Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('login', [AuthenticatedSessionController::class, 'store'])
        ->middleware('throttle:10,1');
    // Forgot password (24 Nov 2026): reset link to the account email + office inbox.
    Route::get('forgot-password', [\App\Http\Controllers\Auth\StaffPasswordResetController::class, 'request'])->name('password.request');
    Route::post('forgot-password', [\App\Http\Controllers\Auth\StaffPasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('reset-password/{token}', [\App\Http\Controllers\Auth\StaffPasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('reset-password', [\App\Http\Controllers\Auth\StaffPasswordResetController::class, 'update'])->middleware('throttle:10,1')->name('password.reset.update');
});

Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// Set-your-own-password (forced first-login flow + voluntary change). Sits
// OUTSIDE the password-change gate so a flagged user can actually reach it.
Route::middleware('auth')->group(function () {
    // Keep-alive heartbeat: an open Command Centre tab pings this so the session
    // never idles out mid-shift, and picks up a fresh CSRF token. Tiny JSON, no
    // DB work beyond the session touch the request already does.
    Route::get('keep-alive', fn () => response()->json(['ok' => true, 'token' => csrf_token()]))
        ->name('keep-alive');

    Route::get('password/change', [\App\Http\Controllers\Auth\PasswordController::class, 'edit'])->name('password.change');
    Route::put('password/change', [\App\Http\Controllers\Auth\PasswordController::class, 'update'])
        ->middleware('throttle:10,1')->name('password.update');
    // Stop "view as driver" — available to the impersonated session (any role).
    Route::post('stop-impersonating', [\App\Http\Controllers\Admin\ImpersonationController::class, 'stop'])->name('impersonate.stop');
});

// ----- Authenticated area ------------------------------------------------
Route::middleware(['auth', \App\Http\Middleware\RequirePasswordChange::class])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::post('dashboard/fix-times', [DashboardController::class, 'fixTimes'])->middleware('throttle:10,1')->name('dashboard.fix-times');
    Route::get('jobs/day', [DashboardController::class, 'day'])->name('jobs.day');
    // Month calendar of every booking (admin; controller guards the role).
    Route::get('calendar', [\App\Http\Controllers\CalendarController::class, 'index'])->name('calendar.index');
    // Live fleet map (admin).
    Route::get('fleet/map', [\App\Http\Controllers\FleetMapController::class, 'index'])->name('fleet.map');
    Route::get('fleet/positions', [\App\Http\Controllers\FleetMapController::class, 'data'])->middleware('throttle:120,1')->name('fleet.positions');
    // Pull a calendar-only job into the booking system (admin only).
    Route::post('jobs/import', [\App\Http\Controllers\CalendarJobController::class, 'store'])
        ->middleware('role:admin', 'throttle:30,1')->name('jobs.import');
    // Pull EVERY calendar-only job for a day into bookings in one tap.
    Route::post('jobs/import-all', [\App\Http\Controllers\CalendarJobController::class, 'storeAll'])
        ->middleware('role:admin', 'throttle:20,1')->name('jobs.import-all');

    // Bookings — admins and corporate clients. (The old standalone "Get a quote"
    // tool was retired: the booking form shows a live price before you confirm, so
    // quoting and booking happen on one screen.)
    Route::middleware('role:admin,corporate_client')->group(function () {
        Route::get('bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('bookings', [BookingController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('bookings.store');

        // Address autocomplete (server-side proxy to Google Places).
        Route::get('places/autocomplete', [\App\Http\Controllers\PlacesController::class, 'autocomplete'])
            ->middleware('throttle:120,1')->name('places.autocomplete');
        // Full postcode → every address list (Royal Mail PAF via getAddress.io).
        Route::get('places/addresses', [\App\Http\Controllers\PlacesController::class, 'addresses'])
            ->middleware('throttle:120,1')->name('places.addresses');
        // Resolve a chosen address to its postcode + canonical full address.
        Route::get('places/resolve', [\App\Http\Controllers\PlacesController::class, 'resolve'])
            ->middleware('throttle:120,1')->name('places.resolve');

        // Live fare estimate (fixed airport price / free-roam distance).
        Route::get('pricing/estimate', [\App\Http\Controllers\PricingController::class, 'estimate'])
            ->middleware('throttle:120,1')->name('pricing.estimate');
        // Full per-vehicle fare strip for the admin form — includes via-stop fee + extras.
        Route::post('pricing/strip', [\App\Http\Controllers\PricingController::class, 'strip'])
            ->middleware('throttle:120,1')->name('pricing.strip');
    });

    Route::get('bookings', [BookingController::class, 'index'])->name('bookings.index');

    // Amend / cancel an existing booking + customer comms (admin only).
    Route::middleware('role:admin')->group(function () {
        // CSV export of the current list view (registered before the {booking}
        // wildcard so "export" isn't mistaken for a booking id).
        Route::get('bookings/export', [BookingController::class, 'export'])->middleware('throttle:12,1')->name('bookings.export');
        Route::get('bookings/{booking}/edit', [BookingController::class, 'edit'])->name('bookings.edit');
        Route::put('bookings/{booking}', [BookingController::class, 'update'])->middleware('throttle:30,1')->name('bookings.update');
        Route::post('bookings/{booking}/cancel', [BookingController::class, 'cancel'])->name('bookings.cancel');
        Route::get('bookings/{booking}/cancellation-email/preview', [BookingController::class, 'previewCancellationEmail'])->name('bookings.cancellation-email.preview');
        Route::get('bookings/{booking}/confirmation-email/preview', [BookingController::class, 'previewConfirmationEmail'])->name('bookings.confirmation-email.preview');
        Route::get('bookings/{booking}/confirmation-email/download', [BookingController::class, 'downloadConfirmation'])->name('bookings.confirmation-email.download');
        Route::post('bookings/confirmation-email/preview', [BookingController::class, 'previewNewConfirmationEmail'])->name('bookings.confirmation-email.preview-new');
        Route::post('bookings/{booking}/confirmation-email/resend', [BookingController::class, 'resendConfirmationEmail'])->middleware('throttle:20,1')->name('bookings.confirmation-email.resend');
        Route::post('bookings/{booking}/cancellation-email', [BookingController::class, 'sendCancellationEmail'])->middleware('throttle:20,1')->name('bookings.cancellation-email.send');
        Route::post('bookings/{booking}/postpone', [BookingController::class, 'postpone'])->middleware('throttle:30,1')->name('bookings.postpone');
        Route::post('bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])->middleware('throttle:30,1')->name('bookings.reschedule');
        Route::post('bookings/{booking}/return-leg', [BookingController::class, 'createReturnLeg'])->middleware('throttle:30,1')->name('bookings.return-leg');
        Route::post('bookings/{booking}/unlink-return', [BookingController::class, 'unlinkReturn'])->middleware('throttle:30,1')->name('bookings.unlink-return');
        Route::get('bookings/{booking}/match-return/search', [BookingController::class, 'matchReturnSearch'])->middleware('throttle:60,1')->name('bookings.match-return.search');
        Route::post('bookings/{booking}/match-return', [BookingController::class, 'matchReturn'])->middleware('throttle:30,1')->name('bookings.match-return');
        Route::post('bookings/{booking}/clear-audit', [BookingController::class, 'clearAudit'])->middleware('throttle:60,1')->name('bookings.clear-audit');
        Route::delete('bookings/{booking}', [BookingController::class, 'destroy'])->middleware('throttle:30,1')->name('bookings.destroy');
        Route::post('bookings-bulk', [BookingController::class, 'bulk'])->middleware('throttle:30,1')->name('bookings.bulk');
        // Standing / recurring bookings.
        Route::get('recurring-bookings', [\App\Http\Controllers\Admin\RecurringBookingController::class, 'index'])->name('recurring.index');
        Route::post('recurring-bookings', [\App\Http\Controllers\Admin\RecurringBookingController::class, 'store'])->name('recurring.store');
        Route::put('recurring-bookings/{recurring}', [\App\Http\Controllers\Admin\RecurringBookingController::class, 'update'])->name('recurring.update');
        Route::delete('recurring-bookings/{recurring}', [\App\Http\Controllers\Admin\RecurringBookingController::class, 'destroy'])->name('recurring.destroy');
        Route::post('recurring-bookings/generate', [\App\Http\Controllers\Admin\RecurringBookingController::class, 'generate'])->middleware('throttle:10,1')->name('recurring.generate');
        // Trash: deleted bookings — restore, or purge permanently.
        Route::get('bookings-trash', [BookingController::class, 'trash'])->name('bookings.trash');
        Route::post('bookings/{booking}/restore', [BookingController::class, 'restore'])->middleware('throttle:30,1')->name('bookings.restore')->withTrashed();
        Route::delete('bookings/{booking}/force', [BookingController::class, 'forceDestroy'])->middleware('throttle:30,1')->name('bookings.force-destroy')->withTrashed();
        Route::post('bookings/{booking}/merge', [BookingController::class, 'merge'])->middleware('throttle:30,1')->name('bookings.merge');
        Route::post('bookings/{booking}/keep-separate', [BookingController::class, 'keepSeparate'])->middleware('throttle:30,1')->name('bookings.keep-separate');
        Route::post('bookings/{booking}/extra-drivers', [BookingController::class, 'addExtraDriver'])->middleware('throttle:30,1')->name('bookings.extra-drivers.add');
        Route::post('bookings/{booking}/extra-drivers/remove', [BookingController::class, 'removeExtraDriver'])->middleware('throttle:30,1')->name('bookings.extra-drivers.remove');
        Route::post('bookings/{booking}/extra-drivers/copy', [BookingController::class, 'copyExtraDrivers'])->middleware('throttle:30,1')->name('bookings.extra-drivers.copy');
        Route::post('bookings/{booking}/extra-drivers/payroll', [BookingController::class, 'extraDriverPayroll'])->middleware('throttle:60,1')->name('bookings.extra-drivers.payroll');
        Route::post('bookings/{booking}/extra-drivers/passengers', [BookingController::class, 'setExtraDriverPassengers'])->middleware('throttle:60,1')->name('bookings.extra-drivers.passengers');
        Route::post('bookings/{booking}/driver-details', [BookingController::class, 'setDriverDetails'])->middleware('throttle:30,1')->name('bookings.driver-details');
        Route::post('bookings/{booking}/sync-time', [BookingController::class, 'syncTime'])->middleware('throttle:30,1')->name('bookings.sync-time');
        Route::post('bookings/{booking}/payroll', [BookingController::class, 'payroll'])->middleware('throttle:30,1')->name('bookings.payroll');
        Route::post('bookings/{booking}/cancellation-charge', [BookingController::class, 'setCancellationCharge'])->middleware('throttle:30,1')->name('bookings.cancellation-charge');
        Route::post('bookings/{booking}/scan-calendar', [BookingController::class, 'scanCalendar'])->middleware('throttle:30,1')->name('bookings.scan-calendar');
        // Command Centre → Google: push this booking's details to the calendar (the inverse of match).
        Route::post('bookings/{booking}/push-calendar', [BookingController::class, 'pushCalendar'])->middleware('throttle:30,1')->name('bookings.push-calendar');
        // Ask the driver to share their location now + poll their latest ping.
        Route::post('bookings/{booking}/request-location', [BookingController::class, 'requestLocation'])->middleware('throttle:20,1')->name('bookings.request-location');
        Route::get('bookings/{booking}/location', [BookingController::class, 'locationData'])->name('bookings.location');
        // Ring the driver's phone now with a spoken "please update your status" nudge.
        Route::post('bookings/{booking}/ring-driver', [BookingController::class, 'ringDriver'])->middleware('throttle:10,1')->name('bookings.ring-driver');
        // Turn number masking off / on for a single job (e.g. a return leg).
        Route::post('bookings/{booking}/toggle-masking', [BookingController::class, 'toggleMasking'])->middleware('throttle:20,1')->name('bookings.toggle-masking');
        // Per-booking masking timing: when the line goes live + when it closes.
        // Customer change/cancel request: "Handled" stops the repeat alerts.
        Route::post('bookings/{booking}/customer-requests/handled', [\App\Http\Controllers\Admin\CustomerRequestController::class, 'handled'])->middleware('throttle:30,1')->name('bookings.customer-requests.handled');
        Route::post('bookings/{booking}/masking-timing', [BookingController::class, 'maskingTiming'])->middleware('throttle:30,1')->name('bookings.masking-timing');
        // Admin-only per-pickup contacts for a shared/multi-pickup job — the
        // second party's number drives per-leg masking and is never shown to a driver.
        Route::post('bookings/{booking}/pickup-contacts', [BookingController::class, 'pickupContacts'])->middleware('throttle:30,1')->name('bookings.pickup-contacts');
        // Admin-only "Notes for the driver" — free-text brief shown on the driver's job screen.
        Route::post('bookings/{booking}/driver-notes', [BookingController::class, 'driverNotes'])->middleware('throttle:30,1')->name('bookings.driver-notes');
        Route::post('bookings/{booking}/lead-time', [BookingController::class, 'leadTime'])->middleware('throttle:30,1')->name('bookings.lead-time');
        // Read-only Twilio message transcript for a booking (super-admin only, lazy-loaded).
        Route::get('bookings/{booking}/messages', [BookingController::class, 'messages'])->middleware('throttle:30,1')->name('bookings.messages');
        // Per-booking receipt / VAT invoice: view/download the PDF, or email it.
        Route::get('bookings/{booking}/receipt', [\App\Http\Controllers\BookingReceiptController::class, 'show'])->name('bookings.receipt');
        Route::post('bookings/{booking}/receipt/email', [\App\Http\Controllers\BookingReceiptController::class, 'email'])->middleware('throttle:10,1')->name('bookings.receipt.email');
        // Combine another booking onto this one's invoice (e.g. outbound + return that came in separately).
        Route::post('bookings/{booking}/invoice/vat-received', [\App\Http\Controllers\BookingReceiptController::class, 'vatReceived'])->name('bookings.invoice.vat-received');
        Route::get('bookings/{booking}/invoice/search', [\App\Http\Controllers\BookingReceiptController::class, 'search'])->middleware('throttle:60,1')->name('bookings.invoice.search');
        Route::post('bookings/{booking}/invoice/combine', [\App\Http\Controllers\BookingReceiptController::class, 'combine'])->name('bookings.invoice.combine');
        Route::delete('bookings/{booking}/invoice/combine/{other}', [\App\Http\Controllers\BookingReceiptController::class, 'uncombine'])->name('bookings.invoice.uncombine');
        // Cover job — mark that we covered this for another operator, so we invoice them.
        Route::post('bookings/{booking}/cover-for', [BookingController::class, 'setCoverFor'])->middleware('throttle:30,1')->name('bookings.cover-for');
        // VAT invoice toggle — add 20% VAT on top of the standard price for this booking.
        Route::post('bookings/{booking}/vat-invoice', [BookingController::class, 'setVatInvoice'])->middleware('throttle:30,1')->name('bookings.vat-invoice');
        // Name on invoice — overrides the "Bill to" name for this booking.
        Route::post('bookings/{booking}/invoice-name', [BookingController::class, 'setInvoiceName'])->middleware('throttle:30,1')->name('bookings.invoice-name');
        // Quick edits from the booking page: the job price, and the waiting minutes.
        Route::post('bookings/{booking}/price', [BookingController::class, 'setPrice'])->middleware('throttle:30,1')->name('bookings.price');
        Route::post('bookings/{booking}/waiting', [BookingController::class, 'setWaiting'])->middleware('throttle:30,1')->name('bookings.waiting');
        Route::post('bookings/{booking}/driver-link-branding', [BookingController::class, 'setDriverLinkBranding'])->middleware('throttle:30,1')->name('bookings.driver-link-branding');
        Route::post('bookings/{booking}/set-contact', [BookingController::class, 'setContact'])->middleware('throttle:30,1')->name('bookings.set-contact');
        Route::get('payroll', [\App\Http\Controllers\Admin\PayrollController::class, 'index'])->name('payroll.index');
        Route::get('payroll/export', [\App\Http\Controllers\Admin\PayrollController::class, 'export'])->middleware('throttle:12,1')->name('payroll.export');
        Route::post('payroll/mark-driver-paid', [\App\Http\Controllers\Admin\PayrollController::class, 'markDriverPaid'])->middleware('throttle:30,1')->name('payroll.mark-driver-paid');
        Route::get('cash-summary', [\App\Http\Controllers\Admin\PayrollController::class, 'daily'])->name('payroll.daily');
        Route::post('bookings/{booking}/message', [\App\Http\Controllers\MessageController::class, 'store'])->middleware('throttle:30,1')->name('bookings.message');
        Route::post('bookings/{booking}/request-review', [BookingController::class, 'requestReview'])->middleware('throttle:30,1')->name('bookings.request-review');
        Route::post('bookings/{booking}/review-sending', [BookingController::class, 'setReviewSending'])->middleware('throttle:30,1')->name('bookings.review-sending');
        // Correct the customer record's phone to this booking's calendar contact.
        Route::post('bookings/{booking}/fix-contact', [BookingController::class, 'fixContact'])->middleware('throttle:30,1')->name('bookings.fix-contact');
        Route::post('messages/{message}/resend', [\App\Http\Controllers\MessageController::class, 'resend'])->middleware('throttle:30,1')->name('messages.resend');
        Route::post('messages/{message}/sent', [\App\Http\Controllers\MessageController::class, 'markSent'])->middleware('throttle:60,1')->name('messages.sent');

        // Email enquiries inbox (Outlook → quote → draft reply).
        Route::get('enquiries', [\App\Http\Controllers\EnquiryController::class, 'index'])->name('enquiries.index');
        Route::post('enquiries/refresh', [\App\Http\Controllers\EnquiryController::class, 'refresh'])->middleware('throttle:10,1')->name('enquiries.refresh');
        Route::get('enquiries/{enquiry}', [\App\Http\Controllers\EnquiryController::class, 'show'])->name('enquiries.show');
        Route::put('enquiries/{enquiry}', [\App\Http\Controllers\EnquiryController::class, 'update'])->name('enquiries.update');
        Route::post('enquiries/{enquiry}/send', [\App\Http\Controllers\EnquiryController::class, 'send'])->middleware('throttle:30,1')->name('enquiries.send');
        Route::post('enquiries/{enquiry}/dismiss', [\App\Http\Controllers\EnquiryController::class, 'dismiss'])->name('enquiries.dismiss');

        // Payments — outstanding money + mark paid.
        Route::get('payments', [\App\Http\Controllers\PaymentController::class, 'index'])->name('payments.index');
        Route::post('bookings/{booking}/paid', [\App\Http\Controllers\PaymentController::class, 'markPaid'])->name('payments.paid');

        // ETO-style per-booking payment ledger ("Payment history"): add/edit/delete/
        // duplicate transactions, mark paid, and send a card payment link.
        Route::post('bookings/{booking}/transactions', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'store'])->middleware('throttle:60,1')->name('bookings.transactions.store');
        Route::put('bookings/{booking}/transactions/{payment}', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'update'])->middleware('throttle:60,1')->name('bookings.transactions.update');
        Route::post('bookings/{booking}/transactions/{payment}/status', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'status'])->middleware('throttle:60,1')->name('bookings.transactions.status');
        Route::post('bookings/{booking}/transactions/{payment}/pay-now', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'payNow'])->middleware('throttle:60,1')->name('bookings.transactions.pay-now');
        Route::post('bookings/{booking}/transactions/{payment}/duplicate', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'duplicate'])->middleware('throttle:60,1')->name('bookings.transactions.duplicate');
        Route::get('bookings/{booking}/transactions/{payment}/preview-link', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'previewLink'])->middleware('throttle:60,1')->name('bookings.transactions.preview-link');
        Route::post('bookings/{booking}/transactions/{payment}/send-link', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'sendLink'])->middleware('throttle:30,1')->name('bookings.transactions.send-link');
        Route::delete('bookings/{booking}/transactions/{payment}', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'destroy'])->middleware('throttle:60,1')->name('bookings.transactions.destroy');
        // £1 test card link — proves the live card flow without marking any booking paid.
        Route::post('bookings/{booking}/transactions/test-link', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'testLink'])->middleware('throttle:30,1')->name('bookings.transactions.test-link');
        // Reset a booking's payment status back to unpaid (undo a test payment).
        Route::post('bookings/{booking}/refund-difference', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'refundDifference'])->middleware('throttle:10,1')->name('bookings.refund-difference');
        Route::post('bookings/{booking}/transactions/reset-payment', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'resetPayment'])->middleware('throttle:30,1')->name('bookings.transactions.reset-payment');
        Route::post('bookings/{booking}/email-payment-request', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'emailPaymentRequest'])->middleware('throttle:30,1')->name('bookings.email-payment-request');
        // Booking communications pack: resend the payment link (reuses an open one),
        // resend the confirmation, email the customer the updated booking. All manual.
        Route::post('bookings/{booking}/resend-payment-link', [\App\Http\Controllers\Admin\BookingTransactionController::class, 'resendPaymentLink'])->middleware('throttle:30,1')->name('bookings.resend-payment-link');
        Route::post('bookings/{booking}/resend-confirmation', [\App\Http\Controllers\Admin\BookingCommsController::class, 'resendConfirmation'])->middleware('throttle:20,1')->name('bookings.resend-confirmation');
        Route::post('bookings/{booking}/updated-email', [\App\Http\Controllers\Admin\BookingCommsController::class, 'sendUpdated'])->middleware('throttle:20,1')->name('bookings.updated-email');

        // ETO-style "Send a notification": templated customer/driver messages.
        Route::post('bookings/{booking}/notify', [\App\Http\Controllers\Admin\BookingNotificationController::class, 'send'])->middleware('throttle:60,1')->name('bookings.notify');
        // Preferred notification language (used to pick the message wording).
        Route::post('bookings/{booking}/notification-language', [BookingController::class, 'notificationLanguage'])->middleware('throttle:30,1')->name('bookings.notification-language');

        // ETO-style "Additional files": attach documents to a booking (private disk).
        Route::post('bookings/{booking}/files', [\App\Http\Controllers\Admin\BookingFileController::class, 'store'])->middleware('throttle:30,1')->name('bookings.files.store');
        Route::get('bookings/{booking}/files/{file}', [\App\Http\Controllers\Admin\BookingFileController::class, 'download'])->middleware('throttle:60,1')->name('bookings.files.download');
        Route::delete('bookings/{booking}/files/{file}', [\App\Http\Controllers\Admin\BookingFileController::class, 'destroy'])->middleware('throttle:30,1')->name('bookings.files.destroy');

        // User management (admins; admin/super-admin creation is super-admin only).
        Route::get('users', [\App\Http\Controllers\Admin\UserController::class, 'index'])->name('users.index');
        Route::get('users/create', [\App\Http\Controllers\Admin\UserController::class, 'create'])->name('users.create');
        Route::post('users', [\App\Http\Controllers\Admin\UserController::class, 'store'])->name('users.store');
        Route::get('users/{user}/edit', [\App\Http\Controllers\Admin\UserController::class, 'edit'])->name('users.edit');
        Route::put('users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'update'])->name('users.update');
        Route::delete('users/{user}', [\App\Http\Controllers\Admin\UserController::class, 'destroy'])->name('users.destroy');
        Route::post('users/{user}/impersonate', [\App\Http\Controllers\Admin\ImpersonationController::class, 'start'])->middleware('throttle:20,1')->name('impersonate.start');

        // Drivers directory (roster picked from when preparing reminders).
        Route::get('cover-drivers', [\App\Http\Controllers\CoverDriverController::class, 'index'])->name('cover-drivers.index');
        Route::post('cover-drivers', [\App\Http\Controllers\CoverDriverController::class, 'store'])->name('cover-drivers.store');
        Route::post('cover-drivers/sync', [\App\Http\Controllers\CoverDriverController::class, 'sync'])->middleware('throttle:6,1')->name('cover-drivers.sync');
        Route::put('cover-drivers/{coverDriver}', [\App\Http\Controllers\CoverDriverController::class, 'update'])->name('cover-drivers.update');
        Route::delete('cover-drivers/{coverDriver}', [\App\Http\Controllers\CoverDriverController::class, 'destroy'])->name('cover-drivers.destroy');

        // Business (corporate) accounts — monthly-invoice companies like MEPS.
        Route::get('accounts', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'index'])->name('accounts.index');
        Route::get('accounts/create', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'create'])->name('accounts.create');
        Route::get('accounts/welcome-preview', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'previewWelcome'])->name('accounts.welcome-preview.new');
        Route::get('accounts/{account}/welcome-preview', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'previewWelcome'])->name('accounts.welcome-preview');
        Route::post('accounts', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'store'])->middleware('throttle:30,1')->name('accounts.store');
        Route::get('accounts/{account}', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'show'])->name('accounts.show');
        Route::put('accounts/{account}', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'update'])->name('accounts.update');
        Route::post('accounts/{account}/contacts', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'addContact'])->name('accounts.contacts.store');
        Route::delete('accounts/{account}/contacts/{contact}', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'removeContact'])->name('accounts.contacts.destroy');
        Route::post('accounts/{account}/approve', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'approve'])->name('accounts.approve');
        Route::post('accounts/{account}/suspend', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'suspend'])->name('accounts.suspend');
        Route::post('accounts/{account}/welcome', [\App\Http\Controllers\Admin\CorporateAccountController::class, 'sendWelcome'])->middleware('throttle:10,1')->name('accounts.welcome');

        // Customer CRM.
        Route::get('customers', [\App\Http\Controllers\CustomerController::class, 'index'])->name('customers.index');
        Route::get('customers-search', [\App\Http\Controllers\CustomerController::class, 'search'])->middleware('throttle:60,1')->name('customers.search');
        Route::get('customers-vat-details', fn (\Illuminate\Http\Request $r) => response()->json(\App\Support\LastVatDetails::forEmail($r->query('email'))))
            ->middleware('throttle:60,1')->name('customers.vat-details');
        // The top search box: everything, as you type.
        Route::get('quick-search', [\App\Http\Controllers\Admin\QuickSearchController::class, 'search'])->middleware('throttle:120,1')->name('quick-search');
        // Customise menu (15 Dec 2026): pinned pages + the phone bottom bar, per director.
        Route::get('menu', [\App\Http\Controllers\Admin\MenuController::class, 'edit'])->name('menu.customise');
        Route::post('menu', [\App\Http\Controllers\Admin\MenuController::class, 'update'])->name('menu.update');
        Route::post('menu/reset', [\App\Http\Controllers\Admin\MenuController::class, 'reset'])->name('menu.reset');
        // Same person on several records (5 Dec 2026): list + merge.
        Route::get('customers-duplicates', [\App\Http\Controllers\Admin\CustomerDuplicatesController::class, 'index'])->name('customers.duplicates');
        Route::post('customers-duplicates/merge', [\App\Http\Controllers\Admin\CustomerDuplicatesController::class, 'merge'])->middleware('throttle:30,1')->name('customers.duplicates.merge');
        Route::get('customers/{customer}', [\App\Http\Controllers\CustomerController::class, 'show'])->name('customers.show');
        // Call from office line: rings your mobile, the customer sees the landline (29 Nov 2026).
        Route::post('customers/{customer}/office-call', [\App\Http\Controllers\Admin\OfficeCallController::class, 'customer'])->middleware('throttle:20,1')->name('customers.office-call');
        Route::post('bookings/{booking}/office-call', [\App\Http\Controllers\Admin\OfficeCallController::class, 'booking'])->middleware('throttle:20,1')->name('bookings.office-call');
        Route::put('customers/{customer}', [\App\Http\Controllers\CustomerController::class, 'update'])->name('customers.update');
        // Customer account balance: credit we hold, money they owe (2 Dec 2026).
        Route::post('customers/{customer}/account', [\App\Http\Controllers\Admin\CustomerAccountController::class, 'store'])->name('customers.account.store');
        Route::delete('customers/{customer}/account/{entry}', [\App\Http\Controllers\Admin\CustomerAccountController::class, 'destroy'])->name('customers.account.destroy');
        Route::post('bookings/{booking}/use-credit', [\App\Http\Controllers\Admin\CustomerAccountController::class, 'useCredit'])->name('bookings.use-credit');
        Route::post('bookings/{booking}/charge-owed', [\App\Http\Controllers\Admin\CustomerAccountController::class, 'chargeOwed'])->name('bookings.charge-owed');
        Route::delete('customers/{customer}', [\App\Http\Controllers\CustomerController::class, 'destroy'])->name('customers.destroy');
        Route::post('customers/{customer}/addresses', [\App\Http\Controllers\CustomerController::class, 'storeAddress'])->name('customers.addresses.store');
        Route::delete('customers/{customer}/addresses/{address}', [\App\Http\Controllers\CustomerController::class, 'destroyAddress'])->name('customers.addresses.destroy');
    });

    Route::get('bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');

    // ----- Despatch board (admin) ----------------------------------------
    Route::middleware('role:admin')->group(function () {
        Route::get('despatch', [DespatchController::class, 'index'])->name('despatch.board');
        Route::post('despatch/{booking}/allocate', [DespatchController::class, 'allocate'])->name('despatch.allocate');
        Route::post('despatch/{booking}/auto-allocate', [DespatchController::class, 'autoAllocate'])->name('despatch.auto-allocate');
        Route::post('despatch/{booking}/status', [DespatchController::class, 'updateStatus'])->name('despatch.status');
        Route::post('despatch/{booking}/quick-status', [DespatchController::class, 'quickStatus'])->middleware('throttle:60,1')->name('despatch.quick-status');
        Route::post('despatch/{booking}/reassign', [DespatchController::class, 'reassign'])->middleware('throttle:60,1')->name('despatch.reassign');
    });

    // ----- Driver mobile app (driver) ------------------------------------
    Route::middleware('role:driver,admin')->prefix('driver')->name('driver.')->group(function () {
        Route::get('jobs', [JobController::class, 'index'])->name('jobs');
        Route::get('jobs/offers-count', [JobController::class, 'offersCount'])->name('offers-count');
        Route::get('earnings', [JobController::class, 'earnings'])->name('earnings');
        Route::get('jobs/{booking}', [JobController::class, 'show'])->name('job');
        Route::post('jobs/{booking}/status', [JobController::class, 'updateStatus'])->name('job.status');
        Route::post('jobs/{booking}/reach-stop', [JobController::class, 'reachStop'])->middleware('throttle:60,1')->name('job.reach-stop');
        Route::post('jobs/{booking}/ack-cash', [JobController::class, 'acknowledgeCash'])->middleware('throttle:60,1')->name('job.ack-cash');
        Route::post('jobs/{booking}/record-cash', [JobController::class, 'recordCash'])->middleware('throttle:60,1')->name('job.record-cash');
        Route::post('jobs/{booking}/child-seats', [JobController::class, 'confirmChildSeats'])->middleware('throttle:60,1')->name('job.child-seats');
        Route::post('jobs/{booking}/notes-ack', [JobController::class, 'confirmNotes'])->middleware('throttle:60,1')->name('job.notes-ack');
        Route::post('jobs/{booking}/on-it', [JobController::class, 'confirmGettingReady'])->middleware('throttle:60,1')->name('job.on-it');
        Route::post('jobs/{booking}/loc-state', [JobController::class, 'locationState'])->middleware('throttle:60,1')->name('job.loc-state');
        Route::post('jobs/{booking}/decline', [JobController::class, 'decline'])->name('job.decline');
        // Answer an office location request with a one-off ping.
        Route::post('jobs/{booking}/location', [JobController::class, 'shareLocation'])->middleware('throttle:60,1')->name('job.location');
        // GPS ping — only stored while on an active job.
        Route::post('locations', [LocationController::class, 'store'])->name('locations.store');

        // Push notifications (new-job alerts to the driver's phone).
        Route::get('push/key', [\App\Http\Controllers\Driver\PushSubscriptionController::class, 'key'])->name('push.key');
        Route::post('push/subscribe', [\App\Http\Controllers\Driver\PushSubscriptionController::class, 'store'])->middleware('throttle:30,1')->name('push.subscribe');
        Route::post('push/unsubscribe', [\App\Http\Controllers\Driver\PushSubscriptionController::class, 'destroy'])->middleware('throttle:30,1')->name('push.unsubscribe');
        // Fire a test notification to your own devices (confirm it reaches the phone).
        Route::post('push/test', [\App\Http\Controllers\Driver\PushSubscriptionController::class, 'test'])->middleware('throttle:6,1')->name('push.test');

        // Vehicle & documents — days-left cards + upload.
        Route::get('documents', [\App\Http\Controllers\Driver\DocumentController::class, 'index'])->name('documents');
        Route::post('documents', [\App\Http\Controllers\Driver\DocumentController::class, 'store'])
            ->middleware('throttle:20,1')->name('documents.store');
        Route::get('documents/{document}/file', [\App\Http\Controllers\Driver\DocumentController::class, 'download'])->name('documents.file');
    });

    // ----- Fleet & compliance + reports + waiting list (admin) -----------
    Route::middleware('role:admin')->group(function () {
        Route::get('compliance', [ComplianceController::class, 'index'])->name('compliance.index');

        // Settings hub — the one landing page linking every office control.
        Route::get('settings/hub', [\App\Http\Controllers\Admin\SettingsHubController::class, 'index'])->name('settings.hub');

        // System Health — is everything that keeps the business running actually running.
        Route::get('settings/health', [\App\Http\Controllers\Admin\HealthController::class, 'index'])->name('health.index');

        // Airports — the list that drives the booking form + driver rotation.
        Route::get('settings/airports', [\App\Http\Controllers\Admin\AirportController::class, 'index'])->name('airports.index');
        Route::post('settings/airports', [\App\Http\Controllers\Admin\AirportController::class, 'store'])->name('airports.store');
        Route::put('settings/airports/{airport}', [\App\Http\Controllers\Admin\AirportController::class, 'update'])->name('airports.update');
        Route::delete('settings/airports/{airport}', [\App\Http\Controllers\Admin\AirportController::class, 'destroy'])->name('airports.destroy');

        // Settings — paste integration keys in-app (Google Maps, …).
        Route::get('settings', [\App\Http\Controllers\Admin\SettingsController::class, 'index'])->name('settings.index');
        Route::put('settings', [\App\Http\Controllers\Admin\SettingsController::class, 'update'])->name('settings.update');
        Route::post('settings/test-email', [\App\Http\Controllers\Admin\SettingsController::class, 'sendTestEmail'])->middleware('throttle:10,1')->name('settings.test-email');

        // Control-tower alerts feed + per-admin notification preferences.
        Route::get('alerts/feed', [\App\Http\Controllers\AlertsController::class, 'feed'])->name('alerts.feed');
        Route::post('alerts/{event}/ack', [\App\Http\Controllers\AlertsController::class, 'acknowledge'])
            ->middleware('throttle:60,1')->name('alerts.ack');
        Route::post('alerts/ack-all', [\App\Http\Controllers\AlertsController::class, 'acknowledgeAll'])
            ->middleware('throttle:30,1')->name('alerts.ackAll');
        // "I'm on a job — hold my emergency alerts" toggle (routes them to the other director).
        Route::post('alerts/hold', [\App\Http\Controllers\AlertsController::class, 'toggleHold'])
            ->middleware('throttle:30,1')->name('alerts.hold');
        Route::get('settings/notifications', [\App\Http\Controllers\Admin\NotificationPreferencesController::class, 'index'])->name('notifications.index');
        // Read-only report key for Claude (super admins; Nov 2026).
        Route::get('settings/claude-access', [\App\Http\Controllers\Admin\ClaudeAccessController::class, 'index'])->name('claude-access.index');
        Route::post('settings/claude-access', [\App\Http\Controllers\Admin\ClaudeAccessController::class, 'generate'])->middleware('throttle:6,1')->name('claude-access.generate');
        Route::post('settings/claude-access/revoke', [\App\Http\Controllers\Admin\ClaudeAccessController::class, 'revoke'])->middleware('throttle:6,1')->name('claude-access.revoke');
        Route::post('settings/claude-access/booking', [\App\Http\Controllers\Admin\ClaudeAccessController::class, 'booking'])->middleware('throttle:6,1')->name('claude-access.booking');
        Route::put('settings/notifications', [\App\Http\Controllers\Admin\NotificationPreferencesController::class, 'update'])->name('notifications.update');
        Route::post('settings/notifications/test', [\App\Http\Controllers\Admin\NotificationPreferencesController::class, 'test'])->middleware('throttle:6,1')->name('notifications.test');
        // Call-only test: ring the business line to confirm the emergency line works.
        Route::post('settings/notifications/test-call', [\App\Http\Controllers\Admin\NotificationPreferencesController::class, 'testCall'])->middleware('throttle:6,1')->name('notifications.test-call');
        // Web widgets — embed snippets for the marketing site + the auto-email switch.
        Route::get('settings/web-widgets', [\App\Http\Controllers\Admin\WebWidgetController::class, 'index'])->name('web-widgets.index');
        Route::put('settings/web-widgets', [\App\Http\Controllers\Admin\WebWidgetController::class, 'update'])->name('web-widgets.update');

        // Vehicles — office control of the fleet classes customers see (name, subtitle,
        // capacities, hand luggage, on/off, order). Prices live in the pricing editors.
        Route::get('settings/vehicles', [\App\Http\Controllers\Admin\VehicleTypeController::class, 'index'])->name('vehicles.index');
        Route::put('settings/vehicles/{vehicleType}', [\App\Http\Controllers\Admin\VehicleTypeController::class, 'update'])->name('vehicles.update');

        // Free-roam rates — office control of the distance-based fares + VAT/estate uplift.
        Route::get('settings/free-roam', [\App\Http\Controllers\Admin\FreeRoamRateController::class, 'index'])->name('free-roam.index');
        Route::put('settings/free-roam', [\App\Http\Controllers\Admin\FreeRoamRateController::class, 'update'])->name('free-roam.update');

        // Extra prices — office control of the add-on surcharge list (seats, ribbons, …).
        Route::get('settings/extras', [\App\Http\Controllers\Admin\ExtraPriceController::class, 'index'])->name('extras.index');
        Route::put('settings/extras', [\App\Http\Controllers\Admin\ExtraPriceController::class, 'update'])->name('extras.update');

        // In-app CSV imports (Google Ads report, ETO bookings export).
        Route::get('imports', [\App\Http\Controllers\Admin\ImportController::class, 'index'])->name('imports.index');
        Route::post('imports/ads', [\App\Http\Controllers\Admin\ImportController::class, 'ads'])
            ->middleware('throttle:60,1')->name('imports.ads');
        Route::post('imports/eto', [\App\Http\Controllers\Admin\ImportController::class, 'eto'])
            ->middleware('throttle:60,1')->name('imports.eto');
        Route::post('imports/customers', [\App\Http\Controllers\Admin\ImportController::class, 'customers'])
            ->middleware('throttle:60,1')->name('imports.customers');
        Route::post('imports/resync-email', [\App\Http\Controllers\Admin\ImportController::class, 'resyncEmail'])
            ->middleware('throttle:30,1')->name('imports.resync-email');

        // ETO reconciliation — reconfirm bookings against the calendar, one ref at a time.
        // Silent website booking log (every attempt + every "On request" price), read-only.
        Route::get('booking-log', [\App\Http\Controllers\Admin\BookingLogController::class, 'index'])->name('booking-log.index');
        Route::get('booking-log/{attempt}', [\App\Http\Controllers\Admin\BookingLogController::class, 'show'])->whereNumber('attempt')->name('booking-log.show');
        Route::get('booking-log/{attempt}/book', [\App\Http\Controllers\Admin\BookingLogController::class, 'book'])->whereNumber('attempt')->name('booking-log.book');
        // Past customers with company emails, not on an account yet (warm leads), read-only.
        Route::get('business-leads', [\App\Http\Controllers\Admin\BusinessLeadsController::class, 'index'])->name('business-leads.index');
        Route::get('audit', [\App\Http\Controllers\Admin\AuditController::class, 'index'])->name('audit.index');
        Route::post('audit', [\App\Http\Controllers\Admin\AuditController::class, 'run'])
            ->middleware('throttle:20,1')->name('audit.run');

        // Driver rotation — read-only order + next-driver pointer + history.
        Route::get('rotation', [\App\Http\Controllers\Admin\RotationController::class, 'index'])->name('rotation.index');
        Route::get('route-order', [\App\Http\Controllers\Admin\RouteOrderController::class, 'index'])->name('route-order.index');
        Route::post('rotation/next', [\App\Http\Controllers\Admin\RotationController::class, 'setNext'])->middleware('throttle:30,1')->name('rotation.set-next');

        // Vehicle photos for the public booking page (upload/replace/remove).
        Route::get('fleet-photos', [\App\Http\Controllers\Admin\VehiclePhotoController::class, 'index'])->name('fleet-photos.index');
        Route::post('fleet-photos/{vehicleType}', [\App\Http\Controllers\Admin\VehiclePhotoController::class, 'store'])->middleware('throttle:20,1')->name('fleet-photos.store');
        Route::delete('fleet-photos/{vehicleType}', [\App\Http\Controllers\Admin\VehiclePhotoController::class, 'destroy'])->name('fleet-photos.destroy');

        // Paste a message → formats it into the exact CET calendar block to copy
        // onto Google Calendar. Never creates a booking (calendar is the origin).
        Route::get('intake', [\App\Http\Controllers\Admin\BookingIntakeController::class, 'index'])->name('intake.index');
        // Booking form: recognise a typed phone number (country, place, layout) — no picker.
        Route::get('phone/lookup', \App\Http\Controllers\Admin\PhoneLookupController::class)->middleware('throttle:120,1')->name('phone.lookup');
        // AI phone agent: calls answered, booking requests to confirm.
        Route::get('phone-calls', [\App\Http\Controllers\Admin\PhoneCallController::class, 'index'])->name('phone-calls.index');
        Route::get('phone-calls/setup', [\App\Http\Controllers\Admin\PhoneCallController::class, 'setup'])->name('phone-calls.setup');
        Route::get('phone-calls/test', [\App\Http\Controllers\Admin\PhoneCallController::class, 'test'])->name('phone-calls.test');
        Route::post('phone-calls/test', [\App\Http\Controllers\Admin\PhoneCallController::class, 'testSay'])->middleware('throttle:60,1')->name('phone-calls.test.say');
        Route::post('phone-calls/test/reset', [\App\Http\Controllers\Admin\PhoneCallController::class, 'testReset'])->name('phone-calls.test.reset');
        Route::get('phone-calls/{call}', [\App\Http\Controllers\Admin\PhoneCallController::class, 'show'])->name('phone-calls.show');
        Route::post('phone-calls/{call}/reviewed', [\App\Http\Controllers\Admin\PhoneCallController::class, 'reviewed'])->name('phone-calls.reviewed');
        Route::post('intake/preview', [\App\Http\Controllers\Admin\BookingIntakeController::class, 'preview'])
            ->middleware('throttle:30,1')->name('intake.preview');
        Route::post('intake/store', [\App\Http\Controllers\Admin\BookingIntakeController::class, 'store'])
            ->middleware('throttle:30,1')->name('intake.store');

        // Outreach — B2B prospecting. Emails open in the director's own mail app
        // (mailto:); the server never sends anything to a prospect.
        // My assistant: today's jobs, money board, prepaid jobs, outreach, to-dos.
        Route::get('assistant', [\App\Http\Controllers\Admin\AssistantController::class, 'index'])->name('assistant.index');
        Route::post('assistant/money', [\App\Http\Controllers\Admin\AssistantController::class, 'saveMoney'])->middleware('throttle:30,1')->name('assistant.money');
        Route::post('assistant/todos', [\App\Http\Controllers\Admin\AssistantController::class, 'addTodo'])->middleware('throttle:60,1')->name('assistant.todos.add');
        Route::post('assistant/todos/{id}/toggle', [\App\Http\Controllers\Admin\AssistantController::class, 'toggleTodo'])->middleware('throttle:60,1')->name('assistant.todos.toggle');
        Route::post('assistant/todos/{id}/delete', [\App\Http\Controllers\Admin\AssistantController::class, 'deleteTodo'])->middleware('throttle:60,1')->name('assistant.todos.delete');

        Route::get('outreach', [\App\Http\Controllers\Admin\OutreachController::class, 'index'])->name('outreach.index');
        // Approved daily batch: review, then Approve & send (weekdays, capped). Never on a timer.
        Route::get('outreach/batch', [\App\Http\Controllers\Admin\OutreachController::class, 'batch'])->name('outreach.batch');
        Route::post('outreach/batch', [\App\Http\Controllers\Admin\OutreachController::class, 'sendBatch'])
            ->middleware('throttle:6,1')->name('outreach.batch.send');
        Route::post('outreach/import', [\App\Http\Controllers\Admin\OutreachController::class, 'import'])
            ->middleware('throttle:20,1')->name('outreach.import');
        Route::get('outreach/{prospect}', [\App\Http\Controllers\Admin\OutreachController::class, 'show'])->name('outreach.show');
        Route::put('outreach/{prospect}', [\App\Http\Controllers\Admin\OutreachController::class, 'update'])
            ->middleware('throttle:60,1')->name('outreach.update');
        Route::post('outreach/{prospect}/emailed', [\App\Http\Controllers\Admin\OutreachController::class, 'markEmailed'])
            ->middleware('throttle:60,1')->name('outreach.emailed');
        Route::post('outreach/{prospect}/status', [\App\Http\Controllers\Admin\OutreachController::class, 'setStatus'])
            ->middleware('throttle:60,1')->name('outreach.status');
        Route::post('outreach/{prospect}/note', [\App\Http\Controllers\Admin\OutreachController::class, 'addNote'])
            ->middleware('throttle:60,1')->name('outreach.note');
        // People to reach on LinkedIn (by hand): Companies House officers + roles that book travel.
        Route::post('outreach/{prospect}/companies-house', [\App\Http\Controllers\Admin\OutreachContactsController::class, 'companiesHouse'])
            ->middleware('throttle:30,1')->name('outreach.companies-house');
        Route::post('outreach/{prospect}/contacts', [\App\Http\Controllers\Admin\OutreachContactsController::class, 'store'])
            ->middleware('throttle:60,1')->name('outreach.contacts.store');
        Route::put('outreach-contacts/{contact}', [\App\Http\Controllers\Admin\OutreachContactsController::class, 'update'])
            ->middleware('throttle:60,1')->name('outreach.contacts.update');
        Route::delete('outreach-contacts/{contact}', [\App\Http\Controllers\Admin\OutreachContactsController::class, 'destroy'])
            ->middleware('throttle:60,1')->name('outreach.contacts.destroy');

        // Driver onboarding — create login + profile (+ vehicle).
        Route::get('drivers/create', [\App\Http\Controllers\Admin\DriverController::class, 'create'])->name('drivers.create');
        Route::post('drivers', [\App\Http\Controllers\Admin\DriverController::class, 'store'])->name('drivers.store');
        Route::get('drivers/{user}/edit', [\App\Http\Controllers\Admin\DriverController::class, 'edit'])->name('drivers.edit');
        Route::put('drivers/{user}', [\App\Http\Controllers\Admin\DriverController::class, 'update'])->name('drivers.update');

        // Driver documents — verification queue + upload on behalf of a driver.
        Route::get('driver-documents', [\App\Http\Controllers\Admin\DriverDocumentController::class, 'index'])->name('driver-documents.index');
        Route::get('driver-documents/{user}', [\App\Http\Controllers\Admin\DriverDocumentController::class, 'show'])->name('driver-documents.show');
        Route::post('driver-documents/{user}', [\App\Http\Controllers\Admin\DriverDocumentController::class, 'store'])
            ->middleware('throttle:30,1')->name('driver-documents.store');
        Route::post('driver-document/{document}/review', [\App\Http\Controllers\Admin\DriverDocumentController::class, 'review'])->name('driver-documents.review');
        Route::get('review', [\App\Http\Controllers\ReviewController::class, 'index'])->name('review.index');
        Route::post('review/backfill-prices', [\App\Http\Controllers\ReviewController::class, 'backfillPrices'])->middleware('throttle:6,1')->name('review.backfill-prices');
        // Back-office report: who's been sent a Google review request. Not in the main
        // nav — reachable by URL or a discreet link from the Review page.
        Route::get('reviews-sent', [\App\Http\Controllers\Admin\ReviewsSentController::class, 'index'])->name('reviews-sent.index');
        Route::get('reports/profit', [ReportController::class, 'profit'])->name('reports.profit');
        Route::get('reports/owed', [ReportController::class, 'owed'])->name('reports.owed');
        Route::get('reports/revenue', [ReportController::class, 'revenue'])->name('reports.revenue');
        Route::get('reports/vat', [ReportController::class, 'vat'])->name('reports.vat');
        Route::get('businesses/{account}', [ReportController::class, 'business'])->name('reports.business');
        Route::get('reports/ads', [ReportController::class, 'ads'])->name('reports.ads');
        Route::get('reports/ads/offline-conversions.csv', [ReportController::class, 'offlineConversions'])->name('reports.ads.offline-conversions');
        Route::get('reports/customers', [ReportController::class, 'customers'])->name('reports.customers');
        Route::get('reports/sources', [ReportController::class, 'sources'])->name('reports.sources');

        // Marketing — Google Ads dashboard, keywords, SEO.
        Route::get('marketing/studio', [\App\Http\Controllers\MarketingStudioController::class, 'index'])->name('marketing.studio');
        Route::post('marketing/studio', [\App\Http\Controllers\MarketingStudioController::class, 'generate'])->middleware('throttle:20,1')->name('marketing.studio.generate');
        Route::get('marketing/ads', [ReportController::class, 'ads'])->name('marketing.ads');
        // Growth dashboard: bookings by channel, outreach, reviews, social log.
        Route::get('marketing/growth', [\App\Http\Controllers\Admin\GrowthController::class, 'index'])->name('marketing.growth');
        Route::get('marketing/growth/export', [\App\Http\Controllers\Admin\GrowthController::class, 'export'])
            ->middleware('throttle:12,1')->name('marketing.growth.export');
        Route::post('marketing/growth/social', [\App\Http\Controllers\Admin\GrowthController::class, 'saveSocial'])
            ->middleware('throttle:30,1')->name('marketing.growth.social');
        // Social Media Command Centre: overview, platforms, posts + audit, planner, ideas.
        Route::prefix('social')->name('social.')->controller(\App\Http\Controllers\Admin\SocialController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('planner', 'planner')->name('planner');
            Route::get('posts', 'posts')->name('posts');
            Route::get('posts/new', 'create')->name('posts.create');
            Route::post('posts', 'store')->middleware('throttle:60,1')->name('posts.store');
            Route::get('posts/{post}', 'edit')->name('posts.edit');
            Route::put('posts/{post}', 'update')->middleware('throttle:60,1')->name('posts.update');
            Route::post('posts/{post}/posted', 'markPosted')->middleware('throttle:60,1')->name('posts.posted');
            Route::delete('posts/{post}', 'destroy')->middleware('throttle:30,1')->name('posts.destroy');
            Route::post('starter', 'loadStarter')->middleware('throttle:5,1')->name('starter');
            Route::post('settings', 'saveSettings')->middleware('throttle:30,1')->name('settings');
            Route::post('followers', 'saveFollowers')->middleware('throttle:30,1')->name('followers');
            Route::post('ideas', 'ideas')->middleware('throttle:6,1')->name('ideas');
            Route::post('breakdown', 'breakdown')->middleware('throttle:10,1')->name('breakdown');
            Route::get('platform/{platform}', 'platform')->name('platform');
            Route::post('meta', 'saveMeta')->middleware('throttle:10,1')->name('meta.save');
            Route::post('meta/sync', 'syncMeta')->middleware('throttle:4,1')->name('meta.sync');
            Route::get('media/{post}/{index}', 'media')->whereNumber('index')->name('media');
            Route::post('posts/{post}/media', 'uploadMedia')->middleware('throttle:30,1')->name('posts.media.upload');
            Route::delete('posts/{post}/media/{index}', 'removeMedia')->whereNumber('index')->middleware('throttle:30,1')->name('posts.media.remove');
        });
        Route::get('marketing/keywords', [MarketingController::class, 'keywords'])->name('marketing.keywords');
        Route::post('marketing/keywords', [MarketingController::class, 'storeKeyword'])->name('marketing.keywords.store');
        Route::post('marketing/keywords/import', [MarketingController::class, 'importKeywords'])->middleware('throttle:20,1')->name('marketing.keywords.import');
        Route::delete('marketing/keywords/{keyword}', [MarketingController::class, 'destroyKeyword'])->name('marketing.keywords.destroy');
        Route::get('marketing/seo', [MarketingController::class, 'seo'])->name('marketing.seo');
        Route::post('marketing/seo', [MarketingController::class, 'storeSeo'])->name('marketing.seo.store');
        Route::delete('marketing/seo/{seoPage}', [MarketingController::class, 'destroySeo'])->name('marketing.seo.destroy');
        Route::get('pricing', [FixedPriceController::class, 'index'])->name('pricing.index');
        Route::post('pricing', [FixedPriceController::class, 'store'])->name('pricing.store');
        Route::delete('pricing', [FixedPriceController::class, 'destroy'])->name('pricing.destroy');
        // Pricing zones — pickup areas + their postcode coverage (e.g. "deep" areas).
        Route::get('settings/zones', [\App\Http\Controllers\Admin\PricingZoneController::class, 'index'])->name('zones.index');
        Route::post('settings/zones', [\App\Http\Controllers\Admin\PricingZoneController::class, 'store'])->name('zones.store');
        Route::put('settings/zones/{zone}', [\App\Http\Controllers\Admin\PricingZoneController::class, 'update'])->name('zones.update');
        // Discount codes (vouchers) — % or £ off, optional cap + date window.
        // Activity log — who did what across the system (read-only).
        Route::get('activity-log', [\App\Http\Controllers\Admin\ActivityLogController::class, 'index'])->name('activity-log.index');
        // Booking settings — min lead time, estate uplift, VAT, driver pay, policies.
        Route::get('settings/booking', [\App\Http\Controllers\Admin\BookingSettingsController::class, 'index'])->name('booking-settings.index');
        Route::put('settings/booking', [\App\Http\Controllers\Admin\BookingSettingsController::class, 'update'])->name('booking-settings.update');
        // Message templates — edit the wording of customer/driver notifications.
        Route::get('settings/message-templates', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'index'])->name('message-templates.index');
        Route::put('settings/message-templates/{template}', [\App\Http\Controllers\Admin\MessageTemplateController::class, 'update'])->name('message-templates.update');
        // Time-based pricing — night surcharge + dated (holiday) uplifts.
        Route::get('settings/time-pricing', [\App\Http\Controllers\Admin\TimeSurchargeController::class, 'index'])->name('time-surcharges.index');
        Route::put('settings/time-pricing', [\App\Http\Controllers\Admin\TimeSurchargeController::class, 'update'])->name('time-surcharges.update');
        Route::get('settings/vouchers', [\App\Http\Controllers\Admin\VoucherController::class, 'index'])->name('vouchers.index');
        Route::post('settings/vouchers', [\App\Http\Controllers\Admin\VoucherController::class, 'store'])->name('vouchers.store');
        Route::put('settings/vouchers/{voucher}', [\App\Http\Controllers\Admin\VoucherController::class, 'update'])->name('vouchers.update');
        Route::delete('settings/vouchers/{voucher}', [\App\Http\Controllers\Admin\VoucherController::class, 'destroy'])->name('vouchers.destroy');
        Route::get('waiting-list', [WaitingListController::class, 'index'])->name('waiting-list.index');
        Route::post('waiting-list', [WaitingListController::class, 'store'])->name('waiting-list.store');

        // GDPR right-to-erasure.
        Route::get('gdpr/erasure', [ErasureController::class, 'index'])->name('gdpr.erasure');
        Route::post('gdpr/erasure', [ErasureController::class, 'store'])->name('gdpr.erasure.store');
        Route::post('gdpr/erasure/{erasureRequest}/process', [ErasureController::class, 'process'])->name('gdpr.erasure.process');
    });

    // Corporate portal — account statement (clients see own; admins all theirs).
    Route::middleware('role:corporate_client,admin')->group(function () {
        Route::get('account', [CorporateController::class, 'statement'])->name('corporate.statement');
    });

    // Invoices — admins (all) and corporate clients (own account).
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::post('invoices/generate', [InvoiceController::class, 'generate'])->middleware('throttle:10,1')->name('invoices.generate');
    // Combined cover-job invoices (one invoice, many jobs, per operator).
    Route::get('invoices/cover', [\App\Http\Controllers\CoverInvoiceController::class, 'index'])->name('cover-invoices.index');
    Route::get('invoices/cover/operators', [\App\Http\Controllers\CoverInvoiceController::class, 'operators'])->middleware('throttle:60,1')->name('cover-invoices.operators');
    Route::post('invoices/cover/payment-link', [\App\Http\Controllers\CoverInvoiceController::class, 'paymentLink'])->middleware('throttle:20,1')->name('cover-invoices.payment-link');
    Route::post('invoices/cover/pdf', [\App\Http\Controllers\CoverInvoiceController::class, 'pdf'])->name('cover-invoices.pdf');
    Route::post('invoices/cover/email', [\App\Http\Controllers\CoverInvoiceController::class, 'email'])->middleware('throttle:10,1')->name('cover-invoices.email');
    Route::post('invoices/cover/mark-paid', [\App\Http\Controllers\CoverInvoiceController::class, 'markPaid'])->name('cover-invoices.mark-paid');
    Route::post('invoices/{invoice}/mark-paid', [InvoiceController::class, 'markPaid'])->name('invoices.mark-paid');
    Route::post('invoices/{invoice}/mark-unpaid', [InvoiceController::class, 'markUnpaid'])->name('invoices.mark-unpaid');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'download'])->name('invoices.pdf');
});

// ----- Public consent capture (cookie banner) ----------------------------
Route::post('consent/cookies', [ConsentController::class, 'cookies'])
    ->middleware('throttle:60,1')
    ->name('consent.cookies');

// ----- Inbound webhooks (secret-guarded, no login) -----------------------
Route::post('webhooks/missed-call', [WebhookController::class, 'missedCall'])
    ->middleware('throttle:60,1')
    ->name('webhooks.missed-call');
Route::post('webhooks/twilio-proxy', [WebhookController::class, 'proxyEvent'])
    ->middleware('throttle:120,1')
    ->name('webhooks.twilio-proxy');
Route::post('webhooks/sms', [WebhookController::class, 'sms'])
    ->middleware('throttle:120,1')
    ->name('webhooks.sms');
// AI phone agent, realtime voice (ElevenLabs) tools + post-call transcript.
// Background GPS from the free Traccar Client app (device id is the signed key).
Route::match(['get', 'post'], 'webhooks/traccar', [\App\Http\Controllers\Webhooks\TraccarController::class, 'store'])->middleware('throttle:600,1')->name('webhooks.traccar');
Route::post('webhooks/voice-tools/time', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'time'])->middleware('throttle:300,1')->name('webhooks.voice-tools.time');
Route::post('webhooks/voice-tools/quote', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'quote'])->middleware('throttle:300,1')->name('webhooks.voice-tools.quote');
Route::post('webhooks/voice-tools/booking', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'booking'])->middleware('throttle:120,1')->name('webhooks.voice-tools.booking');
Route::post('webhooks/voice-tools/message', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'message'])->middleware('throttle:120,1')->name('webhooks.voice-tools.message');
Route::post('webhooks/voice-tools/my-booking', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'myBooking'])->middleware('throttle:120,1')->name('webhooks.voice-tools.my-booking');
Route::post('webhooks/voice-tools/change-request', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'changeRequest'])->middleware('throttle:60,1')->name('webhooks.voice-tools.change-request');
Route::post('webhooks/elevenlabs', [\App\Http\Controllers\Webhooks\VoiceToolsController::class, 'postCall'])->middleware('throttle:120,1')->name('webhooks.elevenlabs');
// AI phone agent (Twilio voice; secret in the query string).
Route::post('webhooks/ai-voice', [\App\Http\Controllers\Webhooks\AiVoiceController::class, 'incoming'])
    ->middleware('throttle:120,1')->name('webhooks.ai-voice');
Route::post('webhooks/ai-voice/turn', [\App\Http\Controllers\Webhooks\AiVoiceController::class, 'turn'])
    ->middleware('throttle:300,1')->name('webhooks.ai-voice.turn');
Route::post('webhooks/ai-voice/dial-done', [\App\Http\Controllers\Webhooks\AiVoiceController::class, 'dialDone'])
    ->middleware('throttle:120,1')->name('webhooks.ai-voice.dial-done');
Route::post('webhooks/ai-voice/dial-driver-done', [\App\Http\Controllers\Webhooks\AiVoiceController::class, 'dialDriverDone'])
    ->middleware('throttle:120,1')->name('webhooks.ai-voice.dial-driver-done');
Route::post('webhooks/ai-voice/status', [\App\Http\Controllers\Webhooks\AiVoiceController::class, 'status'])
    ->middleware('throttle:120,1')->name('webhooks.ai-voice.status');
Route::post('webhooks/voice', [WebhookController::class, 'voice'])
    ->middleware('throttle:120,1')
    ->name('webhooks.voice');
// Square card-tip payment webhook (HMAC-verified inside the controller).
Route::post('webhooks/square', [WebhookController::class, 'square'])
    ->middleware('throttle:120,1')
    ->name('webhooks.square');
// Square webhook for the sister company (Central Executive Chauffeurs) account —
// no-VAT fare payments. Verified with the sister account's own signing key.
Route::post('webhooks/square-chauffeurs', [WebhookController::class, 'squareChauffeurs'])
    ->middleware('throttle:120,1')
    ->name('webhooks.square-chauffeurs');
// Stripe webhook for the sister company (Central Executive Transfers PVT LTD) —
// no-VAT fare payments. Verified with the Stripe signing secret.
// Read-only outreach report for Claude, locked by a bearer key (Settings → Claude access).
Route::get('reports/claude/outreach', [\App\Http\Controllers\ClaudeReportController::class, 'outreach'])
    ->middleware('throttle:30,1')->name('claude.report.outreach');
Route::get('reports/claude/booking', [\App\Http\Controllers\ClaudeReportController::class, 'booking'])
    ->middleware('throttle:30,1')->name('claude.report.booking');
Route::get('reports/claude/sources', [\App\Http\Controllers\ClaudeReportController::class, 'sources'])
    ->middleware('throttle:30,1')->name('claude.report.sources');
Route::get('reports/claude/masking', [\App\Http\Controllers\ClaudeReportController::class, 'masking'])
    ->middleware('throttle:30,1')->name('claude.report.masking');
// Claude working with the office (2 Dec 2026): read the booking log, customers and bookings;
// make a booking / use credit ONLY when Settings → Claude access "can make bookings" is on.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('reports/claude/booking-log', [\App\Http\Controllers\ClaudeOfficeController::class, 'bookingLog'])->name('claude.office.booking-log');
    Route::get('reports/claude/customers', [\App\Http\Controllers\ClaudeOfficeController::class, 'customers'])->name('claude.office.customers');
    Route::get('reports/claude/bookings', [\App\Http\Controllers\ClaudeOfficeController::class, 'bookings'])->name('claude.office.bookings');
    Route::post('reports/claude/bookings', [\App\Http\Controllers\ClaudeOfficeController::class, 'store'])->middleware('throttle:10,1')->name('claude.office.store');
    Route::post('reports/claude/bookings/{ref}/use-credit', [\App\Http\Controllers\ClaudeOfficeController::class, 'useCredit'])->middleware('throttle:10,1')->name('claude.office.use-credit');
});
Route::post('webhooks/stripe', [WebhookController::class, 'stripe'])
    ->middleware('throttle:120,1')
    ->name('webhooks.stripe');
// Twilio "at risk" auto-call — a keypress here acknowledges and stops the calls.
Route::match(['get', 'post'], 'webhooks/alert-ack/{booking}', [WebhookController::class, 'alertAck'])
    ->middleware('throttle:120,1')
    ->name('webhooks.alert-ack');

// ----- Public live tracking (token in URL, no login) ---------------------
Route::get('track/{token}', [TrackingController::class, 'show'])
    ->middleware('throttle:60,1')
    ->name('track');
Route::get('track/{token}/location', [TrackingController::class, 'location'])
    ->middleware('throttle:120,1')
    ->name('track.location');

// ----- Public shareable DRIVER LINK (token in URL, no login) --------------
// A cover driver works their job — details, cash to collect, masked number,
// navigate, status buttons and live GPS — without an account. The token is the
// key; the link dies once the job is terminal.
Route::get('job/{token}', [\App\Http\Controllers\Driver\LinkController::class, 'show'])
    ->middleware('throttle:60,1')->name('driver.link');
Route::post('job/{token}/status', [\App\Http\Controllers\Driver\LinkController::class, 'updateStatus'])
    ->middleware('throttle:60,1')->name('driver.link.status');
Route::post('job/{token}/reach-stop', [\App\Http\Controllers\Driver\LinkController::class, 'reachStop'])
    ->middleware('throttle:60,1')->name('driver.link.reach-stop');
Route::post('job/{token}/ack-cash', [\App\Http\Controllers\Driver\LinkController::class, 'acknowledgeCash'])
    ->middleware('throttle:60,1')->name('driver.link.ack-cash');
Route::post('job/{token}/record-cash', [\App\Http\Controllers\Driver\LinkController::class, 'recordCash'])
    ->middleware('throttle:60,1')->name('driver.link.record-cash');
Route::post('job/{token}/child-seats', [\App\Http\Controllers\Driver\LinkController::class, 'confirmChildSeats'])
    ->middleware('throttle:60,1')->name('driver.link.child-seats');
Route::post('job/{token}/notes-ack', [\App\Http\Controllers\Driver\LinkController::class, 'confirmNotes'])
    ->middleware('throttle:60,1')->name('driver.link.notes-ack');
Route::post('job/{token}/on-it', [\App\Http\Controllers\Driver\LinkController::class, 'confirmGettingReady'])
    ->middleware('throttle:60,1')->name('driver.link.on-it');
Route::post('job/{token}/loc-state', [\App\Http\Controllers\Driver\LinkController::class, 'locationState'])
    ->middleware('throttle:60,1')->name('driver.link.loc-state');
// Push opt-in for a cover driver on a link (token is the auth; CSRF-exempt via job/*).
Route::get('job/{token}/push-key', [\App\Http\Controllers\Driver\LinkPushController::class, 'key'])
    ->middleware('throttle:60,1')->name('driver.link.push-key');
Route::post('job/{token}/push-subscribe', [\App\Http\Controllers\Driver\LinkPushController::class, 'subscribe'])
    ->middleware('throttle:30,1')->name('driver.link.push-subscribe');

// Additional-car links on a multi-car job (each extra driver, tracked per car).
Route::get('car/{token}', [\App\Http\Controllers\Driver\ExtraDriverController::class, 'show'])
    ->middleware('throttle:60,1')->name('driver.car');
Route::post('car/{token}/status', [\App\Http\Controllers\Driver\ExtraDriverController::class, 'updateStatus'])
    ->middleware('throttle:60,1')->name('driver.car.status');
Route::post('car/{token}/child-seats', [\App\Http\Controllers\Driver\ExtraDriverController::class, 'confirmChildSeats'])
    ->middleware('throttle:60,1')->name('driver.car.child-seats');
Route::post('car/{token}/notes-ack', [\App\Http\Controllers\Driver\ExtraDriverController::class, 'confirmNotes'])
    ->middleware('throttle:60,1')->name('driver.car.notes-ack');
Route::post('job/{token}/location', [\App\Http\Controllers\Driver\LinkController::class, 'location'])
    ->middleware('throttle:120,1')->name('driver.link.location');

// ----- Public FULL-PAGE booking funnel (our own booking system) ---------------
// Instant prices for every vehicle → details → pay in full via Square. Payment
// confirms the booking automatically (Square webhook → confirmPaidWebBooking).
Route::get('book', [\App\Http\Controllers\Public\PublicBookingController::class, 'index'])
    ->middleware('throttle:180,1')->name('public.book');
Route::post('book/quotes', [\App\Http\Controllers\Public\PublicBookingController::class, 'quotes'])
    ->middleware('throttle:60,1')->name('public.book.quotes');
Route::post('book', [\App\Http\Controllers\Public\PublicBookingController::class, 'store'])
    ->middleware('throttle:20,1')->name('public.book.store');
Route::get('book/thanks', [\App\Http\Controllers\Public\PublicBookingController::class, 'thanks'])
    ->middleware('throttle:60,1')->name('public.book.thanks');
// Public address autocomplete for the customer booking form (same server-side
// Google proxy as the admin one — the key never reaches the browser). Throttled
// per IP to keep Google costs down; returns [] when no key is set.
Route::get('book/places', [\App\Http\Controllers\PlacesController::class, 'autocomplete'])
    ->middleware('throttle:60,1')->name('public.book.places');
// Full "postcode → every address" list (Royal Mail PAF via getAddress.io). Empty
// unless a key is set; the form falls back to Google's type-ahead.
Route::get('book/addresses', [\App\Http\Controllers\PlacesController::class, 'addresses'])
    ->middleware('throttle:60,1')->name('public.book.addresses');
// Resolve a chosen address to its postcode (autocomplete predictions omit it).
Route::get('book/resolve', [\App\Http\Controllers\PlacesController::class, 'resolve'])
    ->middleware('throttle:60,1')->name('public.book.resolve');
// Reverse-geocode the browser's "use my location" coordinates to an address.
Route::get('book/reverse', [\App\Http\Controllers\PlacesController::class, 'reverse'])
    ->middleware('throttle:60,1')->name('public.book.reverse');

// ----- Public embeddable WEB BOOKING WIDGETS (iframe into the marketing site) --
// Mirrors ETO's "Web Widgets". Served from the Command Centre; the live website
// only embeds them by iframe, so public_html is never touched.
Route::get('widget/quote', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'mini'])
    ->middleware('throttle:180,1')->name('widget.mini');
Route::post('widget/quote/price', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'price'])
    ->middleware('throttle:60,1')->name('widget.price');
Route::post('widget/book/prices', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'prices'])
    ->middleware('throttle:120,1')->name('widget.prices');
// Is this email a recognised business account? Reveals the "Account" pay option.
// Pre-fill a repeat business customer's VAT details from their last VAT booking (company
// email only — a Gmail/Hotmail address never reveals anything).
Route::get('widget/book/vat-details', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'vatDetails'])
    ->middleware('throttle:20,1')->name('widget.vat-details');
// Silent browser log: a press stopped by a red message, or a form left without booking.
Route::post('widget/book/beacon', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'beacon'])
    ->middleware('throttle:30,1')->name('widget.beacon');
Route::get('widget/book/account-check', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'accountCheck'])
    ->middleware('throttle:60,1')->name('widget.account-check');
// Sign in from the booking widget (email + password) to book on account.
Route::post('widget/book/login', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'login'])
    ->middleware('throttle:10,1')->name('widget.login');
Route::get('widget/book', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'book'])
    ->middleware('throttle:180,1')->name('widget.book');
Route::post('widget/book', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'store'])
    ->middleware('throttle:20,1')->name('widget.book.store');
Route::get('widget/pay/{booking}', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'pay'])
    ->middleware('throttle:20,1')->name('widget.pay');

// Public "Open an account" sign-up (personal profile or a company/invoice account).
Route::get('open-account', [\App\Http\Controllers\Widget\AccountRequestController::class, 'show'])
    ->middleware('throttle:120,1')->name('widget.open-account');
Route::post('open-account', [\App\Http\Controllers\Widget\AccountRequestController::class, 'store'])
    ->middleware('throttle:10,1')->name('widget.open-account.store');
Route::get('widget/paid', [\App\Http\Controllers\Widget\BookingWidgetController::class, 'paid'])
    ->middleware('throttle:60,1')->name('widget.paid');

// Customer account widget — look up & manage your own bookings (session-verified).
// Path is /my-account so it never clashes with the corporate portal's /account.
Route::get('my-account', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'show'])
    ->middleware('throttle:180,1')->name('widget.account');
Route::post('my-account/verify', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'verify'])
    ->middleware('throttle:10,1')->name('widget.account.verify');
// Password self-login for customers (isolated from staff auth; my-account only).
Route::post('my-account/login', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'login'])
    ->middleware('throttle:10,1')->name('widget.account.login');
Route::post('my-account/password', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'setPassword'])
    ->middleware('throttle:20,1')->name('widget.account.set-password');
Route::get('my-account/forgot', [\App\Http\Controllers\Widget\CustomerPasswordController::class, 'forgot'])
    ->middleware('throttle:60,1')->name('widget.account.forgot');
Route::post('my-account/forgot', [\App\Http\Controllers\Widget\CustomerPasswordController::class, 'sendReset'])
    ->middleware('throttle:6,1')->name('widget.account.send-reset');
Route::get('my-account/reset', [\App\Http\Controllers\Widget\CustomerPasswordController::class, 'showReset'])
    ->middleware('throttle:60,1')->name('widget.account.reset.show');
Route::post('my-account/reset', [\App\Http\Controllers\Widget\CustomerPasswordController::class, 'reset'])
    ->middleware('throttle:10,1')->name('widget.account.reset');
Route::get('my-account/invoice/{invoice}', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'invoicePdf'])
    ->middleware('throttle:30,1')->name('widget.account.invoice');
Route::post('my-account/logout', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'logout'])
    ->middleware('throttle:30,1')->name('widget.account.logout');
Route::get('my-account/booking/{booking}/edit', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'editBooking'])
    ->middleware('throttle:60,1')->name('widget.account.edit');
Route::post('my-account/booking/{booking}/edit', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'saveBookingEdit'])
    ->middleware('throttle:20,1')->name('widget.account.edit.save');
Route::post('my-account/booking/{booking}/request', [\App\Http\Controllers\Widget\CustomerAccountController::class, 'requestChange'])
    ->middleware('throttle:20,1')->name('widget.account.request');

// ----- Public customer TIP page (token in URL, no login) ------------------
// The customer thanks the driver with a card tip via Square-hosted checkout.
Route::get('tip/{token}', [\App\Http\Controllers\TipController::class, 'show'])
    ->middleware('throttle:60,1')->name('tip.show');
Route::post('tip/{token}', [\App\Http\Controllers\TipController::class, 'pay'])
    ->middleware('throttle:30,1')->name('tip.pay');
Route::post('tip/{token}/cash', [\App\Http\Controllers\TipController::class, 'cash'])
    ->middleware('throttle:30,1')->name('tip.cash');
Route::get('tip/{token}/thanks', [\App\Http\Controllers\TipController::class, 'thanks'])
    ->middleware('throttle:60,1')->name('tip.thanks');
