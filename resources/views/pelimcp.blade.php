<x-filament-panels::page>
    <style>
        .pelimcp-stack { display: flex; flex-direction: column; gap: 1.5rem; }
        .pelimcp-actions-row { display: flex; justify-content: flex-end; margin-top: 1rem; }
        .pelimcp-code-wrap { position: relative; }
        .pelimcp-code {
            overflow-x: auto;
            border-radius: 0.625rem;
            background: #0b1120;
            color: #e2e8f0;
            padding: 1rem 4.5rem 1rem 1rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78rem;
            line-height: 1.5;
            border: 1px solid rgba(148, 163, 184, 0.2);
            margin: 0;
        }
        .pelimcp-copy-btn {
            position: absolute;
            top: 0.625rem;
            right: 0.625rem;
            padding: 0.35rem 0.75rem;
            border-radius: 0.5rem;
            background: rgba(30, 41, 59, 0.95);
            color: #e2e8f0;
            border: 1px solid rgba(148, 163, 184, 0.28);
            font-size: 0.75rem;
            font-weight: 600;
            cursor: pointer;
            transition: background 120ms ease;
        }
        .pelimcp-copy-btn:hover { background: rgba(51, 65, 85, 0.95); }
        .pelimcp-token-banner {
            border-radius: 0.75rem;
            border: 1px solid rgba(16, 185, 129, 0.45);
            background: rgba(16, 185, 129, 0.1);
            padding: 1.25rem;
        }
        .pelimcp-token-box {
            display: flex;
            align-items: center;
            gap: 0.75rem;
            margin-top: 0.75rem;
        }
        .pelimcp-token-value {
            flex: 1;
            border-radius: 0.5rem;
            background: #0b1120;
            color: #6ee7b7;
            padding: 0.65rem 0.85rem;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8rem;
            word-break: break-all;
            user-select: all;
            border: 1px solid rgba(16, 185, 129, 0.3);
        }
        .pelimcp-table-wrap { overflow-x: auto; }
        .pelimcp-table { width: 100%; border-collapse: collapse; text-align: left; font-size: 0.85rem; }
        .pelimcp-table th {
            padding: 0.6rem 0.75rem 0.6rem 0;
            font-size: 0.7rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            opacity: 0.65;
            border-bottom: 1px solid rgba(148, 163, 184, 0.2);
            white-space: nowrap;
        }
        .pelimcp-table td {
            padding: 0.75rem 0.75rem 0.75rem 0;
            border-bottom: 1px solid rgba(148, 163, 184, 0.12);
            vertical-align: middle;
        }
        .pelimcp-table tr:last-child td { border-bottom: none; }
        .pelimcp-chips { display: flex; flex-wrap: wrap; gap: 0.35rem; }
        .pelimcp-chip {
            display: inline-block;
            padding: 0.15rem 0.45rem;
            border-radius: 0.375rem;
            background: rgba(148, 163, 184, 0.16);
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.72rem;
        }
        .pelimcp-btn-group { display: inline-flex; gap: 0.4rem; justify-content: flex-end; }
        .pelimcp-muted { font-size: 0.85rem; opacity: 0.7; }
    </style>

    <div class="pelimcp-stack">
        @if ($newlyCreatedToken)
            <div class="pelimcp-token-banner">
                <div style="display:flex; align-items:flex-start; justify-content:space-between; gap:1rem;">
                    <div style="flex:1; min-width:0;">
                        <div style="font-weight:700; font-size:0.95rem; color:#34d399;">
                            {{ trans('pelimcp::messages.new_token_banner.title', ['name' => $newlyCreatedTokenName]) }}
                        </div>
                        <div style="font-size:0.83rem; opacity:0.85; margin-top:0.25rem;">
                            {{ trans('pelimcp::messages.new_token_banner.warning') }}
                        </div>
                        <div class="pelimcp-token-box">
                            <div class="pelimcp-token-value">{{ $newlyCreatedToken }}</div>
                            <x-filament::button
                                color="success"
                                size="sm"
                                x-data="{ copied: false }"
                                x-on:click="navigator.clipboard.writeText(@js($newlyCreatedToken)); copied = true; setTimeout(() => copied = false, 2000)"
                            >
                                <span x-show="!copied">{{ trans('pelimcp::messages.actions.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ trans('pelimcp::messages.actions.copied') }}</span>
                            </x-filament::button>
                        </div>
                    </div>
                    <x-filament::button color="gray" size="sm" wire:click="dismissNewToken">
                        {{ trans('pelimcp::messages.actions.dismiss') }}
                    </x-filament::button>
                </div>
            </div>
        @endif

        {{-- Global MCP Settings Form --}}
        <form wire:submit="saveSettings">
            {{ $this->form }}

            <div class="pelimcp-actions-row">
                <x-filament::button type="submit">
                    {{ trans('pelimcp::messages.actions.save_settings') }}
                </x-filament::button>
            </div>
        </form>

        {{-- MCP Client Connection Guide --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.connection_title')"
            :description="trans('pelimcp::messages.sections.connection_description')"
        >
            <x-slot name="afterHeader">
                <x-filament::badge color="info">
                    POST {{ $this->getEndpointUrl() }}
                </x-filament::badge>
            </x-slot>

            <div class="pelimcp-code-wrap" x-data="{ copied: false }">
                <button
                    type="button"
                    class="pelimcp-copy-btn"
                    x-on:click="navigator.clipboard.writeText(@js($this->getClientConfigSnippet())); copied = true; setTimeout(() => copied = false, 2000)"
                >
                    <span x-show="!copied">{{ trans('pelimcp::messages.actions.copy') }}</span>
                    <span x-show="copied" x-cloak>{{ trans('pelimcp::messages.actions.copied') }}</span>
                </button>
                <pre class="pelimcp-code">{{ $this->getClientConfigSnippet() }}</pre>
            </div>
        </x-filament::section>

        {{-- Scoped MCP Tokens Table --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.tokens_title')"
            :description="trans('pelimcp::messages.sections.tokens_description')"
        >
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="primary" wire:click="mountAction('create_token')">
                    {{ trans('pelimcp::messages.actions.create_token') }}
                </x-filament::button>
            </x-slot>

            @php($tokens = $this->getTokens())
            @if (count($tokens) === 0)
                <p class="pelimcp-muted">{{ trans('pelimcp::messages.empty.tokens') }}</p>
            @else
                <div class="pelimcp-table-wrap">
                    <table class="pelimcp-table">
                        <thead>
                            <tr>
                                <th>{{ trans('pelimcp::messages.table.name') }}</th>
                                <th>{{ trans('pelimcp::messages.table.prefix') }}</th>
                                <th>{{ trans('pelimcp::messages.table.scopes') }}</th>
                                <th>{{ trans('pelimcp::messages.table.status') }}</th>
                                <th>{{ trans('pelimcp::messages.table.last_used') }}</th>
                                <th>{{ trans('pelimcp::messages.table.expires') }}</th>
                                <th style="text-align:right;">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tokens as $token)
                                <tr>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:0.4rem; flex-wrap:wrap; font-weight:600;">
                                            <span>{{ $token->name }}</span>
                                            @if ($token->isCustomerToken())
                                                <x-filament::badge color="info" size="sm">{{ $token->server?->uuid_short ?? ('Server #' . $token->server_id) }}</x-filament::badge>
                                            @else
                                                <x-filament::badge color="primary" size="sm">ADMIN</x-filament::badge>
                                            @endif
                                            @if ($token->read_only)
                                                <x-filament::badge color="warning" size="sm">RO</x-filament::badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="font-family:monospace; font-size:0.78rem; opacity:0.75;">{{ $token->token_prefix }}…</td>
                                    <td>
                                        <div class="pelimcp-chips">
                                            @foreach (($token->scopes ?? []) as $scope)
                                                <span class="pelimcp-chip">{{ $scope }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        @if (! $token->enabled)
                                            <x-filament::badge color="gray">{{ trans('pelimcp::messages.status.disabled') }}</x-filament::badge>
                                        @elseif ($token->isExpired())
                                            <x-filament::badge color="danger">{{ trans('pelimcp::messages.status.expired') }}</x-filament::badge>
                                        @else
                                            <x-filament::badge color="success">{{ trans('pelimcp::messages.status.active') }}</x-filament::badge>
                                        @endif
                                    </td>
                                    <td style="font-size:0.78rem; opacity:0.75; white-space:nowrap;">{{ $token->last_used_at ? $token->last_used_at->diffForHumans() : '—' }}</td>
                                    <td style="font-size:0.78rem; opacity:0.75; white-space:nowrap;">{{ $token->expires_at ? $token->expires_at->format('Y-m-d') : trans('pelimcp::messages.expiry.never') }}</td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <div class="pelimcp-btn-group">
                                            <x-filament::button size="xs" color="gray" wire:click="toggleToken({{ $token->id }})">
                                                {{ $token->enabled ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="revokeToken({{ $token->id }})">
                                                {{ trans('pelimcp::messages.actions.revoke') }}
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Installed Game Modules (Upload-Only, Offline) --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.modules_title')"
            :description="trans('pelimcp::messages.sections.modules_description')"
        >
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="success" wire:click="mountAction('upload_game_module')">
                    {{ trans('pelimcp::messages.actions.upload_module') }}
                </x-filament::button>
            </x-slot>

            @php($modules = $this->getGameModules())
            @if (count($modules) === 0)
                <p class="pelimcp-muted">{{ trans('pelimcp::messages.empty.modules') }}</p>
            @else
                <div class="pelimcp-table-wrap">
                    <table class="pelimcp-table">
                        <thead>
                            <tr>
                                <th>{{ trans('pelimcp::messages.table.name') }}</th>
                                <th>{{ trans('pelimcp::messages.table.version') }}</th>
                                <th>{{ trans('pelimcp::messages.table.match_keywords') }}</th>
                                <th>{{ trans('pelimcp::messages.table.configs') }}</th>
                                <th>{{ trans('pelimcp::messages.table.status') }}</th>
                                <th style="text-align:right;">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($modules as $mod)
                                <tr>
                                    <td>
                                        <div style="font-weight:600;">{{ $mod['name'] }}</div>
                                        <div style="font-family:monospace; font-size:0.72rem; opacity:0.65;">{{ $mod['id'] }} • {{ $mod['author'] ?? 'Unknown' }}</div>
                                    </td>
                                    <td><x-filament::badge color="info" size="sm">v{{ $mod['version'] }}</x-filament::badge></td>
                                    <td>
                                        <div class="pelimcp-chips">
                                            @foreach (($mod['match']['keywords'] ?? []) as $kw)
                                                <span class="pelimcp-chip">{{ $kw }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td>{{ count($mod['configs'] ?? []) }}</td>
                                    <td>
                                        @if ($mod['enabled'] ?? true)
                                            <x-filament::badge color="success">{{ trans('pelimcp::messages.status.active') }}</x-filament::badge>
                                        @else
                                            <x-filament::badge color="gray">{{ trans('pelimcp::messages.status.disabled') }}</x-filament::badge>
                                        @endif
                                    </td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <div class="pelimcp-btn-group">
                                            <x-filament::button size="xs" color="gray" wire:click="toggleGameModule('{{ $mod['id'] }}')">
                                                {{ ($mod['enabled'] ?? true) ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="deleteGameModule('{{ $mod['id'] }}')">
                                                {{ trans('pelimcp::messages.actions.remove') }}
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Per-Server Customer MCP Overrides --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.server_overrides_title')"
            :description="trans('pelimcp::messages.sections.server_overrides_description')"
        >
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="info" wire:click="mountAction('configure_server_mcp')">
                    {{ trans('pelimcp::messages.actions.configure_server') }}
                </x-filament::button>
            </x-slot>

            @php($serverSettings = $this->getServerSettings())
            @if (count($serverSettings) === 0)
                <p class="pelimcp-muted">{{ trans('pelimcp::messages.empty.server_overrides') }}</p>
            @else
                <div class="pelimcp-table-wrap">
                    <table class="pelimcp-table">
                        <thead>
                            <tr>
                                <th>{{ trans('pelimcp::messages.table.server') }}</th>
                                <th>{{ trans('pelimcp::messages.table.status') }}</th>
                                <th>{{ trans('pelimcp::messages.table.max_tokens') }}</th>
                                <th>{{ trans('pelimcp::messages.table.scopes') }}</th>
                                <th style="text-align:right;">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($serverSettings as $s)
                                <tr>
                                    <td>
                                        <div style="display:flex; align-items:center; gap:0.4rem; flex-wrap:wrap; font-weight:600;">
                                            <span>{{ $s->server?->name ?? ('Server #' . $s->server_id) }}</span>
                                            @if ($s->server?->uuid_short)
                                                <span style="font-family:monospace; font-size:0.75rem; opacity:0.65;">({{ $s->server->uuid_short }})</span>
                                            @endif
                                            @if ($s->read_only)
                                                <x-filament::badge color="warning" size="sm">RO</x-filament::badge>
                                            @endif
                                        </div>
                                    </td>
                                    <td>
                                        @if ($s->enabled)
                                            <x-filament::badge color="success">{{ trans('pelimcp::messages.status.active') }}</x-filament::badge>
                                        @else
                                            <x-filament::badge color="gray">{{ trans('pelimcp::messages.status.disabled') }}</x-filament::badge>
                                        @endif
                                    </td>
                                    <td>{{ $s->max_tokens }}</td>
                                    <td style="font-size:0.78rem; opacity:0.75;">{{ is_array($s->allowed_scopes) ? count($s->allowed_scopes) . ' scopes' : 'Default' }}</td>
                                    <td style="text-align:right; white-space:nowrap;">
                                        <div class="pelimcp-btn-group">
                                            <x-filament::button size="xs" color="gray" wire:click="toggleServerSetting({{ $s->id }})">
                                                {{ $s->enabled ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                            </x-filament::button>
                                            <x-filament::button size="xs" color="danger" wire:click="deleteServerSetting({{ $s->id }})">
                                                {{ trans('pelimcp::messages.actions.remove') }}
                                            </x-filament::button>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Auto File Snapshots & 1-Click Rollback --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.snapshots_title')"
            :description="trans('pelimcp::messages.sections.snapshots_description')"
            collapsible
            collapsed
        >
            @php($snapshots = $this->getRecentSnapshots())
            @if (count($snapshots) === 0)
                <p class="pelimcp-muted">{{ trans('pelimcp::messages.empty.snapshots') }}</p>
            @else
                <div class="pelimcp-table-wrap">
                    <table class="pelimcp-table">
                        <thead>
                            <tr>
                                <th>{{ trans('pelimcp::messages.table.time') }}</th>
                                <th>{{ trans('pelimcp::messages.table.server') }}</th>
                                <th>{{ trans('pelimcp::messages.table.file') }}</th>
                                <th>{{ trans('pelimcp::messages.table.token') }}</th>
                                <th style="text-align:right;">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($snapshots as $snap)
                                <tr>
                                    <td style="font-family:monospace; font-size:0.75rem; opacity:0.75; white-space:nowrap;">{{ $snap->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td>{{ $snap->server?->name ?? ('#' . $snap->server_id) }}</td>
                                    <td style="font-family:monospace; font-size:0.78rem;">{{ $snap->file_path }}</td>
                                    <td style="opacity:0.75;">{{ $snap->token_name ?? '—' }}</td>
                                    <td style="text-align:right;">
                                        <x-filament::button size="xs" color="warning" wire:click="rollbackSnapshot({{ $snap->id }})">
                                            {{ trans('pelimcp::messages.actions.rollback') }}
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>

        {{-- Recent MCP Audit Logs --}}
        <x-filament::section
            :heading="trans('pelimcp::messages.sections.audit_title')"
            :description="trans('pelimcp::messages.sections.audit_description')"
        >
            <x-slot name="afterHeader">
                <x-filament::button size="sm" color="danger" wire:click="mountAction('clear_audit_logs')">
                    {{ trans('pelimcp::messages.actions.clear_logs') }}
                </x-filament::button>
            </x-slot>

            @php($logs = $this->getRecentLogs())
            @if (count($logs) === 0)
                <p class="pelimcp-muted">{{ trans('pelimcp::messages.empty.logs') }}</p>
            @else
                <div class="pelimcp-table-wrap">
                    <table class="pelimcp-table">
                        <thead>
                            <tr>
                                <th>{{ trans('pelimcp::messages.table.time') }}</th>
                                <th>{{ trans('pelimcp::messages.table.token') }}</th>
                                <th>{{ trans('pelimcp::messages.table.method') }}</th>
                                <th>{{ trans('pelimcp::messages.table.status') }}</th>
                                <th>{{ trans('pelimcp::messages.table.duration') }}</th>
                                <th>{{ trans('pelimcp::messages.table.summary') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr>
                                    <td style="font-family:monospace; font-size:0.75rem; opacity:0.75; white-space:nowrap;">{{ $log->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td>{{ $log->token_name ?? '—' }}</td>
                                    <td style="font-family:monospace; font-size:0.78rem;">{{ $log->tool_name ? $log->method . ' (' . $log->tool_name . ')' : $log->method }}</td>
                                    <td>
                                        @if ($log->status === 'ok')
                                            <x-filament::badge color="success" size="sm">ok</x-filament::badge>
                                        @elseif ($log->status === 'denied')
                                            <x-filament::badge color="warning" size="sm">denied</x-filament::badge>
                                        @else
                                            <x-filament::badge color="danger" size="sm">error</x-filament::badge>
                                        @endif
                                    </td>
                                    <td style="font-family:monospace; font-size:0.75rem; opacity:0.75;">{{ $log->duration_ms }} ms</td>
                                    <td style="font-size:0.8rem;">{{ $log->summary }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
