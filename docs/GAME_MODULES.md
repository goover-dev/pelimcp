# PeliMCP Game Modules (Upload-Only)

PeliMCP supports modular, updateable **Game Modules** that teach AI assistants how to safely inspect configs and diagnose logs for specific games — **without any remote repository downloads and without executing third-party PHP code**.

## Security Model
- **Upload-Only (100% Offline):** Modules are imported strictly by an administrator in `/admin/pelimcp` via **Upload Game Module** (`.json` or `.zip` containing `module.json`). PeliMCP never connects to external repositories to fetch modules.
- **Declarative JSON Only:** ZIP archives containing `.php`, `.phtml`, `.phar`, `.sh`, `.exe`, `.dll`, or `.so` files — or any path traversal (`..`) — are rejected immediately.
- **Additive Anti-Cheat Only:** A module's `anticheat` section can only **add** extra blocked commands and protected file paths on top of PeliMCP's hardcoded `AntiCheatGuard`. It can never weaken core protection.
- **In-Place Updates:** Re-uploading a module with the same `id` and a new `version` updates it cleanly while preserving its enabled/disabled state.

## Demo Module
A ready-to-upload Minecraft demo module is included at:
- [`examples/modules/minecraft-demo.json`](../examples/modules/minecraft-demo.json)

Upload it directly in **Admin → Administration → PeliMCP → Upload Game Module**.

## Supported Config Formats
- `properties` — Java/Minecraft `.properties` files (preserves comments)
- `ini` — Standard `[Section]` INI files (`ServerSettings.ini`, `GameUserSettings.ini`)
- `json` — JSON configuration files (`server-settings.json`, `whitelist.json`)
- `xml` — 7 Days to Die `<property name="..." value="..."/>` XML configs
- `palworld-ini` — Palworld single-line `OptionSettings=(...)` INI format

## Module JSON Schema
```json
{
  "schema_version": 1,
  "id": "my-game",
  "name": "My Game Server",
  "version": "1.0.0",
  "author": "YourName",
  "description": "Short summary of what this game module covers.",
  "match": {
    "keywords": ["mygame", "myegg"],
    "egg_uuids": []
  },
  "configs": [
    {
      "id": "main_config",
      "path": "/server.properties",
      "format": "properties",
      "description": "Main server configuration",
      "secret_keys": ["rcon.password"],
      "readonly_keys": ["server-port", "online-mode"]
    }
  ],
  "logs": ["/logs/latest.log"],
  "crash_reports_dir": "/crash-reports",
  "anticheat": {
    "blocked_commands": ["custom_cheat_cmd"],
    "protected_paths": ["admins.json"]
  },
  "prompts": [
    {
      "name": "my-game-check",
      "description": "Diagnose common issues",
      "template": "Call diagnose_game_server and read_game_config..."
    }
  ]
}
```
