<!DOCTYPE html>
<html lang="en" class="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PeliMCP — Authorize MCP Client</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0b1120; color: #f1f5f9; margin: 0; padding: 2rem; display: flex; justify-content: center; }
        .card { max-width: 560px; width: 100%; background: #111827; border: 1px solid #1f2937; border-radius: 14px; padding: 1.75rem; box-shadow: 0 20px 50px rgba(0,0,0,.45); }
        h1 { margin: 0 0 .5rem; font-size: 1.35rem; color: #38bdf8; }
        p { color: #94a3b8; font-size: .9rem; line-height: 1.45; }
        label { display: block; margin-top: 1rem; font-size: .85rem; font-weight: 600; color: #e2e8f0; }
        select { width: 100%; margin-top: .4rem; padding: .6rem; border-radius: 8px; background: #0f172a; color: #f8fafc; border: 1px solid #334155; }
        .scopes { margin-top: .5rem; display: grid; gap: .45rem; max-height: 220px; overflow-y: auto; padding: .75rem; background: #0f172a; border-radius: 8px; border: 1px solid #1e293b; }
        .scope-item { display: flex; align-items: center; gap: .5rem; font-size: .82rem; font-weight: 400; margin: 0; color: #cbd5e1; }
        .notice { margin-top: 1rem; padding: .75rem; border-radius: 8px; background: rgba(245, 158, 11, .12); border: 1px solid rgba(245, 158, 11, .35); color: #fcd34d; font-size: .8rem; }
        .actions { margin-top: 1.5rem; display: flex; gap: .75rem; justify-content: flex-end; }
        button { padding: .65rem 1.25rem; border-radius: 8px; border: none; font-weight: 600; cursor: pointer; }
        .btn-approve { background: #0ea5e9; color: #0b1120; }
        .btn-deny { background: #334155; color: #e2e8f0; }
    </style>
</head>
<body>
    <div class="card">
        <h1>Authorize {{ $client->client_name }}</h1>
        <p>This MCP application is requesting access to your Pelican Panel via <strong>PeliMCP</strong>. Choose the target server and permissions below.</p>

        <form method="POST" action="{{ route('pelimcp.oauth.approve') }}">
            @csrf
            <input type="hidden" name="client_id" value="{{ $client->client_id }}">
            <input type="hidden" name="redirect_uri" value="{{ $redirectUri }}">
            <input type="hidden" name="code_challenge" value="{{ $codeChallenge }}">
            <input type="hidden" name="state" value="{{ $state }}">

            <label for="target">Target Server / Scope</label>
            <select id="target" name="target" required>
                @if ($isAdmin)
                    <option value="panel_admin">Full Panel (Admin MCP Access)</option>
                @endif
                @foreach ($servers as $srv)
                    <option value="{{ $srv->id }}">{{ $srv->name }} ({{ $srv->uuid_short }})</option>
                @endforeach
            </select>

            <label>Permissions</label>
            <div class="scopes">
                @foreach (($isAdmin ? $adminScopes : $customerScopes) as $scopeKey => $scopeLabel)
                    <label class="scope-item">
                        <input type="checkbox" name="scopes[]" value="{{ $scopeKey }}" @checked(in_array($scopeKey, ['servers:read', 'servers:files:read'], true))>
                        <span>{{ $scopeLabel }}</span>
                    </label>
                @endforeach
            </div>

            <div class="notice">
                <strong>Anti-Cheat Guard active:</strong> Cheating, OP/admin console commands, and protected admin/binary files are permanently blocked and cannot be bypassed.
            </div>

            <div class="actions">
                <button type="submit" name="decision" value="deny" class="btn-deny">Deny</button>
                <button type="submit" name="decision" value="approve" class="btn-approve">Authorize</button>
            </div>
        </form>
    </div>
</body>
</html>
