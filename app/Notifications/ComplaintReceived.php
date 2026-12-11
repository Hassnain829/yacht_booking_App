<?php

namespace App\Notifications;

use App\Models\BookingComplaint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the guest (PLAN §11, 7.4): their problem report arrived and the team replies within 1 business day. */
class ComplaintReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public BookingComplaint $complaint) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->complaint->booking;

        return (new MailMessage)
            ->subject("We got your report: {$booking->reference}")
            ->greeting("Hi {$booking->contact_first_name},")
            ->line('Thanks for telling us what went wrong on your trip ('.$this->complaint->category->label().'). Our team looks into every report and replies within 1 business day.')
            ->action('View your trip', route('account.trips.show', $booking));
    }
}
