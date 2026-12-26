<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use goover\McpServer\Models\McpToken;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class McpProtocolHandler
{
    public const SUPPORTED_VERSIONS = [
        '2025-03-26',
        '2024-11-05',
    ];

    public const LATEST_VERSION = '2025-03-26';

    public function __construct(
        protected McpToolRegistry $tools,
        protected McpTokenService $tokens,
        protected McpWebhookNotifier $webhooks,
    ) {}

    /**
     * Dispatch a single JSON-RPC 2.0 request/notification.
     * Returns null for notifications (no id).
     *
     * @param array<string, mixed> $payload
     * @return array<string, mixed>|null
     */
    public function dispatch(array $payload, McpToken $token, ?string $clientIp): ?array
    {
        $hasId = array_key_exists('id', $payload);
        $id = $hasId ? $payload['id'] : null;

        if (($payload['jsonrpc'] ?? null) !== '2.0' || ! is_string($payload['method'] ?? null)) {
            return $this->error($id, -32600, 'Invalid Request: expected jsonrpc="2.0" and string method.');
        }

        $method = $payload['method'];
        $params = is_array($payload['params'] ?? null) ? $payload['params'] : [];

        // Notifications (no id) must not receive a JSON-RPC response body
        if (! $hasId) {
            if (str_starts_with($method, 'notifications/')) {
                return null;
            }

            return null;
        }

        $startedAt = microtime(true);

        try {
            $result = match ($method) {
                'initialize' => $this->handleInitialize($params),
                'ping' => (object) [],
                'tools/list' => ['tools' => $this->tools->listForToken($token)],
                'tools/call' => $this->handleToolCall($params, $token, $clientIp, $startedAt),
                'resources/list' => ['resources' => $this->listResources($token)],
                'resources/read' => $this->handleResourceRead($params, $token),
                'prompts/list' => ['prompts' => $this->listPrompts()],
                'prompts/get' => $this->handlePromptGet($params),
                default => throw new InvalidArgumentException("Method not found: {$method}", -32601),
            };

            if ($method !== 'tools/call') {
                $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
                if (in_array($method, ['initialize', 'resources/read', 'prompts/get'], true)) {
                    $this->tokens->recordAudit($token, $method, null, 'ok', $clientIp, $durationMs, "Handled {$method}");
                }
            }

            return [
                'jsonrpc' => '2.0',
                'id' => $id,
                'result' => $result,
            ];
        } catch (InvalidArgumentException $e) {
            $code = $e->getCode() !== 0 ? $e->getCode() : -32602;
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->tokens->recordAudit($token, $method, $this->extractToolName($params), 'error', $clientIp, $durationMs, $e->getMessage());

            return $this->error($id, $code, $e->getMessage());
        } catch (RuntimeException $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->tokens->recordAudit($token, $method, $this->extractToolName($params), 'denied', $clientIp, $durationMs, $e->getMessage());

            return $this->error($id, -32000, $e->getMessage());
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $this->tokens->recordAudit($token, $method, $this->extractToolName($params), 'error', $clientIp, $durationMs, $e->getMessage());

            return $this->error($id, -32603, 'Internal server error.');
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handleInitialize(array $params): array
    {
        $requested = (string) ($params['protocolVersion'] ?? self::LATEST_VERSION);
        $negotiated = in_array($requested, self::SUPPORTED_VERSIONS, true)
            ? $requested
            : self::LATEST_VERSION;

        return [
            'protocolVersion' => $negotiated,
            'capabilities' => [
                'tools' => ['listChanged' => false],
                'resources' => ['subscribe' => false, 'listChanged' => false],
                'prompts' => ['listChanged' => false],
            ],
            'serverInfo' => [
                'name' => 'pelimcp',
                'version' => '1.3.0',
            ],
            'instructions' => 'PeliMCP — MCP Server for Pelican Panel. Use tools/list to inspect available scoped tools. Always verify server identifiers before running mutating power, console, or file write operations.',
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handleToolCall(array $params, McpToken $token, ?string $clientIp, float $startedAt): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        if ($name === '') {
            throw new InvalidArgumentException('Tool name is required.');
        }

        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        try {
            $outcome = $this->tools->execute($name, $arguments, $token);
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

            $this->tokens->recordAudit($token, 'tools/call', $name, 'ok', $clientIp, $durationMs, $outcome['summary']);

            if (in_array($name, ['send_power_action', 'send_console_command', 'write_server_file', 'rollback_server_file', 'delete_server_files', 'restore_server_backup', 'delete_server_backup', 'suspend_server', 'reinstall_server'], true)) {
                $this->webhooks->notify('mutating', "MCP Tool Executed: {$name}", "Token: {$token->name}\nSummary: {$outcome['summary']}", 'info');
            }

            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => json_encode($outcome['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
                    ],
                ],
                'isError' => false,
            ];
        } catch (Throwable $e) {
            $durationMs = (int) round((microtime(true) - $startedAt) * 1000);
            $status = $e instanceof RuntimeException ? 'denied' : 'error';
            $this->tokens->recordAudit($token, 'tools/call', $name, $status, $clientIp, $durationMs, $e->getMessage());

            if ($status === 'denied') {
                $this->webhooks->notify('denied', "MCP Action Blocked: {$name}", "Token: {$token->name}\nIP: " . ($clientIp ?? '-') . "\nReason: {$e->getMessage()}", 'warning');
            }

            return [
                'content' => [
                    [
                        'type' => 'text',
                        'text' => $e->getMessage(),
                    ],
                ],
                'isError' => true,
            ];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function listResources(McpToken $token): array
    {
        $resources = [];

        if ($token->isCustomerToken()) {
            if ($token->hasScope('servers:read')) {
                $resources[] = [
                    'uri' => 'pelican://server',
                    'name' => 'Bound Server Details',
                    'description' => 'Details, limits, and allocations for the server bound to this customer MCP token.',
                    'mimeType' => 'application/json',
                ];
            }

            return $resources;
        }

        if ($token->hasScope('panel:read')) {
            $resources[] = [
                'uri' => 'pelican://overview',
                'name' => 'Panel Overview',
                'description' => 'Live summary of Pelican Panel counts, runtime versions, and installed plugins.',
                'mimeType' => 'application/json',
            ];
        }

        if ($token->hasScope('servers:read')) {
            $resources[] = [
                'uri' => 'pelican://servers',
                'name' => 'Servers List',
                'description' => 'Current list of Pelican game servers with node, egg, and resource limits.',
                'mimeType' => 'application/json',
            ];
        }

        if ($token->hasScope('nodes:read')) {
            $resources[] = [
                'uri' => 'pelican://nodes',
                'name' => 'Nodes List',
                'description' => 'Current list of Wings nodes and capacity.',
                'mimeType' => 'application/json',
            ];
        }

        if ($token->hasScope('eggs:read')) {
            $resources[] = [
                'uri' => 'pelican://eggs',
                'name' => 'Eggs List',
                'description' => 'Installed Pelican Eggs catalog.',
                'mimeType' => 'application/json',
            ];
        }

        return $resources;
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handleResourceRead(array $params, McpToken $token): array
    {
        $uri = trim((string) ($params['uri'] ?? ''));

        $toolName = match ($uri) {
            'pelican://server' => 'get_server',
            'pelican://overview' => 'panel_overview',
            'pelican://servers' => 'list_servers',
            'pelican://nodes' => 'list_nodes',
            'pelican://eggs' => 'list_eggs',
            default => throw new InvalidArgumentException("Unknown MCP resource URI: {$uri}"),
        };

        $outcome = $this->tools->execute($toolName, [], $token);

        return [
            'contents' => [
                [
                    'uri' => $uri,
                    'mimeType' => 'application/json',
                    'text' => json_encode($outcome['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}',
                ],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function listPrompts(): array
    {
        return [
            [
                'name' => 'diagnose-server',
                'description' => 'Inspect a Pelican server configuration, live Wings resources, and recent logs to diagnose issues.',
                'arguments' => [
                    [
                        'name' => 'server',
                        'description' => 'Server ID, uuid_short, or UUID.',
                        'required' => true,
                    ],
                ],
            ],
            [
                'name' => 'panel-health-check',
                'description' => 'Run a full read-only health and capacity audit across Pelican Panel nodes, servers, and eggs.',
                'arguments' => [],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function handlePromptGet(array $params): array
    {
        $name = trim((string) ($params['name'] ?? ''));
        $args = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];

        return match ($name) {
            'diagnose-server' => [
                'description' => 'Diagnose a Pelican game server',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            'type' => 'text',
                            'text' => sprintf(
                                'Diagnose Pelican server "%s". Call get_server, get_server_resources, and list_server_files (directory "/"), then inspect relevant log/config files before proposing any changes.',
                                (string) ($args['server'] ?? '<server_id>'),
                            ),
                        ],
                    ],
                ],
            ],
            'panel-health-check' => [
                'description' => 'Audit Pelican Panel health & capacity',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => [
                            'type' => 'text',
                            'text' => 'Perform a read-only Pelican Panel health check. Call panel_overview, list_nodes, and list_servers. Summarize node capacity, maintenance flags, offline/installing servers, and any anomalies.',
                        ],
                    ],
                ],
            ],
            default => throw new InvalidArgumentException("Unknown MCP prompt: {$name}"),
        };
    }

    /**
     * @param array<string, mixed> $params
     */
    protected function extractToolName(array $params): ?string
    {
        return is_string($params['name'] ?? null) ? $params['name'] : null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function error(mixed $id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => [
                'code' => $code,
                'message' => $message,
            ],
        ];
    }
}
