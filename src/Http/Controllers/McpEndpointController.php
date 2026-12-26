<?php

declare(strict_types=1);

namespace goover\McpServer\Http\Controllers;

use goover\McpServer\Http\Middleware\AuthenticateMcpToken;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\McpProtocolHandler;
use goover\McpServer\Services\McpSettingsStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;

class McpEndpointController extends Controller
{
    public function __construct(
        protected McpProtocolHandler $protocol,
        protected McpSettingsStore $settings,
    ) {}

    /**
     * Handle MCP Streamable HTTP JSON-RPC 2.0 POST requests (single or batch).
     */
    public function handle(Request $request): JsonResponse|Response
    {
        /** @var McpToken $token */
        $token = $request->attributes->get(AuthenticateMcpToken::REQUEST_TOKEN_ATTR);

        $raw = $request->getContent();
        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return response()->json([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => [
                    'code' => -32700,
                    'message' => 'Parse error: request body must be valid JSON.',
                ],
            ], 400);
        }

        $sessionId = (string) ($request->header('Mcp-Session-Id') ?: Str::uuid());

        // Handle JSON-RPC batch request
        if (array_is_list($decoded)) {
            if ($decoded === []) {
                return response()->json([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => [
                        'code' => -32600,
                        'message' => 'Invalid Request: empty JSON-RPC batch.',
                    ],
                ], 400);
            }

            $responses = [];
            foreach ($decoded as $item) {
                if (! is_array($item)) {
                    $responses[] = [
                        'jsonrpc' => '2.0',
                        'id' => null,
                        'error' => ['code' => -32600, 'message' => 'Invalid Request'],
                    ];

                    continue;
                }

                $reply = $this->protocol->dispatch($item, $token, $request->ip());
                if ($reply !== null) {
                    $responses[] = $reply;
                }
            }

            if ($responses === []) {
                return response('', 202)->header('Mcp-Session-Id', $sessionId);
            }

            return response()->json($responses, 200)
                ->header('Mcp-Session-Id', $sessionId);
        }

        // Single JSON-RPC request / notification
        $reply = $this->protocol->dispatch($decoded, $token, $request->ip());

        if ($reply === null) {
            return response('', 202)->header('Mcp-Session-Id', $sessionId);
        }

        return response()->json($reply, 200)
            ->header('Mcp-Session-Id', $sessionId);
    }

    /**
     * Authenticated endpoint discovery / health check for GET /api/mcp.
     */
    public function info(Request $request): JsonResponse
    {
        /** @var McpToken $token */
        $token = $request->attributes->get(AuthenticateMcpToken::REQUEST_TOKEN_ATTR);
        $settings = $this->settings->all();

        return response()->json([
            'server' => [
                'name' => 'pelimcp',
                'version' => '1.3.0',
                'protocolVersions' => McpProtocolHandler::SUPPORTED_VERSIONS,
                'transport' => 'streamable-http',
            ],
            'status' => 'ok',
            'mode' => $token->isCustomerToken() ? 'customer-server' : 'panel-admin',
            'serverId' => $token->server_id,
            'readOnly' => $settings['read_only_mode'] || $token->read_only || ($token->isCustomerToken() && $this->settings->isServerReadOnly((int) $token->server_id)),
            'token' => [
                'name' => $token->name,
                'prefix' => $token->token_prefix,
                'scopes' => $token->scopes,
            ],
        ]);
    }

    /**
     * Session termination per MCP Streamable HTTP specification.
     */
    public function terminate(): Response
    {
        return response('', 204);
    }
}
