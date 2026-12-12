<?php

namespace App\Notifications;

use App\Models\Payout;
use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the owner (PLAN §11, 7.5, a security email): we got their withdrawal request — with the device and IP, so a
 * request they didn't make is noticed before the team approves it.
 */
class WithdrawalRequested extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public function __construct(public Payout $payout, public ?SecurityContext $context = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Withdrawal requested: {$this->payout->reference}")
            ->greeting("Hi {$notifiable->first_name},")
            ->line('We received your request to withdraw **'.Money::format($this->payout->amount_cents, 'always').'**'.($this->payout->destination ? ' to '.$this->payout->destination : '').'.')
            ->line('Our team reviews every withdrawal, usually within 1 business day. You will get an email when it is sent.')
            ->line($this->context?->summary() ?? '')
            ->action('View payouts', route('owner.payouts.index').'#history')
            ->line("If this wasn't you, change your password right away and reply to this email.");
    }
}
