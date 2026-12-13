<?php

namespace App\Http\Controllers;

use App\Http\Requests\CaptainInviteRequest;
use App\Models\Captain;
use App\Models\User;
use App\Services\CaptainAccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * A captain's invite (`/captain/invite/{captain}?v=…&signature=…`, PLAN §7.8, 8.1): the signed link (7 days) from the
 * team's email. A newer invite or a used one makes it invalid (404). The captain sets a password — or, if an account
 * already uses the invited email, logs in with it and accepts.
 */
class CaptainInviteController extends Controller
{
    public function show(Request $request, Captain $captain, CaptainAccountService $accounts): View
    {
        $version = (int) $request->query('v');
        abort_unless($accounts->inviteIsCurrent($captain, $version), 404);

        $user = $request->user();
        $existing = $user === null && User::withTrashed()->where('email', Str::lower($captain->email))->exists();
        if ($existing) {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return view('captains.invite', [
            'captain' => $captain,
            'user' => $user,
            'existing' => $existing,
            'wrongAccount' => $user !== null && (Str::lower($user->email) !== Str::lower($captain->email) || ! $user->isCustomer()),
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(CaptainInviteRequest $request, Captain $captain, CaptainAccountService $accounts): RedirectResponse
    {
        $version = (int) $request->query('v');
        abort_unless($accounts->inviteIsCurrent($captain, $version), 404);

        $user = $accounts->acceptInvite($captain, $version, $request->user(), $request->validated());
        if ($request->user() === null) {
            Auth::login($user);
        }
        $request->session()->regenerate();

        return redirect()->route('captain.dashboard')->with('status', 'Welcome aboard! Your captain account is ready. Mark the days you can\'t work in Availability.');
    }
}
