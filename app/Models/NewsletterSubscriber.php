<?php

namespace App\Models;

use App\Enums\SubscriberStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * A newsletter subscriber (PLAN §6.7, 9.2): `pending` until they confirm the emailed link (double opt-in); a signed
 * link in every email unsubscribes. Written only by NewsletterService.
 *
 * @property SubscriberStatus $status
 */
#[Fillable([])]
#[Hidden(['id', 'ip'])]
class NewsletterSubscriber extends Model
{
    use HasUlids;

    /** @return list<string> */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'confirmation_sent_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'unsubscribed_at' => 'immutable_datetime',
        ];
    }
}
