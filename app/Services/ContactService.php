<?php

namespace App\Services;

use App\Enums\ContactStatus;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\Experience;
use App\Models\User;
use App\Notifications\ContactAutoReply;
use App\Notifications\ContactMessageReceived;
use App\Notifications\ContactReplied;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * The contact form and the admin inbox (PLAN §6.7, 9.1) — the only writer of `contact_messages` and their replies.
 *
 *  - receive: the message is stored (with the page, IP and browser for abuse checks); the business inbox is emailed
 *    (Reply-To = the sender) and the sender gets an auto-reply. A bot (the honeypot) is stored as spam and nobody is
 *    emailed — it is told "sent" like everyone else, so it learns nothing.
 *  - reply (the team): emailed from the business address, kept in the thread, audit-logged.
 *  - status (the team): open, closed, spam, new again — audit-logged.
 */
class ContactService
{
    /** "Group size" on the contact form (value => label). */
    public const GUEST_RANGES = ['2-6' => '2–6 guests', '7-13' => '7–13 guests', '14-49' => '14–49 guests', '50-80' => '50–80 guests', '80+' => '80+ (multi-yacht)'];

    public function __construct(private SettingsService $settings, private AuditService $audit) {}

    /**
     * @param  array{name: string, email: string, phone: ?string, date: ?string, guests: ?string, experience: ?string, message: string}  $fields
     */
    public function receive(array $fields, bool $bot, ?string $ip, ?string $userAgent, ?string $page): ContactMessage
    {
        $message = (new ContactMessage)->forceFill([
            'name' => $fields['name'],
            'email' => mb_strtolower($fields['email']),
            'phone' => $fields['phone'],
            'preferred_date' => $fields['date'],
            'guests_range' => $fields['guests'],
            'experience_id' => $fields['experience'] === null ? null : Experience::query()->where('slug', $fields['experience'])->value('id'),
            'message' => $fields['message'],
            'status' => $bot ? ContactStatus::Spam : ContactStatus::New,
            'source_page' => $page === null ? null : mb_substr($page, 0, 120),
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 255),
        ]);
        $message->save();

        if (! $bot) {
            $business = $this->businessEmail();
            if ($business !== '') {
                Notification::route('mail', $business)->notify(new ContactMessageReceived($message));
            }
            Notification::route('mail', [$message->email => $message->name])->notify(new ContactAutoReply($message));
        }

        return $message;
    }

    public function reply(ContactMessage $message, User $admin, string $body): ContactReply
    {
        [$message, $reply] = DB::transaction(function () use ($message, $admin, $body) {
            $message = ContactMessage::query()->whereKey($message->getKey())->lockForUpdate()->firstOrFail();
            if ($message->status === ContactStatus::Spam) {
                throw ValidationException::withMessages(['body' => 'This message is marked as spam. Mark it as not spam before replying.']);
            }
            $now = CarbonImmutable::now();
            $reply = $message->replies()->forceCreate(['user_id' => $admin->getKey(), 'body' => $body, 'sent_at' => $now]);
            $before = $message->status->value;
            $message->forceFill(['status' => ContactStatus::Replied, 'replied_at' => $now])->save();
            $this->audit->record('contact.replied', $message, ['status' => $before], ['status' => ContactStatus::Replied->value, 'reply' => $reply->getKey()], actor: $admin);

            return [$message, $reply];
        });
        DB::afterCommit(fn () => Notification::route('mail', [$message->email => $message->name])->notify(new ContactReplied($message, $reply)));

        return $reply;
    }

    public function setStatus(ContactMessage $message, ContactStatus $status, User $admin): void
    {
        DB::transaction(function () use ($message, $status, $admin) {
            $message = ContactMessage::query()->whereKey($message->getKey())->lockForUpdate()->firstOrFail();
            $before = $message->status;
            if ($before === $status) {
                return;
            }
            $message->forceFill(['status' => $status])->save();
            $this->audit->record('contact.status_changed', $message, ['status' => $before->value], ['status' => $status->value], actor: $admin);
        });
    }

    private function businessEmail(): string
    {
        return (string) ($this->settings->all()['business_email'] ?? '');
    }
}
