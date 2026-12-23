<?php

namespace Speso\Ussd\Support;

class TextSplitter
{
    /**
     * Counts characters, not bytes, and breaks at spaces and new lines where it can.
     *
     * @return string[]
     */
    public static function split(string $text, int $width): array
    {
        $width = max(1, $width);
        $rest = trim($text);
        $parts = [];

        while (mb_strlen($rest) > $width) {
            $head = mb_substr($rest, 0, $width + 1);

            $part = preg_match('/^(.*\S)\s/us', $head, $matches)
                ? $matches[1]
                : mb_substr($rest, 0, $width);

            $parts[] = $part;
            $rest = ltrim(mb_substr($rest, mb_strlen($part)));
        }

        if ('' !== $rest || [] === $parts) {
            $parts[] = $rest;
        }

        return $parts;
    }
}
