<?php

namespace App\Notifications;

use App\Models\BookingComplaint;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the boat's owner (PLAN §11, 7.4): a guest reported a problem with a trip; its earnings are on hold until the
 * team decides, and the owner can add their side. Never the guest's phone or email (D24).
 */
class ComplaintOpened extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public BookingComplaint $complaint) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->complaint->booking->loadMissing('boat');
        $start = $booking->starts_at->setTimezone(config('app.display_timezone'));

        return (new MailMessage)
            ->subject("A guest reported a problem: trip {$booking->reference}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line('The guest of trip '.$booking->reference.' on '.($booking->boat?->title ?? 'your boat').' ('.$start->format('D, M j').') reported a problem: '.$this->complaint->category->label().'.')
            ->line('The trip\'s earnings are on hold until our team reviews the report. Add your side of the story — we read both before deciding.')
            ->action('Respond', route('owner.complaints.index').'#complaint-'.$this->complaint->ulid);
    }
}
