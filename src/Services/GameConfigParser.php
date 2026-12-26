<?php

declare(strict_types=1);

namespace goover\McpServer\Services;

use InvalidArgumentException;

/**
 * Pure-PHP structured config parser & safe single-key updater for game server configs.
 * Supports: properties, ini, json, xml (7D2D serverconfig), palworld-ini.
 */
final class GameConfigParser
{
    public const SUPPORTED_FORMATS = ['properties', 'ini', 'json', 'xml', 'palworld-ini'];

    /**
     * Parse raw config text into a flat key => value map.
     *
     * @return array<string, mixed>
     */
    public static function parse(string $content, string $format): array
    {
        return match ($format) {
            'properties' => self::parseProperties($content),
            'ini' => self::parseIni($content),
            'json' => self::parseJson($content),
            'xml' => self::parseXmlProperties($content),
            'palworld-ini' => self::parsePalworldIni($content),
            default => throw new InvalidArgumentException("Unsupported config format: {$format}"),
        };
    }

    /**
     * Safely update or insert a single key while preserving comments and formatting.
     */
    public static function setKey(string $content, string $format, string $key, string $value): string
    {
        if (preg_match('/[\r\n\0]/', $key) === 1 || preg_match('/[\r\n\0]/', $value) === 1) {
            throw new InvalidArgumentException('Config key and value must not contain newlines or null bytes.');
        }

        return match ($format) {
            'properties' => self::setPropertiesKey($content, $key, $value),
            'ini' => self::setIniKey($content, $key, $value),
            'json' => self::setJsonKey($content, $key, $value),
            'xml' => self::setXmlPropertyKey($content, $key, $value),
            'palworld-ini' => self::setPalworldIniKey($content, $key, $value),
            default => throw new InvalidArgumentException("Unsupported config format: {$format}"),
        };
    }

    /** @return array<string, string> */
    private static function parseProperties(string $content): array
    {
        $result = [];
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#') || str_starts_with($trimmed, '!')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1));
            if ($k !== '') {
                $result[$k] = $v;
            }
        }

        return $result;
    }

    private static function setPropertiesKey(string $content, string $key, string $value): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $found = false;
        $escapedKey = preg_quote($key, '/');

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*' . $escapedKey . '\s*=/', $line) === 1) {
                $lines[$i] = "{$key}={$value}";
                $found = true;

                break;
            }
        }

        if (! $found) {
            $lines[] = "{$key}={$value}";
        }

        return implode("\n", $lines);
    }

    /** @return array<string, string> */
    private static function parseIni(string $content): array
    {
        $result = [];
        $section = '';
        foreach (preg_split('/\r\n|\r|\n/', $content) ?: [] as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, ';') || str_starts_with($trimmed, '#')) {
                continue;
            }
            if (preg_match('/^\[(.+)\]$/', $trimmed, $m) === 1) {
                $section = trim($m[1]);

                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $k = trim(substr($trimmed, 0, $pos));
            $v = trim(substr($trimmed, $pos + 1));
            $fullKey = $section !== '' ? "{$section}.{$k}" : $k;
            $result[$fullKey] = $v;
        }

        return $result;
    }

    private static function setIniKey(string $content, string $key, string $value): string
    {
        $targetSection = '';
        $targetKey = $key;
        if (str_contains($key, '.')) {
            [$targetSection, $targetKey] = explode('.', $key, 2);
        }

        $lines = preg_split('/\r\n|\r|\n/', $content) ?: [];
        $currentSection = '';
        $found = false;
        $escapedKey = preg_quote($targetKey, '/');

        foreach ($lines as $i => $line) {
            $trimmed = trim($line);
            if (preg_match('/^\[(.+)\]$/', $trimmed, $m) === 1) {
                $currentSection = trim($m[1]);

                continue;
            }
            if (($targetSection === '' || $currentSection === $targetSection) && preg_match('/^\s*' . $escapedKey . '\s*=/', $line) === 1) {
                $lines[$i] = "{$targetKey}={$value}";
                $found = true;

                break;
            }
        }

        if (! $found) {
            if ($targetSection !== '') {
                $lines[] = "[{$targetSection}]";
            }
            $lines[] = "{$targetKey}={$value}";
        }

        return implode("\n", $lines);
    }

    /** @return array<string, mixed> */
    private static function parseJson(string $content): array
    {
        $decoded = json_decode($content, true);
        if (! is_array($decoded)) {
            throw new InvalidArgumentException('Config file is not valid JSON.');
        }

        return $decoded;
    }

    private static function setJsonKey(string $content, string $key, string $value): string
    {
        $decoded = self::parseJson($content);

        // Coerce JSON primitives cleanly (true/false/numbers)
        $typedValue = match (true) {
            $value === 'true' => true,
            $value === 'false' => false,
            $value === 'null' => null,
            is_numeric($value) && ! str_contains($value, '.') => (int) $value,
            is_numeric($value) => (float) $value,
            default => $value,
        };

        $decoded[$key] = $typedValue;

        return (json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '{}') . "\n";
    }

    /**
     * Parse 7 Days to Die style <property name="..." value="..."/> XML configs.
     *
     * @return array<string, string>
     */
    private static function parseXmlProperties(string $content): array
    {
        $result = [];
        if (preg_match_all('/<property\s+[^>]*name="([^"]+)"[^>]*value="([^"]*)"[^>]*\/?>/i', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $result[$m[1]] = html_entity_decode($m[2], ENT_QUOTES | ENT_XML1, 'UTF-8');
            }
        }

        return $result;
    }

    private static function setXmlPropertyKey(string $content, string $key, string $value): string
    {
        $escapedKey = preg_quote($key, '/');
        $xmlVal = htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $pattern = '/(<property\s+[^>]*name="' . $escapedKey . '"[^>]*value=")[^"]*(")/i';

        $count = 0;
        $updated = preg_replace($pattern, '${1}' . str_replace(['\\', '$'], ['\\\\', '\\$'], $xmlVal) . '${2}', $content, 1, $count);

        if ($updated === null || $count === 0) {
            throw new InvalidArgumentException("XML property '{$key}' not found in config.");
        }

        return $updated;
    }

    /**
     * Parse Palworld single-line OptionSettings=(Key=Val,Key2="Val2") INI format.
     *
     * @return array<string, string>
     */
    private static function parsePalworldIni(string $content): array
    {
        if (preg_match('/OptionSettings=\((.*)\)/s', $content, $m) !== 1) {
            return [];
        }

        $inner = trim($m[1]);
        $result = [];
        if (preg_match_all('/([A-Za-z0-9_]+)=("([^"]*)"|[^,]+)/', $inner, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $pair) {
                $result[$pair[1]] = isset($pair[3]) && str_starts_with($pair[2], '"') ? $pair[3] : trim($pair[2]);
            }
        }

        return $result;
    }

    private static function setPalworldIniKey(string $content, string $key, string $value): string
    {
        $escapedKey = preg_quote($key, '/');
        $pattern = '/(\b' . $escapedKey . '=)(?:"[^"]*"|[^,)]+)/';
        $count = 0;
        $updated = preg_replace($pattern, '${1}' . str_replace(['\\', '$'], ['\\\\', '\\$'], $value), $content, 1, $count);

        if ($updated === null || $count === 0) {
            throw new InvalidArgumentException("Palworld OptionSettings key '{$key}' not found.");
        }

        return $updated;
    }
}
