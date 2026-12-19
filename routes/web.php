<?php

use App\Http\Controllers\Account\ComplaintController as AccountComplaintController;
use App\Http\Controllers\Account\PaymentMethodController as AccountPaymentMethodController;
use App\Http\Controllers\Account\ProfileController as AccountProfileController;
use App\Http\Controllers\Account\SessionController as AccountSessionController;
use App\Http\Controllers\Account\TripController as AccountTripController;
use App\Http\Controllers\Account\TripExtensionController as AccountTripExtensionController;
use App\Http\Controllers\Account\TwoFactorController as AccountTwoFactorController;
use App\Http\Controllers\Admin\AddonController as AdminAddonController;
use App\Http\Controllers\Admin\AmenityController as AdminAmenityController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\BoatController as AdminBoatController;
use App\Http\Controllers\Admin\BookingCaptainController as AdminBookingCaptainController;
use App\Http\Controllers\Admin\BookingController as AdminBookingController;
use App\Http\Controllers\Admin\BookingRefundController as AdminBookingRefundController;
use App\Http\Controllers\Admin\CancellationPolicyController as AdminPolicyController;
use App\Http\Controllers\Admin\CaptainController as AdminCaptainController;
use App\Http\Controllers\Admin\CaptainPayController as AdminCaptainPayController;
use App\Http\Controllers\Admin\ComplaintController as AdminComplaintController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\ExperienceController as AdminExperienceController;
use App\Http\Controllers\Admin\FailedJobController as AdminFailedJobController;
use App\Http\Controllers\Admin\FaqController as AdminFaqController;
use App\Http\Controllers\Admin\FinanceController as AdminFinanceController;
use App\Http\Controllers\Admin\GalleryPhotoController as AdminGalleryPhotoController;
use App\Http\Controllers\Admin\HarborController as AdminHarborController;
use App\Http\Controllers\Admin\InboxController as AdminInboxController;
use App\Http\Controllers\Admin\LegalPageController as AdminLegalPageController;
use App\Http\Controllers\Admin\ListingReviewController as AdminListingReviewController;
use App\Http\Controllers\Admin\NotificationController as AdminNotificationController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PayoutController as AdminPayoutController;
use App\Http\Controllers\Admin\PromoCodeController as AdminPromoCodeController;
use App\Http\Controllers\Admin\ReportController as AdminReportController;
use App\Http\Controllers\Admin\ReviewController as AdminReviewController;
use App\Http\Controllers\Admin\SettingsController as AdminSettingsController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Admin\WebsiteContentController as AdminWebsiteContentController;
use App\Http\Controllers\BookingCardController;
use App\Http\Controllers\BookingConfirmationController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\Captain\AvailabilityController as CaptainAvailabilityController;
use App\Http\Controllers\Captain\DashboardController as CaptainDashboardController;
use App\Http\Controllers\Captain\EarningsController as CaptainEarningsController;
use App\Http\Controllers\Captain\NotificationController as CaptainNotificationController;
use App\Http\Controllers\Captain\OfferController as CaptainOfferController;
use App\Http\Controllers\Captain\ProfileController as CaptainProfileController;
use App\Http\Controllers\Captain\TripController as CaptainTripController;
use App\Http\Controllers\CaptainApplicationController;
use App\Http\Controllers\CaptainInviteController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ExperienceController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LegalPageController;
use App\Http\Controllers\ListingController;
use App\Http\Controllers\NewsletterController;
use App\Http\Controllers\Owner\BoatController as OwnerBoatController;
use App\Http\Controllers\Owner\BookingController as OwnerBookingController;
use App\Http\Controllers\Owner\CalendarController as OwnerCalendarController;
use App\Http\Controllers\Owner\ComplaintController as OwnerComplaintController;
use App\Http\Controllers\Owner\DashboardController as OwnerDashboardController;
use App\Http\Controllers\Owner\EarningsController as OwnerEarningsController;
use App\Http\Controllers\Owner\ManageBoatController as OwnerManageBoatController;
use App\Http\Controllers\Owner\NotificationController as OwnerNotificationController;
use App\Http\Controllers\Owner\PayoutController as OwnerPayoutController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\StripeConnectWebhookController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\YachtController;
use App\Support\Demo\DemoCatalog;
use Illuminate\Routing\RedirectController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Public site
|--------------------------------------------------------------------------
|
| Every public URL exists with its final name. Phase 1 pages run on demo data
| (App\Support\Demo); later phases swap the data source, not the URLs.
|
*/

Route::get('/', HomeController::class)->name('home');
Route::get('/yachts', [YachtController::class, 'index'])->name('yachts.index');
Route::get('/yachts/{slug}', [YachtController::class, 'show'])->where('slug', '[a-z0-9-]+')->name('yachts.show');
// The boat page's booking card (4.3, D21): read-only JSON from AvailabilityService and QuoteService.
Route::get('/yachts/{slug}/availability', [BookingCardController::class, 'availability'])->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:availability')->name('yachts.availability');
Route::get('/yachts/{slug}/quote', [BookingCardController::class, 'quote'])->where('slug', '[a-z0-9-]+')
    ->middleware('throttle:quote')->name('yachts.quote');
Route::get('/experiences', [ExperienceController::class, 'index'])->name('experiences.index');
// The Pricing page was removed (10.C.1, the user's decision): every yacht shows its own price; old links go to the fleet.
Route::get('/pricing', RedirectController::class)->defaults('destination', '/yachts')->defaults('status', 301); // GET only (no form posts here)
Route::get('/about', [PageController::class, 'about'])->name('about');
Route::get('/contact', [PageController::class, 'contact'])->name('contact');
// Phase 9.1–9.2: the contact form and the newsletter (rate-limited, honeypot, Turnstile when on). The newsletter's
// emailed links are signed: the link opens a page, its button posts to the same signed URL.
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');
Route::post('/newsletter', [NewsletterController::class, 'store'])->middleware('throttle:newsletter')->name('newsletter.store');
Route::controller(NewsletterController::class)->prefix('newsletter/{subscriber}')->name('newsletter.')
    ->where(['subscriber' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])->middleware(['signed', 'throttle:newsletter-links'])->group(function () {
        Route::get('/confirm', 'showConfirm')->name('confirm');
        Route::post('/confirm', 'confirm')->name('confirm.store');
        Route::get('/unsubscribe', 'showUnsubscribe')->name('unsubscribe');
        Route::post('/unsubscribe', 'unsubscribe')->name('unsubscribe.store');
    });

// Search engines (3.6): the sitemap follows the live catalog; robots.txt blocks everything outside production.
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('robots');

// Booking flow. Since 4.3 a trip is picked on the boat page (D21): the old /book wizard URL only redirects there
// (or to the fleet when no boat is given).
Route::get('/book', BookingController::class)->name('booking.create');

// Checkout (4.5 – 4.6, D22: paid in full at checkout). A guest signs in on the start page; "Book now" holds the
// time (the double-booking lock) while they pay. Only their own booking (BookingPolicy: else 404). The booking is
// confirmed on the provider's word: the webhook, or the server asking it — never the browser.
Route::get('/checkout', [CheckoutController::class, 'start'])->name('checkout.start');
Route::middleware(['auth', 'active'])->group(function () {
    $booking = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';
    Route::post('/checkout', [CheckoutController::class, 'hold'])->middleware(['throttle:hold', 'idempotent'])->name('checkout.hold');
    Route::controller(CheckoutController::class)->prefix('checkout/{booking}')->name('checkout.')->where(['booking' => $booking])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/price', 'price')->middleware('throttle:quote')->name('price');
        Route::post('/promo', 'applyPromo')->middleware('throttle:promo')->name('promo');
        Route::delete('/promo', 'removePromo')->middleware('throttle:checkout')->name('promo.remove');
        Route::post('/pay', 'pay')->middleware(['throttle:payment', 'idempotent'])->name('pay');
        Route::get('/complete', 'complete')->name('complete');
        Route::get('/status', 'status')->middleware('throttle:payment-status')->name('status');
        Route::post('/test-card', 'testCard')->middleware(['throttle:payment', 'idempotent'])->name('test-card'); // fake gateway only (404 otherwise)
    });
    Route::get('/bookings/{booking}/confirmation', [BookingConfirmationController::class, 'show'])->where('booking', $booking)->name('bookings.confirmation');
    Route::get('/bookings/{booking}/calendar.ics', [BookingConfirmationController::class, 'calendar'])->where('booking', $booking)->middleware('throttle:files')->name('bookings.calendar');
});
Route::post('/stripe/webhook', StripeWebhookController::class)->middleware('throttle:webhooks')->name('stripe.webhook');
// Owners' payout accounts (7.1): Stripe's Connect events, on their own endpoint and signing secret.
Route::post('/stripe/connect-webhook', StripeConnectWebhookController::class)->middleware('throttle:webhooks')->name('stripe.connect-webhook');

// Owner screens — signed-in, active, verified (PLAN §4.5). Page content is still demo data until Phase 6/7.
// List your boat (6.1 / 6.2, like Boatsetter): the start page is public (guests log in or sign up there); "Get started"
// makes the user an owner and creates the draft; the wizard saves each step to the owner's own draft (else 404).
// 6.3: availability → insurance + certificate (private file) → Submit (checked again on the server → pending review).
Route::get('/list-your-boat', [ListingController::class, 'start'])->name('list-your-boat');
Route::middleware(['auth', 'active', 'verified', 'can:list-boats'])->prefix('list-your-boat')->name('listing.')->group(function () {
    Route::post('/', [ListingController::class, 'store'])->middleware(['throttle:listing', 'idempotent'])->name('store');
    Route::controller(ListingController::class)->prefix('{boat}')->where(['boat' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])->group(function () {
        Route::get('/', 'edit')->name('edit');
        Route::delete('/', 'destroy')->middleware('throttle:listing')->name('destroy');
        Route::patch('/progress', 'progress')->middleware('throttle:listing')->name('progress');
        Route::patch('/insurance-type', 'insuranceType')->middleware('throttle:listing')->name('insurance-type');
        Route::patch('/location', 'location')->middleware('throttle:listing')->name('location');
        Route::patch('/title', 'title')->middleware('throttle:listing')->name('title');
        Route::patch('/cancellation', 'cancellation')->middleware('throttle:listing')->name('cancellation');
        Route::patch('/rules', 'rules')->middleware('throttle:listing')->name('rules');
        Route::patch('/features', 'features')->middleware('throttle:listing')->name('features');
        Route::patch('/specs', 'specs')->middleware('throttle:listing')->name('specs');
        Route::patch('/availability', 'availability')->middleware('throttle:listing')->name('availability');
        Route::patch('/advance', 'advance')->middleware('throttle:listing')->name('advance');
        Route::patch('/multi', 'multi')->middleware('throttle:listing')->name('multi');
        Route::patch('/operators', 'operators')->middleware('throttle:listing')->name('operators');
        Route::patch('/pricing', 'pricing')->middleware('throttle:listing')->name('pricing');
        Route::patch('/insurance-owner', 'insuranceOwner')->middleware('throttle:listing')->name('insurance-owner');
        Route::patch('/insurance-boat', 'insuranceBoat')->middleware('throttle:listing')->name('insurance-boat');
        Route::patch('/policy', 'policy')->middleware('throttle:listing')->name('policy');
        Route::post('/certificate', 'certificate')->middleware('throttle:uploads')->name('certificate');
        Route::post('/submit', 'submit')->middleware(['throttle:listing', 'idempotent'])->name('submit');
        Route::post('/photos', 'storePhotos')->middleware('throttle:uploads')->name('photos.store');
        Route::patch('/photos/{photo}', 'coverPhoto')->whereUuid('photo')->middleware('throttle:listing')->name('photos.cover');
        Route::delete('/photos/{photo}', 'removePhoto')->whereUuid('photo')->middleware('throttle:listing')->name('photos.destroy');
    });
});
Route::prefix('owner')->name('owner.')->middleware(['auth', 'active', 'verified', 'can:access-owner-area'])->group(function () {
    Route::get('/', OwnerDashboardController::class)->name('dashboard');
    Route::get('/notifications', [OwnerNotificationController::class, 'index'])->name('notifications'); // the bell (9.3)
    Route::post('/notifications/read', [OwnerNotificationController::class, 'read'])->middleware('throttle:listing')->name('notifications.read');
    Route::get('/boats', [OwnerBoatController::class, 'index'])->name('boats.index');
    // Manage a boat (6.5): the owner's own live boat (BoatPolicy::manageListing, else 404). Prices wait for the team.
    Route::controller(OwnerManageBoatController::class)->prefix('boats/{boat}')->name('boats.')->where(['boat' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])->group(function () {
        Route::get('/availability', 'availability')->name('availability');
        Route::put('/availability', 'updateAvailability')->middleware('throttle:listing')->name('availability.update');
        Route::get('/pricing', 'pricing')->name('pricing');
        Route::put('/pricing', 'updatePricing')->middleware('throttle:listing')->name('pricing.update');
        Route::get('/addons', 'addons')->name('addons');
        Route::post('/addons', 'storeAddon')->middleware('throttle:listing')->name('addons.store');
        Route::put('/addons/{addon}', 'updateAddon')->where('addon', 'own-[0-9a-z]{26}')->middleware('throttle:listing')->name('addons.update');
        Route::delete('/addons/{addon}', 'destroyAddon')->where('addon', 'own-[0-9a-z]{26}')->middleware('throttle:listing')->name('addons.destroy');
        Route::post('/status', 'status')->middleware('throttle:listing')->name('status');
        Route::post('/blocks', 'storeBlock')->middleware('throttle:listing')->name('blocks.store');
        Route::delete('/blocks/{block}', 'destroyBlock')->where('block', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')->middleware('throttle:listing')->name('blocks.destroy');
    });
    Route::get('/bookings', [OwnerBookingController::class, 'index'])->name('bookings.index');
    Route::get('/calendar', [OwnerCalendarController::class, 'index'])->name('calendar');
    Route::get('/earnings', [OwnerEarningsController::class, 'index'])->name('earnings');
    Route::get('/earnings/export', [OwnerEarningsController::class, 'export'])->middleware('throttle:files')->name('earnings.export');
    Route::get('/payouts', [OwnerPayoutController::class, 'index'])->name('payouts.index');
    // Withdrawals (7.5): two-factor login, the password and a fresh two-factor code each time; the team approves it.
    Route::post('/payouts', [OwnerPayoutController::class, 'store'])->middleware(['2fa', 'throttle:withdrawals', 'idempotent'])->name('payouts.store');
    // The payout account (7.1): Stripe Connect Express. Where the owner's money goes, so 2FA + the password first.
    Route::post('/payouts/connect', [OwnerPayoutController::class, 'connect'])->middleware(['2fa', 'throttle:payout-account'])->name('payouts.connect');
    Route::post('/payouts/stripe-dashboard', [OwnerPayoutController::class, 'dashboard'])->middleware(['2fa', 'throttle:payout-account'])->name('payouts.dashboard');
    Route::post('/payouts/connect/refresh', [OwnerPayoutController::class, 'refresh'])->middleware('throttle:payout-status')->name('payouts.refresh');
    // Guests' reports about the owner's trips (7.4): read them, answer once (BookingComplaintPolicy, else 404).
    Route::get('/complaints', [OwnerComplaintController::class, 'index'])->name('complaints.index');
    Route::patch('/complaints/{complaint}', [OwnerComplaintController::class, 'respond'])->where('complaint', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
        ->middleware('throttle:complaint-response')->name('complaints.respond');
});

// Captains (8.1–8.2, D19). Applying: the page is public, the form needs a signed-in, verified customer. The invite is
// a signed link (7 days; a newer invite or a used one → 404). The captain area: signed in, active, verified, the
// captain role; everything but the dashboard and the bell also needs an approved profile (`captain.approved`).
// A captain sees a trip only while holding an open offer for it or being down for it (else 404, CaptainTrips).
Route::get('/captains/apply', [CaptainApplicationController::class, 'show'])->name('captains.apply');
Route::post('/captains/apply', [CaptainApplicationController::class, 'store'])->middleware(['auth', 'active', 'verified', 'throttle:captain-apply'])->name('captains.apply.store');
Route::controller(CaptainInviteController::class)->prefix('captain/invite/{captain}')->name('captain.invite.')->where(['captain' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])
    ->middleware(['signed', 'throttle:captain-invite'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/', 'store')->name('store');
    });
Route::prefix('captain')->name('captain.')->middleware(['auth', 'active', 'verified', 'can:access-captain-area'])->group(function () {
    $ulid = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';
    Route::get('/', CaptainDashboardController::class)->name('dashboard');
    Route::get('/notifications', [CaptainNotificationController::class, 'index'])->name('notifications');
    Route::post('/notifications/read', [CaptainNotificationController::class, 'read'])->middleware('throttle:captain')->name('notifications.read');
    Route::middleware('captain.approved')->group(function () use ($ulid) {
        Route::get('/offers', [CaptainOfferController::class, 'index'])->name('offers.index');
        Route::post('/offers/{offer}/accept', [CaptainOfferController::class, 'accept'])->where('offer', $ulid)->middleware('throttle:captain-offers')->name('offers.accept');
        Route::post('/offers/{offer}/decline', [CaptainOfferController::class, 'decline'])->where('offer', $ulid)->middleware('throttle:captain-offers')->name('offers.decline');
        Route::get('/trips', [CaptainTripController::class, 'index'])->name('trips.index');
        Route::get('/trips/{booking}', [CaptainTripController::class, 'show'])->where('booking', $ulid)->name('trips.show');
        Route::post('/trips/{booking}/acknowledge', [CaptainTripController::class, 'acknowledge'])->where('booking', $ulid)->middleware('throttle:captain-offers')->name('trips.acknowledge');
        Route::post('/trips/{booking}/release', [CaptainTripController::class, 'release'])->where('booking', $ulid)->middleware('throttle:captain-offers')->name('trips.release');
        Route::get('/availability', [CaptainAvailabilityController::class, 'index'])->name('availability');
        Route::post('/availability', [CaptainAvailabilityController::class, 'store'])->middleware('throttle:captain')->name('availability.store');
        Route::delete('/availability/{day}', [CaptainAvailabilityController::class, 'destroy'])->where('day', $ulid)->middleware('throttle:captain')->name('availability.destroy');
        Route::get('/earnings', CaptainEarningsController::class)->name('earnings');
        Route::get('/profile', [CaptainProfileController::class, 'show'])->name('profile');
        Route::put('/profile', [CaptainProfileController::class, 'update'])->middleware('throttle:uploads')->name('profile.update');
        Route::post('/profile/license', [CaptainProfileController::class, 'license'])->middleware('throttle:uploads')->name('profile.license');
    });
});

// Customer account — signed-in and active. My trips are the guest's own bookings (4.7; BookingPolicy: other people's
// trips → 404). A confirmed trip is cancelled online (5.4): its refund waits for the admin (D23). Saved cards (5.3):
// the guest's own only (CustomerPaymentMethodPolicy); the server asks the provider whether a card was saved.
Route::prefix('account')->name('account.')->middleware(['auth', 'active'])->group(function () {
    Route::get('/', [AccountProfileController::class, 'show'])->name('profile');
    Route::delete('/', [AccountProfileController::class, 'destroy'])->middleware('throttle:account-security')->name('destroy');
    Route::get('/trips', [AccountTripController::class, 'index'])->name('trips.index');
    Route::get('/trips/{booking}', [AccountTripController::class, 'show'])->where('booking', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')->name('trips.show');
    Route::get('/trips/{booking}/receipt', [AccountTripController::class, 'receipt'])->where('booking', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
        ->middleware('throttle:files')->name('trips.receipt');
    Route::post('/trips/{booking}/cancel', [AccountTripController::class, 'cancel'])->where('booking', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
        ->middleware(['throttle:cancel', 'idempotent'])->name('trips.cancel');
    // Extend your trip (8.5, §7.9): during the trip, whole hours, only while the boat and the captain are free; a hold,
    // then its own payment — confirmed only by the provider (ConfirmPaidExtension).
    Route::controller(AccountTripExtensionController::class)->prefix('trips/{booking}/extend')->name('trips.extension.')
        ->where(['booking' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}', 'extension' => '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}'])->group(function () {
            Route::post('/', 'store')->middleware(['throttle:payment', 'idempotent'])->name('store');
            Route::get('/{extension}', 'show')->name('show');
            Route::post('/{extension}/pay', 'pay')->middleware(['throttle:payment', 'idempotent'])->name('pay');
            Route::get('/{extension}/complete', 'complete')->middleware('throttle:payment')->name('complete');
            Route::post('/{extension}/test-card', 'testCard')->middleware(['throttle:payment', 'idempotent'])->name('test-card'); // fake gateway only (404 otherwise)
        });
    // Report a problem (7.4): after the trip, within the complaint window, once; photos go to the private disk.
    Route::post('/trips/{booking}/complaint', [AccountComplaintController::class, 'store'])->where('booking', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')
        ->middleware(['throttle:complaints', 'idempotent'])->name('trips.complaint');
    Route::controller(AccountPaymentMethodController::class)->prefix('cards')->name('cards.')->middleware('throttle:cards')->group(function () {
        Route::post('/setup', 'setup')->name('setup');
        Route::post('/', 'store')->name('store');
        Route::get('/added', 'added')->name('added'); // Stripe's return URL after a bank check
        Route::post('/test-card', 'testCard')->name('test-card'); // fake gateway only (404 otherwise)
        Route::post('/{card}/default', 'makeDefault')->where('card', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')->name('default');
        Route::delete('/{card}', 'destroy')->where('card', '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}')->name('destroy');
    });

    // Security (PLAN §8.1). The 2FA page shows the setup key and recovery codes, so it needs a recent
    // password confirmation; its buttons post to Fortify's /user/two-factor-* routes.
    Route::get('/two-factor', [AccountTwoFactorController::class, 'show'])->middleware('password.confirm')->name('two-factor');
    Route::delete('/sessions', [AccountSessionController::class, 'destroyOthers'])
        ->middleware(['password.confirm', 'throttle:account-security'])->name('sessions.destroy-others');
});

// Private files (insurance, licenses, complaint photos — PLAN §9): only after MediaPolicy allows it, else 404.
Route::get('/files/{media:uuid}', FileController::class)->whereUuid('media')
    ->middleware(['auth', 'active', 'throttle:files'])->name('files.show');

// Admin — signed-in, active, verified, admin role, 30-minute idle logout (PLAN §4.5). Two-factor login is the
// admin's choice (Settings → Security; user decision 2026-11-22), so no `2fa` here.
// Saving forms: `throttle:admin`. Sensitive actions (Trash / restore / delete permanently, settings, account
// status): a reason + the password in the dialog (SensitiveActionRequest), `throttle:admin-sensitive`, audit log.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'active', 'verified', 'can:access-admin', 'admin.idle'])->group(function () {
    /**
     * The standard admin record routes (PLAN 3.4): list, add, edit, Trash, restore, delete permanently.
     * `{param}` is bound by its route key (slug or ulid); the Trash routes also find records in the Trash.
     */
    $records = function (string $prefix, string $param, string $controller, string $pattern) {
        Route::controller($controller)->prefix($prefix)->name($prefix.'.')->where([$param => $pattern])->group(function () use ($param) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:admin')->name('store');
            Route::get("/{{$param}}/edit", 'edit')->withTrashed()->name('edit');
            Route::put("/{{$param}}", 'update')->middleware('throttle:admin')->name('update');
            Route::delete("/{{$param}}", 'trash')->middleware('throttle:admin-sensitive')->name('trash');
            Route::post("/{{$param}}/restore", 'restore')->withTrashed()->middleware('throttle:admin-sensitive')->name('restore');
            Route::delete("/{{$param}}/permanent", 'destroy')->withTrashed()->middleware('throttle:admin-sensitive')->name('destroy');
        });
    };
    $slug = '[a-z0-9]+(?:-[a-z0-9]+)*';
    $ulid = '[0-9A-HJKMNP-TV-Za-hjkmnp-tv-z]{26}';

    Route::get('/', AdminDashboardController::class)->name('dashboard');
    // Bookings (4.8): list, month calendar, a booking (by its reference) with its notes and status changes.
    // Cancellations and refunds (5.4, D23): the admin cancels with a refund, refunds, or approves / declines a guest's.
    Route::get('/bookings', [AdminBookingController::class, 'index'])->name('bookings.index');
    Route::get('/bookings/calendar', [AdminBookingController::class, 'calendar'])->name('bookings.calendar');
    Route::controller(AdminBookingController::class)->prefix('bookings/{booking:reference}')->name('bookings.')->where(['booking' => 'CYB-[A-Z0-9]{6}'])->group(function () {
        Route::get('/', 'show')->name('show');
        Route::get('/receipt', 'receipt')->middleware('throttle:files')->name('receipt');
        Route::put('/notes', 'notes')->middleware('throttle:admin')->name('notes');
        Route::post('/status', 'status')->middleware('throttle:admin-sensitive')->name('status');
        Route::post('/resend-confirmation', 'resendConfirmation')->middleware('throttle:admin')->name('resend'); // 9.3
    });
    // A booking's captain (8.2): request captains (offers), withdraw them, assign directly, resend, remove (sensitive).
    Route::controller(AdminBookingCaptainController::class)->prefix('bookings/{booking:reference}/captain')->name('bookings.captain.')->where(['booking' => 'CYB-[A-Z0-9]{6}'])->group(function () {
        Route::post('/offers', 'request')->middleware('throttle:admin')->name('request');
        Route::delete('/offers', 'withdraw')->middleware('throttle:admin')->name('withdraw');
        Route::post('/', 'assign')->middleware('throttle:admin')->name('assign');
        Route::post('/resend', 'resend')->middleware('throttle:admin')->name('resend');
        Route::delete('/', 'remove')->middleware('throttle:admin-sensitive')->name('remove');
    });
    Route::controller(AdminBookingRefundController::class)->prefix('bookings/{booking:reference}')->name('bookings.')->where(['booking' => 'CYB-[A-Z0-9]{6}', 'refund' => $ulid])->middleware('throttle:admin-sensitive')->group(function () {
        Route::post('/cancel', 'cancel')->middleware('idempotent')->name('cancel');
        Route::post('/refunds', 'store')->middleware('idempotent')->name('refunds.store');
        Route::post('/refunds/{refund}/approve', 'approve')->name('refunds.approve');
        Route::post('/refunds/{refund}/decline', 'decline')->name('refunds.decline');
    });

    // Fleet (3.4.1, 3.4.3–3.4.5)
    $records('boats', 'boat', AdminBoatController::class, $ulid);
    Route::controller(AdminBoatController::class)->prefix('boats/{boat}')->name('boats.')->where(['boat' => $ulid])->scopeBindings()->group(function () use ($ulid) {
        Route::post('/status', 'status')->middleware('throttle:admin')->name('status');
        Route::patch('/bookable', 'bookable')->middleware('throttle:admin')->name('bookable');
        Route::post('/photos', 'storePhotos')->middleware('throttle:uploads')->name('photos.store');
        Route::patch('/photos/{photo}', 'updatePhoto')->whereUuid('photo')->middleware('throttle:admin')->name('photos.update');
        Route::delete('/photos/{photo}', 'destroyPhoto')->whereUuid('photo')->middleware('throttle:admin')->name('photos.destroy');
        Route::post('/blocks', 'storeBlock')->middleware('throttle:admin')->name('blocks.store');
        Route::delete('/blocks/{block}', 'destroyBlock')->where('block', $ulid)->middleware('throttle:admin')->name('blocks.destroy');
    });
    $records('harbors', 'harbor', AdminHarborController::class, $slug);
    Route::controller(AdminAmenityController::class)->prefix('amenities')->name('amenities.')->where(['amenity' => $ulid])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:admin')->name('store');
        Route::get('/{amenity}/edit', 'edit')->name('edit');
        Route::put('/{amenity}', 'update')->middleware('throttle:admin')->name('update');
        Route::delete('/{amenity}', 'destroy')->middleware('throttle:admin-sensitive')->name('destroy');
    });
    // Listing reviews (6.4): owner listings waiting for the team — approve & publish, request changes or reject (sensitive).
    Route::controller(AdminListingReviewController::class)->prefix('listings')->name('listings.')->where(['boat' => $ulid])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{boat}', 'show')->name('show');
        Route::post('/{boat}/approve', 'approve')->middleware('throttle:admin-sensitive')->name('approve');
        Route::post('/{boat}/changes', 'requestChanges')->middleware('throttle:admin-sensitive')->name('changes');
        Route::post('/{boat}/reject', 'reject')->middleware('throttle:admin-sensitive')->name('reject');
        Route::post('/{boat}/edits/approve', 'approveEdits')->middleware('throttle:admin-sensitive')->name('edits.approve');
        Route::post('/{boat}/edits/decline', 'declineEdits')->middleware('throttle:admin-sensitive')->name('edits.decline');
    });

    // Catalog (3.4.2, 3.4.5; promo codes 4.8)
    $records('experiences', 'experience', AdminExperienceController::class, $slug);
    $records('addons', 'addon', AdminAddonController::class, $slug);
    $records('promo-codes', 'promo', AdminPromoCodeController::class, $ulid);
    Route::controller(AdminPolicyController::class)->prefix('cancellation-policies')->name('policies.')->where(['policy' => $slug])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{policy}/edit', 'edit')->name('edit');
        Route::put('/{policy}', 'update')->middleware('throttle:admin-sensitive')->name('update');
    });

    // The website's page copy (10.C.3 home page, 10.C.4 About / Experiences / Contact, 10.D search & sharing), saved per page.
    Route::controller(AdminWebsiteContentController::class)->prefix('website')->name('website.')->group(function () {
        Route::get('/home', 'home')->name('home');
        Route::put('/home', 'updateHome')->middleware('throttle:uploads')->name('home.update');
        Route::get('/pages', 'pages')->name('pages');
        Route::put('/pages', 'updatePages')->middleware('throttle:admin')->name('pages.update');
        // 10.D: each page's title and description in search results, the share photo, the Search Console code.
        Route::get('/search', 'seo')->name('seo');
        Route::put('/search', 'updateSeo')->middleware('throttle:uploads')->name('seo.update');
    });
    // 10.C.5: Terms / Privacy / Cancellation policy — each save is a new version; Preview opens the page unsaved.
    Route::controller(AdminLegalPageController::class)->prefix('website/legal')->name('website.legal')->where(['page' => 'terms|privacy|cancellation', 'version' => $ulid])->group(function () {
        Route::get('/', 'index');
        Route::get('/{page}', 'edit')->name('.edit');
        Route::put('/{page}', 'update')->middleware('throttle:admin')->name('.update');
        Route::put('/{page}/preview', 'preview')->middleware('throttle:admin')->name('.preview');
        Route::get('/{page}/versions/{version}', 'version')->name('.version');
    });
    // The website's own content (10.C.2): guest reviews (+ the overall rating) and questions; 10.C.4: the gallery. No Trash: deleting
    // one is final and needs a reason and the password (like amenities).
    Route::put('reviews/rating', [AdminReviewController::class, 'rating'])->middleware('throttle:admin')->name('reviews.rating');
    foreach (['reviews' => ['review', AdminReviewController::class], 'faqs' => ['faq', AdminFaqController::class], 'gallery' => ['photo', AdminGalleryPhotoController::class]] as $prefix => [$param, $controller]) {
        Route::controller($controller)->prefix($prefix)->name($prefix.'.')->where([$param => $ulid])->group(function () use ($param) {
            Route::get('/', 'index')->name('index');
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->middleware('throttle:admin')->name('store');
            Route::get("/{{$param}}/edit", 'edit')->name('edit');
            Route::put("/{{$param}}", 'update')->middleware('throttle:admin')->name('update');
            Route::delete("/{{$param}}", 'destroy')->middleware('throttle:admin-sensitive')->name('destroy');
        });
    }

    // Captains (3.4.6): profiles. 8.1: invites, applications (approve / reject), license changes (sensitive), days off.
    $records('captains', 'captain', AdminCaptainController::class, $ulid);
    Route::controller(AdminCaptainController::class)->prefix('captains/{captain}')->name('captains.')->where(['captain' => $ulid, 'day' => $ulid])->group(function () {
        Route::post('/invite', 'invite')->middleware('throttle:admin-sensitive')->name('invite');
        Route::post('/approve', 'approve')->middleware('throttle:admin-sensitive')->name('approve');
        Route::post('/reject', 'reject')->middleware('throttle:admin-sensitive')->name('reject');
        Route::post('/license', 'reviewLicense')->middleware('throttle:admin-sensitive')->name('license');
        Route::post('/days-off', 'storeDaysOff')->middleware('throttle:admin')->name('days-off.store');
        Route::delete('/days-off/{day}', 'destroyDaysOff')->middleware('throttle:admin')->name('days-off.destroy');
    });
    // 8.4 (D31): a captain's pay — what we owe them, their statement, payments the team recorded, adjustments.
    Route::controller(AdminCaptainPayController::class)->prefix('captains/{captain}/pay')->name('captains.')->where(['captain' => $ulid])->group(function () {
        Route::get('/', 'show')->withTrashed()->name('pay');
        Route::post('/', 'pay')->withTrashed()->middleware(['throttle:admin-sensitive', 'idempotent'])->name('pay.store');
        Route::post('/adjust', 'adjust')->withTrashed()->middleware(['throttle:admin-sensitive', 'idempotent'])->name('pay.adjust');
    });
    Route::controller(AdminCaptainController::class)->prefix('captains/{captain}/documents')->name('captains.documents.')->where(['captain' => $ulid])->group(function () {
        Route::post('/', 'storeDocument')->middleware('throttle:uploads')->name('store');
        Route::delete('/{document}', 'destroyDocument')->whereUuid('document')->middleware('throttle:admin')->name('destroy');
    });
    // Users (3.4.7): status and two-factor reset take a reason + the password.
    Route::controller(AdminUserController::class)->prefix('users')->name('users.')->where(['user' => $ulid])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{user}', 'show')->name('show');
        Route::post('/{user}/status', 'status')->middleware('throttle:admin-sensitive')->name('status');
        Route::post('/{user}/two-factor-reset', 'resetTwoFactor')->middleware('throttle:admin-sensitive')->name('two-factor');
    });
    Route::get('/notifications', [AdminNotificationController::class, 'index'])->name('notifications'); // the bell (9.3)
    Route::post('/notifications/read', [AdminNotificationController::class, 'read'])->middleware('throttle:admin')->name('notifications.read');
    // Inbox (9.1–9.2): contact messages (reply by email, spam / close) and newsletter subscribers (CSV).
    Route::controller(AdminInboxController::class)->prefix('inbox')->name('inbox.')->where(['message' => $ulid])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/subscribers.csv', 'exportSubscribers')->middleware('throttle:files')->name('subscribers.export');
        Route::get('/{message}', 'show')->name('show');
        Route::post('/{message}/reply', 'reply')->middleware(['throttle:admin', 'idempotent'])->name('reply');
        Route::post('/{message}/status', 'status')->middleware('throttle:admin')->name('status');
    });
    // Payouts (7.5–7.6): owners' withdrawals — approve (Stripe transfer or a bank transfer the admin made, D26), hold,
    // reject, send again — pausing an owner's payouts, adjustments, the owners' ledgers and CSV exports. Sensitive.
    Route::controller(AdminPayoutController::class)->prefix('payouts')->name('payouts.')->where(['payout' => $ulid, 'owner' => $ulid])->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->middleware('throttle:files')->name('export');
        Route::post('/pause', 'pause')->middleware('throttle:admin-sensitive')->name('pause');
        Route::post('/adjustments', 'adjust')->middleware(['throttle:admin-sensitive', 'idempotent'])->name('adjust');
        Route::get('/owners/{owner}', 'owner')->name('owner');
        Route::get('/owners/{owner}/export', 'ownerExport')->middleware('throttle:files')->name('owner.export');
        Route::post('/{payout}/approve', 'approve')->middleware('throttle:admin-sensitive')->name('approve');
        Route::post('/{payout}/hold', 'hold')->middleware('throttle:admin-sensitive')->name('hold');
        Route::post('/{payout}/reject', 'reject')->middleware('throttle:admin-sensitive')->name('reject');
        Route::post('/{payout}/retry', 'retry')->middleware('throttle:admin-sensitive')->name('retry');
    });
    // Finance (7.6, D27): the platform's share vs what is owed to owners; "Pay out my share" needs two-factor login.
    Route::get('/finance', [AdminFinanceController::class, 'index'])->name('finance.index');
    Route::post('/finance/payout', [AdminFinanceController::class, 'payout'])->middleware(['2fa', 'throttle:admin-sensitive', 'idempotent'])->name('finance.payout');
    // Reports (10.E): money and trips for a period (read only), CSV downloads of the same period.
    Route::get('/reports', [AdminReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [AdminReportController::class, 'export'])->middleware('throttle:files')->name('reports.export');
    // Payments, refunds and disputes (5.5): real data, read only; the CSV export is the filtered list.
    Route::get('/payments', [AdminPaymentController::class, 'index'])->name('payments.index');
    Route::get('/payments/export', [AdminPaymentController::class, 'export'])->middleware('throttle:files')->name('payments.export');
    // Complaints (7.4): guests' reports; resolving is sensitive (no action / deduction / refund / both / reject).
    Route::get('/complaints', [AdminComplaintController::class, 'index'])->name('complaints.index');
    Route::post('/complaints/{complaint}/resolve', [AdminComplaintController::class, 'resolve'])->where('complaint', $ulid)
        ->middleware('throttle:admin-sensitive')->name('complaints.resolve');
    Route::get('/settings', [AdminSettingsController::class, 'show'])->name('settings');
    Route::put('/settings', [AdminSettingsController::class, 'update'])->middleware('throttle:admin-sensitive')->name('settings.update');
    Route::get('/audit-log', [AdminAuditLogController::class, 'index'])->name('audit.index');
    Route::get('/audit-log/export', [AdminAuditLogController::class, 'export'])->middleware('throttle:files')->name('audit.export');
    // Failed jobs (9.3): retry / delete queued work that failed after its tries.
    Route::controller(AdminFailedJobController::class)->prefix('failed-jobs')->name('failed-jobs.')->whereUuid('uuid')->middleware('throttle:admin')->group(function () {
        Route::get('/', 'index')->withoutMiddleware('throttle:admin')->name('index');
        Route::post('/{uuid}/retry', 'retry')->name('retry');
        Route::delete('/{uuid}', 'destroy')->name('destroy');
    });
});

// Legal pages (10.C.5: edited in Admin → Website → Legal pages, LegalPageService).
Route::get('/terms', LegalPageController::class)->defaults('page', 'terms')->name('legal.terms');
Route::get('/privacy', LegalPageController::class)->defaults('page', 'privacy')->name('legal.privacy');
Route::get('/cancellation-policy', LegalPageController::class)->defaults('page', 'cancellation')->name('legal.cancellation');

/*
|--------------------------------------------------------------------------
| Auth
|--------------------------------------------------------------------------
|
| Login, register, password reset, email verification, password confirmation,
| two-factor login and logout are registered by Fortify (config/fortify.php,
| FortifyServiceProvider).
|
*/

/*
|--------------------------------------------------------------------------
| Local-only design check pages (never registered in production)
|--------------------------------------------------------------------------
*/
if (app()->isLocal()) {
    Route::view('/dev/theme', 'dev.theme')->name('dev.theme');
    Route::get('/dev/components', fn (DemoCatalog $catalog) => view('dev.components', [
        'yachts' => $catalog->yachts(),
    ]))->name('dev.components');
}
