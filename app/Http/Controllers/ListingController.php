<?php

namespace App\Http\Controllers;

use App\Actions\Listing\StartListing;
use App\Enums\AmenityGroup;
use App\Enums\BoatStatus;
use App\Http\Requests\Listing\AdvanceRequest;
use App\Http\Requests\Listing\AvailabilityRequest;
use App\Http\Requests\Listing\CancellationRequest;
use App\Http\Requests\Listing\CertificateRequest;
use App\Http\Requests\Listing\DeleteDraftRequest;
use App\Http\Requests\Listing\FeaturesRequest;
use App\Http\Requests\Listing\InsuranceBoatRequest;
use App\Http\Requests\Listing\InsuranceOwnerRequest;
use App\Http\Requests\Listing\InsuranceTypeRequest;
use App\Http\Requests\Listing\LocationRequest;
use App\Http\Requests\Listing\MultiRequest;
use App\Http\Requests\Listing\OperatorsRequest;
use App\Http\Requests\Listing\PhotoCoverRequest;
use App\Http\Requests\Listing\PhotoRemoveRequest;
use App\Http\Requests\Listing\PhotosRequest;
use App\Http\Requests\Listing\PolicyRequest;
use App\Http\Requests\Listing\PricingRequest;
use App\Http\Requests\Listing\ProgressRequest;
use App\Http\Requests\Listing\RulesRequest;
use App\Http\Requests\Listing\SpecsRequest;
use App\Http\Requests\Listing\StartListingRequest;
use App\Http\Requests\Listing\SubmitListingRequest;
use App\Http\Requests\Listing\TitleRequest;
use App\Http\Resources\Listing\ListingResource;
use App\Models\Amenity;
use App\Models\Boat;
use App\Models\CancellationPolicy;
use App\Models\Harbor;
use App\Models\Media;
use App\Services\ListingReviewService;
use App\Services\ListingWizard;
use App\Services\SettingsService;
use App\Support\Listing\ListingState;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * "List your boat" (PLAN 6.1 / 6.2, like Boatsetter):
 *
 *  - `start`: the public start page — where the boat is, year, make, model, length and a rule-based earnings
 *    estimate; guests log in or create an account there (like checkout);
 *  - `store`: "Get started" — StartListing makes the user an owner and creates the boat as an owner draft;
 *  - `edit`: the wizard (resources/js/pages/list-boat.js) on that draft — the owner's own only (else 404);
 *  - one JSON PATCH per step (a FormRequest each), the photo and certificate uploads, through ListingWizard;
 *  - `submit` (6.3): the whole listing is checked again on the server, then it waits for the admin's review (6.4).
 */
class ListingController extends Controller
{
    public function start(Request $request, SettingsService $settings): View
    {
        $user = $request->user();
        if ($user === null || ! $user->hasVerifiedEmail()) {
            $request->session()->put('url.intended', $request->fullUrl()); // back here after logging in, signing up or confirming the email
        }

        return view('listings.start', [
            'harbors' => Harbor::query()->forListings()->get(['slug', 'name', 'area']),
            'makes' => config('listing.makes'),
            'drafts' => $user ? Boat::query()->where('owner_id', $user->getKey())->where('status', BoatStatus::Draft)->latest('updated_at')->get(['ulid', 'title', 'updated_at']) : collect(),
            'canList' => $user?->can('list-boats') ?? true,
            'startData' => [
                'estimate' => config('listing.estimate'),
                'commissionBp' => (int) $settings->get('commission_bp', 2000),
                'year' => (int) now()->year,
            ],
        ]);
    }

    public function store(StartListingRequest $request, StartListing $start): RedirectResponse
    {
        $boat = $start->handle($request->user(), $request->boat());

        return redirect()->route('listing.edit', $boat);
    }

    public function edit(Request $request, Boat $boat, SettingsService $settings): View|RedirectResponse
    {
        Gate::authorize('ownListing', $boat);
        if (! Gate::allows('editListing', $boat)) {
            return redirect()->route('owner.boats.index')->with('status', 'This listing is with our team. You can change it again if they ask for changes.');
        }
        $step = $request->query('step');
        $state = ListingState::for($boat);
        $owner = $request->user();
        $amenityOptions = fn (AmenityGroup $group) => Amenity::query()->where('group', $group)->orderBy('sort')->orderBy('name')->get(['ulid', 'name'])->map(fn (Amenity $a) => [$a->ulid, $a->name])->all();

        return view('listings.create', [
            'wizard' => [
                'options' => [
                    ...config('listing'),
                    'features' => $amenityOptions(AmenityGroup::Feature),
                    'extras' => $amenityOptions(AmenityGroup::Extra),
                    'navigation' => $amenityOptions(AmenityGroup::Navigation),
                    'harbors' => Harbor::query()->forListings()->get(['slug', 'name', 'area'])->map(fn (Harbor $h) => [$h->slug, $h->listingLabel()])->all(),
                    'cancellation' => CancellationPolicy::query()->where('is_active', true)->orderBy('sort')->get()->map(fn (CancellationPolicy $p) => ['id' => $p->slug, 'name' => $p->name, 'badge' => $p->badge, 'points' => $p->points ?? []])->all(),
                ],
                'steps' => ListingWizard::STEPS,
                'commissionBp' => (int) $settings->get('commission_bp', 2000),
                'listing' => $state,
                'owner' => ['first_name' => $owner->first_name, 'last_name' => $owner->last_name, 'email' => $owner->email, 'phone' => $owner->phone ?? ''],
                'step' => is_string($step) && in_array($step, ListingWizard::STEPS, true) ? $step : null,
                'urls' => [
                    'home' => route('home'),
                    'boats' => route('owner.boats.index'),
                    'dashboard' => route('owner.dashboard'),
                    'policies' => route('legal.cancellation'),
                    'progress' => route('listing.progress', $boat),
                    'insuranceType' => route('listing.insurance-type', $boat),
                    'location' => route('listing.location', $boat),
                    'title' => route('listing.title', $boat),
                    'cancellation' => route('listing.cancellation', $boat),
                    'rules' => route('listing.rules', $boat),
                    'features' => route('listing.features', $boat),
                    'specs' => route('listing.specs', $boat),
                    'photos' => route('listing.photos.store', $boat),
                    'availability' => route('listing.availability', $boat),
                    'advance' => route('listing.advance', $boat),
                    'multi' => route('listing.multi', $boat),
                    'operators' => route('listing.operators', $boat),
                    'pricing' => route('listing.pricing', $boat),
                    'insuranceOwner' => route('listing.insurance-owner', $boat),
                    'insuranceBoat' => route('listing.insurance-boat', $boat),
                    'policy' => route('listing.policy', $boat),
                    'certificate' => route('listing.certificate', $boat),
                    'submit' => route('listing.submit', $boat),
                    'standards' => route('legal.terms'),
                ],
                'images' => ['panel' => asset('images/site/list-boat-panel.webp'), 'hero' => asset('images/hero-poster.jpg')],
            ],
        ]);
    }

    public function progress(ProgressRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->reached($boat, $request->nextStep());

        return new ListingResource($boat);
    }

    public function insuranceType(InsuranceTypeRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->insuranceType($boat, (string) $request->validated('insurance_type'));

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function location(LocationRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->location($boat, $request->location());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function title(TitleRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->title($boat, $request->title(), $request->description());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function cancellation(CancellationRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->cancellation($boat, (string) $request->validated('cancellation'));

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function rules(RulesRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->rules($boat, $request->allowed());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function features(FeaturesRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->features($boat, $request->amenities());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function specs(SpecsRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->specs($boat, $request->specs());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function availability(AvailabilityRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->availability($boat, $request->mode(), $request->days());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function advance(AdvanceRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->advance($boat, $request->notice());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function multi(MultiRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->multi($boat, $request->allow(), $request->buffer());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function operators(OperatorsRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->operators($boat, $request->captain(), $request->fishing(), $request->durations(), $request->fuel());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function pricing(PricingRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->pricing($boat, $request->hourlyCents(), $request->minHours(), $request->weekendMarkupBp(), $request->cleaningCents(), $request->fixedCents());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function insuranceOwner(InsuranceOwnerRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->insuranceOwner($boat, $request->answers());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function insuranceBoat(InsuranceBoatRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->insuranceBoat($boat, $request->valueCents(), $request->answers());

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function policy(PolicyRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->policy($boat, $request->carrier(), $request->policyNumber(), $request->expiresOn(), $request->liability(), true);

        return $this->saved($request->nextStep(), $boat, $wizard);
    }

    public function certificate(CertificateRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->certificate($boat, $request->file('certificate'), $request->user());

        return new ListingResource($boat);
    }

    /** "Submit": checked again from the database; 422 names the steps still missing (`steps.{id}`). */
    public function submit(SubmitListingRequest $request, Boat $boat, ListingReviewService $review): JsonResponse
    {
        $boat = $review->submit($boat, $request->user(), $request->phone());

        return response()->json(['data' => ['status' => $boat->status->value, 'changes_in_review' => $boat->changes_submitted_at !== null, 'boats' => route('owner.boats.index')]]);
    }

    public function storePhotos(PhotosRequest $request, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->addPhotos($boat, $request->file('photos'), $request->user());

        return new ListingResource($boat);
    }

    public function coverPhoto(PhotoCoverRequest $request, Boat $boat, string $photo, ListingWizard $wizard): ListingResource
    {
        $wizard->makeCover($boat, $this->photo($boat, $photo), $request->user());

        return new ListingResource($boat);
    }

    public function removePhoto(PhotoRemoveRequest $request, Boat $boat, string $photo, ListingWizard $wizard): ListingResource
    {
        $wizard->removePhoto($boat, $this->photo($boat, $photo), $request->user());

        return new ListingResource($boat);
    }

    public function destroy(DeleteDraftRequest $request, Boat $boat, ListingWizard $wizard): RedirectResponse
    {
        $wizard->deleteDraft($boat, $request->user());

        return redirect()->route('owner.boats.index')->with('status', 'The draft was deleted.');
    }

    private function saved(?string $step, Boat $boat, ListingWizard $wizard): ListingResource
    {
        $wizard->reached($boat, $step);

        return new ListingResource($boat);
    }

    /** One of this boat's photos, on the site or waiting for the team (another boat's photo → 404). */
    private function photo(Boat $boat, string $uuid): Media
    {
        return $boat->photos()->where('uuid', $uuid)->first() ?? $boat->pendingPhotos()->where('uuid', $uuid)->firstOrFail();
    }
}
