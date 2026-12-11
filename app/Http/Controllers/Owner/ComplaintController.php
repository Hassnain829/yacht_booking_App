<?php

namespace App\Http\Controllers\Owner;

use App\Enums\ComplaintStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\RespondComplaintRequest;
use App\Http\Resources\Owner\ComplaintResponseResource;
use App\Models\BookingComplaint;
use App\Services\ComplaintService;
use App\Services\LedgerService;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Guests' reports about the owner's trips (PLAN §7.6, 7.4): open ones first, each with the guest's words and photos,
 * the earnings on hold and the team's decision. The owner answers once (BookingComplaintPolicy: their own reports,
 * else 404). The guest is shown as "First L." — never their phone or email (D24).
 */
class ComplaintController extends Controller
{
    public function index(Request $request, LedgerService $ledger, SettingsService $settings): View
    {
        $complaints = BookingComplaint::query()->where('owner_id', $request->user()->getKey())
            ->with(['booking.boat', 'booking.experience', 'photos'])
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ComplaintStatus::Open->value])
            ->orderByDesc('opened_at')->orderByDesc('id')
            ->limit(100)->get();

        return view('owner.complaints', [
            'complaints' => $complaints,
            'held' => $ledger->heldFor($complaints),
            'windowHours' => (int) $settings->get('complaint_window_hours', 72),
        ]);
    }

    public function respond(RespondComplaintRequest $request, BookingComplaint $complaint, ComplaintService $complaints): ComplaintResponseResource
    {
        return new ComplaintResponseResource($complaints->respond($complaint, $request->user(), $request->responseText()));
    }
}
