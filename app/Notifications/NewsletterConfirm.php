<?php

namespace App\Notifications;

use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/** "Confirm your subscription" (PLAN §11, 9.2, double opt-in): a signed link, valid 7 days, opening the confirm page. */
class NewsletterConfirm extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public NewsletterSubscriber $subscriber) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirm your subscription')
            ->line('Someone (hopefully you) asked to get our seasonal yacht deals at this address.')
            ->action('Yes, subscribe me', URL::temporarySignedRoute('newsletter.confirm', now()->addDays(NewsletterService::CONFIRM_DAYS), ['subscriber' => $this->subscriber->ulid]))
            ->line('Didn\'t ask for it? Ignore this email and you won\'t hear from us.');
    }
}
