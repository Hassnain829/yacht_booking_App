<?php

namespace App\Http\Controllers\Captain;

use App\Enums\LicenseType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Captain\LicenseRequest;
use App\Http\Requests\Captain\ProfileRequest;
use App\Services\CaptainAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The captain's profile (`/captain/profile`, PLAN §7.8, 8.1): bio, phone, languages and photo apply at once; license
 * changes go to the team for review. The full license number is never shown again.
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('captain.profile', [
            'captain' => $request->attributes->get('captain')->load('documents'),
            'licenseTypes' => collect(LicenseType::cases())->mapWithKeys(fn (LicenseType $type) => [$type->value => $type->label()])->all(),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function update(ProfileRequest $request, CaptainAccountService $accounts): RedirectResponse
    {
        $accounts->updateProfile($request->attributes->get('captain'), $request->profile(), $request->user(), $request->file('photo'), $request->boolean('remove_photo'));

        return redirect()->route('captain.profile')->with('status', 'Profile saved.');
    }

    public function license(LicenseRequest $request, CaptainAccountService $accounts): RedirectResponse
    {
        $staged = $accounts->submitLicense($request->attributes->get('captain'), $request->license(), $request->user(), $request->file('license_document'));

        return redirect()->to(route('captain.profile').'#license')->with('status', $staged
            ? 'Sent to our team. Your new license details apply once they are checked.'
            : 'License details saved.');
    }
}
