<?php

namespace App\Enums;

/** A contact message's status (contact_messages.status, PLAN §6.7, 9.1). */
enum ContactStatus: string
{
    case New = 'new';
    case Open = 'open';
    case Replied = 'replied';
    case Closed = 'closed';
    case Spam = 'spam';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'warning',
            self::Replied => 'success',
            self::Spam, self::Closed => 'muted',
            self::Open => 'navy',
        };
    }
}
