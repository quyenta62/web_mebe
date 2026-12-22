@php
    use App\Models\FacebookPost;
    use App\Support\DisplayTime;
    use App\Support\PostAnalyzer;
    use App\Support\PostText;

    $group = $post->group;
    $groupName = $group?->name ?? $group?->facebook_group_id ?? '—';
    $images = $post->image_urls ?? [];
    $shown = array_slice($images, 0, 4);
    $hidden = count($images) - count($shown);
    $phone = PostText::phone($post->content);
    $price = $post->priceLabel();
    $authorTotal = $authorPosts[$post->author_name] ?? 0;
    $busyAuthor = $authorTotal >= FacebookPost::BUSY_AUTHOR_POSTS;
    $canBlock = $post->author_name !== null && ! in_array($post->author_name, FacebookPost::ANONYMOUS_AUTHORS, true);
    // The server records the check when the link opens; this only shows the label right away in this tab.
    $markChecked = "this.closest('article').querySelector('.checked-badge').classList.remove('d-none')";
@endphp
<article class="card mb-3 shadow-sm" data-post="{{ $post->id }}" data-status="{{ $post->user_status }}">
    <div class="card-body pb-2">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <span class="new-badge badge text-bg-danger d-none">MỚI</span>
            @if ($price)<span class="post-price">{{ $price }}</span>@endif
            @if ($post->area)<span class="badge text-bg-info">{{ PostAnalyzer::AREAS[$post->area] }}</span>@endif
            @if ($post->intent === PostAnalyzer::BUY)<span class="badge text-bg-warning">Cần mua</span>@endif
            @if ($post->is_shop || $busyAuthor)
                <span class="badge text-bg-secondary" title="{{ $busyAuthor ? "Đã đăng {$authorTotal} tin khác nhau trong 30 ngày" : 'Lời văn giống tin của shop' }}">Có vẻ là shop</span>
            @endif
            @foreach ($post->categories ?? [] as $category)
                @if (isset(PostAnalyzer::CATEGORIES[$category]) && $loop->index < 3)<span class="badge bg-body-secondary text-body border">{{ PostAnalyzer::CATEGORIES[$category] }}</span>@endif
            @endforeach
            <span class="ms-auto small fw-semibold" title="{{ DisplayTime::format($post->posted_at) }}">
                {{-- Facebook sends no date for some posts: say when the tool first saw them instead. --}}
                {{ $post->posted_at ? '' : 'thấy ' }}{{ DisplayTime::ago($post->listed_at) }}
            </span>
        </div>

        @if ($post->content === null)
            @if ($images === [])<p class="text-secondary mb-1">(không có nội dung chữ)</p>@endif
        @elseif (mb_strlen($post->content) <= 600)
            <p class="post-content mb-1">{{ $post->content }}</p>
        @else
            <details class="mb-1">
                <summary class="post-content list-unstyled">{{ mb_substr($post->content, 0, 600) }}… <span class="text-primary">Xem thêm</span></summary>
                <p class="post-content mb-0">{{ mb_substr($post->content, 600) }}</p>
            </details>
        @endif

        <div class="small text-secondary">
            {{ $post->author_name ?? 'Không rõ tác giả' }}@if ($authorTotal > 1) ({{ $authorTotal }} tin/30 ngày)@endif ·
            {{ $groupName }}
            @if ($group?->trashed())<span class="badge text-bg-secondary">đã xoá</span>@endif
            ·
            @if ($post->post_url)
                <a href="{{ route('posts.open', $post) }}" target="_blank" rel="noopener noreferrer" class="text-secondary" onclick="{{ $markChecked }}">{{ DisplayTime::format($post->posted_at) }}</a>
            @else
                {{ DisplayTime::format($post->posted_at) }}
            @endif
            <span class="checked-badge badge text-bg-success ms-1 @if (! $post->checked_at) d-none @endif"
                  title="{{ $post->checked_at ? 'Mở lần đầu lúc '.DisplayTime::format($post->checked_at) : 'Vừa mở' }}">✓ Đã check</span>
        </div>
    </div>

    @if ($shown !== [])
        {{-- Facebook image URLs expire; a broken image is hidden instead of showing an icon. --}}
        <div class="post-images count-{{ count($shown) }}">
            @foreach ($shown as $index => $url)
                <a href="{{ $post->post_url ? route('posts.open', $post) : $url }}" target="_blank" rel="noopener noreferrer" class="post-image"
                   @if ($post->post_url) onclick="{{ $markChecked }}" @endif>
                    <img src="{{ $url }}" alt="Ảnh {{ $index + 1 }} của bài viết" loading="lazy" decoding="async"
                         referrerpolicy="no-referrer" onerror="this.parentElement.style.display='none'">
                    @if ($loop->last && $hidden > 0)<span class="more">+{{ $hidden }}</span>@endif
                </a>
            @endforeach
        </div>
    @endif

    <div class="card-footer bg-transparent post-actions">
        @if ($post->post_url)
            {{-- The seller gets the first message from whoever is fastest: copy it on the way to the post. --}}
            <a href="{{ route('posts.open', $post) }}" target="_blank" rel="noopener noreferrer" class="btn btn-primary js-copy-open" data-intent="{{ $post->intent }}"
               title="Chép sẵn tin nhắn {{ $post->intent === PostAnalyzer::BUY ? 'chào bán' : 'hỏi mua' }} rồi mở bài trên Facebook" onclick="{{ $markChecked }}">⚡ Open Facebook</a>
        @endif
        @if ($phone)
            <a href="tel:{{ $phone }}" class="btn btn-outline-success">📞 {{ $phone }}</a>
            <a href="https://zalo.me/{{ $phone }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline-success">Zalo</a>
        @endif
        <form method="POST" action="{{ route('posts.status', $post) }}" class="js-status">
            @csrf
            @php $saved = in_array($post->user_status, [FacebookPost::SAVED, FacebookPost::BOUGHT], true); @endphp
            <button name="status" value="{{ $saved ? '' : FacebookPost::SAVED }}" class="btn {{ $saved ? 'btn-warning' : 'btn-outline-secondary' }}" data-role="save">{{ $saved ? '★ Đã lưu' : '☆ Lưu' }}</button>
            @if ($post->user_status === FacebookPost::HIDDEN)
                <button name="status" value="" class="btn btn-outline-secondary" data-role="unhide">Hiện lại</button>
            @else
                <button name="status" value="{{ FacebookPost::HIDDEN }}" class="btn btn-outline-secondary" data-role="hide">Bỏ qua</button>
            @endif
            @if ($saved)
                <button name="status" value="{{ $post->user_status === FacebookPost::BOUGHT ? FacebookPost::SAVED : FacebookPost::BOUGHT }}"
                        class="btn {{ $post->user_status === FacebookPost::BOUGHT ? 'btn-success' : 'btn-outline-secondary' }}" data-role="bought">{{ $post->user_status === FacebookPost::BOUGHT ? '✓ Đã mua' : 'Đã mua?' }}</button>
            @endif
        </form>
        @if ($canBlock)
            <form method="POST" action="{{ route('posts.block-author', $post) }}" onsubmit="return confirm('Ẩn mọi tin của người bán này?')">
                @csrf
                <button class="btn btn-outline-secondary" title="Ẩn mọi tin của {{ $post->author_name }}">Chặn</button>
            </form>
        @endif
        @if (count($images) > 0)<span class="text-secondary small ms-auto">{{ count($images) }} ảnh</span>@endif
    </div>
</article>
