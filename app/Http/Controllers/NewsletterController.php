<?php

namespace App\Http\Controllers;

use App\Http\Requests\NewsletterRequest;
use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The newsletter (PLAN 9.2): the footer form, and the emailed links. A link only opens a page (GET never changes
 * data); its button posts to the same signed URL, which is checked again.
 */
class NewsletterController extends Controller
{
    public function store(NewsletterRequest $request, NewsletterService $newsletter): Response
    {
        if (! $request->isBot()) {
            $newsletter->subscribe((string) $request->validated('email'), $request->ip());
        }

        return response()->noContent(); // the same answer for every address
    }

    public function showConfirm(NewsletterSubscriber $subscriber): View
    {
        return view('newsletter.action', ['subscriber' => $subscriber, 'action' => 'confirm']);
    }

    public function confirm(NewsletterSubscriber $subscriber, NewsletterService $newsletter): View
    {
        $newsletter->confirm($subscriber);

        return view('newsletter.action', ['subscriber' => $subscriber, 'action' => 'confirmed']);
    }

    public function showUnsubscribe(NewsletterSubscriber $subscriber): View
    {
        return view('newsletter.action', ['subscriber' => $subscriber, 'action' => 'unsubscribe']);
    }

    public function unsubscribe(NewsletterSubscriber $subscriber, NewsletterService $newsletter): View
    {
        $newsletter->unsubscribe($subscriber);

        return view('newsletter.action', ['subscriber' => $subscriber, 'action' => 'unsubscribed']);
    }
}
