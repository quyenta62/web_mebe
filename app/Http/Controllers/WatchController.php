<?php

namespace App\Http\Controllers;

use App\Models\Watch;
use App\Services\Alerts\Telegram;
use App\Services\Alerts\WatchMatcher;
use App\Support\KeywordParser;
use App\Support\PostAnalyzer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Săn đồ": the things the user wants to buy. */
class WatchController extends Controller
{
    public function index(Telegram $telegram): View
    {
        return view('watches.index', [
            'watches' => Watch::withCount(['posts', 'posts as fresh_count' => fn ($q) => $q->where('listed_at', '>=', now()->subDay())])->latest('id')->get(),
            'watch' => new Watch(['is_active' => true]),
            'telegramOn' => $telegram->configured(),
        ]);
    }

    public function edit(Watch $watch): View
    {
        return view('watches.edit', ['watch' => $watch]);
    }

    public function store(Request $request, WatchMatcher $matcher): RedirectResponse
    {
        $watch = Watch::create($this->validated($request));
        $count = $matcher->rebuild($watch);

        return redirect()->route('watches.index')->with('status', "Đã thêm \"{$watch->name}\": {$count} tin khớp trong ".WatchMatcher::BACKFILL_DAYS.' ngày qua.');
    }

    public function update(Request $request, Watch $watch, WatchMatcher $matcher): RedirectResponse
    {
        $watch->update($this->validated($request));
        $count = $matcher->rebuild($watch);

        return redirect()->route('watches.index')->with('status', "Đã lưu \"{$watch->name}\": {$count} tin khớp trong ".WatchMatcher::BACKFILL_DAYS.' ngày qua.');
    }

    public function destroy(Watch $watch): RedirectResponse
    {
        $watch->delete();

        return redirect()->route('watches.index')->with('status', "Đã xoá \"{$watch->name}\".");
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'keywords' => ['required', 'string', 'max:500', function ($attribute, $value, $fail) {
                if (KeywordParser::parse($value) === []) {
                    $fail('Nhập ít nhất một từ khoá.');
                }
            }],
            'exclude_keywords' => ['nullable', 'string', 'max:500'],
            'price_max' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'area' => ['nullable', Rule::in(array_keys(PostAnalyzer::AREAS))],
        ], [
            'name.required' => 'Nhập tên món cần săn.',
            'keywords.required' => 'Nhập ít nhất một từ khoá.',
            'price_max.*' => 'Giá tối đa phải là số nghìn đồng, ví dụ 500 = 500k.',
        ]);

        return [
            'price_max' => isset($data['price_max']) ? (int) $data['price_max'] * 1000 : null,
            'hide_shops' => $request->boolean('hide_shops'),
            'is_active' => $request->boolean('is_active'),
        ] + $data + ['exclude_keywords' => null, 'area' => null];
    }
}
