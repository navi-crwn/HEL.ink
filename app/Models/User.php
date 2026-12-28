<?php

namespace App\Models;

use App\Jobs\SendHopEvent;
use App\Services\MailAllowance;
use App\Support\Avatar;
use Hop\Ui\Locales;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Contracts\Translation\HasLocalePreference;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * A HOP ID. The hub is the only app that writes to `users`; the other apps
 * read it (same database) and sign people in with the hub's SSO ticket.
 */
class User extends Authenticatable implements HasLocalePreference, MustVerifyEmail
{
    use HasFactory, Notifiable;

    public const ROLE_USER = 'user';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'name', 'email', 'password', 'google_id', 'avatar', 'bio', 'website', 'location', 'locale', 'timezone',
        'show_owner', 'role', 'status', 'last_login_ip', 'last_login_country', 'last_login_city',
        'last_login_provider', 'last_login_device', 'last_login_browser', 'last_login_at',
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
    ];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    protected $attributes = ['show_owner' => true, 'profile_version' => 1];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'email_proven_at' => 'datetime',
            'password_set_at' => 'datetime',
            'last_login_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'show_owner' => 'boolean',
            'profile_version' => 'integer',
        ];
    }

    /** Columns every HOP app keeps a copy of. */
    public const PROFILE_FIELDS = ['username', 'name', 'email', 'avatar', 'avatar_path', 'bio', 'website', 'location', 'locale', 'show_owner'];

    /** @var array{qr_codes?: list<string>, bio_uploads?: list<string>} */
    public array $deletedFiles = [];

    /** The random password usePlaceholderPassword made: saving it is not the person choosing one. */
    private ?string $placeholder = null;

    protected static function booted(): void
    {
        static::saving(function (User $user) {
            if ($user->isDirty('password')) {
                $user->password_set_at = blank($user->password) || $user->password === $user->placeholder ? null : now();
            }
        });
        // Profile changes bump profile_version and reach the apps; status changes
        // and deletions too. saveQuietly() (last_login_*) skips all of this.
        static::updating(function (User $user) {
            if ($user->isDirty(self::PROFILE_FIELDS)) {
                $user->profile_version = max(1, (int) $user->profile_version) + 1;
            }
        });
        static::updated(function (User $user) {
            if ($user->wasChanged(self::PROFILE_FIELDS)) {
                SendHopEvent::broadcast('profile.updated', $user->hopProfile());
            }
            if ($user->wasChanged('status')) {
                $user->announceStatus();
            }
        });
        static::deleted(function (User $user) {
            $payload = ['sub' => (string) $user->id, 'hop_id' => (string) $user->id, 'email' => $user->email];
            if ($user->deletedFiles !== []) {
                $payload += $user->deletedFiles;
            }
            SendHopEvent::broadcast('account.deleted', $payload);
        });
    }

    /** A random password nobody knows, for an account that signs in with Google. "Forgot your password" sets a real one. */
    public function usePlaceholderPassword(): static
    {
        $this->password = $this->placeholder = Hash::make(Str::random(64));

        return $this->forceFill(['password_set_at' => null]);
    }

    /** Does the person know a password for this account? Without a Google link there is no other way in. */
    public function hasOwnPassword(): bool
    {
        return filled($this->password) && ($this->password_set_at !== null || ! $this->google_id);
    }

    /** The right password was given: for accounts from before password_set_at. */
    public function notePassword(): void
    {
        if ($this->password_set_at === null) {
            $this->forceFill(['password_set_at' => now()])->saveQuietly();
        }
    }

    /** Tells every app the status this account has now. */
    public function announceStatus(): void
    {
        SendHopEvent::broadcast('account.status', ['sub' => (string) $this->id, 'hop_id' => (string) $this->id, 'status' => $this->status]);
    }

    /**
     * Takes a new username, keeping the old one on hold for other people. The person's own limit on changes
     * (Username::changesLeft) is checked where they ask for it, not here: an admin or a command may always rename.
     */
    public function changeUsername(string $username): void
    {
        if ($this->username !== null && $this->username !== $username) {
            UsernameHistory::create(['user_id' => $this->id, 'username' => $this->username, 'released_at' => now(), 'held' => UsernameHistory::earnsHold($this)]);
        }
        $this->username = $username;
    }

    /**
     * Was an address of this account ever confirmed? Then its two-factor belongs to the owner and stays, whoever proves
     * the present address. (email_proven_at: accounts that changed their address before a new one had to be confirmed first.)
     */
    public function provedAnAddress(): bool
    {
        return $this->hasVerifiedEmail() || $this->email_proven_at !== null;
    }

    /** The language of mails to this account; null keeps the language of the page that sends them. */
    public function preferredLocale(): ?string
    {
        return Locales::resolve($this->locale);
    }

    /** The "confirm your address" mail, within MailAllowance: sign-up and every resend end here. */
    public function sendEmailVerificationNotification(): void
    {
        if (MailAllowance::toAddress($this, $this->email) === null) {
            parent::sendEmailVerificationNotification();
        }
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function apiTokens(): HasMany
    {
        return $this->hasMany(ApiToken::class);
    }

    public function loginHistories(): HasMany
    {
        return $this->hasMany(LoginHistory::class);
    }

    /** Legal policy versions this account accepted (terms), see App\Support\Legal. */
    public function legalAcceptances(): HasMany
    {
        return $this->hasMany(LegalAcceptance::class);
    }

    public function activityLogs(): HasMany
    {
        return $this->hasMany(ActivityLog::class);
    }

    /**
     * Roles on HOP ID. Global roles (owner, admin, moderator, support) have no
     * app; "admin" scoped to an app makes someone admin of that app only.
     *
     * @return list<string> e.g. ["owner"], ["admin"], ["admin:pixelhop"]
     */
    public function roleNames(): array
    {
        $names = [];
        foreach ($this->roles as $r) {
            $names[] = $r->app_slug ? $r->role.':'.$r->app_slug : $r->role;
        }
        if (! in_array(Role::OWNER, $names, true) && $this->ownsThroughSuperadminEmail()) {
            $names[] = Role::OWNER;
        }

        return array_values(array_unique($names));
    }

    /**
     * SUPERADMIN_EMAIL still names the owner, so a fresh deploy never locks the owner out. It only counts
     * for a verified address, and only until an owner role exists (hop:owner): otherwise anyone who
     * registered that address first, without proving it is theirs, would become owner.
     */
    protected function ownsThroughSuperadminEmail(): bool
    {
        $superadminEmail = config('auth.superadmin_email');
        if (! $superadminEmail || strcasecmp((string) $this->email, (string) $superadminEmail) !== 0) {
            return false;
        }
        if (! $this->hasVerifiedEmail()) {
            return false;
        }

        return ! Role::query()->where('role', Role::OWNER)->whereNull('app_slug')->exists();
    }

    public function hasRole(string $role, ?string $app = null): bool
    {
        return in_array($app ? $role.':'.$app : $role, $this->roleNames(), true);
    }

    /** Holds any role (owner, admin, moderator, support, or an app-scoped one): the account may open Imperium. */
    public function hasAnyRole(): bool
    {
        return $this->roleNames() !== [];
    }

    public function isOwner(): bool
    {
        return $this->hasRole(Role::OWNER);
    }

    /** Admin of HOP (every app): owner or admin. */
    public function isAdmin(): bool
    {
        return $this->isOwner() || $this->hasRole(Role::ADMIN);
    }

    /** Admin of one app: global admin, or the app-scoped admin role. */
    public function isAdminOf(string $appSlug): bool
    {
        return $this->isAdmin() || $this->hasRole(Role::ADMIN, $appSlug);
    }

    /** @deprecated use isOwner(); kept while older code and tests say "superadmin". */
    public function isSuperAdmin(): bool
    {
        return $this->isOwner();
    }

    /**
     * The picture to show: uploaded here first, else the Google/external one.
     * Always absolute (see Avatar::url): the same value goes to the hub's own pages
     * and, in the SSO ticket and the profile API, to apps on other hosts.
     */
    public function avatarUrl(): ?string
    {
        return Avatar::url($this->avatar_path ?: $this->avatar);
    }

    /**
     * The profile every HOP app gets in the SSO ticket (ticket v2).
     *
     * @return array<string, mixed>
     */
    public function hopProfile(bool $requireVerifiedSession = true): array
    {
        $avatar = $this->avatarUrl() ?? '';

        return [
            'sub' => (string) $this->id,
            'hop_id' => (string) $this->id,
            'username' => $this->username,
            'name' => $this->name,
            'email' => $this->email,
            'avatar' => $avatar,
            'avatar_url' => $avatar,
            'bio' => (string) $this->bio,
            'website' => (string) $this->website,
            'location' => (string) $this->location,
            'locale' => (string) Locales::resolve($this->locale),
            'show_owner' => (bool) $this->show_owner,
            'roles' => $this->roleNames(),
            'status' => $this->status,
            'verified' => $this->hasVerifiedEmail(),
            'mfa' => $this->hasTwoFactor() && (! $requireVerifiedSession || session('2fa_verified') === true),
            'profile_version' => max(1, (int) $this->profile_version),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }

    public function hasTwoFactor(): bool
    {
        return (bool) ($this->two_factor_secret && $this->two_factor_confirmed_at);
    }

    /** @return list<string> the unused recovery codes; empty when there are none or they cannot be read (another APP_KEY) */
    public function recoveryCodes(): array
    {
        if (! $this->two_factor_recovery_codes) {
            return [];
        }
        try {
            $codes = json_decode(decrypt($this->two_factor_recovery_codes), true);
        } catch (\Throwable) {
            return [];
        }

        return is_array($codes) ? array_values(array_filter($codes, 'is_string')) : [];
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }
}
