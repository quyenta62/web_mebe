<?php

namespace Tests\Feature;

use App\Models\FacebookGroup;
use App\Models\FacebookPost;
use App\Services\Crawler\PostImporter;
use App\Support\ContentFingerprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostRepeatedContentTest extends TestCase
{
    use RefreshDatabase;

    private FacebookGroup $a;

    private FacebookGroup $b;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = FacebookGroup::factory()->create(['name' => 'Group A']);
        $this->b = FacebookGroup::factory()->create(['name' => 'Group B']);
    }

    private function makePost(FacebookGroup $group, ?string $content, array $attributes = []): FacebookPost
    {
        return FacebookPost::factory()->for($group, 'group')->create(['content' => $content] + $attributes + ['posted_at' => '2026-10-05 03:00:00']);
    }

    /** facebook_post_id of the posts listed for the query, in page order. */
    private function listed(array $query = []): array
    {
        return $this->get(route('posts.index', $query + ['tab' => 'tat-ca']))->assertOk()
            ->viewData('posts')->pluck('facebook_post_id')->all();
    }

    public function test_same_text_in_two_groups_is_listed_once_keeping_the_first_stored(): void
    {
        $first = $this->makePost($this->a, 'Thanh chắn cửa, chắn cầu thang mẫu mới', ['facebook_post_id' => '1']);
        $this->makePost($this->b, 'Thanh chắn cửa, chắn cầu thang mẫu mới', ['facebook_post_id' => '2']);
        $this->makePost($this->b, 'Bài khác hẳn', ['facebook_post_id' => '3']);

        $listed = $this->listed();

        $this->assertEqualsCanonicalizing(['1', '3'], $listed);
        $this->assertContains($first->facebook_post_id, $listed);
    }

    public function test_texts_that_differ_only_in_case_punctuation_or_emoji_count_as_the_same(): void
    {
        $this->makePost($this->a, 'Pass địu 290k, có ship COD!', ['facebook_post_id' => '1']);
        $this->makePost($this->b, 'pass địu 290k có ship cod 😀', ['facebook_post_id' => '2']);
        $this->makePost($this->b, 'Pass địu 300k có ship cod', ['facebook_post_id' => '3']);

        $this->assertEqualsCanonicalizing(['1', '3'], $this->listed());
    }

    public function test_posts_without_text_are_never_hidden(): void
    {
        $this->makePost($this->a, null, ['facebook_post_id' => '1']);
        $this->makePost($this->b, null, ['facebook_post_id' => '2']);
        $this->makePost($this->b, '😀', ['facebook_post_id' => '3']);
        $this->makePost($this->a, '😀', ['facebook_post_id' => '4']);

        $this->assertEqualsCanonicalizing(['1', '2', '3', '4'], $this->listed());
    }

    public function test_a_copy_outside_the_group_filter_does_not_hide_the_one_inside_it(): void
    {
        $this->makePost($this->a, 'Nội dung giống nhau', ['facebook_post_id' => '1']);
        $this->makePost($this->b, 'Nội dung giống nhau', ['facebook_post_id' => '2']);

        $this->assertSame(['2'], $this->listed(['group' => $this->b->id]));
        $this->assertSame(['1'], $this->listed(['group' => $this->a->id]));
    }

    public function test_a_copy_outside_the_date_range_does_not_hide_the_one_inside_it(): void
    {
        $this->makePost($this->a, 'Nội dung giống nhau', ['facebook_post_id' => '1', 'posted_at' => '2026-10-01 03:00:00']);
        $this->makePost($this->b, 'Nội dung giống nhau', ['facebook_post_id' => '2', 'posted_at' => '2026-10-05 03:00:00']);

        $this->assertSame(['2'], $this->listed(['date_from' => '2026-10-05', 'date_to' => '2026-10-05']));
        $this->assertSame(['1'], $this->listed(['date_from' => '2026-10-01', 'date_to' => '2026-10-04']));
    }

    public function test_repeats_inside_one_group_are_hidden_too_and_pagination_counts_what_is_shown(): void
    {
        $this->makePost($this->a, 'Lặp lại', ['facebook_post_id' => '1']);
        $this->makePost($this->a, 'lặp lại!', ['facebook_post_id' => '2']);
        $this->makePost($this->a, 'Bài riêng', ['facebook_post_id' => '3']);

        $posts = $this->get(route('posts.index', ['tab' => 'tat-ca']))->viewData('posts');

        $this->assertSame(2, $posts->total());
    }

    public function test_keyword_search_still_shows_one_copy(): void
    {
        $this->makePost($this->a, 'Pass xe đẩy còn mới', ['facebook_post_id' => '1']);
        $this->makePost($this->b, 'Pass xe đẩy còn mới', ['facebook_post_id' => '2']);

        $this->assertSame(['1'], $this->listed(['keyword' => 'pass']));
    }

    public function test_content_hash_follows_content_on_create_and_update(): void
    {
        $post = $this->makePost($this->a, 'Xe đẩy', ['facebook_post_id' => '1']);
        $this->assertSame(ContentFingerprint::hash('Xe đẩy'), $post->fresh()->content_hash);

        $post->update(['content' => 'Địu em bé']);
        $this->assertSame(ContentFingerprint::hash('Địu em bé'), $post->fresh()->content_hash);

        $post->update(['content' => null]);
        $this->assertNull($post->fresh()->content_hash);
    }

    public function test_importer_stores_the_hash_for_new_posts_and_refreshes_it_on_update(): void
    {
        $importer = app(PostImporter::class);
        $row = fn (string $content) => [
            'post_id' => $this->a->facebook_group_id.'_555',
            'group_id' => $this->a->facebook_group_id,
            'content' => $content,
        ];

        $importer->import($this->a, [$row('Thanh chắn cửa mẫu mới')]);
        $this->assertSame(ContentFingerprint::hash('Thanh chắn cửa mẫu mới'), FacebookPost::firstOrFail()->content_hash);

        $importer->import($this->a, [$row('Nội dung đã sửa')]);
        $this->assertSame(ContentFingerprint::hash('Nội dung đã sửa'), FacebookPost::firstOrFail()->content_hash);
    }
}
