{{-- Click-to-open post count picker (<details>, works without JavaScript). Params: $action, $label, $primary (optional). --}}
<details class="crawl-menu" data-menu>
    <summary class="btn {{ ($primary ?? false) ? 'btn-primary' : '' }}">{{ $label }} ▾</summary>
    <div class="sheet">
        <div class="small muted">Số bài mới nhất cần lấy</div>
        <form method="POST" action="{{ $action }}" class="counts">
            @csrf
            @foreach ([20, 50, 100, 200] as $count)
                <button type="submit" name="max_posts" value="{{ $count }}" class="btn">{{ $count }}</button>
            @endforeach
        </form>
        <form method="POST" action="{{ $action }}" class="own">
            @csrf
            <input type="number" name="max_posts" min="1" max="200" required class="input" placeholder="Số khác" aria-label="Số bài">
            <button type="submit" class="btn btn-primary">Crawl</button>
        </form>
    </div>
</details>
