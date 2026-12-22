<?php

namespace App\Support;

use Normalizer;

/** Text helpers shared by the post analyzer and the watch matcher. */
class PostText
{
    /**
     * Lower-cased text followed by a copy without the punctuation sellers put inside words to
     * dodge Facebook's filters ("Tha.nh l.í", "m:ua"), so either spelling can be matched.
     */
    public static function searchable(?string $text): string
    {
        $text = (string) $text;
        // Form KC also turns decorative letters into plain ones.
        $text = mb_strtolower(Normalizer::normalize($text, Normalizer::FORM_KC) ?: $text);
        $plain = (string) preg_replace('/(?<=\p{L})[.:*·•_|\'’](?=\p{L})/u', '', $text);

        return $plain === $text ? $text : $text."\n".$plain;
    }

    /** Every word of the phrase occurs as a whole word, in any order: "xe combi" finds "xe đẩy Combi". */
    public static function hasAllWords(string $searchable, string $phrase): bool
    {
        $phrase = mb_strtolower(Normalizer::normalize($phrase, Normalizer::FORM_C) ?: $phrase);
        $words = preg_split('/\s+/u', trim($phrase), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach ($words as $word) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote($word, '/').'(?![\p{L}\p{N}])/u', $searchable) !== 1) {
                return false;
            }
        }

        return $words !== [];
    }

    /** First Vietnamese mobile number in the text, digits only. */
    public static function phone(?string $text): ?string
    {
        return preg_match('/(?<![\d.])0[35789](?:[ .]?\d){8}(?![\d])/', (string) $text, $m) === 1
            ? preg_replace('/\D/', '', $m[0])
            : null;
    }

    /** 1350000 -> "1tr35", 350000 -> "350k". */
    public static function price(int $vnd): string
    {
        if ($vnd < 1_000_000) {
            return rtrim(rtrim(number_format($vnd / 1000, 1, ',', ''), '0'), ',').'k';
        }
        $rest = rtrim(str_pad((string) intdiv($vnd % 1_000_000, 1000), 3, '0', STR_PAD_LEFT), '0');

        return intdiv($vnd, 1_000_000).'tr'.$rest;
    }
}
