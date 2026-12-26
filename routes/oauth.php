<?php

declare(strict_types=1);

use goover\McpServer\Http\Controllers\OAuthController;
use goover\McpServer\Http\Middleware\HandleMcpCors;
use Illuminate\Support\Facades\Route;

Route::middleware([HandleMcpCors::class])->group(function (): void {
    Route::get('/.well-known/oauth-protected-resource', [OAuthController::class, 'protectedResourceMetadata'])
        ->name('pelimcp.oauth.protected-resource');
    Route::get('/.well-known/oauth-authorization-server', [OAuthController::class, 'authorizationServerMetadata'])
        ->name('pelimcp.oauth.auth-server');

    Route::post('/api/mcp/oauth/register', [OAuthController::class, 'registerClient'])
        ->name('pelimcp.oauth.register');
    Route::post('/api/mcp/oauth/token', [OAuthController::class, 'exchangeToken'])
        ->name('pelimcp.oauth.token');
});

Route::middleware(['web', 'auth'])->group(function (): void {
    Route::get('/mcp/oauth/authorize', [OAuthController::class, 'showConsent'])
        ->name('pelimcp.oauth.authorize');
    Route::post('/mcp/oauth/authorize', [OAuthController::class, 'approveConsent'])
        ->name('pelimcp.oauth.approve');
});
