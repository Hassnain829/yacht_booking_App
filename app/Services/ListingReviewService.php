<?php

namespace App\Services;

use App\Enums\BoatStatus;
use App\Models\Boat;
use App\Models\Experience;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Notifications\ListingApproved;
use App\Notifications\ListingChangesApproved;
use App\Notifications\ListingChangesDeclined;
use App\Notifications\ListingChangesRequested;
use App\Notifications\ListingChangesSubmitted;
use App\Notifications\ListingRejected;
use App\Notifications\ListingSubmitted;
use App\Notifications\NewListingSubmitted;
use App\Support\Listing\ListingChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * An owner listing's review (PLAN 6.3 / 6.4, §7.7) — the only way its status changes, each change in the audit log:
 *
 *   draft / changes_requested ──submit (owner)──▶ pending_review ──approve──▶ published
 *                                                        │ ├──request changes──▶ changes_requested
 *                                                        │ └──reject──▶ rejected
 *
 * Submitting checks the whole listing again from the database (ListingChecklist), whatever the browser said, and the
 * wizard must have been walked in order (wizard_step = review). Approving checks it once more (insurance may have
 * expired since) and the admin confirms the price, captain rate, commission, experiences and the address (slug).
 *
 * A live boat (6.6): the owner's price / specs / location / insurance edits wait in `pending_changes`
 * (ListingWizard::GATED); submitting sends them to the team (changes_submitted_at), who approve (applied) or decline
 * them. The owner pauses / unpauses their own live boat here too (published ⇄ paused).
 */
class ListingReviewService
{
    /** Set on a boat when the nightly insurance check turns its bookings off (InsuranceCheck). */
    public const INSURANCE_EXPIRED = 'Insurance expired: waiting for the owner\'s new policy.';

    public function __construct(private AuditService $audit, private SettingsService $settings, private ListingWizard $wizard) {}

    /** @throws ValidationException when something is missing (keyed `steps.{step}`, so the wizard can open it) */
    public function submit(Boat $boat, User $owner, string $phone): Boat
    {
        if (ListingWizard::isLive($boat)) {
            return $this->submitChanges($boat, $owner, $phone);
        }
        $boat = DB::transaction(function () use ($boat, $owner, $phone) {
            $boat = $this->locked($boat, [BoatStatus::Draft, BoatStatus::ChangesRequested], 'This listing was already sent to our team.');
            if ($owner->phone !== $phone) {
                $owner->forceFill(['phone' => $phone])->save(); // the number we reach them on about this listing
                $boat->setRelation('owner', $owner);
            }
            if ($boat->wizard_step !== 'review') {
                $next = ListingChecklist::nextStep($boat) ?? 'intro';
                throw ValidationException::withMessages(["steps.{$next}" => 'Please finish this step first.']);
            }
            $problems = ListingChecklist::problems($boat);
            if ($problems !== []) {
                throw ValidationException::withMessages(collect($problems)->mapWithKeys(fn (array $item) => ["steps.{$item['step']}" => "{$item['label']}: {$item['detail']}."])->all());
            }

            return $this->move($boat, BoatStatus::PendingReview, 'listing.submitted', $owner, null, ['submitted_at' => now()]);
        });

        DB::afterCommit(function () use ($boat, $owner) {
            $owner->notify(new ListingSubmitted($boat));
            $this->notifyBusiness(new NewListingSubmitted($boat));
        });

        return $boat;
    }

    /**
     * Approve & publish (6.4).
     *
     * @param  array{hourly_rate_cents: int, captain_rate_cents: int, commission_bp: ?int, slug: string, experiences: list<int>}  $confirmed
     */
    public function approve(Boat $boat, User $admin, array $confirmed, string $reason): Boat
    {
        $boat = DB::transaction(function () use ($boat, $admin, $confirmed, $reason) {
            $boat = $this->locked($boat, [BoatStatus::PendingReview], 'Only a listing waiting for review can be approved.', 'sensitive');
            $problems = array_values(array_filter(ListingChecklist::problems($boat), fn (array $item) => $item['step'] !== 'review'));
            if ($problems !== []) {
                throw ValidationException::withMessages(['action' => array_map(fn (array $item) => "{$item['label']}: {$item['detail']}.", $problems)])->errorBag('sensitive');
            }

            $before = $boat->only(['slug', 'hourly_rate_cents', 'captain_rate_cents']);
            $boat->forceFill([
                'slug' => $confirmed['slug'],
                'hourly_rate_cents' => $confirmed['hourly_rate_cents'],
                'captain_rate_cents' => $confirmed['captain_rate_cents'],
                'booking_enabled' => true,
                'unavailable_reason' => null,
            ]);
            $profile = OwnerProfile::query()->where('user_id', $boat->owner_id)->lockForUpdate()->first() ?? (new OwnerProfile)->forceFill(['user_id' => $boat->owner_id]);
            $commissionBefore = $profile->commission_bp;
            $profile->forceFill(['commission_bp' => $confirmed['commission_bp']])->save();
            $boat->experiences()->sync(collect($confirmed['experiences'])->mapWithKeys(fn (int $id) => [$id => ['is_active' => true]])->all());
            $boat->insurance?->forceFill(['status' => 'verified'])->save();

            $boat = $this->move($boat, BoatStatus::Published, 'listing.approved', $admin, $reason, [
                'reviewed_at' => now(),
                'review_notes' => null,
                'published_at' => $boat->published_at ?? now(),
            ], $before + ['commission_bp' => $commissionBefore], $boat->only(['slug', 'hourly_rate_cents', 'captain_rate_cents']) + [
                'commission_bp' => $confirmed['commission_bp'],
                'experiences' => Experience::query()->whereKey($confirmed['experiences'])->pluck('slug')->all(),
            ]);
            PublicCatalog::flushAfterCommit(); // the experiences pivot fires no model events

            return $boat;
        });

        DB::afterCommit(fn () => $boat->owner?->notify(new ListingApproved($boat)));

        return $boat;
    }

    /** Back to the owner with a note (shown on My boats and emailed); they edit and submit again. */
    public function requestChanges(Boat $boat, User $admin, string $note, string $reason): Boat
    {
        $boat = DB::transaction(function () use ($boat, $admin, $note, $reason) {
            $boat = $this->locked($boat, [BoatStatus::PendingReview], 'Only a listing waiting for review can be sent back.', 'sensitive');

            return $this->move($boat, BoatStatus::ChangesRequested, 'listing.changes_requested', $admin, $reason, ['reviewed_at' => now(), 'review_notes' => $note]);
        });

        DB::afterCommit(fn () => $boat->owner?->notify(new ListingChangesRequested($boat, $note)));

        return $boat;
    }

    /** Not listed (the owner is told why). The boat stays in the records; it never reaches the site. */
    public function reject(Boat $boat, User $admin, string $note, string $reason): Boat
    {
        $boat = DB::transaction(function () use ($boat, $admin, $note, $reason) {
            $boat = $this->locked($boat, [BoatStatus::PendingReview], 'Only a listing waiting for review can be rejected.', 'sensitive');

            return $this->move($boat, BoatStatus::Rejected, 'listing.rejected', $admin, $reason, ['reviewed_at' => now(), 'review_notes' => $note]);
        });

        DB::afterCommit(fn () => $boat->owner?->notify(new ListingRejected($boat, $note)));

        return $boat;
    }

    /**
     * A live boat's edits: those that need the team (pending_changes) go to them; the rest are live already.
     */
    public function submitChanges(Boat $boat, User $owner, ?string $phone = null): Boat
    {
        $boat = DB::transaction(function () use ($boat, $owner, $phone) {
            $boat = $this->locked($boat, ListingWizard::LIVE, 'This boat can\'t be changed right now.');
            if ($phone !== null && $owner->phone !== $phone) {
                $owner->forceFill(['phone' => $phone])->save();
            }
            if (empty($boat->pending_changes)) {
                return $boat;
            }
            $boat->forceFill(['changes_submitted_at' => now()])->save();
            $this->audit->record('listing.changes_submitted', $boat, [], ['steps' => array_keys($boat->pending_changes)], null, $owner);

            return $boat;
        });
        if ($boat->changes_submitted_at !== null && $boat->wasChanged('changes_submitted_at')) {
            DB::afterCommit(fn () => $this->notifyBusiness(new ListingChangesSubmitted($boat)));
        }

        return $boat;
    }

    /** The team approves a live boat's waiting edits: they are applied, and a renewed policy turns bookings back on. */
    public function approveChanges(Boat $boat, User $admin, string $reason): Boat
    {
        $boat = DB::transaction(function () use ($boat, $admin, $reason) {
            $boat = $this->locked($boat, ListingWizard::LIVE, 'This boat can\'t be changed right now.', 'sensitive');
            if (empty($boat->pending_changes)) {
                throw ValidationException::withMessages(['action' => 'There are no changes waiting for review.'])->errorBag('sensitive');
            }
            $steps = $this->wizard->applyStaged($boat);
            $boat->refresh();
            if (array_intersect($steps, ['policy', 'certificate', 'insuranceType']) !== [] && $boat->insurance !== null) {
                $boat->insurance->forceFill(['status' => 'verified', 'reminded_at' => null])->save();
                if (! $boat->booking_enabled && $boat->unavailable_reason === self::INSURANCE_EXPIRED && $boat->insurance->expires_on?->isFuture()) {
                    $boat->forceFill(['booking_enabled' => true, 'unavailable_reason' => null])->save();
                }
            }
            $this->audit->record('listing.changes_approved', $boat, [], ['steps' => $steps], $reason, $admin);
            PublicCatalog::flushAfterCommit();

            return $boat;
        });
        DB::afterCommit(fn () => $boat->owner?->notify(new ListingChangesApproved($boat)));

        return $boat;
    }

    /** The team declines a live boat's waiting edits (the owner is told why); the boat stays as it was. */
    public function declineChanges(Boat $boat, User $admin, string $note, string $reason): Boat
    {
        $boat = DB::transaction(function () use ($boat, $admin, $reason) {
            $boat = $this->locked($boat, ListingWizard::LIVE, 'This boat can\'t be changed right now.', 'sensitive');
            if (empty($boat->pending_changes)) {
                throw ValidationException::withMessages(['action' => 'There are no changes waiting for review.'])->errorBag('sensitive');
            }
            $steps = array_keys($boat->pending_changes);
            $this->wizard->discardStaged($boat);
            $this->audit->record('listing.changes_declined', $boat, ['steps' => $steps], [], $reason, $admin);

            return $boat;
        });
        DB::afterCommit(fn () => $boat->owner?->notify(new ListingChangesDeclined($boat, $note)));

        return $boat;
    }

    /** The owner takes their live boat off the site for a while (paused), or puts it back (published). */
    public function setPaused(Boat $boat, User $owner, bool $paused): Boat
    {
        return DB::transaction(function () use ($boat, $owner, $paused) {
            $boat = $this->locked($boat, [$paused ? BoatStatus::Published : BoatStatus::Paused], $paused ? 'Only a boat on the site can be paused.' : 'Only a paused boat can go back on the site.');

            return $this->move($boat, $paused ? BoatStatus::Paused : BoatStatus::Published, $paused ? 'listing.paused' : 'listing.unpaused', $owner, null);
        });
    }

    /**
     * The boat again, row-locked (two admins or a double click can't both act), if it is one of `$from`.
     *
     * @param  list<BoatStatus>  $from
     */
    private function locked(Boat $boat, array $from, string $message, string $errorBag = 'default'): Boat
    {
        $fresh = Boat::query()->whereKey($boat->getKey())->lockForUpdate()->firstOrFail();
        if ($fresh->isHouse() || ! in_array($fresh->status, $from, true)) {
            throw ValidationException::withMessages(['action' => $message])->errorBag($errorBag);
        }

        return $fresh;
    }

    /**
     * @param  array<string, mixed>  $fields  the timestamps / notes that go with the move
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private function move(Boat $boat, BoatStatus $to, string $event, User $actor, ?string $reason, array $fields = [], array $before = [], array $after = []): Boat
    {
        $from = $boat->status;
        $boat->forceFill(['status' => $to] + $fields)->save();
        $this->audit->record($event, $boat, ['status' => $from->value] + $before, ['status' => $to->value] + $after, $reason, $actor);

        return $boat;
    }

    private function notifyBusiness(NewListingSubmitted|ListingChangesSubmitted $notification): void
    {
        $business = (string) ($this->settings->all()['business_email'] ?? '');
        if ($business !== '') {
            Notification::route('mail', $business)->notify($notification);
        }
    }
}
