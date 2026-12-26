<?php

declare(strict_types=1);

namespace goover\McpServer\Models;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string $token_prefix
 * @property string $token_hash
 * @property int|null $user_id
 * @property array<int, string> $scopes
 * @property array<int, string>|null $allowed_ips
 * @property int $rate_limit_per_minute
 * @property bool $read_only
 * @property bool $enabled
 * @property Carbon|null $last_used_at
 * @property string|null $last_used_ip
 * @property Carbon|null $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class McpToken extends Model
{
    protected $table = 'mcp_tokens';

    protected $fillable = [
        'name',
        'token_prefix',
        'token_hash',
        'user_id',
        'server_id',
        'scopes',
        'allowed_ips',
        'rate_limit_per_minute',
        'read_only',
        'enabled',
        'last_used_at',
        'last_used_ip',
        'expires_at',
    ];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'scopes' => 'array',
            'allowed_ips' => 'array',
            'rate_limit_per_minute' => 'integer',
            'read_only' => 'boolean',
            'enabled' => 'boolean',
            'last_used_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }

    public function isCustomerToken(): bool
    {
        return $this->server_id !== null;
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(McpAuditLog::class, 'mcp_token_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isActive(): bool
    {
        return $this->enabled && ! $this->isExpired();
    }

    public function hasScope(string $scope): bool
    {
        $scopes = is_array($this->scopes) ? $this->scopes : [];

        return in_array('*', $scopes, true) || in_array($scope, $scopes, true);
    }
}
