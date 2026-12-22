<?php

namespace Tests\Feature;

use App\Enums\CrawlRunStatus;
use App\Models\CrawlRun;
use App\Models\FacebookGroup;
use App\Services\Crawler\AutoCrawl;
use App\Services\Crawler\CrawlerResult;
use App\Services\Crawler\FacebookCrawler;
use App\Services\Crawler\GroupCrawlService;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class AutoCrawlTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->travelTo('2026-12-22 03:00:00'); // 10:00 in Vietnam
    }

    private function enable(array $extra = []): void
    {
        Settings::put(['auto_crawl' => true, 'auto_crawl_minutes' => 10] + $extra);
    }

    private function pastRun(FacebookGroup $group, int $minutesAgo, int $found, int $created): void
    {
        CrawlRun::factory()->for($group, 'group')->succeeded()->create(['posts_found' => $found, 'posts_created' => $created, 'created_at' => now()->subMinutes($minutesAgo)]);
    }

    private function tick(): int
    {
        return app(AutoCrawl::class)->tick();
    }

    public function test_off_by_default(): void
    {
        FacebookGroup::factory()->create();
        $this->assertSame(0, $this->tick());
    }

    public function test_groups_are_spread_over_the_interval_oldest_first(): void
    {
        $this->enable(['auto_crawl_posts' => 25]);
        [$a, $b, $c] = FacebookGroup::factory()->count(3)->create();
        FacebookGroup::factory()->inactive()->create();
        $this->pastRun($a, 5, 20, 5);
        $this->pastRun($b, 40, 20, 5);
        $this->pastRun($c, 60, 20, 5);

        $this->assertSame(1, $this->tick());
        $this->assertSame($c->id, CrawlRun::where('status', CrawlRunStatus::Pending)->sole()->facebook_group_id);
        $this->assertSame(25, CrawlRun::where('status', CrawlRunStatus::Pending)->sole()->max_posts);
        $this->assertSame(1, $this->tick());
        $this->assertSame(0, $this->tick(), 'group A was crawled 5 minutes ago');
    }

    public function test_busy_groups_come_round_sooner_and_quiet_ones_later(): void
    {
        $this->enable();
        $busy = FacebookGroup::factory()->create();
        $this->pastRun($busy, 20, 20, 19);
        $this->pastRun($busy, 6, 20, 18);
        $quiet = FacebookGroup::factory()->create();
        foreach ([50, 30, 15] as $ago) {
            $this->pastRun($quiet, $ago, 20, 0);
        }

        $this->tick();
        $this->tick();
        $this->assertSame([$busy->id], CrawlRun::where('status', CrawlRunStatus::Pending)->pluck('facebook_group_id')->all());
    }

    public function test_quiet_hours_may_wrap_around_midnight(): void
    {
        FacebookGroup::factory()->create();
        $this->enable(['quiet_from' => 22, 'quiet_to' => 6]);
        $this->travelTo('2026-12-22 16:30:00'); // 23:30 in Vietnam
        $this->assertSame(0, $this->tick());
        $this->travelTo('2026-12-22 23:30:00'); // 06:30 in Vietnam
        $this->assertSame(1, $this->tick());
    }

    public function test_does_not_pile_up_when_the_queue_is_behind(): void
    {
        $this->enable();
        CrawlRun::factory()->count(3)->create(['status' => CrawlRunStatus::Pending, 'created_at' => now()]);
        FacebookGroup::factory()->create();
        $this->assertSame(0, $this->tick());
    }

    public function test_a_facebook_block_stops_it_until_switched_on_again(): void
    {
        $this->enable();
        $crawler = $this->createStub(FacebookCrawler::class);
        $crawler->method('crawl')->willReturnOnConsecutiveCalls(CrawlerResult::failed('TIMEOUT', 'chậm'), CrawlerResult::failed('CHECKPOINT', 'xác minh'));
        $this->app->instance(FacebookCrawler::class, $crawler);
        $group = FacebookGroup::factory()->create();

        app(GroupCrawlService::class)->crawl($group);
        $this->assertTrue(AutoCrawl::enabled(), 'a timeout is not a block');
        app(GroupCrawlService::class)->crawl($group);
        $this->assertFalse(AutoCrawl::enabled());
        $this->get('/posts')->assertSee('Tự động crawl đã dừng');

        $this->put('/settings/auto-crawl', ['auto_crawl' => '1', 'auto_crawl_minutes' => 15, 'auto_crawl_posts' => 30, 'quiet_from' => 0, 'quiet_to' => 6])->assertSessionHasNoErrors();
        $this->assertTrue(AutoCrawl::enabled());
        $this->get('/posts')->assertDontSee('Tự động crawl đã dừng');
    }

    public function test_interval_has_a_floor(): void
    {
        $this->put('/settings/auto-crawl', ['auto_crawl' => '1', 'auto_crawl_minutes' => 1, 'auto_crawl_posts' => 30, 'quiet_from' => 0, 'quiet_to' => 6])
            ->assertSessionHasErrors('auto_crawl_minutes');
        $this->assertFalse(AutoCrawl::enabled());
    }
}
