<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\BellNote;
use App\Services\SettingsService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;
use Throwable;

/**
 * The owners' and the team's bell (PLAN §11, 9.3): every email an owner gets, and every team alert sent to Settings →
 * business email, is also written to the bell — of that owner, or of every active admin — as its subject, first line
 * and button link. Notifications that already have their own bell entry (the captains', `database` channel) are left
 * alone; guests have no bell. A bell entry can never break the email: any problem is swallowed.
 * (Registered by Laravel's listener discovery: the typed handle() below.)
 */
class MirrorEmailToBell
{
    public function __construct(private SettingsService $settings) {}

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'mail' || $event->notification instanceof BellNote) {
            return;
        }
        try {
            $recipients = $this->recipients($event->notifiable);
            if ($recipients === [] || in_array('database', (array) $event->notification->via($event->notifiable), true)) {
                return;
            }
            $mail = $event->notification->toMail($event->notifiable);
            if (! $mail instanceof MailMessage) {
                return;
            }
            $payload = [
                'title' => Str::limit((string) $mail->subject, 120),
                'body' => Str::limit($this->text((string) ($mail->introLines[0] ?? '')), 200),
                'url' => $this->localUrl($mail->actionUrl),
                'icon' => 'mail',
            ];
            foreach ($recipients as $user) {
                $user->notifyNow(new BellNote($payload));
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** @return list<User> */
    private function recipients(object $notifiable): array
    {
        if ($notifiable instanceof User) {
            return in_array($notifiable->role, [Role::Owner, Role::Admin], true) && ! $notifiable->trashed() ? [$notifiable] : [];
        }
        if ($notifiable instanceof AnonymousNotifiable) {
            $business = mb_strtolower((string) ($this->settings->all()['business_email'] ?? ''));
            $routes = (array) ($notifiable->routes['mail'] ?? []);
            $addresses = array_map(fn ($key, $value) => mb_strtolower((string) (is_string($key) ? $key : $value)), array_keys($routes), $routes);
            if ($business !== '' && in_array($business, $addresses, true)) {
                return User::query()->where('role', Role::Admin)->where('status', UserStatus::Active)->get()->all();
            }
        }

        return [];
    }

    /** Markdown and escapes out: the bell shows plain text. */
    private function text(string $line): string
    {
        return trim((string) preg_replace(['/\*\*|__/', '/\\\\([\\\\`*_{}\[\]()#+\-.!|>~<])/', '/\s+/'], ['', '$1', ' '], $line));
    }

    /** Only links to our own site go into the bell. */
    private function localUrl(?string $url): string
    {
        $base = rtrim((string) config('app.url'), '/');

        return is_string($url) && $url !== '' && str_starts_with($url, $base.'/') ? $url : $base.'/';
    }
}
