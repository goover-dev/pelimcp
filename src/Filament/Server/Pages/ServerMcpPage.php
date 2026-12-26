<?php

declare(strict_types=1);

namespace goover\McpServer\Filament\Server\Pages;

use App\Enums\TablerIcon;
use App\Models\Server;
use App\Models\Subuser;
use App\Repositories\Daemon\DaemonFileRepository;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use goover\McpServer\Models\McpAuditLog;
use goover\McpServer\Models\McpFileSnapshot;
use goover\McpServer\Models\McpToken;
use goover\McpServer\Services\AntiCheatGuard;
use goover\McpServer\Services\McpSettingsStore;
use goover\McpServer\Services\McpTokenService;
use Illuminate\Support\Facades\Schema as DbSchema;
use Throwable;

class ServerMcpPage extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = TablerIcon::Cpu;

    protected static ?string $slug = 'pelimcp';

    protected string $view = 'pelimcp::server-pelimcp';

    public ?string $newlyCreatedToken = null;

    public ?string $newlyCreatedTokenName = null;

    public static function getNavigationLabel(): string
    {
        return trans('pelimcp::messages.customer.navigation_label');
    }

    public function getTitle(): string
    {
        return trans('pelimcp::messages.customer.page_title');
    }

    public static function canAccess(): bool
    {
        $server = static::resolveTenantServer();
        $user = user();
        if (! $server instanceof Server || $user === null) {
            return false;
        }

        if (! app(McpSettingsStore::class)->isServerEnabledForCustomer($server)) {
            return false;
        }

        $isAdmin = method_exists($user, 'isAdmin') && $user->isAdmin();
        $isOwner = (int) $server->owner_id === (int) $user->id;
        $isSubuser = ! $isAdmin && ! $isOwner && Subuser::query()
            ->where('server_id', $server->id)
            ->where('user_id', $user->id)
            ->exists();

        return $isAdmin || $isOwner || $isSubuser;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    public function toggleToken(int $tokenId): void
    {
        abort_unless(static::canAccess(), 403);
        $server = static::resolveTenantServer();
        if (! $server instanceof Server) {
            return;
        }

        $token = McpToken::query()
            ->where('id', $tokenId)
            ->where('server_id', $server->id)
            ->first();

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
        $server = static::resolveTenantServer();
        if (! $server instanceof Server) {
            return;
        }

        McpToken::query()
            ->where('id', $tokenId)
            ->where('server_id', $server->id)
            ->delete();

        Notification::make()
            ->title(trans('pelimcp::messages.notifications.token_revoked'))
            ->warning()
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

    public function getServer(): ?Server
    {
        return static::resolveTenantServer();
    }

    public function isReadOnlyEnforced(): bool
    {
        $server = static::resolveTenantServer();

        return $server instanceof Server && app(McpSettingsStore::class)->isServerReadOnly($server->id);
    }

    public function getMaxTokens(): int
    {
        $server = static::resolveTenantServer();

        return $server instanceof Server ? app(McpSettingsStore::class)->maxTokensForServer($server->id) : 0;
    }

    /**
     * @return array<int, McpToken>
     */
    public function getTokens(): array
    {
        $server = static::resolveTenantServer();
        if (! $server instanceof Server || ! DbSchema::hasTable('mcp_tokens')) {
            return [];
        }

        return McpToken::query()
            ->where('server_id', $server->id)
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    public function rollbackSnapshot(int $snapshotId): void
    {
        abort_unless(static::canAccess(), 403);
        $server = static::resolveTenantServer();
        if (! $server instanceof Server || $this->isReadOnlyEnforced()) {
            return;
        }

        $snapshot = McpFileSnapshot::query()
            ->where('id', $snapshotId)
            ->where('server_id', $server->id)
            ->first();

        if (! $snapshot instanceof McpFileSnapshot) {
            return;
        }

        try {
            $cfg = app(McpSettingsStore::class)->all();
            AntiCheatGuard::assertFileMutationAllowed($snapshot->file_path, $cfg['custom_protected_paths']);
            app(DaemonFileRepository::class)->setServer($server)->putContent($snapshot->file_path, $snapshot->previous_content);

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
        $server = static::resolveTenantServer();
        if (! $server instanceof Server || ! DbSchema::hasTable('mcp_file_snapshots')) {
            return [];
        }

        return McpFileSnapshot::query()
            ->where('server_id', $server->id)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->all();
    }

    /**
     * @return array<int, McpAuditLog>
     */
    public function getRecentLogs(): array
    {
        $server = static::resolveTenantServer();
        if (! $server instanceof Server || ! DbSchema::hasTable('mcp_audit_logs')) {
            return [];
        }

        return McpAuditLog::query()
            ->where('server_id', $server->id)
            ->orderByDesc('id')
            ->limit(15)
            ->get()
            ->all();
    }

    public function getClientConfigSnippet(): string
    {
        $tokenPlaceholder = $this->newlyCreatedToken ?? '<YOUR_SERVER_MCP_TOKEN>';
        $serverName = $this->getServer()?->uuid_short ?? 'my-server';

        return json_encode([
            'mcpServers' => [
                'pelimcp-' . $serverName => [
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
            Action::make('create_server_token')
                ->label(trans('pelimcp::messages.customer.create_token'))
                ->icon(TablerIcon::Key)
                ->color('primary')
                ->schema(function (): array {
                    $server = static::resolveTenantServer();
                    $allowed = $server instanceof Server
                        ? app(McpTokenService::class)->allowedScopesForUserOnServer(user()?->id, $server->id)
                        : McpSettingsStore::CUSTOMER_SCOPES;
                    $options = array_intersect_key(McpSettingsStore::customerScopeLabels(), array_flip($allowed));

                    return [
                        TextInput::make('name')
                            ->label(trans('pelimcp::messages.fields.token_name'))
                            ->placeholder('Claude / Antigravity / Cursor')
                            ->required()
                            ->maxLength(120),
                        CheckboxList::make('scopes')
                            ->label(trans('pelimcp::messages.fields.scopes'))
                            ->options($options)
                            ->default(array_values(array_intersect(['servers:read', 'servers:files:read'], $allowed)))
                            ->required()
                            ->columns(1),
                        Toggle::make('read_only')
                            ->label(trans('pelimcp::messages.fields.token_read_only'))
                            ->default($this->isReadOnlyEnforced()),
                        Select::make('expires_in_days')
                            ->label(trans('pelimcp::messages.fields.expires_in'))
                            ->options([
                                '7' => trans('pelimcp::messages.expiry.7_days'),
                                '30' => trans('pelimcp::messages.expiry.30_days'),
                                '90' => trans('pelimcp::messages.expiry.90_days'),
                                '365' => trans('pelimcp::messages.expiry.365_days'),
                            ])
                            ->default('30')
                            ->required(),
                        Textarea::make('allowed_ips')
                            ->label(trans('pelimcp::messages.fields.allowed_ips'))
                            ->placeholder("203.0.113.10")
                            ->helperText(trans('pelimcp::messages.fields.allowed_ips_help'))
                            ->rows(2),
                    ];
                })
                ->action(function (array $data): void {
                    abort_unless(static::canAccess(), 403);
                    $server = static::resolveTenantServer();
                    if (! $server instanceof Server) {
                        return;
                    }

                    try {
                        $rawIps = preg_split('/[\r\n,]+/', (string) ($data['allowed_ips'] ?? '')) ?: [];
                        $expires = (int) ($data['expires_in_days'] ?? 30);

                        $created = app(McpTokenService::class)->create(
                            name: (string) $data['name'],
                            scopes: is_array($data['scopes'] ?? null) ? $data['scopes'] : [],
                            userId: user()?->id,
                            readOnly: (bool) ($data['read_only'] ?? false) || $this->isReadOnlyEnforced(),
                            expiresInDays: $expires > 0 ? $expires : 30,
                            allowedIps: $rawIps,
                            serverId: $server->id,
                        );

                        $this->newlyCreatedToken = $created['plain_text'];
                        $this->newlyCreatedTokenName = $created['token']->name;

                        Notification::make()
                            ->title(trans('pelimcp::messages.notifications.token_created'))
                            ->body(trans('pelimcp::messages.notifications.token_created_body'))
                            ->success()
                            ->send();
                    } catch (Throwable $e) {
                        Notification::make()
                            ->title($e->getMessage())
                            ->danger()
                            ->send();
                    }
                }),
        ];
    }

    protected static function resolveTenantServer(): ?Server
    {
        $tenant = Filament::getTenant();

        return $tenant instanceof Server ? $tenant : null;
    }
}
