<?php

namespace App\Services;

use App\Enums\BookingStatus;
use App\Enums\CaptainApplicationStatus;
use App\Enums\LicenseType;
use App\Enums\Role;
use App\Models\Booking;
use App\Models\Captain;
use App\Models\CaptainUnavailability;
use App\Models\User;
use App\Notifications\CaptainApplicationDecided;
use App\Notifications\CaptainApplicationReceived;
use App\Notifications\CaptainInvitation;
use App\Notifications\CaptainLicenseNotice;
use App\Notifications\CaptainTeamAlert;
use App\Notifications\NewCaptainApplication;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Captain accounts (PLAN §4.1, §7.8, 8.1, D19) — the only place that links a login to a captain profile or changes
 * its application status, license changes waiting for review, or days off. Every change is audit-logged.
 *
 *  - apply: a signed-in customer applies → role `captain` + a pending profile (license on the private disk); the
 *    team approves (with the pay rate) or rejects with a reason; the captain is emailed.
 *  - invite: the team invites a profile they made → a signed link (7 days, voided by a newer invite) → the captain
 *    sets a password (or joins with the customer account they have) → approved at once.
 *  - license changes after approval wait for the team (type, number, expiry, guests, document); text changes apply.
 *  - days off: whole Chicago days, never over a trip they are down for.
 */
class CaptainAccountService
{
    public const INVITE_DAYS = 7;

    public const MAX_DAYS_OFF = 92;

    public function __construct(
        private AuditService $audit,
        private MediaService $media,
        private UserAccountService $accounts,
        private RecordWriter $writer,
        private SettingsService $settings,
    ) {}

    /**
     * A customer applies (8.1). The caller regenerates the session (the role changed).
     *
     * @param  array{phone: string, bio: ?string, license_type: string, license_number: string, license_expires_on: string, max_passengers_licensed: int, years_experience: ?int, languages: list<string>}  $data
     *
     * @throws ValidationException
     */
    public function apply(User $user, array $data, UploadedFile $license, ?UploadedFile $photo = null): Captain
    {
        $photoPath = $photo ? $this->media->storeImage($photo, 'captains', variants: false)->path : null;
        try {
            $captain = DB::transaction(function () use ($user, $data, $license, $photoPath) {
                $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                if (! $user->isCustomer() || Captain::withTrashed()->where('user_id', $user->getKey())->exists()) {
                    throw ValidationException::withMessages(['license_type' => 'This account can\'t apply as a captain.']);
                }
                if (Captain::withTrashed()->where('email', $user->email)->exists()) {
                    throw ValidationException::withMessages(['license_type' => 'Our team already has a captain profile with your email. Please ask us for an invite instead.']);
                }

                $captain = new Captain;
                $captain->fill([
                    'name' => mb_substr($user->name, 0, 120),
                    'slug' => $this->uniqueSlug($user->name),
                    'email' => $user->email,
                    'phone' => $data['phone'],
                    'bio' => $data['bio'] ?? null,
                    'photo_path' => $photoPath,
                    'license_type' => $data['license_type'],
                    'license_number' => strtoupper(trim($data['license_number'])),
                    'license_expires_on' => $data['license_expires_on'],
                    'max_passengers_licensed' => $data['max_passengers_licensed'],
                    'years_experience' => $data['years_experience'] ?? null,
                    'languages' => $data['languages'] === [] ? null : $data['languages'],
                    'pay_rate_cents' => 0,
                    'is_active' => true,
                    'is_public' => false,
                    'sort' => (int) Captain::withTrashed()->max('sort') + 1,
                ]);
                $captain->forceFill(['user_id' => $user->getKey(), 'application_status' => CaptainApplicationStatus::Pending])->save();
                $this->media->addDocument($captain, 'license', $license, $user);
                $this->accounts->makeCaptain($user);
                $this->audit->record('captain.applied', $captain, [], ['license_type' => $captain->license_type->value, 'max_passengers' => $captain->max_passengers_licensed], actor: $user);

                return $captain;
            });
        } catch (Throwable $e) {
            if ($photoPath !== null) {
                $this->media->deleteFiles('public', [$photoPath]);
            }
            throw $e;
        }

        $user->refresh()->notify(new CaptainApplicationReceived);
        $this->notifyTeam(new NewCaptainApplication($captain));

        return $captain;
    }

    /** The team approves an application (8.1), with the pay rate (internal, per hour). */
    public function approve(Captain $captain, User $admin, int $payRateCents, string $reason): void
    {
        DB::transaction(function () use ($captain, $admin, $payRateCents, $reason) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->application_status !== CaptainApplicationStatus::Pending || $locked->user_id === null) {
                throw ValidationException::withMessages(['action' => 'This application was decided already.'])->errorBag('sensitive');
            }
            $locked->forceFill([
                'application_status' => CaptainApplicationStatus::Approved,
                'approved_at' => now(),
                'rejection_reason' => null,
                'pay_rate_cents' => $payRateCents,
            ])->save();
            $this->audit->record('captain.approved', $locked, ['application_status' => 'pending'], ['application_status' => 'approved', 'pay_rate_cents' => $payRateCents], $reason, $admin);
            $captain->setRawAttributes($locked->getAttributes(), true);
        });
        $captain->user?->notify(new CaptainApplicationDecided(true));
    }

    /** The team rejects an application (8.1); the captain is told why. */
    public function reject(Captain $captain, User $admin, string $note, string $reason): void
    {
        DB::transaction(function () use ($captain, $admin, $note, $reason) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->application_status !== CaptainApplicationStatus::Pending || $locked->user_id === null) {
                throw ValidationException::withMessages(['action' => 'This application was decided already.'])->errorBag('sensitive');
            }
            $locked->forceFill(['application_status' => CaptainApplicationStatus::Rejected, 'rejection_reason' => $note])->save();
            $this->audit->record('captain.rejected', $locked, ['application_status' => 'pending'], ['application_status' => 'rejected', 'note' => $note], $reason, $admin);
            $captain->setRawAttributes($locked->getAttributes(), true);
        });
        $captain->user?->notify(new CaptainApplicationDecided(false, $note));
    }

    /**
     * The team invites a profile they made (8.1). A newer invite voids the old link: the link carries `invited_at`.
     *
     * @throws ValidationException
     */
    public function invite(Captain $captain, User $admin): void
    {
        $url = DB::transaction(function () use ($captain, $admin) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->user_id !== null) {
                throw ValidationException::withMessages(['invite' => 'This captain already has a login.']);
            }
            $at = CarbonImmutable::now()->startOfSecond();
            $locked->forceFill(['invited_at' => $at])->save();
            $this->audit->record('captain.invited', $locked, [], ['email' => $locked->email], actor: $admin);
            $captain->setRawAttributes($locked->getAttributes(), true);

            return $this->inviteUrl($locked);
        });

        Notification::route('mail', [$captain->email => $captain->name])->notify(new CaptainInvitation($captain->name, $url));
    }

    /** The invite link: signed, 7 days, tied to this invite's time. */
    public function inviteUrl(Captain $captain): string
    {
        return URL::temporarySignedRoute('captain.invite.show', $captain->invited_at->addDays(self::INVITE_DAYS), [
            'captain' => $captain->ulid,
            'v' => $captain->invited_at->getTimestamp(),
        ]);
    }

    /** Whether this signed link is the captain's latest invite and still unused. */
    public function inviteIsCurrent(Captain $captain, int $version): bool
    {
        return $captain->user_id === null && ! $captain->trashed() && $captain->invited_at !== null && $captain->invited_at->getTimestamp() === $version;
    }

    /**
     * The captain accepts an invite (8.1): a new login with the profile's email (verified: the link went to it), or the
     * customer account they are signed in with (same email). Approved at once.
     *
     * @param  array{first_name?: string, last_name?: string, password?: string}  $data
     *
     * @throws ValidationException
     */
    public function acceptInvite(Captain $captain, int $version, ?User $signedIn, array $data): User
    {
        return DB::transaction(function () use ($captain, $version, $signedIn, $data) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            if (! $this->inviteIsCurrent($locked, $version)) {
                throw ValidationException::withMessages(['password' => 'This invite was used or replaced by a newer one. Ask our team for a new invite.']);
            }

            if ($signedIn !== null) {
                $user = User::query()->whereKey($signedIn->getKey())->lockForUpdate()->firstOrFail();
                if (Str::lower($user->email) !== Str::lower($locked->email) || ! $this->accounts->makeCaptain($user, $user)) {
                    throw ValidationException::withMessages(['password' => 'This invite is for '.$locked->email.'. Log out and open the link again.']);
                }
            } else {
                if (User::withTrashed()->where('email', Str::lower($locked->email))->exists()) {
                    throw ValidationException::withMessages(['password' => 'An account already uses this email. Log in with it, then open the invite link again.']);
                }
                $user = User::create([
                    'first_name' => trim((string) $data['first_name']),
                    'last_name' => trim((string) $data['last_name']),
                    'email' => Str::lower($locked->email),
                    'phone' => $locked->phone,
                    'password' => (string) $data['password'],
                ]);
                $user->forceFill(['role' => Role::Captain, 'email_verified_at' => now()])->save();
            }

            $locked->forceFill([
                'user_id' => $user->getKey(),
                'application_status' => CaptainApplicationStatus::Approved,
                'approved_at' => $locked->approved_at ?? now(),
            ])->save();
            $this->audit->record('captain.invite_accepted', $locked, [], ['user' => $user->ulid], actor: $user);
            $captain->setRawAttributes($locked->getAttributes(), true);

            return $user;
        });
    }

    /**
     * The captain's own profile text and photo (8.1): applied at once.
     *
     * @param  array{phone: string, bio: ?string, years_experience: ?int, languages: list<string>}  $data
     */
    public function updateProfile(Captain $captain, array $data, User $actor, ?UploadedFile $photo = null, bool $removePhoto = false): void
    {
        $this->writer->save($captain, [
            'phone' => $data['phone'],
            'bio' => $data['bio'] ?? null,
            'years_experience' => $data['years_experience'] ?? null,
            'languages' => $data['languages'] === [] ? null : $data['languages'],
        ], $actor, ['file' => $photo, 'remove' => $removePhoto, 'column' => 'photo_path', 'directory' => 'captains']);
    }

    /**
     * License details from the captain (8.1). While the application waits they apply at once; after approval they
     * wait for the team (`license_changes`), with any new document.
     *
     * @param  array{license_type: string, license_number: ?string, license_expires_on: string, max_passengers_licensed: int}  $data
     */
    public function submitLicense(Captain $captain, array $data, User $actor, ?UploadedFile $document = null): bool
    {
        $staged = DB::transaction(function () use ($captain, $data, $actor, $document) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $file = $document ? $this->media->addDocument($locked, 'license', $document, $actor) : null;
            $number = filled($data['license_number'] ?? null) ? strtoupper(trim((string) $data['license_number'])) : null;

            if ($locked->application_status !== CaptainApplicationStatus::Approved) {
                $locked->fill([
                    'license_type' => $data['license_type'],
                    'license_expires_on' => $data['license_expires_on'],
                    'max_passengers_licensed' => $data['max_passengers_licensed'],
                ] + ($number !== null ? ['license_number' => $number] : []));
                [$before, $after] = $this->audit->changes($locked, ['license_number']);
                $locked->save();
                $this->audit->record('captain.license_updated', $locked, $before, $after + ($file ? ['document' => $file->uuid] : []), actor: $actor);
                $captain->setRawAttributes($locked->getAttributes(), true);

                return false;
            }

            $changes = [
                'license_type' => $data['license_type'],
                'license_expires_on' => $data['license_expires_on'],
                'max_passengers_licensed' => (int) $data['max_passengers_licensed'],
                'license_number' => $number,
                'document' => $file?->uuid,
            ];
            $locked->forceFill(['license_changes' => $changes, 'license_changes_at' => now()])->save();
            $this->audit->record('captain.license_submitted', $locked, [], array_filter(['license_type' => $changes['license_type'], 'license_expires_on' => $changes['license_expires_on'],
                'max_passengers_licensed' => $changes['max_passengers_licensed'], 'license_number' => $number === null ? null : '(changed)', 'document' => $changes['document']], fn ($value) => $value !== null), actor: $actor);
            $captain->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($staged) {
            $this->notifyTeam(new CaptainTeamAlert(CaptainTeamAlert::LICENSE_CHANGES, captain: $captain));
        }

        return $staged;
    }

    /** The team approves or declines the captain's license changes (8.1). */
    public function reviewLicense(Captain $captain, User $admin, bool $approve, string $reason, ?string $note = null): void
    {
        DB::transaction(function () use ($captain, $admin, $approve, $reason, $note) {
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $changes = $locked->license_changes;
            if (! is_array($changes)) {
                throw ValidationException::withMessages(['action' => 'There are no license changes waiting.'])->errorBag('sensitive');
            }
            if ($approve) {
                $locked->fill([
                    'license_type' => LicenseType::from((string) $changes['license_type']),
                    'license_expires_on' => (string) $changes['license_expires_on'],
                    'max_passengers_licensed' => (int) $changes['max_passengers_licensed'],
                ] + (filled($changes['license_number'] ?? null) ? ['license_number' => (string) $changes['license_number']] : []));
            }
            [$before, $after] = $this->audit->changes($locked, ['license_number']);
            $locked->forceFill(['license_changes' => null, 'license_changes_at' => null, 'license_alert' => $approve ? null : $locked->license_alert])->save();
            $this->audit->record($approve ? 'captain.license_approved' : 'captain.license_declined', $locked, $before, $after + ($approve ? [] : ['note' => $note]), $reason, $admin);
            $captain->setRawAttributes($locked->getAttributes(), true);
        });

        $captain->user?->notify(new CaptainLicenseNotice($approve ? CaptainLicenseNotice::CHANGES_APPROVED : CaptainLicenseNotice::CHANGES_DECLINED, note: $note));
    }

    /**
     * Whole days off, Chicago time, from the first day to the last (8.1). Never over a trip the captain is down for.
     *
     * @throws ValidationException
     */
    public function addDaysOff(Captain $captain, string $firstDay, string $lastDay, ?string $reason, User $actor): CaptainUnavailability
    {
        $tz = config('app.display_timezone');
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $firstDay, $tz);
        $until = CarbonImmutable::createFromFormat('!Y-m-d', $lastDay, $tz);
        if ($from === null || $until === null || $until->lessThan($from)) {
            throw ValidationException::withMessages(['last_day' => 'The last day can\'t be before the first day.']);
        }
        if ($from->lessThan(CarbonImmutable::now($tz)->startOfDay())) {
            throw ValidationException::withMessages(['first_day' => 'Choose today or a later day.']);
        }
        if ($from->diffInDays($until) >= self::MAX_DAYS_OFF) {
            throw ValidationException::withMessages(['last_day' => 'Add at most '.self::MAX_DAYS_OFF.' days at a time.']);
        }
        $startsAt = $from->utc();
        $endsAt = $until->addDay()->utc();

        return DB::transaction(function () use ($captain, $startsAt, $endsAt, $reason, $actor) {
            // The captain row first, then trips: the same lock order as CaptainOfferService.
            $locked = Captain::query()->whereKey($captain->getKey())->lockForUpdate()->firstOrFail();
            $trip = Booking::query()->where('captain_id', $locked->getKey())->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Hold])
                ->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->orderBy('starts_at')->first(['reference', 'starts_at']);
            if ($trip !== null) {
                throw ValidationException::withMessages(['first_day' => "You have trip {$trip->reference} on ".$trip->starts_at->setTimezone(config('app.display_timezone'))->format('M j').'. Give it back first, or call us.']);
            }
            if (CaptainUnavailability::query()->where('captain_id', $locked->getKey())->where('starts_at', '<', $endsAt)->where('ends_at', '>', $startsAt)->exists()) {
                throw ValidationException::withMessages(['first_day' => 'Some of these days are already marked off.']);
            }

            $off = new CaptainUnavailability;
            $off->forceFill([
                'captain_id' => $locked->getKey(),
                'starts_at' => $startsAt,
                'ends_at' => $endsAt,
                'reason' => filled($reason) ? mb_substr(trim((string) $reason), 0, 120) : null,
                'created_by' => $actor->getKey(),
            ])->save();
            $this->audit->record('captain.days_off_added', $locked, [], ['from' => $startsAt->toIso8601String(), 'until' => $endsAt->toIso8601String()], actor: $actor);

            return $off;
        });
    }

    public function removeDaysOff(CaptainUnavailability $off, User $actor): void
    {
        DB::transaction(function () use ($off, $actor) {
            $off->delete();
            $this->audit->record('captain.days_off_removed', $off->captain, ['from' => $off->starts_at->toIso8601String(), 'until' => $off->ends_at->toIso8601String()], [], actor: $actor);
        });
    }

    /**
     * The nightly license check (8.1): a captain is told 30 days before their license ends and when it ended (each
     * once per expiry date); the team is told when it ended.
     *
     * @return int notices sent
     */
    public function checkLicenses(?CarbonImmutable $now = null): int
    {
        $today = ($now ?? CarbonImmutable::now())->setTimezone(config('app.display_timezone'))->toDateString();
        $soonUntil = CarbonImmutable::parse($today, config('app.display_timezone'))->addDays(30)->toDateString();
        $sent = 0;

        $captains = Captain::query()->with('user')->whereNotNull('user_id')->where('application_status', CaptainApplicationStatus::Approved)
            ->where('is_active', true)->whereNotNull('license_expires_on')->whereDate('license_expires_on', '<=', $soonUntil)->get();
        foreach ($captains as $captain) {
            $date = $captain->license_expires_on->toDateString();
            $stage = $date < $today ? CaptainLicenseNotice::EXPIRED : CaptainLicenseNotice::EXPIRES_SOON;
            $key = $date.'|'.$stage;
            if ($captain->license_alert === $key) {
                continue;
            }
            $captain->forceFill(['license_alert' => $key])->save();
            $captain->user?->notify(new CaptainLicenseNotice($stage, $captain->license_expires_on->format('M j, Y')));
            if ($stage === CaptainLicenseNotice::EXPIRED) {
                $this->notifyTeam(new CaptainTeamAlert(CaptainTeamAlert::LICENSE_EXPIRED, captain: $captain));
            }
            $sent++;
        }

        return $sent;
    }

    /** A slug no other captain (Trash included) uses. */
    private function uniqueSlug(string $name): string
    {
        $base = Str::limit(Str::slug($name) ?: 'captain', 100, '');
        $slug = $base;
        for ($i = 2; Captain::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = $base.'-'.$i;
        }

        return $slug;
    }

    private function notifyTeam(object $notification): void
    {
        $business = (string) ($this->settings->all()['business_email'] ?? '');
        if ($business !== '') {
            Notification::route('mail', $business)->notify($notification);
        }
    }
}
