{{-- One line per outcome: crawling 15 groups must not push the posts off the screen. --}}
@php
    use App\Enums\CrawlRunStatus;
    $nameOf = fn ($run) => $run->group?->name ?? $run->group?->facebook_group_id;
    [$succeeded, $failed] = $crawlFinished->partition(fn ($run) => $run->status === CrawlRunStatus::Success);
    $current = $crawlRunning->firstWhere('status', CrawlRunStatus::Running);
    $waiting = $crawlRunning->where('status', CrawlRunStatus::Pending);
@endphp
@if ($succeeded->count() === 1)
    @php $run = $succeeded->first(); @endphp
    <div class="notice notice-ok" role="status">
        <strong>Crawl xong</strong> group {{ $nameOf($run) }}: lấy được {{ $run->posts_found }}{{ $run->max_posts ? '/'.$run->max_posts : '' }} bài,
        <strong>{{ $run->posts_created }} bài mới</strong>.
        @if ($run->max_posts && $run->posts_found < $run->max_posts)
            <span class="muted">(Ít hơn số yêu cầu: Facebook không tải thêm được bài.)</span>
        @endif
        <a href="{{ route('posts.index', ['group' => $run->facebook_group_id]) }}">Xem bài</a>
    </div>
@elseif ($succeeded->isNotEmpty())
    <details class="notice notice-ok">
        <summary><strong>Crawl xong</strong> {{ $succeeded->count() }} group, {{ $succeeded->sum('posts_created') }} bài mới</summary>
        @foreach ($succeeded as $run)
            <div class="small"><a href="{{ route('posts.index', ['group' => $run->facebook_group_id]) }}">{{ $nameOf($run) }}</a>: {{ $run->posts_created }} bài mới</div>
        @endforeach
    </details>
@endif

@if ($failed->count() === 1)
    @php $run = $failed->first(); @endphp
    <div class="notice notice-bad" role="alert">
        <strong>Crawl thất bại</strong> group {{ $nameOf($run) }}: {{ $run->error_message }}
        @if ($run->posts_created > 0)
            <span class="muted">(Đã lưu {{ $run->posts_created }} bài mới đọc được trước khi lỗi.)</span>
        @endif
        <a href="{{ route('crawl-runs.show', $run) }}">Chi tiết</a>
    </div>
@elseif ($failed->isNotEmpty())
    <details class="notice notice-bad">
        <summary><strong>Crawl thất bại</strong> {{ $failed->count() }} group</summary>
        @foreach ($failed as $run)
            <div class="small"><a href="{{ route('crawl-runs.show', $run) }}">{{ $nameOf($run) }}</a>: {{ \Illuminate\Support\Str::limit((string) $run->error_message, 120) }}</div>
        @endforeach
    </details>
@endif

@if ($current)
    <div class="notice notice-busy" role="status">
        <strong>Đang crawl</strong> {{ $current->max_posts ?? '' }} bài mới nhất của group {{ $nameOf($current) }}@if ($waiting->isNotEmpty()), còn {{ $waiting->count() }} group đang xếp hàng @endif…
    </div>
@elseif ($waiting->isNotEmpty())
    <div class="notice notice-busy" role="status">
        <strong>Đang chờ</strong> crawl {{ $waiting->count() === 1 ? 'group '.$nameOf($waiting->first()) : $waiting->count().' group' }}…
        @if ($waiting->first()->created_at->lt(now()->subMinutes(2)))
            <span class="muted">Chờ lâu bất thường: kiểm tra queue worker (<code>docker compose ps</code>).</span>
        @endif
    </div>
@endif
