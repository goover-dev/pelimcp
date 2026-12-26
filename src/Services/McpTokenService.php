<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use App\Models\Server;
use App\Models\Subuser;
use App\Models\User;
use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class McpTokenService
{
    public const TOKEN_PREFIX = 'pmcp_';

    /**
     * Generate a new scoped MCP token (panel-wide if $serverId is null, or customer server-scoped).
     *
     * @param array<int, string> $scopes
     * @param array<int, string>|null $allowedIps
     * @return array{token: McpToken, plain_text: string}
     */
    public function create(
        string $name,
        array $scopes,
        ?int $userId = null,
        bool $readOnly = false,
        ?int $expiresInDays = null,
        ?int $rateLimitPerMinute = null,
        ?array $allowedIps = null,
        ?int $serverId = null,
    ): array {
        $settings = app(McpSettingsStore::class);

        if ($serverId !== null) {
            $maxTokens = $settings->maxTokensForServer($serverId);
            $existing = McpToken::query()->where('server_id', $serverId)->count();
            if ($existing >= $maxTokens) {
                throw new RuntimeException("Maximum number of MCP tokens ({$maxTokens}) reached for this server.");
            }
            $permittedPool = $this->allowedScopesForUserOnServer($userId, $serverId);
        } else {
            $permittedPool = McpSettingsStore::ALL_SCOPES;
        }

        $plainText = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
        $prefix = substr($plainText, 0, 12);
        $hash = hash('sha256', $plainText);

        $validScopes = array_values(array_intersect($permittedPool, $scopes));
        if ($validScopes === []) {
            $validScopes = $serverId !== null ? ['servers:read'] : ['panel:read', 'servers:read'];
        }

        $cleanIps = $this->normalizeIpList($allowedIps);
        $defaultRate = $settings->all()['default_rate_limit'];

        $token = McpToken::query()->create([
            'name' => trim($name),
            'token_prefix' => $prefix,
            'token_hash' => $hash,
            'user_id' => $userId,
            'server_id' => $serverId,
            'scopes' => $validScopes,
            'allowed_ips' => $cleanIps === [] ? null : $cleanIps,
            'rate_limit_per_minute' => max(5, min(1000, $rateLimitPerMinute ?? $defaultRate)),
            'read_only' => $readOnly,
            'enabled' => true,
            'expires_at' => ($expiresInDays !== null && $expiresInDays > 0)
                ? Carbon::now()->addDays($expiresInDays)
                : null,
        ]);

        return [
            'token' => $token,
            'plain_text' => $plainText,
        ];
    }

    /**
     * Intersect server-allowed customer scopes with a user's live Pelican subuser permissions.
     * Owners and Admins receive the full server-allowed scope list; Subusers only get scopes
     * matching their granted Pelican permissions.
     *
     * @return array<int, string>
     */
    public function allowedScopesForUserOnServer(?int $userId, int $serverId): array
    {
        $serverScopes = app(McpSettingsStore::class)->allowedScopesForServer($serverId);
        if ($userId === null) {
            return $serverScopes;
        }

        $server = Server::query()->find($serverId);
        $user = User::query()->find($userId);
        if (! $server instanceof Server || ! $user instanceof User) {
            return [];
        }

        if ((method_exists($user, 'isAdmin') && $user->isAdmin()) || (int) $server->owner_id === (int) $user->id) {
            return $serverScopes;
        }

        $subuser = Subuser::query()
            ->where('server_id', $serverId)
            ->where('user_id', $userId)
            ->first();

        if (! $subuser instanceof Subuser) {
            return [];
        }

        $perms = is_array($subuser->permissions) ? $subuser->permissions : [];
        $permMap = [
            'servers:read' => ['control.console', 'websocket.connect', 'file.read'],
            'servers:power' => ['control.start', 'control.stop', 'control.restart'],
            'servers:console' => ['control.console'],
            'servers:files:read' => ['file.read', 'file.read-content'],
            'servers:files:write' => ['file.update', 'file.create', 'file.delete'],
            'servers:backups' => ['backup.read', 'backup.create', 'backup.restore'],
            'servers:schedules' => ['schedule.read', 'schedule.create', 'schedule.update'],
            'servers:databases' => ['database.read'],
            'servers:startup' => ['startup.read', 'startup.update'],
            'servers:network' => ['allocation.read'],
        ];

        $granted = [];
        foreach ($serverScopes as $scope) {
            $requiredAny = $permMap[$scope] ?? [];
            if ($requiredAny === [] || array_intersect($requiredAny, $perms) !== []) {
                $granted[] = $scope;
            }
        }

        return $granted;
    }

    /**
     * Resolve and validate a raw Bearer token in constant time.
     */
    public function resolve(string $plainText): ?McpToken
    {
        if (! str_starts_with($plainText, self::TOKEN_PREFIX) || strlen($plainText) < 32) {
            return null;
        }

        if (! Schema::hasTable('mcp_tokens')) {
            return null;
        }

        $hash = hash('sha256', $plainText);
        $token = McpToken::query()->where('token_hash', $hash)->first();

        if (! $token instanceof McpToken) {
            return null;
        }

        if (! hash_equals($token->token_hash, $hash)) {
            return null;
        }

        if (! $token->isActive()) {
            return null;
        }

        return $token;
    }

    /**
     * Validate live tenant access for a customer server-scoped token.
     * Returns null if allowed, or a denial reason string if blocked.
     */
    public function validateCustomerAccess(McpToken $token): ?string
    {
        if (! $token->isCustomerToken()) {
            return null;
        }

        $server = Server::query()->find($token->server_id);
        if (! $server instanceof Server) {
            return 'Target server no longer exists.';
        }

        $settings = app(McpSettingsStore::class);
        if (! $settings->isServerEnabledForCustomer($server)) {
            return 'Customer MCP access is disabled for this server or the server is suspended.';
        }

        // Verify token owner still has access to this server
        if ($token->user_id !== null) {
            $user = User::query()->find($token->user_id);
            if (! $user instanceof User) {
                return 'Token owner account no longer exists.';
            }

            $isAdmin = method_exists($user, 'isAdmin') && $user->isAdmin();
            $isOwner = (int) $server->owner_id === (int) $user->id;
            $isSubuser = ! $isOwner && ! $isAdmin && Subuser::query()
                ->where('server_id', $server->id)
                ->where('user_id', $user->id)
                ->exists();

            if (! $isAdmin && ! $isOwner && ! $isSubuser) {
                return 'Token owner no longer has access to this server.';
            }
        }

        return null;
    }

    /**
     * Check whether the client IP matches the optional token allowlist (exact IP or CIDR).
     */
    public function isIpAllowed(McpToken $token, ?string $clientIp): bool
    {
        $allowed = $token->allowed_ips;
        if (! is_array($allowed) || $allowed === []) {
            return true;
        }

        if ($clientIp === null || $clientIp === '') {
            return false;
        }

        foreach ($allowed as $entry) {
            if ($this->ipMatchesCidr($clientIp, (string) $entry)) {
                return true;
            }
        }

        return false;
    }

    public function recordUsage(McpToken $token, ?string $clientIp): void
    {
        $token->forceFill([
            'last_used_at' => Carbon::now(),
            'last_used_ip' => $clientIp ? substr($clientIp, 0, 45) : null,
        ])->saveQuietly();
    }

    public function recordAudit(
        ?McpToken $token,
        string $method,
        ?string $toolName,
        string $status,
        ?string $ipAddress,
        int $durationMs,
        ?string $summary = null,
    ): void {
        $settings = app(McpSettingsStore::class)->all();
        if (! $settings['audit_logging'] || ! Schema::hasTable('mcp_audit_logs')) {
            return;
        }

        McpAuditLog::query()->create([
            'mcp_token_id' => $token?->id,
            'server_id' => $token?->server_id,
            'token_name' => $token?->name,
            'method' => substr($method, 0, 64),
            'tool_name' => $toolName !== null ? substr($toolName, 0, 100) : null,
            'status' => substr($status, 0, 20),
            'ip_address' => $ipAddress !== null ? substr($ipAddress, 0, 45) : null,
            'duration_ms' => max(0, $durationMs),
            'summary' => $summary !== null ? mb_substr($summary, 0, 500) : null,
            'created_at' => Carbon::now(),
        ]);

        if (random_int(1, 100) === 1) {
            McpAuditLog::query()
                ->where('created_at', '<', Carbon::now()->subDays($settings['audit_retention_days']))
                ->delete();
        }
    }

    /**
     * @param array<int, string>|null $ips
     * @return array<int, string>
     */
    protected function normalizeIpList(?array $ips): array
    {
        if (! is_array($ips)) {
            return [];
        }

        $result = [];
        foreach ($ips as $raw) {
            $trimmed = trim((string) $raw);
            if ($trimmed === '') {
                continue;
            }
            $ipPart = str_contains($trimmed, '/') ? explode('/', $trimmed, 2)[0] : $trimmed;
            if (filter_var($ipPart, FILTER_VALIDATE_IP) !== false) {
                $result[] = $trimmed;
            }
        }

        return array_values(array_unique($result));
    }

    protected function ipMatchesCidr(string $ip, string $cidr): bool
    {
        if (! str_contains($cidr, '/')) {
            return $ip === $cidr;
        }

        [$subnet, $prefixStr] = explode('/', $cidr, 2);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);

        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }

        $maxBits = strlen($ipBin) * 8;
        $prefix = (int) $prefixStr;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }

        $fullBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;

        if ($fullBytes > 0 && substr($ipBin, 0, $fullBytes) !== substr($subnetBin, 0, $fullBytes)) {
            return false;
        }

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBin[$fullBytes]) & $mask) === (ord($subnetBin[$fullBytes]) & $mask);
    }
}
