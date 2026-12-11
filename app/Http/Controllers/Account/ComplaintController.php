<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreComplaintRequest;
use App\Http\Resources\Account\ComplaintResource;
use App\Models\Booking;
use App\Services\ComplaintService;
use Illuminate\Http\JsonResponse;

/**
 * "Report a problem" (PLAN §7.6, 7.4): the guest's own trip, after it ran and within the complaint window, once.
 * The trip's owner earnings go on hold until the team decides (ComplaintService).
 */
class ComplaintController extends Controller
{
    public function store(StoreComplaintRequest $request, Booking $booking, ComplaintService $complaints): JsonResponse
    {
        $complaint = $complaints->open($booking, $request->user(), $request->category(), $request->description(), $request->photos());

        return (new ComplaintResource($complaint))->response()->setStatusCode(201);
    }
}
