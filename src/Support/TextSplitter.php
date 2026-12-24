<?php

namespace Speso\Ussd\Support;

class TextSplitter
{
    /**
     * Counts characters, not bytes. A line that fits in one part is never cut, longer lines break at a space.
     *
     * @return string[]
     */
    public static function split(string $text, int $width): array
    {
        $width = max(1, $width);
        $rest = trim($text);
        $parts = [];

        while (mb_strlen($rest) > $width) {
            $part = static::wholeLines($rest, $width) ?? static::wholeWords($rest, $width);

            $parts[] = $part;
            $rest = ltrim(mb_substr($rest, mb_strlen($part)));
        }

        if ('' !== $rest || [] === $parts) {
            $parts[] = $rest;
        }

        return $parts;
    }

    /** Null when the next line is too long for any part, so it has to be cut anyway. */
    private static function wholeLines(string $text, int $width): ?string
    {
        $lineEnd = mb_strrpos(mb_substr($text, 0, $width + 1), "\n");

        if (false === $lineEnd) {
            return null;
        }

        $nextLine = explode("\n", mb_substr($text, $lineEnd + 1), 2)[0];

        if (mb_strlen(trim($nextLine)) > $width) {
            return null;
        }

        return rtrim(mb_substr($text, 0, $lineEnd));
    }

    private static function wholeWords(string $text, int $width): string
    {
        return preg_match('/^(.*\S)\s/us', mb_substr($text, 0, $width + 1), $matches)
            ? $matches[1]
            : mb_substr($text, 0, $width);
    }
}
