<?php

namespace App\Notifications;

use App\Models\BookingComplaint;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** To the business (Settings → business email, PLAN §11, 7.4): a guest reported a problem with a trip. */
class NewComplaint extends Notification implements ShouldQueue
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
        $booking = $this->complaint->booking->loadMissing('boat');

        return (new MailMessage)
            ->subject("New complaint: {$booking->reference} · ".$this->complaint->category->label())
            ->line(trim($booking->contact_first_name.' '.$booking->contact_last_name).' reported a problem with their trip on '.($booking->boat?->title ?? 'a yacht').'.')
            ->line('“'.Str::limit($this->complaint->description, 300).'”')
            ->line($this->complaint->owner_id ? 'The owner\'s earnings for the trip are on hold until you decide.' : 'A house boat: no owner earnings are involved.')
            ->action('Review the complaint', route('admin.complaints.index').'#complaint-'.$this->complaint->ulid);
    }
}
