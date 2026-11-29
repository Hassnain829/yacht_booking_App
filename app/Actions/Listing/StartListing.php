<?php

namespace App\Actions\Listing;

use App\Enums\BoatOwnership;
use App\Enums\BoatStatus;
use App\Models\Boat;
use App\Models\Harbor;
use App\Models\OwnerProfile;
use App\Models\User;
use App\Services\AuditService;
use App\Services\UserAccountService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Get started" (PLAN 6.1): a customer becomes an owner (role + owner profile), and their boat is created as an owner
 * **draft** with the start page's answers — the wizard fills in the rest. The draft isn't on the site (only
 * published boats are). An owner may keep a few unfinished drafts at once (`listing.max_drafts`).
 */
class StartListing
{
    public function __construct(private UserAccountService $accounts, private AuditService $audit) {}

    /**
     * @param  array{harbor: ?string, year: int, make: string, model: string, length_ft: int}  $answers
     *
     * @throws ValidationException when the owner already has too many unfinished drafts
     */
    public function handle(User $user, array $answers): Boat
    {
        return DB::transaction(function () use ($user, $answers) {
            $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $drafts = Boat::query()->where('owner_id', $user->getKey())->where('status', BoatStatus::Draft)->count();
            if ($drafts >= (int) config('listing.max_drafts', 5)) {
                throw ValidationException::withMessages(['harbor' => 'You already have '.$drafts.' unfinished listings. Finish or delete one in My boats first.']);
            }

            $this->accounts->makeOwner($user);
            if (! OwnerProfile::query()->where('user_id', $user->getKey())->exists()) {
                (new OwnerProfile)->forceFill(['user_id' => $user->getKey()])->save();
            }

            $harbor = $answers['harbor'] ? Harbor::query()->where('slug', $answers['harbor'])->first() : null;
            $boat = new Boat;
            $boat->fill([
                'title' => mb_substr(trim("{$answers['year']} {$answers['make']} {$answers['model']}"), 0, 120),
                'year' => $answers['year'],
                'make' => $answers['make'],
                'model' => $answers['model'],
                'length_ft' => $answers['length_ft'],
                'harbor_id' => $harbor?->getKey(),
                'marina_name' => $harbor?->name,
                'city' => 'Chicago',
                'state' => 'IL',
                'country' => 'US',
                'wizard_step' => 'intro',
            ]);
            $boat->forceFill([
                'slug' => 'draft-'.strtolower((string) str()->ulid()),
                'ownership' => BoatOwnership::Owner,
                'owner_id' => $user->getKey(),
                'status' => BoatStatus::Draft,
                'captain_source' => 'platform',
                'renter_operated_allowed' => false, // every trip is captained (D24)
            ])->save();
            $this->audit->record('boat.listing_started', $boat, [], ['title' => $boat->title], actor: $user);

            return $boat;
        });
    }
}
