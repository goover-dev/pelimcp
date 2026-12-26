<?php

declare(strict_types=1);

namespace goover\McpServer\Providers;

use goover\McpServer\Services\McpProtocolHandler;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use goover\McpServer\Services\McpToolRegistry;
use Illuminate\Support\ServiceProvider;

class McpServerServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(McpSettingsStore::class);
        $this->app->singleton(McpTokenService::class);
        $this->app->singleton(McpToolRegistry::class);
        $this->app->singleton(McpProtocolHandler::class);
    }

    public function boot(): void
    {
        $basePath = dirname(__DIR__, 2);

        $this->loadMigrationsFrom($basePath . '/database/migrations');
        $this->loadRoutesFrom($basePath . '/routes/api.php');
        $this->loadViewsFrom($basePath . '/resources/views', 'mcp-server');
        $this->loadTranslationsFrom($basePath . '/lang', 'mcp-server');
    }
}
