<?php

namespace App\Http\Controllers;

use App\Enums\LicenseType;
use App\Http\Requests\CaptainApplicationRequest;
use App\Services\CaptainAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Captain applications (`/captains/apply`, PLAN §4.1, §7.8, 8.1). The page is public: a guest signs up or logs in
 * first (and verifies the email), then a customer fills the form. Owners and admins can't (one role per account).
 */
class CaptainApplicationController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user?->isCaptain()) {
            return redirect()->route('captain.dashboard');
        }
        // Back here after signing up / logging in, and after the email link (Fortify's verify response uses the
        // intended URL), so "Apply to drive with us" on the sign-up page ends on this form.
        if ($user === null || ($user->can('apply-as-captain') && ! $user->hasVerifiedEmail())) {
            $request->session()->put('url.intended', route('captains.apply'));
        }

        return view('captains.apply', [
            'user' => $user,
            'canApply' => $user?->can('apply-as-captain') === true,
            'licenseTypes' => collect(LicenseType::cases())->mapWithKeys(fn (LicenseType $type) => [$type->value => $type->label()])->all(),
        ]);
    }

    public function store(CaptainApplicationRequest $request, CaptainAccountService $accounts): RedirectResponse
    {
        $accounts->apply($request->user(), $request->profile() + $request->license(), $request->file('license_document'), $request->file('photo'));
        $request->session()->regenerate(); // the role changed (PLAN §8.1)

        return redirect()->route('captain.dashboard')->with('status', 'Thanks! Your application was sent. We will email you once our team has checked your license.');
    }
}
