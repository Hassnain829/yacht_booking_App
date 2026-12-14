<?php

namespace App\Services;

use App\Enums\SubscriberStatus;
use App\Models\NewsletterSubscriber;
use App\Notifications\NewsletterConfirm;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The newsletter list (PLAN §6.7, 9.2) — the only writer of `newsletter_subscribers`. Double opt-in: an address is
 * only `subscribed` after its owner presses Confirm in the emailed link; a signed link unsubscribes.
 *
 * The footer form always hears the same answer ("check your inbox"), whether the address is new, pending or already
 * on the list — so nobody can learn who subscribed. The confirmation email goes at most once every 10 minutes per
 * address (nobody can flood someone's inbox through the form), and never to an address already subscribed.
 */
class NewsletterService
{
    public const RESEND_MINUTES = 10;

    public const CONFIRM_DAYS = 7;

    public function subscribe(string $email, ?string $ip): void
    {
        $email = mb_strtolower(trim($email));
        $send = DB::transaction(function () use ($email, $ip) {
            $subscriber = NewsletterSubscriber::query()->where('email', $email)->lockForUpdate()->first()
                ?? (new NewsletterSubscriber)->forceFill(['email' => $email, 'status' => SubscriberStatus::Pending, 'ip' => $ip]);
            if ($subscriber->status === SubscriberStatus::Subscribed) {
                return null;
            }
            $now = CarbonImmutable::now();
            if ($subscriber->exists && $subscriber->confirmation_sent_at?->greaterThan($now->subMinutes(self::RESEND_MINUTES))) {
                return null;
            }
            $subscriber->forceFill(['status' => SubscriberStatus::Pending, 'confirmation_sent_at' => $now, 'ip' => $ip])->save();

            return $subscriber;
        });

        if ($send !== null) {
            Notification::route('mail', $send->email)->notify(new NewsletterConfirm($send));
        }
    }

    public function confirm(NewsletterSubscriber $subscriber): void
    {
        DB::transaction(function () use ($subscriber) {
            $locked = NewsletterSubscriber::query()->whereKey($subscriber->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== SubscriberStatus::Subscribed) {
                $locked->forceFill(['status' => SubscriberStatus::Subscribed, 'confirmed_at' => CarbonImmutable::now(), 'unsubscribed_at' => null])->save();
            }
        });
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): void
    {
        DB::transaction(function () use ($subscriber) {
            $locked = NewsletterSubscriber::query()->whereKey($subscriber->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== SubscriberStatus::Unsubscribed) {
                $locked->forceFill(['status' => SubscriberStatus::Unsubscribed, 'unsubscribed_at' => CarbonImmutable::now()])->save();
            }
        });
    }
}
