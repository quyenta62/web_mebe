<?php

namespace App\Models;

use App\Support\ContentFingerprint;
use App\Support\KeywordParser;
use App\Support\PostAnalyzer;
use App\Support\PostText;
use Carbon\CarbonInterface;
use Database\Factories\FacebookPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class FacebookPost extends Model
{
    /** @use HasFactory<FacebookPostFactory> */
    use HasFactory;

    public const SAVED = 'saved';

    public const HIDDEN = 'hidden';

    public const BOUGHT = 'bought';

    /** Names Facebook shows for people posting anonymously: many different sellers share them. */
    public const ANONYMOUS_AUTHORS = ['Người tham gia ẩn danh', 'Anonymous participant'];

    /** An author with this many different posts in 30 days is treated as a shop. */
    public const BUSY_AUTHOR_POSTS = 8;

    /** The same text posted again after this many days is shown again: the item is still for sale. */
    public const REPEAT_WINDOW_DAYS = 7;

    protected $fillable = [
        'facebook_group_id',
        'facebook_post_id',
        'author_name',
        'content',
        'image_urls',
        'post_url',
        'posted_at',
    ];

    protected static function booted(): void
    {
        // Keeps content_hash in step with content however the post is saved.
        static::saving(function (FacebookPost $post) {
            if ($post->isDirty('content') || ! $post->exists) {
                $post->content_hash = ContentFingerprint::hash($post->content);
                $post->forceFill(PostAnalyzer::analyze($post->content));
            }
            if ($post->isDirty('posted_at') || $post->listed_at === null) {
                $post->listed_at = $post->posted_at ?? $post->listed_at ?? $post->created_at ?? now();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'checked_at' => 'datetime',
            'listed_at' => 'datetime',
            'categories' => 'array',
            'is_shop' => 'boolean',
            'image_urls' => 'array',
        ];
    }

    /**
     * Includes soft-deleted groups so history still shows the group name.
     *
     * @return BelongsTo<FacebookGroup, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(FacebookGroup::class, 'facebook_group_id')->withTrashed();
    }

    /** @return BelongsToMany<Watch, $this> */
    public function watches(): BelongsToMany
    {
        return $this->belongsToMany(Watch::class, 'post_watch');
    }

    /**
     * content LIKE '%k1%' OR content LIKE '%k2%' ..., wrapped in parentheses so the OR
     * never leaks into other filters. Case-insensitivity comes from the column collation.
     *
     * @param  Builder<FacebookPost>  $query
     * @param  list<string>  $keywords
     */
    public function scopeContainingAnyKeyword(Builder $query, array $keywords): void
    {
        if ($keywords === []) {
            return;
        }

        $query->where(function (Builder $query) use ($keywords) {
            foreach ($keywords as $keyword) {
                $query->orWhere('content', 'like', '%'.KeywordParser::escapeLike($keyword).'%');
            }
        });
    }

    /**
     * @param  Builder<FacebookPost>  $query
     */
    public function scopePostedBetween(Builder $query, ?CarbonInterface $from, ?CarbonInterface $toExclusive): void
    {
        if ($from !== null) {
            $query->where('listed_at', '>=', $from->copy()->utc());
        }
        if ($toExclusive !== null) {
            $query->where('listed_at', '<', $toExclusive->copy()->utc());
        }
    }

    /**
     * Hides a post when the posts being listed already hold an earlier-stored one with the
     * same text (content_hash) from the last REPEAT_WINDOW_DAYS days, so a post sent to several
     * groups appears once while one put up again later comes back. "Earlier" is
     * the lower id, which keeps the visible copy stable when later copies are crawled.
     * The same group/date limits as the listing apply, so a copy outside the filter never
     * hides one inside it. Posts without text have no hash and are never hidden.
     *
     * @param  Builder<FacebookPost>  $query
     */
    public function scopeWithoutRepeatedContent(
        Builder $query,
        ?int $groupId = null,
        ?CarbonInterface $from = null,
        ?CarbonInterface $toExclusive = null,
    ): void {
        $query->whereNotExists(function ($earlier) use ($groupId, $from, $toExclusive) {
            $earlier->from('facebook_posts as earlier')
                ->selectRaw('1')
                ->whereColumn('earlier.content_hash', 'facebook_posts.content_hash')
                ->whereColumn('earlier.id', '<', 'facebook_posts.id')
                ->whereRaw('earlier.listed_at >= facebook_posts.listed_at - interval '.self::REPEAT_WINDOW_DAYS.' day')
                ->when($groupId, fn ($q) => $q->where('earlier.facebook_group_id', $groupId))
                ->when($from, fn ($q) => $q->where('earlier.listed_at', '>=', $from->copy()->utc()))
                ->when($toExclusive, fn ($q) => $q->where('earlier.listed_at', '<', $toExclusive->copy()->utc()));
        });
    }

    /**
     * Leaves out blocked sellers and rows without anything to read or open.
     *
     * @param  Builder<FacebookPost>  $query
     */
    public function scopeWorthShowing(Builder $query): void
    {
        $query->whereNotExists(fn ($blocked) => $blocked->from('blocked_authors')->selectRaw('1')->whereColumn('blocked_authors.name', 'facebook_posts.author_name'))
            ->where(fn (Builder $q) => $q->whereNotNull('content')->orWhereNotNull('image_urls')->orWhereNotNull('post_url'));
    }

    /**
     * Hides shops: text that reads like one, or an author who posts too much to be a parent.
     *
     * @param  Builder<FacebookPost>  $query
     */
    public function scopeFromParents(Builder $query): void
    {
        $query->where('is_shop', false)->where(fn (Builder $q) => $q->whereNull('author_name')->orWhereNotIn('author_name', function ($busy) {
            $busy->from('facebook_posts as busy')->select('author_name')
                ->whereNotNull('author_name')
                ->whereNotIn('author_name', self::ANONYMOUS_AUTHORS)
                ->where('listed_at', '>=', now()->subDays(30))
                ->groupBy('author_name')
                ->havingRaw('count(distinct content_hash) >= ?', [self::BUSY_AUTHOR_POSTS]);
        }));
    }

    /** True when the same text was already stored recently (another group, or posted twice). */
    public function hasRecentCopy(): bool
    {
        return $this->content_hash !== null && self::where('content_hash', $this->content_hash)
            ->where('id', '<', $this->id)
            ->where('listed_at', '>=', $this->listed_at->copy()->subDays(self::REPEAT_WINDOW_DAYS))
            ->exists();
    }

    /** "350k", or "50k – 1tr" for a post selling several things. */
    public function priceLabel(): ?string
    {
        if ($this->price_min === null) {
            return null;
        }

        return PostText::price($this->price_min).($this->price_max > $this->price_min ? ' – '.PostText::price($this->price_max) : '');
    }
}
