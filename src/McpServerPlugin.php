<?php

declare(strict_types=1);

namespace goover\McpServer;

use App\Contracts\Plugins\HasPluginSettings;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use goover\McpServer\Filament\Admin\Pages\McpServerPage;
use goover\McpServer\Filament\Server\Pages\ServerMcpPage;
use goover\McpServer\Services\McpSettingsStore;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\View;

class McpServerPlugin implements Plugin, HasPluginSettings
{
    public function getId(): string
    {
        return 'pelimcp';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'admin') {
            $panel->pages([
                McpServerPage::class,
            ]);
        }

        if ($panel->getId() === 'server') {
            $panel->pages([
                ServerMcpPage::class,
            ]);
        }
    }

    public function boot(Panel $panel): void
    {
        $basePath = dirname(__DIR__);
        View::addNamespace('pelimcp', $basePath . '/resources/views');
        Lang::addNamespace('pelimcp', $basePath . '/lang');
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        return filament(app(static::class)->getId());
    }

    /**
     * Initial data for Pelican's built-in Plugins Manager settings modal.
     *
     * @return array<string, mixed>
     */
    public function getSettingsFormData(): array
    {
        return app(McpSettingsStore::class)->all();
    }

    /**
     * Form schema for Pelican's built-in Plugins Manager settings modal.
     *
     * @return array<int, mixed>
     */
    public function getSettingsForm(): array
    {
        $settings = app(McpSettingsStore::class)->all();

        return [
            Toggle::make('enabled')
                ->label(trans('pelimcp::messages.fields.enabled'))
                ->helperText(trans('pelimcp::messages.fields.enabled_help'))
                ->default($settings['enabled']),
            Toggle::make('read_only_mode')
                ->label(trans('pelimcp::messages.fields.read_only_mode'))
                ->helperText(trans('pelimcp::messages.fields.read_only_mode_help'))
                ->default($settings['read_only_mode']),
            Toggle::make('audit_logging')
                ->label(trans('pelimcp::messages.fields.audit_logging'))
                ->default($settings['audit_logging']),
            TextInput::make('default_rate_limit')
                ->label(trans('pelimcp::messages.fields.default_rate_limit'))
                ->numeric()
                ->minValue(5)
                ->maxValue(1000)
                ->default($settings['default_rate_limit'])
                ->required(),
            TextInput::make('audit_retention_days')
                ->label(trans('pelimcp::messages.fields.audit_retention_days'))
                ->numeric()
                ->minValue(1)
                ->maxValue(365)
                ->default($settings['audit_retention_days'])
                ->required(),
            CheckboxList::make('enabled_categories')
                ->label(trans('pelimcp::messages.fields.enabled_categories'))
                ->options(McpSettingsStore::categoryLabels())
                ->default($settings['enabled_categories'])
                ->columns(3),
        ];
    }

    public function saveSettings(array $data): void
    {
        app(McpSettingsStore::class)->save($data);

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.settings_saved'))
            ->success()
            ->send();
    }
}
