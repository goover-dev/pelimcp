<?php

declare(strict_types=1);

namespace goover\McpServer\Http\Middleware;

use Closure;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMcpToken
{
    public const REQUEST_TOKEN_ATTR = 'mcp_token';

    public function __construct(
        protected McpSettingsStore $settings,
        protected McpTokenService $tokens,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->all()['enabled']) {
            return $this->jsonRpcError(503, -32000, 'MCP server is currently disabled by an administrator.');
        }

        $bearer = (string) $request->bearerToken();
        if ($bearer === '') {
            return $this->jsonRpcError(401, -32001, 'Missing Authorization Bearer token.');
        }

        $token = $this->tokens->resolve($bearer);
        if ($token === null) {
            $this->tokens->recordAudit(null, 'auth', null, 'denied', $request->ip(), 0, 'Invalid, disabled, or expired MCP token');

            return $this->jsonRpcError(401, -32001, 'Invalid, disabled, or expired MCP token.');
        }

        if (! $this->tokens->isIpAllowed($token, $request->ip())) {
            $this->tokens->recordAudit($token, 'auth', null, 'denied', $request->ip(), 0, 'Client IP not in token allowlist');

            return $this->jsonRpcError(403, -32003, 'Client IP address is not permitted for this MCP token.');
        }

        $customerDenial = $this->tokens->validateCustomerAccess($token);
        if ($customerDenial !== null) {
            $this->tokens->recordAudit($token, 'auth', null, 'denied', $request->ip(), 0, $customerDenial);

            return $this->jsonRpcError(403, -32003, $customerDenial);
        }

        $rateKey = 'pelimcp:token:' . $token->id;
        $maxAttempts = max(5, $token->rate_limit_per_minute);
        if (RateLimiter::tooManyAttempts($rateKey, $maxAttempts)) {
            $retryAfter = RateLimiter::availableIn($rateKey);
            $this->tokens->recordAudit($token, 'rate_limit', null, 'denied', $request->ip(), 0, 'Rate limit exceeded');

            return $this->jsonRpcError(429, -32029, 'Rate limit exceeded. Try again in ' . $retryAfter . ' seconds.')
                ->header('Retry-After', (string) $retryAfter);
        }

        RateLimiter::hit($rateKey, 60);
        $this->tokens->recordUsage($token, $request->ip());

        $request->attributes->set(self::REQUEST_TOKEN_ATTR, $token);

        return $next($request);
    }

    protected function jsonRpcError(int $httpStatus, int $rpcCode, string $message): JsonResponse
    {
        return response()->json([
            'jsonrpc' => '2.0',
            'id' => null,
            'error' => [
                'code' => $rpcCode,
                'message' => $message,
            ],
        ], $httpStatus);
    }
}
