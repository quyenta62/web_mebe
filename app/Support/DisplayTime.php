<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * The one date/time format of the UI, e.g. "10:30:00 07/10/2026" (display timezone).
 * Timestamps are stored in UTC and converted here.
 */
class DisplayTime
{
    public const FORMAT = 'H:i:s d/m/Y';

    /** Formats a UTC timestamp in the display timezone; '—' when empty. */
    public static function format(?CarbonInterface $time): string
    {
        return $time?->copy()->setTimezone(config('monitor.display_timezone'))->format(self::FORMAT) ?? '—';
    }

    /** "5 phút trước" for the last 24 hours, then the short date: age is what matters to a buyer. */
    public static function ago(?CarbonInterface $time): string
    {
        if ($time === null) {
            return '—';
        }
        $minutes = (int) floor($time->diffInMinutes(now(), true));

        return match (true) {
            $minutes < 1 => 'vừa xong',
            $minutes < 60 => "{$minutes} phút trước",
            $minutes < 1440 => intdiv($minutes, 60).' giờ trước',
            default => $time->copy()->setTimezone(config('monitor.display_timezone'))->format('H:i d/m'),
        };
    }
}
