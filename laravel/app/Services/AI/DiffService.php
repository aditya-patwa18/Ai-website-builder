<?php

namespace App\Services\AI;

class DiffService
{
    public static function hashContent(string $content): string
    {
        return substr(md5($content), 0, 12);
    }

    public static function applyOperations(array $currentFiles, array $operations): array
    {
        $files = $currentFiles;
        $applied = [];
        $errors = [];

        foreach ($operations as $op) {
            try {
                $opType = $op['op'] ?? '';
                $path = $op['path'] ?? '';

                switch ($opType) {
                    case 'create':
                        $content = $op['content'] ?? null;
                        if (! $content) {
                            $errors[] = "create {$path}: missing content";
                            break;
                        }
                        $files[$path] = [
                            'content' => $content,
                            'hash' => self::hashContent($content),
                        ];
                        $applied[] = "created {$path}";
                        break;

                    case 'update':
                        $existing = $files[$path] ?? null;
                        if (! $existing) {
                            $errors[] = "update {$path}: file not found";
                            break;
                        }
                        $search = $op['search'] ?? null;
                        $replace = $op['replace'] ?? null;
                        if (! $search || $replace === null) {
                            $errors[] = "update {$path}: missing search/replace";
                            break;
                        }

                        $existingContent = is_array($existing) ? ($existing['content'] ?? '') : (string) $existing;
                        $newContent = self::searchReplace($existingContent, $search, $replace);

                        if ($newContent === null) {
                            $errors[] = "update {$path}: search string not found";
                            break;
                        }

                        $files[$path] = [
                            'content' => $newContent,
                            'hash' => self::hashContent($newContent),
                        ];
                        $applied[] = "updated {$path}";
                        break;

                    case 'delete':
                        if (isset($files[$path])) {
                            unset($files[$path]);
                            $applied[] = "deleted {$path}";
                        } else {
                            $errors[] = "delete {$path}: file not found";
                        }
                        break;

                    default:
                        $errors[] = "unknown op: {$opType}";
                }
            } catch (\Throwable $e) {
                $errors[] = ($op['op'] ?? 'op') . ' ' . ($op['path'] ?? '') . ': ' . $e->getMessage();
            }
        }

        return [
            'files' => $files,
            'applied' => $applied,
            'errors' => $errors,
        ];
    }

    private static function searchReplace(string $content, string $search, string $replace): ?string
    {
        $pos = strpos($content, $search);
        if ($pos !== false) {
            return substr_replace($content, $replace, $pos, strlen($search));
        }

        $normalizeWs = function (string $s): string {
            $lines = explode("\n", $s);
            $lines = array_map(fn ($line) => trim(preg_replace('/\s+/', ' ', $line) ?? ''), $lines);
            return trim(implode("\n", $lines));
        };

        $normalizedContent = $normalizeWs($content);
        $normalizedSearch = $normalizeWs($search);

        if ($normalizedSearch !== '' && str_contains($normalizedContent, $normalizedSearch)) {
            $searchLines = explode("\n", $normalizedSearch);
            $contentLines = explode("\n", $content);
            $searchCount = count($searchLines);
            $contentCount = count($contentLines);

            for ($i = 0; $i <= $contentCount - $searchCount; $i++) {
                $match = true;
                for ($j = 0; $j < $searchCount; $j++) {
                    if ($normalizeWs($contentLines[$i + $j]) !== $searchLines[$j]) {
                        $match = false;
                        break;
                    }
                }
                if ($match) {
                    $before = array_slice($contentLines, 0, $i);
                    $after = array_slice($contentLines, $i + $searchCount);
                    return implode("\n", array_merge($before, [$replace], $after));
                }
            }
        }

        return null;
    }
}
