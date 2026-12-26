<?php

declare(strict_types=1);

namespace goover\McpServer\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $client_id
 * @property string $client_name
 * @property array<int, string> $redirect_uris
 */
class McpOAuthClient extends Model
{
    protected $table = 'mcp_oauth_clients';

    protected $fillable = [
        'client_id',
        'client_name',
        'redirect_uris',
    ];

    protected function casts(): array
    {
        return [
            'redirect_uris' => 'array',
        ];
    }
}
