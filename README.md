<div align="center">
  <img src="https://raw.githubusercontent.com/goover-dev/pelimcp/main/.github/assets/social-banner.png" alt="PeliMCP Banner" width="100%" />

  # PeliMCP

  **Admin & Customer MCP Server for Pelican Panel — upload-only Game Modules, hardcoded multi-game Anti-Cheat Guard, OAuth 2.1, Auto-Snapshots/Rollback, 46 scoped tools, webhooks, audit logs, and zero external Composer dependencies.**

  [![Code Quality](https://github.com/goover-dev/pelimcp/actions/workflows/code-quality.yml/badge.svg)](https://github.com/goover-dev/pelimcp/actions/workflows/code-quality.yml)
  [![Release](https://github.com/goover-dev/pelimcp/actions/workflows/release.yml/badge.svg)](https://github.com/goover-dev/pelimcp/actions/workflows/release.yml)
  [![GitHub Release](https://img.shields.io/github/v/release/goover-dev/pelimcp?include_prereleases&label=Version&color=brightgreen&logo=github)](https://github.com/goover-dev/pelimcp/releases/latest)
  [![Pelican Panel](https://img.shields.io/badge/Pelican-v1.x-0ea5e9?logo=docker&logoColor=white)](https://pelican.dev)
  [![MCP Spec](https://img.shields.io/badge/MCP-2025--03--26-8b5cf6)](https://modelcontextprotocol.io)
  [![License](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE.md)
  [![Discord](https://img.shields.io/badge/Discord-dsc.gg%2Fgoover-5865F2?logo=discord&logoColor=white)](https://dsc.gg/goover)
  [![Support](https://img.shields.io/badge/Support-donate.goover.dev-ff69b4?logo=ko-fi&logoColor=white)](https://donate.goover.dev)
</div>

---

## Overview

**PeliMCP** exposes a secure, standards-compliant **Model Context Protocol (MCP)** endpoint (`POST /api/mcp`) directly from your [Pelican Panel](https://pelican.dev) — with **zero external Composer dependencies** (no dependency conflicts during install or uninstall).

I originally built **PeliMCP** for my own private Pelican Panel setup and daily server testing workflows, and now release it publicly so other admins and hosters can use it safely as well.

Connect AI assistants and developer tools (such as **Antigravity**, **Claude Desktop**, **Cursor**, **VS Code**, or any MCP Streamable HTTP client) to inspect and manage your entire Pelican Panel from a single connection, strictly governed by per-token scopes, read-only guards, IP allowlists, rate limits, and live audit logging.

---

## Features

- **Zero External Dependencies:** Pure PHP 8.3+ / Laravel implementation (`composer_packages: null`) — installs and uninstalls cleanly in under a second.
- **Streamable HTTP JSON-RPC 2.0 Transport:** Supports MCP protocol versions `2025-03-26` and `2024-11-05` (`initialize`, `notifications/initialized`, `ping`, `tools/list`, `tools/call`, `resources/list`, `resources/read`, `prompts/list`, `prompts/get`, single & batch requests).
- **46 Scoped MCP Tools** across 13 toggleable categories (Panel, Servers, Admin Lifecycle including `create_server`, Power, Console, Files + Tail + Snapshots/Rollback, Upload-Only Game Modules, Backups, Schedules + Tasks, Databases, Startup/Variables, Network, Nodes + Allocations, Eggs + `import_egg`, Users).
- **Upload-Only Game Modules (100% Offline, Updateable):** Upload declarative `.json` or `.zip` game packs directly in `/admin/pelimcp` (no remote repo access, no executable code) to unlock structured config parsing (`properties`, `ini`, `json`, `xml`, `palworld-ini`), automated log diagnostics, and additive game-specific anti-cheat rules. Includes 11 ready-to-upload modules in [`modules/`](modules) (`minecraft`, `conan-exiles`, `7d2d`, `palworld`, `factorio`, `satisfactory`, `starrupture`, `motortown`, `rust`, `valheim`, `ark`) and authoring guide in [`docs/GAME_MODULES.md`](docs/GAME_MODULES.md).
- **Hardcoded Multi-Game Anti-Cheat Guard (Always Active, Non-Disableable):** Permanently blocks OP/admin/cheat/spawn/godmode/teleport/Lua commands, command chaining, and admin/binary file tampering (`ops.json`, `serveradmin.xml`, `adminlist.txt`, `*.jar`, `*.sh`, `.env`, etc.) across Minecraft, Rust, ARK, Conan Exiles, 7D2D, Palworld, Valheim, Factorio, Source Engine, and more.
- **OAuth 2.1 + RFC 7591 (PKCE `S256`) + Bearer Tokens:** Connect both developer IDEs (Antigravity, Cursor, VS Code, Claude Code) and OAuth web clients (ChatGPT Web, Claude.ai Web, Gemini CLI).
- **Auto-Snapshots & 1-Click Rollback:** Every `write_server_file` saves a snapshot restorable via MCP tool or 1-click button in the Admin & Customer UIs.
- **Real Pelican Subuser Permission Mapping & SSRF-Protected Discord Webhooks.**
- **Dual Mode — Admin Ops + Customer Self-Service:**
  - **Admin Panel (`/admin/pelimcp`):** Panel-wide tokens covering all servers, nodes, eggs, users, and audit logs.
  - **Customer Server Panel (`/server/{id}/pelimcp`):** Opt-in per server (or enabled globally). Customers generate their own server-locked tokens with strict tenant isolation — cross-server requests and admin tools are blocked, server suspension immediately blocks access, and owner/subuser membership is verified live on every call.
- **MCP Resources & Ops Prompts:** Direct `pelican://` JSON resources (`overview`, `servers`, `nodes`, `eggs`) and built-in prompts (`diagnose-server`, `panel-health-check`).
- **Security by Design:**
  - Tokens (`pmcp_...`) are stored exclusively as **SHA-256 hashes** (`hash_equals` constant-time verification) and shown once on creation.
  - Per-token **scopes**, **read-only flag**, **expiration date**, **rate limit (req/min)**, and optional **IPv4/IPv6/CIDR allowlist**.
  - **Global Kill-Switch** and **Global Read-Only Mode** in the Admin UI.
  - **Path-traversal protection** (`..`, null bytes, control chars) and **512 KiB size limit** on file operations.
  - **Privacy-safe field projection:** Never exposes passwords, 2FA secrets, remember tokens, or Wings `daemon_token` values; user emails are omitted unless explicitly requested.
- **Full Filament Admin UI (`/admin/pelimcp`):** Manage global settings, toggle tool categories, create/disable/revoke tokens, copy ready-to-use MCP client JSON configs, and inspect recent audit logs.
- **Bilingual:** English (`en`) and German (`de`) translations included.

---

## Installation

### Option 1: From GitHub Releases (Recommended)
1. Download `pelimcp.zip` from the [latest GitHub Release](https://github.com/goover-dev/pelimcp/releases/latest).
2. In Pelican Panel go to **Admin → Plugins → Import** and upload `pelimcp.zip`, or extract it to `<pelican>/plugins/pelimcp`.
3. Enable the plugin via the UI or CLI:
   ```bash
   php artisan p:plugin:install pelimcp
   ```

### Option 2: Direct CLI Install
```bash
cd /var/www/pelican
mkdir -p plugins/pelimcp
curl -fsSL https://github.com/goover-dev/pelimcp/releases/latest/download/pelimcp.zip -o /tmp/pelimcp.zip
unzip -o /tmp/pelimcp.zip -d plugins/pelimcp
php artisan p:plugin:install pelimcp
```

---

## Connecting an MCP Client

1. Open **Admin → Developer → PeliMCP** (`/admin/pelimcp`) in Pelican Panel.
2. Click **Create MCP Token**, pick a name and the required scopes (e.g. `panel:read`, `servers:read`, `nodes:read`, `eggs:read`), and copy the generated `pmcp_...` token.
3. Add the server to your MCP client configuration (Antigravity, Claude Desktop, Cursor, VS Code, etc.):

```json
{
  "mcpServers": {
    "pelimcp": {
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

## Game Module Management (Upload-Only)

PeliMCP includes an offline, upload-only **Game Module** system that gives AI assistants structured, game-aware config editing and automated log diagnostics — **without any remote repository downloads and without executing third-party PHP code**.

### How It Works
1. Open **Admin → Developer → PeliMCP** (`/admin/pelimcp`) and scroll to **Installed Game Modules (Upload-Only)**.
2. Click **Upload Game Module** and upload any declarative `.json` module (or a `.zip` archive containing `module.json`).
3. PeliMCP automatically matches enabled modules to your servers by Egg name, UUID, tags, Docker image, and startup command.
4. **Updating a Module:** Simply re-upload a module file with the same `id` and a newer Semantic Version (e.g. `1.0.1`) — PeliMCP updates it cleanly in place while preserving its enabled/disabled state.
5. **Enable / Disable / Remove:** Toggle individual modules on or off, or remove them at any time directly from the **Installed Game Modules** table.

### Security Guarantees for Game Modules
- **100% Offline / Upload-Only:** No remote repository access or external downloads.
- **Declarative JSON Only:** ZIP archives containing executable files (`.php`, `.phtml`, `.phar`, `.sh`, `.exe`, `.dll`, `.so`) or path traversal (`..`) are rejected immediately.
- **Secret Redaction & Write Protection:** Fields listed in `secret_keys` (such as `rcon.password`, `AdminPassword`, `HostWebAPIServerPassword`, `TelnetPassword`) are automatically masked as `[REDACTED]` on read; `readonly_keys` (such as `Admins`, `server-port`, `online-mode`) cannot be modified.
- **Additive Anti-Cheat:** Module `anticheat` rules can only tighten PeliMCP's hardcoded `AntiCheatGuard`, never weaken it.

### Included Game Modules (`modules/`)

| Module File | ID | Supported Formats & Configs |
| :--- | :--- | :--- |
| [`modules/minecraft.json`](modules/minecraft.json) | `minecraft` | `server.properties` (`properties`), `whitelist.json` (`json`), `/logs/latest.log`, `/crash-reports` |
| [`modules/conan-exiles.json`](modules/conan-exiles.json) | `conan-exiles` | `ServerSettings.ini` & `Engine.ini` (`ini`), `ConanSandbox.log` |
| [`modules/7d2d.json`](modules/7d2d.json) | `7d2d` | `serverconfig.xml` (`xml`), `/logs/output_log.txt` |
| [`modules/palworld.json`](modules/palworld.json) | `palworld` | `PalWorldSettings.ini` (`palworld-ini`), `Pal.log` |
| [`modules/factorio.json`](modules/factorio.json) | `factorio` | `server-settings.json` & `mod-list.json` (`json`), `factorio-current.log` |
| [`modules/satisfactory.json`](modules/satisfactory.json) | `satisfactory` | `Game.ini` & `Engine.ini` (`ini`), `FactoryGame.log` |
| [`modules/starrupture.json`](modules/starrupture.json) | `starrupture` | `DSSettings.txt` (`json`), `StarRupture.log` & `StarRupture_install.log` |
| [`modules/motortown.json`](modules/motortown.json) | `motortown` | `DedicatedServerConfig.json` (`json`), `MotorTown.log` & `MotorTown_install.log` |
| [`modules/rust.json`](modules/rust.json) | `rust` | `server.cfg` (`properties`), `/logs/latest.log` |
| [`modules/valheim.json`](modules/valheim.json) | `valheim` | `BepInEx.cfg` (`ini`), `LogOutput.log` |
| [`modules/ark.json`](modules/ark.json) | `ark` | `GameUserSettings.ini` & `Game.ini` (`ini`), `ShooterGame.log` |

Want to build your own module? See the full schema reference in [`docs/GAME_MODULES.md`](docs/GAME_MODULES.md).

---

## Available MCP Tools & Scopes (46 Tools)

| Category | Tool Name | Required Scope | Mutating | Description |
| :--- | :--- | :--- | :---: | :--- |
| **Panel** | `panel_overview` | `panel:read` | No | Panel counts, PHP/Laravel versions & installed plugins (Admin) |
| **Panel** | `get_mcp_audit_logs` | `panel:read` | No | Recent MCP audit log entries (Admin) |
| **Servers** | `list_servers` | `servers:read` | No | List servers (all panel servers for Admin, bound server for Customer) |
| **Servers** | `get_server` | `servers:read` | No | Full server details, limits, allocations, node & egg |
| **Servers** | `get_server_resources` | `servers:read` | No | Live container state & CPU/RAM/disk/network from Wings |
| **Servers** | `get_install_logs` | `servers:read` | No | Fetch the Wings installation script log for a server |
| **Game Modules** | `list_server_modules` | `servers:read` | No | List uploaded game modules matched to a server |
| **Game Modules** | `read_game_config` | `servers:files:read` | No | Parse a module-defined game config (`secret_keys` redacted) |
| **Game Modules** | `set_game_config_key` | `servers:files:write` | Yes | Safely update one config key (snapshot + `readonly_keys` guard) |
| **Game Modules** | `diagnose_game_server` | `servers:files:read` | No | Collect recent log tails defined by the matched game module(s) |
| **Power** | `send_power_action` | `servers:power` | Yes | Send `start`, `stop`, `restart`, or `kill` signal |
| **Console** | `send_console_command` | `servers:console` | Yes | Execute a console command (hardcoded Anti-Cheat Guard enforced) |
| **Files** | `list_server_files` | `servers:files:read` | No | List files/directories inside `/home/container` |
| **Files** | `search_server_files` | `servers:files:read` | No | Search files by name inside `/home/container` |
| **Files** | `read_server_file` | `servers:files:read` | No | Read text/config/log file (max 512 KiB) |
| **Files** | `tail_server_file` | `servers:files:read` | No | Read the last 1–500 lines of large server log files |
| **Files** | `write_server_file` | `servers:files:write` | Yes | Write a text/config file (auto-snapshot + protected file guard) |
| **Files** | `list_file_snapshots` | `servers:files:read` | No | List automatic file snapshots saved before `write_server_file` |
| **Files** | `rollback_server_file` | `servers:files:write` | Yes | Restore a file to a previous snapshot by `snapshot_id` |
| **Files** | `create_directory` | `servers:files:write` | Yes | Create a new directory inside `/home/container` |
| **Files** | `rename_server_file` | `servers:files:write` | Yes | Rename or move a file (protected/binary files blocked) |
| **Files** | `delete_server_files` | `servers:files:write` | Yes | Delete files inside `/home/container` (protected files blocked) |
| **Backups** | `list_server_backups` | `servers:backups` | No | List recorded server backups |
| **Backups** | `create_server_backup` | `servers:backups` | Yes | Trigger a new server backup via Wings |
| **Backups** | `restore_server_backup` | `servers:backups` | Yes | Restore a server from a recorded backup UUID via Wings |
| **Backups** | `delete_server_backup` | `servers:backups` | Yes | Delete an unlocked server backup via Wings |
| **Schedules** | `list_server_schedules` | `servers:schedules` | No | List server cron schedules & tasks |
| **Schedules** | `create_server_schedule` | `servers:schedules` | Yes | Create a new cron schedule on a server |
| **Schedules** | `create_schedule_task` | `servers:schedules` | Yes | Add a `command`, `power`, or `backup` task (Anti-Cheat enforced) |
| **Schedules** | `delete_server_schedule` | `servers:schedules` | Yes | Delete a schedule and its tasks |
| **Databases** | `list_server_databases` | `servers:databases` | No | List server databases (host/port/name/user — no passwords) |
| **Startup** | `get_server_startup` | `servers:startup` | No | Inspect startup command, image & viewable variables |
| **Startup** | `update_server_variable` | `servers:startup` | Yes | Update a user-editable Egg environment variable |
| **Network** | `list_server_allocations` | `servers:network` | No | List server IP/port allocations & primary flag |
| **Admin Lifecycle** | `create_server` | `servers:admin` | Yes | Create a new Pelican server from an Egg & auto-pick a free allocation (Admin) |
| **Admin Lifecycle** | `update_server_build` | `servers:admin` | Yes | Update server RAM/CPU/disk/slot limits & sync Wings (Admin) |
| **Admin Lifecycle** | `suspend_server` | `servers:admin` | Yes | Suspend a server & sync Wings (Admin) |
| **Admin Lifecycle** | `unsuspend_server` | `servers:admin` | Yes | Unsuspend a server & sync Wings (Admin) |
| **Admin Lifecycle** | `reinstall_server` | `servers:admin` | Yes | Trigger a server reinstall via Wings (Admin) |
| **Nodes** | `list_nodes` | `nodes:read` | No | List all Wings nodes & capacity (Admin, no daemon tokens) |
| **Nodes** | `get_node` | `nodes:read` | No | Detailed node capacity & allocation counts (Admin) |
| **Nodes** | `list_node_allocations` | `nodes:read` | No | List free/assigned IP:port allocations on a node (Admin) |
| **Eggs** | `list_eggs` | `eggs:read` | No | List installed Pelican Eggs & server counts (Admin) |
| **Eggs** | `get_egg` | `eggs:read` | No | Egg details, Docker images, startup commands & variables (Admin) |
| **Eggs** | `import_egg` | `eggs:write` | Yes | Import or update a Pelican/Pterodactyl Egg from HTTPS URL or YAML/JSON (Admin, SSRF-protected) |
| **Users** | `list_users` | `users:read` | No | List users (Admin, privacy-safe; emails omitted by default) |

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
