<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use Illuminate\Support\Facades\Http;
use Throwable;

class McpWebhookNotifier
{
    public function __construct(
        protected McpSettingsStore $settings,
    ) {}

    public function notify(string $event, string $title, string $description, string $severity = 'info'): void
    {
        $cfg = $this->settings->all();
        $url = trim((string) ($cfg['webhook_url'] ?? ''));
        if ($url === '') {
            return;
        }

        $notifyMutating = (bool) ($cfg['webhook_on_mutating'] ?? true);
        $notifyDenied = (bool) ($cfg['webhook_on_denied'] ?? true);

        if ($event === 'mutating' && ! $notifyMutating) {
            return;
        }
        if ($event === 'denied' && ! $notifyDenied) {
            return;
        }

        if (! $this->isSafeWebhookUrl($url)) {
            return;
        }

        $color = match ($severity) {
            'danger' => 0xEF4444,
            'warning' => 0xF59E0B,
            default => 0x38BDF8,
        };

        $payload = [
            'username' => 'PeliMCP Guard',
            'embeds' => [
                [
                    'title' => mb_substr($title, 0, 200),
                    'description' => mb_substr($description, 0, 1000),
                    'color' => $color,
                    'timestamp' => now()->toIso8601String(),
                ],
            ],
        ];

        try {
            Http::timeout(3)->acceptJson()->post($url, $payload);
        } catch (Throwable) {
            // Never let webhook delivery failures disrupt MCP requests
        }
    }

    /**
     * SSRF protection: only allow HTTPS webhooks pointing to public internet IPs.
     */
    public function isSafeWebhookUrl(string $url): bool
    {
        $parsed = parse_url($url);
        if (! is_array($parsed)) {
            return false;
        }

        if (strtolower((string) ($parsed['scheme'] ?? '')) !== 'https') {
            return false;
        }

        $host = strtolower((string) ($parsed['host'] ?? ''));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            return false;
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : (@gethostbynamel($host) ?: []);
        if ($ips === []) {
            return false;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }
}
