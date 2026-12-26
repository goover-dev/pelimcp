<?php

declare(strict_types=1);

namespace goover\McpServer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HandleMcpCors
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('OPTIONS')) {
            $response = response('', 204);
        } else {
            $response = $next($request);
        }

        $origin = (string) $request->headers->get('Origin', '*');

        $response->headers->set('Access-Control-Allow-Origin', $origin !== '' ? $origin : '*');
        $response->headers->set('Vary', 'Origin');
        $response->headers->set('Access-Control-Allow-Methods', 'GET, POST, DELETE, OPTIONS');
        $response->headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept, Mcp-Session-Id, MCP-Protocol-Version');
        $response->headers->set('Access-Control-Expose-Headers', 'Mcp-Session-Id');
        $response->headers->set('Access-Control-Max-Age', '86400');

        return $response;
    }
}
