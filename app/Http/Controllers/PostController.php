<?php

namespace App\Http\Controllers;

use App\Enums\CrawlRunStatus;
use App\Models\BlockedAuthor;
use App\Models\CrawlRun;
use App\Models\FacebookGroup;
use App\Models\FacebookPost;
use App\Models\Watch;
use App\Support\KeywordParser;
use App\Support\PostAnalyzer;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\MessageBag;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PostController extends Controller
{
    private const PER_PAGE = 50;

    public const TABS = ['ban' => 'Đang bán', 'mua' => 'Đang mua', 'san' => 'Săn được', 'luu' => 'Đã lưu', 'tat-ca' => 'Tất cả', 'an' => 'Đã ẩn'];

    public function index(Request $request): View
    {
        [$query, $filters, $keywords, $errors] = $this->filtered($request);

        $posts = $query->with('group')
            ->orderByDesc('listed_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('posts.index', [
            'posts' => $posts,
            'keywords' => $keywords,
            'groups' => FacebookGroup::withTrashed()->orderBy('name')->get(['id', 'name', 'facebook_group_id', 'is_active', 'deleted_at']),
            'watches' => Watch::orderBy('name')->get(['id', 'name', 'is_active']),
            'filters' => $request->only(['keyword', 'group', 'date_from', 'date_to', 'category', 'area', 'price_max', 'hide_shops', 'unread', 'watch']),
            'tab' => $filters['tab'],
            'filterErrors' => $errors,
            'authorPosts' => $this->authorPostCounts($posts->getCollection()),
            'messages' => Settings::many(['buyer_message', 'seller_message']),
            // Newer posts than this one are "new" for the live check of this page.
            'newestId' => (int) FacebookPost::max('id'),
        ]);
    }

    /** Polled by the open page: how many posts arrived for its filters, and which ones match a watch. */
    public function pulse(Request $request): JsonResponse
    {
        $after = max(0, (int) $request->integer('after'));
        [$query] = $this->filtered($request);
        $alerts = FacebookPost::query()->where('id', '>', $after)->has('watches')->with('watches')
            ->withoutRepeatedContent()->worthShowing()->latest('id')->limit(5)->get();

        return response()->json([
            'new' => $query->where('facebook_posts.id', '>', $after)->count(),
            'newest_id' => (int) FacebookPost::max('id'),
            'crawling' => CrawlRun::whereIn('status', [CrawlRunStatus::Pending, CrawlRunStatus::Running])->where('created_at', '>', now()->subHour())->exists(),
            'alerts' => $alerts->map(fn (FacebookPost $post) => [
                'id' => $post->id,
                'title' => trim('🔔 '.$post->watches->pluck('name')->implode(', ').' '.($post->priceLabel() ? '· '.$post->priceLabel() : '')),
                'text' => Str::limit((string) $post->content, 140),
                'url' => $post->post_url ? route('posts.open', $post) : route('posts.index', ['tab' => 'san']),
            ]),
        ]);
    }

    /**
     * "Open Facebook": remember that the post was checked, then go to it. Only the post's own
     * stored Facebook URL is used, so this cannot redirect anywhere else.
     */
    public function open(FacebookPost $post): RedirectResponse
    {
        $url = (string) $post->post_url;
        abort_unless(preg_match('#^https://(www\.|m\.|web\.)?facebook\.com/#', $url) === 1, 404);

        // Keep the first time; toBase() so the crawler's updated_at is not touched.
        FacebookPost::whereKey($post->id)->whereNull('checked_at')->toBase()->update(['checked_at' => now()]);

        return redirect()->away($url);
    }

    /** Save, hide or mark as bought; an empty status undoes it. */
    public function status(Request $request, FacebookPost $post): JsonResponse|RedirectResponse
    {
        $status = $request->validate([
            'status' => ['nullable', Rule::in([FacebookPost::SAVED, FacebookPost::HIDDEN, FacebookPost::BOUGHT])],
        ])['status'] ?? null;
        FacebookPost::whereKey($post->id)->toBase()->update(['user_status' => $status]);

        return $request->expectsJson() ? response()->json(['status' => $status]) : back();
    }

    public function blockAuthor(Request $request, FacebookPost $post): JsonResponse|RedirectResponse
    {
        abort_if($post->author_name === null || in_array($post->author_name, FacebookPost::ANONYMOUS_AUTHORS, true), 422, 'Không thể chặn người đăng ẩn danh.');
        BlockedAuthor::firstOrCreate(['name' => $post->author_name]);

        return $request->expectsJson() ? response()->json(['blocked' => $post->author_name])
            : back()->with('status', "Đã chặn người bán {$post->author_name}. Bỏ chặn ở trang Cài đặt.");
    }

    /** @return array{0: Builder<FacebookPost>, 1: array<string, mixed>, 2: list<string>, 3: MessageBag} */
    private function filtered(Request $request): array
    {
        $validator = Validator::make($request->query(), [
            'tab' => ['nullable', Rule::in(array_keys(self::TABS))],
            'keyword' => ['nullable', 'string', 'max:500'],
            'group' => ['nullable', 'integer', 'exists:facebook_groups,id'],
            'watch' => ['nullable', 'integer', 'exists:watches,id'],
            'category' => ['nullable', Rule::in(array_keys(PostAnalyzer::CATEGORIES))],
            'area' => ['nullable', Rule::in(array_keys(PostAnalyzer::AREAS))],
            'price_max' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ], [
            'date_from.date_format' => 'Từ ngày không hợp lệ (định dạng YYYY-MM-DD).',
            'date_to.date_format' => 'Đến ngày không hợp lệ (định dạng YYYY-MM-DD).',
            'date_to.after_or_equal' => '"Đến ngày" phải sau hoặc bằng "Từ ngày".',
            'group.exists' => 'Group không tồn tại.',
            'price_max.*' => 'Giá tối đa phải là số nghìn đồng, ví dụ 500 = 500k.',
        ]);
        // A filter page never redirects: invalid fields are ignored and reported.
        $filters = $validator->valid();
        $errors = $validator->errors();
        $filters['tab'] = $filters['tab'] ?? 'ban';

        $keywords = KeywordParser::parse($filters['keyword'] ?? null);
        if (count($keywords) > KeywordParser::MAX_KEYWORDS) {
            $errors->add('keyword', 'Chỉ dùng '.KeywordParser::MAX_KEYWORDS.' keyword đầu tiên.');
            $keywords = array_slice($keywords, 0, KeywordParser::MAX_KEYWORDS);
        }

        $timezone = config('monitor.display_timezone');
        $from = isset($filters['date_from']) ? CarbonImmutable::parse($filters['date_from'], $timezone)->startOfDay() : null;
        $toExclusive = isset($filters['date_to']) ? CarbonImmutable::parse($filters['date_to'], $timezone)->addDay()->startOfDay() : null;
        $tab = $filters['tab'];

        $query = FacebookPost::query()
            ->when($filters['group'] ?? null, fn ($query, $groupId) => $query->where('facebook_group_id', $groupId))
            ->when($filters['category'] ?? null, fn ($query, $category) => $query->whereJsonContains('categories', $category))
            ->when($filters['area'] ?? null, fn ($query, $area) => $query->where('area', $area))
            ->when($filters['price_max'] ?? null, fn ($query, $price) => $query->where('price_min', '<=', (int) $price * 1000))
            ->when($request->boolean('hide_shops'), fn ($query) => $query->fromParents())
            ->when($request->boolean('unread'), fn ($query) => $query->whereNull('checked_at'))
            ->postedBetween($from, $toExclusive)
            ->containingAnyKeyword($keywords);

        // The user's own lists show exactly what was put there; the others drop hidden and repeated posts.
        match ($tab) {
            'luu' => $query->whereIn('user_status', [FacebookPost::SAVED, FacebookPost::BOUGHT]),
            'an' => $query->where('user_status', FacebookPost::HIDDEN),
            default => $query->worthShowing()
                ->where(fn ($q) => $q->whereNull('user_status')->orWhere('user_status', '!=', FacebookPost::HIDDEN))
                ->withoutRepeatedContent(isset($filters['group']) ? (int) $filters['group'] : null, $from, $toExclusive),
        };
        if ($tab === 'ban') {
            $query->where('intent', PostAnalyzer::SELL);
        } elseif ($tab === 'mua') {
            $query->where('intent', PostAnalyzer::BUY);
        } elseif ($tab === 'san') {
            $query->whereHas('watches', fn ($q) => $q->when($filters['watch'] ?? null, fn ($w, $id) => $w->where('watches.id', $id)));
        }

        return [$query, $filters, $keywords, $errors];
    }

    /**
     * Different posts per author in the last 30 days, to tell a dealer from a parent.
     *
     * @param  Collection<int, FacebookPost>  $posts
     * @return Collection<string, int>
     */
    private function authorPostCounts(Collection $posts): Collection
    {
        $names = $posts->pluck('author_name')->filter()->unique()->diff(FacebookPost::ANONYMOUS_AUTHORS);

        return $names->isEmpty() ? collect() : FacebookPost::whereIn('author_name', $names)
            ->where('listed_at', '>=', now()->subDays(30))
            ->groupBy('author_name')
            ->selectRaw('author_name, count(distinct content_hash) as total')
            ->pluck('total', 'author_name');
    }
}
