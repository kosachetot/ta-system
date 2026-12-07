<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

// Time counted only inside office hours, Monday to Friday (config/ta.php). Holidays are not known.
class OfficeHours
{
    public static function now(): Carbon
    {
        return Carbon::now(config('ta.timezone'));
    }

    // $minutes of office time after $from. Time outside office hours does not count:
    // 4:30 PM + 60 minutes = 8:30 AM the next working day.
    public static function addMinutes(CarbonInterface $from, int $minutes): Carbon
    {
        $at = Carbon::instance($from)->setTimezone(config('ta.timezone'))->second(0);
        $left = $minutes;

        while (true) {
            $at = self::nextOpen($at);
            $close = self::at($at, config('ta.office_end'));
            $available = $at->diffInMinutes($close);

            if ($left <= $available) {
                return $at->addMinutes($left);
            }

            $left -= $available;
            $at = $close->addMinute(); // after closing: nextOpen moves to the next working morning
        }
    }

    // The same time of day, $days working days later (Saturday and Sunday are skipped)
    public static function addWorkingDays(CarbonInterface $from, int $days): Carbon
    {
        $at = Carbon::instance($from)->setTimezone(config('ta.timezone'));

        for ($i = 0; $i < $days; $i++) {
            do {
                $at->addDay();
            } while ($at->isWeekend());
        }

        return $at;
    }

    // $at itself when the office is open, else the next opening time
    private static function nextOpen(Carbon $at): Carbon
    {
        $at = $at->copy();

        while (true) {
            $open = self::at($at, config('ta.office_start'));
            $close = self::at($at, config('ta.office_end'));

            if (! $at->isWeekend() && $at->lt($close)) {
                return $at->lt($open) ? $open : $at;
            }

            $at = $open->addDay(); // tomorrow at opening time
        }
    }

    private static function at(Carbon $day, string $time): Carbon
    {
        [$h, $m] = array_map('intval', explode(':', $time));

        return $day->copy()->setTime($h, $m, 0);
    }
}
