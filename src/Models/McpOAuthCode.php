<?php

declare(strict_types=1);

namespace goover\McpServer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $code_hash
 * @property string $client_id
 * @property int $user_id
 * @property int|null $server_id
 * @property array<int, string> $scopes
 * @property string $code_challenge
 * @property string $code_challenge_method
 * @property string $redirect_uri
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 */
class McpOAuthCode extends Model
{
    public $timestamps = false;

    protected $table = 'mcp_oauth_codes';

    protected $fillable = [
        'code_hash',
        'client_id',
        'user_id',
        'server_id',
        'scopes',
        'code_challenge',
        'code_challenge_method',
        'redirect_uri',
        'expires_at',
        'used_at',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'server_id' => 'integer',
            'scopes' => 'array',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}
