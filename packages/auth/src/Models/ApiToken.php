<?php

namespace Hop\Auth\Models;

use Hop\Auth\ApiLimits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * The shared api_tokens table: made and revoked at the hub, accepted by every
 * app. `scopes` limits what a key may do; `service` is the slug of the app that
 * made the key for itself, null for a key a person made. The column comes from
 * a hub migration, and everything here also works while it is missing.
 */
class ApiToken extends Model
{
    /** Scope => what it allows. Apps check with can('link:create') etc. */
    public const SCOPES = [
        'link:read' => 'Read short links and their stats',
        'link:create' => 'Create short links',
        'link:write' => 'Edit and delete short links',
        'bio:read' => 'Read bio pages',
        'bio:write' => 'Create, edit and delete bio pages',
        'pixel:read' => 'Read images and albums',
        'pixel:upload' => 'Upload images',
        'pixel:write' => 'Upload, edit and delete images',
    ];

    /** Scope => the other scopes it covers. */
    public const INCLUDES = ['pixel:write' => ['pixel:upload']];

    /** Scope prefixes a key must name: a key without scopes, made before scopes existed, does not cover them. */
    public const EXPLICIT = ['pixel'];

    protected $table = 'api_tokens';

    protected static ?string $userModel = null;

    protected $fillable = ['user_id', 'name', 'token', 'rate_limit', 'scopes', 'service', 'last_used_at', 'expires_at'];

    protected $hidden = ['token'];

    protected function casts(): array
    {
        return ['scopes' => 'array', 'last_used_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    /**
     * @param  int  $rateLimit  an hourly cap for this key alone, on top of the account's limits; ApiLimits::NO_OWN_LIMIT for none
     * @param  ?string  $service  the slug of the app that makes the key for itself (dropped while the column is missing)
     * @return array{model: static, plain_token: string}
     */
    public static function generate(int $userId, string $name, int $rateLimit = ApiLimits::NO_OWN_LIMIT, ?\DateTimeInterface $expiresAt = null, ?array $scopes = null, ?string $service = null): array
    {
        $plainToken = 'hlk_'.Str::random(40);
        $model = static::create([
            'user_id' => $userId,
            'name' => $name,
            'token' => hash('sha256', $plainToken),
            'rate_limit' => $rateLimit,
            'scopes' => $scopes,
            'expires_at' => $expiresAt,
        ] + ($service !== null && static::hasServiceColumn() ? ['service' => $service] : []));

        return ['model' => $model, 'plain_token' => $plainToken];
    }

    public static function findByPlainToken(string $plainToken): ?static
    {
        return static::where('token', hash('sha256', $plainToken))->first();
    }

    /** The keys that count towards the most an account may have: not expired, and made by a person. */
    public static function activeKeys(int $userId): Builder
    {
        return static::query()->where('user_id', $userId)
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->when(static::hasServiceColumn(), fn (Builder $q) => $q->whereNull('service'));
    }

    public static function hasServiceColumn(): bool
    {
        $model = new static;

        return $model->getConnection()->getSchemaBuilder()->hasColumn($model->getTable(), 'service');
    }

    /** The app that made this key for itself; null for a person's key, and while the column is missing. */
    public function serviceName(): ?string
    {
        return ($this->getAttributes()['service'] ?? null) ?: null;
    }

    public function isValid(): bool
    {
        return ! ($this->expires_at && $this->expires_at->isPast());
    }

    /**
     * Whether the key covers a scope: the scope itself, one that includes it, a "prefix:*" wildcard, or
     * (except for the EXPLICIT prefixes) "*" or no scopes at all.
     */
    public function can(string $scope): bool
    {
        $scopes = $this->scopes ?? [];
        [$prefix] = explode(':', $scope, 2);
        if (! in_array($prefix, self::EXPLICIT, true) && ($scopes === [] || in_array('*', $scopes, true))) {
            return true;
        }
        $covering = array_keys(array_filter(self::INCLUDES, fn (array $included) => in_array($scope, $included, true)));

        return array_intersect([$scope, $prefix.':*', ...$covering], $scopes) !== [];
    }

    public function markAsUsed(): void
    {
        $this->forceFill(['last_used_at' => now()])->saveQuietly();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(static::$userModel ?? config('hop-auth.user_model', 'App\\Models\\User'));
    }
}
