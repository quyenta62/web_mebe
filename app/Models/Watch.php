<?php

namespace App\Models;

use App\Support\KeywordParser;
use App\Support\PostAnalyzer;
use App\Support\PostText;
use Database\Factories\WatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Something the user wants to buy; new posts that match it raise an alert. */
class Watch extends Model
{
    /** @use HasFactory<WatchFactory> */
    use HasFactory;

    protected $fillable = ['name', 'keywords', 'exclude_keywords', 'price_max', 'area', 'hide_shops', 'is_active'];

    protected function casts(): array
    {
        return ['price_max' => 'integer', 'hide_shops' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return BelongsToMany<FacebookPost, $this> */
    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(FacebookPost::class, 'post_watch')->withPivot('created_at');
    }

    /**
     * Lenient on purpose: a post that does not state its price or place still matches, because
     * missing a bargain costs more than reading one extra post. Only "looking for" posts and
     * values that clearly break the limits are rejected.
     */
    public function matches(FacebookPost $post): bool
    {
        if ($post->content === null || $post->intent === PostAnalyzer::BUY) {
            return false;
        }
        if ($this->price_max !== null && $post->price_min !== null && $post->price_min > $this->price_max) {
            return false;
        }
        if ($this->area !== null && $post->area !== null && $post->area !== $this->area) {
            return false;
        }
        if ($this->hide_shops && $post->is_shop) {
            return false;
        }

        $text = PostText::searchable($post->content);
        $contains = fn (string $keyword) => PostText::hasAllWords($text, $keyword);

        return collect(KeywordParser::parse($this->keywords))->contains($contains)
            && ! collect(KeywordParser::parse($this->exclude_keywords))->contains($contains);
    }
}
