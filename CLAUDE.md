# Chicago Yacht Booking — project rules

A Laravel 13 app for **chicagoyachtbooking.com**, a yacht charter marketplace. Customers book trips, owners list boats, captains take trips from their own dashboard (Phase 8), and one admin runs everything.

- **Master plan:** [docs/PLAN.md](docs/PLAN.md). It holds the decisions, DB schema, business rules, the security standard (§8.2), the phases and the QA gate (§15). Read the relevant section before every step, and update the plan when a decision changes.
- **Design source:** `C:\Users\DETRIOTS\Desktop\Yacht-Web` (static HTML/Tailwind v3/JS mockup). Port it to Blade **1:1**. Never redesign anything without asking.
  - **Since Phase 10.A (D33, the user's decision 2026-12-15) the public front is redesigned beyond the mockup** into a real, professional site (brand kept: navy / brass / cream and the fonts). The user approves a preview (the home page first) before it spreads to other pages. Free licensed stock images (Unsplash / Pexels) for marketing sections only — boat listings show only the boat's own photos.

## How we work (the user's rules)

- Reply in **Roman Urdu + English** (technical terms in English). Code, comments and docs are in English.
- Plan first. Then build one small step at a time:
  1. Run the QA gate.
  2. Report the result.
  3. **Wait for the user's go-ahead** before the next step.
- All work happens directly on `main` (no phase branches — the user's decision, 2026-11-22). **Never commit or push unless the user asks.**
- **Ask before adding any composer or npm package.**
  - Approved: `laravel/fortify`, `stripe/stripe-php`, `intervention/image-laravel`, `barryvdh/laravel-dompdf`, `lucide` (npm), `laravel/boost` (**dev only**, added before Phase 2 — PLAN D17), and `@hotwired/turbo` (npm, **admin area only**, 2026-12-15 — the user asked for page changes without reloading).
  - **Not used, by the user's decision:** Filament, Livewire, Alpine.js, Spatie packages.
- **Laravel Boost:** use its MCP tools (version-correct docs search, DB schema, logs, browser logs). Its guidelines are the auto-generated `<laravel-boost-guidelines>` block at the end of this file. Where they differ from the rules above, **the rules above win** (e.g. we deploy to Namecheap, not Laravel Cloud; `docs/PLAN.md` is updated every step; `vendor/bin/pint --test` is part of the QA gate). Don't edit inside that block — `php artisan boost:update` regenerates it.
  - Prefer plain Laravel features (controllers, FormRequests, Policies/Gates, Blade, Mail, Queues) and small services we write ourselves.

## Stack

- **PHP:** 8.5 locally (XAMPP), **8.4 in production** (Namecheap). Composer is pinned with `config.platform.php = 8.4.1`.
  - Do not use PHP 8.5-only features: the pipe operator `|>`, `clone()` with properties, `array_first()`/`array_last()`, `#[\NoDiscard]`.
- **Database:**
  - Local: MySQL/MariaDB (XAMPP, database `yacht_db`).
  - Production: **MariaDB 11.4**.
  - Write standard SQL only. Use Eloquent and the query builder, with no DB-specific functions.
- **Frontend:**
  - Blade + Tailwind **v4**. The theme lives in `resources/css/app.css` `@theme`.
  - Vanilla JS ES modules live in `resources/js`.
  - **No inline scripts or styles**: the CSP will block them. The only exceptions are nonce'd tags added in Phase 2.
- **Icons:** `lucide` npm. Register every icon you use in `resources/js/lib/icons.js` (brand icons are custom there). Markup: `<i data-lucide="name"></i>`.
- **Fonts:** self-hosted through the `laravel-vite-plugin` fonts helper (`vite.config.js`), rendered with `@fonts` in the layout.
- **Queue:** the database driver. On shared hosting, one cron job runs `schedule:run`, and the scheduler starts `queue:work --stop-when-empty`.
- **Images:** `intervention/image-laravel` v4 with the **GD** extension (needed by uploads, the seeders and the tests). Locally enable `extension=gd` in `C:\xampp\php\php.ini`, then restart **every** PHP process (`artisan serve`, Apache): on Windows they share one OPcache, and a mix of processes with and without GD breaks it ("Cannot instantiate interface RecursiveIterator").

## Conventions

- **Money** is integer cents (`*_cents`). **Rates** are basis points (`*_bp`; 2000 = 20%). Format only at the edge: `resources/js/lib/money.js` in JS, and a PHP Money helper in later phases.
- **Prices** come only from `App\Services\QuoteService` (PLAN §7.1, since 4.1). Never add up a price in a controller, a view or JS. A changed price rule needs its test in `tests/Feature/Phase4/QuoteServiceTest`, and the mockup parity (`QuoteParityTest`) must keep passing.
  - Public pages get boats for quotes from `App\Services\BoatQuotes` (since 4.3). Inject it into the action, never a controller constructor (a route keeps its controller, so the boats would go stale). The browser asks `GET /yachts/{slug}/quote` and only shows the answer.
  - Everything is paid in full at checkout: no deposit, no request to book (D22).
  - Experiences are free and have no length of their own: lengths are the boat's (`QuoteService::durations(Boat)`). An experience departs inside its window (`time_slots`, every half hour of it) on its days; the card and `AvailabilityService` say so when a date or time doesn't fit. Its extras (`addon_experience`) are optional add-ons suggested at checkout, charged only when ticked (D21, 2026-11-25).
- **Bookings and payments (since 4.5):** paid in full at checkout (D22).
  - A trip is held by `App\Actions\Booking\HoldTrip` (boat-row lock = the double-booking lock), paid through `PrepareCheckoutPayment` and confirmed only by `ConfirmPaidBooking` — from Stripe's word (signed webhook, or the server retrieving the intent), never the browser's. Status changes go through `BookingService::transition()` (writes the history).
  - Card payments go through `App\Services\Payments\PaymentGateway` (Stripe; `FakeGateway` only in local / tests, refused in production). Card data never touches our server: only the brand, last 4 and expiry are stored.
  - Saved cards (5.3) go through `App\Services\Payments\SavedCards`. A card counts as saved only when the server has asked the provider, never on the browser's word.
- **Cancellations and refunds (since 5.4, D23):**
  - No money goes back without the admin. A guest's online cancellation (`CancelBooking::byGuest`) frees the time and only *requests* the refund. The admin approves or declines it, or cancels and refunds from the booking page.
  - Refund amounts come only from `App\Services\CancellationPolicyService`: the booking's policy snapshot, less the card fee (kept once).
  - Money moves only through `App\Services\RefundService`. It is counted on the payment and the booking once, when the provider says it succeeded.
  - Receipts come from `App\Services\ReceiptService` (dompdf, since 5.5). The nightly `payments:reconcile` (`Reconciler`) re-checks stuck payments and refunds with the provider.
  - Stripe-side tests use `Tests\Concerns\FakesStripeApi` (the real StripeGateway against a stand-in API), never the network.
- **Availability** comes only from `App\Services\AvailabilityService` (PLAN §7.2, since 4.2):
  - A boat has **start times** per weekday (Boatsetter-style) on the `App\Support\StartTimes` grid (every half hour, 05:00–22:00, Chicago time), not opening hours. Experience start times sit on the same grid.
  - Anything that needs a boat's busy time (holds, captain offers, extensions) reads `busyIntervals()`, never its own query.
  - A booking takes the boat's time per `Booking::scopeTakingTime()`.
- **Time:** store UTC. Display in `config('app.display_timezone')` (America/Chicago). Date-only values are `YYYY-MM-DD` strings (`resources/js/lib/dates.js`).
- **Public IDs:** use a `ulid` column in URLs. Never expose numeric IDs.
- **Code structure:**
  - Business logic lives in `app/Services` and `app/Actions`. Controllers stay thin.
  - Each model's status changes go through one service method, which also writes the history.
  - Use `app/Enums` for statuses, one FormRequest per form/endpoint, one Policy per model, and API Resources for every JSON response.
- **Owner listings (since 6.1, D24):**
  - Every trip is captained (no bareboat). Owners never see a guest's phone or email. Insurance answers + COI are stored per boat (`boat_insurances`); Buoy comes later through its `provider` column.
  - `/list-your-boat` is public. "Get started" = `App\Actions\Listing\StartListing` (owner role + `owner_profiles` + an owner **draft**). The wizard (`resources/js/pages/list-boat.js`) edits that draft on the server: its data comes from `App\Support\Listing\ListingState`, and each step is saved by `App\Services\ListingWizard` through its own FormRequest (base `ListingStepRequest`, `step` whitelisted to `ListingWizard::STEPS`). A new wizard step needs all three, plus its route and test.
  - "Where is your boat kept?" = `Harbor::forListings()` (active + `owners_can_list`, A → Z; the Park District list is `ChicagoHarborsSeeder`). The public site lists only harbors with a boat on the site (PublicCatalog).
  - Wizard saving (`list-boat.js`): Continue moves on at once and the step is queued for the server (in order, only when changed). Never make Continue wait for the server, except at the end of a section, the review and Save and exit (`flush()`). Never rebuild the bottom bar on a field event (it swallows the Continue click). Guests log in through the start page's dialog (`#auth-dialog`).
  - Since 6.3 the wizard runs to Submit. `wizard_step` only moves to the very next step (`ListingWizard::canReach`, checked in `ListingStepRequest::after()` before saving). Completeness is `App\Support\Listing\ListingChecklist` (used by Submit and the admin review page) — a new required answer goes there too. `ListingState` sends null for a step not answered yet; return an object (not a numeric-keyed array) for maps like `fixed`, or a JsonResource turns it into a list.
  - A listing's status changes only through `App\Services\ListingReviewService` (submit by the owner; approve / request changes / reject by the admin — audit-logged, emailed). The certificate of insurance is a private Media on `BoatInsurance` (morph `boat_insurance`). `captain_source` is a `CaptainSource` enum (compare with the enum, not a string).
  - A live boat (published / paused / approved, `ListingWizard::LIVE`) is edited in the same wizard: steps in `ListingWizard::GATED` (price, specs, location, captain / lengths, insurance) are **staged** in `pending_changes` until the admin approves them (`applyStaged`); add a new gated step there, in `ListingState::withStaged` and `StagedChanges`. Photos too (D25, 7.1): new ones go to the `photos_pending` collection, removals / cover to `pending_changes['photos']` (`ListingWizard::photosAfterReview` = the gallery as it will be). Manage a boat (6.5) is `Owner\ManageBoatController` + `OwnerBoatService` (BoatPolicy::manageListing). Owner add-ons are `addons` rows with a `boat_id` (platform add-ons have none: `Addon::platform()`); QuoteService pays them to the owner. Owner screens read trips through `App\Support\Owner\OwnerTrips` (never the guest's phone or email).
  - Access goes through `BoatPolicy::ownListing()` / `editListing()` / `manageListing()` / `reviewListing()` (admin, owner boats only): another owner's boat, a house boat or the Trash → 404, and only `draft` / `changes_requested` are editable. The estimate is `App\Support\Listing\EarningsEstimate`, mirrored in JS by `estimateMonthlyCents` (keep the two in step).
- **Owner finance (since 7.1–7.6, D26–D28):**
  - The owners' money is **only** `ledger_entries`, written **only** by `App\Services\LedgerService` inside the transaction that caused it (`ConfirmPaidBooking`, `RefundService::applyStatus`, `ComplaintService`, the release job, `WithdrawalService`). Entries are append-only (`LedgerEntry` throws on changing an amount or deleting): fix a mistake with a new entry. Every entry has a unique `idempotency_key` (`booking:{id}:earning`, `refund:{id}:reversal`…). A balance is a sum of entries — never store a running total.
  - Commission is on the charter only; the owner's own add-ons, fuel & cleaning, their captain and (owner-captained) gratuity are 100% theirs; a house boat writes nothing. Only a refund on a **cancelled** trip takes earnings back; anything else the team takes is a deduction (7.4) or an adjustment (7.5).
  - Pending money becomes available only through `LedgerService::release` (`ledger:release`, hourly: `available_at` passed, a trip at a time under the booking's row lock, never while a report on it is open, a refund on it waits or a chargeback on it is open). Trips become completed through `bookings:complete` (every five minutes).
  - Guest reports (7.4) go only through `App\Services\ComplaintService`: when a guest may report = `App\Support\Booking\ComplaintWindow` (after the trip ran, within Settings → complaint window, once per trip). Opening one puts the trip's owner entries on hold (`held_entries`); the admin's decision (no action / deduction / refund / both / reject) puts them back to pending and writes any deduction (pending with the trip, so it is released with it). Owners read reports through `BookingComplaintPolicy` (their own, else 404); report photos are private (`MediaPolicy` lets the boat's owner open them).
  - Withdrawals (7.5) go only through `App\Services\WithdrawalService`. The owner's request (`WithdrawalRequest`): `2fa` + the password (3-hour window) + **a fresh two-factor code every time**, only the amount from the request; checked under the owner's profile row lock (connected, not paused, one open withdrawal, minimum, available balance) and **reserved** at once (a − `payout` entry). The admin approves by Stripe transfer (`PayoutGateway::transfer`, key `payout-{ulid}-{attempts}`: a refused attempt → `failed` and the next key; no answer → stays `processing` and the **same** key is sent again — never two transfers) or by a bank transfer they record (manual, D26); hold / reject (reject reverses the reserving entry); pause / resume an owner; adjustments. Never move a payout's status or money outside the service.
  - The platform's own money (D27): the Stripe payout schedule stays manual; the business bank is added only in the Stripe Dashboard, never on our site. Admin → Finance = `App\Services\PlatformFinance`: what can be paid out = the available Stripe balance, never more than leaves what owners are owed (`LedgerService::owedToAccounts`) covered; "Pay out my share" needs `2fa` + the password, runs under a lock and asks Stripe's balance again inside it; its status is Stripe's (`payout.*` webhooks, a final status never moves back).
  - Admin numbers come from `App\Support\Admin\AdminSummary` (the dashboard and the sidebar counts). CSV downloads go through `App\Support\Csv` (formula-safe cells).
  - Payout accounts: `App\Services\Payments\PayoutGateway` (Stripe Connect Express; `FakePayoutGateway` local / tests only) through `App\Services\PayoutAccountService`. An account's status is only Stripe's answer (asked by our server; Connect webhooks only say which account to ask about). Anything that changes where money goes needs `2fa` + the password (`PayoutAccountRequest`), is audit-logged and emails the owner. Connect events have their own endpoint and secret (`STRIPE_CONNECT_WEBHOOK_SECRET`).
- **Captains (since 8.1–8.5, D19, D29–D31):**
  - Role `captain` (one role per account; only a customer can become one: `apply-as-captain`). A captain's login, application status, license changes and days off change only through `App\Services\CaptainAccountService` (audit-logged). Applying (`/captains/apply`) needs a signed-in, verified customer; the invite is a signed link that carries `invited_at` (a newer invite voids it, one use). License changes after approval are staged in `captains.license_changes` (encrypted) for the team.
  - Who may drive a trip = `App\Services\CaptainEligibility` (login + approved + active, license valid on the trip's Chicago day, guests, `AvailabilityService::captainBusyIntervals` = their trips ± Settings turnaround + days off). Never check a captain's free time with your own query.
  - Offers and a booking's captain fields change only through `App\Services\CaptainOfferService` (history line + audit each time). **Lock order: captain row → booking row → offers**, everywhere — it is what makes "the first to accept gets the trip" and "no captain on two overlapping trips" hold. A trip "needs a captain" = `Booking::scopeNeedsCaptain()` (`bookings.captain_source` is the price snapshot's; an owner-captained trip never does).
  - Captain screens read trips only through `App\Support\Captain\CaptainTrips` (the guest's full name, never phone / email / notes; a trip only while holding an open offer or being down for it, else 404). Emails and bell notes to captains carry the booking reference only (R6; `Notifications\Concerns\DescribesCaptainTrip`). The captain area is `x-captain.shell` (the owner dashboard's design + the bell); pages other than the dashboard and the bell sit behind `captain.approved`.
  - Trip extensions (8.5, §7.9): only through `App\Services\TripExtensionService` (options / hold / payment / expiry) and `ConfirmPaidExtension` (from `ConfirmPaidBooking` for `kind = extension`; only the provider's word). Lock order **captain row → boat row → booking**. A holding extension is busy time in `AvailabilityService::busyIntervals` / `captainBusyIntervals` — never offer the extra time from your own query. The price is `QuoteService::extension()` (the booking's snapshot).
  - The About page crew = `PublicCatalog::crew()` (approved + active + `is_public`, admin order; name / photo / license kind / years / short bio only). Apply links live in the footer, the sign-up page and a customer's account menus — never the header (the user's decision).
  - D29 (8.4): a complaint about **our** captain is not the owner's fault — the admin's complaint screen shows whose captain drove (`bookings.captain_source`) and can take a deduction from that trip's captain pay (`LedgerService::deductCaptain`).
  - Captain notifications (8.3): every change to a captain's trip tells them (`TripAssigned` + `.ics` from `TripCalendar::forCaptain`, `TripChanged`, `TripCancelledForCaptain` via `CaptainOfferService::bookingCancelled` after a cancellation, `TripOfferClosed`, `TripUnassigned`). Reminders and the team's unstaffed list come only from `App\Services\TripReminderService` (once each, under the booking row lock). Never tell a guest a captain will text them: captains never get the guest's phone.
  - Captain pay (8.4, D31): ledger account `captain` (the captain's login). The pay is fixed at assignment (`bookings.captain_pay_cents`) and written only when the trip runs (`LedgerService::recordCaptainTrip`, from `BookingService` on completed / no-show). Captains never request withdrawals and we never store their bank details: the team records bank payments and adjustments through `WithdrawalService::payCaptain` / `adjustCaptain` (sensitive, idempotent). Admin → Payouts lists owners only.
- **Communication (since 9.1–9.2, D32):**
  - Contact messages and replies change only through `App\Services\ContactService`; newsletter subscribers only through `App\Services\NewsletterService` (double opt-in; the same answer for every address; signed links open a page, the button posts). Admin → Inbox is `Admin\InboxController` (gate `manage-inbox`).
  - Public forms use `App\Http\Requests\Concerns\ChecksBots` (honeypot `website` + Turnstile) and `<x-turnstile>`. Turnstile (`App\Services\Turnstile`) is on only when both keys are in `.env`; the CSP allows Cloudflare only then. Visitor text in Markdown emails goes through `QuotesPlainText`.
  - Emails stay in the log (`MAIL_MAILER=log`) until production (the business mailbox, Phase 11) — the user's decision.
  - Emails use the branded published layout (`resources/views/vendor/mail`). Owners' and admins' bells are filled by `App\Listeners\MirrorEmailToBell` from the emails themselves (team alerts = emails to Settings → business email) — a new owner or team email needs nothing extra for the bell; captain notifications keep their own `database` channel. Don't also register the listener by hand (Laravel discovers it; registering it again doubles every entry).
- **Public catalog (since 3.5):** the public site reads `App\Services\PublicCatalog`, the database catalog in the Fluent shape the views and the booking JS use. It returns only published / shown records, never the Trash, and image paths for `asset()`.
  - Never look up an experience, boat or add-on by a fixed slug without handling "not there": the admin can hide or trash any of them.
  - It is cached (3.6) and cleared by the model events of the catalog models. A change made **without model events** (a query-builder `update()` / `delete()`, a pivot `sync()` / `attach()`) must call `PublicCatalog::flushAfterCommit()`, or the site shows stale data for up to a day.
  - Page tests seed it with `Tests\Concerns\SeedsPublicCatalog` (+ RefreshDatabase).
- **Phase 1 demo code** (delete when the real data arrives):
  - Demo data lives in `config/demo*.php`, read through `App\Support\Demo\*` (shaped like the future models, dates relative to "now"). Since 9.1 only page content uses it; `config/demo_admin.php` also feeds the sample captains (DemoFleetSeeder) and `config/demo_owner.php` the first owner-money settings (CatalogSeeder).
- **Admin navigation (Hotwire Turbo, since 10.B):** loaded only by the admin layout (`app.js` imports it when `#admin-sidebar` exists; `<meta name="turbo-root" content="/admin">`, no Turbo cache, Turbo's own progress bar off — its `<style>` would break the CSP after a page change). Pages change without reloading, so:
  - Code that listens on `document` / `window` must be set up **once** (delegated) — `initAdmin()` in `ui/admin.js`; work for each page goes in `initAdminPage()` or the page script, which runs again after every Turbo visit (`turbo:load` in `app.js`), together with the guarded binders (icons, tabs, accordions, select menus, date pickers, sticky panels). A page script with a document listener keeps a module flag (see `admin-boats.js`).
  - The sidebar is `data-turbo-permanent`: its items and group counts are refreshed from each new page, the new page's group opens and its scroll is kept (`ui/admin.js`).
  - Unsaved changes: `beforeunload` doesn't fire for a Turbo visit — register `addLeaveGuard(() => …)` (ui/admin.js) and check `form.isConnected` in `beforeunload`.
  - Admin forms keep working as before: they redirect after POST (Laravel does), so Turbo follows and draws the result.
- **Components with built-in classes take props, never a second conflicting class:** `x-button` → `size`/`variant`, `x-admin.pill` → `tone`, `x-admin.table` → `min`.
- **Files:**
  - Uploads go through `MediaService` (WebP re-encode, sizes, random names — PLAN §9). The DB stores **only the relative path**.
  - Upload URLs are root-relative (`/storage/…`, public disk `url`). Never build them from `APP_URL`: an image from another host is blocked by the CSP. Wrap them in `url()` only where an absolute URL is needed (emails, og:image).
  - FormRequests validate every file with `App\Rules\SafeUpload::image()` / `::document()`, never with bare `mimes:`.
  - Tests that run the seeders use `Storage::fake('public')` + `Tests\Concerns\FakesDesignImages` (tiny stand-ins; real WebP encoding of the design images takes ~45 s).
  - Private documents go on the `local` (private) disk and are served only through a controller that checks a Policy.
  - Design assets live in `public/images`, `public/video` and `public/favicon.svg`.

## Security standard — every form and JSON endpoint (summary of PLAN §8.2)

1. **Routes and requests:**
   - Endpoints live in `routes/web.php` (session + CSRF), never in a stateless `api.php`.
   - JS calls go only through `resources/js/lib/http.js`.
   - `GET` never changes data.
2. **Validation:**
   - A FormRequest with `authorize()` (Policy/Gate) and `rules()`.
   - Use `$request->validated()` only. Never `$request->all()`. Models have an explicit `$fillable`.
   - **Never accept from a request:** prices or totals, `role`, `status`, `owner_id`, `user_id`.
   - Strict rules: max length on every string, `Rule::enum`, scoped `exists`, integer ranges, `distinct` arrays with a `max` size.
3. **Output:**
   - API Resources whitelist the fields that go out.
   - Another user's record returns **404**.
   - No stack traces outside local.
4. **Rendering:**
   - JS renders with `textContent` or the auto-escaping `html` template from `resources/js/lib/dom.js`. Never assign untrusted data to `innerHTML`.
   - Blade uses `{{ }}`. Page data is embedded with `@js` / `Js::from`.
5. **Abuse protection:**
   - A named rate limiter on every endpoint.
   - An idempotency key + DB transaction for holds, payments, refunds and payouts.
   - Admin table sort and filter parameters are checked against a whitelist. Never put raw SQL together with user input.
6. **Sensitive admin actions:** password re-confirmation, a written reason and an audit-log entry.
   - In the admin, use `<x-admin.sensitive-form>` + a FormRequest extending `App\Http\Requests\Admin\SensitiveActionRequest`. The password is typed in the dialog and skipped within 3 hours of the last confirmation (the same window and session key as `password.confirm`).
   - Trash / Restore / Delete permanently: the model implements `App\Models\Contracts\Trashable` (SoftDeletes + blockers + own files), the controller calls `TrashService`, the page shows `<x-admin.lifecycle>`, and the routes use `RecordLifecycleRequest` with the `admin-sensitive` limiter. Delete permanently works only from the Trash.
   - Every admin create or edit writes the audit log with `AuditService::changes()` (only the fields that changed). Other admin writes use the `admin` limiter.
   - Admin lists read their query string through `App\Support\Admin\ListQuery`. Plain-text fields use `App\Rules\PlainText` (HTML is refused).
   - Admin lists (10.B.3): a record row is `<tr data-href="{{ url }}">` (the whole row opens it; keep the row's own link), and an empty list uses `<x-admin.empty-row>` (what is going on + the next step).
   - Admin detail pages (10.B.6): a record's page opens with `<x-admin.next-step>` (the one thing to do next, worked out read-only — e.g. `App\Support\Admin\BookingNextStep`); a list page can explain itself with `<x-admin.guide :steps>`; an empty section outside a table uses `<x-admin.empty-state>`. A form with typed text that isn't a record form gets `data-guard` (asks before leaving).
   - Admin forms (10.B.5): a field that shows on the website gets a length that fits there (a constant on its FormRequest, `maxlength` + `data-counter` on the field) and the form has `<x-admin.on-website>` saying where the record shows. A new public use of a field → update that box.
   - The website's promo bar is a promo code's `in_promo_bar` + `promo_bar_text` (Admin → Promo codes, one at a time), read through `App\Support\PromoBar` — never config.
   - Website content (10.C): business details (phone, email, hours, opening times, office, tagline, social links) are Settings → Business details, read with `site()` / `site('phone')` (`App\Support\SiteInfo`) — never `config('site.business…')`. Reviews, FAQs and the overall rating are Admin → Website (`reviews`, `faqs`, Settings `rating_*`), read through `PublicCatalog::reviews()` / `faqs('home'|'contact')` / `rating()`; a public section with nothing to show is left out. The Pricing page was removed (10.C.1): `/pricing` is a 301 to `/yachts`.
   - Page copy (10.C.3–10.C.4): the home page, the About page and the Experiences / Contact intros come from `App\Services\SiteContentService::get($page)` (DEFAULTS = the designed copy; saved fields only, cached, audit-logged), edited in Admin → Website → Home page / Pages; the home gallery is `gallery_photos` (Admin → Website → Gallery, `PublicCatalog::gallery()`). Never hard-code marketing copy back into a view: add the field to DEFAULTS, its limit to the page's FormRequest and the form. Headings use `*stars*` for the gold words (`SiteContentService::accent()`); content photos go through `SiteContentService::imageUrl()` (design `images/…` or an upload).
   - Legal pages (10.C.5): Terms / Privacy / Cancellation policy come only from `App\Services\LegalPageService` (append-only `legal_page_versions`, the newest is live; the designed draft = `resources/legal/*.md` until the first save), rendered by `App\Support\LegalMarkdown` (HTML escaped, safe links, no pictures). Details that live elsewhere go in as placeholders (`{email}`, `{phone}`, `{contact}`, `{policies}`…, `LegalPageService::TOKENS`) — never type them into the text. A link to a section uses the heading's anchor (`## Weather and safety {#weather}`).
   - Search & sharing (10.D): a public page's title and description come from Admin → Website → Search & sharing — the page passes `'seo' => key` to the layout (`App\Support\Seo::PAGES`; a new public page adds its key there and its two fields to `SiteContentService::DEFAULTS['seo']`). Pages whose words come from a record (a boat, a legal page) pass `title` / `description`; private pages pass `robots => noindex`. schema.org data goes through `App\Support\StructuredData` + `<x-json-ld>` (never a hand-written `<script>`); it only states what the page shows — no self-awarded star ratings. The share photo is a 1200 × 630 JPEG (`MediaService::storeShareImage`). A new public page also goes in the sitemap (`SeoController`).
   - Reports (10.E): Admin → Reports read through `App\Support\Admin\Reports` (money by the day it moved; trips by booking or trip date; periods only from `ReportPeriod`). A new report number is worked out there, grouped in PHP, never stored. Admin CSV downloads carry no guest phone / email and go through `App\Support\Csv` with `throttle:files`.
   - Admin sidebar (10.C.5): `layouts/admin.blade.php` — `$daily` (always shown) + `$groups` (`<details name="admin-nav">`, one open at a time; the page's own group open; a closed group sums its items' badges). A new admin screen goes into the group it belongs to with its `active` key; keep the daily list short.
   - A new admin record screen reuses the 3.4 building blocks:
     - the `$records()` route helper in `routes/web.php`;
     - a policy extending `ManagedRecordPolicy`;
     - `RecordWriter::save()` (fills, saves, logs the changes, handles the image column and relation syncs);
     - `PreparesSlug` (slugs, one-per-line lists);
     - `IconNames::PICKER` for icon choices;
     - `Money::toCents()` / `input()` for dollar fields.
   - Full-page sensitive forms (Settings, cancellation policies) put `<x-admin.confirm-fields>` at the bottom and use the default error bag.
   - Admin record forms:
     - Put the right-hand column in `<x-admin.form-aside>` (it follows the page on lg+).
     - Put Save / Cancel as `<x-admin.form-actions>` inside it, under the cards ("On the site") and before the lifecycle card. On desktop never use a bottom-of-screen bar (the user's decision).
     - Add `<x-admin.form-bar>` as the **last element of the form**: the phone / tablet Save bar. Below lg the sidebar buttons are hidden.
     - Error messages carry `data-field-error` (the x-form components already do), so `ui/admin.js` can jump to the first one after a failed save. `ui/admin.js` also asks before leaving a record form with unsaved edits.
   - Boat form:
     - One Save for everything: the Photos card is inside the boat form, and the chosen photos go up with Save changes / Add boat.
     - The Blocked times card is inside the boat form area too, above Save.
     - A per-photo or per-block action posts its own small form through `form="…"`, because forms can't be nested. Such controls never count toward the boat form's validation or its unsaved state.
     - The Listing checklist is live: a new checklist item needs a key in `BoatController::checklist()` **and** the same rule in `resources/js/pages/admin-boat-form.js` (`RULES`).
   - Boats (3.7): their selling points are `boats.highlights` lines, never shared "highlight" amenities. Feature lists come from `AmenityGroup::forms()`. Remember that an empty text input arrives as `null` (ConvertEmptyStringsToNull).
   - Never use photos found online for a real listing: only the owner's / client's own photos (copyright, and they must show the actual boat).
7. **Tests for every endpoint:** guest, wrong user (404), wrong role, invalid input (422), valid input, rate limit (429), duplicate request.

## Porting mockup classes from Tailwind v3 to v4

- The shared CSS layer in `resources/css/app.css` restores the v3 defaults: gray-200 borders, a pointer cursor on buttons and gray-400 placeholders.
- The `container` matches the mockup: centered, padding 1rem / 1.5rem (sm) / 2rem (lg), max width 1320px.
  - Because of this, the `2xl` breakpoint is **1320px** (not 1536px). The mockup never uses `2xl:`.
- **Checked in Phase 0** by compiling all 813 mockup classes with our v4 theme. Every class produces CSS, but two keep the same name and render at a different size:
  - `shadow-sm` (used 7×) → write **`shadow-xs`**. In v4, `shadow-sm` is v3's larger `shadow`.
  - `backdrop-blur-sm` (used 1×) → write **`backdrop-blur-xs`**. In v4, `-sm` is 8px instead of 4px.
- These look identical in v4, so keep them as they are: bare `shadow`, `rounded`, `backdrop-blur`, and `bg-gradient-to-*` (still supported, same as `bg-linear-to-*`).
- The mockup doesn't use these, but follow the v4 names when writing new code: `rounded-xs`, `blur-xs`, `outline-hidden`, `ring-3` (a bare `ring` is 1px in v4).
- **Never put two conflicting utilities on one element** (e.g. `inline-flex` + `hidden`, `px-6` + `px-7`).
  - v4 orders utilities differently from v3, so a different class wins.
  - For `<x-button>`, change the size with the `size` prop. Pass responsive display classes (`hidden sm:inline-flex`); the component then drops its own `inline-flex`.
- Line heights are restored to v3's fixed rem values in `@theme`, so `text-[11px]` inside a `text-sm` parent keeps the mockup's spacing. Found in the Phase 1.1 QA: the promo bar was 4px shorter.
- **Responsive font sizes and line height (v3 behaviour).** In v3, a responsive size such as `md:text-5xl` also reset the line height, overriding `leading-tight`. To render like the mockup, write the v3 result explicitly:
  - `leading-tight md:text-5xl md:leading-none` for 5xl and up.
  - `text-base leading-relaxed sm:text-lg sm:leading-7` for text-lg.
  - `<x-section-heading>` already does this. Use `:tight="false"` for mockup headings that had no `leading-tight`.
- **Mockup buttons built from `CYB.cls.*` plus extra `px-`/`py-` classes:** the winner depended on the CDN's class order. Measure the rendered padding in the mockup and use the matching `<x-button size>`:
  - md = px-6 py-3
  - lg = px-7 py-3.5
  - xl = px-8 py-4
  - block = full width, px-6 py-4
- **Sticky side panels and scrollbars (user, 2026-11-26):**
  - A sticky panel that can be taller than the screen gets `data-sticky-panel` (`resources/js/ui/sticky-panels.js` fits it to the screen; it scrolls on its own) plus `lg:overflow-y-auto` and a CSS `max-h-[calc(100dvh-…)]` fallback. A decorative block uses `data-sticky-panel="release"`.
  - No visible inner scrollbars: every inner scroller gets `no-scrollbar`. The page's own scrollbar stays.
- **Scroll containers:** an `overflow-x-auto` wrapper that holds `sr-only` or absolutely positioned elements must also be `relative`. Otherwise those elements escape the clip and widen the whole page on mobile. Found in the 1.2 QA: the fleet page became 671px wide at 390.
- **Fonts:** the Google provider (variable fonts) gives the same glyph widths as the mockup. Bunny's static files wrapped text differently.
- **Prices on marketing pages** (estimates, examples) show whole dollars (`money($c, 'never')`, `formatCents(c, {cents: 'never'})`). Checkout and receipts show exact cents.
- After porting a page, run the parity QA:
  - Compare section heights of the mockup and the Laravel page at 390 / 768 / 1280 / 1440 px.
  - Run an element-level diff for any mismatch.
  - In Git Bash, set `MSYS_NO_PATHCONV=1` before passing `/paths` to Node scripts. Otherwise `/about` becomes `C:/Program Files/Git/about`, and the "app" measurement silently measures the previous page.

## Commands (Windows, Git Bash or PowerShell)

| Command | Use |
|---|---|
| `php artisan test` | PHP tests |
| `npm run test:js` | JS unit tests (Node built-in runner, `tests/js`) |
| `vendor/bin/pint` | Code style (`--test` to check only) |
| `npm run build` / `npm run dev` | Vite build / dev server |
| `php artisan serve` | Local app at http://localhost:8000 (XAMPP MySQL must be running) |
| `php artisan optimize:clear` | Clear cached config/routes/views. **Never run `php artisan optimize` locally** (production only): with a cached config, `.env` changes are ignored, and tests can't switch to their in-memory SQLite database. |

## QA gate (definition of done, PLAN §15)

A step is done only when **all** of these are true:

1. Its tests pass.
2. Pint is clean.
3. There are no console errors or CSP violations, and no horizontal overflow at 390 / 768 / 1280 / 1440 px.
4. Every new form and endpoint passes the security standard above.
5. Migrations roll back.
6. The manual checklist has been run.
7. Results are reported to the user, and the user approves.

===

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.5. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== phpunit/core rules ===

# PHPUnit

- This project uses PHPUnit. Create tests with `php artisan make:test --phpunit {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/phpunit` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

</laravel-boost-guidelines>
