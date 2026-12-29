<?php

declare(strict_types=1);

namespace goover\McpServer\Services\Concerns;

use App\Enums\EggFormat;
use App\Models\Allocation;
use App\Models\Backup;
use App\Models\Egg;
use App\Models\Node;
use App\Models\Schedule;
use App\Models\Task;
use App\Models\User;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use App\Services\Eggs\Sharing\EggImporterService;
use App\Services\Servers\ServerCreationService;
use goover\McpServer\Models\McpFileSnapshot;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\AntiCheatGuard;
use goover\McpServer\Services\GameConfigParser;
use goover\McpServer\Services\GameModuleManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

trait ExtendedMcpTools
{
    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListServerModules(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $matched = app(GameModuleManager::class)->matchServer($server);

        $summary = array_map(static fn (array $m): array => [
            'id' => $m['id'],
            'name' => $m['name'],
            'version' => $m['version'],
            'description' => $m['description'] ?? '',
            'configs' => array_map(static fn (array $c): array => [
                'id' => $c['id'],
                'path' => $c['path'],
                'format' => $c['format'],
                'description' => $c['description'] ?? '',
                'readonly_keys' => $c['readonly_keys'] ?? [],
            ], $m['configs'] ?? []),
            'logs' => $m['logs'] ?? [],
            'crash_reports_dir' => $m['crash_reports_dir'] ?? null,
            'prompts' => array_map(static fn (array $p): array => [
                'name' => $p['name'],
                'description' => $p['description'] ?? '',
            ], $m['prompts'] ?? []),
        ], $matched);

        return [
            'data' => ['server' => $server->uuid_short, 'count' => count($summary), 'modules' => $summary],
            'summary' => 'Matched ' . count($summary) . " game module(s) for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolReadGameConfig(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $moduleId = strtolower(trim((string) ($args['module_id'] ?? '')));
        $configId = strtolower(trim((string) ($args['config_id'] ?? '')));

        [$mod, $cfgDef] = $this->resolveModuleConfig($server, $moduleId, $configId);

        try {
            $raw = app(DaemonFileRepository::class)->setServer($server)->getContent($cfgDef['path'], self::MAX_FILE_BYTES);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to read game config '{$cfgDef['path']}': " . $e->getMessage(), 0, $e);
        }

        $parsed = GameConfigParser::parse($raw, $cfgDef['format']);
        $secretKeys = array_map('strtolower', $cfgDef['secret_keys'] ?? []);
        foreach ($parsed as $k => $v) {
            if (in_array(strtolower((string) $k), $secretKeys, true)) {
                $parsed[$k] = '[REDACTED]';
            }
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'module' => $mod['id'],
                'config_id' => $cfgDef['id'],
                'path' => $cfgDef['path'],
                'format' => $cfgDef['format'],
                'values' => $parsed,
            ],
            'summary' => "Read structured config {$mod['id']}/{$cfgDef['id']} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolSetGameConfigKey(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $moduleId = strtolower(trim((string) ($args['module_id'] ?? '')));
        $configId = strtolower(trim((string) ($args['config_id'] ?? '')));
        $key = trim((string) ($args['key'] ?? ''));
        $value = (string) ($args['value'] ?? '');

        if ($key === '') {
            throw new InvalidArgumentException('Config key is required.');
        }

        [$mod, $cfgDef] = $this->resolveModuleConfig($server, $moduleId, $configId);

        $readonly = array_map('strtolower', array_merge($cfgDef['readonly_keys'] ?? [], $cfgDef['secret_keys'] ?? []));
        if (in_array(strtolower($key), $readonly, true)) {
            throw new RuntimeException("Config key '{$key}' in {$mod['id']}/{$cfgDef['id']} is read-only / protected.");
        }

        $cfg = $this->settings->all();
        $protectedPaths = array_merge($cfg['custom_protected_paths'], app(GameModuleManager::class)->extraProtectedPathsForServer($server));
        AntiCheatGuard::assertFileMutationAllowed($cfgDef['path'], $protectedPaths);

        try {
            $repo = app(DaemonFileRepository::class)->setServer($server);
            $raw = $repo->getContent($cfgDef['path'], self::MAX_FILE_BYTES);
            $updated = GameConfigParser::setKey($raw, $cfgDef['format'], $key, $value);
            $this->saveFileSnapshot($server, $token, $cfgDef['path'], $updated);
            $repo->putContent($cfgDef['path'], $updated);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to update config key '{$key}': " . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'module' => $mod['id'],
                'config_id' => $cfgDef['id'],
                'path' => $cfgDef['path'],
                'key' => $key,
                'value' => $value,
                'updated' => true,
            ],
            'summary' => "Updated {$mod['id']}/{$cfgDef['id']} key '{$key}' on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolDiagnoseGameServer(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $lines = max(10, min(200, (int) ($args['lines'] ?? 80)));
        $matched = app(GameModuleManager::class)->matchServer($server);

        if ($matched === []) {
            throw new InvalidArgumentException("No enabled game module matches server {$server->uuid_short}. Upload a game module in /admin/pelimcp first.");
        }

        $repo = app(DaemonFileRepository::class)->setServer($server);
        $logSnippets = [];

        foreach ($matched as $mod) {
            foreach (($mod['logs'] ?? []) as $logPath) {
                try {
                    $content = $repo->getContent((string) $logPath, 1048576);
                    $split = preg_split('/\r\n|\r|\n/', $content) ?: [];
                    $logSnippets[(string) $logPath] = implode("\n", array_slice($split, -$lines));
                } catch (Throwable) {
                    $logSnippets[(string) $logPath] = '(not found or unreadable)';
                }
            }
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'matched_modules' => array_column($matched, 'id'),
                'logs' => $logSnippets,
            ],
            'summary' => "Collected module diagnostics for {$server->uuid_short}",
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function resolveModuleConfig(\App\Models\Server $server, string $moduleId, string $configId): array
    {
        $matched = app(GameModuleManager::class)->matchServer($server);
        foreach ($matched as $mod) {
            if ($moduleId !== '' && $mod['id'] !== $moduleId) {
                continue;
            }
            foreach (($mod['configs'] ?? []) as $cfgDef) {
                if ($cfgDef['id'] === $configId) {
                    return [$mod, $cfgDef];
                }
            }
        }

        throw new InvalidArgumentException("Config '{$configId}' not found in any matched game module for server {$server->uuid_short}.");
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolTailServerFile(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $path = $this->sanitizeContainerPath((string) ($args['path'] ?? ''));
        if ($path === '/') {
            throw new InvalidArgumentException('A file path must be specified.');
        }

        $lines = max(1, min(500, (int) ($args['lines'] ?? 100)));

        try {
            // Read up to 2 MiB and slice the last N lines
            $content = app(DaemonFileRepository::class)->setServer($server)->getContent($path, 2097152);
        } catch (Throwable $e) {
            throw new RuntimeException("Failed to read file '{$path}' on Wings: " . $e->getMessage(), 0, $e);
        }

        $allLines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $totalLines = count($allLines);
        $tail = array_slice($allLines, -$lines);

        return [
            'data' => [
                'server' => $server->uuid_short,
                'path' => $path,
                'total_lines' => $totalLines,
                'returned_lines' => count($tail),
                'content' => implode("\n", $tail),
            ],
            'summary' => "Tailed last " . count($tail) . " lines of {$path} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolGetInstallLogs(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);

        try {
            $logs = app(DaemonServerRepository::class)->setServer($server)->getInstallLogs();
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to fetch install logs from Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'bytes' => strlen($logs),
                'logs' => mb_substr($logs, -65536),
            ],
            'summary' => "Fetched install logs for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListFileSnapshots(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $limit = max(1, min(50, (int) ($args['limit'] ?? 20)));

        $snaps = McpFileSnapshot::query()
            ->where('server_id', $server->id)
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->map(fn (McpFileSnapshot $s): array => [
                'id' => $s->id,
                'file_path' => $s->file_path,
                'previous_bytes' => $s->previous_bytes,
                'new_bytes' => $s->new_bytes,
                'token_name' => $s->token_name,
                'created_at' => $s->created_at?->toIso8601String(),
            ])->all();

        return [
            'data' => ['server' => $server->uuid_short, 'count' => count($snaps), 'snapshots' => $snaps],
            'summary' => 'Listed ' . count($snaps) . " file snapshots for {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolRollbackServerFile(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $snapshotId = (int) ($args['snapshot_id'] ?? 0);

        $snapshot = McpFileSnapshot::query()
            ->where('id', $snapshotId)
            ->where('server_id', $server->id)
            ->first();

        if (! $snapshot instanceof McpFileSnapshot) {
            throw new InvalidArgumentException("Snapshot #{$snapshotId} not found for server {$server->uuid_short}.");
        }

        $cfg = $this->settings->all();
        AntiCheatGuard::assertFileMutationAllowed($snapshot->file_path, $cfg['custom_protected_paths']);

        try {
            app(DaemonFileRepository::class)->setServer($server)->putContent($snapshot->file_path, $snapshot->previous_content);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to restore snapshot on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'server' => $server->uuid_short,
                'snapshot_id' => $snapshot->id,
                'file_path' => $snapshot->file_path,
                'restored_bytes' => strlen($snapshot->previous_content),
                'restored' => true,
            ],
            'summary' => "Rolled back {$snapshot->file_path} to snapshot #{$snapshot->id} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolCreateDirectory(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $parent = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));
        $name = trim((string) ($args['name'] ?? ''));

        if ($name === '' || str_contains($name, '/') || str_contains($name, '\\') || $name === '..' || $name === '.') {
            throw new InvalidArgumentException('Directory name must be a single valid folder name.');
        }

        try {
            app(DaemonFileRepository::class)->setServer($server)->createDirectory($name, $parent);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to create directory on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'directory' => $parent, 'name' => $name, 'created' => true],
            'summary' => "Created directory {$parent}/{$name} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolRenameServerFile(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $root = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));
        $from = $this->sanitizeContainerPath((string) ($args['from'] ?? ''));
        $to = $this->sanitizeContainerPath((string) ($args['to'] ?? ''));

        $cfg = $this->settings->all();
        AntiCheatGuard::assertFileMutationAllowed($from, $cfg['custom_protected_paths']);
        AntiCheatGuard::assertFileMutationAllowed($to, $cfg['custom_protected_paths']);

        try {
            app(DaemonFileRepository::class)->setServer($server)->renameFiles($root, [
                ['from' => ltrim($from, '/'), 'to' => ltrim($to, '/')],
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to rename file on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'from' => $from, 'to' => $to, 'renamed' => true],
            'summary' => "Renamed {$from} -> {$to} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolDeleteServerFiles(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $root = $this->sanitizeContainerPath((string) ($args['directory'] ?? '/'));
        $files = is_array($args['files'] ?? null) ? array_values(array_map('strval', $args['files'])) : [];

        if ($files === []) {
            throw new InvalidArgumentException('At least one file name is required.');
        }

        $cfg = $this->settings->all();
        $cleanFiles = [];
        foreach ($files as $f) {
            $safe = $this->sanitizeContainerPath($root . '/' . ltrim($f, '/'));
            AntiCheatGuard::assertFileMutationAllowed($safe, $cfg['custom_protected_paths']);
            $cleanFiles[] = ltrim($this->sanitizeContainerPath($f), '/');
        }

        try {
            app(DaemonFileRepository::class)->setServer($server)->deleteFiles($root, $cleanFiles);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to delete files on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'directory' => $root, 'deleted' => $cleanFiles],
            'summary' => 'Deleted ' . count($cleanFiles) . " file(s) in {$root} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolRestoreServerBackup(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $uuid = trim((string) ($args['backup_uuid'] ?? ''));
        $truncate = (bool) ($args['truncate'] ?? false);

        $backup = Backup::query()->where('server_id', $server->id)->where('uuid', $uuid)->first();
        if (! $backup instanceof Backup) {
            throw new InvalidArgumentException("Backup '{$uuid}' not found for server {$server->uuid_short}.");
        }

        try {
            app(DaemonBackupRepository::class)->setServer($server)->restore($backup, null, $truncate);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to restore backup on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'backup_uuid' => $backup->uuid, 'truncate' => $truncate, 'restoring' => true],
            'summary' => "Initiated restore of backup '{$backup->name}' on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolDeleteServerBackup(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $uuid = trim((string) ($args['backup_uuid'] ?? ''));

        $backup = Backup::query()->where('server_id', $server->id)->where('uuid', $uuid)->first();
        if (! $backup instanceof Backup) {
            throw new InvalidArgumentException("Backup '{$uuid}' not found for server {$server->uuid_short}.");
        }

        if ($backup->is_locked) {
            throw new RuntimeException('Backup is locked and cannot be deleted.');
        }

        try {
            app(DaemonBackupRepository::class)->setServer($server)->delete($backup);
            $backup->delete();
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to delete backup on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'backup_uuid' => $uuid, 'deleted' => true],
            'summary' => "Deleted backup '{$backup->name}' on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolCreateScheduleTask(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $scheduleId = (int) ($args['schedule_id'] ?? 0);
        $action = strtolower(trim((string) ($args['action'] ?? '')));
        $payload = (string) ($args['payload'] ?? '');
        $timeOffset = max(0, min(900, (int) ($args['time_offset'] ?? 0)));

        $schedule = Schedule::query()->where('server_id', $server->id)->where('id', $scheduleId)->first();
        if (! $schedule instanceof Schedule) {
            throw new InvalidArgumentException("Schedule #{$scheduleId} not found on server {$server->uuid_short}.");
        }

        if (! in_array($action, ['command', 'power', 'backup'], true)) {
            throw new InvalidArgumentException("Invalid task action '{$action}'. Must be command, power, or backup.");
        }

        // Enforce Anti-Cheat Guard on scheduled console commands too!
        if ($action === 'command') {
            $cfg = $this->settings->all();
            AntiCheatGuard::assertCommandAllowed($payload, $cfg['custom_blocked_commands']);
        } elseif ($action === 'power' && ! in_array(strtolower(trim($payload)), ['start', 'stop', 'restart', 'kill'], true)) {
            throw new InvalidArgumentException('Power task payload must be one of: start, stop, restart, kill.');
        }

        $nextSeq = ((int) Task::query()->where('schedule_id', $schedule->id)->max('sequence_id')) + 1;

        $task = Task::query()->create([
            'schedule_id' => $schedule->id,
            'sequence_id' => $nextSeq,
            'action' => $action,
            'payload' => $payload,
            'time_offset' => $timeOffset,
            'continue_on_failure' => (bool) ($args['continue_on_failure'] ?? false),
        ]);

        return [
            'data' => [
                'server' => $server->uuid_short,
                'schedule_id' => $schedule->id,
                'task_id' => $task->id,
                'sequence_id' => $task->sequence_id,
                'action' => $task->action,
            ],
            'summary' => "Added '{$action}' task #{$task->id} to schedule #{$schedule->id} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolDeleteServerSchedule(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $scheduleId = (int) ($args['schedule_id'] ?? 0);

        $deleted = Schedule::query()->where('server_id', $server->id)->where('id', $scheduleId)->delete();
        if ($deleted === 0) {
            throw new InvalidArgumentException("Schedule #{$scheduleId} not found on server {$server->uuid_short}.");
        }

        return [
            'data' => ['server' => $server->uuid_short, 'schedule_id' => $scheduleId, 'deleted' => true],
            'summary' => "Deleted schedule #{$scheduleId} on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolUpdateServerBuild(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);

        $updates = [];
        foreach (['memory', 'swap', 'disk', 'io', 'cpu', 'backup_limit', 'database_limit', 'allocation_limit'] as $field) {
            if (array_key_exists($field, $args) && is_numeric($args[$field])) {
                $updates[$field] = max(0, (int) $args[$field]);
            }
        }

        if ($updates === []) {
            throw new InvalidArgumentException('Provide at least one numeric build limit field (memory, swap, disk, io, cpu, backup_limit, database_limit, allocation_limit).');
        }

        $server->forceFill($updates)->save();

        try {
            app(DaemonServerRepository::class)->setServer($server)->sync();
        } catch (Throwable) {
            // DB updated; Wings sync will pick up on next daemon heartbeat if offline
        }

        return [
            'data' => ['server' => $server->uuid_short, 'updated_fields' => $updates],
            'summary' => "Updated build limits on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolSuspendServer(array $args, McpToken $token, bool $suspend): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);
        $server->status = $suspend ? 'suspended' : null;
        $server->save();

        try {
            app(DaemonServerRepository::class)->setServer($server)->sync();
        } catch (Throwable) {
            // Wings will sync on reconnect
        }

        $label = $suspend ? 'Suspended' : 'Unsuspended';

        return [
            'data' => ['server' => $server->uuid_short, 'suspended' => $suspend],
            'summary' => "{$label} server {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolReinstallServer(array $args, McpToken $token): array
    {
        $server = $this->resolveServerForToken((string) ($args['server'] ?? ''), $token);

        try {
            app(DaemonServerRepository::class)->setServer($server)->reinstall();
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to trigger server reinstall on Wings: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => ['server' => $server->uuid_short, 'reinstalling' => true],
            'summary' => "Triggered reinstall on {$server->uuid_short}",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolListNodeAllocations(array $args): array
    {
        $nodeRef = trim((string) ($args['node'] ?? ''));
        if ($nodeRef === '') {
            throw new InvalidArgumentException('Node ID or UUID is required.');
        }

        $node = ctype_digit($nodeRef)
            ? Node::query()->find((int) $nodeRef)
            : Node::query()->where('uuid', $nodeRef)->first();

        if (! $node instanceof Node) {
            throw new InvalidArgumentException("Node '{$nodeRef}' not found.");
        }

        $unassignedOnly = (bool) ($args['unassigned_only'] ?? true);
        $ipFilter = trim((string) ($args['ip'] ?? ''));
        $limit = max(1, min(200, (int) ($args['limit'] ?? 50)));

        $query = Allocation::query()->where('node_id', $node->id)->orderBy('ip')->orderBy('port');
        if ($unassignedOnly) {
            $query->whereNull('server_id');
        }
        if ($ipFilter !== '') {
            $query->where('ip', $ipFilter);
        }

        $allocs = $query->limit($limit)->get()->map(static fn (Allocation $a): array => [
            'id' => $a->id,
            'ip' => $a->ip,
            'ip_alias' => $a->ip_alias,
            'port' => $a->port,
            'notes' => $a->notes,
            'assigned' => $a->server_id !== null,
            'server_id' => $a->server_id,
        ])->all();

        return [
            'data' => [
                'node_id' => $node->id,
                'node_name' => $node->name,
                'unassigned_only' => $unassignedOnly,
                'count' => count($allocs),
                'allocations' => $allocs,
            ],
            'summary' => 'Listed ' . count($allocs) . " allocation(s) on node #{$node->id} ({$node->name})",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolImportEgg(array $args): array
    {
        $url = trim((string) ($args['url'] ?? ''));
        $content = (string) ($args['content'] ?? '');
        $formatStr = strtolower(trim((string) ($args['format'] ?? 'yaml')));

        if ($url === '' && trim($content) === '') {
            throw new InvalidArgumentException('Provide either a public HTTPS url or raw YAML/JSON content.');
        }

        $existing = null;
        if (isset($args['egg_id']) && is_numeric($args['egg_id'])) {
            $existing = Egg::query()->find((int) $args['egg_id']);
            if (! $existing instanceof Egg) {
                throw new InvalidArgumentException('Target egg_id not found.');
            }
        } elseif (! empty($args['egg_uuid'])) {
            $existing = Egg::query()->where('uuid', trim((string) $args['egg_uuid']))->first();
            if (! $existing instanceof Egg) {
                throw new InvalidArgumentException('Target egg_uuid not found.');
            }
        }

        /** @var EggImporterService $importer */
        $importer = app(EggImporterService::class);

        try {
            if ($url !== '') {
                $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
                if (! in_array($scheme, ['https', 'http'], true)) {
                    throw new InvalidArgumentException('Egg URL must use http:// or https://.');
                }
                $egg = $importer->fromUrl($url, $existing);
            } else {
                $format = $formatStr === 'json' ? EggFormat::JSON : EggFormat::YAML;
                $egg = $importer->fromContent($content, $format, $existing);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to import egg: ' . $e->getMessage(), 0, $e);
        }

        $egg->loadCount('variables');
        $action = $existing !== null ? 'Updated' : 'Imported';

        return [
            'data' => [
                'id' => $egg->id,
                'uuid' => $egg->uuid,
                'name' => $egg->name,
                'author' => $egg->author,
                'docker_images' => $egg->docker_images,
                'variables_count' => $egg->variables_count,
                'updated' => $existing !== null,
            ],
            'summary' => "{$action} egg #{$egg->id} ({$egg->name}, UUID {$egg->uuid})",
        ];
    }

    /** @param array<string, mixed> $args @return array{data: mixed, summary: string} */
    protected function toolCreateServer(array $args, McpToken $token): array
    {
        $name = trim((string) ($args['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Server name is required.');
        }

        // Resolve Egg by ID or UUID
        $egg = null;
        if (isset($args['egg_id']) && is_numeric($args['egg_id'])) {
            $egg = Egg::query()->with('variables')->find((int) $args['egg_id']);
        } elseif (! empty($args['egg_uuid'])) {
            $egg = Egg::query()->with('variables')->where('uuid', trim((string) $args['egg_uuid']))->first();
        }
        if (! $egg instanceof Egg) {
            throw new InvalidArgumentException('Valid egg_id or egg_uuid is required.');
        }

        // Resolve owner user ID
        $ownerId = isset($args['owner_id']) && is_numeric($args['owner_id'])
            ? (int) $args['owner_id']
            : ($token->user_id ?: (int) User::query()->orderBy('id')->value('id'));

        if ($ownerId <= 0 || ! User::query()->where('id', $ownerId)->exists()) {
            throw new InvalidArgumentException("Owner user #{$ownerId} not found.");
        }

        // Resolve primary allocation and node
        $allocation = null;
        if (isset($args['allocation_id']) && is_numeric($args['allocation_id'])) {
            $allocation = Allocation::query()->where('id', (int) $args['allocation_id'])->whereNull('server_id')->first();
            if (! $allocation instanceof Allocation) {
                throw new InvalidArgumentException('Requested allocation_id does not exist or is already assigned.');
            }
            $nodeId = $allocation->node_id;
        } else {
            $nodeId = isset($args['node_id']) && is_numeric($args['node_id']) ? (int) $args['node_id'] : 0;
            if ($nodeId <= 0) {
                throw new InvalidArgumentException('Provide either allocation_id or node_id.');
            }
            if (! Node::query()->where('id', $nodeId)->exists()) {
                throw new InvalidArgumentException("Node #{$nodeId} not found.");
            }

            $allocQuery = Allocation::query()->where('node_id', $nodeId)->whereNull('server_id');
            if (! empty($args['ip'])) {
                $allocQuery->where('ip', trim((string) $args['ip']));
            }
            if (isset($args['port']) && is_numeric($args['port'])) {
                $preferred = (clone $allocQuery)->where('port', (int) $args['port'])->first();
                $allocation = $preferred ?? $allocQuery->orderBy('port')->first();
            } else {
                $allocation = $allocQuery->orderBy('port')->first();
            }

            if (! $allocation instanceof Allocation) {
                throw new RuntimeException("No free allocations available on node #{$nodeId}.");
            }
        }

        // Merge Egg variable defaults with caller overrides
        $environment = [];
        foreach ($egg->variables as $var) {
            $environment[$var->env_variable] = (string) ($var->default_value ?? '');
        }
        if (is_array($args['environment'] ?? null)) {
            foreach ($args['environment'] as $k => $v) {
                $environment[(string) $k] = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
            }
        }

        $dockerImage = trim((string) ($args['docker_image'] ?? ''));
        if ($dockerImage === '') {
            $dockerImage = (string) (Arr::first($egg->docker_images ?? []) ?? '');
        }

        $startup = trim((string) ($args['startup'] ?? ''));
        if ($startup === '') {
            $startup = (string) (Arr::first($egg->startup_commands ?? []) ?? $egg->startup ?? '');
        }

        $additional = [];
        if (is_array($args['additional_allocations'] ?? null)) {
            foreach ($args['additional_allocations'] as $aid) {
                if (is_numeric($aid) && (int) $aid !== $allocation->id) {
                    $additional[] = (int) $aid;
                }
            }
        }

        $payload = [
            'name' => $name,
            'description' => trim((string) ($args['description'] ?? '')),
            'owner_id' => $ownerId,
            'node_id' => $nodeId,
            'allocation_id' => $allocation->id,
            'allocation_additional' => $additional,
            'egg_id' => $egg->id,
            'image' => $dockerImage,
            'startup' => $startup,
            'environment' => $environment,
            'memory' => max(0, (int) ($args['memory'] ?? 0)),
            'swap' => max(-1, (int) ($args['swap'] ?? 0)),
            'disk' => max(0, (int) ($args['disk'] ?? 0)),
            'io' => max(10, min(1000, (int) ($args['io'] ?? 500))),
            'cpu' => max(0, (int) ($args['cpu'] ?? 0)),
            'database_limit' => max(0, (int) ($args['database_limit'] ?? 0)),
            'allocation_limit' => max(0, (int) ($args['allocation_limit'] ?? 0)),
            'backup_limit' => max(0, (int) ($args['backup_limit'] ?? 0)),
            'start_on_completion' => (bool) ($args['start_on_completion'] ?? true),
            'skip_scripts' => (bool) ($args['skip_scripts'] ?? false),
            'oom_killer' => false,
        ];

        try {
            $server = app(ServerCreationService::class)->handle($payload);
        } catch (Throwable $e) {
            throw new RuntimeException('Failed to create server: ' . $e->getMessage(), 0, $e);
        }

        return [
            'data' => [
                'id' => $server->id,
                'uuid_short' => $server->uuid_short,
                'uuid' => $server->uuid,
                'name' => $server->name,
                'node_id' => $server->node_id,
                'egg_id' => $server->egg_id,
                'egg_name' => $egg->name,
                'primary_allocation' => "{$allocation->ip}:{$allocation->port}",
                'docker_image' => $server->image,
                'status' => $server->status,
            ],
            'summary' => "Created server #{$server->id} ({$server->name}, {$server->uuid_short}) on {$allocation->ip}:{$allocation->port}",
        ];
    }

    protected function saveFileSnapshot(\App\Models\Server $server, McpToken $token, string $path, string $newContent): void
    {
        if (! Schema::hasTable('mcp_file_snapshots')) {
            return;
        }

        $previous = '';
        try {
            $previous = app(DaemonFileRepository::class)->setServer($server)->getContent($path, self::MAX_FILE_BYTES);
        } catch (Throwable) {
            // File may not exist yet; store empty previous_content
        }

        McpFileSnapshot::query()->create([
            'server_id' => $server->id,
            'mcp_token_id' => $token->id,
            'token_name' => $token->name,
            'file_path' => mb_substr($path, 0, 500),
            'previous_content' => $previous,
            'previous_bytes' => strlen($previous),
            'new_bytes' => strlen($newContent),
            'created_at' => now(),
        ]);

        // Enforce per-server snapshot retention limit
        $max = $this->settings->all()['max_snapshots_per_server'];
        $keepIds = McpFileSnapshot::query()
            ->where('server_id', $server->id)
            ->orderByDesc('id')
            ->limit($max)
            ->pluck('id');

        if ($keepIds->isNotEmpty()) {
            McpFileSnapshot::query()
                ->where('server_id', $server->id)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }
}
