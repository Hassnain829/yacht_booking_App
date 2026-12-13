<?php

namespace App\Notifications;

use App\Enums\CaptainSource;
use App\Models\Booking;
use App\Notifications\Concerns\IntroducesCaptain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The guest's reminder about 24 hours before the trip (PLAN §11, 8.3): when, the harbor with a map link, and the
 * captain card (our captain's name and bio; on an owner-captained boat, the owner drives). Sent to the booking's
 * contact email.
 */
class TripReminder extends Notification implements ShouldQueue
{
    use IntroducesCaptain, Queueable;

    public function __construct(public Booking $booking) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking->loadMissing(['boat.harbor', 'experience']);
        $tz = config('app.display_timezone');
        $start = $booking->starts_at->setTimezone($tz);
        $harbor = $booking->boat?->harbor;
        $business = config('site.business');

        $mail = (new MailMessage)
            ->subject('Your trip is tomorrow · '.$booking->reference)
            ->greeting('See you on the water, '.$booking->contact_first_name.'!')
            ->line(($booking->experience?->name ?? 'Your private charter').' on '.($booking->boat?->title ?? 'your yacht').'.')
            ->line('**When:** '.$start->format('l, F j').' · '.$start->format('g:i A').' – '.$booking->ends_at->setTimezone($tz)->format('g:i A').' (Chicago time)')
            ->line('**Where:** '.($harbor ? $harbor->name.($harbor->address ? ', '.$harbor->address : '') : 'Chicago, IL'));
        if ($harbor !== null) {
            $mail->line('[Open the harbor in Google Maps](https://www.google.com/maps/search/?api=1&query='.urlencode((string) ($harbor->map_query ?? $harbor->name)).')');
        }
        $mail = $booking->captain_source === CaptainSource::Owner
            ? $mail->line('**Your captain:** the boat\'s owner captains this trip.')
            : $this->captainLines($mail, $booking);

        return $mail->line("**Guests:** {$booking->guests} · **Booking reference:** {$booking->reference} (give it to your captain at the dock)")
            ->action('View your trip', route('account.trips.show', $booking))
            ->line('Please arrive 20 minutes before departure. Questions or running late? Call us at '.$business['phone'].'.');
    }
}
