<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpToken;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class McpTokenService
{
    public const TOKEN_PREFIX = 'pmcp_';

    /**
     * Generate a new scoped MCP token and store only its SHA-256 hash.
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
    ): array {
        $plainText = self::TOKEN_PREFIX . bin2hex(random_bytes(32));
        $prefix = substr($plainText, 0, 12);
        $hash = hash('sha256', $plainText);

        $validScopes = array_values(array_intersect(McpSettingsStore::ALL_SCOPES, $scopes));
        if ($validScopes === []) {
            $validScopes = ['panel:read', 'servers:read'];
        }

        $cleanIps = $this->normalizeIpList($allowedIps);
        $defaultRate = app(McpSettingsStore::class)->all()['default_rate_limit'];

        $token = McpToken::query()->create([
            'name' => trim($name),
            'token_prefix' => $prefix,
            'token_hash' => $hash,
            'user_id' => $userId,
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
            'token_name' => $token?->name,
            'method' => substr($method, 0, 64),
            'tool_name' => $toolName !== null ? substr($toolName, 0, 100) : null,
            'status' => substr($status, 0, 20),
            'ip_address' => $ipAddress !== null ? substr($ipAddress, 0, 45) : null,
            'duration_ms' => max(0, $durationMs),
            'summary' => $summary !== null ? mb_substr($summary, 0, 500) : null,
            'created_at' => Carbon::now(),
        ]);

        // Opportunistic retention cleanup (1% of requests)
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
