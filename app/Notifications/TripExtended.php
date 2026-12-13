<?php

namespace App\Notifications;

use App\Models\Booking;
use App\Models\BookingExtension;
use App\Notifications\Concerns\DescribesCaptainTrip;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Calendar\TripCalendar;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * A trip extension was paid (PLAN §7.9, §11, 8.5): the guest gets the receipt lines and the updated calendar file;
 * our captain the new end time in their dashboard, bell and email with an updated .ics (the reference only, R6 — no
 * approval needed, the system checked they are free); the owner of the boat and the team an email.
 */
class TripExtended extends Notification implements ShouldQueue
{
    use DescribesCaptainTrip, Queueable, SkipsDeletedAccounts;

    public const GUEST = 'guest';

    public const CAPTAIN = 'captain';

    public const OWNER = 'owner';

    public const TEAM = 'team';

    public function __construct(public Booking $booking, public BookingExtension $extension, public string $audience) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $this->audience === self::CAPTAIN ? ['mail', 'database'] : ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $tz = config('app.display_timezone');
        $ends = $this->extension->new_ends_at->setTimezone($tz)->format('g:i A');
        $hours = $this->extension->hours.' '.($this->extension->hours === 1 ? 'hour' : 'hours');

        if ($this->audience === self::CAPTAIN) {
            return (new MailMessage)
                ->subject('Trip extended: now ends '.$ends.' · '.$booking->reference)
                ->line("The guests added {$hours}. The trip now ends at **{$ends}** (Chicago time). Our system already checked that you and the boat are free.")
                ->line('**Trip:** '.$this->tripLine($booking))
                ->action('Open the trip', route('captain.trips.show', $booking))
                ->attachData(TripCalendar::forCaptain($booking), TripCalendar::filename($booking), ['mime' => 'text/calendar']);
        }

        if ($this->audience === self::GUEST) {
            $mail = (new MailMessage)
                ->subject('Your trip is extended · '.$booking->reference)
                ->greeting('Enjoy the extra time, '.$booking->contact_first_name.'!')
                ->line("You added {$hours}. Your trip now ends at **{$ends}** (Chicago time).");
            foreach ((array) $this->extension->lines as $line) {
                $mail->line($line['label'].': '.Money::format((int) $line['amount_cents'], 'always'));
            }

            return $mail->line('**Paid:** '.Money::format($this->extension->total_cents, 'always').' · booking reference '.$booking->reference)
                ->action('View your trip', route('account.trips.show', $booking))
                ->line('The updated trip is attached as a calendar file. Extensions are not refundable once paid.')
                ->attachData(TripCalendar::ics($booking), TripCalendar::filename($booking), ['mime' => 'text/calendar']);
        }

        return (new MailMessage)
            ->subject('Trip extended by '.$hours.' · '.$booking->reference)
            ->line('**Trip:** '.$this->tripLine($booking))
            ->line("Now ends at {$ends} (Chicago time). Extension paid: ".Money::format($this->extension->total_cents, 'always').'.')
            ->action($this->audience === self::OWNER ? 'See your bookings' : 'Open the booking', $this->audience === self::OWNER ? route('owner.bookings.index') : route('admin.bookings.show', $booking->reference));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => 'Trip extended · now ends '.$this->extension->new_ends_at->setTimezone(config('app.display_timezone'))->format('g:i A'),
            'body' => $this->tripWhen($this->booking).' · '.$this->booking->reference,
            'url' => route('captain.trips.show', $this->booking),
            'icon' => 'clock-plus',
        ];
    }
}
