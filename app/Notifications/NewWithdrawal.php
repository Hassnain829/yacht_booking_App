<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the business (Settings → business email, PLAN §11, 7.5): an owner asked for a withdrawal to approve. */
class NewWithdrawal extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Payout $payout) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payout = $this->payout->loadMissing('payee');

        return (new MailMessage)
            ->subject("Withdrawal to approve: {$payout->reference} · ".Money::format($payout->amount_cents, 'always'))
            ->line(($payout->payee?->name ?? 'An owner').' asked to withdraw **'.Money::format($payout->amount_cents, 'always').'** from their available earnings.')
            ->line('Nothing is sent until you approve it.')
            ->action('Review payouts', route('admin.payouts.index').'#payout-'.$payout->ulid);
    }
}
