@extends('layouts.app')

@section('title', 'Săn đồ')

@section('content')
@php use App\Support\{PostAnalyzer, PostText}; @endphp
<div class="stack narrow">
    <div>
        <h1>Săn đồ</h1>
        <p class="muted" style="margin-top: .4rem">Khai báo món bạn cần. Mỗi khi crawl có tin mới khớp, tool sẽ báo cho bạn.
            @if ($telegramOn) Telegram: <strong>đã kết nối</strong>.
            @else <a href="{{ route('settings.edit') }}#telegram">Kết nối Telegram</a> để nhận báo trên điện thoại kể cả khi không mở tool. @endif
        </p>
    </div>

    @if ($watches->isNotEmpty())
        <div class="items">
            @foreach ($watches as $item)
                <div class="item @if (! $item->is_active) is-off @endif">
                    <div class="item-main">
                        <span class="item-name">{{ $item->name }}</span> @if (! $item->is_active)<span class="badge">tạm nghỉ</span>@endif
                        <div class="small muted">
                            {{ $item->keywords }}
                            @if ($item->price_max) · đến {{ PostText::price($item->price_max) }}@endif
                            @if ($item->area) · {{ PostAnalyzer::AREAS[$item->area] }}@endif
                            @if ($item->exclude_keywords) · bỏ: {{ $item->exclude_keywords }}@endif
                            @if ($item->hide_shops) · bỏ shop @endif
                        </div>
                    </div>
                    <div class="item-actions">
                        <a href="{{ route('posts.index', ['tab' => 'san', 'watch' => $item->id]) }}" class="btn @if ($item->fresh_count) btn-primary @endif">
                            {{ $item->posts_count }} tin @if ($item->fresh_count)({{ $item->fresh_count }} trong 24h)@endif
                        </a>
                        <a href="{{ route('watches.edit', $item) }}" class="btn">Sửa</a>
                        <form method="POST" action="{{ route('watches.destroy', $item) }}" onsubmit="return confirm('Xoá món này khỏi danh sách săn?')">
                            @csrf @method('DELETE')
                            <button class="btn btn-danger">Xoá</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('watches.store') }}" class="panel stack">
        @csrf
        <h2>Thêm món cần săn</h2>
        @include('watches._form')
        <div><button class="btn btn-primary">Bắt đầu săn</button></div>
    </form>
</div>
@endsection
