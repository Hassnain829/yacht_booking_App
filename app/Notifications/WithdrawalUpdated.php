<?php

namespace App\Notifications;

use App\Enums\PayoutMethod;
use App\Models\Payout;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the owner (PLAN §11, 7.5): the team decided their withdrawal — sent (by Stripe or by bank transfer), put on
 * hold, or rejected (the amount is available again). The team's note is included when there is one.
 */
class WithdrawalUpdated extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const PAID = 'paid';

    public const HELD = 'held';

    public const REJECTED = 'rejected';

    public function __construct(public Payout $payout, public string $kind) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payout = $this->payout;
        $amount = '**'.Money::format($payout->amount_cents, 'always').'**';
        $mail = (new MailMessage)->greeting("Hi {$notifiable->first_name},");

        $mail = match ($this->kind) {
            self::PAID => $mail->subject("Withdrawal sent: {$payout->reference}")
                ->line($payout->method === PayoutMethod::Manual
                    ? "We sent {$amount} to your bank by bank transfer".($payout->manual_reference ? " (reference {$payout->manual_reference})" : '').'. It usually arrives within 1–3 business days.'
                    : "We sent {$amount} to your Stripe payout account. Stripe pays it into ".($payout->destination ?? 'your bank').' on its schedule, usually within 2 business days.'),
            self::HELD => $mail->subject("Withdrawal on hold: {$payout->reference}")
                ->line("Your withdrawal of {$amount} is on hold while our team checks something.")
                ->line('Our note: '.$payout->owner_note),
            default => $mail->subject("Withdrawal not approved: {$payout->reference}")
                ->line("We could not approve your withdrawal of {$amount}. The amount is back in your available balance.")
                ->line('Our note: '.$payout->owner_note),
        };

        return $mail->action('View payouts', route('owner.payouts.index').'#history');
    }
}
