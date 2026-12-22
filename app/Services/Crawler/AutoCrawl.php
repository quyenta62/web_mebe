<?php

namespace App\Services\Crawler;

use App\Enums\CrawlRunStatus;
use App\Models\CrawlRun;
use App\Models\FacebookGroup;
use App\Services\Alerts\Telegram;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Decides every minute which groups to crawl. Groups are spread over the interval instead of
 * being crawled in one burst; busy groups come round twice as often, quiet ones half as often.
 */
class AutoCrawl
{
    /** Errors that mean Facebook has stopped the account: carrying on could get it locked. */
    public const BLOCKING_ERRORS = ['LOGIN_REQUIRED', 'CHECKPOINT'];

    public function __construct(private readonly CrawlDispatcher $dispatcher, private readonly Telegram $telegram) {}

    /** @return int number of groups queued */
    public function tick(): int
    {
        if (! self::enabled() || self::isQuietHour()) {
            return 0;
        }
        // The queue is behind (one browser at a time): adding more would only make it later.
        if (CrawlRun::where('status', CrawlRunStatus::Pending)->where('created_at', '>', now()->subHour())->count() >= 3) {
            return 0;
        }

        $groups = FacebookGroup::active()->get();
        $minutes = max(1, Settings::int('auto_crawl_minutes'));
        $perTick = max(1, (int) ceil($groups->count() * 2 / $minutes));
        $queued = 0;

        $groups->map(function (FacebookGroup $group) use ($minutes) {
            $runs = $group->crawlRuns()->latest('id')->limit(3)->get();
            $last = $runs->first()?->created_at;

            return ['group' => $group, 'last' => $last?->getTimestamp() ?? 0,
                'due' => $last === null || $last <= now()->subSeconds((int) ($minutes * 60 * $this->pace($runs)) - 5)];
        })->where('due', true)->sortBy('last')->take($perTick)
            ->each(function (array $item) use (&$queued) {
                $queued += $this->dispatcher->queue($item['group'], Settings::int('auto_crawl_posts')) === null ? 0 : 1;
            });

        return $queued;
    }

    public static function enabled(): bool
    {
        return Settings::get('auto_crawl') === '1';
    }

    /** Hours are in the display timezone; 22 -> 6 wraps over midnight, equal hours mean never quiet. */
    public static function isQuietHour(): bool
    {
        $hour = now(config('monitor.display_timezone'))->hour;
        [$from, $to] = [Settings::int('quiet_from'), Settings::int('quiet_to')];

        return $from <= $to ? $hour >= $from && $hour < $to : $hour >= $from || $hour < $to;
    }

    /** Turns automatic crawling off after a login wall or checkpoint and tells the user. */
    public function pauseAfter(string $error): void
    {
        if (! self::enabled() || ! in_array(strtok($error, ':'), self::BLOCKING_ERRORS, true)) {
            return;
        }
        Settings::put(['auto_crawl' => false, 'paused_reason' => mb_substr($error, 0, 500)]);
        $this->telegram->send("⚠️ <b>Đã tạm dừng tự động crawl</b>\n".e(mb_substr($error, 0, 300)));
    }

    /** Multiplier for the interval, from the share of new posts in the latest crawls. */
    private function pace(Collection $runs): float
    {
        $done = $runs->where('status', CrawlRunStatus::Success)->where('posts_found', '>', 0)->values();
        $share = fn (CrawlRun $run) => $run->posts_created / $run->posts_found;
        $recent = $done->take(2);
        if ($recent->count() === 2 && $recent->every(fn ($run) => $run->created_at > now()->subHours(2) && $share($run) >= .7)) {
            return .5;
        }

        return $done->count() === 3 && $done->every(fn ($run) => $share($run) <= .1) ? 2 : 1;
    }
}
