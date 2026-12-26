<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use App\Models\Server;
use Illuminate\Support\Facades\File;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

/**
 * Upload-only declarative Game Module manager.
 *
 * Modules are strictly local declarative JSON definitions uploaded by an administrator
 * (either as .json or as a .zip containing module.json). No remote repository fetching
 * and no executable PHP code are ever loaded from uploaded modules.
 */
class GameModuleManager
{
    public const MAX_MODULE_BYTES = 262144; // 256 KiB

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listModules(): array
    {
        $dir = $this->modulesDir();
        if (! File::isDirectory($dir)) {
            return [];
        }

        $modules = [];
        foreach (File::files($dir) as $file) {
            if ($file->getExtension() !== 'json') {
                continue;
            }
            $decoded = json_decode((string) File::get($file->getPathname()), true);
            if (is_array($decoded) && isset($decoded['id'], $decoded['name'], $decoded['version'])) {
                $modules[] = $decoded;
            }
        }

        usort($modules, static fn (array $a, array $b): int => strcmp((string) $a['name'], (string) $b['name']));

        return $modules;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getModule(string $id): ?array
    {
        if (! $this->isValidModuleId($id)) {
            return null;
        }

        $path = $this->modulePath($id);
        if (! File::exists($path)) {
            return null;
        }

        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Import or update a game module from an uploaded .json or .zip file.
     *
     * @return array{action: string, module: array<string, mixed>, previous_version: string|null}
     */
    public function importFromUploadedFile(string $filePath): array
    {
        if (! File::exists($filePath)) {
            throw new InvalidArgumentException('Uploaded module file does not exist.');
        }

        $size = filesize($filePath);
        if ($size === false || $size > self::MAX_MODULE_BYTES * 2) {
            throw new InvalidArgumentException('Uploaded module exceeds maximum allowed file size.');
        }

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if ($ext === 'zip') {
            $rawJson = $this->extractModuleJsonFromZip($filePath);
        } elseif ($ext === 'json') {
            $rawJson = (string) File::get($filePath);
        } else {
            throw new InvalidArgumentException('Only .json or .zip game module archives are supported.');
        }

        return $this->importFromJson($rawJson);
    }

    /**
     * Validate and store (or update) a declarative game module JSON payload.
     *
     * @return array{action: string, module: array<string, mixed>, previous_version: string|null}
     */
    public function importFromJson(string $rawJson): array
    {
        if (strlen($rawJson) > self::MAX_MODULE_BYTES) {
            throw new InvalidArgumentException('Module JSON exceeds the 256 KiB size limit.');
        }

        $data = json_decode($rawJson, true);
        if (! is_array($data)) {
            throw new InvalidArgumentException('Module file must contain valid JSON.');
        }

        $normalized = $this->validateAndNormalize($data);
        $id = $normalized['id'];
        $existing = $this->getModule($id);
        $previousVersion = is_array($existing) ? (string) ($existing['version'] ?? null) : null;

        // Preserve enabled state on update
        if (is_array($existing) && array_key_exists('enabled', $existing)) {
            $normalized['enabled'] = (bool) $existing['enabled'];
        }

        $normalized['updated_at'] = now()->toIso8601String();

        File::ensureDirectoryExists($this->modulesDir());
        File::put(
            $this->modulePath($id),
            json_encode($normalized, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        return [
            'action' => $existing === null ? 'installed' : 'updated',
            'module' => $normalized,
            'previous_version' => $previousVersion,
        ];
    }

    public function toggleModule(string $id): ?bool
    {
        $mod = $this->getModule($id);
        if ($mod === null) {
            return null;
        }

        $mod['enabled'] = ! (bool) ($mod['enabled'] ?? true);
        $mod['updated_at'] = now()->toIso8601String();
        File::put(
            $this->modulePath($id),
            json_encode($mod, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
        );

        return $mod['enabled'];
    }

    public function deleteModule(string $id): bool
    {
        if (! $this->isValidModuleId($id)) {
            return false;
        }

        $path = $this->modulePath($id);
        if (! File::exists($path)) {
            return false;
        }

        return File::delete($path);
    }

    /**
     * Find all enabled game modules matching a given Pelican server's Egg/image/startup.
     *
     * @return array<int, array<string, mixed>>
     */
    public function matchServer(Server $server): array
    {
        $server->loadMissing('egg');
        $haystackParts = [
            (string) $server->image,
            (string) $server->startup,
            (string) ($server->egg?->name ?? ''),
            (string) ($server->egg?->uuid ?? ''),
        ];
        if (is_array($server->egg?->tags)) {
            $haystackParts[] = implode(' ', $server->egg->tags);
        }
        $haystack = mb_strtolower(implode(' ', $haystackParts));

        $matched = [];
        foreach ($this->listModules() as $mod) {
            if (! (bool) ($mod['enabled'] ?? true)) {
                continue;
            }
            $keywords = is_array($mod['match']['keywords'] ?? null) ? $mod['match']['keywords'] : [];
            $eggUuids = is_array($mod['match']['egg_uuids'] ?? null) ? $mod['match']['egg_uuids'] : [];

            $isHit = false;
            if ($server->egg && in_array((string) $server->egg->uuid, $eggUuids, true)) {
                $isHit = true;
            }
            if (! $isHit) {
                foreach ($keywords as $kw) {
                    $clean = mb_strtolower(trim((string) $kw));
                    if ($clean !== '' && str_contains($haystack, $clean)) {
                        $isHit = true;

                        break;
                    }
                }
            }

            if ($isHit) {
                $matched[] = $mod;
            }
        }

        return $matched;
    }

    /**
     * Additive Anti-Cheat commands defined by matched game modules (can only strengthen core guard).
     *
     * @return array<int, string>
     */
    public function extraBlockedCommandsForServer(Server $server): array
    {
        $extra = [];
        foreach ($this->matchServer($server) as $mod) {
            foreach (($mod['anticheat']['blocked_commands'] ?? []) as $cmd) {
                $extra[] = (string) $cmd;
            }
        }

        return array_values(array_unique($extra));
    }

    /**
     * Additive protected file paths defined by matched game modules.
     *
     * @return array<int, string>
     */
    public function extraProtectedPathsForServer(Server $server): array
    {
        $extra = [];
        foreach ($this->matchServer($server) as $mod) {
            foreach (($mod['anticheat']['protected_paths'] ?? []) as $p) {
                $extra[] = (string) $p;
            }
        }

        return array_values(array_unique($extra));
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function validateAndNormalize(array $data): array
    {
        $id = strtolower(trim((string) ($data['id'] ?? '')));
        if (! $this->isValidModuleId($id)) {
            throw new InvalidArgumentException("Invalid module id '{$id}'. Must match ^[a-z0-9][a-z0-9_-]{1,48}$.");
        }

        $name = trim((string) ($data['name'] ?? ''));
        $version = trim((string) ($data['version'] ?? ''));
        if ($name === '' || mb_strlen($name) > 100) {
            throw new InvalidArgumentException('Module name is required (max 100 chars).');
        }
        if (preg_match('/^\d+\.\d+\.\d+([\-+][A-Za-z0-9.\-]+)?$/', $version) !== 1) {
            throw new InvalidArgumentException("Invalid module version '{$version}'. Must be Semantic Versioning (e.g. 1.0.0).");
        }

        $match = is_array($data['match'] ?? null) ? $data['match'] : [];
        $keywords = array_values(array_filter(array_map('strval', is_array($match['keywords'] ?? null) ? $match['keywords'] : [])));
        $eggUuids = array_values(array_filter(array_map('strval', is_array($match['egg_uuids'] ?? null) ? $match['egg_uuids'] : [])));
        if ($keywords === [] && $eggUuids === []) {
            throw new InvalidArgumentException('Module must define at least one match.keywords or match.egg_uuids entry.');
        }

        $configs = [];
        foreach (is_array($data['configs'] ?? null) ? $data['configs'] : [] as $cfg) {
            if (! is_array($cfg)) {
                continue;
            }
            $cfgId = strtolower(trim((string) ($cfg['id'] ?? '')));
            $cfgPath = $this->assertSafeRelativePath((string) ($cfg['path'] ?? ''));
            $format = strtolower(trim((string) ($cfg['format'] ?? '')));
            if (! $this->isValidModuleId($cfgId) || ! in_array($format, GameConfigParser::SUPPORTED_FORMATS, true)) {
                throw new InvalidArgumentException("Invalid config definition '{$cfgId}' or format '{$format}'.");
            }
            $configs[] = [
                'id' => $cfgId,
                'path' => $cfgPath,
                'format' => $format,
                'description' => mb_substr(trim((string) ($cfg['description'] ?? '')), 0, 200),
                'secret_keys' => array_values(array_map('strval', is_array($cfg['secret_keys'] ?? null) ? $cfg['secret_keys'] : [])),
                'readonly_keys' => array_values(array_map('strval', is_array($cfg['readonly_keys'] ?? null) ? $cfg['readonly_keys'] : [])),
            ];
        }

        $logs = [];
        foreach (is_array($data['logs'] ?? null) ? $data['logs'] : [] as $logPath) {
            $logs[] = $this->assertSafeRelativePath((string) $logPath);
        }

        $crashDir = isset($data['crash_reports_dir']) && trim((string) $data['crash_reports_dir']) !== ''
            ? $this->assertSafeRelativePath((string) $data['crash_reports_dir'])
            : null;

        $ac = is_array($data['anticheat'] ?? null) ? $data['anticheat'] : [];
        $acCommands = array_values(array_filter(array_map('strval', is_array($ac['blocked_commands'] ?? null) ? $ac['blocked_commands'] : [])));
        $acPaths = array_values(array_filter(array_map('strval', is_array($ac['protected_paths'] ?? null) ? $ac['protected_paths'] : [])));

        $prompts = [];
        foreach (is_array($data['prompts'] ?? null) ? $data['prompts'] : [] as $p) {
            if (! is_array($p) || empty($p['name']) || empty($p['template'])) {
                continue;
            }
            $prompts[] = [
                'name' => mb_substr(trim((string) $p['name']), 0, 80),
                'description' => mb_substr(trim((string) ($p['description'] ?? '')), 0, 200),
                'template' => mb_substr(trim((string) $p['template']), 0, 2000),
            ];
        }

        return [
            'schema_version' => 1,
            'id' => $id,
            'name' => $name,
            'version' => $version,
            'author' => mb_substr(trim((string) ($data['author'] ?? 'Unknown')), 0, 80),
            'description' => mb_substr(trim((string) ($data['description'] ?? '')), 0, 300),
            'enabled' => true,
            'match' => [
                'keywords' => $keywords,
                'egg_uuids' => $eggUuids,
            ],
            'configs' => $configs,
            'logs' => $logs,
            'crash_reports_dir' => $crashDir,
            'anticheat' => [
                'blocked_commands' => $acCommands,
                'protected_paths' => $acPaths,
            ],
            'prompts' => $prompts,
        ];
    }

    protected function extractModuleJsonFromZip(string $zipPath): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP zip extension is not available to read .zip modules.');
        }

        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new InvalidArgumentException('Could not open uploaded .zip archive.');
        }

        try {
            $jsonContent = null;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entryName = (string) $zip->getNameIndex($i);
                if (str_contains($entryName, '..') || str_starts_with($entryName, '/')) {
                    throw new InvalidArgumentException('Archive contains unsafe path traversal entry.');
                }
                $ext = strtolower(pathinfo($entryName, PATHINFO_EXTENSION));
                if (in_array($ext, ['php', 'phtml', 'phar', 'sh', 'exe', 'dll', 'so'], true)) {
                    throw new InvalidArgumentException("Security check failed: executable file '{$entryName}' is not permitted inside a game module archive.");
                }
                if (basename($entryName) === 'module.json') {
                    $jsonContent = $zip->getFromIndex($i);
                }
            }

            if (! is_string($jsonContent) || trim($jsonContent) === '') {
                throw new InvalidArgumentException('ZIP archive must contain a valid module.json file.');
            }

            return $jsonContent;
        } finally {
            $zip->close();
        }
    }

    protected function assertSafeRelativePath(string $rawPath): string
    {
        $trimmed = str_replace('\\', '/', trim($rawPath));
        if ($trimmed === '' || str_contains($trimmed, '..') || str_contains($trimmed, "\0")) {
            throw new InvalidArgumentException("Invalid or unsafe module file path: '{$rawPath}'.");
        }

        return '/' . ltrim($trimmed, '/');
    }

    protected function isValidModuleId(string $id): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]{1,48}$/', $id) === 1;
    }

    protected function modulesDir(): string
    {
        return storage_path('app/pelimcp/modules');
    }

    protected function modulePath(string $id): string
    {
        return $this->modulesDir() . '/' . $id . '.json';
    }
}
