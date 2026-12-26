<?php

declare(strict_types=1);

namespace goover\McpServer\Filament\Admin\Pages;

use App\Enums\TablerIcon;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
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
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use Illuminate\Support\Facades\Schema as DbSchema;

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
        $this->form->fill(app(McpSettingsStore::class)->all());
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
     * @return array<int, McpToken>
     */
    public function getTokens(): array
    {
        if (! DbSchema::hasTable('mcp_tokens')) {
            return [];
        }

        return McpToken::query()->orderByDesc('id')->get()->all();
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
