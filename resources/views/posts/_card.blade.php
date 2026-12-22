@php
    use App\Models\FacebookPost;
    use App\Support\DisplayTime;
    use App\Support\PostAnalyzer;
    use App\Support\PostText;

    $group = $post->group;
    $images = $post->image_urls ?? [];
    $phone = PostText::phone($post->content);
    $price = $post->priceLabel();
    $authorTotal = $authorPosts[$post->author_name] ?? 0;
    $busyAuthor = $authorTotal >= FacebookPost::BUSY_AUTHOR_POSTS;
    $canBlock = $post->author_name !== null && ! in_array($post->author_name, FacebookPost::ANONYMOUS_AUTHORS, true);
    $wantsToBuy = $post->intent === PostAnalyzer::BUY;
    $saved = in_array($post->user_status, [FacebookPost::SAVED, FacebookPost::BOUGHT], true);
    $bought = $post->user_status === FacebookPost::BOUGHT;
    $gone = $post->user_status === FacebookPost::HIDDEN;
    $isLong = $post->content !== null && (mb_strlen($post->content) > 180 || substr_count($post->content, "\n") > 4);
@endphp
<article class="post" data-post="{{ $post->id }}" data-status="{{ $post->user_status }}" @if ($canBlock) data-author="{{ $post->author_name }}" @endif>
    <div class="post-top">
        {{-- Facebook image URLs expire; a broken photo is removed, and the card falls back to its no-photo layout. --}}
        @if ($images !== [])
            <div class="strip">
                @foreach ($images as $index => $url)
                    <a href="{{ $post->post_url ? route('posts.open', $post) : $url }}" target="_blank" rel="noopener noreferrer" class="shot">
                        <img src="{{ $url }}" alt="Ảnh {{ $index + 1 }} của tin" loading="lazy" decoding="async" referrerpolicy="no-referrer" onerror="this.parentElement.remove()">
                    </a>
                @endforeach
            </div>
        @endif
        <span class="new-badge badge badge-new d-none">MỚI</span>
        @if ($price)<span class="tag">{{ $price }}</span>@endif
        {{-- Facebook sends no date for some posts: say when the tool first saw them instead. --}}
        <span class="age" title="{{ DisplayTime::format($post->posted_at) }}">{{ $post->posted_at ? '' : 'thấy ' }}{{ DisplayTime::ago($post->listed_at) }}</span>
        @if (count($images) > 1)<span class="shots">{{ count($images) }} ảnh</span>@endif
    </div>

    <div class="post-body">
        <div class="row tags">
            @if ($wantsToBuy)<span class="badge badge-want">Cần mua</span>@endif
            @if ($post->area)<span class="badge">{{ PostAnalyzer::AREAS[$post->area] }}</span>@endif
            @foreach (array_slice($post->categories ?? [], 0, 3) as $category)
                @if (isset(PostAnalyzer::CATEGORIES[$category]))<span class="badge">{{ PostAnalyzer::CATEGORIES[$category] }}</span>@endif
            @endforeach
            @if ($post->is_shop || $busyAuthor)
                <span class="badge muted" title="{{ $busyAuthor ? "Đã đăng {$authorTotal} tin khác nhau trong 30 ngày" : 'Lời văn giống tin của shop' }}">Có vẻ là shop</span>
            @endif
            <span class="checked-badge badge badge-ok @if (! $post->checked_at) d-none @endif"
                  title="{{ $post->checked_at ? 'Mở lần đầu lúc '.DisplayTime::format($post->checked_at) : 'Vừa mở' }}">✓ Đã check</span>
        </div>

        @if ($post->content !== null)
            <p class="post-content @if ($isLong) is-long @endif">{{ $post->content }}</p>
            @if ($isLong)<button type="button" class="link-btn expand" aria-expanded="false">Xem thêm</button>@endif
        @elseif ($images === [])
            <p class="muted">(không có nội dung chữ)</p>
        @endif

        @if ($phone)
            <div class="row">
                <a href="tel:{{ $phone }}" class="chip"><x-icon name="phone" style="margin-right: .4rem"/>{{ $phone }}</a>
                <a href="https://zalo.me/{{ $phone }}" target="_blank" rel="noopener noreferrer" class="chip"><x-icon name="chat" style="margin-right: .4rem"/>Zalo</a>
            </div>
        @endif

        <div class="byline">
            {{ $post->author_name ?? 'Không rõ tác giả' }}@if ($authorTotal > 1) ({{ $authorTotal }} tin/30 ngày)@endif
            @if ($canBlock)
                · <form method="POST" action="{{ route('posts.block-author', $post) }}" class="js-block" onsubmit="return confirm('Ẩn mọi tin của người này?')">@csrf<button class="link-btn" title="Ẩn mọi tin của {{ $post->author_name }}">Chặn</button></form>
            @endif
            <br>{{ $group?->name ?? $group?->facebook_group_id ?? '—' }}
            @if ($group?->trashed())<span class="badge">đã xoá</span>@endif
            @if ($post->posted_at) · {{ DisplayTime::format($post->posted_at) }}@endif
        </div>
    </div>

    <div class="actions">
        @if ($post->post_url)
            {{-- The seller gets the first message from whoever is fastest: copy it on the way to the post. --}}
            <a href="{{ route('posts.open', $post) }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary js-copy-open" data-intent="{{ $post->intent }}"
               title="Chép sẵn tin nhắn {{ $wantsToBuy ? 'chào bán' : 'hỏi mua' }} rồi mở bài trên Facebook"><x-icon name="bolt"/>Open Facebook</a>
        @endif
        <form method="POST" action="{{ route('posts.status', $post) }}" class="js-status">
            @csrf
            <button name="status" data-role="bought" value="{{ $bought ? FacebookPost::SAVED : FacebookPost::BOUGHT }}" class="btn btn-icon @if ($bought) is-on @endif"
                    aria-label="Đã mua" title="Đã mua" aria-pressed="{{ $bought ? 'true' : 'false' }}" @if (! $saved) hidden @endif><x-icon name="check"/></button>
            <button name="status" data-role="save" value="{{ $saved ? '' : FacebookPost::SAVED }}" class="btn btn-icon @if ($saved) is-on @endif"
                    aria-label="Lưu" title="Lưu" aria-pressed="{{ $saved ? 'true' : 'false' }}"><x-icon name="star"/></button>
            @if ($gone)
                <button name="status" data-role="unhide" value="" class="btn btn-icon" aria-label="Hiện lại" title="Hiện lại"><x-icon name="show"/></button>
            @else
                <button name="status" data-role="hide" value="{{ FacebookPost::HIDDEN }}" class="btn btn-icon" aria-label="Bỏ qua" title="Bỏ qua"><x-icon name="hide"/></button>
            @endif
        </form>
    </div>
</article>
