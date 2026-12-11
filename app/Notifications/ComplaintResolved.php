<?php

namespace App\Notifications;

use App\Enums\ComplaintStatus;
use App\Models\BookingComplaint;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The team decided a problem report (PLAN §11, 7.4) — to the guest (the outcome, the team's note and any refund; never
 * the owner's deduction) or to the owner (the outcome, any deduction and the team's note; the held earnings move on).
 */
class ComplaintResolved extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public BookingComplaint $complaint, public bool $forOwner) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $complaint = $this->complaint->loadMissing(['booking', 'refund']);
        $booking = $complaint->booking;
        $rejected = $complaint->status === ComplaintStatus::Rejected;
        $note = (string) $complaint->resolution_note;

        if ($this->forOwner) {
            $mail = (new MailMessage)
                ->subject("Report decided: trip {$booking->reference}")
                ->greeting("Hi {$notifiable->first_name},")
                ->line('Our team reviewed the guest\'s report on trip '.$booking->reference.'.')
                ->line($complaint->deduction_cents > 0
                    ? '**'.Money::format($complaint->deduction_cents, 'always').'** is deducted from your earnings for this trip.'
                    : 'Nothing is deducted from your earnings.')
                ->line('Our note: '.$note)
                ->line('The trip\'s earnings are no longer on hold and are released on their usual schedule.');

            return $mail->action('View complaints', route('owner.complaints.index').'#complaint-'.$complaint->ulid);
        }

        $mail = (new MailMessage)
            ->subject("About your report: {$booking->reference}")
            ->greeting("Hi {$booking->contact_first_name},")
            ->line($rejected ? 'We looked into the problem you reported with your trip.' : 'We looked into the problem you reported with your trip, and here is what we did.')
            ->line($note);
        if ($complaint->refund !== null) {
            $mail->line('We are refunding **'.Money::format($complaint->refund->amount_cents, 'always').'** to your card. You will get a separate email when it is sent.');
        }

        return $mail->action('View your trip', route('account.trips.show', $booking));
    }
}
