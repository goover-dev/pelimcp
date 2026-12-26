<div align="center">
  <img src=".github/assets/social-banner.png" alt="Pelican MCP Server Banner" width="100%" />

  # Pelican MCP Server

  **Model Context Protocol (MCP) server plugin for Pelican Panel with scoped hashed API tokens, Streamable HTTP JSON-RPC 2.0 transport, audit logging, and full server & panel management tools.**

  [![Code Quality](https://github.com/goover-dev/pelican-mcp-server/actions/workflows/code-quality.yml/badge.svg)](https://github.com/goover-dev/pelican-mcp-server/actions/workflows/code-quality.yml)
  [![Release](https://github.com/goover-dev/pelican-mcp-server/actions/workflows/release.yml/badge.svg)](https://github.com/goover-dev/pelican-mcp-server/actions/workflows/release.yml)
  [![GitHub Release](https://img.shields.io/github/v/release/goover-dev/pelican-mcp-server?include_prereleases&label=Version&color=brightgreen&logo=github)](https://github.com/goover-dev/pelican-mcp-server/releases/latest)
  [![Pelican Panel](https://img.shields.io/badge/Pelican-v1.x-0ea5e9?logo=docker&logoColor=white)](https://pelican.dev)
  [![MCP Spec](https://img.shields.io/badge/MCP-2025--03--26-8b5cf6)](https://modelcontextprotocol.io)
  [![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE.md)
  [![Discord](https://img.shields.io/badge/Discord-dsc.gg%2Fgoover-5865F2?logo=discord&logoColor=white)](https://dsc.gg/goover)
  [![Support](https://img.shields.io/badge/Support-donate.goover.dev-ff69b4?logo=ko-fi&logoColor=white)](https://donate.goover.dev)
</div>

---

## Overview

**Pelican MCP Server** exposes a secure, standards-compliant **Model Context Protocol (MCP)** endpoint (`POST /api/mcp`) directly from your [Pelican Panel](https://pelican.dev) — with **zero external Composer dependencies** (no dependency conflicts during install or uninstall).

Connect AI assistants and developer tools (such as **Antigravity**, **Claude Desktop**, **Cursor**, **VS Code**, or any MCP Streamable HTTP client) to inspect and manage your entire Pelican Panel from a single connection, strictly governed by per-token scopes, read-only guards, IP allowlists, rate limits, and live audit logging.

---

## Features

- **Zero External Dependencies:** Pure PHP 8.3+ / Laravel implementation (`composer_packages: null`) — installs and uninstalls cleanly in under a second.
- **Streamable HTTP JSON-RPC 2.0 Transport:** Supports MCP protocol versions `2025-03-26` and `2024-11-05` (`initialize`, `notifications/initialized`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/read`, `prompts/list`, `prompts/get`, single & batch requests).
- **17 Scoped MCP Tools** across 9 toggleable categories (Panel, Servers, Power, Console, Files, Backups, Nodes, Eggs, Users).
- **MCP Resources & Ops Prompts:** Direct `pelican://` JSON resources (`overview`, `servers`, `nodes`, `eggs`) and built-in prompts (`diagnose-server`, `panel-health-check`).
- **Security by Design:**
  - Tokens (`pmcp_...`) are stored exclusively as **SHA-256 hashes** (`hash_equals` constant-time verification) and shown once on creation.
  - Per-token **scopes**, **read-only flag**, **expiration date**, **rate limit (req/min)**, and optional **IPv4/IPv6/CIDR allowlist**.
  - **Global Kill-Switch** and **Global Read-Only Mode** in the Admin UI.
  - **Path-traversal protection** (`..`, null bytes, control chars) and **512 KiB size limit** on file operations.
  - **Privacy-safe field projection:** Never exposes passwords, 2FA secrets, remember tokens, or Wings `daemon_token` values; user emails are omitted unless explicitly requested.
- **Full Filament Admin UI (`/admin/mcp-server`):** Manage global settings, toggle tool categories, create/disable/revoke tokens, copy ready-to-use MCP client JSON configs, and inspect recent audit logs.
- **Bilingual:** English (`en`) and German (`de`) translations included.

---

## Installation

### Option 1: From GitHub Releases (Recommended)
1. Download `mcp-server.zip` from the [latest GitHub Release](https://github.com/goover-dev/pelican-mcp-server/releases/latest).
2. In Pelican Panel go to **Admin → Plugins → Import** and upload `mcp-server.zip`, or extract it to `<pelican>/plugins/mcp-server`.
3. Enable the plugin via the UI or CLI:
   ```bash
   php artisan p:plugin:install mcp-server
   ```

### Option 2: Direct CLI Install
```bash
cd /var/www/pelican
mkdir -p plugins/mcp-server
curl -fsSL https://github.com/goover-dev/pelican-mcp-server/releases/latest/download/mcp-server.zip -o /tmp/mcp-server.zip
unzip -o /tmp/mcp-server.zip -d plugins/mcp-server
php artisan p:plugin:install mcp-server
```

---

## Connecting an MCP Client

1. Open **Admin → Administration → MCP Server** (`/admin/mcp-server`) in Pelican Panel.
2. Click **Create MCP Token**, pick a name and the required scopes (e.g. `panel:read`, `servers:read`, `nodes:read`, `eggs:read`), and copy the generated `pmcp_...` token.
3. Add the server to your MCP client configuration (Antigravity, Claude Desktop, Cursor, VS Code, etc.):

```json
{
  "mcpServers": {
    "pelican": {
      "url": "https://panel.example.com/api/mcp",
      "headers": {
        "Authorization": "Bearer pmcp_YOUR_GENERATED_TOKEN"
      }
    }
  }
}
```

### Quick `curl` Smoke Test
```bash
curl -sS -X POST "https://panel.example.com/api/mcp" \
  -H "Authorization: Bearer pmcp_YOUR_GENERATED_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-03-26","capabilities":{},"clientInfo":{"name":"curl","version":"1.0"}}}'
```

---

## Available MCP Tools & Scopes

| Category | Tool Name | Required Scope | Mutating | Description |
| :--- | :--- | :--- | :---: | :--- |
| **Panel** | `panel_overview` | `panel:read` | No | Panel counts, PHP/Laravel versions & installed plugins |
| **Panel** | `get_mcp_audit_logs` | `panel:read` | No | Recent MCP audit log entries |
| **Servers** | `list_servers` | `servers:read` | No | List servers with search, node, and egg filters |
| **Servers** | `get_server` | `servers:read` | No | Full server details, limits, allocations, node & egg |
| **Servers** | `get_server_resources` | `servers:read` | No | Live container state & CPU/RAM/disk/network from Wings |
| **Power** | `send_power_action` | `servers:power` | Yes | Send `start`, `stop`, `restart`, or `kill` signal |
| **Console** | `send_console_command` | `servers:console` | Yes | Execute a console command on a running server |
| **Files** | `list_server_files` | `servers:files:read` | No | List files/directories inside `/home/container` |
| **Files** | `read_server_file` | `servers:files:read` | No | Read text/config/log file (max 512 KiB) |
| **Files** | `write_server_file` | `servers:files:write` | Yes | Write or update a text/config file (max 512 KiB) |
| **Backups** | `list_server_backups` | `servers:backups` | No | List recorded server backups |
| **Backups** | `create_server_backup` | `servers:backups` | Yes | Trigger a new server backup via Wings |
| **Nodes** | `list_nodes` | `nodes:read` | No | List all Wings nodes & capacity (no daemon tokens) |
| **Nodes** | `get_node` | `nodes:read` | No | Detailed node capacity & allocation counts |
| **Eggs** | `list_eggs` | `eggs:read` | No | List installed Pelican Eggs & server counts |
| **Eggs** | `get_egg` | `eggs:read` | No | Egg details, Docker images, startup commands & variables |
| **Users** | `list_users` | `users:read` | No | List users (privacy-safe; emails omitted by default) |

---

## Related Projects

- [`goover-dev/custom-egg-repos`](https://github.com/goover-dev/custom-egg-repos) — Add custom public & private GitHub egg repositories directly into Pelican Panel's official Egg Browser.
- [`goover-dev/egg-converter-action`](https://github.com/goover-dev/egg-converter-action) — GitHub Action to convert Pelican YAML eggs to Pterodactyl & Calagopus JSON.
- [`goover-dev/rcon-cli`](https://github.com/goover-dev/rcon-cli) — Modern Go 1.27 RCON / Telnet / WebRCON CLI for game server Docker images.

---

## Contributors & Support

- See [CONTRIBUTORS.md](CONTRIBUTORS.md) for maintainer details and contribution guidelines.
- Need help or want to share feedback? Join my Discord: **[dsc.gg/goover](https://dsc.gg/goover)**
- Support ongoing development: **[donate.goover.dev](https://donate.goover.dev)**
