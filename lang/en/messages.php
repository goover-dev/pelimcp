<?php

declare(strict_types=1);

return [
    'navigation_label' => 'MCP Server',
    'page_title' => 'Pelican MCP Server',

    'sections' => [
        'global_settings_title' => 'Global MCP Server Settings',
        'global_settings_description' => 'Control availability, global read-only protection, rate limits, and audit logging for all MCP clients.',
        'tool_categories_title' => 'Enabled Tool Categories',
        'tool_categories_description' => 'Choose which tool groups are exposed to connected MCP clients.',
        'connection_title' => 'MCP Client Configuration (Streamable HTTP)',
        'connection_description' => 'Use this configuration in Antigravity, Claude Desktop, Cursor, VS Code, or any MCP-compatible client.',
        'tokens_title' => 'Scoped MCP Tokens',
        'tokens_description' => 'Tokens are stored as SHA-256 hashes only. Each token can be restricted by scopes, read-only flag, expiry, IP allowlist, and rate limit.',
        'audit_title' => 'Recent MCP Audit Logs',
        'audit_description' => 'Latest 25 authenticated requests, tool executions, and denied access attempts.',
    ],

    'fields' => [
        'enabled' => 'Enable MCP Server',
        'enabled_help' => 'Master switch for the /api/mcp endpoint.',
        'read_only_mode' => 'Global Read-Only Mode',
        'read_only_mode_help' => 'Blocks all mutating tools (power, console, file writes, backups) across every token.',
        'audit_logging' => 'Enable Audit Logging',
        'default_rate_limit' => 'Default Rate Limit (requests/min)',
        'audit_retention_days' => 'Audit Log Retention (days)',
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
        'create_token' => 'Create MCP Token',
        'save_settings' => 'Save Settings',
        'clear_logs' => 'Clear Audit Logs',
        'dismiss' => 'Dismiss',
        'enable' => 'Enable',
        'disable' => 'Disable',
        'revoke' => 'Revoke',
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
        'tokens' => 'No MCP tokens created yet. Click "Create MCP Token" in the top right to generate one.',
        'logs' => 'No MCP audit entries recorded yet.',
    ],

    'new_token_banner' => [
        'title' => 'New MCP Token Created: :name',
        'warning' => 'Copy this token now. For security reasons, it is hashed with SHA-256 and cannot be displayed again.',
    ],

    'notifications' => [
        'settings_saved' => 'MCP Server settings saved.',
        'token_created' => 'MCP token created',
        'token_created_body' => 'Copy the generated token from the green banner above.',
        'token_enabled' => 'MCP token enabled.',
        'token_disabled' => 'MCP token disabled.',
        'token_revoked' => 'MCP token revoked.',
        'audit_cleared' => 'MCP audit logs cleared.',
    ],
];
