<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use App\Models\Server;
use goover\McpServer\Models\McpServerSetting;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class McpSettingsStore
{
    public const ALL_CATEGORIES = [
        'panel',
        'servers',
        'power',
        'console',
        'files',
        'backups',
        'schedules',
        'databases',
        'startup',
        'network',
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
        'servers:schedules',
        'servers:databases',
        'servers:startup',
        'servers:network',
        'servers:admin',
        'nodes:read',
        'eggs:read',
        'eggs:write',
        'users:read',
    ];

    public const CUSTOMER_SCOPES = [
        'servers:read',
        'servers:power',
        'servers:console',
        'servers:files:read',
        'servers:files:write',
        'servers:backups',
        'servers:schedules',
        'servers:databases',
        'servers:startup',
        'servers:network',
    ];

    /**
     * @return array{
     *     enabled: bool,
     *     read_only_mode: bool,
     *     audit_logging: bool,
     *     default_rate_limit: int,
     *     audit_retention_days: int,
     *     enabled_categories: array<int, string>,
     *     allow_customer_mcp: bool,
     *     customer_enable_all_servers: bool,
     *     customer_max_tokens: int,
     *     customer_allowed_scopes: array<int, string>,
     *     oauth_enabled: bool,
     *     max_snapshots_per_server: int,
     *     custom_blocked_commands: array<int, string>,
     *     custom_protected_paths: array<int, string>,
     *     webhook_url: string,
     *     webhook_on_mutating: bool,
     *     webhook_on_denied: bool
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
            'allow_customer_mcp' => true,
            'customer_enable_all_servers' => false,
            'customer_max_tokens' => 5,
            'customer_allowed_scopes' => self::CUSTOMER_SCOPES,
            'oauth_enabled' => true,
            'max_snapshots_per_server' => 20,
            'custom_blocked_commands' => [],
            'custom_protected_paths' => [],
            'webhook_url' => '',
            'webhook_on_mutating' => true,
            'webhook_on_denied' => true,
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

        $customerScopes = is_array($decoded['customer_allowed_scopes'] ?? null)
            ? array_values(array_intersect(self::CUSTOMER_SCOPES, $decoded['customer_allowed_scopes']))
            : self::CUSTOMER_SCOPES;

        return [
            'enabled' => (bool) ($decoded['enabled'] ?? $defaults['enabled']),
            'read_only_mode' => (bool) ($decoded['read_only_mode'] ?? $defaults['read_only_mode']),
            'audit_logging' => (bool) ($decoded['audit_logging'] ?? $defaults['audit_logging']),
            'default_rate_limit' => max(5, min(1000, (int) ($decoded['default_rate_limit'] ?? $defaults['default_rate_limit']))),
            'audit_retention_days' => max(1, min(365, (int) ($decoded['audit_retention_days'] ?? $defaults['audit_retention_days']))),
            'enabled_categories' => $categories,
            'allow_customer_mcp' => (bool) ($decoded['allow_customer_mcp'] ?? $defaults['allow_customer_mcp']),
            'customer_enable_all_servers' => (bool) ($decoded['customer_enable_all_servers'] ?? $defaults['customer_enable_all_servers']),
            'customer_max_tokens' => max(1, min(50, (int) ($decoded['customer_max_tokens'] ?? $defaults['customer_max_tokens']))),
            'customer_allowed_scopes' => $customerScopes,
            'oauth_enabled' => (bool) ($decoded['oauth_enabled'] ?? $defaults['oauth_enabled']),
            'max_snapshots_per_server' => max(5, min(100, (int) ($decoded['max_snapshots_per_server'] ?? $defaults['max_snapshots_per_server']))),
            'custom_blocked_commands' => $this->normalizeLines($decoded['custom_blocked_commands'] ?? []),
            'custom_protected_paths' => $this->normalizeLines($decoded['custom_protected_paths'] ?? []),
            'webhook_url' => trim((string) ($decoded['webhook_url'] ?? '')),
            'webhook_on_mutating' => (bool) ($decoded['webhook_on_mutating'] ?? $defaults['webhook_on_mutating']),
            'webhook_on_denied' => (bool) ($decoded['webhook_on_denied'] ?? $defaults['webhook_on_denied']),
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

        $customerScopes = is_array($input['customer_allowed_scopes'] ?? null)
            ? array_values(array_intersect(self::CUSTOMER_SCOPES, $input['customer_allowed_scopes']))
            : $current['customer_allowed_scopes'];

        $payload = [
            'enabled' => (bool) ($input['enabled'] ?? $current['enabled']),
            'read_only_mode' => (bool) ($input['read_only_mode'] ?? $current['read_only_mode']),
            'audit_logging' => (bool) ($input['audit_logging'] ?? $current['audit_logging']),
            'default_rate_limit' => max(5, min(1000, (int) ($input['default_rate_limit'] ?? $current['default_rate_limit']))),
            'audit_retention_days' => max(1, min(365, (int) ($input['audit_retention_days'] ?? $current['audit_retention_days']))),
            'enabled_categories' => $categories,
            'allow_customer_mcp' => (bool) ($input['allow_customer_mcp'] ?? $current['allow_customer_mcp']),
            'customer_enable_all_servers' => (bool) ($input['customer_enable_all_servers'] ?? $current['customer_enable_all_servers']),
            'customer_max_tokens' => max(1, min(50, (int) ($input['customer_max_tokens'] ?? $current['customer_max_tokens']))),
            'customer_allowed_scopes' => $customerScopes,
            'oauth_enabled' => (bool) ($input['oauth_enabled'] ?? $current['oauth_enabled']),
            'max_snapshots_per_server' => max(5, min(100, (int) ($input['max_snapshots_per_server'] ?? $current['max_snapshots_per_server']))),
            'custom_blocked_commands' => array_key_exists('custom_blocked_commands', $input)
                ? $this->normalizeLines($input['custom_blocked_commands'])
                : $current['custom_blocked_commands'],
            'custom_protected_paths' => array_key_exists('custom_protected_paths', $input)
                ? $this->normalizeLines($input['custom_protected_paths'])
                : $current['custom_protected_paths'],
            'webhook_url' => array_key_exists('webhook_url', $input)
                ? trim((string) $input['webhook_url'])
                : $current['webhook_url'],
            'webhook_on_mutating' => (bool) ($input['webhook_on_mutating'] ?? $current['webhook_on_mutating']),
            'webhook_on_denied' => (bool) ($input['webhook_on_denied'] ?? $current['webhook_on_denied']),
        ];

        $path = $this->storagePath();
        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }

    public function getServerSetting(int $serverId): ?McpServerSetting
    {
        if (! Schema::hasTable('mcp_server_settings')) {
            return null;
        }

        return McpServerSetting::query()->where('server_id', $serverId)->first();
    }

    public function isServerEnabledForCustomer(Server $server): bool
    {
        $global = $this->all();
        if (! $global['enabled'] || ! $global['allow_customer_mcp']) {
            return false;
        }

        if (method_exists($server, 'isSuspended') && $server->isSuspended()) {
            return false;
        }

        $setting = $this->getServerSetting($server->id);
        if ($setting instanceof McpServerSetting) {
            return $setting->enabled;
        }

        return $global['customer_enable_all_servers'];
    }

    public function isServerReadOnly(int $serverId): bool
    {
        $global = $this->all();
        if ($global['read_only_mode']) {
            return true;
        }

        $setting = $this->getServerSetting($serverId);

        return $setting instanceof McpServerSetting && $setting->read_only;
    }

    /**
     * @return array<int, string>
     */
    public function allowedScopesForServer(int $serverId): array
    {
        $global = $this->all();
        $base = $global['customer_allowed_scopes'];
        $setting = $this->getServerSetting($serverId);

        if ($setting instanceof McpServerSetting && is_array($setting->allowed_scopes) && $setting->allowed_scopes !== []) {
            return array_values(array_intersect($base, $setting->allowed_scopes));
        }

        return $base;
    }

    public function maxTokensForServer(int $serverId): int
    {
        $setting = $this->getServerSetting($serverId);
        if ($setting instanceof McpServerSetting && $setting->max_tokens > 0) {
            return $setting->max_tokens;
        }

        return $this->all()['customer_max_tokens'];
    }

    /**
     * @return array<string, string>
     */
    public static function categoryLabels(): array
    {
        return [
            'panel' => 'Panel Overview & Audit (Admin)',
            'servers' => 'Servers (Read & Resources)',
            'power' => 'Server Power Actions',
            'console' => 'Server Console Commands',
            'files' => 'Server Files (Read, Search & Write)',
            'backups' => 'Server Backups',
            'schedules' => 'Server Schedules',
            'databases' => 'Server Databases (Read-Only)',
            'startup' => 'Server Startup & Variables',
            'network' => 'Server Network & Allocations',
            'nodes' => 'Nodes & Allocations (Admin)',
            'eggs' => 'Eggs & Templates (Admin)',
            'users' => 'Users (Admin Read-Only)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function scopeLabels(): array
    {
        return [
            'panel:read' => 'panel:read — Panel overview & MCP audit logs (Admin)',
            'servers:read' => 'servers:read — List servers, details & live resource usage',
            'servers:power' => 'servers:power — Start, stop, restart & kill servers',
            'servers:console' => 'servers:console — Send console commands to running servers',
            'servers:files:read' => 'servers:files:read — List, search & read server files',
            'servers:files:write' => 'servers:files:write — Create or modify server files',
            'servers:backups' => 'servers:backups — List & trigger server backups',
            'servers:schedules' => 'servers:schedules — List & create server schedules',
            'servers:databases' => 'servers:databases — List server databases (no passwords)',
            'servers:startup' => 'servers:startup — Inspect startup & update editable variables',
            'servers:network' => 'servers:network — List server IP/port allocations',
            'servers:admin' => 'servers:admin — Create, suspend, unsuspend, reinstall & resize servers (Admin)',
            'nodes:read' => 'nodes:read — List nodes, capacity & allocations (Admin)',
            'eggs:read' => 'eggs:read — List eggs, variables & startup commands (Admin)',
            'eggs:write' => 'eggs:write — Import or update eggs from URL or YAML/JSON (Admin)',
            'users:read' => 'users:read — List panel users (Admin, no secrets)',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function customerScopeLabels(): array
    {
        return array_intersect_key(self::scopeLabels(), array_flip(self::CUSTOMER_SCOPES));
    }

    /**
     * @return array<int, string>
     */
    protected function normalizeLines(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            static fn ($v): string => trim((string) $v),
            $value,
        ), static fn (string $v): bool => $v !== '')));
    }

    protected function storagePath(): string
    {
        return storage_path('app/pelimcp/settings.json');
    }
}
