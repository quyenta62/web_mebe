<?php

namespace App\Console\Commands;

use App\Services\Crawler\AutoCrawl;
use Illuminate\Console\Command;

class AutoCrawlFacebookGroups extends Command
{
    protected $signature = 'facebook:auto-crawl';

    protected $description = 'Đưa các group đến lượt vào hàng đợi crawl (scheduler gọi mỗi phút; bật/tắt ở /settings)';

    public function handle(AutoCrawl $autoCrawl): int
    {
        $this->info('Queued '.$autoCrawl->tick().' group(s).');

        return self::SUCCESS;
    }
}
