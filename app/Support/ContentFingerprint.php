<?php

namespace App\Support;

use Normalizer;

/**
 * "Same text" for posts: case, punctuation, emoji and whitespace differences are ignored,
 * letters (with their Vietnamese diacritics) and digits are kept. Mirrors the crawler's
 * contentFingerprint() so both layers agree on what counts as a repeated post.
 */
class ContentFingerprint
{
    public static function of(?string $text): ?string
    {
        if ($text === null) {
            return null;
        }

        if (class_exists(Normalizer::class)) {
            $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        }

        $key = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtolower($text)));

        return $key === '' ? null : $key;
    }

    /** SHA-256 of the fingerprint, for the indexed `content_hash` column. Null when there is no text. */
    public static function hash(?string $text): ?string
    {
        $key = self::of($text);

        return $key === null ? null : hash('sha256', $key);
    }
}
