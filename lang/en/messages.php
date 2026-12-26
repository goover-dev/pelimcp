<?php

declare(strict_types=1);

return [
    'navigation_label' => 'PeliMCP',
    'page_title' => 'PeliMCP — MCP Server',

    'sections' => [
        'global_settings_title' => 'Global MCP Server Settings',
        'global_settings_description' => 'Control availability, global read-only protection, rate limits, and audit logging for all MCP clients.',
        'customer_settings_title' => 'Customer Self-Service MCP',
        'customer_settings_description' => 'Allow customers to connect AI assistants to their own servers via /server/{id}/pelimcp with strict tenant isolation.',
        'server_overrides_title' => 'Per-Server Customer MCP Access',
        'server_overrides_description' => 'Enable or restrict customer MCP access, read-only mode, token limits, and scopes for individual servers.',
        'tool_categories_title' => 'Enabled Tool Categories',
        'tool_categories_description' => 'Choose which tool groups are exposed to connected MCP clients.',
        'connection_title' => 'MCP Client Configuration (Streamable HTTP)',
        'connection_description' => 'Use this configuration in Antigravity, Claude Desktop, Cursor, VS Code, or any MCP-compatible client.',
        'tokens_title' => 'Scoped MCP Tokens',
        'tokens_description' => 'Tokens are stored as SHA-256 hashes only. Admin tokens cover the full panel; customer tokens are strictly locked to one server.',
        'audit_title' => 'Recent MCP Audit Logs',
        'audit_description' => 'Latest 25 authenticated requests, tool executions, and denied access attempts.',
    ],

    'customer' => [
        'navigation_label' => 'MCP Access',
        'page_title' => 'PeliMCP — Server MCP Access',
        'create_token' => 'Create Server MCP Token',
        'read_only_notice' => 'Read-Only mode is enforced on this server by an administrator. Mutating tools (power, console, file writes, backups, schedules, variables) are blocked.',
        'connection_title' => 'Connect Your AI Assistant',
        'connection_description' => 'Tokens created here are strictly scoped to this server only. Add this snippet to Claude Desktop, Cursor, Antigravity, or VS Code.',
        'tokens_title' => 'Your Server MCP Tokens',
        'tokens_description' => 'Manage API tokens bound exclusively to this server. Tokens are hashed with SHA-256 and can be revoked at any time.',
        'empty_tokens' => 'No MCP tokens created for this server yet. Click "Create Server MCP Token" in the top right.',
        'audit_title' => 'Recent Server MCP Activity',
        'audit_description' => 'Latest 15 MCP requests executed against this server.',
    ],

    'fields' => [
        'enabled' => 'Enable MCP Server',
        'enabled_help' => 'Master switch for the /api/mcp endpoint.',
        'read_only_mode' => 'Global Read-Only Mode',
        'read_only_mode_help' => 'Blocks all mutating tools across every admin and customer token.',
        'audit_logging' => 'Enable Audit Logging',
        'default_rate_limit' => 'Default Rate Limit (requests/min)',
        'audit_retention_days' => 'Audit Log Retention (days)',
        'allow_customer_mcp' => 'Enable Customer Self-Service MCP',
        'allow_customer_mcp_help' => 'Exposes the "MCP Access" page inside the Server Panel for enabled servers.',
        'customer_enable_all_servers' => 'Enable for All Servers by Default',
        'customer_enable_all_servers_help' => 'When off, only servers explicitly enabled via "Configure Server MCP" get customer MCP access.',
        'customer_max_tokens' => 'Max Tokens per Server',
        'customer_allowed_scopes' => 'Allowed Customer Scopes',
        'select_server' => 'Select Server',
        'server_mcp_enabled' => 'Enable Customer MCP on this Server',
        'server_mcp_read_only' => 'Force Read-Only on this Server',
        'enabled_categories' => 'Enabled Tool Categories',
        'token_name' => 'Token Name',
        'scopes' => 'Allowed Scopes',
        'token_read_only' => 'Force Read-Only for this Token',
        'expires_in' => 'Expiration',
        'rate_limit' => 'Rate Limit (requests/min)',
        'allowed_ips' => 'Allowed IPs / CIDRs (optional)',
        'allowed_ips_help' => 'One IPv4/IPv6 address or CIDR per line. Leave empty to allow any IP.',
    ],

    'actions' => [
        'configure_server' => 'Configure Server MCP',
        'create_token' => 'Create Admin MCP Token',
        'save_settings' => 'Save Settings',
        'clear_logs' => 'Clear Audit Logs',
        'dismiss' => 'Dismiss',
        'enable' => 'Enable',
        'disable' => 'Disable',
        'revoke' => 'Revoke',
        'remove' => 'Remove',
    ],

    'expiry' => [
        'never' => 'Never',
        '7_days' => '7 days',
        '30_days' => '30 days',
        '90_days' => '90 days',
        '365_days' => '1 year',
    ],

    'status' => [
        'active' => 'Active',
        'disabled' => 'Disabled',
        'expired' => 'Expired',
    ],

    'table' => [
        'server' => 'Server',
        'max_tokens' => 'Max Tokens',
        'name' => 'Name',
        'prefix' => 'Prefix',
        'scopes' => 'Scopes',
        'status' => 'Status',
        'last_used' => 'Last Used',
        'expires' => 'Expires',
        'actions' => 'Actions',
        'time' => 'Time',
        'token' => 'Token',
        'method' => 'Method / Tool',
        'duration' => 'Duration',
        'summary' => 'Summary',
    ],

    'labels' => [
        'tokens_count' => 'token(s)',
    ],

    'empty' => [
        'server_overrides' => 'No per-server overrides configured yet. Click "Configure Server MCP" above to enable MCP for a customer server.',
        'tokens' => 'No MCP tokens created yet. Click "Create Admin MCP Token" in the top right to generate one.',
        'logs' => 'No MCP audit entries recorded yet.',
    ],

    'new_token_banner' => [
        'title' => 'New MCP Token Created: :name',
        'warning' => 'Copy this token now. For security reasons, it is hashed with SHA-256 and cannot be displayed again.',
    ],

    'notifications' => [
        'settings_saved' => 'PeliMCP settings saved.',
        'server_setting_saved' => 'Server MCP access configuration saved.',
        'server_setting_removed' => 'Server MCP override removed.',
        'token_created' => 'MCP token created',
        'token_created_body' => 'Copy the generated token from the green banner above.',
        'token_enabled' => 'MCP token enabled.',
        'token_disabled' => 'MCP token disabled.',
        'token_revoked' => 'MCP token revoked.',
        'audit_cleared' => 'MCP audit logs cleared.',
    ],
];
