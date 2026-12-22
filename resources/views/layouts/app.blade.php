@php
    use App\Support\DisplayTime;
    $asset = fn (string $path) => $path.'?v='.@filemtime(public_path($path));
@endphp
<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#17141c">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') · {{ config('app.name') }}</title>
    <script>document.documentElement.classList.add('js')</script>
    <link rel="preload" href="/fonts/be-vietnam-pro-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/be-vietnam-pro-vietnamese-400-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="stylesheet" href="{{ $asset('/css/app.css') }}">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/icon-180.png">
    <link rel="manifest" href="/manifest.webmanifest" crossorigin="use-credentials">
    @if ($crawlRunning->isNotEmpty() && request()->routeIs('groups.index'))
        {{-- app.js updates the page in place while a crawl runs; this is for browsers without JavaScript. --}}
        <noscript><meta http-equiv="refresh" content="10"></noscript>
    @endif
</head>
<body id="top">
<div class="progress" aria-hidden="true"></div>
<div class="shell">
    <header class="side">
        <a href="{{ route('posts.index') }}" class="brand"><img src="/icon.svg" alt="">FB Monitor</a>
        <nav aria-label="Menu chính">
            <ul class="menu">
                @foreach ([
                    ['posts.index', 'posts.*', 'Tin đăng', 'bag'],
                    ['watches.index', 'watches.*', 'Săn đồ', 'target'],
                    ['groups.index', 'groups.*', 'Groups', 'groups'],
                    ['crawl-runs.index', 'crawl-runs.*', 'Crawl Runs', 'history'],
                    ['settings.edit', 'settings.*', 'Cài đặt', 'settings'],
                ] as [$route, $pattern, $label, $icon])
                    <li><a href="{{ route($route) }}" @if (request()->routeIs($pattern)) aria-current="page" @endif><x-icon :name="$icon"/>{{ $label }}</a></li>
                @endforeach
            </ul>
        </nav>
        {{-- Old data is worth nothing to a buyer: turn the age red once it passes an hour. --}}
        @php $stale = $latestCrawlAt === null || $latestCrawlAt->lt(now()->subHour()); @endphp
        <a href="{{ route('settings.edit') }}" class="latest-crawl" id="latest-crawl"
           title="Lần crawl thành công gần nhất{{ $latestCrawlAt ? ': '.DisplayTime::format($latestCrawlAt) : '' }}">
            @if ($latestCrawlAt)
                <span class="wide">Data mới nhất:</span> <b @class(['stale' => $stale])>{{ DisplayTime::ago($latestCrawlAt) }}</b>
            @else
                Chưa crawl lần nào
            @endif
            <br class="wide"><span class="dot {{ $autoCrawlOn ? 'on' : '' }}"></span>Tự động: {{ $autoCrawlOn ? 'bật' : 'tắt' }}
        </a>
    </header>

    <main>
        <div id="notices">
            @if (session('status'))
                <div class="notice notice-ok" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="notice notice-bad" role="alert">
                    @foreach ($errors->all() as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @endif
            @if ($autoCrawlPaused)
                <div class="notice notice-bad" role="alert">
                    <strong>Tự động crawl đã dừng</strong> vì Facebook chặn phiên đăng nhập: {{ $autoCrawlPaused }}
                    <div>Chạy lại <code>npm run login</code> trong thư mục <code>crawler_mebe</code>, rồi bật lại ở
                        <a href="{{ route('settings.edit') }}">Cài đặt</a>.</div>
                </div>
            @endif
            @include('partials.crawl-notifications')
        </div>

        <div id="page" @if ($crawlRunning->isNotEmpty() && request()->routeIs('groups.index')) data-refresh @endif>
            @yield('content')
        </div>
    </main>
</div>

{{-- Without JavaScript the #top fragment does the scrolling. --}}
<a href="#top" class="scroll-top btn btn-icon" title="Lên đầu trang" aria-label="Lên đầu trang"><x-icon name="up"/></a>
<div id="toast" class="toast" role="status" hidden></div>
<script src="{{ $asset('/js/app.js') }}" defer></script>
@stack('scripts')
</body>
</html>
