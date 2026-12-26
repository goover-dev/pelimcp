<?php

declare(strict_types=1);

namespace goover\McpServer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int|null $mcp_token_id
 * @property string|null $token_name
 * @property string $method
 * @property string|null $tool_name
 * @property string $status
 * @property string|null $ip_address
 * @property int $duration_ms
 * @property string|null $summary
 * @property Carbon|null $created_at
 */
class McpAuditLog extends Model
{
    public $timestamps = false;

    protected $table = 'mcp_audit_logs';

    protected $fillable = [
        'mcp_token_id',
        'server_id',
        'token_name',
        'method',
        'tool_name',
        'status',
        'ip_address',
        'duration_ms',
        'summary',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'duration_ms' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function token(): BelongsTo
    {
        return $this->belongsTo(McpToken::class, 'mcp_token_id');
    }
}
