<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use App\Models\Backup;
use App\Models\Database;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Plugin;
use App\Models\Schedule;
use App\Models\Server;
use App\Models\ServerVariable;
use App\Models\User;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\Concerns\ExtendedMcpTools;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class McpToolRegistry
{
    use ExtendedMcpTools;

    public const MAX_FILE_BYTES = 524288; // 512 KiB

    public function __construct(
        protected McpSettingsStore $settings,
        protected McpTokenService $tokens,
    ) {}

    /**
     * Return all tools permitted for the given token and global/server settings.
     *
     * @return array<int, array<string, mixed>>
     */
    public function listForToken(McpToken $token): array
    {
        $global = $this->settings->all();
        $isCustomer = $token->isCustomerToken();
        $isReadOnly = $global['read_only_mode']
            || $token->read_only
            || ($isCustomer && $this->settings->isServerReadOnly((int) $token->server_id));
        $serverAllowedScopes = $isCustomer
            ? $this->tokens->allowedScopesForUserOnServer($token->user_id, (int) $token->server_id)
            : McpSettingsStore::ALL_SCOPES;

        $visible = [];
        foreach ($this->definitions() as $tool) {
            if ($isCustomer && $tool['admin_only']) {
                continue;
            }
            if (! in_array($tool['category'], $global['enabled_categories'], true)) {
                continue;
            }
            if (! $token->hasScope($tool['scope'])) {
                continue;
            }
            if ($isCustomer && ! in_array($tool['scope'], $serverAllowedScopes, true)) {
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
     * Execute a named tool after enforcing tenant, category, scope, and read-only checks.
     *
     * @param array<string, mixed> $arguments
     * @return array{data: mixed, summary: string}
     */
    public function execute(string $name, array $arguments, McpToken $token): array
    {
        $tool = null;
        foreach ($this->definitions() as $candidate) {
            if ($candidate['name'] === $name) {
                $tool = $candidate;

                break;
            }
        }

        if ($tool === null) {
            throw new InvalidArgumentException("Unknown MCP tool: {$name}");
        }

        $isCustomer = $token->isCustomerToken();
        if ($isCustomer && $tool['admin_only']) {
            throw new RuntimeException("Tool '{$name}' requires a panel-wide admin MCP token.");
        }

        $global = $this->settings->all();
        if (! in_array($tool['category'], $global['enabled_categories'], true)) {
            throw new RuntimeException("Tool category '{$tool['category']}' is disabled by an administrator.");
        }

        if (! $token->hasScope($tool['scope'])) {
            throw new RuntimeException("Token lacks required scope '{$tool['scope']}' for tool '{$name}'.");
        }

        if ($isCustomer) {
            $serverAllowed = $this->tokens->allowedScopesForUserOnServer($token->user_id, (int) $token->server_id);
            if (! in_array($tool['scope'], $serverAllowed, true)) {
                throw new RuntimeException("Scope '{$tool['scope']}' is not permitted for your account/server.");
            }
        }

        $isReadOnly = $global['read_only_mode']
            || $token->read_only
            || ($isCustomer && $this->settings->isServerReadOnly((int) $token->server_id));

        if ($isReadOnly && $tool['mutating']) {
            throw new RuntimeException("Tool '{$name}' is blocked because Read-Only mode is active.");
        }

        return match ($name) {
            'panel_overview' => $this->toolPanelOverview(),
            'get_mcp_audit_logs' => $this->toolGetAuditLogs($arguments),
            'list_servers' => $this->toolListServers($arguments, $token),
            'get_server' => $this->toolGetServer($arguments, $token),
            'get_server_resources' => $this->toolGetServerResources($arguments, $token),
            'send_power_action' => $this->toolSendPowerAction($arguments, $token),
            'send_console_command' => $this->toolSendConsoleCommand($arguments, $token),
            'list_server_files' => $this->toolListServerFiles($arguments, $token),
            'search_server_files' => $this->toolSearchServerFiles($arguments, $token),
            'read_server_file' => $this->toolReadServerFile($arguments, $token),
            'tail_server_file' => $this->toolTailServerFile($arguments, $token),
            'get_install_logs' => $this->toolGetInstallLogs($arguments, $token),
            'write_server_file' => $this->toolWriteServerFile($arguments, $token),
            'list_file_snapshots' => $this->toolListFileSnapshots($arguments, $token),
            'rollback_server_file' => $this->toolRollbackServerFile($arguments, $token),
            'create_directory' => $this->toolCreateDirectory($arguments, $token),
            'rename_server_file' => $this->toolRenameServerFile($arguments, $token),
            'delete_server_files' => $this->toolDeleteServerFiles($arguments, $token),
            'list_server_backups' => $this->toolListServerBackups($arguments, $token),
            'create_server_backup' => $this->toolCreateServerBackup($arguments, $token),
            'restore_server_backup' => $this->toolRestoreServerBackup($arguments, $token),
            'delete_server_backup' => $this->toolDeleteServerBackup($arguments, $token),
            'list_server_schedules' => $this->toolListServerSchedules($arguments, $token),
            'create_server_schedule' => $this->toolCreateServerSchedule($arguments, $token),
            'create_schedule_task' => $this->toolCreateScheduleTask($arguments, $token),
            'delete_server_schedule' => $this->toolDeleteServerSchedule($arguments, $token),
            'list_server_databases' => $this->toolListServerDatabases($arguments, $token),
            'get_server_startup' => $this->toolGetServerStartup($arguments, $token),
            'update_server_variable' => $this->toolUpdateServerVariable($arguments, $token),
            'list_server_allocations' => $this->toolListServerAllocations($arguments, $token),
            'update_server_build' => $this->toolUpdateServerBuild($arguments, $token),
            'create_server' => $this->toolCreateServer($arguments, $token),
            'suspend_server' => $this->toolSuspendServer($arguments, $token, true),
            'unsuspend_server' => $this->toolSuspendServer($arguments, $token, false),
            'reinstall_server' => $this->toolReinstallServer($arguments, $token),
            'list_server_modules' => $this->toolListServerModules($arguments, $token),
            'read_game_config' => $this->toolReadGameConfig($arguments, $token),
            'set_game_config_key' => $this->toolSetGameConfigKey($arguments, $token),
            'diagnose_game_server' => $this->toolDiagnoseGameServer($arguments, $token),
            'list_nodes' => $this->toolListNodes(),
            'get_node' => $this->toolGetNode($arguments),
            'list_node_allocations' => $this->toolListNodeAllocations($arguments),
            'list_eggs' => $this->toolListEggs($arguments),
            'get_egg' => $this->toolGetEgg($arguments),
            'import_egg' => $this->toolImportEgg($arguments),
            'list_users' => $this->toolListUsers($arguments),
            default => throw new InvalidArgumentException("Unhandled MCP tool: {$name}"),
        };
    }

    /**
     * @return array<int, array{
     *     name: string,
     *     category: string,
     *     scope: string,
     *     admin_only: bool,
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
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get a high-level summary of the Pelican Panel (server, node, egg, user counts, active plugins, PHP & Laravel versions).',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
            [
                'name' => 'get_mcp_audit_logs',
                'category' => 'panel',
                'scope' => 'panel:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read the most recent MCP server audit log entries.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25],
                    ],
                ],
            ],
            [
                'name' => 'list_servers',
                'category' => 'servers',
                'scope' => 'servers:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List game servers accessible to this token (all panel servers for admin tokens, or the single bound server for customer tokens).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string', 'description' => 'Filter servers by name or uuid_short substring.'],
                        'node_id' => ['type' => 'integer', 'description' => 'Filter by node ID (admin tokens).'],
                        'egg_id' => ['type' => 'integer', 'description' => 'Filter by egg ID (admin tokens).'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'get_server',
                'category' => 'servers',
                'scope' => 'servers:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed configuration, limits, allocations, node, and egg info for a server. Customer tokens may omit the server parameter.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server ID, uuid_short, or UUID (optional for customer server-scoped tokens).'],
                    ],
                ],
            ],
            [
                'name' => 'get_server_resources',
                'category' => 'servers',
                'scope' => 'servers:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Fetch live container state and resource utilization (CPU, RAM, disk, network, uptime) from Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server ID, uuid_short, or UUID (optional for customer tokens).'],
                    ],
                ],
            ],
            [
                'name' => 'send_power_action',
                'category' => 'power',
                'scope' => 'servers:power',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Send a power signal (start, stop, restart, kill) to a Pelican server via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['action'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server ID, uuid_short, or UUID (optional for customer tokens).'],
                        'action' => ['type' => 'string', 'enum' => ['start', 'stop', 'restart', 'kill']],
                    ],
                ],
            ],
            [
                'name' => 'send_console_command',
                'category' => 'console',
                'scope' => 'servers:console',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Send a command to a running server console via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['command'],
                    'properties' => [
                        'server' => ['type' => 'string', 'description' => 'Server ID, uuid_short, or UUID (optional for customer tokens).'],
                        'command' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                    ],
                ],
            ],
            [
                'name' => 'list_server_files',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List files and directories inside a server container volume via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'directory' => ['type' => 'string', 'default' => '/'],
                    ],
                ],
            ],
            [
                'name' => 'search_server_files',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Search files by name inside a server container volume via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['query'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'query' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 120],
                        'directory' => ['type' => 'string', 'default' => '/'],
                    ],
                ],
            ],
            [
                'name' => 'read_server_file',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read a text/config/log file from a server volume (max 512 KiB).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['path'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'path' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'tail_server_file',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read the last N lines of a large server log or text file (1-500 lines).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['path'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'path' => ['type' => 'string'],
                        'lines' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 500, 'default' => 100],
                    ],
                ],
            ],
            [
                'name' => 'get_install_logs',
                'category' => 'servers',
                'scope' => 'servers:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Fetch the Wings installation script log for a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'write_server_file',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => true,
                'description' => 'Write or overwrite a text/config file (max 512 KiB). Automatically creates a rollback snapshot and blocks protected/admin/binary files.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['path', 'content'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'path' => ['type' => 'string'],
                        'content' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'list_file_snapshots',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List automatic file snapshots saved before previous write_server_file operations.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'default' => 20],
                    ],
                ],
            ],
            [
                'name' => 'rollback_server_file',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Restore a server file to a previously saved snapshot by snapshot_id.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['snapshot_id'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'snapshot_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'create_directory',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Create a new directory inside a server container volume.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'directory' => ['type' => 'string', 'default' => '/'],
                        'name' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'rename_server_file',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Rename or move a file inside a server volume (protected/admin/binary files blocked).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['from', 'to'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'directory' => ['type' => 'string', 'default' => '/'],
                        'from' => ['type' => 'string'],
                        'to' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'delete_server_files',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Delete files inside a server volume (protected/admin/binary files blocked).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['files'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'directory' => ['type' => 'string', 'default' => '/'],
                        'files' => ['type' => 'array', 'items' => ['type' => 'string']],
                    ],
                ],
            ],
            [
                'name' => 'list_server_backups',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List backups recorded for a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'create_server_backup',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Initiate a new server backup via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'name' => ['type' => 'string', 'maxLength' => 191],
                        'ignored_files' => ['type' => 'array', 'items' => ['type' => 'string']],
                        'is_locked' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'restore_server_backup',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Restore a server from a recorded backup UUID via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['backup_uuid'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'backup_uuid' => ['type' => 'string'],
                        'truncate' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'delete_server_backup',
                'category' => 'backups',
                'scope' => 'servers:backups',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Delete an unlocked server backup via Wings.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['backup_uuid'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'backup_uuid' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'list_server_schedules',
                'category' => 'schedules',
                'scope' => 'servers:schedules',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List scheduled tasks (cron expressions, status, tasks) configured on a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'create_server_schedule',
                'category' => 'schedules',
                'scope' => 'servers:schedules',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Create a new cron schedule on a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 191],
                        'minute' => ['type' => 'string', 'default' => '0'],
                        'hour' => ['type' => 'string', 'default' => '4'],
                        'day_of_month' => ['type' => 'string', 'default' => '*'],
                        'month' => ['type' => 'string', 'default' => '*'],
                        'day_of_week' => ['type' => 'string', 'default' => '*'],
                        'is_active' => ['type' => 'boolean', 'default' => true],
                        'only_when_online' => ['type' => 'boolean', 'default' => true],
                    ],
                ],
            ],
            [
                'name' => 'create_schedule_task',
                'category' => 'schedules',
                'scope' => 'servers:schedules',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Append a command, power, or backup task to an existing server schedule (Anti-Cheat Guard enforced on commands).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['schedule_id', 'action', 'payload'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'schedule_id' => ['type' => 'integer'],
                        'action' => ['type' => 'string', 'enum' => ['command', 'power', 'backup']],
                        'payload' => ['type' => 'string'],
                        'time_offset' => ['type' => 'integer', 'minimum' => 0, 'maximum' => 900, 'default' => 0],
                        'continue_on_failure' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'delete_server_schedule',
                'category' => 'schedules',
                'scope' => 'servers:schedules',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Delete a schedule and its tasks from a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['schedule_id'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'schedule_id' => ['type' => 'integer'],
                    ],
                ],
            ],
            [
                'name' => 'list_server_databases',
                'category' => 'databases',
                'scope' => 'servers:databases',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List databases provisioned for a server (host, port, database name, username — never returns passwords).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'get_server_startup',
                'category' => 'startup',
                'scope' => 'servers:startup',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Inspect a server startup command, Docker image, and user-viewable Egg environment variables.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'update_server_variable',
                'category' => 'startup',
                'scope' => 'servers:startup',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Update a user-editable Egg environment variable on a server.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['env_variable', 'value'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'env_variable' => ['type' => 'string', 'description' => 'Exact Egg environment variable key (e.g. MAX_PLAYERS).'],
                        'value' => ['type' => 'string', 'description' => 'New value to assign.'],
                    ],
                ],
            ],
            [
                'name' => 'list_server_allocations',
                'category' => 'network',
                'scope' => 'servers:network',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List IP/port allocations assigned to a server (including primary flag and notes).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'update_server_build',
                'category' => 'servers',
                'scope' => 'servers:admin',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Update server resource limits (memory, swap, disk, io, cpu, backup/database/allocation limits) and sync Wings (Admin only).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'memory' => ['type' => 'integer', 'minimum' => 0],
                        'swap' => ['type' => 'integer', 'minimum' => 0],
                        'disk' => ['type' => 'integer', 'minimum' => 0],
                        'io' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 1000],
                        'cpu' => ['type' => 'integer', 'minimum' => 0],
                        'backup_limit' => ['type' => 'integer', 'minimum' => 0],
                        'database_limit' => ['type' => 'integer', 'minimum' => 0],
                        'allocation_limit' => ['type' => 'integer', 'minimum' => 0],
                    ],
                ],
            ],
            [
                'name' => 'suspend_server',
                'category' => 'servers',
                'scope' => 'servers:admin',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => true,
                'description' => 'Suspend a server and sync status to Wings (Admin only).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'unsuspend_server',
                'category' => 'servers',
                'scope' => 'servers:admin',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Unsuspend a server and sync status to Wings (Admin only).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'reinstall_server',
                'category' => 'servers',
                'scope' => 'servers:admin',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => true,
                'idempotent' => false,
                'description' => 'Trigger a server reinstall via Wings (Admin only).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['server'],
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'create_server',
                'category' => 'servers',
                'scope' => 'servers:admin',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Create a new Pelican server from an installed Egg and trigger Wings installation (Admin only). Auto-selects a free allocation on node_id if allocation_id is omitted.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['name'],
                    'properties' => [
                        'name' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 191, 'description' => 'Display name for the new server.'],
                        'description' => ['type' => 'string', 'maxLength' => 500],
                        'egg_id' => ['type' => 'integer', 'description' => 'Target Egg ID (provide egg_id or egg_uuid).'],
                        'egg_uuid' => ['type' => 'string', 'description' => 'Target Egg UUID (alternative to egg_id).'],
                        'owner_id' => ['type' => 'integer', 'description' => 'Owner user ID (defaults to token owner or first admin).'],
                        'node_id' => ['type' => 'integer', 'description' => 'Node ID (required unless allocation_id is provided).'],
                        'allocation_id' => ['type' => 'integer', 'description' => 'Specific unassigned primary Allocation ID (optional; auto-picks a free port on node_id if omitted).'],
                        'ip' => ['type' => 'string', 'description' => 'Optional IP filter when auto-picking a free allocation on node_id.'],
                        'port' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 65535, 'description' => 'Optional preferred port when auto-picking a free allocation.'],
                        'additional_allocations' => ['type' => 'array', 'items' => ['type' => 'integer'], 'description' => 'Optional additional unassigned allocation IDs.'],
                        'docker_image' => ['type' => 'string', 'description' => 'Optional Docker image override (defaults to first image on the Egg).'],
                        'startup' => ['type' => 'string', 'description' => 'Optional startup command override (defaults to first startup command on the Egg).'],
                        'environment' => ['type' => 'object', 'additionalProperties' => ['type' => 'string'], 'description' => 'Egg environment variable overrides (merged with Egg defaults).'],
                        'memory' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Memory limit in MB (0 = unlimited).'],
                        'swap' => ['type' => 'integer', 'minimum' => -1, 'default' => 0],
                        'disk' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'Disk limit in MB (0 = unlimited).'],
                        'io' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 1000, 'default' => 500],
                        'cpu' => ['type' => 'integer', 'minimum' => 0, 'default' => 0, 'description' => 'CPU limit in percent (0 = unlimited).'],
                        'database_limit' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                        'allocation_limit' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                        'backup_limit' => ['type' => 'integer', 'minimum' => 0, 'default' => 0],
                        'start_on_completion' => ['type' => 'boolean', 'default' => true],
                        'skip_scripts' => ['type' => 'boolean', 'default' => false],
                    ],
                ],
            ],
            [
                'name' => 'list_server_modules',
                'category' => 'servers',
                'scope' => 'servers:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List uploaded game modules automatically matched to this server (structured configs, log paths, and prompts).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['server' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'read_game_config',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Read and parse a structured game config file defined by an installed game module (secret keys are redacted).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['config_id'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'module_id' => ['type' => 'string', 'description' => 'Optional module ID (e.g. minecraft).'],
                        'config_id' => ['type' => 'string', 'description' => 'Config ID defined by the module (e.g. server_properties).'],
                    ],
                ],
            ],
            [
                'name' => 'set_game_config_key',
                'category' => 'files',
                'scope' => 'servers:files:write',
                'admin_only' => false,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Safely update a single key in a module-defined game config (creates rollback snapshot, blocks protected/readonly keys).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['config_id', 'key', 'value'],
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'module_id' => ['type' => 'string'],
                        'config_id' => ['type' => 'string'],
                        'key' => ['type' => 'string'],
                        'value' => ['type' => 'string'],
                    ],
                ],
            ],
            [
                'name' => 'diagnose_game_server',
                'category' => 'files',
                'scope' => 'servers:files:read',
                'admin_only' => false,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Collect recent log tails defined by the matched game module(s) for structured AI troubleshooting.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'server' => ['type' => 'string'],
                        'lines' => ['type' => 'integer', 'minimum' => 10, 'maximum' => 200, 'default' => 80],
                    ],
                ],
            ],
            [
                'name' => 'list_nodes',
                'category' => 'nodes',
                'scope' => 'nodes:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List all Wings nodes with capacity, maintenance status, and server count (never exposes daemon tokens).',
                'inputSchema' => ['type' => 'object', 'properties' => (object) []],
            ],
            [
                'name' => 'get_node',
                'category' => 'nodes',
                'scope' => 'nodes:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed capacity and allocation summary for a specific node by ID or UUID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['node'],
                    'properties' => ['node' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'list_node_allocations',
                'category' => 'nodes',
                'scope' => 'nodes:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List IP/port allocations on a Wings node (defaults to unassigned/free allocations only).',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['node'],
                    'properties' => [
                        'node' => ['type' => 'string', 'description' => 'Node ID or UUID.'],
                        'unassigned_only' => ['type' => 'boolean', 'default' => true],
                        'ip' => ['type' => 'string', 'description' => 'Optional IP address filter.'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 200, 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'import_egg',
                'category' => 'eggs',
                'scope' => 'eggs:write',
                'admin_only' => true,
                'mutating' => true,
                'destructive' => false,
                'idempotent' => false,
                'description' => 'Import a new Pelican/Pterodactyl Egg from a public HTTPS URL or raw YAML/JSON content, or update an existing Egg in place (Admin only, SSRF-protected).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'url' => ['type' => 'string', 'description' => 'Public HTTPS URL to a .yaml, .yml, or .json Egg file.'],
                        'content' => ['type' => 'string', 'description' => 'Raw YAML or JSON Egg content (alternative to url).'],
                        'format' => ['type' => 'string', 'enum' => ['yaml', 'json'], 'default' => 'yaml', 'description' => 'Format when using content.'],
                        'egg_id' => ['type' => 'integer', 'description' => 'Optional existing Egg ID to update in place instead of creating a new Egg.'],
                        'egg_uuid' => ['type' => 'string', 'description' => 'Optional existing Egg UUID to update in place.'],
                    ],
                ],
            ],
            [
                'name' => 'list_eggs',
                'category' => 'eggs',
                'scope' => 'eggs:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List installed Pelican Eggs with UUID, author, tags, Docker images, and server counts.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string'],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 150, 'default' => 50],
                    ],
                ],
            ],
            [
                'name' => 'get_egg',
                'category' => 'eggs',
                'scope' => 'eggs:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'Get detailed Egg metadata, Docker images, startup commands, and variables by ID or UUID.',
                'inputSchema' => [
                    'type' => 'object',
                    'required' => ['egg'],
                    'properties' => ['egg' => ['type' => 'string']],
                ],
            ],
            [
                'name' => 'list_users',
                'category' => 'users',
                'scope' => 'users:read',
                'admin_only' => true,
                'mutating' => false,
                'destructive' => false,
                'idempotent' => true,
                'description' => 'List Pelican Panel users with safe field projection (never returns passwords, 2FA secrets, or tokens).',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => [
                        'search' => ['type' => 'string'],
                        'include_emails' => ['type' => 'boolean', 'default' => false],
                        'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 50],
                    ],
                ],
            ],
        ];
    }

    /** @return array{data: mixed, summary: string} */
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

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolGetAuditLogs(array $args): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 25)));
        $logs = McpAuditLog::query()
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (McpAuditLog $log): array => [
                'id' => $log->id,
                'server_id' => $log->server_id,
                'token_name' => $log->token_name,
                'method' => $log->method,
                'tool_name' => $log->tool_name,
                'status' => $log->status,
                'ip_address' => $log->ip_address,
                'duration_ms' => $log->duration_ms,
                'summary' => $log->summary,
                'created_at' => $log->created_at?->toIso8601String(),
            ])->all();

        return ['data' => ['count' => count($logs), 'logs' => $logs], 'summary' => 'Returned ' . count($logs) . ' audit log entries'];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServers(array $args, McpToken $token): array
    {
        $limit = max(1, min(100, (int) ($args['limit'] ?? 50)));
        $query = Server::query()->with(['node:id,name,fqdn', 'egg:id,name,uuid', 'allocation:id,ip,port,ip_alias']);

        if ($token->isCustomerToken()) {
            $query->where('id', (int) $token->server_id);
        } else {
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
            'limits' => ['memory_mb' => $s->memory, 'disk_mb' => $s->disk, 'cpu_percent' => $s->cpu],
        ])->all();

        return ['data' => ['count' => count($servers), 'servers' => $servers], 'summary' => 'Listed ' . count($servers) . ' servers'];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolGetServer(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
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

        return ['data' => $data, 'summary' => "Fetched server {$server->name} ({$server->uuid_short})"];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolGetServerResources(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);

        try {
            $details = app(DaemonServerRepository::class)->setServer($server)->getDetails(3);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to query Wings daemon for server resources: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'name' => $server->name, 'details' => $details],
            'summary' => "Fetched Wings resources for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolSendPowerAction(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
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
            'data' => ['server' => $server->uuid_short, 'name' => $server->name, 'action' => $action, 'dispatched' => true],
            'summary' => "Sent power action '{$action}' to {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolSendConsoleCommand(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $command = trim((string) ($args['command'] ?? ''));

        if ($command === '' || strlen($command) > 1000) {
            throw new InvalidArgumentException('Command must be between 1 and 1000 characters.');
        }

        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $command) === 1) {
            throw new InvalidArgumentException('Command contains disallowed control characters.');
        }

        // Permanently enforced multi-game Anti-Cheat Guard + optional admin & game-module custom rules
        $cfg = $this->settings->all();
        $blocked = array_merge($cfg['custom_blocked_commands'], app(GameModuleManager::class)->extraBlockedCommandsForServer($server));
        AntiCheatGuard::assertCommandAllowed($command, $blocked);

        try {
            $server->send($command);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to send console command to Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'name' => $server->name, 'sent' => true],
            'summary' => "Sent console command to {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerFiles(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $directory = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));

        try {
            $entries = app(DaemonFileRepository::class)->setServer($server)->getDirectory($directory);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to list directory '{$directory}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'directory' => $directory, 'count' => count($entries), 'entries' => $entries],
            'summary' => "Listed {$directory} on {$server->uuid_short} (" . count($entries) . ' entries)',
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolSearchServerFiles(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $query = trim((string) ($args['query'] ?? ''));
        $directory = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));

        if ($query === '' || strlen($query) > 120) {
            throw new InvalidArgumentException('Search query must be between 1 and 120 characters.');
        }

        try {
            $matches = app(DaemonFileRepository::class)->setServer($server)->search($query, $directory);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to search files on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'directory' => $directory, 'query' => $query, 'count' => count($matches), 'matches' => $matches],
            'summary' => "Searched '{$query}' in {$directory} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolReadServerFile(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $path = $this->sanitizeContainerPath((string) ($args['path'] ?? ''));
        if ($path === '/') {
            throw new InvalidArgumentException('A file path must be specified.');
        }

        try {
            $content = app(DaemonFileRepository::class)->setServer($server)->getContent($path, self::MAX_FILE_BYTES);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to read file '{$path}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'path' => $path, 'bytes' => strlen($content), 'content' => $content],
            'summary' => "Read {$path} on {$server->uuid_short} (" . strlen($content) . ' bytes)',
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolWriteServerFile(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $path = $this->sanitizeContainerPath((string) ($args['path'] ?? ''));
        if ($path === '/') {
            throw new InvalidArgumentException('A file path must be specified.');
        }

        $content = (string) ($args['content'] ?? '');
        if (strlen($content) > self::MAX_FILE_BYTES) {
            throw new InvalidArgumentException('File content exceeds the 512 KiB MCP safety limit.');
        }

        // Permanently enforced protected/admin/binary file guard + optional admin & game-module custom rules
        $cfg = $this->settings->all();
        $protected = array_merge($cfg['custom_protected_paths'], app(GameModuleManager::class)->extraProtectedPathsForServer($server));
        AntiCheatGuard::assertFileMutationAllowed($path, $protected);

        // Automatically snapshot previous file content before overwriting
        $this->saveFileSnapshot($server, $token, $path, $content);

        try {
            app(DaemonFileRepository::class)->setServer($server)->putContent($path, $content);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to write file '{$path}' on Wings: " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'path' => $path, 'bytes_written' => strlen($content), 'written' => true],
            'summary' => "Wrote {$path} on {$server->uuid_short} (" . strlen($content) . ' bytes)',
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerBackups(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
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
            'data' => ['server' => $server->uuid_short, 'count' => count($backups), 'backups' => $backups],
            'summary' => 'Listed ' . count($backups) . " backups for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolCreateServerBackup(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $name = trim((string) ($args['name'] ?? ('PeliMCP Backup ' . now()->format('Y-m-d H:i'))));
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
            'data' => ['server' => $server->uuid_short, 'backup_uuid' => $backup->uuid, 'name' => $backup->name, 'initiated' => true],
            'summary' => "Initiated backup '{$backup->name}' on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerSchedules(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $schedules = Schedule::query()
            ->where('server_id', $server->id)
            ->with('tasks')
            ->orderBy('id')
            ->get()
            ->map(fn (Schedule $s): array => [
                'id' => $s->id,
                'name' => $s->name,
                'cron' => [
                    'minute' => $s->cron_minute,
                    'hour' => $s->cron_hour,
                    'day_of_month' => $s->cron_day_of_month,
                    'month' => $s->cron_month,
                    'day_of_week' => $s->cron_day_of_week,
                ],
                'is_active' => (bool) $s->is_active,
                'is_processing' => (bool) $s->is_processing,
                'only_when_online' => (bool) $s->only_when_online,
                'last_run_at' => $s->last_run_at?->toIso8601String(),
                'next_run_at' => $s->next_run_at?->toIso8601String(),
                'tasks' => $s->tasks->map(fn ($t): array => [
                    'id' => $t->id,
                    'sequence_id' => $t->sequence_id,
                    'action' => $t->action,
                    'payload' => $t->payload,
                    'time_offset' => $t->time_offset,
                    'continue_on_failure' => (bool) $t->continue_on_failure,
                ])->all(),
            ])->all();

        return [
            'data' => ['server' => $server->uuid_short, 'count' => count($schedules), 'schedules' => $schedules],
            'summary' => 'Listed ' . count($schedules) . " schedules for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolCreateServerSchedule(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '' || mb_strlen($name) > 191) {
            throw new InvalidArgumentException('Schedule name must be between 1 and 191 characters.');
        }

        $schedule = Schedule::query()->create([
            'server_id' => $server->id,
            'name' => $name,
            'cron_minute' => (string) ($args['minute'] ?? '0'),
            'cron_hour' => (string) ($args['hour'] ?? '4'),
            'cron_day_of_month' => (string) ($args['day_of_month'] ?? '*'),
            'cron_month' => (string) ($args['month'] ?? '*'),
            'cron_day_of_week' => (string) ($args['day_of_week'] ?? '*'),
            'is_active' => (bool) ($args['is_active'] ?? true),
            'only_when_online' => (bool) ($args['only_when_online'] ?? true),
        ]);

        return [
            'data' => [
                'server' => $server->uuid_short,
                'schedule_id' => $schedule->id,
                'name' => $schedule->name,
                'created' => true,
            ],
            'summary' => "Created schedule '{$schedule->name}' (#{$schedule->id}) on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerDatabases(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $databases = Database::query()
            ->where('server_id', $server->id)
            ->with('host:id,name,host,port')
            ->orderBy('id')
            ->get()
            ->map(fn (Database $d): array => [
                'id' => $d->id,
                'database' => $d->database,
                'username' => $d->username,
                'remote' => $d->remote,
                'max_connections' => $d->max_connections,
                'host' => $d->host ? ['name' => $d->host->name, 'host' => $d->host->host, 'port' => $d->host->port] : null,
            ])->all();

        return [
            'data' => ['server' => $server->uuid_short, 'count' => count($databases), 'databases' => $databases],
            'summary' => 'Listed ' . count($databases) . " databases for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolGetServerStartup(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $server->load(['egg.variables', 'variables']);

        $currentValues = $server->variables->keyBy('variable_id');
        $variables = [];

        if ($server->egg) {
            foreach ($server->egg->variables as $eggVar) {
                if ($token->isCustomerToken() && ! $eggVar->user_viewable) {
                    continue;
                }
                $assigned = $currentValues->get($eggVar->id);
                $variables[] = [
                    'name' => $eggVar->name,
                    'env_variable' => $eggVar->env_variable,
                    'value' => $assigned ? $assigned->variable_value : $eggVar->default_value,
                    'default_value' => $eggVar->default_value,
                    'user_editable' => (bool) $eggVar->user_editable,
                    'rules' => $eggVar->rules,
                ];
            }
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'image' => $server->image,
                'startup' => $server->startup,
                'variables' => $variables,
            ],
            'summary' => "Fetched startup & " . count($variables) . " variables for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolUpdateServerVariable(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $key = trim((string) ($args['env_variable'] ?? ''));
        $value = (string) ($args['value'] ?? '');

        if ($key === '') {
            throw new InvalidArgumentException('env_variable is required.');
        }

        $server->load('egg.variables');
        $eggVar = $server->egg?->variables->firstWhere('env_variable', $key);
        if ($eggVar === null) {
            throw new InvalidArgumentException("Egg variable '{$key}' does not exist on server {$server->uuid_short}.");
        }

        if ($token->isCustomerToken() && ! $eggVar->user_editable) {
            throw new RuntimeException("Variable '{$key}' is not user-editable.");
        }

        ServerVariable::query()->updateOrCreate(
            ['server_id' => $server->id, 'variable_id' => $eggVar->id],
            ['variable_value' => $value],
        );

        return [
            'data' => ['server' => $server->uuid_short, 'env_variable' => $key, 'value' => $value, 'updated' => true],
            'summary' => "Updated variable '{$key}' on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerAllocations(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $server->load('allocations:id,server_id,ip,port,ip_alias,notes');

        $allocs = $server->allocations->map(fn ($a): array => [
            'id' => $a->id,
            'ip' => $a->ip_alias ?: $a->ip,
            'port' => $a->port,
            'is_primary' => $a->id === $server->allocation_id,
            'notes' => $a->notes,
        ])->all();

        return [
            'data' => ['server' => $server->uuid_short, 'count' => count($allocs), 'allocations' => $allocs],
            'summary' => 'Listed ' . count($allocs) . " allocations for {$server->uuid_short}",
        ];
    }

    /** @return array{data: mixed, summary: string} */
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

        return ['data' => ['count' => count($nodes), 'nodes' => $nodes], 'summary' => 'Listed ' . count($nodes) . ' nodes'];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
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

        return [
            'data' => [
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
            ],
            'summary' => "Fetched node {$node->name} (#{$node->id})",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListEggs(array $args): array
    {
        $limit = max(1, min(150, (int) ($args['limit'] ?? 50)));
        $query = Egg::query()->withCount('servers');
        if (! empty($args['search'])) {
            $query->where('name', 'like', '%' . (string) $args['search'] . '%');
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

        return ['data' => ['count' => count($eggs), 'eggs' => $eggs], 'summary' => 'Listed ' . count($eggs) . ' eggs'];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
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

        return [
            'data' => [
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
            ],
            'summary' => "Fetched egg {$egg->name} (#{$egg->id})",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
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

        return ['data' => ['count' => count($users), 'users' => $users], 'summary' => 'Listed ' . count($users) . ' users'];
    }

    /**
     * Resolve a server identifier while strictly enforcing customer token isolation.
     */
    protected function resolveServerForToken(string $identifier, McpToken $token): Server
    {
        $id = trim($identifier);

        if ($token->isCustomerToken()) {
            $boundServer = Server::query()->find((int) $token->server_id);
            if (! $boundServer instanceof Server) {
                throw new RuntimeException('Bound server no longer exists.');
            }

            if ($id !== '' && $id !== (string) $boundServer->id && $id !== $boundServer->uuid_short && $id !== $boundServer->uuid) {
                throw new RuntimeException("Cross-server access denied: this token is scoped exclusively to server '{$boundServer->uuid_short}'.");
            }

            return $boundServer;
        }

        if ($id === '') {
            throw new InvalidArgumentException('Server identifier is required for panel-wide admin tokens.');
        }

        $server = ctype_digit($id)
            ? Server::query()->find((int) $id)
            : Server::query()->where('uuid_short', $id)->orWhere('uuid', $id)->first();

        if (! $server instanceof Server) {
            throw new InvalidArgumentException("Server not found: {$id}");
        }

        return $server;
    }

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
