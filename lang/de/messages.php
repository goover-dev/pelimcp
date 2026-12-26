<?php

declare(strict_types=1);

return [
    'navigation_label' => 'MCP Server',
    'page_title' => 'Pelican MCP Server',

    'sections' => [
        'global_settings_title' => 'Globale MCP-Server-Einstellungen',
        'global_settings_description' => 'Steuere Verfügbarkeit, globalen Read-Only-Schutz, Rate-Limits und Audit-Logging für alle MCP-Clients.',
        'tool_categories_title' => 'Aktivierte Tool-Kategorien',
        'tool_categories_description' => 'Wähle aus, welche Tool-Gruppen für verbundene MCP-Clients freigegeben sind.',
        'connection_title' => 'MCP-Client-Konfiguration (Streamable HTTP)',
        'connection_description' => 'Nutze diese Konfiguration in Antigravity, Claude Desktop, Cursor, VS Code oder jedem MCP-kompatiblen Client.',
        'tokens_title' => 'Scoped MCP-Tokens',
        'tokens_description' => 'Tokens werden ausschließlich als SHA-256-Hash gespeichert und lassen sich per Scopes, Read-Only, Ablaufdatum, IP-Allowlist und Rate-Limit begrenzen.',
        'audit_title' => 'Letzte MCP-Audit-Logs',
        'audit_description' => 'Die letzten 25 authentifizierten Anfragen, Tool-Aufrufe und abgewiesenen Zugriffe.',
    ],

    'fields' => [
        'enabled' => 'MCP-Server aktivieren',
        'enabled_help' => 'Hauptschalter für den Endpunkt /api/mcp.',
        'read_only_mode' => 'Globaler Read-Only-Modus',
        'read_only_mode_help' => 'Blockiert alle schreibenden Tools (Power, Konsole, Datei-Schreiben, Backups) für sämtliche Tokens.',
        'audit_logging' => 'Audit-Logging aktivieren',
        'default_rate_limit' => 'Standard-Rate-Limit (Anfragen/Min)',
        'audit_retention_days' => 'Audit-Log-Aufbewahrung (Tage)',
        'enabled_categories' => 'Aktivierte Tool-Kategorien',
        'token_name' => 'Token-Name',
        'scopes' => 'Erlaubte Scopes',
        'token_read_only' => 'Read-Only für dieses Token erzwingen',
        'expires_in' => 'Ablaufdatum',
        'rate_limit' => 'Rate-Limit (Anfragen/Min)',
        'allowed_ips' => 'Erlaubte IPs / CIDRs (optional)',
        'allowed_ips_help' => 'Eine IPv4/IPv6-Adresse oder CIDR pro Zeile. Leer lassen für alle IPs.',
    ],

    'actions' => [
        'create_token' => 'MCP-Token erstellen',
        'save_settings' => 'Einstellungen speichern',
        'clear_logs' => 'Audit-Logs leeren',
        'dismiss' => 'Schließen',
        'enable' => 'Aktivieren',
        'disable' => 'Deaktivieren',
        'revoke' => 'Widerrufen',
    ],

    'expiry' => [
        'never' => 'Nie',
        '7_days' => '7 Tage',
        '30_days' => '30 Tage',
        '90_days' => '90 Tage',
        '365_days' => '1 Jahr',
    ],

    'status' => [
        'active' => 'Aktiv',
        'disabled' => 'Deaktiviert',
        'expired' => 'Abgelaufen',
    ],

    'table' => [
        'name' => 'Name',
        'prefix' => 'Präfix',
        'scopes' => 'Scopes',
        'status' => 'Status',
        'last_used' => 'Zuletzt genutzt',
        'expires' => 'Läuft ab',
        'actions' => 'Aktionen',
        'time' => 'Zeitpunkt',
        'token' => 'Token',
        'method' => 'Methode / Tool',
        'duration' => 'Dauer',
        'summary' => 'Zusammenfassung',
    ],

    'labels' => [
        'tokens_count' => 'Token(s)',
    ],

    'empty' => [
        'tokens' => 'Noch keine MCP-Tokens erstellt. Klicke oben rechts auf „MCP-Token erstellen“.',
        'logs' => 'Noch keine MCP-Audit-Einträge vorhanden.',
    ],

    'new_token_banner' => [
        'title' => 'Neues MCP-Token erstellt: :name',
        'warning' => 'Kopiere dieses Token jetzt. Aus Sicherheitsgründen wird es per SHA-256 gehasht und kann nicht erneut angezeigt werden.',
    ],

    'notifications' => [
        'settings_saved' => 'MCP-Server-Einstellungen gespeichert.',
        'token_created' => 'MCP-Token erstellt',
        'token_created_body' => 'Kopiere das generierte Token aus dem grünen Banner oben.',
        'token_enabled' => 'MCP-Token aktiviert.',
        'token_disabled' => 'MCP-Token deaktiviert.',
        'token_revoked' => 'MCP-Token widerrufen.',
        'audit_cleared' => 'MCP-Audit-Logs geleert.',
    ],
];
