<?php

namespace Tests\Feature;

use App\Models\BlockedAuthor;
use App\Models\FacebookGroup;
use App\Models\FacebookPost;
use App\Models\Watch;
use App\Services\Crawler\CrawlerResult;
use App\Services\Crawler\FacebookCrawler;
use App\Services\Crawler\GroupCrawlService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/** "Săn đồ": watches, their matches and the alerts sent for new posts. */
class WatchTest extends TestCase
{
    use RefreshDatabase;

    private FacebookGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->group = FacebookGroup::factory()->create(['name' => 'Hội thanh lý']);
    }

    /** @param array<string, string> $posts content => ISO time */
    private function crawl(array $posts, ?FacebookGroup $group = null): void
    {
        $group ??= $this->group;
        $rows = [];
        foreach ($posts as $content => $time) {
            $id = (string) random_int(1_000_000, 999_999_999);
            $rows[] = ['post_id' => $group->facebook_group_id.'_'.$id, 'group_id' => $group->facebook_group_id, 'author_name' => 'Lan', 'content' => $content,
                'post_url' => "https://www.facebook.com/groups/{$group->facebook_group_id}/posts/{$id}/", 'posted_at' => $time, 'image_urls' => ['https://scontent.x.fbcdn.net/a.jpg']];
        }
        $crawler = $this->createStub(FacebookCrawler::class);
        $crawler->method('crawl')->willReturn(CrawlerResult::succeeded($rows));
        $this->app->instance(FacebookCrawler::class, $crawler);
        app(GroupCrawlService::class)->crawl($group);
    }

    private function connectTelegram(): void
    {
        Settings::put(['telegram_token' => '123456:SECRET-TOKEN', 'telegram_chat_id' => '42']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);
    }

    public function test_matching_rules(): void
    {
        $post = fn (string $content) => FacebookPost::factory()->for($this->group, 'group')->create(['content' => $content]);
        $watch = Watch::factory()->make(['keywords' => 'xe combi, aprica', 'exclude_keywords' => 'phụ kiện', 'price_max' => 1_500_000, 'area' => 'hcm', 'hide_shops' => true]);

        $this->assertTrue($watch->matches($post('Pass xe đẩy Combi 1tr2 HCM')));
        $this->assertTrue($watch->matches($post('Pass Aprica')), 'no price and no place: still worth a look');
        $this->assertFalse($watch->matches($post('Pass xe Combi 2tr HCM')), 'too expensive');
        $this->assertFalse($watch->matches($post('Pass xe Combi 1tr Hà Nội')), 'elsewhere');
        $this->assertFalse($watch->matches($post('Có mom nào pass xe Combi không ạ')), 'another buyer');
        $this->assertFalse($watch->matches($post('Pass phụ kiện xe Combi 100k')), 'excluded word');
        $this->assertFalse($watch->matches($post('Xe Combi hàng mới về, sỉ lẻ toàn quốc')), 'shop');
        $this->assertFalse($watch->matches($post('Pass nôi 300k')));
    }

    public function test_new_watch_is_filled_with_recent_posts_and_listed(): void
    {
        FacebookPost::factory()->for($this->group, 'group')->create(['content' => 'Pass xe đẩy 500k', 'posted_at' => now()->subDay()]);
        FacebookPost::factory()->for($this->group, 'group')->create(['content' => 'Pass xe đẩy cũ', 'posted_at' => now()->subDays(20)]);

        $this->post('/watches', ['name' => 'Xe', 'keywords' => 'xe đẩy', 'price_max' => '900', 'is_active' => '1'])->assertRedirect('/watches');

        $watch = Watch::sole();
        $this->assertSame(900_000, $watch->price_max);
        $this->assertSame(['Pass xe đẩy 500k'], $watch->posts->pluck('content')->all());
        $this->assertSame(['Pass xe đẩy 500k'], $this->get('/posts?tab=san')->viewData('posts')->pluck('content')->all());
        $this->get('/watches')->assertOk()->assertSee('1 tin');

        $this->put("/watches/{$watch->id}", ['name' => 'Nôi', 'keywords' => 'nôi', 'is_active' => '1']);
        $this->assertCount(0, $watch->fresh()->posts);
        $this->delete("/watches/{$watch->id}");
        $this->assertSame(2, FacebookPost::count(), 'posts stay');
    }

    public function test_keywords_are_required(): void
    {
        $this->post('/watches', ['name' => 'Xe', 'keywords' => ' , '])->assertSessionHasErrors('keywords');
        $this->assertSame(0, Watch::count());
    }

    public function test_crawl_alerts_only_fresh_matching_posts(): void
    {
        $this->connectTelegram();
        Watch::factory()->create(['name' => 'Xe <đẩy>', 'keywords' => 'xe đẩy']);

        $this->crawl([
            'Pass xe đẩy 300k <b>mới</b> HCM 0939886836' => now()->subMinutes(3)->toIso8601String(),
            'Pass xe đẩy từ hôm qua' => now()->subDay()->toIso8601String(),
            'Pass nôi' => now()->toIso8601String(),
        ]);

        Http::assertSentCount(1);
        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/sendPhoto') && $request['chat_id'] === '42'
                && str_contains($request['caption'], '💰 300k') && str_contains($request['caption'], '📍 TP.HCM') && str_contains($request['caption'], '0939886836')
                && str_contains($request['caption'], '&lt;b&gt;') && str_contains(json_decode($request['reply_markup'], true)['inline_keyboard'][0][0]['url'], '/posts/');
        });
        $this->assertSame(2, Watch::sole()->posts()->count(), 'the older one is listed without an alert');
    }

    public function test_the_same_text_in_another_group_is_announced_once(): void
    {
        $this->connectTelegram();
        Watch::factory()->create();
        $post = ['Pass xe đẩy 300k' => now()->toIso8601String()];

        $this->crawl($post);
        $this->crawl($post, FacebookGroup::factory()->create());

        Http::assertSentCount(1);
    }

    public function test_many_matches_are_summarised_and_blocked_sellers_skipped(): void
    {
        $this->connectTelegram();
        Watch::factory()->create();
        $posts = [];
        for ($i = 1; $i <= 8; $i++) {
            $posts["Pass xe đẩy số {$i}"] = now()->toIso8601String();
        }
        $this->crawl($posts);
        Http::assertSentCount(6); // 5 posts + "3 more"
        Http::assertSent(fn ($request) => str_contains($request['text'] ?? '', 'và 3 tin khác'));

        BlockedAuthor::create(['name' => 'Lan']);
        $this->crawl(['Pass xe đẩy của Lan' => now()->toIso8601String()]);
        Http::assertSentCount(6);
    }

    public function test_telegram_trouble_never_fails_the_crawl_or_leaks_the_token(): void
    {
        Settings::put(['telegram_token' => '123456:SECRET-TOKEN', 'telegram_chat_id' => '42']);
        Http::fake(fn () => throw new ConnectionException('cURL error for https://api.telegram.org/bot123456:SECRET-TOKEN/sendPhoto'));
        Log::spy();
        Watch::factory()->create();

        $this->crawl(['Pass xe đẩy' => now()->toIso8601String()]);

        $this->assertDatabaseHas('crawl_runs', ['status' => 'success', 'posts_created' => 1]);
        Log::shouldNotHaveReceived('error');
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context = []) => ! str_contains($message.json_encode($context), 'SECRET'));
    }

    public function test_telegram_setup_finds_the_chat_and_keeps_the_token_secret(): void
    {
        $token = '123456789:'.str_repeat('A', 35);
        Http::fake([
            '*/getUpdates' => Http::response(['ok' => true, 'result' => [['message' => ['chat' => ['id' => 77]]]]]),
            '*/sendMessage' => Http::response(['ok' => true, 'result' => []]),
        ]);

        $this->put('/settings/telegram', ['telegram_token' => 'sai'])->assertSessionHasErrors();
        $this->put('/settings/telegram', ['telegram_token' => $token])->assertSessionHas('status');

        $this->assertSame('77', Settings::get('telegram_chat_id'));
        $this->assertSame($token, Settings::get('telegram_token'));
        $this->assertStringNotContainsString($token, (string) DB::table('settings')->where('name', 'telegram_token')->value('value'), 'encrypted at rest');
        $this->get('/settings')->assertOk()->assertSee('đã kết nối')->assertDontSee($token);

        $this->delete('/settings/telegram');
        $this->assertNull(Settings::get('telegram_token'));
    }
}
