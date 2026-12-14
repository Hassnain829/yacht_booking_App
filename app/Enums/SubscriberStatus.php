<?php

namespace App\Enums;

/** A newsletter subscriber's status (newsletter_subscribers.status, PLAN §6.7, 9.2): double opt-in. */
enum SubscriberStatus: string
{
    case Pending = 'pending';
    case Subscribed = 'subscribed';
    case Unsubscribed = 'unsubscribed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::Subscribed => 'success',
            self::Pending => 'warning',
            self::Unsubscribed => 'muted',
        };
    }
}
