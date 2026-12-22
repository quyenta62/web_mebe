@extends('layouts.app')

@section('title', $tab === 'mua' ? 'Tin cần mua' : 'Tin bán')

@section('content')
@php
    use App\Support\PostAnalyzer;
    use App\Support\PostText;

    $activeGroupCount = $groups->filter(fn ($group) => $group->is_active && ! $group->trashed())->count();
    // Links that change one filter keep the others (and go back to page 1).
    $keep = array_filter(request()->only(['tab', 'keyword', 'group', 'watch', 'category', 'area', 'price_max', 'hide_shops', 'unread', 'date_from', 'date_to']), fn ($value) => is_string($value) && $value !== '');
    $with = fn (array $changes) => route('posts.index', array_filter($changes + $keep, fn ($value) => $value !== null));
    $value = fn (string $name) => is_string($filters[$name] ?? null) ? $filters[$name] : '';
    $advanced = count(array_filter([$value('group'), $value('date_from'), $value('date_to')], fn ($v) => $v !== ''));
    $anyFilter = array_diff_key($keep, ['tab' => 1]) !== [];
    $feedConfig = [
        'pulse' => route('posts.pulse', $keep),
        'newestId' => $newestId,
        'crawling' => $crawlRunning->isNotEmpty(),
        'messages' => ['buy' => $messages['seller_message'], 'other' => $messages['buyer_message']],
    ];
@endphp
{{-- feed.js replaces #feed when a tab, filter or page changes, so nothing outside it goes stale. --}}
<div id="feed">
    <div class="head" id="feed-head">
        <h1>{{ $tab === 'mua' ? 'Tin cần mua' : 'Tin bán' }}</h1>
        <button type="button" class="btn" id="alert-toggle" aria-label="Báo tin mới" hidden><x-icon name="bell"/><span class="wide"></span></button>
        @if ($crawlRunning->isNotEmpty())
            <button type="button" class="btn btn-primary" disabled><x-icon name="refresh" class="spin"/>Đang tải dữ liệu…</button>
        @elseif ($activeGroupCount === 0)
            <button type="button" class="btn btn-primary" disabled title="Không có group active"><x-icon name="refresh"/>Tải dữ liệu mới</button>
        @else
            {{-- Crawls the 20 most recent posts of every active group, then comes back here with the same filters. --}}
            <form method="POST" action="{{ route('groups.crawl-all') }}" data-swap>
                @csrf
                <input type="hidden" name="max_posts" value="20">
                <input type="hidden" name="return_to" value="{{ request()->getRequestUri() }}">
                <button type="submit" class="btn btn-primary" title="Lấy 20 bài mới nhất của {{ $activeGroupCount }} group đang active"><x-icon name="refresh"/>Tải dữ liệu mới</button>
            </form>
        @endif
    </div>

    <nav aria-label="Loại tin">
        <ul class="tabs scroller">
            @foreach (\App\Http\Controllers\PostController::TABS as $key => $label)
                <li><a @if ($tab === $key) aria-current="page" @endif href="{{ $with(['tab' => $key === 'ban' ? null : $key, 'watch' => null]) }}">{{ $label }}</a></li>
            @endforeach
        </ul>
    </nav>

    <form method="GET" action="{{ route('posts.index') }}" class="filters" id="filters">
        @if ($tab !== 'ban')<input type="hidden" name="tab" value="{{ $tab }}">@endif
        @if ($value('watch') !== '')<input type="hidden" name="watch" value="{{ $value('watch') }}">@endif
        <div class="search">
            <div class="field">
                <x-icon name="search"/>
                <input name="keyword" type="search" enterkeyhint="search" maxlength="500" value="{{ $value('keyword') }}" aria-label="Từ khoá"
                       placeholder="combi, xe đẩy, spectra" aria-describedby="keyword-help"
                       title="Dấu phẩy = hoặc. Không phân biệt hoa thường, có phân biệt dấu."
                       class="input @if ($filterErrors->has('keyword')) is-invalid @endif">
                <span id="keyword-help" class="sr">Phân cách bằng dấu phẩy, khớp bất kỳ từ khoá nào. Phải gõ đúng dấu.</span>
            </div>
            <button type="submit" class="sr" tabindex="-1">Tìm</button>
            <details class="more-filters" data-menu>
                <summary class="btn"><x-icon name="filter"/><span class="wide">Group, ngày</span>@if ($advanced)<span class="badge badge-new">{{ $advanced }}</span>@endif<span class="sr">Lọc theo group, ngày</span></summary>
                <div class="sheet stack">
                    <div><label class="label" for="group">Group</label>
                        <select id="group" name="group" class="input @if ($filterErrors->has('group')) is-invalid @endif">
                            <option value="">Tất cả group</option>
                            @foreach ($groups as $group)
                                <option value="{{ $group->id }}" @selected($value('group') === (string) $group->id)>{{ $group->name ?? $group->facebook_group_id }}{{ $group->trashed() ? ' (đã xoá)' : '' }}</option>
                            @endforeach
                        </select></div>
                    <div class="fields">
                        <div class="half"><label class="label" for="date_from">Từ ngày</label>
                            <input id="date_from" name="date_from" type="date" value="{{ $value('date_from') }}" class="input @if ($filterErrors->has('date_from')) is-invalid @endif"></div>
                        <div class="half"><label class="label" for="date_to">Đến ngày</label>
                            <input id="date_to" name="date_to" type="date" value="{{ $value('date_to') }}" class="input @if ($filterErrors->has('date_to')) is-invalid @endif"></div>
                    </div>
                    <button type="submit" class="btn btn-primary">Xem kết quả</button>
                </div>
            </details>
        </div>
        <div class="scroller">
            <select name="price_max" aria-label="Giá tối đa" data-autosubmit class="chip-select @if ($value('price_max') !== '') is-on @endif">
                <option value="">Mọi giá</option>
                @foreach (collect([100, 200, 300, 500, 1000, 2000, 5000])->push((int) $value('price_max'))->filter()->unique()->sort() as $thousand)
                    <option value="{{ $thousand }}" @selected($value('price_max') === (string) $thousand)>Đến {{ PostText::price($thousand * 1000) }}</option>
                @endforeach
            </select>
            <select name="category" aria-label="Loại đồ" data-autosubmit class="chip-select @if ($value('category') !== '') is-on @endif">
                <option value="">Mọi loại đồ</option>
                @foreach (PostAnalyzer::CATEGORIES as $key => $label)<option value="{{ $key }}" @selected($value('category') === $key)>{{ $label }}</option>@endforeach
            </select>
            <select name="area" aria-label="Khu vực" data-autosubmit class="chip-select @if ($value('area') !== '') is-on @endif">
                <option value="">Mọi nơi</option>
                @foreach (PostAnalyzer::AREAS as $key => $label)<option value="{{ $key }}" @selected($value('area') === $key)>{{ $label }}</option>@endforeach
            </select>
            <label class="chip"><input type="checkbox" name="hide_shops" value="1" data-autosubmit @checked(request()->boolean('hide_shops'))>Ẩn shop</label>
            <label class="chip"><input type="checkbox" name="unread" value="1" data-autosubmit @checked(request()->boolean('unread'))>Chưa mở</label>
        </div>
    </form>

    @if ($tab === 'san')
        <div class="scroller" style="margin-bottom: 1rem">
            @forelse ($watches as $watch)
                @php $on = $value('watch') === (string) $watch->id; @endphp
                <a href="{{ $with(['watch' => $on ? null : $watch->id]) }}" class="chip @if ($on) is-on @endif" @if ($on) aria-current="true" @endif>{{ $watch->name }}</a>
            @empty
                <span class="muted">Bạn chưa khai báo món nào cần săn. <a href="{{ route('watches.index') }}">Thêm món đầu tiên</a></span>
            @endforelse
        </div>
    @endif

    <div id="results">
        @foreach ($filterErrors->all() as $message)
            <div class="notice notice-warn" style="margin-bottom: 1rem">{{ $message }} Bộ lọc này đang bị bỏ qua.</div>
        @endforeach
        <div class="count">
            <span class="muted small">
                @if ($posts->total() > 0)
                    Hiển thị {{ $posts->firstItem() }}–{{ $posts->lastItem() }} / {{ number_format($posts->total()) }} posts
                @else
                    0 posts
                @endif
                @if ($anyFilter) · <a href="{{ route('posts.index', $tab === 'ban' ? [] : ['tab' => $tab]) }}">Bỏ lọc</a>@endif
                @if ($value('price_max') !== '' || $value('area') !== '')<br>Lọc giá hoặc khu vực chỉ hiện tin có ghi rõ thông tin đó.@endif
            </span>
            {{ $posts->onEachSide(1)->links('partials.pagination') }}
        </div>

        @if ($posts->isEmpty())
            <div class="panel empty">
                <p>Không có bài viết nào phù hợp.</p>
                @if (in_array($tab, ['ban', 'mua'], true))<a href="{{ $with(['tab' => 'tat-ca']) }}" class="btn">Tìm cả trong tin chưa phân loại</a>@endif
            </div>
        @else
            <div class="posts">
                @foreach ($posts as $post)
                    @include('posts._card', ['post' => $post])
                @endforeach
            </div>
            <div class="bottom-pager">{{ $posts->onEachSide(1)->links('partials.pagination') }}</div>
        @endif
    </div>
    <a href="{{ $with([]) }}" id="new-posts" class="new-posts btn btn-primary" hidden></a>
    <script id="feed-config" type="application/json">@json($feedConfig)</script>
</div>

<dialog class="viewer" id="viewer" aria-label="Ảnh của tin">
    <header><span id="viewer-count" aria-live="polite"></span>
        <button type="button" class="btn btn-icon" data-close aria-label="Đóng"><x-icon name="close"/></button></header>
    <div class="reel"></div>
    <button type="button" class="btn btn-icon step prev" aria-label="Ảnh trước"><x-icon name="left"/></button>
    <button type="button" class="btn btn-icon step next" aria-label="Ảnh sau"><x-icon name="right"/></button>
    <footer></footer>
</dialog>
@endsection

@push('scripts')
<script src="{{ '/js/feed.js?v='.@filemtime(public_path('js/feed.js')) }}" defer></script>
@endpush
