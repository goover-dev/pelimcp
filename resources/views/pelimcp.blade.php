<x-filament-panels::page>
    <div class="space-y-6">
        @if ($newlyCreatedToken)
            <div class="rounded-xl border border-emerald-500/40 bg-emerald-500/10 p-5 shadow-sm">
                <div class="flex items-start justify-between gap-4">
                    <div class="space-y-2 w-full">
                        <h3 class="text-base font-semibold text-emerald-400">
                            {{ trans('pelimcp::messages.new_token_banner.title', ['name' => $newlyCreatedTokenName]) }}
                        </h3>
                        <p class="text-sm text-gray-300">
                            {{ trans('pelimcp::messages.new_token_banner.warning') }}
                        </p>
                        <div class="flex items-center gap-2">
                            <div class="rounded-lg bg-gray-950/90 p-3 font-mono text-xs text-emerald-300 break-all select-all border border-emerald-500/20 flex-1">
                                {{ $newlyCreatedToken }}
                            </div>
                            <button type="button" x-data="{ copied: false }" x-on:click="navigator.clipboard.writeText(@js($newlyCreatedToken)); copied = true; setTimeout(() => copied = false, 2000)" class="rounded-lg bg-emerald-600 px-3 py-2 text-xs font-semibold text-white hover:bg-emerald-500 whitespace-nowrap">
                                <span x-show="!copied">{{ trans('pelimcp::messages.actions.copy') }}</span>
                                <span x-show="copied" x-cloak>{{ trans('pelimcp::messages.actions.copied') }}</span>
                            </button>
                        </div>
                    </div>
                    <x-filament::button color="gray" size="sm" wire:click="dismissNewToken">
                        {{ trans('pelimcp::messages.actions.dismiss') }}
                    </x-filament::button>
                </div>
            </div>
        @endif

        {{-- Global MCP Settings Form --}}
        <form wire:submit="saveSettings" class="space-y-4">
            {{ $this->form }}

            <div class="flex justify-end">
                <x-filament::button type="submit">
                    {{ trans('pelimcp::messages.actions.save_settings') }}
                </x-filament::button>
            </div>
        </form>

        {{-- MCP Client Connection Guide --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                        {{ trans('pelimcp::messages.sections.connection_title') }}
                    </h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ trans('pelimcp::messages.sections.connection_description') }}
                    </p>
                </div>
                <span class="inline-flex items-center rounded-md bg-primary-500/10 px-2.5 py-1 text-xs font-mono font-medium text-primary-500 ring-1 ring-inset ring-primary-500/20">
                    POST {{ $this->getEndpointUrl() }}
                </span>
            </div>

            <div class="relative" x-data="{ copied: false }">
                <button type="button" x-on:click="navigator.clipboard.writeText(@js($this->getClientConfigSnippet())); copied = true; setTimeout(() => copied = false, 2000)" class="absolute right-3 top-3 rounded-md bg-gray-800 px-2.5 py-1 text-xs font-medium text-gray-200 hover:bg-gray-700 border border-white/10">
                    <span x-show="!copied">{{ trans('pelimcp::messages.actions.copy') }}</span>
                    <span x-show="copied" x-cloak>{{ trans('pelimcp::messages.actions.copied') }}</span>
                </button>
                <pre class="overflow-x-auto rounded-lg bg-gray-950 p-4 text-xs text-gray-100 font-mono border border-white/10">{{ $this->getClientConfigSnippet() }}</pre>
            </div>
        </div>

        {{-- Installed Game Modules (Upload-Only, Offline) --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                        {{ trans('pelimcp::messages.sections.modules_title') }}
                    </h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ trans('pelimcp::messages.sections.modules_description') }}
                    </p>
                </div>
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    {{ count($this->getGameModules()) }} {{ trans('pelimcp::messages.labels.modules_count') }}
                </span>
            </div>

            @php($modules = $this->getGameModules())
            @if (count($modules) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ trans('pelimcp::messages.empty.modules') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.name') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.version') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.match_keywords') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.configs') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.status') }}</th>
                                <th class="py-2 text-right">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($modules as $mod)
                                <tr>
                                    <td class="py-3 pr-4">
                                        <div class="font-medium text-gray-950 dark:text-white">{{ $mod['name'] }}</div>
                                        <div class="font-mono text-[11px] text-gray-400">{{ $mod['id'] }} • {{ $mod['author'] ?? 'Unknown' }}</div>
                                    </td>
                                    <td class="py-3 pr-4 font-mono text-xs text-sky-400">v{{ $mod['version'] }}</td>
                                    <td class="py-3 pr-4">
                                        <div class="flex flex-wrap gap-1">
                                            @foreach (($mod['match']['keywords'] ?? []) as $kw)
                                                <span class="rounded bg-gray-500/15 px-1.5 py-0.5 font-mono text-[11px] text-gray-700 dark:text-gray-300">{{ $kw }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-gray-500 dark:text-gray-400">{{ count($mod['configs'] ?? []) }}</td>
                                    <td class="py-3 pr-4">
                                        @if ($mod['enabled'] ?? true)
                                            <span class="rounded-full bg-emerald-500/20 px-2 py-0.5 text-xs text-emerald-400">{{ trans('pelimcp::messages.status.active') }}</span>
                                        @else
                                            <span class="rounded-full bg-gray-500/20 px-2 py-0.5 text-xs text-gray-400">{{ trans('pelimcp::messages.status.disabled') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap space-x-2">
                                        <x-filament::button size="xs" color="gray" wire:click="toggleGameModule('{{ $mod['id'] }}')">
                                            {{ ($mod['enabled'] ?? true) ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                        </x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="deleteGameModule('{{ $mod['id'] }}')">
                                            {{ trans('pelimcp::messages.actions.remove') }}
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Per-Server Customer MCP Overrides --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                        {{ trans('pelimcp::messages.sections.server_overrides_title') }}
                    </h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ trans('pelimcp::messages.sections.server_overrides_description') }}
                    </p>
                </div>
            </div>

            @php($serverSettings = $this->getServerSettings())
            @if (count($serverSettings) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trans('pelimcp::messages.empty.server_overrides') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.server') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.status') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.max_tokens') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.scopes') }}</th>
                                <th class="py-2 text-right">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($serverSettings as $s)
                                <tr>
                                    <td class="py-3 pr-4 font-medium text-gray-950 dark:text-white">
                                        {{ $s->server?->name ?? ('Server #' . $s->server_id) }}
                                        @if ($s->server?->uuid_short)
                                            <span class="ml-1 font-mono text-xs text-gray-400">({{ $s->server->uuid_short }})</span>
                                        @endif
                                        @if ($s->read_only)
                                            <span class="ml-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-amber-400">RO</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4">
                                        @if ($s->enabled)
                                            <span class="rounded-full bg-emerald-500/20 px-2 py-0.5 text-xs text-emerald-400">{{ trans('pelimcp::messages.status.active') }}</span>
                                        @else
                                            <span class="rounded-full bg-gray-500/20 px-2 py-0.5 text-xs text-gray-400">{{ trans('pelimcp::messages.status.disabled') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-gray-500 dark:text-gray-400">{{ $s->max_tokens }}</td>
                                    <td class="py-3 pr-4 text-xs text-gray-500 dark:text-gray-400">
                                        {{ is_array($s->allowed_scopes) ? count($s->allowed_scopes) . ' scopes' : 'Default' }}
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap space-x-2">
                                        <x-filament::button size="xs" color="gray" wire:click="toggleServerSetting({{ $s->id }})">
                                            {{ $s->enabled ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                        </x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="deleteServerSetting({{ $s->id }})">
                                            {{ trans('pelimcp::messages.actions.remove') }}
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Scoped MCP Tokens Table --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div class="flex items-center justify-between">
                <div>
                    <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                        {{ trans('pelimcp::messages.sections.tokens_title') }}
                    </h3>
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ trans('pelimcp::messages.sections.tokens_description') }}
                    </p>
                </div>
                <span class="text-xs text-gray-500 dark:text-gray-400">
                    {{ count($this->getTokens()) }} {{ trans('pelimcp::messages.labels.tokens_count') }}
                </span>
            </div>

            @php($tokens = $this->getTokens())
            @if (count($tokens) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trans('pelimcp::messages.empty.tokens') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.name') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.prefix') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.scopes') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.status') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.last_used') }}</th>
                                <th class="py-2 pr-4">{{ trans('pelimcp::messages.table.expires') }}</th>
                                <th class="py-2 text-right">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($tokens as $token)
                                <tr>
                                    <td class="py-3 pr-4 font-medium text-gray-950 dark:text-white">
                                        {{ $token->name }}
                                        @if ($token->isCustomerToken())
                                            <span class="ml-1 rounded bg-sky-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-sky-400">
                                                {{ $token->server?->uuid_short ?? ('Server #' . $token->server_id) }}
                                            </span>
                                        @else
                                            <span class="ml-1 rounded bg-purple-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-purple-400">ADMIN</span>
                                        @endif
                                        @if ($token->read_only)
                                            <span class="ml-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-semibold text-amber-400">RO</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 font-mono text-xs text-gray-500 dark:text-gray-400">
                                        {{ $token->token_prefix }}…
                                    </td>
                                    <td class="py-3 pr-4">
                                        <div class="flex flex-wrap gap-1">
                                            @foreach (($token->scopes ?? []) as $scope)
                                                <span class="rounded bg-gray-500/15 px-1.5 py-0.5 font-mono text-[11px] text-gray-700 dark:text-gray-300">{{ $scope }}</span>
                                            @endforeach
                                        </div>
                                    </td>
                                    <td class="py-3 pr-4">
                                        @if (! $token->enabled)
                                            <span class="rounded-full bg-gray-500/20 px-2 py-0.5 text-xs text-gray-400">{{ trans('pelimcp::messages.status.disabled') }}</span>
                                        @elseif ($token->isExpired())
                                            <span class="rounded-full bg-red-500/20 px-2 py-0.5 text-xs text-red-400">{{ trans('pelimcp::messages.status.expired') }}</span>
                                        @else
                                            <span class="rounded-full bg-emerald-500/20 px-2 py-0.5 text-xs text-emerald-400">{{ trans('pelimcp::messages.status.active') }}</span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $token->last_used_at ? $token->last_used_at->diffForHumans() : '—' }}
                                    </td>
                                    <td class="py-3 pr-4 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $token->expires_at ? $token->expires_at->format('Y-m-d') : trans('pelimcp::messages.expiry.never') }}
                                    </td>
                                    <td class="py-3 text-right whitespace-nowrap space-x-2">
                                        <x-filament::button size="xs" color="gray" wire:click="toggleToken({{ $token->id }})">
                                            {{ $token->enabled ? trans('pelimcp::messages.actions.disable') : trans('pelimcp::messages.actions.enable') }}
                                        </x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="revokeToken({{ $token->id }})">
                                            {{ trans('pelimcp::messages.actions.revoke') }}
                                        </x-filament::button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        {{-- Auto File Snapshots & 1-Click Rollback --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div>
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ trans('pelimcp::messages.sections.snapshots_title') }}
                </h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trans('pelimcp::messages.sections.snapshots_description') }}
                </p>
            </div>

            @php($snapshots = $this->getRecentSnapshots())
            @if (count($snapshots) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ trans('pelimcp::messages.empty.snapshots') }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.time') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.server') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.file') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.token') }}</th>
                                <th class="py-2 text-right">{{ trans('pelimcp::messages.table.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($snapshots as $snap)
                                <tr>
                                    <td class="py-2 pr-3 font-mono text-gray-500 dark:text-gray-400 whitespace-nowrap">{{ $snap->created_at?->format('Y-m-d H:i:s') }}</td>
                                    <td class="py-2 pr-3 text-gray-900 dark:text-gray-200">{{ $snap->server?->name ?? ('#' . $snap->server_id) }}</td>
                                    <td class="py-2 pr-3 font-mono text-gray-900 dark:text-gray-200">{{ $snap->file_path }}</td>
                                    <td class="py-2 pr-3 text-gray-500 dark:text-gray-400">{{ $snap->token_name ?? '—' }}</td>
                                    <td class="py-2 text-right">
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
        </div>

        {{-- Recent MCP Audit Logs --}}
        <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 space-y-4">
            <div>
                <h3 class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ trans('pelimcp::messages.sections.audit_title') }}
                </h3>
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trans('pelimcp::messages.sections.audit_description') }}
                </p>
            </div>

            @php($logs = $this->getRecentLogs())
            @if (count($logs) === 0)
                <p class="text-sm text-gray-500 dark:text-gray-400">
                    {{ trans('pelimcp::messages.empty.logs') }}
                </p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs divide-y divide-gray-200 dark:divide-white/10">
                        <thead>
                            <tr class="uppercase text-gray-500 dark:text-gray-400">
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.time') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.token') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.method') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.status') }}</th>
                                <th class="py-2 pr-3">{{ trans('pelimcp::messages.table.duration') }}</th>
                                <th class="py-2">{{ trans('pelimcp::messages.table.summary') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                            @foreach ($logs as $log)
                                <tr>
                                    <td class="py-2 pr-3 font-mono text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                        {{ $log->created_at?->format('Y-m-d H:i:s') }}
                                    </td>
                                    <td class="py-2 pr-3 text-gray-900 dark:text-gray-200">
                                        {{ $log->token_name ?? '—' }}
                                    </td>
                                    <td class="py-2 pr-3 font-mono text-gray-900 dark:text-gray-200">
                                        {{ $log->tool_name ? $log->method . ' (' . $log->tool_name . ')' : $log->method }}
                                    </td>
                                    <td class="py-2 pr-3">
                                        @if ($log->status === 'ok')
                                            <span class="rounded bg-emerald-500/20 px-1.5 py-0.5 text-emerald-400">ok</span>
                                        @elseif ($log->status === 'denied')
                                            <span class="rounded bg-amber-500/20 px-1.5 py-0.5 text-amber-400">denied</span>
                                        @else
                                            <span class="rounded bg-red-500/20 px-1.5 py-0.5 text-red-400">error</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-3 font-mono text-gray-500 dark:text-gray-400">
                                        {{ $log->duration_ms }} ms
                                    </td>
                                    <td class="py-2 text-gray-600 dark:text-gray-300">
                                        {{ $log->summary }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
