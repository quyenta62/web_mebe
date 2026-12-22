<?php

namespace App\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Options changed from the /settings page. Stored in the database so the worker and scheduler see them at once. */
class Settings
{
    private const DEFAULTS = [
        'auto_crawl' => '0',
        'auto_crawl_minutes' => '15',
        'auto_crawl_posts' => '30',
        'quiet_from' => '0',
        'quiet_to' => '6',
        'paused_reason' => null,
        'telegram_token' => null,
        'telegram_chat_id' => null,
        'buyer_message' => 'Mình lấy món này ạ, còn không bạn? Mình chuyển khoản / nhận hàng luôn được.',
        'seller_message' => 'Mình đang có món này ạ, bạn còn cần không? Mình gửi ảnh và giá cho bạn xem nhé.',
    ];

    private const ENCRYPTED = ['telegram_token'];

    public static function get(string $name): ?string
    {
        return self::many([$name])[$name];
    }

    /**
     * Several options in one query.
     *
     * @param  list<string>  $names
     * @return array<string, string|null>
     */
    public static function many(array $names): array
    {
        $stored = DB::table('settings')->whereIn('name', $names)->pluck('value', 'name');

        return array_combine($names, array_map(fn ($name) => self::read($name, $stored[$name] ?? null), $names));
    }

    private static function read(string $name, ?string $value): ?string
    {
        if ($value === null) {
            return self::DEFAULTS[$name] ?? null;
        }
        if (! in_array($name, self::ENCRYPTED, true)) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return null; // APP_KEY changed: ask for the value again.
        }
    }

    public static function int(string $name): int
    {
        return (int) self::get($name);
    }

    /** @param array<string, string|int|bool|null> $values */
    public static function put(array $values): void
    {
        foreach ($values as $name => $value) {
            $value = is_bool($value) ? (string) (int) $value : ($value === null ? null : (string) $value);
            if ($value !== null && in_array($name, self::ENCRYPTED, true)) {
                $value = Crypt::encryptString($value);
            }
            DB::table('settings')->upsert([['name' => $name, 'value' => $value]], ['name'], ['value']);
        }
    }
}
