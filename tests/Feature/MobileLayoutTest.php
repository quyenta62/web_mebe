<?php

namespace Tests\Feature;

use App\Models\CrawlRun;
use App\Models\FacebookGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** On phones, list tables turn into one card per row, labelled from data-label (public/css/app.css). */
class MobileLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_is_mobile_ready(): void
    {
        $this->get('/posts')
            ->assertSee('name="viewport" content="width=device-width, initial-scale=1"', false)
            ->assertSee('/css/app.css?v=', false)
            ->assertSee('FB Monitor')
            ->assertDontSee('cdn.jsdelivr.net');

        $css = file_get_contents(public_path('css/app.css'));
        $this->assertStringContainsString('@media (max-width: 899.98px)', $css, 'menu moves to the bottom');
        $this->assertStringContainsString('content: attr(data-label)', $css, 'table rows become cards');
    }

    public function test_every_menu_page_marks_itself_in_the_menu(): void
    {
        foreach (['posts.index', 'watches.index', 'groups.index', 'crawl-runs.index', 'settings.edit'] as $route) {
            $this->get(route($route))->assertOk()->assertSee('<a href="'.route($route).'"  aria-current="page"', false);
        }
    }

    public function test_groups_are_listed_with_their_details_and_actions(): void
    {
        $group = FacebookGroup::factory()->create();

        $this->get('/groups')->assertOk()
            ->assertSeeInOrder([$group->name, 'Active', '0 bài', 'chưa crawl', 'ID '.$group->facebook_group_id, 'Crawl ▾', 'Sửa', 'Tắt', 'Xoá'])
            ->assertSee('href="'.$group->url.'"', false);
    }

    public function test_crawl_runs_table_cells_carry_labels(): void
    {
        CrawlRun::factory()->succeeded()->create();

        $html = $this->get('/crawl-runs')->assertOk()->assertSee('<table class="table">', false)->getContent();

        foreach (['Crawl run', 'Group', 'Started', 'Finished', 'Status', 'Posts found', 'Posts created', 'Error'] as $label) {
            $this->assertStringContainsString('data-label="'.$label.'"', $html);
        }
    }
}
