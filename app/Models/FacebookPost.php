<?php

namespace App\Models;

use App\Support\ContentFingerprint;
use App\Support\KeywordParser;
use Carbon\CarbonInterface;
use Database\Factories\FacebookPostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FacebookPost extends Model
{
    /** @use HasFactory<FacebookPostFactory> */
    use HasFactory;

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
            }
        });
    }

    protected function casts(): array
    {
        return [
            'posted_at' => 'datetime',
            'checked_at' => 'datetime',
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
            $query->where('posted_at', '>=', $from->copy()->utc());
        }
        if ($toExclusive !== null) {
            $query->where('posted_at', '<', $toExclusive->copy()->utc());
        }
    }

    /**
     * Hides a post when the posts being listed already hold an earlier-stored one with the
     * same text (content_hash), so a post sent to several groups appears once. "Earlier" is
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
                ->when($groupId, fn ($q) => $q->where('earlier.facebook_group_id', $groupId))
                ->when($from, fn ($q) => $q->where('earlier.posted_at', '>=', $from->copy()->utc()))
                ->when($toExclusive, fn ($q) => $q->where('earlier.posted_at', '<', $toExclusive->copy()->utc()));
        });
    }
}
