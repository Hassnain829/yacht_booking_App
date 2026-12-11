<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The owner's payout account changed (PLAN 7.1, a security email): its setup was started (with the device and IP,
 * so a stolen session can't quietly point payouts at someone else's bank), payouts were connected, the bank changed,
 * or Stripe needs more information.
 */
class PayoutAccountChanged extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const STARTED = 'started';

    public const CONNECTED = 'connected';

    public const BANK_CHANGED = 'bank_changed';

    public const RESTRICTED = 'restricted';

    public function __construct(
        public string $kind,
        public ?string $bank = null,
        public ?SecurityContext $context = null,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting("Hi {$notifiable->first_name},");
        $notYou = "If this wasn't you, change your password right away and reply to this email.";

        return match ($this->kind) {
            self::STARTED => $mail->subject('A payout account is being connected')
                ->line('Someone signed in to your '.config('app.name').' account started connecting a payout account through Stripe.')
                ->line($this->context?->summary() ?? '')
                ->line($notYou),
            self::CONNECTED => $mail->subject('Payouts are connected')
                ->line('Your payout account is ready'.($this->bank ? ': '.$this->bank : '').'. Withdrawals from your available earnings will be sent there.')
                ->action('View payouts', route('owner.payouts.index'))
                ->line($notYou),
            self::BANK_CHANGED => $mail->subject('Your payout bank account changed')
                ->line('The bank account your payouts go to was changed'.($this->bank ? ' to '.$this->bank : '').'.')
                ->action('View payouts', route('owner.payouts.index'))
                ->line($notYou),
            default => $mail->subject('Stripe needs more information to pay you')
                ->line('Stripe paused payouts to your account until it gets a few more details. It takes a few minutes.')
                ->action('Finish on Stripe', route('owner.payouts.index').'#payout-method'),
        };
    }
}
