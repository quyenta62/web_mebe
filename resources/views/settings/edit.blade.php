@extends('layouts.app')

@section('title', 'Cài đặt')

@section('content')
@php
    $perHour = (int) round($activeGroups * 60 / max(1, (int) $values['auto_crawl_minutes']));
@endphp
<div style="max-width: 720px" class="mx-auto">
    <h1 class="h4 mb-3">Cài đặt</h1>

    <form method="POST" action="{{ route('settings.auto-crawl') }}" class="card card-body mb-4">
        @csrf @method('PUT')
        <h2 class="h5">Tự động crawl</h2>
        <div class="form-check form-switch fs-5 mb-2">
            <input class="form-check-input" type="checkbox" role="switch" name="auto_crawl" value="1" id="auto_crawl" @checked($values['auto_crawl'] === '1')>
            <label class="form-check-label" for="auto_crawl">Tự lấy tin mới từ {{ $activeGroups }} group đang bật</label>
        </div>
        <div class="row g-3">
            <div class="col-6 col-md-3"><label class="form-label" for="minutes">Mỗi group cách</label>
                <div class="input-group"><input class="form-control" type="number" min="5" max="240" required id="minutes" name="auto_crawl_minutes" value="{{ old('auto_crawl_minutes', $values['auto_crawl_minutes']) }}"><span class="input-group-text">phút</span></div></div>
            <div class="col-6 col-md-3"><label class="form-label" for="posts">Mỗi lần lấy</label>
                <div class="input-group"><input class="form-control" type="number" min="10" max="100" required id="posts" name="auto_crawl_posts" value="{{ old('auto_crawl_posts', $values['auto_crawl_posts']) }}"><span class="input-group-text">bài</span></div></div>
            <div class="col-6 col-md-3"><label class="form-label" for="quiet_from">Nghỉ từ</label>
                <div class="input-group"><input class="form-control" type="number" min="0" max="23" required id="quiet_from" name="quiet_from" value="{{ old('quiet_from', $values['quiet_from']) }}"><span class="input-group-text">giờ</span></div></div>
            <div class="col-6 col-md-3"><label class="form-label" for="quiet_to">đến</label>
                <div class="input-group"><input class="form-control" type="number" min="0" max="23" required id="quiet_to" name="quiet_to" value="{{ old('quiet_to', $values['quiet_to']) }}"><span class="input-group-text">giờ</span></div></div>
        </div>
        <p class="form-text mb-2">Group nhiều tin mới được quét dày gấp đôi, group vắng thì thưa đi. Đặt hai giờ nghỉ bằng nhau nếu không muốn nghỉ.</p>
        <div class="alert alert-warning py-2">
            Với cấu hình đang lưu, tài khoản Facebook của bạn sẽ mở khoảng <strong>{{ $perHour }} trang group mỗi giờ</strong>.
            Càng dày càng dễ bị Facebook yêu cầu xác minh hoặc khoá, nên dùng tài khoản phụ.
            Khi Facebook chặn, tool tự dừng và báo cho bạn.
        </div>
        <div><button class="btn btn-primary">Lưu</button></div>
    </form>

    <div class="card card-body mb-4" id="telegram">
        <h2 class="h5">Báo qua Telegram @if ($telegramOn)<span class="badge text-bg-success">đã kết nối</span>@endif</h2>
        <p class="text-secondary">Tin khớp Săn đồ được gửi kèm ảnh, giá và nút mở bài. Nội dung tin sẽ đi qua máy chủ Telegram.</p>
        @if (! $telegramOn)
            <ol>
                <li>Mở Telegram, tìm <strong>@BotFather</strong>, gửi <code>/newbot</code> và làm theo để nhận token.</li>
                <li>Mở con bot vừa tạo, bấm <strong>Start</strong>.</li>
                <li>Dán token vào đây rồi bấm Kết nối.</li>
            </ol>
        @endif
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('settings.telegram') }}" class="d-flex flex-grow-1 gap-2">
                @csrf @method('PUT')
                @if (! $telegramOn)
                    <input type="password" name="telegram_token" class="form-control" autocomplete="off" aria-label="Token của bot" placeholder="{{ $hasToken ? 'Đã lưu token' : '123456789:ABC...' }}">
                @endif
                <button class="btn btn-primary text-nowrap">{{ $telegramOn ? 'Gửi tin thử' : 'Kết nối' }}</button>
            </form>
            @if ($hasToken)
                <form method="POST" action="{{ route('settings.telegram.remove') }}">@csrf @method('DELETE')<button class="btn btn-outline-danger">Gỡ kết nối</button></form>
            @endif
        </div>
    </div>

    <form method="POST" action="{{ route('settings.message') }}" class="card card-body mb-4">
        @csrf @method('PUT')
        <h2 class="h5">Tin nhắn mẫu</h2>
        <p class="text-secondary">Được chép sẵn khi bạn bấm ⚡ Open Facebook, chỉ cần dán vào Messenger.</p>
        <label for="buyer_message" class="form-label">Hỏi mua (gửi người đang bán)</label>
        <textarea id="buyer_message" name="buyer_message" rows="3" maxlength="500" required class="form-control mb-3">{{ old('buyer_message', $values['buyer_message']) }}</textarea>
        <label for="seller_message" class="form-label">Chào bán (gửi người đang tìm mua)</label>
        <textarea id="seller_message" name="seller_message" rows="3" maxlength="500" required class="form-control mb-2">{{ old('seller_message', $values['seller_message']) }}</textarea>
        <div><button class="btn btn-primary">Lưu</button></div>
    </form>

    <div class="card card-body mb-4">
        <h2 class="h5">Người bán đã chặn</h2>
        @forelse ($blockedAuthors as $author)
            <form method="POST" action="{{ route('settings.unblock', $author) }}" class="d-flex align-items-center justify-content-between border-bottom py-2">
                @csrf @method('DELETE')
                <span>{{ $author->name }}</span><button class="btn btn-sm btn-outline-secondary">Bỏ chặn</button>
            </form>
        @empty
            <p class="text-secondary mb-0">Chưa chặn ai. Chặn theo tên hiển thị, nên người khác trùng tên cũng bị ẩn.</p>
        @endforelse
    </div>
</div>
@endsection
