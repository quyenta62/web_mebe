<?php

namespace Tests\Feature;

use App\Models\BlockedAuthor;
use App\Models\FacebookGroup;
use App\Models\FacebookPost;
use App\Models\Watch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** /posts as a buyer uses it: only things for sale, filters, quick actions, live news. */
class ShoppingFeedTest extends TestCase
{
    use RefreshDatabase;

    private FacebookGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->group = FacebookGroup::factory()->create();
    }

    private function makePost(string $content, array $attributes = []): FacebookPost
    {
        return FacebookPost::factory()->for($this->group, 'group')->create($attributes + ['content' => $content, 'posted_at' => now()]);
    }

    private function listed(string $query = ''): array
    {
        return $this->get('/posts'.$query)->assertOk()->viewData('posts')->pluck('content')->sort()->values()->all();
    }

    public function test_default_tab_lists_only_things_for_sale(): void
    {
        $this->makePost('Pass xe đẩy 300k');
        $this->makePost('Có mom nào pass nôi không ạ');
        $this->makePost('Hôm nay trời đẹp');

        $this->assertSame(['Pass xe đẩy 300k'], $this->listed());
        $this->assertCount(3, $this->listed('?tab=tat-ca'));
        $this->get('/posts')->assertSee('300k')->assertSee('Xe đẩy');
    }

    public function test_buyers_tab_lists_only_people_looking_to_buy_and_offers_the_seller_message(): void
    {
        $this->makePost('Pass xe đẩy 300k');
        $this->makePost('Có mom nào pass nôi không ạ', ['post_url' => 'https://www.facebook.com/groups/1/posts/2/']);
        $this->makePost('Hôm nay trời đẹp');

        $this->assertSame(['Có mom nào pass nôi không ạ'], $this->listed('?tab=mua'));
        $this->assertSame(['Có mom nào pass nôi không ạ'], $this->listed('?tab=mua&category=noi-cui'));
        $this->get('/posts?tab=mua')->assertSee('Đang mua')->assertSee('data-intent="buy"', false);

        $this->put('/settings/message', ['buyer_message' => 'Mình mua', 'seller_message' => 'Mình có bán'])->assertSessionHasNoErrors();
        $this->get('/settings')->assertSee('Mình có bán');
        $this->assertSame('Mình có bán', $this->get('/posts?tab=mua')->viewData('messages')['seller_message']);
    }

    public function test_filters_by_price_area_category_shop_and_unread(): void
    {
        $this->makePost('Pass xe đẩy 300k HCM', ['checked_at' => now()]);
        $this->makePost('Pass nôi 900k Hà Nội');
        $this->makePost('Pass áo hàng mới về, sỉ lẻ toàn quốc 50k');

        $this->assertSame(['Pass xe đẩy 300k HCM'], $this->listed('?area=hcm'));
        $this->assertSame(['Pass nôi 900k Hà Nội'], $this->listed('?category=noi-cui'));
        $this->assertCount(2, $this->listed('?price_max=500'));
        $this->assertCount(2, $this->listed('?hide_shops=1'));
        $this->assertCount(2, $this->listed('?unread=1'));
        $this->get('/posts?price_max=abc')->assertOk()->assertSee('Giá tối đa phải là');
    }

    public function test_an_author_with_many_different_posts_counts_as_a_shop(): void
    {
        for ($i = 1; $i <= FacebookPost::BUSY_AUTHOR_POSTS; $i++) {
            $this->makePost("Pass món {$i}", ['author_name' => 'Chăm Đăng']);
            $this->makePost("Pass đồ {$i}", ['author_name' => 'Người tham gia ẩn danh']);
        }
        $this->get('/posts')->assertSee('Có vẻ là shop');
        $this->assertCount(FacebookPost::BUSY_AUTHOR_POSTS, $this->listed('?hide_shops=1'), 'anonymous posters are different people');
    }

    public function test_save_hide_bought_and_undo(): void
    {
        $post = $this->makePost('Pass xe đẩy');
        $this->postJson("/posts/{$post->id}/status", ['status' => 'saved'])->assertOk();
        $this->assertSame(['Pass xe đẩy'], $this->listed('?tab=luu'));

        $this->postJson("/posts/{$post->id}/status", ['status' => 'hidden'])->assertOk();
        $this->assertSame([], $this->listed());
        $this->assertSame([], $this->listed('?tab=luu'));
        $this->assertSame(['Pass xe đẩy'], $this->listed('?tab=an'));

        $this->postJson("/posts/{$post->id}/status", ['status' => null])->assertOk();
        $this->assertSame(['Pass xe đẩy'], $this->listed());
        $this->postJson("/posts/{$post->id}/status", ['status' => 'x'])->assertStatus(422);
    }

    public function test_blocking_a_seller_and_undoing_it(): void
    {
        $post = $this->makePost('Pass xe đẩy', ['author_name' => 'Shop A']);
        $this->makePost('Pass nôi', ['author_name' => 'Lan']);
        $this->post("/posts/{$post->id}/block-author")->assertRedirect();
        $this->assertSame(['Pass nôi'], $this->listed());

        $this->delete('/settings/blocked-authors/'.BlockedAuthor::sole()->id);
        $this->assertCount(2, $this->listed());

        $anonymous = $this->makePost('Pass địu', ['author_name' => 'Người tham gia ẩn danh']);
        $this->postJson("/posts/{$anonymous->id}/block-author")->assertStatus(422);
    }

    public function test_rows_with_nothing_to_read_or_open_are_not_listed(): void
    {
        FacebookPost::factory()->for($this->group, 'group')->create(['content' => null, 'image_urls' => null, 'post_url' => null]);
        $this->assertSame([], $this->listed('?tab=tat-ca'));
    }

    public function test_a_text_posted_again_after_the_window_comes_back(): void
    {
        $this->makePost('Pass xe đẩy', ['posted_at' => now()->subDays(FacebookPost::REPEAT_WINDOW_DAYS + 1)]);
        $this->makePost('Pass xe đẩy', ['posted_at' => now()->subHour()]);
        $this->assertCount(2, $this->listed());
        $this->makePost('Pass xe đẩy');
        $this->assertCount(2, $this->listed());
    }

    public function test_pulse_counts_new_posts_for_the_open_filters_and_reports_matches(): void
    {
        $old = $this->makePost('Pass nôi cũ');
        $new = $this->makePost('Pass xe đẩy 300k HCM');
        $this->makePost('Pass máy hút sữa');
        Watch::factory()->create(['name' => 'Xe'])->posts()->attach($new->id);

        $data = $this->getJson("/posts/pulse?after={$old->id}")->assertOk()->json();
        $this->assertSame(2, $data['new']);
        $this->assertCount(1, $data['alerts']);
        $this->assertSame('🔔 Xe · 300k', $data['alerts'][0]['title']);
        $this->assertSame(1, $this->getJson("/posts/pulse?area=hcm&after={$old->id}")->json('new'));
        $this->assertSame(0, $this->getJson("/posts/pulse?after={$data['newest_id']}")->json('new'));
    }

    public function test_analyze_command_recomputes_stored_posts(): void
    {
        $post = $this->makePost('Pass xe đẩy 300k');
        FacebookPost::query()->toBase()->update(['intent' => null, 'price_min' => null, 'categories' => null]);
        $this->artisan('posts:analyze')->assertSuccessful();
        $this->assertSame(['sell', 300_000, ['xe-day']], [$post->fresh()->intent, $post->fresh()->price_min, $post->fresh()->categories]);
    }
}
