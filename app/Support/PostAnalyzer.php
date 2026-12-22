<?php

namespace App\Support;

/**
 * Reads what a buyer cares about out of a Vietnamese group post: is something for sale, for how
 * much, where, what kind of item, and does it look like a shop. Rules only, no AI: they are fast,
 * free and testable, but they are guesses. After changing them run `php artisan posts:analyze`.
 */
class PostAnalyzer
{
    public const SELL = 'sell';

    public const BUY = 'buy';

    public const OTHER = 'other';

    public const AREAS = ['hcm' => 'TP.HCM', 'hn' => 'Hà Nội', 'dn' => 'Đà Nẵng', 'other' => 'Tỉnh khác'];

    public const CATEGORIES = [
        'xe-day' => 'Xe đẩy',
        'hut-sua' => 'Máy hút sữa',
        'tiet-trung' => 'Tiệt trùng, hâm sữa',
        'binh-sua' => 'Bình sữa, ti',
        'ghe' => 'Ghế ăn, ghế rung',
        'noi-cui' => 'Nôi, cũi, chắn',
        'diu-xe' => 'Địu, xe tập đi',
        'an-dam' => 'Đồ ăn dặm',
        'sua' => 'Sữa',
        'bim' => 'Bỉm, tã',
        'quan-ao' => 'Quần áo, giày',
        'do-choi' => 'Đồ chơi, sách',
        'suc-khoe' => 'Vitamin, sức khoẻ',
    ];

    private const CATEGORY_PATTERNS = [
        'xe-day' => 'xe đẩy|xe nôi|combi|aprica|chilux|baobaohao|gấp gọn|joie|yuumi|stroller',
        'hut-sua' => 'hút sữa|mhs|spectra|medela|kích sữa|phễu|cúp hút|hút rảnh tay|brepump',
        'tiet-trung' => 'tiệt trùng|hâm sữa|rửa bình|pha sữa|đun nước',
        'binh-sua' => 'bình sữa|núm ti|ti giả|ti ngậm|pigeon|comotomo|hegen|bình ti',
        'ghe' => 'ghế ăn|ghế ăn dặm|ghế rung|ghế ngồi|ghế ô tô|ghế dùng|ghế tập|ghế gội',
        'noi-cui' => 'nôi|cũi|thanh chắn|chắn giường|chắn cửa|chắn cầu thang|quây|giường',
        'diu-xe' => 'địu|tập đi|xe chòi|thăng bằng|scooter|xe đạp|xe tròn',
        'an-dam' => '(?<!ghế )ăn dặm|máy xay|nồi nấu|nồi cháo|khay ăn|bát ăn|yếm',
        'sua' => 'lon sữa|hộp sữa|sữa bột|sữa công thức|similac|meiji|aptamil|morinaga|pediasure|enfa|glico|hikid|pass sữa|sữa này',
        'bim' => 'bỉm|tã|merries|moony|huggies|bobby|molfix',
        'quan-ao' => 'quần áo|quần|áo|váy|đầm|body|bodysuit|balabala|tất|giày|dép|đồ sơ sinh|set bộ|đồ bé (?:trai|gái)',
        'do-choi' => 'đồ chơi|lego|xếp hình|đồ bếp|bếp cho bé|sách|thảm chơi|búp bê',
        'suc-khoe' => 'vitamin|men vi sinh|đề kháng|d3k2|d3|canxi|dha|siro|lacto',
    ];

    private const AREA_PATTERNS = [
        'hcm' => 'tp\s?hcm|tp\.\s?hcm|hcm|sài gòn|sgn?|tphcm|quận \d{1,2}|q\.?\s?\d{1,2}|tân bình|tân phú|bình thạnh|gò vấp|phú nhuận|thủ đức|bình tân|bình chánh|hóc môn|củ chi|nhà bè',
        'hn' => 'hà nội|hn|hnoi|hà đông|long biên|cầu giấy|thanh xuân|đống đa|hoàng mai|ba đình|hai bà trưng|từ liêm|gia lâm|đông anh|hoài đức|thanh trì|tây hồ|hoàn kiếm|mỹ đình|times city',
        'dn' => 'đà nẵng|hải châu|liên chiểu|cẩm lệ|ngũ hành sơn',
        'other' => 'hải phòng|bình dương|đồng nai|biên hoà|biên hòa|cần thơ|bắc ninh|bắc giang|hải dương|hưng yên|vĩnh phúc|thái nguyên|quảng ninh|nam định|thái bình|ninh bình|thanh hoá|thanh hóa|nghệ an|hà tĩnh|huế|quảng nam|quảng ngãi|bình định|nha trang|khánh hoà|khánh hòa|đà lạt|lâm đồng|đắk lắk|gia lai|vũng tàu|long an|tiền giang|bến tre|an giang|kiên giang|cà mau|tây ninh|phú thọ',
    ];

    /**
     * Someone asking whether anybody sells something, or saying what they are looking for.
     * "Mình mua dư" is a seller's story, so "mua" only counts after cần/muốn/đang.
     */
    private const WANTED = '/(?<!nào )(?<!nào đang )(?<!nào cần )(?<!ai cần )(?<!ai đang )(?<![\p{L}])(?:(?:cần|đang|muốn|e|em|m|mình|mk)\s(?:cần\s)?(?:tìm|kiếm)(?!\sngười)|(?<!k )(?<!ko )(?<!không )(?:cần|đang|muốn)\smua)(?![\p{L}])'
        .'|(?<![\p{L}])tìm (?:mua|pas+)(?![\p{L}])|(?:^|[\n:])[^\p{L}\n]*tìm(?!\sngười)(?![\p{L}])'
        .'|(?<![\p{L}])(?:mom|mẹ|mn|bác|chị|c|ai|nhà|bạn|mẹ bỉm|mng|bà)(?:\s(?:nào|mình))?(?:\s(?:có|còn|đang|muốn|cần|dư))*\s(?:pas+[dz]?|bán|thanh lý|tl|nhượng)(?![\p{L}])/u';

    /** The author is clearly the one selling, whatever else the text says. */
    private const OWN_SALE = '/^\W*(?:pas+|bán|thanh lý|thanh lí|tl|cần pas+|cần bán|cần thanh lý|góc pas+)(?![\p{L}])'
        .'|(?<![\p{L}])(?:em|e|mình|m|mk|nhà em|nhà mình|chị|tớ|muốn|cần|xin phép)\s(?:đang\s|cần\s|muốn\s|xin\s|có\s|xin phép\s)*(?:pas+z?|thanh lý|thanh lí|tl|bán|nhượng|xả)(?![\p{L}])/u';

    private const SELL_WORDS = '/(?<![\p{L}])(?:pas+|bán|pán|thanh lý|thanh lí|tl|nhượng|xả|sale|săn (?:lẹ|ngay|sale)|freeship|free ship|miễn shipp?|bao ship|ship cod|shipcod|còn dư|dư|new tag|new seal|full ?box|để rẻ|còn mới|like new|mới \d\d ?%|new \d\d ?%|mới về|sẵn hàng|giá (?:em |mình )?(?:ở|kèm|trên|trong)|ib (?:em|e|mình|m)|inbox (?:em|e|mình|m)|inb e|nào (?:lấy|hốt|quan tâm|cần|vợt))(?![\p{L}])/u';

    private const SHOP_WORDS = [
        'sỉ|giá sỉ|xưởng|tuyển ctv|ctv|đại lý', 'hàng về|mới về|về hàng|order|sẵn hàng|đủ size|đủ mẫu|đủ màu|nhiều mẫu',
        'xả kho|dọn kho|thanh lý kho|tổng kho|flash sale|sale sốc|mã giảm giá', 'toàn quốc',
        'kiểm tra (?:hàng )?(?:thoải mái )?trước khi (?:thanh toán|nhận)|kiểm hàng trước', 'shop (?:em|mình|e)|admin hỗ trợ|tư vấn',
        'shopee|lazada|tiktok shop|xuất dư|vừa về|đồng giá|nhanh tay|số lượng có hạn|săn lẹ|chốt đơn',
    ];

    private const PERSONAL_WORDS = [
        'hợp tác|không hợp|k hợp|ko hợp|bé (?:nhà|k|ko|không|lớn|nằm|dùng)', 'đã (?:sử dụng|dùng|sd|qua sử dụng)|dùng (?:được |vài|mấy|\d)|xài',
        '9\d ?%|8\d ?%|còn mới|mới dùng|như mới', 'mua về|mua nhầm|được tặng|chồng tặng|mua dư|dọn nhà',
    ];

    /** @return array{intent: string, price_min: ?int, price_max: ?int, area: ?string, categories: ?list<string>, is_shop: bool} */
    public static function analyze(?string $content): array
    {
        $text = PostText::searchable($content);
        $prices = self::prices($text);
        $categories = array_keys(array_filter(self::CATEGORY_PATTERNS, fn ($pattern) => self::has($text, $pattern)));

        return [
            'intent' => self::intent($text, $prices !== []),
            'price_min' => $prices === [] ? null : min($prices),
            'price_max' => $prices === [] ? null : max($prices),
            'area' => self::area($text),
            'categories' => $categories === [] ? null : $categories,
            'is_shop' => self::isShop($text),
        ];
    }

    private static function intent(string $text, bool $hasPrice): string
    {
        if (preg_match(self::OWN_SALE, $text) === 1) {
            return self::SELL;
        }
        if (preg_match(self::WANTED, $text) === 1) {
            return self::BUY;
        }

        return $hasPrice || preg_match(self::SELL_WORDS, $text) === 1 ? self::SELL : self::OTHER;
    }

    /** Asking prices in VND. Shipping fees, deposits and "bought for" prices are left out. @return list<int> */
    public static function prices(string $text): array
    {
        $pattern = '/(?<![\d.,\p{L}])(?:'
            .'(?<tr>\d{1,3})\s?(?:triệu|trieu|tr|củ)(?:(?<frac>\d{1,3})|(?<half>\s?rưỡi))?'
            .'|(?<dec>\d{1,2}[.,]\d{1,2})\s?(?:triệu|trieu|tr|củ)'
            .'|(?<full>[1-9]\d{0,2}(?:[.,]\d{3}){1,2})(?<fullk>\s?k)?\s?(?:đồng|vnđ|vnd|đ|d)?'
            .'|(?<k>\d{1,4})\s?(?:kk?|ka|cá|cành|nghìn|ngàn)'
            .')(?![\p{L}\d]|[.,]\d)/u';
        preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL);

        $prices = [];
        foreach ($matches as $m) {
            $before = mb_substr(mb_strcut($text, max(0, $m[0][1] - 60), min(60, $m[0][1])), -16);
            if (preg_match('/(?:ship|cọc|phí|giảm|gốc|hãng|mua|trên|tặng)(?: \p{L}{1,6}){0,2}\s*:?\s*$/u', $before) === 1) {
                continue;
            }
            $value = match (true) {
                $m['tr'][0] !== null => (int) $m['tr'][0] * 1_000_000
                    + ($m['frac'][0] !== null ? (int) str_pad($m['frac'][0], 6, '0') : 0)
                    + ($m['half'][0] !== null ? 500_000 : 0),
                $m['dec'][0] !== null => (int) round((float) str_replace(',', '.', $m['dec'][0]) * 1_000_000),
                $m['full'][0] !== null => (int) preg_replace('/\D/', '', $m['full'][0]) * ($m['fullk'][0] !== null ? 1000 : 1),
                default => (int) $m['k'][0] * 1000,
            };
            // Nobody asks 90.100đ: that is a list of sizes ("sz 90,100").
            if ($value % 1000 === 0 && $value >= 5_000 && $value <= 100_000_000) {
                $prices[] = $value;
            }
        }

        // "pass rẻ 300", "giá 250": the "k" is often left out.
        $bare = '/(?<![\p{L}])(?:pas+|giá|để|bán)(?:\s(?:rẻ|nhanh|pas+|chỉ|lại|là|bán|còn))*\s?:?\s?(\d{2,3})(?![\d%\/.,:-]|\p{L}'
            .'|\s(?:k|tr|triệu|củ|cá|cành|nghìn|ngàn|cái|c|chiếc|bộ|b|món|bình|hộp|bịch|gói|set|đôi|thùng|em|con|kg|size|m|cm|ml|g|gr|gram|tháng|tuổi|năm|lon|sp|đồ|loại|xe|máy|quần|áo|mẫu|túi|cuốn|chai)(?![\p{L}]))/u';
        if ($prices === [] && preg_match_all($bare, $text, $matches) > 0) {
            $prices = array_values(array_filter(array_map(fn ($n) => (int) $n * 1000, $matches[1]), fn ($n) => $n >= 20_000));
        }

        return array_values(array_unique($prices));
    }

    /** The place mentioned first wins. */
    private static function area(string $text): ?string
    {
        $found = [];
        foreach (self::AREA_PATTERNS as $area => $pattern) {
            if (preg_match('/(?<![\p{L}\p{N}])(?:'.$pattern.')(?![\p{L}\p{N}])/u', $text, $m, PREG_OFFSET_CAPTURE) === 1) {
                $found[$area] = $m[0][1];
            }
        }
        asort($found);

        return array_key_first($found);
    }

    private static function isShop(string $text): bool
    {
        $count = fn (array $patterns) => count(array_filter($patterns, fn ($pattern) => self::has($text, $pattern)));

        return $count(self::SHOP_WORDS) > $count(self::PERSONAL_WORDS);
    }

    private static function has(string $text, string $pattern): bool
    {
        return preg_match('/(?<![\p{L}\p{N}])(?:'.$pattern.')(?![\p{L}\p{N}])/u', $text) === 1;
    }
}
