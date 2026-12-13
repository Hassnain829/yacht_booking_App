<?php

namespace App\Notifications;

use App\Models\Captain;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** To the business (Settings → business email, PLAN §11, 8.1): a captain applied; check the license and decide. */
class NewCaptainApplication extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Captain $captain) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Captain application: {$this->captain->name}")
            ->line("{$this->captain->name} applied to captain with us ({$this->captain->license_type->label()}, licensed for {$this->captain->max_passengers_licensed} guests).")
            ->line('Check the license document before you approve.')
            ->action('Review the application', route('admin.captains.edit', $this->captain));
    }
}
