<?php

namespace Tests\Unit;

use App\Support\ContentFingerprint;
use PHPUnit\Framework\TestCase;

class ContentFingerprintTest extends TestCase
{
    public function test_ignores_case_punctuation_emoji_and_spacing(): void
    {
        $key = ContentFingerprint::of('Pass địu 290k, có ship COD!!');

        $this->assertSame('pass địu 290k có ship cod', $key);
        $this->assertSame($key, ContentFingerprint::of("  pass   ĐỊU 290k 😀 có ship\ncod "));
        $this->assertNotSame($key, ContentFingerprint::of('Pass địu 300k có ship cod'));
    }

    public function test_keeps_vietnamese_accents_and_composes_decomposed_text(): void
    {
        $this->assertNotSame(ContentFingerprint::of('bán xe'), ContentFingerprint::of('ban xe'));
        // "bán" typed as b + a + combining acute must equal the precomposed form.
        $this->assertSame(ContentFingerprint::of("b\u{0061}\u{0301}n xe"), ContentFingerprint::of('bán xe'));
    }

    public function test_no_text_has_no_fingerprint_or_hash(): void
    {
        foreach ([null, '', "  \n", '😀 !!!'] as $text) {
            $this->assertNull(ContentFingerprint::of($text));
            $this->assertNull(ContentFingerprint::hash($text));
        }
        $this->assertSame(64, strlen(ContentFingerprint::hash('xe đẩy')));
    }
}
