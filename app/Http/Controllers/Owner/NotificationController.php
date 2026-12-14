<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The bell (`/owner/notifications`, PLAN §11, 9.3): the signed-in user's own notifications, newest first. */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('owner.notifications', [
            'notifications' => $user->notifications()->latest()->paginate(20),
            'unread' => $user->unreadNotifications()->count(),
        ]);
    }

    public function read(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return redirect()->route('owner.notifications')->with('status', 'All caught up.');
    }
}
