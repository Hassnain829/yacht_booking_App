<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the owner (PLAN §11, 7.5): the team paused or resumed their payouts, or adjusted their balance (+ / −) — with
 * what the team wrote for them.
 */
class OwnerPayoutsChanged extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const PAUSED = 'paused';

    public const RESUMED = 'resumed';

    public const ADJUSTED = 'adjusted';

    public function __construct(public string $kind, public ?string $note = null, public int $amountCents = 0) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->greeting("Hi {$notifiable->first_name},");

        $mail = match ($this->kind) {
            self::PAUSED => $mail->subject('Your payouts are paused')
                ->line('Our team paused withdrawals from your account. Your earnings are safe and keep being added as usual.')
                ->line('Our note: '.$this->note)
                ->line('Reply to this email if you have any questions.'),
            self::RESUMED => $mail->subject('Your payouts are active again')
                ->line('Our team resumed your payouts. You can withdraw your available earnings again.'),
            default => $mail->subject('Your balance was adjusted')
                ->line('Our team '.($this->amountCents >= 0 ? 'added **'.Money::format($this->amountCents, 'always').'** to' : 'took **'.Money::format(-$this->amountCents, 'always').'** from').' your available balance.')
                ->line('Note: '.$this->note),
        };

        return $mail->action('View earnings', route('owner.earnings'));
    }
}
