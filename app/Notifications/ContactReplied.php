<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Notifications\Concerns\QuotesPlainText;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The team's reply to a contact message (PLAN §11, 9.1), from the business address; their question quoted below. */
class ContactReplied extends Notification implements ShouldQueue
{
    use Queueable, QuotesPlainText;

    public function __construct(public ContactMessage $contact, public ContactReply $reply) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $first = strtok(trim($this->contact->name), ' ') ?: 'there';
        $mail = (new MailMessage)
            ->subject('Re: '.$this->contact->subject())
            ->greeting('Hi '.$this->plain((string) $first).',');
        foreach (preg_split('/\R{2,}/', trim($this->reply->body)) ?: [] as $paragraph) {
            $mail->line($this->plain($paragraph));
        }

        return $mail->line('— '.config('site.business.name', 'Chicago Yacht Booking'))
            ->line('**Your message:** '.$this->plain(mb_strimwidth($this->contact->message, 0, 500, '…')));
    }
}
