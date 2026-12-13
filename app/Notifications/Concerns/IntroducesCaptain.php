<?php

namespace App\Notifications\Concerns;

use App\Models\Booking;
use App\Models\Captain;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * The captain as the guest meets them in an email (PLAN §7.8, 8.3): the name, license and years, and a short bio —
 * what the trip page's captain card shows. Never the captain's phone or email: the team handles contact.
 */
trait IntroducesCaptain
{
    protected function captainLines(MailMessage $mail, Booking $booking): MailMessage
    {
        $captain = $booking->captain_id === null ? null : Captain::withTrashed()->find($booking->captain_id);
        if ($captain === null) {
            return $mail->line('**Your captain:** our team is confirming your captain and will email you their name.');
        }
        $mail->line('**Your captain:** '.$captain->name.($captain->years_experience ? " · licensed USCG captain, {$captain->years_experience} years on Lake Michigan" : ' · licensed USCG captain'));
        if (filled($captain->bio)) {
            $mail->line(Str::limit(trim((string) $captain->bio), 220));
        }

        return $mail;
    }
}
