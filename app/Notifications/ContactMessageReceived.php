<?php

namespace App\Notifications;

use App\Models\ContactMessage;
use App\Notifications\Concerns\QuotesPlainText;
use App\Services\ContactService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A new contact form message, to the business inbox (PLAN §11, 9.1). Reply-To = the sender. */
class ContactMessageReceived extends Notification implements ShouldQueue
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
        $m = $this->contact->loadMissing('experience');
        $mail = (new MailMessage)
            ->subject('New message from '.$m->name)
            ->replyTo($m->email, $m->name)
            ->line('**From:** '.$this->plain($m->name).' · '.$this->plain($m->email).($m->phone ? ' · '.$this->plain($m->phone) : ''));
        $details = array_filter([
            $m->preferred_date ? 'Preferred date: '.$m->preferred_date->format('M j, Y') : null,
            $m->guests_range ? 'Group: '.(ContactService::GUEST_RANGES[$m->guests_range] ?? $m->guests_range) : null,
            $m->experience ? 'Interested in: '.$m->experience->name : null,
        ]);
        if ($details !== []) {
            $mail->line($this->plain(implode(' · ', $details)));
        }

        return $mail->line('**Message:**')
            ->line($this->plain($m->message))
            ->action('Open in the inbox', route('admin.inbox.show', $m))
            ->line('Reply from the inbox, or answer this email directly (it goes to the sender).');
    }
}
