<?php

namespace App\Services\Alerts;

use App\Models\BlockedAuthor;
use App\Models\FacebookPost;
use App\Models\Watch;
use App\Support\PostAnalyzer;
use App\Support\PostText;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Links posts to the watches they match, and announces the fresh ones. */
class WatchMatcher
{
    /** Older posts are listed under the watch but not announced: the item is probably gone. */
    public const ALERT_MAX_AGE_HOURS = 6;

    public const MAX_MESSAGES = 5;

    /** How far back a new watch looks. */
    public const BACKFILL_DAYS = 7;

    public function __construct(private readonly Telegram $telegram) {}

    /** @param Collection<int, FacebookPost> $posts newly stored posts */
    public function announce(Collection $posts): void
    {
        $watches = Watch::where('is_active', true)->get();
        if ($watches->isEmpty() || $posts->isEmpty()) {
            return;
        }

        $matched = $this->link($watches, $posts);
        if (! $this->telegram->configured()) {
            return;
        }

        $fresh = $matched->filter(fn (array $match) => $match['post']->listed_at >= now()->subHours(self::ALERT_MAX_AGE_HOURS)
            && ! $match['post']->hasRecentCopy())->sortByDesc(fn (array $match) => $match['post']->listed_at)->values();

        foreach ($fresh->take(self::MAX_MESSAGES) as $match) {
            $post = $match['post'];
            $this->telegram->send($this->message($post, $match['names']), $post->image_urls[0] ?? null, $post->post_url);
        }
        if ($fresh->count() > self::MAX_MESSAGES) {
            $this->telegram->send('… và '.($fresh->count() - self::MAX_MESSAGES).' tin khác khớp với danh sách săn đồ. Mở tool để xem.');
        }
    }

    /** Fills a new or edited watch with recent posts, without announcing them. */
    public function rebuild(Watch $watch): int
    {
        $watch->posts()->detach();
        if (! $watch->is_active) {
            return 0;
        }

        $count = 0;
        FacebookPost::where('listed_at', '>=', now()->subDays(self::BACKFILL_DAYS))
            ->chunkById(500, function ($posts) use ($watch, &$count) {
                $count += $this->link(collect([$watch]), $posts)->count();
            });

        return $count;
    }

    /**
     * @param  Collection<int, Watch>  $watches
     * @param  Collection<int, FacebookPost>  $posts
     * @return Collection<int, array{post: FacebookPost, names: list<string>}>
     */
    private function link(Collection $watches, Collection $posts): Collection
    {
        $blocked = BlockedAuthor::pluck('name')->all();
        $matched = collect();
        foreach ($posts as $post) {
            if (in_array($post->author_name, $blocked, true)) {
                continue;
            }
            $hits = $watches->filter(fn (Watch $watch) => $watch->matches($post));
            foreach ($hits as $watch) {
                $watch->posts()->syncWithoutDetaching([$post->id => ['created_at' => now()]]);
            }
            if ($hits->isNotEmpty()) {
                $matched->push(['post' => $post, 'names' => $hits->pluck('name')->all()]);
            }
        }

        return $matched;
    }

    /** @param list<string> $names */
    private function message(FacebookPost $post, array $names): string
    {
        $facts = array_filter([
            $post->priceLabel() ? '💰 '.$post->priceLabel() : null,
            $post->area ? '📍 '.PostAnalyzer::AREAS[$post->area] : null,
            $post->is_shop ? '🏪 Có vẻ là shop' : null,
            ($phone = PostText::phone($post->content)) ? '📞 '.$phone : null,
        ]);

        return '🔔 <b>'.e(implode(', ', $names)).'</b>'
            .($facts ? "\n".e(implode('  ', $facts)) : '')
            ."\n\n".e(Str::limit((string) $post->content, 500))
            ."\n\n<i>".e(($post->author_name ?? 'Không rõ').' · '.($post->group?->name ?? '')).'</i>';
    }
}
