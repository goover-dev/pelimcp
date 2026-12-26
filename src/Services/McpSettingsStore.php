<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use Illuminate\Support\Facades\File;

class McpSettingsStore
{
    public const ALL_CATEGORIES = [
        'panel',
        'servers',
        'power',
        'console',
        'files',
        'backups',
        'nodes',
        'eggs',
        'users',
    ];

    public const ALL_SCOPES = [
        'panel:read',
        'servers:read',
        'servers:power',
        'servers:console',
        'servers:files:read',
        'servers:files:write',
        'servers:backups',
        'nodes:read',
        'eggs:read',
        'users:read',
    ];

    /**
     * @return array{
     *     enabled: bool,
     *     read_only_mode: bool,
     *     audit_logging: bool,
     *     default_rate_limit: int,
     *     audit_retention_days: int,
     *     enabled_categories: array<int, string>
     * }
     */
    public function all(): array
    {
        $defaults = [
            'enabled' => true,
            'read_only_mode' => false,
            'audit_logging' => true,
            'default_rate_limit' => 60,
            'audit_retention_days' => 30,
            'enabled_categories' => self::ALL_CATEGORIES,
        ];

        $path = $this->storagePath();
        if (! File::exists($path)) {
            return $defaults;
        }

        $decoded = json_decode((string) File::get($path), true);
        if (! is_array($decoded)) {
            return $defaults;
        }

        $categories = is_array($decoded['enabled_categories'] ?? null)
            ? array_values(array_intersect(self::ALL_CATEGORIES, $decoded['enabled_categories']))
            : self::ALL_CATEGORIES;

        return [
            'enabled' => (bool) ($decoded['enabled'] ?? $defaults['enabled']),
            'read_only_mode' => (bool) ($decoded['read_only_mode'] ?? $defaults['read_only_mode']),
            'audit_logging' => (bool) ($decoded['audit_logging'] ?? $defaults['audit_logging']),
            'default_rate_limit' => max(5, min(1000, (int) ($decoded['default_rate_limit'] ?? $defaults['default_rate_limit']))),
            'audit_retention_days' => max(1, min(365, (int) ($decoded['audit_retention_days'] ?? $defaults['audit_retention_days']))),
            'enabled_categories' => $categories,
        ];
    }

    /**
     * @param array<string, mixed> $input
     */
    public function save(array $input): void
    {
        $current = $this->all();

        $categories = is_array($input['enabled_categories'] ?? null)
            ? array_values(array_intersect(self::ALL_CATEGORIES, $input['enabled_categories']))
            : $current['enabled_categories'];

        $payload = [
            'enabled' => (bool) ($input['enabled'] ?? $current['enabled']),
            'read_only_mode' => (bool) ($input['read_only_mode'] ?? $current['read_only_mode']),
            'audit_logging' => (bool) ($input['audit_logging'] ?? $current['audit_logging']),
            'default_rate_limit' => max(5, min(1000, (int) ($input['default_rate_limit'] ?? $current['default_rate_limit']))),
            'audit_retention_days' => max(1, min(365, (int) ($input['audit_retention_days'] ?? $current['audit_retention_days']))),
            'enabled_categories' => $categories,
        ];

        $path = $this->storagePath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    public function isCategoryEnabled(string $category): bool
    {
        return in_array($category, $this->all()['enabled_categories'], true);
    }

    /**
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            'panel' => 'Panel Overview & Audit',
            'servers' => 'Servers (Read & Resources)',
            'power' => 'Server Power Actions',
            'console' => 'Server Console Commands',
            'files' => 'Server Files (Read & Write)',
            'backups' => 'Server Backups',
            'nodes' => 'Nodes & Allocations',
            'eggs' => 'Eggs & Templates',
            'users' => 'Users (Read-Only)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function scopeLabels(): array
    {
        return [
            'panel:read' => 'panel:read — Panel overview & MCP audit logs',
            'servers:read' => 'servers:read — List servers, details & live resource usage',
            'servers:power' => 'servers:power — Start, stop, restart & kill servers',
            'servers:console' => 'servers:console — Send console commands to running servers',
            'servers:files:read' => 'servers:files:read — List & read server configuration/log files',
            'servers:files:write' => 'servers:files:write — Create or modify server files',
            'servers:backups' => 'servers:backups — List & trigger server backups',
            'nodes:read' => 'nodes:read — List nodes, capacity & allocations',
            'eggs:read' => 'eggs:read — List eggs, variables & startup commands',
            'users:read' => 'users:read — List panel users (no password/secret fields)',
        ];
    }

    protected function storagePath(): string
    {
        return storage_path('app/mcp-server/settings.json');
    }
}
