# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.5.0] - 2026-12-29

### Added
- **3 New Admin MCP Tools (46 tools total)**:
  - `create_server` (`servers:admin`, admin-only): Create a new Pelican server from an installed Egg (by `egg_id` or `egg_uuid`) via `ServerCreationService`, automatically merging Egg variable defaults with overrides and auto-picking a free allocation on `node_id` when `allocation_id` is omitted.
  - `import_egg` (`eggs:write`, admin-only): Import a new Pelican/Pterodactyl Egg or update an existing Egg in place from a public HTTPS URL or raw YAML/JSON content using Pelican's SSRF-protected `EggImporterService`.
  - `list_node_allocations` (`nodes:read`, admin-only): List unassigned or all IP:port allocations on a Wings node with optional IP filter.
- **New `eggs:write` Scope**: Added dedicated least-privilege admin scope for Egg import/update operations.
- **StarRupture Game Module (`modules/starrupture.json`)**: Added upload-only game module for StarRupture (`DSSettings.txt` JSON parsing, `StarRupture.log` diagnostics, and protection for `Password.json`, `PlayerPassword.json`, and `*.sav`).

## [1.4.1] - 2026-12-26

### Changed
- Set `update_url` in `plugin.json` to the official Pelican Plugin Hub endpoint (`https://pelican.dev/plugins/pelimcp/update.json`).
- Expanded `README.md` with the complete upload-only Game Module Management guide and full 43-tool reference table.

## [1.4.0] - 2026-12-26 — First Public Release

> After building and using **PeliMCP** privately for my own Pelican Panel servers and testing workflows, I am publishing the first official public release.

### Added
- **10 Production Game Modules (`modules/`)**: Ready-to-upload declarative modules for `minecraft`, `conan-exiles`, `7d2d`, `palworld`, `factorio`, `satisfactory`, `motortown` (`v1.0.1` with `HostWebAPIServerPassword` redaction & `Admins` write protection), `rust`, `valheim`, and `ark`.
- **Full Public Feature Set**: 43 scoped MCP tools, Admin & Customer Self-Service panels (`/admin/pelimcp` under `Developer` & `/server/{id}/pelimcp`), hardcoded multi-game `AntiCheatGuard`, upload-only offline Game Modules, optional OAuth 2.1 + RFC 7591 (PKCE `S256`), automatic file snapshots with 1-click rollback, live Pelican Subuser permission intersection, SSRF-protected Discord webhooks, CORS (`OPTIONS /api/mcp`), and zero external Composer dependencies.

### Fixed
- Prevented `Status`, `Last Used`, and `Expires` columns from truncating in the Admin & Customer token tables.
- Switched the `README.md` banner image to an absolute URL so it renders cleanly inside Pelican Panel's built-in Readme modal.

---

*Earlier internal/private testing milestones (`1.0.0` – `1.3.2`):*

## [1.3.2] - 2026-12-26

### Changed
- Moved the PeliMCP Admin Panel navigation entry from `Administration` into Pelican's `Developer` sidebar group.

## [1.3.1] - 2026-12-26

### Fixed
- **Filament v4 Native UI & Inline Action Buttons**: Replaced raw Tailwind utility divs (missing from Pelican's precompiled CSS bundle) in `pelimcp.blade.php` and `server-pelimcp.blade.php` with native `<x-filament::section>`, `<x-filament::badge>`, `<x-filament::button>`, and scoped CSS styling for crisp spacing, badges, code blocks, and tables.
- **Direct Section Action Buttons**: Placed `Create Admin MCP Token`, `Upload Game Module`, `Configure Server MCP`, `Clear Audit Logs`, and `Create Server MCP Token` buttons directly in each section's header (`afterHeader` slot) in addition to the page header.

## [1.3.0] - 2026-12-26

### Added
- **Upload-Only Declarative Game Modules (`GameModuleManager` & `GameConfigParser`)**:
  - Import and update modular `.json` or `.zip` game packs strictly via Admin UI upload (`/admin/pelimcp` → **Upload Game Module**) — zero remote repository access and zero executable PHP code in modules (rejects `.php`/`.phar`/`.sh`/`.exe`/`.dll`/`.so` and path traversal).
  - Uploading a module with an existing `id` and a newer SemVer `version` updates it cleanly in place while preserving enabled/disabled state.
  - Pure-PHP structured config parser & safe single-key updater supporting `properties`, `ini`, `json`, `xml` (7D2D), and `palworld-ini` (`OptionSettings=(...)`) formats.
  - Additive module Anti-Cheat rules automatically extend `AntiCheatGuard` for matched servers (can only tighten security, never weaken it).
- **4 New Game Module MCP Tools (43 tools total)**: `list_server_modules`, `read_game_config` (redacts `secret_keys`), `set_game_config_key` (blocks `readonly_keys` + creates rollback snapshot), and `diagnose_game_server`.
- **Minecraft Demo Module & Authoring Guide**: Added ready-to-upload [`examples/modules/minecraft-demo.json`](examples/modules/minecraft-demo.json) and [`docs/GAME_MODULES.md`](docs/GAME_MODULES.md).

## [1.2.0] - 2026-12-26

### Added
- **Hardcoded Multi-Game Anti-Cheat & Anti-Abuse Guard (`AntiCheatGuard`)**: Permanently active and cannot be disabled. Blocks OP/admin escalation, item/entity spawning, godmode, fly/noclip, teleportation, Lua cheats, and command chaining (`;`, `|`, `&`, backticks, newlines) across Minecraft, Rust, ARK (ASE/ASA), Conan Exiles, 7 Days to Die, Palworld, Valheim, Factorio, Project Zomboid, Source Engine (CS2/GMod/TF2), Unturned, and Terraria — in both `send_console_command` and `create_schedule_task`. Also permanently blocks modifying/deleting admin/system/binary files (`ops.json`, `permissions.json`, `adminlist.txt`, `serveradmin.xml`, `users.cfg`, `eula.txt`, `.env`, `*.jar`, `*.sh`, `*.exe`, `*.dll`, `*.so`, etc.).
- **OAuth 2.1 + RFC 7591 Dynamic Client Registration (Optional, toggleable)**: Exposes `/.well-known/oauth-protected-resource`, `/.well-known/oauth-authorization-server`, `/api/mcp/oauth/register`, `/mcp/oauth/authorize` (Pelican consent UI with server & scope selection), and `/api/mcp/oauth/token` (PKCE `S256`) so ChatGPT Web, Claude.ai Web, and Gemini CLI can sign in directly.
- **Automatic File Snapshots & 1-Click Rollback**: Every `write_server_file` automatically stores a rollback snapshot (`mcp_file_snapshots`) restorable via `rollback_server_file` or a 1-click Rollback button in both Admin and Customer UIs.
- **15 New MCP Tools (39 tools total)**:
  - Logs & Snapshots: `tail_server_file`, `get_install_logs`, `list_file_snapshots`, `rollback_server_file`
  - File Ops: `create_directory`, `rename_server_file`, `delete_server_files`
  - Backup Ops: `restore_server_backup`, `delete_server_backup`
  - Schedule Ops: `create_schedule_task`, `delete_server_schedule`
  - Admin Lifecycle (`servers:admin`, admin-only): `update_server_build`, `suspend_server`, `unsuspend_server`, `reinstall_server`
- **Live Pelican Subuser Permission Intersection**: Customer token scopes are automatically intersected with the user's real Pelican Subuser permissions (`control.console`, `file.read`, `file.update`, `control.start`, `backup.create`, etc.).
- **Discord / HTTPS Webhook Alerts (SSRF-Protected)**: Optional alerts on mutating tool calls and blocked/anti-cheat attempts, plus custom admin blocked command & protected path rules.
- **CORS (`OPTIONS /api/mcp`)** with `Access-Control-Expose-Headers: Mcp-Session-Id` for MCP Inspector and browser-based clients.
- **UI Copy Buttons**: One-click Copy buttons for generated tokens and client JSON configs in both Admin and Customer panels.

### Fixed
- **SQLite Migration Rollback**: Drop `server_id` indexes before dropping columns in `2026_12_26_000002_add_customer_mcp_and_server_scoping.php` so `p:plugin:uninstall pelimcp` rolls back cleanly on SQLite.

## [1.1.0] - 2026-12-26

### Added
- **Customer Self-Service MCP (`/server/{id}/pelimcp`)**: Registered `ServerMcpPage` in Pelican's `server` panel so customers can connect their own AI assistants to enabled servers with strict tenant isolation, per-server token limits, copy-paste client config snippets, and per-server audit logs.
- **Per-Server Admin Controls (`/admin/pelimcp`)**: Added `Customer Self-Service MCP` settings section (global toggle, opt-in vs. enable-for-all toggle, max tokens per server, allowed customer scopes) and `Configure Server MCP` per-server override management (enable/disable, forced read-only, max tokens, custom scope subset).
- **Strict Customer Tenant Isolation**: Customer tokens (`server_id != null`) are permanently locked to their bound server, automatically reject cross-server requests and admin-only tools, respect server suspension, and verify live owner/subuser access on every request.
- **7 New Server MCP Tools (24 tools total)**:
  - `search_server_files` (`servers:files:read`)
  - `list_server_schedules` & `create_server_schedule` (`servers:schedules`)
  - `list_server_databases` (`servers:databases` — never exposes database passwords)
  - `get_server_startup` & `update_server_variable` (`servers:startup` — respects `user_viewable` & `user_editable`)
  - `list_server_allocations` (`servers:network`)
- **Customer MCP Resource**: Added `pelican://server` resource for server-scoped customer tokens.

## [1.0.1] - 2026-12-26

### Changed
- Rebranded plugin and repository from `Pelican MCP Server` (`mcp-server` / `goover-dev/pelican-mcp-server`) to **PeliMCP** (`pelimcp` / `goover-dev/pelimcp`), including updated admin slug (`/admin/pelimcp`), package archive (`pelimcp.zip`), branding assets, and documentation.

## [1.0.0] - 2026-12-26

### Added
- Initial private testing build of **PeliMCP** for Pelican Panel 1.x with zero external Composer dependencies.
- Streamable HTTP JSON-RPC 2.0 MCP endpoint (`POST /api/mcp`, `GET /api/mcp`, `DELETE /api/mcp`) supporting protocol versions `2025-03-26` and `2024-11-05` (single and batch requests).
- 17 scoped MCP tools across 9 toggleable categories:
  - **Panel**: `panel_overview`, `get_mcp_audit_logs`
  - **Servers**: `list_servers`, `get_server`, `get_server_resources`
  - **Power**: `send_power_action` (`start`, `stop`, `restart`, `kill`)
  - **Console**: `send_console_command`
  - **Files**: `list_server_files`, `read_server_file`, `write_server_file` (with path-traversal protection and 512 KiB limit)
  - **Backups**: `list_server_backups`, `create_server_backup`
  - **Nodes**: `list_nodes`, `get_node`
  - **Eggs**: `list_eggs`, `get_egg`
  - **Users**: `list_users` (privacy-safe projection; emails excluded unless explicitly requested)
- MCP Resources (`pelican://overview`, `pelican://servers`, `pelican://nodes`, `pelican://eggs`) and Ops Prompts (`diagnose-server`, `panel-health-check`).
- Scoped MCP API token management stored as SHA-256 hashes (`pmcp_...`) with expiration, per-token read-only flag, per-token rate limiting, optional IP/CIDR allowlist, and one-time plaintext reveal.
- Full Filament Admin UI (`/admin/mcp-server`) + Pelican Plugin Settings modal with global enable switch, global read-only mode, tool category toggles, live MCP client JSON config snippet generator, token table, and audit log viewer.
- English (`lang/en`) and German (`lang/de`) translations.
