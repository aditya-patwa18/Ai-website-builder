<?php

namespace App\Services\AI;

class CodeValidator
{
    private const VOID_ELEMENTS = [
        'area', 'base', 'br', 'col', 'embed', 'hr', 'img',
        'input', 'link', 'meta', 'param', 'source', 'track', 'wbr',
    ];

    public static function validateAndFixCode(string $code, string $filePath, array $context = []): array
    {
        $warnings = [];
        $isCSS = str_ends_with($filePath, '.css');
        $isJS = str_ends_with($filePath, '.js') || str_ends_with($filePath, '.jsx');

        if (preg_match('/^```(?:jsx?|javascript|css|html|tsx?|react)?\s*\n([\s\S]*?)\n```\s*$/', $code, $m)) {
            $code = $m[1];
            $warnings[] = "{$filePath}: Stripped markdown code fences";
        }
        $code = preg_replace('/^```(?:jsx?|javascript|css|html|tsx?|react)?\s*\n/', '', $code) ?? $code;
        $code = preg_replace('/\n```\s*$/', '', $code) ?? $code;

        if ($isCSS) {
            return ['code' => trim($code) . "\n", 'warnings' => $warnings];
        }

        if (! $isJS) {
            return ['code' => $code, 'warnings' => $warnings];
        }

        if (preg_match('/(<[a-zA-Z][^>]*?)\bclass=/', $code)) {
            $code = preg_replace('/(<[a-zA-Z][^>]*?)\bclass=/', '$1className=', $code) ?? $code;
            $warnings[] = "{$filePath}: Fixed 'class=' -> 'className='";
        }

        if (preg_match('/(<label[^>]*?)\bfor=/i', $code)) {
            $code = preg_replace('/(<label[^>]*?)\bfor=/i', '$1htmlFor=', $code) ?? $code;
            $warnings[] = "{$filePath}: Fixed 'for=' -> 'htmlFor='";
        }

        foreach (self::VOID_ELEMENTS as $tag) {
            $pattern = '/<' . $tag . '(\s[^>]*?)?(?<!\/)>/i';
            if (preg_match($pattern, $code)) {
                $code = preg_replace_callback($pattern, function ($matches) use ($tag) {
                    $attrs = $matches[1] ?? '';
                    return "<{$tag}{$attrs} />";
                }, $code) ?? $code;
                $warnings[] = "{$filePath}: Self-closed <{$tag}> elements";
            }
        }

        $defaultExportCount = preg_match_all('/export\s+default\s+/', $code);
        if ($defaultExportCount === 0) {
            $componentName = null;
            if (preg_match('/^function\s+([A-Z]\w*)\s*\(/m', $code, $m)) {
                $componentName = $m[1];
            } elseif (preg_match('/^const\s+([A-Z]\w*)\s*=\s*(?:\(|function)/m', $code, $m)) {
                $componentName = $m[1];
            }

            if ($componentName) {
                $namedPattern = '/export\s+(function|const)\s+' . preg_quote($componentName, '/') . '\b/';
                if (preg_match($namedPattern, $code)) {
                    $code = preg_replace($namedPattern, "export default $1 {$componentName}", $code, 1) ?? $code;
                } else {
                    $code = rtrim($code) . "\n\nexport default {$componentName};\n";
                }
                $warnings[] = "{$filePath}: Added missing default export for '{$componentName}'";
            }
        }

        if (preg_match('/<!--[\s\S]*?-->/', $code)) {
            $code = preg_replace('/<!--[\s\S]*?-->/', '', $code) ?? $code;
            $warnings[] = "{$filePath}: Removed HTML comments (invalid in JSX)";
        }

        if (preg_match('/:\s*React\.FC(?:<[^>]*>)?\s*=/', $code)) {
            $code = preg_replace('/:\s*React\.FC(?:<[^>]*>)?\s*=/', ' =', $code) ?? $code;
            $warnings[] = "{$filePath}: Removed TypeScript React.FC annotation";
        }
        $tsParamPattern = '/(\([^)]*?)\s*:\s*(?:string|number|boolean|any|object|void)\s*([,)])/';
        if (preg_match($tsParamPattern, $code)) {
            $code = preg_replace($tsParamPattern, '$1$2', $code) ?? $code;
            $warnings[] = "{$filePath}: Removed TypeScript type annotation";
        }

        if (preg_match('/<[A-Za-z]/', $code) && ! preg_match('/import\s+React\b/', $code)) {
            $code = "import React from 'react';\n" . $code;
            $warnings[] = "{$filePath}: Added missing React import";
        }

        if (! empty($context['allPlannedFiles'])) {
            $fixed = self::fixImportPaths($code, $filePath, $context['allPlannedFiles']);
            $code = $fixed['code'];
            $warnings = array_merge($warnings, $fixed['warnings']);
        }

        return ['code' => trim($code) . "\n", 'warnings' => $warnings];
    }

    public static function validateRevisionContent(string $content, string $filePath, string $op): array
    {
        if ($op === 'delete') {
            return ['content' => $content, 'warnings' => []];
        }

        if ($op === 'create') {
            $res = self::validateAndFixCode($content, $filePath);
            return ['content' => $res['code'], 'warnings' => $res['warnings']];
        }

        $warnings = [];

        if (preg_match('/(<[a-zA-Z][^>]*?)\bclass=/', $content)) {
            $content = preg_replace('/(<[a-zA-Z][^>]*?)\bclass=/', '$1className=', $content) ?? $content;
            $warnings[] = "{$filePath}: Fixed 'class=' -> 'className=' in replacement";
        }

        if (preg_match('/(<label[^>]*?)\bfor=/i', $content)) {
            $content = preg_replace('/(<label[^>]*?)\bfor=/i', '$1htmlFor=', $content) ?? $content;
            $warnings[] = "{$filePath}: Fixed 'for=' -> 'htmlFor=' in replacement";
        }

        foreach (self::VOID_ELEMENTS as $tag) {
            $pattern = '/<' . $tag . '(\s[^>]*?)?(?<!\/)>/i';
            if (preg_match($pattern, $content)) {
                $content = preg_replace_callback($pattern, function ($matches) use ($tag) {
                    $attrs = $matches[1] ?? '';
                    return "<{$tag}{$attrs} />";
                }, $content) ?? $content;
                $warnings[] = "{$filePath}: Self-closed <{$tag}> in replacement";
            }
        }

        return ['content' => $content, 'warnings' => $warnings];
    }

    private static function getDir(string $path): string
    {
        $parts = explode('/', $path);
        array_pop($parts);
        $dir = implode('/', $parts);
        return $dir !== '' ? $dir : '/';
    }

    private static function resolvePath(string $baseDir, string $relativePath): string
    {
        $baseParts = array_values(array_filter(explode('/', $baseDir), fn ($p) => $p !== ''));
        $relParts = array_values(array_filter(explode('/', $relativePath), fn ($p) => $p !== ''));

        foreach ($relParts as $part) {
            if ($part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($baseParts);
            } else {
                $baseParts[] = $part;
            }
        }

        return '/' . implode('/', $baseParts);
    }

    private static function getRelativePath(string $fromDir, string $toPath): string
    {
        $fromParts = array_values(array_filter(explode('/', $fromDir), fn ($p) => $p !== ''));
        $toParts = array_values(array_filter(explode('/', $toPath), fn ($p) => $p !== ''));

        $commonLength = 0;
        while (
            $commonLength < count($fromParts) &&
            $commonLength < count($toParts) &&
            $fromParts[$commonLength] === $toParts[$commonLength]
        ) {
            $commonLength++;
        }

        $upCount = count($fromParts) - $commonLength;
        $remainingTo = array_slice($toParts, $commonLength);

        $relParts = [];
        for ($i = 0; $i < $upCount; $i++) {
            $relParts[] = '..';
        }
        if (empty($relParts)) {
            $relParts[] = '.';
        }

        return implode('/', array_merge($relParts, $remainingTo));
    }

    private static function cleanExtension(string $path): string
    {
        return preg_replace('/\.(js|jsx|css|ts|tsx)$/', '', $path) ?? $path;
    }

    private static function fixImportPaths(string $code, string $filePath, array $allPlannedFiles): array
    {
        $warnings = [];
        if (empty($allPlannedFiles)) {
            return ['code' => $code, 'warnings' => $warnings];
        }

        $currentDir = self::getDir($filePath);
        $plannedPaths = array_map(function ($f) {
            $p = is_array($f) ? ($f['path'] ?? '') : '';
            return str_starts_with($p, '/') ? $p : '/' . $p;
        }, $allPlannedFiles);

        $newCode = preg_replace_callback('/(from\s+[\'"]|import\s+[\'"])([^\'"]+)([\'"])/', function ($m) use ($currentDir, $plannedPaths, $filePath, &$warnings) {
            [$full, $prefix, $importTarget, $suffix] = $m;
            if (! str_starts_with($importTarget, '.')) {
                return $full;
            }

            $resolvedTarget = self::resolvePath($currentDir, $importTarget);
            $resolvedClean = self::cleanExtension($resolvedTarget);

            foreach ($plannedPaths as $p) {
                if (self::cleanExtension($p) === $resolvedClean) {
                    return $full;
                }
            }

            $parts = explode('/', $resolvedClean);
            $importFilename = end($parts);
            if (! $importFilename) {
                return $full;
            }

            $foundPlannedPath = null;
            foreach ($plannedPaths as $p) {
                $pClean = self::cleanExtension($p);
                $pParts = explode('/', $pClean);
                if (end($pParts) === $importFilename) {
                    $foundPlannedPath = $p;
                    break;
                }
            }

            if ($foundPlannedPath) {
                $newRelative = self::getRelativePath($currentDir, $foundPlannedPath);
                $finalRelative = str_starts_with($newRelative, '.') ? $newRelative : './' . $newRelative;

                $ext = '';
                if (preg_match('/\.(js|jsx|css|ts|tsx)$/', $importTarget, $extMatch)) {
                    $ext = '.' . $extMatch[1];
                }

                $rewrittenTarget = self::cleanExtension($finalRelative) . $ext;
                if ($rewrittenTarget !== $importTarget) {
                    $warnings[] = "{$filePath}: Corrected import '{$importTarget}' to '{$rewrittenTarget}' (file planned at '{$foundPlannedPath}')";
                    return "{$prefix}{$rewrittenTarget}{$suffix}";
                }
            }

            return $full;
        }, $code) ?? $code;

        return ['code' => $newCode, 'warnings' => $warnings];
    }
}
