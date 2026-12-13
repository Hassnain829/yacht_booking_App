<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The team changed a captain's money (PLAN §7.8, 8.4): a payment they sent by bank transfer (D31), an adjustment,
 * or a deduction after a report about a trip (D29, the booking reference only — R6).
 */
class CaptainPayChanged extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const PAID = 'paid';

    public const ADJUSTED = 'adjusted';

    public const DEDUCTED = 'deducted';

    public function __construct(public string $kind, public int $cents, public string $detail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $amount = Money::format(abs($this->cents), 'always');

        return (new MailMessage)
            ->subject($this->title())
            ->line(match ($this->kind) {
                self::PAID => "We sent you {$amount} by bank transfer.",
                self::DEDUCTED => "{$amount} was deducted from your pay after a guest's report.",
                default => 'Our team '.($this->cents >= 0 ? "added {$amount} to" : "took {$amount} off").' your balance.',
            })
            ->line('**Details:** '.$this->detail)
            ->action('See your earnings', route('captain.earnings'))
            ->line('Questions? Reply to this email or call us.');
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => mb_substr($this->detail, 0, 200),
            'url' => route('captain.earnings'),
            'icon' => $this->kind === self::PAID ? 'banknote' : 'receipt-text',
        ];
    }

    private function title(): string
    {
        $amount = Money::format(abs($this->cents), 'always');

        return match ($this->kind) {
            self::PAID => "Payment sent: {$amount}",
            self::DEDUCTED => "Deduction from your pay: {$amount}",
            default => ($this->cents >= 0 ? 'Added to your balance: ' : 'Taken off your balance: ').$amount,
        };
    }
}
