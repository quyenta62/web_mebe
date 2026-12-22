@extends('layouts.app')

@section('title', 'Cài đặt')

@section('content')
@php $perHour = (int) round($activeGroups * 60 / max(1, (int) $values['auto_crawl_minutes'])); @endphp
<div class="stack narrow">
    <h1>Cài đặt</h1>

    <form method="POST" action="{{ route('settings.auto-crawl') }}" class="panel stack">
        @csrf @method('PUT')
        <h2>Tự động crawl</h2>
        <label class="check"><input type="checkbox" role="switch" name="auto_crawl" value="1" @checked($values['auto_crawl'] === '1')>Tự lấy tin mới từ {{ $activeGroups }} group đang bật</label>
        <div class="fields">
            @foreach ([
                ['auto_crawl_minutes', 'Mỗi group cách', 'phút', 5, 240],
                ['auto_crawl_posts', 'Mỗi lần lấy', 'bài', 10, 100],
                ['quiet_from', 'Nghỉ từ', 'giờ', 0, 23],
                ['quiet_to', 'Nghỉ đến', 'giờ', 0, 23],
            ] as [$name, $label, $unit, $min, $max])
                <div class="quarter"><label class="label" for="{{ $name }}">{{ $label }}</label>
                    <div class="unit"><input class="input" type="number" min="{{ $min }}" max="{{ $max }}" required id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $values[$name]) }}"><span>{{ $unit }}</span></div></div>
            @endforeach
        </div>
        <p class="hint" style="margin: 0">Group nhiều tin mới được quét dày gấp đôi, group vắng thì thưa đi. Đặt hai giờ nghỉ bằng nhau nếu không muốn nghỉ.</p>
        <div class="notice notice-warn" style="background: var(--raised)">
            Với cấu hình đang lưu, tài khoản Facebook của bạn sẽ mở khoảng <strong>{{ $perHour }} trang group mỗi giờ</strong>.
            Càng dày càng dễ bị Facebook yêu cầu xác minh hoặc khoá, nên dùng tài khoản phụ.
            Khi Facebook chặn, tool tự dừng và báo cho bạn.
        </div>
        <div><button class="btn btn-primary">Lưu</button></div>
    </form>

    <section class="panel stack" id="telegram">
        <h2>Báo qua Telegram @if ($telegramOn)<span class="badge badge-ok">đã kết nối</span>@endif</h2>
        <p class="muted">Tin khớp Săn đồ được gửi kèm ảnh, giá và nút mở bài. Nội dung tin sẽ đi qua máy chủ Telegram.</p>
        @if (! $telegramOn)
            <ol style="padding-left: 1.3rem">
                <li>Mở Telegram, tìm <strong>@BotFather</strong>, gửi <code>/newbot</code> và làm theo để nhận token.</li>
                <li>Mở con bot vừa tạo, bấm <strong>Start</strong>.</li>
                <li>Dán token vào đây rồi bấm Kết nối.</li>
            </ol>
        @endif
        <div class="row">
            <form method="POST" action="{{ route('settings.telegram') }}" class="row" style="flex: 1 1 18rem; flex-wrap: nowrap">
                @csrf @method('PUT')
                @if (! $telegramOn)
                    <input type="password" name="telegram_token" class="input" autocomplete="off" aria-label="Token của bot" placeholder="{{ $hasToken ? 'Đã lưu token' : '123456789:ABC...' }}">
                @endif
                <button class="btn btn-primary">{{ $telegramOn ? 'Gửi tin thử' : 'Kết nối' }}</button>
            </form>
            @if ($hasToken)
                <form method="POST" action="{{ route('settings.telegram.remove') }}">@csrf @method('DELETE')<button class="btn btn-danger">Gỡ kết nối</button></form>
            @endif
        </div>
    </section>

    <form method="POST" action="{{ route('settings.message') }}" class="panel stack">
        @csrf @method('PUT')
        <h2>Tin nhắn mẫu</h2>
        <p class="muted">Được chép sẵn khi bạn bấm Open Facebook, chỉ cần dán vào Messenger.</p>
        <div><label for="buyer_message" class="label">Hỏi mua (gửi người đang bán)</label>
            <textarea id="buyer_message" name="buyer_message" rows="3" maxlength="500" required class="input">{{ old('buyer_message', $values['buyer_message']) }}</textarea></div>
        <div><label for="seller_message" class="label">Chào bán (gửi người đang tìm mua)</label>
            <textarea id="seller_message" name="seller_message" rows="3" maxlength="500" required class="input">{{ old('seller_message', $values['seller_message']) }}</textarea></div>
        <div><button class="btn btn-primary">Lưu</button></div>
    </form>

    <section class="panel stack">
        <h2>Người bán đã chặn</h2>
        @forelse ($blockedAuthors as $author)
            <form method="POST" action="{{ route('settings.unblock', $author) }}" class="row">
                @csrf @method('DELETE')
                <span>{{ $author->name }}</span><button class="btn push">Bỏ chặn</button>
            </form>
        @empty
            <p class="muted">Chưa chặn ai. Chặn theo tên hiển thị, nên người khác trùng tên cũng bị ẩn.</p>
        @endforelse
    </section>
</div>
@endsection
