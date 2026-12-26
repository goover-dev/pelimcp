<?php

declare(strict_types=1);

use goover\McpServer\Http\Controllers\McpEndpointController;
use goover\McpServer\Http\Middleware\AuthenticateMcpToken;
use Illuminate\Support\Facades\Route;

Route::prefix('api/mcp')
    ->middleware([AuthenticateMcpToken::class])
    ->group(function (): void {
        Route::post('/', [McpEndpointController::class, 'handle'])->name('mcp-server.endpoint');
        Route::get('/', [McpEndpointController::class, 'info'])->name('mcp-server.info');
        Route::delete('/', [McpEndpointController::class, 'terminate'])->name('mcp-server.terminate');
    });
