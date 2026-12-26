<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use RuntimeException;

/**
 * Hardcoded, non-disableable multi-game Anti-Cheat & Anti-Abuse guardrail.
 *
 * Blocks cheating, privilege escalation (op/admin), item spawning, godmode,
 * teleportation, Lua/command injection, and tampering with admin/binary files
 * across Minecraft, Rust, ARK, Conan Exiles, 7 Days to Die, Palworld, Valheim,
 * Factorio, Project Zomboid, Source Engine (CS2/GMod/TF2), Unturned, Terraria, etc.
 *
 * This protection CANNOT be disabled via UI or settings.
 */
final class AntiCheatGuard
{
    /**
     * Exact base command tokens (lowercased, stripped of leading '/' and plugin namespace 'ns:')
     * that are permanently blocked across all game servers.
     *
     * @var array<int, string>
     */
    private const BLOCKED_BASE_COMMANDS = [
        // Minecraft (Vanilla, Paper, Spigot, Forge, Fabric, Bedrock, EssentialsX, CMI, LuckPerms)
        'op', 'deop', 'gamemode', 'gm', 'gmc', 'gms', 'gma', 'gmsp',
        'give', 'i', 'item', 'xp', 'experience', 'exp', 'enchant', 'effect',
        'summon', 'spawnmob', 'tp', 'teleport', 'tphere', 'tpall', 'tppos', 'tpo',
        'fill', 'setblock', 'clone', 'execute', 'function', 'advancement', 'loot',
        'attribute', 'damage', 'ride', 'spreadplayers', 'god', 'fly', 'vanish', 'v',
        'heal', 'feed', 'repair', 'fix', 'eco', 'economy', 'money', 'bal', 'pay',
        'lp', 'luckperms', 'pex', 'permissionsex', 'manuadd', 'manudelp', 'sudo',

        // Rust
        'ownerid', 'moderatorid', 'removeowner', 'removemoderator',
        'inventory.give', 'inventory.giveall', 'inventory.giveid', 'inventory.giveto', 'inventory.givebp',
        'entity.spawn', 'spawn', 'noclip', 'debugcamera', 'teleport2me', 'teleportany',
        'heli.call', 'supply.drop', 'bradley.quickrespawn',

        // ARK: Survival Evolved / Ascended (ASA)
        'cheat', 'admincheat', 'enablecheats', 'giveitem', 'giveitemnum', 'gfi',
        'gmbuff', 'gcm', 'ghost', 'infinitestats', 'addexperience', 'forcetame', 'dotame',
        'gmsummon', 'sdf', 'spawndino', 'giveengrams', 'unlockengram', 'setplayerpos',
        'leavemealone', 'enemyinvisible', 'destroyall', 'destroywilddinos', 'slomo',

        // Conan Exiles
        'makemeadmin', 'teleportplayer', 'summonplayer', 'spawnitem', 'addxp',
        'learnfeat', 'nosprintcost', 'cloak', 'invisibility', 'destroytarget',

        // 7 Days to Die (7D2D)
        'dm', 'cm', 'debugmenu', 'creativemenu', 'giveself', 'giveselfxp', 'giveplus',
        'buff', 'debuff', 'spawnentity', 'se', 'killall',

        // Palworld
        'givepal', 'giveexp', 'teleporttoplayer', 'teleporttome', 'setadmin',

        // Valheim / Enshrouded / Terraria / Unturned / Project Zomboid
        'devcommands', 'imacheater', 'debugmode', 'nocost', 'freefly',
        'additem', 'addvehicle', 'setaccesslevel', 'grantadmin', 'removeadmin',
        'vehicle', 'reputation', 'spy', 'flag', 'revenge',

        // Source Engine (CS2, GMod, TF2, L4D2) & Factorio Lua
        'sv_cheats', 'impulse', 'ent_create', 'ent_fire', 'lua_run', 'lua_run_cl',
        'ulx', 'sam', 'rcon_password', 'c', 'silent-command', 'measured-command', 'editor',
    ];

    /**
     * Multi-word command prefixes (lowercased) that are permanently blocked.
     *
     * @var array<int, string>
     */
    private const BLOCKED_PHRASE_PREFIXES = [
        'admin add',
        'mod add',
        'ent kill',
        'scoreboard players set',
        'scoreboard players add',
        'scoreboard players remove',
        'permissions user',
        'server.writecfg',
        'global.ownerid',
        'global.moderatorid',
    ];

    /**
     * Hardcoded file basenames & extensions that may NEVER be modified or deleted via MCP.
     *
     * @var array<int, string>
     */
    private const PROTECTED_FILENAMES = [
        'ops.json',
        'permissions.json',
        'permissions.yml',
        'adminlist.txt',
        'admins.txt',
        'admins.cfg',
        'admins.json',
        'serveradmin.xml',
        'server-adminlist.json',
        'users.cfg',
        'users.ini',
        'allowedcheatersteamids.txt',
        'eula.txt',
        '.env',
        '.htaccess',
        'entrypoint.sh',
    ];

    /**
     * Executable/binary extensions that cannot be written or overwritten via MCP.
     *
     * @var array<int, string>
     */
    private const PROTECTED_EXTENSIONS = [
        'jar', 'sh', 'bash', 'exe', 'dll', 'so', 'bat', 'cmd', 'ps1', 'py', 'php', 'phar',
    ];

    /**
     * Validate a console command against hardcoded anti-cheat rules + optional admin custom patterns.
     *
     * @param array<int, string> $customBlockedPatterns
     */
    public static function assertCommandAllowed(string $rawCommand, array $customBlockedPatterns = []): void
    {
        // Block chained/multiline commands to prevent bypasses like "say hi; op player"
        if (preg_match('/[\r\n;|&`]/', $rawCommand) === 1) {
            throw new RuntimeException('Anti-Cheat Guard: Command chaining (;, |, &, backticks, newlines) is permanently blocked.');
        }

        $trimmed = trim($rawCommand);
        if ($trimmed === '') {
            throw new RuntimeException('Command cannot be empty.');
        }

        // Strip leading slashes (e.g. "/op", "//set", "/c ...")
        $normalized = ltrim($trimmed, '/');
        $lower = mb_strtolower($normalized);

        // Extract first token and strip plugin namespace prefix (e.g. "minecraft:op", "essentials:give")
        $parts = preg_split('/\s+/', $lower) ?: [];
        $firstToken = $parts[0] ?? '';
        $baseToken = str_contains($firstToken, ':')
            ? substr($firstToken, (int) strrpos($firstToken, ':') + 1)
            : $firstToken;

        if (in_array($firstToken, self::BLOCKED_BASE_COMMANDS, true) || in_array($baseToken, self::BLOCKED_BASE_COMMANDS, true)) {
            throw new RuntimeException("Anti-Cheat Guard: Command '{$firstToken}' is permanently blocked and cannot be enabled.");
        }

        // Also check second token if first is a wrapper like "cheat ..." or "admin ..."
        foreach (self::BLOCKED_PHRASE_PREFIXES as $phrase) {
            if ($lower === $phrase || str_starts_with($lower, $phrase . ' ')) {
                throw new RuntimeException("Anti-Cheat Guard: Command prefix '{$phrase}' is permanently blocked and cannot be enabled.");
            }
        }

        // Check admin-defined custom blocked prefixes/patterns
        foreach ($customBlockedPatterns as $pattern) {
            $clean = mb_strtolower(trim($pattern));
            if ($clean === '') {
                continue;
            }
            if ($lower === $clean || str_starts_with($lower, $clean . ' ') || str_contains($lower, $clean)) {
                throw new RuntimeException("Guardrail: Command matched administrator-blocked rule '{$pattern}'.");
            }
        }
    }

    /**
     * Validate a file path before mutating operations (write, delete, rename, decompress).
     *
     * @param array<int, string> $customProtectedPaths
     */
    public static function assertFileMutationAllowed(string $normalizedPath, array $customProtectedPaths = []): void
    {
        $lowerPath = mb_strtolower($normalizedPath);
        $basename = basename($lowerPath);
        $ext = pathinfo($basename, PATHINFO_EXTENSION);

        if (in_array($basename, self::PROTECTED_FILENAMES, true)) {
            throw new RuntimeException("Anti-Cheat Guard: Modifying protected admin/system file '{$basename}' is permanently blocked.");
        }

        if ($ext !== '' && in_array($ext, self::PROTECTED_EXTENSIONS, true)) {
            throw new RuntimeException("Anti-Cheat Guard: Modifying executable/binary file type '.{$ext}' is permanently blocked.");
        }

        foreach ($customProtectedPaths as $rule) {
            $cleanRule = mb_strtolower(trim($rule));
            if ($cleanRule === '') {
                continue;
            }
            if (fnmatch($cleanRule, $lowerPath) || fnmatch($cleanRule, $basename)) {
                throw new RuntimeException("Guardrail: File '{$normalizedPath}' matches administrator-protected path rule '{$rule}'.");
            }
        }
    }
}
