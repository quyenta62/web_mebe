<?php

namespace Tests\Unit;

use App\Support\PostAnalyzer;
use App\Support\PostText;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Sentences are real posts from the monitored groups. */
class PostAnalyzerTest extends TestCase
{
    public static function intents(): array
    {
        return [
            ['Mình pass nôi điện z2 1tr bé nằm 5-6lần thôi ạ', 'sell'],
            ['Muốn pass ghế ngồi xe máy ạ', 'sell'],
            ['Tha.nh l.í xe gấp gọn mới full hộp', 'sell'],
            ['balabala size 20 new tag 100% full hộp 250k ạ', 'sell'],
            ['Mua mà con k hợp tác mom nào lấy k m để rẻ 100 ạ', 'sell'],
            ['Mẹ nào đang tìm bếp cho bé gái đừng bỏ lỡ nha, sale 200k', 'sell'],
            ['Mình mua dư hộp 2 núm ti hegen, pass nhanh 100k. Mẹ nào cần ib mình nha.', 'sell'],
            ['Ghế ăn dặm mình mua nhưng bé ko hợp tác, chưa sử dụng. Giá 300k', 'sell'],
            ['Tìm người mua chung cho rẻ áo khoác lông embes 270k', 'sell'],
            ['Cần mua mhs momcozy v2pro mom nào pass k ah', 'buy'],
            ['Tìm máy tiệt trùng dưới 500k ạ', 'buy'],
            ['Có mom nào pass máy rửa bình không ạ?', 'buy'],
            ['E tìm mhs kh dây ở kv Hà Đông HN các mom ơi / Tchinh dưới 500 thoi ạ', 'buy'],
            ['Cần 2 thanh chắn giường 1m6 và 2m có bác nào pass k comment ảnh và giá m nhé', 'buy'],
            ['Sài Gòn - Q9: Tìm pass ghế ăn dặm ạ', 'buy'],
            ['Có ai pass xe đẩy ngồi cho bé không ạ? Gửi hình báo giá luôn ạ', 'buy'],
            ['Nhà chị em đoạt giải mấy ạ', 'other'],
            ['', 'other'],
        ];
    }

    #[DataProvider('intents')]
    public function test_intent(string $text, string $expected): void
    {
        $this->assertSame($expected, PostAnalyzer::analyze($text)['intent'], $text);
    }

    public static function prices(): array
    {
        return [
            ['Pass xe đẩy 300k freeship Hcm ạ', [300_000]],
            ['Giá 2triệu5 ạ', [2_500_000]],
            ['em pass 1tr3, máy cúp trong', [1_300_000]],
            ['tặng kèm lót tl 1.9tr ở hcm', [1_900_000]],
            ['kích sữa 3.800.000, mua ở shop', [3_800_000]],
            ['Giá thanh lý 1.000.000₫, bạn nào cần', [1_000_000]],
            ['2 củ rưỡi, 130 cá', [130_000, 2_500_000]],
            ['Em mua ở store 620k, pass nhanh 500k', [500_000]],
            ['Giá 200k, ship 30k, cọc 50k', [200_000]],
            ['pass rẻ 300 miễn ship', [300_000]],
            ['Pass 2 bộ size 130 cho bé 12kg cao 1m2', []],
            ['Sz 90,100 bé trai ạ', []],
            ['LH 0939886836 hoặc 093.988.6836', []],
        ];
    }

    #[DataProvider('prices')]
    public function test_prices(string $text, array $expected): void
    {
        $prices = PostAnalyzer::prices(PostText::searchable($text));
        sort($prices);
        $this->assertSame($expected, $prices, $text);
    }

    public function test_area_category_and_shop(): void
    {
        $post = PostAnalyzer::analyze('Em pass xe đẩy Combi 400k ở hóc môn hcm, bé không hợp tác');
        $this->assertSame('hcm', $post['area']);
        $this->assertSame(['xe-day'], $post['categories']);
        $this->assertFalse($post['is_shop']);

        $this->assertSame('hn', PostAnalyzer::analyze('Mình ở Hà Đông')['area']);
        $this->assertNull(PostAnalyzer::analyze('Pass nôi')['area']);
        $this->assertTrue(PostAnalyzer::analyze('Hàng mới về đủ size, sỉ lẻ toàn quốc')['is_shop']);
    }

    public function test_price_labels_and_phone(): void
    {
        $this->assertSame(['350k', '1tr', '1tr35', '2tr5', '1tr05'], array_map(PostText::price(...), [350_000, 1_000_000, 1_350_000, 2_500_000, 1_050_000]));
        $this->assertSame('0939886836', PostText::phone('Quan tâm ib/LH 0939 886 836 nhé'));
        $this->assertNull(PostText::phone('mã đơn 12093988683655'));
    }

    public function test_keyword_words_may_be_apart_but_must_be_whole(): void
    {
        $text = PostText::searchable('Tha.nh lý xe đẩy Combi');
        $this->assertTrue(PostText::hasAllWords($text, 'XE combi'));
        $this->assertTrue(PostText::hasAllWords($text, 'thanh lý'));
        $this->assertFalse(PostText::hasAllWords($text, 'comb'));
        $this->assertFalse(PostText::hasAllWords($text, 'xe day'));
    }
}
