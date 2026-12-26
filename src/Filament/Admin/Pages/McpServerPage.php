<?php

declare(strict_types=1);

namespace goover\McpServer\Filament\Admin\Pages;

use App\Enums\TablerIcon;
use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpFileSnapshot;
use goover\McpServer\Models\McpServerSetting;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\AntiCheatGuard;
use goover\McpServer\Services\GameModuleManager;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use Illuminate\Support\Facades\Schema as DbSchema;
use Illuminate\Support\Facades\Storage;
use Throwable;

class McpServerPage extends Page implements HasForms
{
    use InteractsWithForms;

    protected static string|\BackedEnum|null $navigationIcon = TablerIcon::Cpu;

    protected static ?string $slug = 'pelimcp';

    protected string $view = 'pelimcp::pelimcp';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public ?string $newlyCreatedToken = null;

    public ?string $newlyCreatedTokenName = null;

    public static function getNavigationLabel(): string
    {
        return trans('pelimcp::messages.navigation_label');
    }

    public function getTitle(): string
    {
        return trans('pelimcp::messages.page_title');
    }

    public static function getNavigationGroup(): ?string
    {
        return 'Administration';
    }

    public static function canAccess(): bool
    {
        $u = user();

        return $u !== null && method_exists($u, 'isAdmin') && $u->isAdmin();
    }

    public function mount(): void
    {
        $all = app(McpSettingsStore::class)->all();
        $all['custom_blocked_commands'] = implode("\n", $all['custom_blocked_commands']);
        $all['custom_protected_paths'] = implode("\n", $all['custom_protected_paths']);
        $this->form->fill($all);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(trans('pelimcp::messages.sections.global_settings_title'))
                    ->description(trans('pelimcp::messages.sections.global_settings_description'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('enabled')
                            ->label(trans('pelimcp::messages.fields.enabled'))
                            ->helperText(trans('pelimcp::messages.fields.enabled_help')),
                        Toggle::make('read_only_mode')
                            ->label(trans('pelimcp::messages.fields.read_only_mode'))
                            ->helperText(trans('pelimcp::messages.fields.read_only_mode_help')),
                        Toggle::make('audit_logging')
                            ->label(trans('pelimcp::messages.fields.audit_logging')),
                        TextInput::make('default_rate_limit')
                            ->label(trans('pelimcp::messages.fields.default_rate_limit'))
                            ->numeric()
                            ->minValue(5)
                            ->maxValue(1000)
                            ->required(),
                        TextInput::make('audit_retention_days')
                            ->label(trans('pelimcp::messages.fields.audit_retention_days'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(365)
                            ->required(),
                    ]),
                Section::make(trans('pelimcp::messages.sections.customer_settings_title'))
                    ->description(trans('pelimcp::messages.sections.customer_settings_description'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('allow_customer_mcp')
                            ->label(trans('pelimcp::messages.fields.allow_customer_mcp'))
                            ->helperText(trans('pelimcp::messages.fields.allow_customer_mcp_help')),
                        Toggle::make('customer_enable_all_servers')
                            ->label(trans('pelimcp::messages.fields.customer_enable_all_servers'))
                            ->helperText(trans('pelimcp::messages.fields.customer_enable_all_servers_help')),
                        TextInput::make('customer_max_tokens')
                            ->label(trans('pelimcp::messages.fields.customer_max_tokens'))
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(50)
                            ->required(),
                        CheckboxList::make('customer_allowed_scopes')
                            ->label(trans('pelimcp::messages.fields.customer_allowed_scopes'))
                            ->options(McpSettingsStore::customerScopeLabels())
                            ->columns(2)
                            ->columnSpanFull(),
                    ]),
                Section::make(trans('pelimcp::messages.sections.guardrails_title'))
                    ->description(trans('pelimcp::messages.sections.guardrails_description'))
                    ->columns(2)
                    ->schema([
                        Toggle::make('oauth_enabled')
                            ->label(trans('pelimcp::messages.fields.oauth_enabled'))
                            ->helperText(trans('pelimcp::messages.fields.oauth_enabled_help')),
                        TextInput::make('max_snapshots_per_server')
                            ->label(trans('pelimcp::messages.fields.max_snapshots_per_server'))
                            ->numeric()
                            ->minValue(5)
                            ->maxValue(100)
                            ->required(),
                        Textarea::make('custom_blocked_commands')
                            ->label(trans('pelimcp::messages.fields.custom_blocked_commands'))
                            ->placeholder("ban\nkickall")
                            ->helperText(trans('pelimcp::messages.fields.custom_blocked_commands_help'))
                            ->rows(3),
                        Textarea::make('custom_protected_paths')
                            ->label(trans('pelimcp::messages.fields.custom_protected_paths'))
                            ->placeholder("*.secret\n/config/private.yml")
                            ->helperText(trans('pelimcp::messages.fields.custom_protected_paths_help'))
                            ->rows(3),
                    ]),
                Section::make(trans('pelimcp::messages.sections.webhooks_title'))
                    ->description(trans('pelimcp::messages.sections.webhooks_description'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('webhook_url')
                            ->label(trans('pelimcp::messages.fields.webhook_url'))
                            ->password()
                            ->revealable()
                            ->placeholder('https://discord.com/api/webhooks/...')
                            ->helperText(trans('pelimcp::messages.fields.webhook_url_help'))
                            ->extraInputAttributes(['autocomplete' => 'new-password'])
                            ->columnSpanFull(),
                        Toggle::make('webhook_on_mutating')
                            ->label(trans('pelimcp::messages.fields.webhook_on_mutating')),
                        Toggle::make('webhook_on_denied')
                            ->label(trans('pelimcp::messages.fields.webhook_on_denied')),
                    ]),
                Section::make(trans('pelimcp::messages.sections.tool_categories_title'))
                    ->description(trans('pelimcp::messages.sections.tool_categories_description'))
                    ->schema([
                        CheckboxList::make('enabled_categories')
                            ->hiddenLabel()
                            ->options(McpSettingsStore::categoryLabels())
                            ->columns(3),
                    ]),
            ])
            ->statePath('data');
    }

    public function saveSettings(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        app(McpSettingsStore::class)->save($state);

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.settings_saved'))
            ->success()
            ->send();
    }

    public function toggleToken(int $tokenId): void
    {
        abort_unless(static::canAccess(), 403);

        $token = McpToken::query()->find($tokenId);
        if (! $token instanceof McpToken) {
            return;
        }

        $token->enabled = ! $token->enabled;
        $token->save();

        Notification::make()
            ->title($token->enabled
                ? trans('pelimcp::messages.notifications.token_enabled')
                : trans('pelimcp::messages.notifications.token_disabled'))
            ->success()
            ->send();
    }

    public function revokeToken(int $tokenId): void
    {
        abort_unless(static::canAccess(), 403);

        McpToken::query()->where('id', $tokenId)->delete();

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.token_revoked'))
            ->warning()
            ->send();
    }

    public function toggleServerSetting(int $settingId): void
    {
        abort_unless(static::canAccess(), 403);

        $setting = McpServerSetting::query()->find($settingId);
        if (! $setting instanceof McpServerSetting) {
            return;
        }

        $setting->enabled = ! $setting->enabled;
        $setting->save();

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.server_setting_saved'))
            ->success()
            ->send();
    }

    public function deleteServerSetting(int $settingId): void
    {
        abort_unless(static::canAccess(), 403);

        McpServerSetting::query()->where('id', $settingId)->delete();

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.server_setting_removed'))
            ->warning()
            ->send();
    }

    public function rollbackSnapshot(int $snapshotId): void
    {
        abort_unless(static::canAccess(), 403);

        $snapshot = McpFileSnapshot::query()->with('server')->find($snapshotId);
        if (! $snapshot instanceof McpFileSnapshot || ! $snapshot->server instanceof Server) {
            return;
        }

        try {
            $cfg = app(McpSettingsStore::class)->all();
            AntiCheatGuard::assertFileMutationAllowed($snapshot->file_path, $cfg['custom_protected_paths']);
            app(DaemonFileRepository::class)->setServer($snapshot->server)->putContent($snapshot->file_path, $snapshot->previous_content);

            Notification::make()
                ->title(trans('pelimcp::messages.notifications.snapshot_restored', ['path' => $snapshot->file_path]))
                ->success()
                ->send();
        } catch (Throwable $e) {
            Notification::make()
                ->title($e->getMessage())
                ->danger()
                ->send();
        }
    }

    /**
     * @return array<int, McpFileSnapshot>
     */
    public function getRecentSnapshots(): array
    {
        if (! DbSchema::hasTable('mcp_file_snapshots')) {
            return [];
        }

        return McpFileSnapshot::query()->with('server:id,name,uuid_short')->orderByDesc('id')->limit(15)->get()->all();
    }

    public function toggleGameModule(string $moduleId): void
    {
        abort_unless(static::canAccess(), 403);

        $state = app(GameModuleManager::class)->toggleModule($moduleId);
        if ($state === null) {
            return;
        }

        Notification::make()
            ->title($state
                ? trans('pelimcp::messages.notifications.module_enabled')
                : trans('pelimcp::messages.notifications.module_disabled'))
            ->success()
            ->send();
    }

    public function deleteGameModule(string $moduleId): void
    {
        abort_unless(static::canAccess(), 403);

        app(GameModuleManager::class)->deleteModule($moduleId);

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.module_deleted'))
            ->warning()
            ->send();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getGameModules(): array
    {
        return app(GameModuleManager::class)->listModules();
    }

    public function clearAuditLogs(): void
    {
        abort_unless(static::canAccess(), 403);

        if (DbSchema::hasTable('mcp_audit_logs')) {
            McpAuditLog::query()->delete();
        }

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.audit_cleared'))
            ->success()
            ->send();
    }

    public function dismissNewToken(): void
    {
        $this->newlyCreatedToken = null;
        $this->newlyCreatedTokenName = null;
    }

    public function getEndpointUrl(): string
    {
        return rtrim((string) config('app.url', 'http://localhost'), '/') . '/api/mcp';
    }

    /**
     * @return array<int, McpServerSetting>
     */
    public function getServerSettings(): array
    {
        if (! DbSchema::hasTable('mcp_server_settings')) {
            return [];
        }

        return McpServerSetting::query()->with('server:id,name,uuid_short')->orderByDesc('id')->get()->all();
    }

    /**
     * @return array<int, McpToken>
     */
    public function getTokens(): array
    {
        if (! DbSchema::hasTable('mcp_tokens')) {
            return [];
        }

        return McpToken::query()->with('server:id,name,uuid_short')->orderByDesc('id')->get()->all();
    }

    /**
     * @return array<int, McpAuditLog>
     */
    public function getRecentLogs(): array
    {
        if (! DbSchema::hasTable('mcp_audit_logs')) {
            return [];
        }

        return McpAuditLog::query()->orderByDesc('id')->limit(25)->get()->all();
    }

    public function getClientConfigSnippet(): string
    {
        $tokenPlaceholder = $this->newlyCreatedToken ?? '<YOUR_MCP_TOKEN>';

        return json_encode([
            'mcpServers' => [
                'pelimcp' => [
                    'url' => $this->getEndpointUrl(),
                    'headers' => [
                        'Authorization' => 'Bearer ' . $tokenPlaceholder,
                    ],
                ],
            ],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('upload_game_module')
                ->label(trans('pelimcp::messages.actions.upload_module'))
                ->icon(TablerIcon::Upload)
                ->color('success')
                ->schema([
                    FileUpload::make('module_file')
                        ->label(trans('pelimcp::messages.fields.module_file'))
                        ->helperText(trans('pelimcp::messages.fields.module_file_help'))
                        ->disk('local')
                        ->directory('pelimcp-uploads')
                        ->acceptedFileTypes(['application/json', 'application/zip', 'application/x-zip-compressed', '.json', '.zip'])
                        ->maxSize(512)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $relative = (string) ($data['module_file'] ?? '');
                    $disk = Storage::disk('local');
                    $fullPath = $disk->path($relative);

                    try {
                        $result = app(GameModuleManager::class)->importFromUploadedFile($fullPath);
                        $mod = $result['module'];

                        $title = $result['action'] === 'updated'
                            ? trans('pelimcp::messages.notifications.module_updated', ['name' => $mod['name'], 'version' => $mod['version']])
                            : trans('pelimcp::messages.notifications.module_installed', ['name' => $mod['name'], 'version' => $mod['version']]);

                        Notification::make()->title($title)->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title($e->getMessage())->danger()->send();
                    } finally {
                        if ($relative !== '' && $disk->exists($relative)) {
                            $disk->delete($relative);
                        }
                    }
                }),

            Action::make('configure_server_mcp')
                ->label(trans('pelimcp::messages.actions.configure_server'))
                ->icon(TablerIcon::Server)
                ->color('info')
                ->schema([
                    Select::make('server_id')
                        ->label(trans('pelimcp::messages.fields.select_server'))
                        ->searchable()
                        ->required()
                        ->options(fn (): array => Server::query()
                            ->orderBy('name')
                            ->get(['id', 'name', 'uuid_short'])
                            ->mapWithKeys(fn (Server $s): array => [$s->id => "{$s->name} ({$s->uuid_short})"])
                            ->all()),
                    Toggle::make('enabled')
                        ->label(trans('pelimcp::messages.fields.server_mcp_enabled'))
                        ->default(true),
                    Toggle::make('read_only')
                        ->label(trans('pelimcp::messages.fields.server_mcp_read_only'))
                        ->default(false),
                    TextInput::make('max_tokens')
                        ->label(trans('pelimcp::messages.fields.customer_max_tokens'))
                        ->numeric()
                        ->minValue(1)
                        ->maxValue(50)
                        ->default(fn (): int => app(McpSettingsStore::class)->all()['customer_max_tokens'])
                        ->required(),
                    CheckboxList::make('allowed_scopes')
                        ->label(trans('pelimcp::messages.fields.customer_allowed_scopes'))
                        ->options(McpSettingsStore::customerScopeLabels())
                        ->default(fn (): array => app(McpSettingsStore::class)->all()['customer_allowed_scopes'])
                        ->columns(1),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    McpServerSetting::query()->updateOrCreate(
                        ['server_id' => (int) $data['server_id']],
                        [
                            'enabled' => (bool) ($data['enabled'] ?? true),
                            'read_only' => (bool) ($data['read_only'] ?? false),
                            'max_tokens' => max(1, min(50, (int) ($data['max_tokens'] ?? 5))),
                            'allowed_scopes' => is_array($data['allowed_scopes'] ?? null) ? $data['allowed_scopes'] : null,
                        ],
                    );

                    Notification::make()
                        ->title(trans('pelimcp::messages.notifications.server_setting_saved'))
                        ->success()
                        ->send();
                }),

            Action::make('create_token')
                ->label(trans('pelimcp::messages.actions.create_token'))
                ->icon(TablerIcon::Key)
                ->color('primary')
                ->schema([
                    TextInput::make('name')
                        ->label(trans('pelimcp::messages.fields.token_name'))
                        ->placeholder('Claude Desktop / Antigravity')
                        ->required()
                        ->maxLength(120),
                    CheckboxList::make('scopes')
                        ->label(trans('pelimcp::messages.fields.scopes'))
                        ->options(McpSettingsStore::scopeLabels())
                        ->default(['panel:read', 'servers:read', 'nodes:read', 'eggs:read'])
                        ->required()
                        ->columns(1),
                    Toggle::make('read_only')
                        ->label(trans('pelimcp::messages.fields.token_read_only'))
                        ->default(false),
                    Select::make('expires_in_days')
                        ->label(trans('pelimcp::messages.fields.expires_in'))
                        ->options([
                            '0' => trans('pelimcp::messages.expiry.never'),
                            '7' => trans('pelimcp::messages.expiry.7_days'),
                            '30' => trans('pelimcp::messages.expiry.30_days'),
                            '90' => trans('pelimcp::messages.expiry.90_days'),
                            '365' => trans('pelimcp::messages.expiry.365_days'),
                        ])
                        ->default('90')
                        ->required(),
                    TextInput::make('rate_limit_per_minute')
                        ->label(trans('pelimcp::messages.fields.rate_limit'))
                        ->numeric()
                        ->minValue(5)
                        ->maxValue(1000)
                        ->default(fn (): int => app(McpSettingsStore::class)->all()['default_rate_limit'])
                        ->required(),
                    Textarea::make('allowed_ips')
                        ->label(trans('pelimcp::messages.fields.allowed_ips'))
                        ->placeholder("192.168.1.0/24\n10.0.0.5")
                        ->helperText(trans('pelimcp::messages.fields.allowed_ips_help'))
                        ->rows(3),
                ])
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);

                    $rawIps = preg_split('/[\r\n,]+/', (string) ($data['allowed_ips'] ?? '')) ?: [];
                    $expires = (int) ($data['expires_in_days'] ?? 0);

                    $created = app(McpTokenService::class)->create(
                        name: (string) $data['name'],
                        scopes: is_array($data['scopes'] ?? null) ? $data['scopes'] : [],
                        userId: user()?->id,
                        readOnly: (bool) ($data['read_only'] ?? false),
                        expiresInDays: $expires > 0 ? $expires : null,
                        rateLimitPerMinute: (int) ($data['rate_limit_per_minute'] ?? 60),
                        allowedIps: $rawIps,
                    );

                    $this->newlyCreatedToken = $created['plain_text'];
                    $this->newlyCreatedTokenName = $created['token']->name;

                    Notification::make()
                        ->title(trans('pelimcp::messages.notifications.token_created'))
                        ->body(trans('pelimcp::messages.notifications.token_created_body'))
                        ->success()
                        ->send();
                }),

            Action::make('clear_audit_logs')
                ->label(trans('pelimcp::messages.actions.clear_logs'))
                ->icon(TablerIcon::Trash)
                ->color('danger')
                ->requiresConfirmation()
                ->action(fn () => $this->clearAuditLogs()),
        ];
    }
}
