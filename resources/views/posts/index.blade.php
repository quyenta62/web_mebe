@extends('layouts.app')

@section('title', 'Tin bán')

@push('styles')
<style>
    .feed { max-width: 680px; }
    .post-avatar { width: 40px; height: 40px; flex: 0 0 40px; }
    .post-content { white-space: pre-line; overflow-wrap: anywhere; }
    .post-images { display: grid; gap: 2px; grid-template-columns: 1fr 1fr; background: var(--bs-secondary-bg); }
    .post-images.count-1 { grid-template-columns: 1fr; }
    .post-image { position: relative; display: block; aspect-ratio: 1 / 1; overflow: hidden; }
    .post-images.count-1 .post-image { aspect-ratio: auto; max-height: 600px; }
    .post-image img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .post-images.count-1 .post-image img { height: auto; max-height: 600px; object-fit: contain; background: var(--bs-body-bg); }
    .post-image .more { position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
        background: rgba(0, 0, 0, .45); color: #fff; font-size: 2rem; font-weight: 600; }
    .post-price { font-size: 1.35rem; font-weight: 700; line-height: 1; color: #6ee7a8; }
    .post-actions, .post-actions form { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
    .post-actions .btn { min-height: 2.75rem; display: inline-flex; align-items: center; }
    article.is-gone { opacity: .45; }
    article.is-gone .card-body, article.is-gone .post-images { display: none; }
    .chips { display: flex; gap: .5rem; overflow-x: auto; scrollbar-width: none; padding-bottom: .25rem; }
    .chips .btn { white-space: nowrap; flex: 0 0 auto; }
    /* New posts are announced, not injected: the list must not jump while it is being read. */
    .new-posts { position: fixed; top: .75rem; left: 50%; transform: translateX(-50%); z-index: 1040; white-space: nowrap; }
    .toast-line { position: fixed; bottom: 1rem; left: 50%; transform: translateX(-50%); z-index: 1040; max-width: calc(100vw - 6rem); }
</style>
@endpush

@section('content')
@php $activeGroupCount = $groups->filter(fn ($group) => $group->is_active && ! $group->trashed())->count(); @endphp
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h1 class="h4 mb-0">{{ $tab === 'mua' ? 'Tin cần mua' : 'Tin bán' }}</h1>
    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" id="alert-toggle" hidden>🔔 Bật báo tin mới</button>
    @if ($crawlRunning->isNotEmpty())
        <button type="button" class="btn btn-sm btn-primary" disabled>Đang tải dữ liệu…</button>
    @elseif ($activeGroupCount === 0)
        <button type="button" class="btn btn-sm btn-primary" disabled title="Không có group active">Tải dữ liệu mới</button>
    @else
        {{-- Crawls the 20 most recent posts of every active group, then comes back here with the same filters. --}}
        <form method="POST" action="{{ route('groups.crawl-all') }}">
            @csrf
            <input type="hidden" name="max_posts" value="20">
            <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
            <button type="submit" class="btn btn-sm btn-primary" title="Lấy 20 bài mới nhất của {{ $activeGroupCount }} group đang active">Tải dữ liệu mới</button>
        </form>
    @endif
</div>

@php
    // Links that change one filter keep the others (and go back to page 1).
    $keep = array_filter(request()->only(['tab', 'keyword', 'group', 'watch', 'category', 'area', 'price_max', 'hide_shops', 'unread', 'date_from', 'date_to']), fn ($value) => is_string($value) && $value !== '');
    $with = fn (array $changes) => route('posts.index', array_filter($changes + $keep, fn ($value) => $value !== null));
    $value = fn (string $name) => is_string($filters[$name] ?? null) ? $filters[$name] : '';
    $advanced = $value('group') !== '' || $value('date_from') !== '' || $value('date_to') !== '' || $filterErrors->any();
@endphp
<div class="feed mx-auto">
<ul class="nav nav-pills chips flex-nowrap mb-2" aria-label="Loại tin">
    @foreach (\App\Http\Controllers\PostController::TABS as $key => $label)
        <li class="nav-item"><a class="nav-link py-1 px-3 text-nowrap @if ($tab === $key) active @endif" @if ($tab === $key) aria-current="page" @endif
            href="{{ $with(['tab' => $key === 'ban' ? null : $key, 'watch' => null]) }}">{{ $label }}</a></li>
    @endforeach
</ul>
@if ($tab === 'san')
    <div class="chips mb-2">
        @forelse ($watches as $watch)
            <a href="{{ $with(['watch' => $value('watch') === (string) $watch->id ? null : $watch->id]) }}"
               class="btn btn-sm {{ $value('watch') === (string) $watch->id ? 'btn-primary' : 'btn-outline-secondary' }}">{{ $watch->name }}</a>
        @empty
            <span class="text-secondary">Bạn chưa khai báo món nào cần săn. <a href="{{ route('watches.index') }}">Thêm ngay</a></span>
        @endforelse
    </div>
@endif

<form method="GET" action="{{ route('posts.index') }}" class="card card-body mb-3" id="filters">
    @if ($tab !== 'ban')<input type="hidden" name="tab" value="{{ $tab }}">@endif
    @if ($value('watch') !== '')<input type="hidden" name="watch" value="{{ $value('watch') }}">@endif
    @php $keywordHelp = 'Phân cách bằng dấu phẩy; khớp BẤT KỲ keyword nào. Không phân biệt hoa thường, có phân biệt dấu.'; @endphp
    <div class="input-group mb-2">
        <input id="keyword" name="keyword" type="search" maxlength="500" value="{{ $value('keyword') }}" aria-label="Keyword"
               placeholder="Tìm: combi, xe đẩy, spectra" title="{{ $keywordHelp }}" aria-describedby="keyword-help"
               class="form-control @if ($filterErrors->has('keyword')) is-invalid @endif">
        <button type="submit" class="btn btn-primary">Tìm</button>
    </div>
    <span id="keyword-help" class="visually-hidden">{{ $keywordHelp }}</span>
    <div class="row g-2">
        <div class="col-6 col-md-3">
            <select name="category" class="form-select form-select-sm" aria-label="Loại đồ" data-autosubmit>
                <option value="">Mọi loại đồ</option>
                @foreach (\App\Support\PostAnalyzer::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($value('category') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <select name="area" class="form-select form-select-sm" aria-label="Khu vực" data-autosubmit>
                <option value="">Mọi nơi</option>
                @foreach (\App\Support\PostAnalyzer::AREAS as $key => $label)<option value="{{ $key }}" @selected($value('area') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <div class="col-6 col-md-3">
            <select name="price_max" class="form-select form-select-sm @if ($filterErrors->has('price_max')) is-invalid @endif" aria-label="Giá tối đa" data-autosubmit>
                <option value="">Mọi giá</option>
                @foreach (collect([100, 200, 300, 500, 1000, 2000, 5000])->push((int) $value('price_max'))->filter()->unique()->sort() as $thousand)
                    <option value="{{ $thousand }}" @selected($value('price_max') === (string) $thousand)>Đến {{ \App\Support\PostText::price($thousand * 1000) }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-6 col-md-3 d-flex align-items-center"><a href="{{ route('posts.index', $tab === 'ban' ? [] : ['tab' => $tab]) }}" class="btn btn-sm btn-outline-secondary w-100">Reset</a></div>
    </div>
    <div class="d-flex flex-wrap gap-3 mt-2">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="hide_shops" value="1" id="hide_shops" data-autosubmit @checked(request()->boolean('hide_shops'))>
            <label class="form-check-label" for="hide_shops">Ẩn shop</label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="unread" value="1" id="unread" data-autosubmit @checked(request()->boolean('unread'))>
            <label class="form-check-label" for="unread">Chỉ tin chưa mở</label></div>
    </div>
    <details class="mt-2" @if ($advanced) open @endif>
        <summary class="small text-secondary">Lọc theo group, ngày</summary>
        <div class="row g-2 mt-1">
            <div class="col-12">
                <select id="group" name="group" aria-label="Group" class="form-select form-select-sm @if ($filterErrors->has('group')) is-invalid @endif">
                    <option value="">All Groups</option>
                    @foreach ($groups as $group)
                        <option value="{{ $group->id }}" @selected($value('group') === (string) $group->id)>{{ $group->name ?? $group->facebook_group_id }}{{ $group->trashed() ? ' (đã xoá)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6"><label for="date_from" class="form-label small mb-0">Từ ngày</label>
                <input id="date_from" name="date_from" type="date" value="{{ $value('date_from') }}" class="form-control form-control-sm @if ($filterErrors->has('date_from')) is-invalid @endif"></div>
            <div class="col-6"><label for="date_to" class="form-label small mb-0">Đến ngày</label>
                <input id="date_to" name="date_to" type="date" value="{{ $value('date_to') }}" class="form-control form-control-sm @if ($filterErrors->has('date_to')) is-invalid @endif"></div>
        </div>
    </details>
    @if ($value('price_max') !== '' || $value('area') !== '')
        <div class="small text-secondary mt-2">Lọc giá / khu vực chỉ hiện tin có ghi rõ thông tin đó.</div>
    @endif
    @if ($filterErrors->any())
        <div class="alert alert-warning mt-2 mb-0 py-2">
            @foreach ($filterErrors->all() as $message)
                <div>{{ $message }} Bộ lọc này đang bị bỏ qua.</div>
            @endforeach
        </div>
    @endif
</form>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <span class="text-secondary small">
            @if ($posts->total() > 0)
                Hiển thị {{ $posts->firstItem() }}–{{ $posts->lastItem() }} / {{ number_format($posts->total()) }} posts
            @else
                0 posts
            @endif
        </span>
        {{ $posts->onEachSide(1)->links('partials.pagination') }}
    </div>

    @forelse ($posts as $post)
        @include('posts._card', ['post' => $post])
    @empty
        <div class="alert alert-info">Không có bài viết nào phù hợp.
            @if (in_array($tab, ['ban', 'mua'], true))<a href="{{ $with(['tab' => 'tat-ca']) }}" class="alert-link">Tìm cả trong tin chưa phân loại</a>@endif
        </div>
    @endforelse

    <div class="d-flex justify-content-center mt-3">
        {{ $posts->onEachSide(1)->links('partials.pagination') }}
    </div>
</div>

<a href="{{ $with([]) }}" id="new-posts" class="new-posts btn btn-danger rounded-pill shadow" hidden></a>
<div id="toast-line" class="toast-line alert alert-dark py-2 px-3 mb-0 shadow" role="status" hidden></div>
@endsection

@push('scripts')
@php
    $feedConfig = [
        'pulse' => route('posts.pulse', $keep),
        'newestId' => $newestId,
        'crawling' => $crawlRunning->isNotEmpty(),
        'messages' => ['buy' => $messages['seller_message'], 'other' => $messages['buyer_message']],
    ];
@endphp
<script id="feed-config" type="application/json">@json($feedConfig)</script>
<script src="/js/feed.js?v={{ @filemtime(public_path('js/feed.js')) }}" defer></script>
@endpush
