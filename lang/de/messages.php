<?php

declare(strict_types=1);

return [
    'navigation_label' => 'PeliMCP',
    'page_title' => 'PeliMCP — MCP Server',

    'sections' => [
        'global_settings_title' => 'Globale MCP-Server-Einstellungen',
        'global_settings_description' => 'Steuere Verfügbarkeit, globalen Read-Only-Schutz, Rate-Limits und Audit-Logging für alle MCP-Clients.',
        'customer_settings_title' => 'Kunden-Self-Service-MCP',
        'customer_settings_description' => 'Ermögliche Kunden, KI-Assistenten per /server/{id}/pelimcp mit strikter Mandanten-Isolation an ihre eigenen Server anzubinden.',
        'server_overrides_title' => 'Pro-Server Kunden-MCP-Freigaben',
        'server_overrides_description' => 'Aktiviere oder begrenze Kunden-MCP, Read-Only-Modus, Token-Limits und Scopes gezielt für einzelne Server.',
        'tool_categories_title' => 'Aktivierte Tool-Kategorien',
        'tool_categories_description' => 'Wähle aus, welche Tool-Gruppen für verbundene MCP-Clients freigegeben sind.',
        'connection_title' => 'MCP-Client-Konfiguration (Streamable HTTP)',
        'connection_description' => 'Nutze diese Konfiguration in Antigravity, Claude Desktop, Cursor, VS Code oder jedem MCP-kompatiblen Client.',
        'tokens_title' => 'Scoped MCP-Tokens',
        'tokens_description' => 'Tokens werden nur als SHA-256-Hash gespeichert. Admin-Tokens gelten panelweit; Kunden-Tokens sind strikt auf genau einen Server beschränkt.',
        'audit_title' => 'Letzte MCP-Audit-Logs',
        'audit_description' => 'Die letzten 25 authentifizierten Anfragen, Tool-Aufrufe und abgewiesenen Zugriffe.',
    ],

    'customer' => [
        'navigation_label' => 'MCP-Zugriff',
        'page_title' => 'PeliMCP — Server-MCP-Zugriff',
        'create_token' => 'Server-MCP-Token erstellen',
        'read_only_notice' => 'Auf diesem Server ist der Read-Only-Modus durch einen Administrator aktiv. Schreibende Tools (Power, Konsole, Datei-Schreiben, Backups, Schedules, Variablen) sind gesperrt.',
        'connection_title' => 'KI-Assistent verbinden',
        'connection_description' => 'Hier erstellte Tokens gelten ausschließlich für diesen einen Server. Füge dieses Snippet in Claude Desktop, Cursor, Antigravity oder VS Code ein.',
        'tokens_title' => 'Deine Server-MCP-Tokens',
        'tokens_description' => 'Verwalte API-Tokens, die fest an diesen Server gebunden sind. Tokens werden per SHA-256 gehasht und lassen sich jederzeit widerrufen.',
        'empty_tokens' => 'Noch keine MCP-Tokens für diesen Server erstellt. Klicke oben rechts auf „Server-MCP-Token erstellen“.',
        'audit_title' => 'Letzte Server-MCP-Aktivitäten',
        'audit_description' => 'Die letzten 15 MCP-Anfragen an diesen Server.',
    ],

    'fields' => [
        'enabled' => 'MCP-Server aktivieren',
        'enabled_help' => 'Hauptschalter für den Endpunkt /api/mcp.',
        'read_only_mode' => 'Globaler Read-Only-Modus',
        'read_only_mode_help' => 'Blockiert alle schreibenden Tools für sämtliche Admin- und Kunden-Tokens.',
        'audit_logging' => 'Audit-Logging aktivieren',
        'default_rate_limit' => 'Standard-Rate-Limit (Anfragen/Min)',
        'audit_retention_days' => 'Audit-Log-Aufbewahrung (Tage)',
        'allow_customer_mcp' => 'Kunden-Self-Service-MCP aktivieren',
        'allow_customer_mcp_help' => 'Zeigt die Seite „MCP-Zugriff“ im Server-Panel für freigeschaltete Server an.',
        'customer_enable_all_servers' => 'Standardmäßig für alle Server aktivieren',
        'customer_enable_all_servers_help' => 'Wenn deaktiviert, erhalten nur explizit über „Server-MCP konfigurieren“ freigeschaltete Server Kunden-MCP.',
        'customer_max_tokens' => 'Max. Tokens pro Server',
        'customer_allowed_scopes' => 'Erlaubte Kunden-Scopes',
        'select_server' => 'Server auswählen',
        'server_mcp_enabled' => 'Kunden-MCP auf diesem Server aktivieren',
        'server_mcp_read_only' => 'Read-Only auf diesem Server erzwingen',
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
        'configure_server' => 'Server-MCP konfigurieren',
        'create_token' => 'Admin-MCP-Token erstellen',
        'save_settings' => 'Einstellungen speichern',
        'clear_logs' => 'Audit-Logs leeren',
        'dismiss' => 'Schließen',
        'enable' => 'Aktivieren',
        'disable' => 'Deaktivieren',
        'revoke' => 'Widerrufen',
        'remove' => 'Entfernen',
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
        'server' => 'Server',
        'max_tokens' => 'Max. Tokens',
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
        'server_overrides' => 'Noch keine Pro-Server-Freigaben angelegt. Klicke oben auf „Server-MCP konfigurieren“, um MCP für einen Kunden-Server freizuschalten.',
        'tokens' => 'Noch keine MCP-Tokens erstellt. Klicke oben rechts auf „Admin-MCP-Token erstellen“.',
        'logs' => 'Noch keine MCP-Audit-Einträge vorhanden.',
    ],

    'new_token_banner' => [
        'title' => 'Neues MCP-Token erstellt: :name',
        'warning' => 'Kopiere dieses Token jetzt. Aus Sicherheitsgründen wird es per SHA-256 gehasht und kann nicht erneut angezeigt werden.',
    ],

    'notifications' => [
        'settings_saved' => 'PeliMCP-Einstellungen gespeichert.',
        'server_setting_saved' => 'Server-MCP-Freigabe gespeichert.',
        'server_setting_removed' => 'Server-MCP-Override entfernt.',
        'token_created' => 'MCP-Token erstellt',
        'token_created_body' => 'Kopiere das generierte Token aus dem grünen Banner oben.',
        'token_enabled' => 'MCP-Token aktiviert.',
        'token_disabled' => 'MCP-Token deaktiviert.',
        'token_revoked' => 'MCP-Token widerrufen.',
        'audit_cleared' => 'MCP-Audit-Logs geleert.',
    ],
];
