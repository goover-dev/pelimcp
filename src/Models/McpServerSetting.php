<?php

declare(strict_types=1);

namespace goover\McpServer\Models;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $server_id
 * @property bool $enabled
 * @property bool $read_only
 * @property int $max_tokens
 * @property array<int, string>|null $allowed_scopes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class McpServerSetting extends Model
{
    protected $table = 'mcp_server_settings';

    protected $fillable = [
        'server_id',
        'enabled',
        'read_only',
        'max_tokens',
        'allowed_scopes',
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'enabled' => 'boolean',
            'read_only' => 'boolean',
            'max_tokens' => 'integer',
            'allowed_scopes' => 'array',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
