<?php

namespace App\Services\Alerts;

use App\Support\Settings;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Sends messages through the user's own Telegram bot. Does nothing until it is set up in /settings. */
class Telegram
{
    public function configured(): bool
    {
        return Settings::get('telegram_token') !== null && Settings::get('telegram_chat_id') !== null;
    }

    public function send(string $html, ?string $photoUrl = null, ?string $buttonUrl = null): bool
    {
        if (! $this->configured()) {
            return false;
        }

        $common = ['chat_id' => Settings::get('telegram_chat_id'), 'parse_mode' => 'HTML'];
        if ($buttonUrl !== null) {
            $common['reply_markup'] = json_encode(['inline_keyboard' => [[['text' => '⚡ Mở bài trên Facebook', 'url' => $buttonUrl]]]]);
        }

        // The photo helps to decide at a glance, but Telegram may fail to fetch it: fall back to text.
        return ($photoUrl !== null && $this->call('sendPhoto', $common + ['photo' => $photoUrl, 'caption' => $html]) !== null)
            || $this->call('sendMessage', $common + ['text' => $html, 'disable_web_page_preview' => true]) !== null;
    }

    /** The chat that most recently wrote to the bot. */
    public function findChatId(): ?string
    {
        $updates = $this->call('getUpdates', []) ?? [];
        $ids = array_filter(array_map(fn ($update) => $update['message']['chat']['id'] ?? null, $updates));

        return $ids === [] ? null : (string) end($ids);
    }

    private function call(string $method, array $params): ?array
    {
        $token = Settings::get('telegram_token');
        if ($token === null) {
            return null;
        }

        try {
            $response = Http::timeout(8)->connectTimeout(4)->asForm()->post("https://api.telegram.org/bot{$token}/{$method}", $params);
        } catch (ConnectionException) {
            // The exception message holds the URL, and with it the token: never log it.
            Log::warning('Telegram is unreachable', ['method' => $method]);

            return null;
        }
        if (! $response->json('ok')) {
            Log::warning('Telegram refused a request', ['method' => $method, 'reason' => $response->json('description')]);

            return null;
        }

        return (array) $response->json('result');
    }
}
