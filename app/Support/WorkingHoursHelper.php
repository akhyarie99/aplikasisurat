<?php

namespace App\Support;

use Carbon\Carbon;

class WorkingHoursHelper
{
    /**
     * Calculate elapsed working hours (Mon-Fri, 08:00-17:00 Asia/Jakarta) between two timestamps.
     */
    public static function workingHoursBetween(Carbon $start, Carbon $end): float
    {
        if ($end->lte($start)) {
            return 0.0;
        }

        $tz = config('correspondence.quiet_hours.timezone', 'Asia/Jakarta');
        $startHour = (int) config('correspondence.working_hours.start_hour', 8);
        $endHour = (int) config('correspondence.working_hours.end_hour', 17);
        $workdays = config('correspondence.working_hours.workdays', [1, 2, 3, 4, 5]);

        $cursor = $start->copy()->timezone($tz);
        $limit = $end->copy()->timezone($tz);

        $totalMinutes = 0;

        while ($cursor->toDateString() <= $limit->toDateString()) {
            if (in_array($cursor->dayOfWeekIso, $workdays, true)) {
                $dayStart = $cursor->copy()->setTime($startHour, 0, 0);
                $dayEnd = $cursor->copy()->setTime($endHour, 0, 0);

                $effectiveStart = $cursor->gt($dayStart) ? $cursor : $dayStart;
                $effectiveEnd = $limit->lt($dayEnd) ? $limit : $dayEnd;

                if ($effectiveEnd->gt($effectiveStart)) {
                    $totalMinutes += $effectiveStart->diffInMinutes($effectiveEnd);
                }
            }

            $cursor = $cursor->copy()->addDay()->setTime($startHour, 0, 0);
        }

        return round($totalMinutes / 60, 2);
    }
}
