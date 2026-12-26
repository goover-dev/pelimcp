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
 * @property int|null $mcp_token_id
 * @property string|null $token_name
 * @property string $file_path
 * @property string $previous_content
 * @property int $previous_bytes
 * @property int $new_bytes
 * @property Carbon|null $created_at
 */
class McpFileSnapshot extends Model
{
    public $timestamps = false;

    protected $table = 'mcp_file_snapshots';

    protected $fillable = [
        'server_id',
        'mcp_token_id',
        'token_name',
        'file_path',
        'previous_content',
        'previous_bytes',
        'new_bytes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'server_id' => 'integer',
            'mcp_token_id' => 'integer',
            'previous_bytes' => 'integer',
            'new_bytes' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function server(): BelongsTo
    {
        return $this->belongsTo(Server::class);
    }
}
