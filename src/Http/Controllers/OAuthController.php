<?php

declare(strict_types=1);

namespace goover\McpServer\Http\Controllers;

use App\Models\Server;
use App\Models\Subuser;
use goover\McpServer\Models\McpOAuthClient;
use goover\McpServer\Models\McpOAuthCode;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;

class OAuthController extends Controller
{
    public function __construct(
        protected McpSettingsStore $settings,
        protected McpTokenService $tokens,
    ) {}

    /**
     * RFC 9728 OAuth Protected Resource Metadata.
     */
    public function protectedResourceMetadata(): JsonResponse
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            return response()->json(['error' => 'oauth_disabled'], 404);
        }

        $base = rtrim((string) config('app.url', 'http://localhost'), '/');

        return response()->json([
            'resource' => $base . '/api/mcp',
            'authorization_servers' => [$base],
            'bearer_methods_supported' => ['header'],
            'scopes_supported' => McpSettingsStore::ALL_SCOPES,
        ]);
    }

    /**
     * RFC 8414 OAuth 2.1 Authorization Server Metadata.
     */
    public function authorizationServerMetadata(): JsonResponse
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            return response()->json(['error' => 'oauth_disabled'], 404);
        }

        $base = rtrim((string) config('app.url', 'http://localhost'), '/');

        return response()->json([
            'issuer' => $base,
            'authorization_endpoint' => $base . '/mcp/oauth/authorize',
            'token_endpoint' => $base . '/api/mcp/oauth/token',
            'registration_endpoint' => $base . '/api/mcp/oauth/register',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['none'],
            'scopes_supported' => McpSettingsStore::ALL_SCOPES,
        ]);
    }

    /**
     * RFC 7591 Dynamic Client Registration (with strict redirect URI validation).
     */
    public function registerClient(Request $request): JsonResponse
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            return response()->json(['error' => 'oauth_disabled'], 403);
        }

        $payload = $request->json()->all();
        $clientName = trim((string) ($payload['client_name'] ?? 'MCP Client'));
        $redirectUris = is_array($payload['redirect_uris'] ?? null) ? $payload['redirect_uris'] : [];

        if ($redirectUris === []) {
            return response()->json(['error' => 'invalid_redirect_uri', 'error_description' => 'At least one redirect_uri is required.'], 400);
        }

        $validUris = [];
        foreach ($redirectUris as $uri) {
            $u = trim((string) $uri);
            if (! $this->isAllowedRedirectUri($u)) {
                return response()->json(['error' => 'invalid_redirect_uri', 'error_description' => "Redirect URI not permitted: {$u}"], 400);
            }
            $validUris[] = $u;
        }

        $client = McpOAuthClient::query()->create([
            'client_id' => 'pmcp_cli_' . Str::random(24),
            'client_name' => mb_substr($clientName ?: 'MCP Client', 0, 160),
            'redirect_uris' => array_values(array_unique($validUris)),
        ]);

        return response()->json([
            'client_id' => $client->client_id,
            'client_name' => $client->client_name,
            'redirect_uris' => $client->redirect_uris,
            'grant_types' => ['authorization_code'],
            'response_types' => ['code'],
            'token_endpoint_auth_method' => 'none',
        ], 201);
    }

    /**
     * Display OAuth 2.1 consent screen for an authenticated Pelican user.
     */
    public function showConsent(Request $request): View|Response
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            abort(404, 'OAuth 2.1 is disabled.');
        }

        $clientId = trim((string) $request->query('client_id', ''));
        $redirectUri = trim((string) $request->query('redirect_uri', ''));
        $codeChallenge = trim((string) $request->query('code_challenge', ''));
        $challengeMethod = strtoupper(trim((string) $request->query('code_challenge_method', 'S256')));
        $state = (string) $request->query('state', '');

        $client = McpOAuthClient::query()->where('client_id', $clientId)->first();
        if (! $client instanceof McpOAuthClient || ! in_array($redirectUri, $client->redirect_uris ?? [], true)) {
            abort(400, 'Invalid OAuth client_id or redirect_uri.');
        }

        if ($codeChallenge === '' || $challengeMethod !== 'S256') {
            abort(400, 'PKCE with S256 code_challenge is required.');
        }

        $user = $request->user();
        $isAdmin = $user !== null && method_exists($user, 'isAdmin') && $user->isAdmin();

        $servers = $this->accessibleEnabledServers($user->id, $isAdmin);

        return view('pelimcp::oauth-consent', [
            'client' => $client,
            'redirectUri' => $redirectUri,
            'codeChallenge' => $codeChallenge,
            'state' => $state,
            'isAdmin' => $isAdmin,
            'servers' => $servers,
            'customerScopes' => McpSettingsStore::customerScopeLabels(),
            'adminScopes' => McpSettingsStore::scopeLabels(),
        ]);
    }

    /**
     * Handle user approval/denial on the OAuth 2.1 consent form.
     */
    public function approveConsent(Request $request): RedirectResponse
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            abort(404);
        }

        $clientId = trim((string) $request->input('client_id', ''));
        $redirectUri = trim((string) $request->input('redirect_uri', ''));
        $codeChallenge = trim((string) $request->input('code_challenge', ''));
        $state = (string) $request->input('state', '');
        $decision = (string) $request->input('decision', 'deny');

        $client = McpOAuthClient::query()->where('client_id', $clientId)->first();
        if (! $client instanceof McpOAuthClient || ! in_array($redirectUri, $client->redirect_uris ?? [], true)) {
            abort(400, 'Invalid OAuth client_id or redirect_uri.');
        }

        if ($decision !== 'approve') {
            return redirect()->away($this->appendQuery($redirectUri, array_filter([
                'error' => 'access_denied',
                'state' => $state !== '' ? $state : null,
            ])));
        }

        $user = $request->user();
        $isAdmin = $user !== null && method_exists($user, 'isAdmin') && $user->isAdmin();
        $target = (string) $request->input('target', '');
        $requestedScopes = is_array($request->input('scopes')) ? $request->input('scopes') : [];

        $serverId = null;
        if ($target === 'panel_admin') {
            if (! $isAdmin) {
                abort(403, 'Only panel administrators can authorize panel-wide MCP tokens.');
            }
            $validScopes = array_values(array_intersect(McpSettingsStore::ALL_SCOPES, $requestedScopes));
        } else {
            $serverId = (int) $target;
            $server = Server::query()->find($serverId);
            if (! $server instanceof Server || ! $this->settings->isServerEnabledForCustomer($server)) {
                abort(403, 'Selected server does not have customer MCP enabled.');
            }
            $allowedForUser = $this->tokens->allowedScopesForUserOnServer($user->id, $server->id);
            $validScopes = array_values(array_intersect($allowedForUser, $requestedScopes));
        }

        if ($validScopes === []) {
            $validScopes = ['servers:read'];
        }

        $rawCode = bin2hex(random_bytes(32));
        McpOAuthCode::query()->create([
            'code_hash' => hash('sha256', $rawCode),
            'client_id' => $client->client_id,
            'user_id' => $user->id,
            'server_id' => $serverId,
            'scopes' => $validScopes,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            'redirect_uri' => $redirectUri,
            'expires_at' => Carbon::now()->addMinutes(5),
            'created_at' => Carbon::now(),
        ]);

        return redirect()->away($this->appendQuery($redirectUri, array_filter([
            'code' => $rawCode,
            'state' => $state !== '' ? $state : null,
        ])));
    }

    /**
     * Exchange an OAuth 2.1 authorization code + PKCE verifier for a scoped PeliMCP Bearer token.
     */
    public function exchangeToken(Request $request): JsonResponse
    {
        $cfg = $this->settings->all();
        if (! $cfg['enabled'] || ! $cfg['oauth_enabled']) {
            return response()->json(['error' => 'invalid_request', 'error_description' => 'OAuth 2.1 is disabled.'], 403);
        }

        $grantType = (string) $request->input('grant_type', '');
        $code = (string) $request->input('code', '');
        $clientId = (string) $request->input('client_id', '');
        $redirectUri = (string) $request->input('redirect_uri', '');
        $codeVerifier = (string) $request->input('code_verifier', '');

        if ($grantType !== 'authorization_code' || $code === '' || $clientId === '' || $codeVerifier === '') {
            return response()->json(['error' => 'invalid_request'], 400);
        }

        $record = McpOAuthCode::query()
            ->where('code_hash', hash('sha256', $code))
            ->where('client_id', $clientId)
            ->first();

        if (! $record instanceof McpOAuthCode || $record->used_at !== null || $record->expires_at->isPast()) {
            return response()->json(['error' => 'invalid_grant', 'error_description' => 'Authorization code is invalid, expired, or already used.'], 400);
        }

        if ($redirectUri !== '' && $record->redirect_uri !== $redirectUri) {
            return response()->json(['error' => 'invalid_grant', 'error_description' => 'redirect_uri mismatch.'], 400);
        }

        // Verify PKCE S256 challenge
        $computed = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
        if (! hash_equals($record->code_challenge, $computed)) {
            return response()->json(['error' => 'invalid_grant', 'error_description' => 'PKCE code_verifier verification failed.'], 400);
        }

        $record->used_at = Carbon::now();
        $record->save();

        $client = McpOAuthClient::query()->where('client_id', $clientId)->first();
        $tokenName = 'OAuth: ' . ($client?->client_name ?? 'MCP Client');

        $created = $this->tokens->create(
            name: mb_substr($tokenName, 0, 120),
            scopes: is_array($record->scopes) ? $record->scopes : ['servers:read'],
            userId: $record->user_id,
            readOnly: false,
            expiresInDays: 30,
            serverId: $record->server_id,
        );

        return response()->json([
            'access_token' => $created['plain_text'],
            'token_type' => 'Bearer',
            'expires_in' => 30 * 86400,
            'scope' => implode(' ', $created['token']->scopes ?? []),
        ]);
    }

    /**
     * @return array<int, Server>
     */
    protected function accessibleEnabledServers(int $userId, bool $isAdmin): array
    {
        $query = Server::query()->orderBy('name');
        if (! $isAdmin) {
            $subIds = Subuser::query()->where('user_id', $userId)->pluck('server_id')->all();
            $query->where(function ($q) use ($userId, $subIds): void {
                $q->where('owner_id', $userId);
                if ($subIds !== []) {
                    $q->orWhereIn('id', $subIds);
                }
            });
        }

        return $query->get()->filter(
            fn (Server $s): bool => $this->settings->isServerEnabledForCustomer($s)
        )->values()->all();
    }

    protected function isAllowedRedirectUri(string $uri): bool
    {
        $parsed = parse_url($uri);
        if (! is_array($parsed) || empty($parsed['scheme'])) {
            return false;
        }

        $scheme = strtolower((string) $parsed['scheme']);
        $host = strtolower((string) ($parsed['host'] ?? ''));

        if ($scheme === 'https' && $host !== '') {
            return true;
        }

        if ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) {
            return true;
        }

        // Allow well-known desktop AI client custom schemes
        return in_array($scheme, ['cursor', 'vscode', 'vscode-insiders', 'claude', 'antigravity'], true);
    }

    /**
     * @param array<string, string> $params
     */
    protected function appendQuery(string $uri, array $params): string
    {
        if ($params === []) {
            return $uri;
        }

        return $uri . (str_contains($uri, '?') ? '&' : '?') . http_build_query($params);
    }
}
