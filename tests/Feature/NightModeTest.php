<?php

namespace Tests\Feature;

use App\Models\CrawlRun;
use App\Models\FacebookGroup;
use App\Models\FacebookPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NightModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_uses_the_dark_theme(): void
    {
        $group = FacebookGroup::factory()->create();
        FacebookPost::factory()->for($group, 'group')->create(['image_urls' => ['https://scontent.x.fbcdn.net/a.jpg']]);
        $run = CrawlRun::factory()->for($group, 'group')->failed()->create();

        foreach (['/groups', '/groups/create', "/groups/{$group->id}/edit", '/posts?keyword=pass', '/crawl-runs', "/crawl-runs/{$run->id}", '/watches', '/settings'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();

            $this->assertStringContainsString('<meta name="color-scheme" content="dark">', $html, $path);
        }
    }

    /** WCAG contrast of the colours in public/css/app.css: text >= 4.5:1, control edges >= 3:1. */
    public function test_colours_have_enough_contrast(): void
    {
        preg_match_all('/--([a-z-]+): (#[0-9a-f]{6});/', file_get_contents(public_path('css/app.css')), $found);
        $colour = array_combine($found[1], $found[2]);

        foreach (['bg', 'surface', 'raised'] as $background) {
            foreach (['text', 'muted', 'accent', 'price', 'danger'] as $text) {
                $this->assertGreaterThanOrEqual(4.5, $this->contrast($colour[$text], $colour[$background]), "{$text} on {$background}");
            }
            $this->assertGreaterThanOrEqual(3, $this->contrast($colour['control-line'], $colour[$background]), "control edge on {$background}");
        }
        foreach (['accent', 'price', 'want'] as $fill) {
            $this->assertGreaterThanOrEqual(4.5, $this->contrast($colour["{$fill}-ink"], $colour[$fill]), "text on {$fill}");
        }
    }

    private function contrast(string $a, string $b): float
    {
        $light = array_map(function (string $hex): float {
            [$r, $g, $b] = array_map(function (string $channel): float {
                $c = hexdec($channel) / 255;

                return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
        }, [$a, $b]);

        return (max($light) + 0.05) / (min($light) + 0.05);
    }

    public function test_back_to_top_button_is_on_every_page(): void
    {
        foreach (['/groups', '/posts', '/crawl-runs'] as $path) {
            $this->get($path)->assertOk()
                ->assertSee('<a href="#top" class="scroll-top', false)
                ->assertSee('aria-label="Lên đầu trang"', false);
        }
    }
}
