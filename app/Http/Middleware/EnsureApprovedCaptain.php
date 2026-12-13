<?php

namespace App\Http\Middleware;

use App\Models\Captain;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `captain.approved` (PLAN §4.4–4.5, 8.1): offers, trips, days off and the profile need an approved captain profile
 * (not in the Trash). Until then the captain sees only their application on the dashboard. The profile is put on
 * the request (`captain` attribute) for the controllers.
 */
class EnsureApprovedCaptain
{
    public function handle(Request $request, Closure $next): Response
    {
        $captain = $request->user()?->captain;
        if (! $captain instanceof Captain || $captain->trashed() || ! $captain->isApproved()) {
            if ($request->expectsJson()) {
                abort(404);
            }

            return redirect()->route('captain.dashboard');
        }
        $request->attributes->set('captain', $captain);

        return $next($request);
    }
}
