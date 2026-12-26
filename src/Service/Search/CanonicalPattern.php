<?php

namespace App\Service\Search;

final class CanonicalPattern
{
    public static function fromString(string $word): string
    {
        $chars = preg_split('//u', $word, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return self::fromChars($chars);
    }

    /**
     * @param array<int, string> $chars
     */
    public static function fromChars(array $chars): string
    {
        $map = [];
        $nextId = 0;
        $pattern = [];

        foreach ($chars as $char) {
            if (!isset($map[$char])) {
                $map[$char] = $nextId++;
            }

            $pattern[] = $map[$char];
        }

        return implode(',', $pattern);
    }

    /**
     * A canonical pattern written as "0,1,2,2,3" or, with at most ten distinct symbols, as the
     * compact "01223" (one digit per position). Null when the text is neither, or is not
     * canonical.
     *
     * @return list<int>|null
     */
    public static function parse(string $pattern): ?array
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return null;
        }

        $parts = str_contains($pattern, ',') ? explode(',', $pattern) : str_split($pattern);
        $values = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '' || !ctype_digit($part)) {
                return null;
            }
            $values[] = (int) $part;
        }

        return self::isCanonical($values) ? $values : null;
    }

    /**
     * Whether $values is a canonical pattern: non-empty, starting at 0, each value at most one
     * more than the largest before it (a restricted growth string).
     *
     * @param list<int> $values
     */
    public static function isCanonical(array $values): bool
    {
        $next = 0;
        foreach ($values as $value) {
            if ($value > $next) {
                return false;
            }
            if ($value === $next) {
                $next++;
            }
        }

        return $values !== [];
    }

    /**
     * The stored form of a pattern ("0,1,2,2,3"), as fromChars() writes it.
     *
     * @param list<int> $values
     */
    public static function format(array $values): string
    {
        return implode(',', $values);
    }
}
