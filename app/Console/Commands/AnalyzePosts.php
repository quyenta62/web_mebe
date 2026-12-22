<?php

namespace App\Console\Commands;

use App\Models\FacebookPost;
use App\Support\PostAnalyzer;
use Illuminate\Console\Command;

class AnalyzePosts extends Command
{
    protected $signature = 'posts:analyze';

    protected $description = 'Phân tích lại mọi bài đã lưu (tin bán, giá, khu vực, loại hàng); chạy sau khi sửa PostAnalyzer';

    public function handle(): int
    {
        $count = 0;
        FacebookPost::query()->select(['id', 'content'])->chunkById(500, function ($posts) use (&$count) {
            foreach ($posts as $post) {
                $data = PostAnalyzer::analyze($post->content);
                $data['categories'] = $data['categories'] === null ? null : json_encode($data['categories']);
                FacebookPost::whereKey($post->id)->toBase()->update($data);
                $count++;
            }
        });
        $this->info("Đã phân tích {$count} bài.");

        return self::SUCCESS;
    }
}
