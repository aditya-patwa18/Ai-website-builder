<?php

namespace App\Services\AI;

class ContentNormalizer
{
    public static function normalize(?string $content): string
    {
        if ($content === null || $content === '') {
            return '';
        }

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }

        $content = str_replace(["\r\n", "\r"], "\n", $content);

        $realNewlines = substr_count($content, "\n");
        $literalBackslashN = substr_count($content, '\\n');

        if ($literalBackslashN > $realNewlines) {
            $content = str_replace('\\\\n', '%%PRESERVED_ESCAPED_N%%', $content);
            $content = str_replace('\\n', "\n", $content);
            $content = str_replace('%%PRESERVED_ESCAPED_N%%', '\\n', $content);
            $content = str_replace('\\t', "\t", $content);
            $content = str_replace('\\r', '', $content);
            $content = str_replace('\\\\', '\\', $content);
        }

        $content = preg_replace('/(\w+)=\\\\"([^"]*?)\\\\"/', '$1="$2"', $content) ?? $content;

        return $content;
    }
}
