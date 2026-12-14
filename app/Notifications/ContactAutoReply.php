<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use App\Notifications\Concerns\QuotesPlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The sender's "we got your message" (PLAN §11, 9.1). Their own words are quoted back, as plain text. */
class ContactAutoReply extends Notification implements ShouldQueue
{
    use Queueable, QuotesPlainText;

    public function __construct(public ContactMessage $contact) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $business = config('site.business');
        $first = strtok(trim($this->contact->name), ' ') ?: 'there';

        return (new MailMessage)
            ->subject('We got your message')
            ->greeting('Thanks, '.$this->plain((string) $first).'!')
            ->line('Our team usually answers within a few hours (daily 8 AM – 9 PM, Chicago time).')
            ->line('**Your message:**')
            ->line($this->plain($this->contact->message))
            ->action('Browse our yachts', route('yachts.index'))
            ->line('In a hurry? Call us at '.$business['phone'].'.');
    }
}
