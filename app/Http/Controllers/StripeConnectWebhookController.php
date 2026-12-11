<?php

namespace App\Http\Controllers;

use App\Models\WebhookEvent;
use App\Services\Payments\PayoutGateway;
use App\Services\PayoutAccountService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Stripe's Connect webhook (POST /stripe/connect-webhook, PLAN 7.1): events about the owners' payout accounts, on
 * their own endpoint with their own signing secret. No session or CSRF token — the signature proves it is Stripe;
 * anything else is a 400. Each event is stored once (unique id) before it is handled, so a replay does nothing and
 * one that failed is handled again when Stripe retries. The event only says which account to look at: our server
 * then asks Stripe about it (PayoutAccountService), so an old event arriving late can't undo a newer state.
 */
class StripeConnectWebhookController extends Controller
{
    public function __invoke(Request $request, PayoutGateway $gateway, PayoutAccountService $accounts): Response
    {
        $event = $gateway->parseWebhook($request->getContent(), $request->header('Stripe-Signature'));
        if ($event === null) {
            return response('Invalid signature', 400);
        }

        $stored = WebhookEvent::query()->where('event_id', $event->id)->first();
        if ($stored?->processed_at !== null) {
            return response('Already handled', 200);
        }
        $stored ??= tap((new WebhookEvent)->forceFill([
            'provider' => $gateway->name().'-connect',
            'event_id' => $event->id,
            'type' => mb_substr($event->type, 0, 80),
            'payload' => $event->payload,
            'received_at' => now(),
        ]))->save();

        try {
            $accounts->syncFromWebhook($event);
            $stored->forceFill(['processed_at' => now(), 'error' => null])->save();
        } catch (Throwable $exception) {
            $stored->forceFill(['error' => mb_substr($exception->getMessage(), 0, 255)])->save();
            Log::error('Stripe Connect webhook failed', ['event' => $event->id, 'type' => $event->type, 'error' => $exception->getMessage()]);

            return response('Failed, retry', 500);
        }

        return response('OK', 200);
    }
}
