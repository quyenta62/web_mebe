@extends('layouts.app')

@section('title', 'Groups')

@section('content')
@php use App\Enums\CrawlRunStatus; use App\Support\DisplayTime; @endphp
<div class="head">
    <h1>Facebook Groups</h1>
    <a href="{{ route('groups.create') }}" class="btn">Thêm group</a>
    @if ($activeCount > 0)
        @include('groups._crawl-picker', ['action' => route('groups.crawl-all'), 'label' => 'Lấy dữ liệu mới', 'primary' => true])
    @else
        <button type="button" class="btn btn-primary" disabled title="Không có group active">Crawl all</button>
    @endif
</div>

@if ($groups->isEmpty())
    <div class="panel empty"><p>Chưa có group nào.</p><a href="{{ route('groups.create') }}" class="btn btn-primary">Thêm group đầu tiên</a></div>
@else
    <div class="items">
        @foreach ($groups as $group)
            @php $run = $group->latestCrawlRun; @endphp
            <div class="item @if (! $group->is_active) is-off @endif">
                <div class="item-main">
                    <a href="{{ route('posts.index', ['group' => $group->id]) }}" class="item-name">{{ $group->name ?? $group->facebook_group_id }}</a>
                    <span class="badge {{ $group->is_active ? 'badge-ok' : '' }}">{{ $group->is_active ? 'Active' : 'Disabled' }}</span>
                    @if ($run?->status === CrawlRunStatus::Pending)
                        <span class="badge badge-busy">Đang chờ</span>
                    @elseif ($run?->status === CrawlRunStatus::Running)
                        <span class="badge badge-busy"><x-icon name="refresh" class="spin"/>Đang crawl</span>
                    @elseif ($run?->status === CrawlRunStatus::Failed)
                        <a href="{{ route('crawl-runs.show', $run) }}" class="badge badge-bad" title="{{ $run->error_message }}">Lỗi lần gần nhất</a>
                    @endif
                    <div class="small muted">
                        {{ number_format($group->posts_count) }} bài ·
                        @if ($group->last_crawled_at)<span title="{{ DisplayTime::format($group->last_crawled_at) }}">crawl {{ DisplayTime::ago($group->last_crawled_at) }}</span>@else chưa crawl @endif ·
                        <a href="{{ $group->url }}" target="_blank" rel="noopener noreferrer" class="muted" style="white-space: nowrap">ID {{ $group->facebook_group_id }}</a>
                    </div>
                </div>
                <div class="item-actions">
                    @if (in_array($run?->status, [CrawlRunStatus::Pending, CrawlRunStatus::Running], true))
                        <button type="button" class="btn" disabled>Crawl</button>
                    @else
                        @include('groups._crawl-picker', ['action' => route('groups.crawl', $group), 'label' => 'Crawl'])
                    @endif
                    <a href="{{ route('groups.edit', $group) }}" class="btn">Sửa</a>
                    <form method="POST" action="{{ route('groups.toggle', $group) }}">
                        @csrf @method('PATCH')
                        <button type="submit" class="btn">{{ $group->is_active ? 'Tắt' : 'Bật' }}</button>
                    </form>
                    <form method="POST" action="{{ route('groups.destroy', $group) }}" onsubmit="return confirm('Xoá group này? Posts và lịch sử crawl vẫn được giữ lại.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-danger">Xoá</button>
                    </form>
                </div>
            </div>
        @endforeach
    </div>

    <div class="count" style="margin-top: 1rem">
        <span class="muted small">Hiển thị {{ $groups->firstItem() }}–{{ $groups->lastItem() }} / {{ number_format($groups->total()) }} groups</span>
        {{ $groups->onEachSide(1)->links('partials.pagination') }}
    </div>
@endif
@endsection
