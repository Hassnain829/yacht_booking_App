<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * A bell entry (PLAN §11, 9.3) mirrored from an email the owner or the team got (MirrorEmailToBell): the subject,
 * its first line and its button's link. Database only, written at once (it's already inside the mail job).
 */
class BellNote extends Notification
{
    /** @param  array{title: string, body: string, url: string, icon: string}  $payload */
    public function __construct(public array $payload) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array{title: string, body: string, url: string, icon: string} */
    public function toArray(object $notifiable): array
    {
        return $this->payload;
    }
}
