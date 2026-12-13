<?php

namespace App\Notifications;

use App\Notifications\Concerns\SkipsDeletedAccounts;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * About the captain's license (PLAN §11, 8.1): it expires soon / expired (the nightly check), or the team approved or
 * declined the license changes they sent.
 */
class CaptainLicenseNotice extends Notification implements ShouldQueue
{
    use Queueable, SkipsDeletedAccounts;

    public const EXPIRES_SOON = 'soon';

    public const EXPIRED = 'expired';

    public const CHANGES_APPROVED = 'approved';

    public const CHANGES_DECLINED = 'declined';

    public function __construct(public string $kind, public ?string $date = null, public ?string $note = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)->subject($this->title());
        $mail = match ($this->kind) {
            self::EXPIRES_SOON => $mail->line("Your captain license expires on {$this->date}. Send us the renewed license in your profile so you keep getting trips."),
            self::EXPIRED => $mail->line("Your captain license expired on {$this->date}. You can't be given trips until our team approves your renewed license."),
            self::CHANGES_APPROVED => $mail->line('Our team checked and approved your new license details. They now show on your profile.'),
            default => $mail->line('Our team couldn\'t approve the license details you sent. Your saved details stay as they were.')
                ->line('**Reason:** '.$this->note),
        };

        return $mail->action('Open your profile', route('captain.profile'));
    }

    /** @return array<string, string> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => match ($this->kind) {
                self::EXPIRES_SOON => "Expires {$this->date}. Upload the renewed license.",
                self::EXPIRED => "Expired {$this->date}. No new trips until it is renewed.",
                self::CHANGES_APPROVED => 'Your new license details are on your profile.',
                default => (string) $this->note,
            },
            'url' => route('captain.profile'),
            'icon' => in_array($this->kind, [self::CHANGES_APPROVED], true) ? 'badge-check' : 'triangle-alert',
        ];
    }

    private function title(): string
    {
        return match ($this->kind) {
            self::EXPIRES_SOON => 'Your captain license expires soon',
            self::EXPIRED => 'Your captain license expired',
            self::CHANGES_APPROVED => 'License changes approved',
            default => 'License changes not approved',
        };
    }
}
