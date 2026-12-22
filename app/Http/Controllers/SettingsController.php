<?php

namespace App\Http\Controllers;

use App\Models\BlockedAuthor;
use App\Models\FacebookGroup;
use App\Services\Alerts\Telegram;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function edit(Telegram $telegram): View
    {
        return view('settings.edit', [
            'values' => Settings::many(['auto_crawl', 'auto_crawl_minutes', 'auto_crawl_posts', 'quiet_from', 'quiet_to', 'paused_reason', 'buyer_message', 'seller_message']),
            'activeGroups' => FacebookGroup::active()->count(),
            'telegramOn' => $telegram->configured(),
            // The token itself is never sent to the browser.
            'hasToken' => Settings::get('telegram_token') !== null,
            'blockedAuthors' => BlockedAuthor::orderBy('name')->get(),
        ]);
    }

    public function autoCrawl(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'auto_crawl_minutes' => ['required', 'integer', 'between:5,240'],
            'auto_crawl_posts' => ['required', 'integer', 'between:10,100'],
            'quiet_from' => ['required', 'integer', 'between:0,23'],
            'quiet_to' => ['required', 'integer', 'between:0,23'],
        ]);
        $enabled = $request->boolean('auto_crawl');
        Settings::put($data + ['auto_crawl' => $enabled] + ($enabled ? ['paused_reason' => null] : []));

        return back()->with('status', $enabled ? 'Đã BẬT tự động crawl.' : 'Đã TẮT tự động crawl.');
    }

    /** Saves the bot token, finds the chat the user opened with the bot, and sends a test message. */
    public function telegram(Request $request, Telegram $telegram): RedirectResponse
    {
        $data = $request->validate(['telegram_token' => ['nullable', 'string', 'regex:/^\d{5,15}:[A-Za-z0-9_-]{30,60}$/']], [
            'telegram_token.regex' => 'Token không đúng dạng 123456789:ABC... do @BotFather cấp.',
        ]);
        if (! empty($data['telegram_token'])) {
            Settings::put(['telegram_token' => $data['telegram_token'], 'telegram_chat_id' => null]);
        }
        if (Settings::get('telegram_token') === null) {
            return back()->withErrors('Dán token của bot trước đã.');
        }

        $chatId = Settings::get('telegram_chat_id') ?? $telegram->findChatId();
        if ($chatId === null) {
            return back()->withErrors('Chưa thấy tin nhắn nào gửi cho bot. Mở bot trên Telegram, bấm Start (hoặc nhắn "hi"), rồi bấm lại nút này. Nếu vẫn lỗi, kiểm tra lại token.');
        }
        Settings::put(['telegram_chat_id' => $chatId]);

        return $telegram->send('✅ Đã kết nối. Tin khớp với danh sách <b>Săn đồ</b> sẽ được báo ở đây.')
            ? back()->with('status', 'Đã gửi tin thử. Kiểm tra Telegram của bạn.')
            : back()->withErrors('Telegram từ chối tin thử. Kiểm tra lại token, hoặc gỡ kết nối rồi làm lại.');
    }

    public function removeTelegram(): RedirectResponse
    {
        Settings::put(['telegram_token' => null, 'telegram_chat_id' => null]);

        return back()->with('status', 'Đã gỡ kết nối Telegram.');
    }

    public function message(Request $request): RedirectResponse
    {
        Settings::put($request->validate([
            'buyer_message' => ['required', 'string', 'max:500'],
            'seller_message' => ['required', 'string', 'max:500'],
        ]));

        return back()->with('status', 'Đã lưu tin nhắn mẫu.');
    }

    public function unblock(BlockedAuthor $author): RedirectResponse
    {
        $author->delete();

        return back()->with('status', "Đã bỏ chặn {$author->name}.");
    }
}
