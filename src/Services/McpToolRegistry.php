<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use App\Models\Backup;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Plugin;
use App\Models\Server;
use App\Models\User;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpToken;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class McpToolRegistry
{
    public const MAX_FILE_BYTES = 524288; // 512 KiB

    public function __construct(
        protected McpSettingsStore $settings,
    ) {}

    /**
     * Return all tools permitted for the given token and global settings.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForToken(McpToken $token): array
    {
        $global = $this->settings->all();
        $isReadOnly = $global['read_only_mode'] || $token->read_only;

        $visible = [];
        foreach ($this->definitions() as $tool) {
            if (! in_array($tool['category'], $global['enabled_categories'], true)) {
                continue;
            }
            if (! $token->hasScope($tool['scope'])) {
                continue;
            }
            if ($isReadOnly && $tool['mutating']) {
                continue;
            }

            $visible[] = [
                'name' => $tool['name'],
                'description' => $tool['description'],
                'inputSchema' => $tool['inputSchema'],
                'annotations' => [
                    'readOnlyHint' => ! $tool['mutating'],
                    'destructiveHint' => $tool['destructive'],
                    'idempotentHint' => $tool['idempotent'],
                ],
            ];
        }

        return $visible;
    }

    /**
     * Execute a named tool after enforcing category, scope, and read-only checks.
     *
     * @param array<string, mixed> $arguments
     * @return array{data: mixed, summary: string}
     */
    public function execute(string $name, array $arguments, McpToken $token): array
    {
        $definitions = $this->definitions();
        $tool = null;
        foreach ($definitions as $candidate) {
            if ($candidate['name'] === $name) {
                $tool = $candidate;

                break;
            }
        }

        if ($tool === null) {
            throw new InvalidArgumentException("Unknown MCP tool: {$name}");
        }

        $global = $this->settings->all();
        if (! in_array($tool['category'], $global['enabled_categories'], true)) {
            throw new RuntimeException("Tool category '{$tool['category']}' is disabled by an administrator.");
        }

        if (! $token->hasScope($tool['scope'])) {
            throw new RuntimeException("Token lacks required scope '{$tool['scope']}' for tool '{$name}'.");
        }

        if (($global['read_only_mode'] || $token->read_only) && $tool['mutating']) {
            throw new RuntimeException("Tool '{$name}' is blocked because Read-Only mode is active.");
        }

        return match ($name) {
            'panel_overview' => $this->toolPanelOverview(),
            'get_mcp_audit_logs' => $this->toolGetAuditLogs($arguments),
            'list_servers' => $this->toolListServers($arguments),
            'get_server' => $this->toolGetServer($arguments),
            'get_server_resources' => $this->toolGetServerResources($arguments),
            'send_power_action' => $this->toolSendPowerAction($arguments),
            'send_console_command' => $this->toolSendConsoleCommand($arguments),
            'list_server_files' => $this->toolListServerFiles($arguments),
            'read_server_file' => $this->toolReadServerFile($arguments),
            'write_server_file' => $this->toolWriteServerFile($arguments),
            'list_server_backups' => $this->toolListServerBackups($arguments),
            'create_server_backup' => $this->toolCreateServerBackup($arguments),
            'list_nodes' => $this->toolListNodes(),
            'get_node' => $this->toolGetNode($arguments),
            'list_eggs' => $this->toolListEggs($arguments),
            'get_egg' => $this->toolGetEgg($arguments),
            'list_users' => $this->toolListUsers($arguments),
            default => throw new InvalidArgumentException("Unhandled MCP tool: {$name}"),
        };
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     category: string,
     *     scope: string,
     *     mutating: bool,
     *     destructive: bool,
     *     idempotent: bool,
     *     description: string,
     *     inputSchema: array<string, mixed>
     * }>
     */
    protected function definitions(): array
    {
        return [
            [
                'name' => 'panel_overview',
                'category' => 'panel',
                'scope' => 'panel:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get a high-level summary of the Pelican Panel (server, node, egg, user counts, active plugins, PHP & Laravel versions).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'get_mcp_audit_logs',
                'category' => 'panel',
                'scope' => 'panel:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read the most recent MCP server audit log entries.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25, 'description' => 'Maximum number of audit log entries to return.'],
                    ],
                ],
            ],
            [
                'name' => 'list_servers',
                'category' => 'servers',
                'scope' => 'servers:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List game servers managed by Pelican Panel with optional search, node, or egg filters.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Filter servers by name or uuid_short substring.'],
                        'node_id' => ['type' => 'integer', 'description' => 'Filter by node ID.'],
                        'egg_id' => ['type' => 'integer', 'description' => 'Filter by egg ID.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'get_server',
                'category' => 'servers',
                'scope' => 'servers:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed configuration, limits, allocations, node, and egg info for a server by ID, uuid_short, or UUID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short (e.g. a1b2c3d4), or full UUID.'],
                    ],
                ],
            ],
            [
                'name' => 'get_server_resources',
                'category' => 'servers',
                'scope' => 'servers:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Fetch live container state and resource utilization (CPU, RAM, disk, network, uptime) from Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                    ],
                ],
            ],
            [
                'name' => 'send_power_action',
                'category' => 'power',
                'scope' => 'servers:power',
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Send a power signal (start, stop, restart, kill) to a Pelican server via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server', 'action'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'action' => ['type' => 'string', 'enum' => ['start', 'stop', 'restart', 'kill'], 'description' => 'Power signal to send.'],
                    ],
                ],
            ],
            [
                'name' => 'send_console_command',
                'category' => 'console',
                'scope' => 'servers:console',
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Send a command to a running server console via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server', 'command'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'command' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'Console command string to execute.'],
                    ],
                ],
            ],
            [
                'name' => 'list_server_files',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List files and directories inside a server container volume via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'directory' => ['type' => 'string', 'default' => '/', 'description' => 'Directory path relative to /home/container (default "/").'],
                    ],
                ],
            ],
            [
                'name' => 'read_server_file',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read a text/config/log file from a server volume (max 512 KiB).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server', 'path'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'path' => ['type' => 'string', 'description' => 'File path relative to /home/container (e.g. "/server.properties").'],
                    ],
                ],
            ],
            [
                'name' => 'write_server_file',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'mutating' => true,
                'destructive' => true,
                'idempotent' => true,
                'description' => 'Write or overwrite a text/config file inside a server volume (max 512 KiB).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server', 'path', 'content'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'path' => ['type' => 'string', 'description' => 'File path relative to /home/container.'],
                        'content' => ['type' => 'string', 'description' => 'Full UTF-8 text content to write.'],
                    ],
                ],
            ],
            [
                'name' => 'list_server_backups',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List backups recorded for a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                    ],
                ],
            ],
            [
                'name' => 'create_server_backup',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Initiate a new server backup via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server numeric ID, uuid_short, or full UUID.'],
                        'name' => ['type' => 'string', 'maxLength' => 191, 'description' => 'Optional human-readable backup name.'],
                        'ignored_files' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional list of paths/globs to exclude.'],
                        'is_locked' => ['type' => 'boolean', 'default' => false, 'description' => 'Lock backup against automatic deletion.'],
                    ],
                ],
            ],
            [
                'name' => 'list_nodes',
                'category' => 'nodes',
                'scope' => 'nodes:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List all Wings nodes with capacity, maintenance status, and server count (never exposes daemon tokens).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => (object) [],
                ],
            ],
            [
                'name' => 'get_node',
                'category' => 'nodes',
                'scope' => 'nodes:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed capacity and allocation summary for a specific node by ID or UUID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['node'],
                    'properties' => [
                        'node' => ['type' => 'string', 'description' => 'Node numeric ID or UUID.'],
                    ],
                ],
            ],
            [
                'name' => 'list_eggs',
                'category' => 'eggs',
                'scope' => 'eggs:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List installed Pelican Eggs with UUID, author, tags, Docker images, and server counts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Filter eggs by name or tag.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 150, 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'get_egg',
                'category' => 'eggs',
                'scope' => 'eggs:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed Egg metadata, Docker images, startup commands, and variables by ID or UUID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['egg'],
                    'properties' => [
                        'egg' => ['type' => 'string', 'description' => 'Egg numeric ID or UUID.'],
                    ],
                ],
            ],
            [
                'name' => 'list_users',
                'category' => 'users',
                'scope' => 'users:read',
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List Pelican Panel users with safe field projection (never returns passwords, 2FA secrets, or tokens).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Filter by username.'],
                        'include_emails' => ['type' => 'boolean', 'default' => false, 'description' => 'Explicitly include email addresses (disabled by default for privacy).'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array{data: mixed, summary: string}
     */
    protected function toolPanelOverview(): array
    {
        $plugins = Schema::hasTable('plugins')
            ? Plugin::query()->get(['id', 'name', 'version', 'status'])->map(fn (Plugin $p): array => [
                'id' => $p->id,
                'name' => $p->name,
                'version' => $p->version,
                'status' => is_object($p->status) && method_exists($p->status, 'value') ? $p->status->value : (string) $p->status,
            ])->all()
            : [];

        $data = [
            'app_name' => (string) config('app.name', 'Pelican'),
            'app_url' => (string) config('app.url', ''),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'counts' => [
                'servers' => Server::query()->count(),
                'nodes' => Node::query()->count(),
                'eggs' => Egg::query()->count(),
                'users' => User::query()->count(),
            ],
            'plugins' => $plugins,
        ];

        return [
            'data' => $data,
            'summary' => sprintf(
                'Overview: %d servers, %d nodes, %d eggs, %d users',
                $data['counts']['servers'],
                $data['counts']['nodes'],
                $data['counts']['eggs'],
                $data['counts']['users'],
            ),
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolGetAuditLogs(array $args): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $logs = McpAuditLog::query()
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (McpAuditLog $log): array => [
                'id' => $log->id,
                'token_name' => $log->token_name,
                'method' => $log->method,
                'tool_name' => $log->tool_name,
                'status' => $log->status,
                'ip_address' => $log->ip_address,
                'duration_ms' => $log->duration_ms,
                'summary' => $log->summary,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all();

        return [
            'data' => ['count' => count($logs), 'logs' => $logs],
            'summary' => 'Returned ' . count($logs) . ' audit log entries',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolListServers(array $args): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 50)));
        $query = Server::query()->with(['node:id,name,fqdn', 'egg:id,name,uuid', 'allocation:id,ip,port,ip_alias']);

        if (! empty($args['search'])) {
            $needle = '%' . (string) $args['search'] . '%';
            $query->where(function ($q) use ($needle): void {
                $q->where('name', 'like', $needle)
                    ->orWhere('uuid_short', 'like', $needle)
                    ->orWhere('uuid', 'like', $needle);
            });
        }
        if (! empty($args['node_id'])) {
            $query->where('node_id', (int) $args['node_id']);
        }
        if (! empty($args['egg_id'])) {
            $query->where('egg_id', (int) $args['egg_id']);
        }

        $servers = $query->orderBy('id')->limit($limit)->get()->map(fn (Server $s): array => [
            'id' => $s->id,
            'uuid_short' => $s->uuid_short,
            'uuid' => $s->uuid,
            'name' => $s->name,
            'status' => $s->status,
            'node' => $s->node ? ['id' => $s->node->id, 'name' => $s->node->name] : null,
            'egg' => $s->egg ? ['id' => $s->egg->id, 'name' => $s->egg->name] : null,
            'primary_allocation' => $s->allocation ? ($s->allocation->ip_alias ?: $s->allocation->ip) . ':' . $s->allocation->port : null,
            'limits' => [
                'memory_mb' => $s->memory,
                'disk_mb' => $s->disk,
                'cpu_percent' => $s->cpu,
            ],
        ])->all();

        return [
            'data' => ['count' => count($servers), 'servers' => $servers],
            'summary' => 'Listed ' . count($servers) . ' servers',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolGetServer(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $server->load(['node:id,name,fqdn,scheme', 'egg:id,name,uuid,author', 'allocations:id,server_id,ip,port,ip_alias,notes']);

        $data = [
            'id' => $server->id,
            'uuid_short' => $server->uuid_short,
            'uuid' => $server->uuid,
            'name' => $server->name,
            'description' => $server->description,
            'status' => $server->status,
            'image' => $server->image,
            'startup' => $server->startup,
            'limits' => [
                'memory_mb' => $server->memory,
                'swap_mb' => $server->swap,
                'disk_mb' => $server->disk,
                'io' => $server->io,
                'cpu_percent' => $server->cpu,
                'backup_limit' => $server->backup_limit,
                'database_limit' => $server->database_limit,
                'allocation_limit' => $server->allocation_limit,
            ],
            'node' => $server->node ? ['id' => $server->node->id, 'name' => $server->node->name, 'fqdn' => $server->node->fqdn] : null,
            'egg' => $server->egg ? ['id' => $server->egg->id, 'name' => $server->egg->name, 'uuid' => $server->egg->uuid] : null,
            'allocations' => $server->allocations->map(fn ($a): array => [
                'id' => $a->id,
                'ip' => $a->ip_alias ?: $a->ip,
                'port' => $a->port,
                'primary' => $a->id === $server->allocation_id,
                'notes' => $a->notes,
            ])->all(),
        ];

        return [
            'data' => $data,
            'summary' => "Fetched server {$server->name} ({$server->uuid_short})",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolGetServerResources(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));

        try {
            $details = app(DaemonServerRepository::class)->setServer($server)->getDetails(3);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to query Wings daemon for server resources: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'name' => $server->name,
                'details' => $details,
            ],
            'summary' => "Fetched Wings resources for {$server->uuid_short}",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolSendPowerAction(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $action = strtolower(trim((string) ($args['action'] ?? '')));

        if (! in_array($action, ['start', 'stop', 'restart', 'kill'], true)) {
            throw new InvalidArgumentException("Invalid power action '{$action}'. Must be one of: start, stop, restart, kill.");
        }

        try {
            app(DaemonServerRepository::class)->setServer($server)->power($action);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to send power action '{$action}' to Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'name' => $server->name,
                'action' => $action,
                'dispatched' => true,
            ],
            'summary' => "Sent power action '{$action}' to {$server->uuid_short}",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolSendConsoleCommand(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $command = trim((string) ($args['command'] ?? ''));

        if ($command === '' || strlen($command) > 1000) {
            throw new InvalidArgumentException('Command must be between 1 and 1000 characters.');
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $command) === 1) {
            throw new InvalidArgumentException('Command contains disallowed control characters.');
        }

        try {
            $server->send($command);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to send console command to Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'name' => $server->name,
                'sent' => true,
            ],
            'summary' => "Sent console command to {$server->uuid_short}",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolListServerFiles(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $directory = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));

        try {
            $entries = app(DaemonFileRepository::class)->setServer($server)->getDirectory($directory);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to list directory '{$directory}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'directory' => $directory,
                'count' => count($entries),
                'entries' => $entries,
            ],
            'summary' => "Listed {$directory} on {$server->uuid_short} (" . count($entries) . ' entries)',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolReadServerFile(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $path = $this->sanitizeContainerPath((string) ($args['path'] ?? ''));
        if ($path === '/') {
            throw new InvalidArgumentException('A file path must be specified.');
        }

        try {
            $content = app(DaemonFileRepository::class)
                ->setServer($server)
                ->getContent($path, self::MAX_FILE_BYTES);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to read file '{$path}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'path' => $path,
                'bytes' => strlen($content),
                'content' => $content,
            ],
            'summary' => "Read {$path} on {$server->uuid_short} (" . strlen($content) . ' bytes)',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolWriteServerFile(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $path = $this->sanitizeContainerPath((string) ($args['path'] ?? ''));
        if ($path === '/') {
            throw new InvalidArgumentException('A file path must be specified.');
        }

        $content = (string) ($args['content'] ?? '');
        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('File content exceeds the 512 KiB MCP safety limit.');
        }

        try {
            app(DaemonFileRepository::class)->setServer($server)->putContent($path, $content);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to write file '{$path}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'path' => $path,
                'bytes_written' => strlen($content),
                'written' => true,
            ],
            'summary' => "Wrote {$path} on {$server->uuid_short} (" . strlen($content) . ' bytes)',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolListServerBackups(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $backups = Backup::query()
            ->where('server_id', $server->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (Backup $b): array => [
                'uuid' => $b->uuid,
                'name' => $b->name,
                'is_successful' => (bool) $b->is_successful,
                'is_locked' => (bool) $b->is_locked,
                'bytes' => (int) $b->bytes,
                'completed_at' => $b->completed_at?->toIso8601String(),
                'created_at' => $b->created_at?->toIso8601String(),
            ])->all();

        return [
            'data' => [
                'server' => $server->uuid_short,
                'count' => count($backups),
                'backups' => $backups,
            ],
            'summary' => "Listed " . count($backups) . " backups for {$server->uuid_short}",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolCreateServerBackup(array $args): array
    {
        $server = $this->findServer((string) ($args['server'] ?? ''));
        $name = trim((string) ($args['name'] ?? ('MCP Backup ' . now()->format('Y-m-d H:i'))));
        $ignored = is_array($args['ignored_files'] ?? null)
            ? array_values(array_map('strval', $args['ignored_files']))
            : [];
        $isLocked = (bool) ($args['is_locked'] ?? false);

        $backup = new Backup();
        $backup->uuid = (string) Str::uuid();
        $backup->server_id = $server->id;
        $backup->name = mb_substr($name, 0, 191);
        $backup->ignored_files = $ignored;
        $backup->is_locked = $isLocked;
        $backup->disk = (string) config('backups.default', 'wings');
        $backup->save();

        try {
            app(DaemonBackupRepository::class)->setServer($server)->create($backup);
        } catch (Throwable $e) {
            $backup->delete();

            throw new RuntimeException('Failed to initiate backup on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'backup_uuid' => $backup->uuid,
                'name' => $backup->name,
                'initiated' => true,
            ],
            'summary' => "Initiated backup '{$backup->name}' on {$server->uuid_short}",
        ];
    }

    /**
     * @return array{data: mixed, summary: string}
     */
    protected function toolListNodes(): array
    {
        $nodes = Node::query()
            ->withCount('servers')
            ->orderBy('id')
            ->get()
            ->map(fn (Node $n): array => [
                'id' => $n->id,
                'uuid' => $n->uuid,
                'name' => $n->name,
                'fqdn' => $n->fqdn,
                'scheme' => $n->scheme,
                'public' => (bool) $n->public,
                'maintenance_mode' => (bool) $n->maintenance_mode,
                'memory_mb' => $n->memory,
                'disk_mb' => $n->disk,
                'servers_count' => $n->servers_count,
            ])->all();

        return [
            'data' => ['count' => count($nodes), 'nodes' => $nodes],
            'summary' => 'Listed ' . count($nodes) . ' nodes',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolGetNode(array $args): array
    {
        $identifier = trim((string) ($args['node'] ?? ''));
        $node = ctype_digit($identifier)
            ? Node::query()->find((int) $identifier)
            : Node::query()->where('uuid', $identifier)->first();

        if (! $node instanceof Node) {
            throw new InvalidArgumentException("Node not found: {$identifier}");
        }

        $node->loadCount(['servers', 'allocations']);

        $data = [
            'id' => $node->id,
            'uuid' => $node->uuid,
            'name' => $node->name,
            'description' => $node->description,
            'fqdn' => $node->fqdn,
            'scheme' => $node->scheme,
            'behind_proxy' => (bool) $node->behind_proxy,
            'maintenance_mode' => (bool) $node->maintenance_mode,
            'memory_mb' => $node->memory,
            'memory_overallocate' => $node->memory_overallocate,
            'disk_mb' => $node->disk,
            'disk_overallocate' => $node->disk_overallocate,
            'daemon_listen' => $node->daemon_listen,
            'daemon_sftp' => $node->daemon_sftp,
            'servers_count' => $node->servers_count,
            'allocations_count' => $node->allocations_count,
        ];

        return [
            'data' => $data,
            'summary' => "Fetched node {$node->name} (#{$node->id})",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolListEggs(array $args): array
    {
        $limit = max(1, min(150, (int) ($args['limit'] ?? 50)));
        $query = Egg::query()->withCount('servers');

        if (! empty($args['search'])) {
            $needle = '%' . (string) $args['search'] . '%';
            $query->where('name', 'like', $needle);
        }

        $eggs = $query->orderBy('name')->limit($limit)->get()->map(fn (Egg $e): array => [
            'id' => $e->id,
            'uuid' => $e->uuid,
            'name' => $e->name,
            'author' => $e->author,
            'tags' => $e->tags ?? [],
            'docker_images' => $e->docker_images ?? [],
            'servers_count' => $e->servers_count,
        ])->all();

        return [
            'data' => ['count' => count($eggs), 'eggs' => $eggs],
            'summary' => 'Listed ' . count($eggs) . ' eggs',
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolGetEgg(array $args): array
    {
        $identifier = trim((string) ($args['egg'] ?? ''));
        $egg = ctype_digit($identifier)
            ? Egg::query()->find((int) $identifier)
            : Egg::query()->where('uuid', $identifier)->first();

        if (! $egg instanceof Egg) {
            throw new InvalidArgumentException("Egg not found: {$identifier}");
        }

        $egg->load('variables');

        $data = [
            'id' => $egg->id,
            'uuid' => $egg->uuid,
            'name' => $egg->name,
            'author' => $egg->author,
            'description' => $egg->description,
            'tags' => $egg->tags ?? [],
            'docker_images' => $egg->docker_images ?? [],
            'startup_commands' => $egg->startup_commands ?? [],
            'variables' => $egg->variables->map(fn ($v): array => [
                'name' => $v->name,
                'env_variable' => $v->env_variable,
                'default_value' => $v->default_value,
                'user_viewable' => (bool) $v->user_viewable,
                'user_editable' => (bool) $v->user_editable,
                'rules' => $v->rules,
            ])->all(),
        ];

        return [
            'data' => $data,
            'summary' => "Fetched egg {$egg->name} (#{$egg->id})",
        ];
    }

    /**
     * @param array<string, mixed> $args
     * @return array{data: mixed, summary: string}
     */
    protected function toolListUsers(array $args): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 50)));
        $includeEmails = (bool) ($args['include_emails'] ?? false);

        $query = User::query()->withCount('servers');
        if (! empty($args['search'])) {
            $query->where('username', 'like', '%' . (string) $args['search'] . '%');
        }

        $users = $query->orderBy('id')->limit($limit)->get()->map(function (User $u) use ($includeEmails): array {
            $row = [
                'id' => $u->id,
                'uuid' => $u->uuid,
                'username' => $u->username,
                'servers_count' => $u->servers_count,
                'created_at' => $u->created_at?->toIso8601String(),
            ];
            if ($includeEmails) {
                $row['email'] = $u->email;
            }

            return $row;
        })->all();

        return [
            'data' => ['count' => count($users), 'users' => $users],
            'summary' => 'Listed ' . count($users) . ' users',
        ];
    }

    protected function findServer(string $identifier): Server
    {
        $id = trim($identifier);
        if ($id === '') {
            throw new InvalidArgumentException('Server identifier is required.');
        }

        $server = ctype_digit($id)
            ? Server::query()->find((int) $id)
            : Server::query()->where('uuid_short', $id)->orWhere('uuid', $id)->first();

        if (! $server instanceof Server) {
            throw new InvalidArgumentException("Server not found: {$id}");
        }

        return $server;
    }

    /**
     * Prevent path traversal (..), null bytes, and control characters in container file paths.
     */
    protected function sanitizeContainerPath(string $rawPath): string
    {
        if (str_contains($rawPath, "\0") || preg_match('/[\x00-\x1F\x7F]/', $rawPath) === 1) {
            throw new InvalidArgumentException('Path contains disallowed control characters.');
        }

        $normalized = str_replace('\\', '/', trim($rawPath));
        $segments = explode('/', $normalized);
        $clean = [];

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.') {
                continue;
            }
            if ($segment === '..') {
                throw new InvalidArgumentException('Path traversal ("..") is not permitted.');
            }
            $clean[] = $segment;
        }

        return '/' . implode('/', $clean);
    }
}
