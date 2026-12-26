<?php

declare(strict_types=1);

namespace goover\McpServer\Services\Concerns;

use App\Models\Backup;
use App\Models\Schedule;
use App\Models\Task;
use App\Repositories\Daemon\DaemonBackupRepository;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use goover\McpServer\Models\McpFileSnapshot;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\AntiCheatGuard;
use goover\McpServer\Services\GameConfigParser;
use goover\McpServer\Services\GameModuleManager;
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
