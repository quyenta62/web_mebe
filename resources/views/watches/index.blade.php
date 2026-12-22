@extends('layouts.app')

@section('title', 'Săn đồ')

@section('content')
<div style="max-width: 860px" class="mx-auto">
    <h1 class="h4">Săn đồ</h1>
    <p class="text-secondary">Khai báo món bạn cần. Mỗi khi crawl có tin mới khớp, tool sẽ báo cho bạn.
        @if ($telegramOn) Telegram: <span class="text-success-emphasis">đã kết nối</span>.
        @else <a href="{{ route('settings.edit') }}#telegram">Kết nối Telegram</a> để nhận báo trên điện thoại kể cả khi không mở tool. @endif
    </p>

    @foreach ($watches as $item)
        <div class="card mb-2 @if (! $item->is_active) opacity-50 @endif">
            <div class="card-body d-flex flex-wrap align-items-center gap-2">
                <div class="me-auto">
                    <div class="fw-semibold">{{ $item->name }} @if (! $item->is_active)<span class="badge text-bg-secondary">tạm nghỉ</span>@endif</div>
                    <div class="small text-secondary">
                        {{ $item->keywords }}
                        @if ($item->price_max) · đến {{ \App\Support\PostText::price($item->price_max) }}@endif
                        @if ($item->area) · {{ \App\Support\PostAnalyzer::AREAS[$item->area] }}@endif
                        @if ($item->exclude_keywords) · bỏ: {{ $item->exclude_keywords }}@endif
                        @if ($item->hide_shops) · bỏ shop @endif
                    </div>
                </div>
                <a href="{{ route('posts.index', ['tab' => 'san', 'watch' => $item->id]) }}" class="btn btn-primary">
                    {{ $item->posts_count }} tin @if ($item->fresh_count)({{ $item->fresh_count }} trong 24h)@endif
                </a>
                <a href="{{ route('watches.edit', $item) }}" class="btn btn-outline-secondary">Sửa</a>
                <form method="POST" action="{{ route('watches.destroy', $item) }}" onsubmit="return confirm('Xoá món này khỏi danh sách săn?')">
                    @csrf @method('DELETE')
                    <button class="btn btn-outline-danger">Xoá</button>
                </form>
            </div>
        </div>
    @endforeach

    <form method="POST" action="{{ route('watches.store') }}" class="card card-body mt-4">
        @csrf
        <h2 class="h5">Thêm món cần săn</h2>
        @include('watches._form')
        <div class="mt-3"><button class="btn btn-primary">Bắt đầu săn</button></div>
    </form>
</div>
@endsection
