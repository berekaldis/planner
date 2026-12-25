<?php

if (!function_exists('get_ethiopian_months')) {
    function get_ethiopian_months(): array
    {
        return [
            'Meskerem', 'Tikimt', 'Hidar', 'Tahsas',
            'Tir', 'Yakatit', 'Megabit', 'Miazia',
            'Ginbot', 'Sene', 'Hamle', 'Nehase'
        ];
    }
}

if (!function_exists('get_planning_years')) {
    function get_planning_years(): array
    {
        $years = [];
        for ($y = 2019; $y <= 2030; $y++) {
            $years[] = "{$y} E.C.";
        }
        return $years;
    }
}

if (!function_exists('normalize_ethiopian_month')) {
    function normalize_ethiopian_month(?string $month): string
    {
        if (!$month) return 'Meskerem';
        $m = trim($month);
        $map = [
            'tikemt' => 'Tikimt',
            'tikemet' => 'Tikimt',
            'hidare' => 'Hidar',
            'magabit' => 'Megabit',
            'miyazya' => 'Miazia',
            'nehace' => 'Nehase',
            'nehasse' => 'Nehase',
            'pagume' => 'Pagumen',
        ];
        $lower = strtolower($m);
        return $map[$lower] ?? ucfirst($lower);
    }
}

if (!function_exists('get_ethiopian_month_names')) {
    function get_ethiopian_month_names(): array
    {
        return [
            1 => ['en' => 'Meskerem', 'am' => 'መስከረም'],
            2 => ['en' => 'Tikimt', 'am' => 'ጥቅምት'],
            3 => ['en' => 'Hidar', 'am' => 'ኅዳር'],
            4 => ['en' => 'Tahsas', 'am' => 'ታኅሣሥ'],
            5 => ['en' => 'Tir', 'am' => 'ጥር'],
            6 => ['en' => 'Yakatit', 'am' => 'የካቲት'],
            7 => ['en' => 'Megabit', 'am' => 'መጋቢት'],
            8 => ['en' => 'Miazia', 'am' => 'ሚያዝያ'],
            9 => ['en' => 'Ginbot', 'am' => 'ግንቦት'],
            10 => ['en' => 'Sene', 'am' => 'ሰኔ'],
            11 => ['en' => 'Hamle', 'am' => 'ሐምሌ'],
            12 => ['en' => 'Nehase', 'am' => 'ነሐሴ'],
            13 => ['en' => 'Pagume', 'am' => 'ጳጉሜን'],
        ];
    }
}

if (!function_exists('get_ethiopian_day_names')) {
    function get_ethiopian_day_names(): array
    {
        return [
            0 => ['en' => 'Sunday', 'am' => 'እሑድ'],
            1 => ['en' => 'Monday', 'am' => 'ሰኞ'],
            2 => ['en' => 'Tuesday', 'am' => 'ማክሰኞ'],
            3 => ['en' => 'Wednesday', 'am' => 'ረቡዕ'],
            4 => ['en' => 'Thursday', 'am' => 'ሐሙስ'],
            5 => ['en' => 'Friday', 'am' => 'ዓርብ'],
            6 => ['en' => 'Saturday', 'am' => 'ቅዳሜ'],
        ];
    }
}

if (!function_exists('gregorian_to_ethiopian_date')) {
    /**
     * Exact Gregorian to Ethiopian date conversion
     * Reference: https://www.metaappz.com/References/Time_and_Date_in_Ethiopia
     */
    function gregorian_to_ethiopian_date(int $gy, int $gm, int $gd): array
    {
        if ($gm <= 2) {
            $gy -= 1;
            $gm += 12;
        }
        $a = (int)floor($gy / 100);
        $b = 2 - $a + (int)floor($a / 4);
        $jdn = (int)floor(365.25 * ($gy + 4716)) + (int)floor(30.6001 * ($gm + 1)) + $gd + $b - 1524;

        $r = ($jdn - 1723856) % 1461;
        if ($r < 0) {
            $r += 1461;
        }
        $n = ($r % 365) + 365 * (int)floor($r / 1460);
        $ey = 4 * (int)floor(($jdn - 1723856) / 1461) + (int)floor($r / 365) - (int)floor($r / 1460);
        $em = (int)floor($n / 30) + 1;
        $ed = ($n % 30) + 1;

        return [$ey, $em, $ed];
    }
}

if (!function_exists('ethiopian_to_gregorian_date')) {
    /**
     * Exact Ethiopian to Gregorian date conversion
     */
    function ethiopian_to_gregorian_date(int $ey, int $em, int $ed): array
    {
        $jdn = (1723856 + 365) + 365 * ($ey - 1) + (int)floor($ey / 4) + 30 * ($em - 1) + $ed - 1;

        $l = $jdn + 68569;
        $n = (int)floor(4 * $l / 146097);
        $l = $l - (int)floor((146097 * $n + 3) / 4);
        $i = (int)floor(4000 * ($l + 1) / 1461001);
        $l = $l - (int)floor(1461 * $i / 4) + 31;
        $j = (int)floor(80 * $l / 2447);
        $gd = $l - (int)floor(2447 * $j / 80);
        $l = (int)floor($j / 11);
        $gm = $j + 2 - 12 * $l;
        $gy = 100 * ($n - 49) + $i + $l;

        return [$gy, $gm, $gd];
    }
}

if (!function_exists('western_to_ethiopian_time')) {
    /**
     * Exact Ethiopian Time conversion
     * Starts at dawn (06:00 Western = 12:00 Dawn Ethiopian morning)
     * Reference: https://www.metaappz.com/References/Time_and_Date_in_Ethiopia
     */
    function western_to_ethiopian_time(int $hour24, int $minute): array
    {
        $ethHour = $hour24 - 6;
        if ($ethHour < 0) {
            $ethHour += 12;
        } elseif ($ethHour >= 12) {
            $ethHour -= 12;
        }
        $ethHour = ($ethHour % 12) ?: 12;

        if ($hour24 >= 6 && $hour24 <= 11) {
            $periodEn = 'Morning';
            $periodAm = 'ጠዋት';
        } elseif ($hour24 >= 12 && $hour24 <= 17) {
            $periodEn = 'Afternoon';
            $periodAm = 'ከሰዓት';
        } elseif ($hour24 >= 18 && $hour24 <= 23) {
            $periodEn = 'Evening';
            $periodAm = 'ምሽት';
        } else {
            $periodEn = 'Night';
            $periodAm = 'ሌሊት';
        }

        return [
            'hour' => $ethHour,
            'minute' => $minute,
            'period_en' => $periodEn,
            'period_am' => $periodAm,
            'time_str' => sprintf('%02d:%02d %s', $ethHour, $minute, $periodAm)
        ];
    }
}

if (!function_exists('get_ethiopian_period')) {
    function get_ethiopian_period(?string $gregorianDate = null): array
    {
        $timestamp = $gregorianDate ? strtotime($gregorianDate) : time();
        $gy = (int)date('Y', $timestamp);
        $gm = (int)date('n', $timestamp);
        $gd = (int)date('j', $timestamp);
        $dotw = (int)date('w', $timestamp);

        [$ey, $em, $ed] = gregorian_to_ethiopian_date($gy, $gm, $gd);

        $monthNames = get_ethiopian_month_names();
        $ethMonth = $monthNames[$em]['en'] ?? 'Meskerem';
        $ethMonthAm = $monthNames[$em]['am'] ?? 'መስከረም';

        $dayNames = get_ethiopian_day_names();
        $dayNameEn = $dayNames[$dotw]['en'] ?? '';
        $dayNameAm = $dayNames[$dotw]['am'] ?? '';

        $week = (int)min(5, max(1, ceil($ed / 7)));
        if (function_exists('kaldis_find_week_number_for_date')) {
            $customWeek = kaldis_find_week_number_for_date("{$ey} E.C.", $ethMonth, $gy, $gm, $gd);
            if ($customWeek !== null) {
                $week = $customWeek;
            }
        }

        return [
            'year' => "{$ey} E.C.",
            'year_num' => $ey,
            'year_am' => "{$ey} ዓ.ም.",
            'month' => $ethMonth,
            'month_num' => $em,
            'month_am' => $ethMonthAm,
            'week' => $week,
            'day' => $ed,
            'day_name' => $dayNameEn,
            'day_am' => $dayNameAm,
            'formatted' => "{$ethMonth} {$ed}, {$ey} E.C.",
            'formatted_am' => "{$ethMonthAm} {$ed} ቀን {$ey} ዓ.ም."
        ];
    }
}

if (!function_exists('format_ethiopian_date')) {
    function format_ethiopian_date($datetime = null, bool $includeWeekday = false): string
    {
        if ($datetime instanceof \DateTimeInterface) {
            $ts = $datetime->getTimestamp();
        } elseif (is_numeric($datetime)) {
            $ts = (int)$datetime;
        } elseif (is_string($datetime) && !empty($datetime)) {
            $ts = strtotime($datetime);
        } else {
            $ts = time();
        }

        $period = get_ethiopian_period(date('Y-m-d', $ts));
        if ($includeWeekday) {
            return "{$period['day_name']}, {$period['formatted']}";
        }
        return $period['formatted'];
    }
}

if (!function_exists('format_ethiopian_date_am')) {
    function format_ethiopian_date_am($datetime = null, bool $includeWeekday = false): string
    {
        if ($datetime instanceof \DateTimeInterface) {
            $ts = $datetime->getTimestamp();
        } elseif (is_numeric($datetime)) {
            $ts = (int)$datetime;
        } elseif (is_string($datetime) && !empty($datetime)) {
            $ts = strtotime($datetime);
        } else {
            $ts = time();
        }

        $period = get_ethiopian_period(date('Y-m-d', $ts));
        if ($includeWeekday) {
            return "{$period['day_am']}፣ {$period['formatted_am']}";
        }
        return $period['formatted_am'];
    }
}

if (!function_exists('format_ethiopian_time')) {
    function format_ethiopian_time($datetime = null, bool $includeEnglish = false): string
    {
        if ($datetime instanceof \DateTimeInterface) {
            $h = (int)$datetime->format('G');
            $m = (int)$datetime->format('i');
        } elseif (is_numeric($datetime)) {
            $h = (int)date('G', (int)$datetime);
            $m = (int)date('i', (int)$datetime);
        } elseif (is_string($datetime) && !empty($datetime)) {
            $ts = strtotime($datetime);
            $h = (int)date('G', $ts);
            $m = (int)date('i', $ts);
        } else {
            $h = (int)date('G');
            $m = (int)date('i');
        }

        $t = western_to_ethiopian_time($h, $m);
        if ($includeEnglish) {
            return sprintf('%02d:%02d %s (%s)', $t['hour'], $t['minute'], $t['period_am'], $t['period_en']);
        }
        return $t['time_str'];
    }
}

if (!function_exists('format_ethiopian_datetime')) {
    function format_ethiopian_datetime($datetime = null, bool $includeEat = true): string
    {
        if ($datetime instanceof \DateTimeInterface) {
            $ts = $datetime->getTimestamp();
            $eatStr = $datetime->format('H:i');
        } elseif (is_numeric($datetime)) {
            $ts = (int)$datetime;
            $eatStr = date('H:i', $ts);
        } elseif (is_string($datetime) && !empty($datetime)) {
            $ts = strtotime($datetime);
            $eatStr = date('H:i', $ts);
        } else {
            $ts = time();
            $eatStr = date('H:i');
        }

        $dateStr = format_ethiopian_date($ts);
        $timeStr = format_ethiopian_time($ts);

        if ($includeEat) {
            return "{$dateStr} {$timeStr} ({$eatStr} EAT)";
        }
        return "{$dateStr} {$timeStr}";
    }
}

if (!function_exists('get_current_planning_month')) {
    function get_current_planning_month(): string
    {
        $setting = null;
        try {
            $val = \Illuminate\Support\Facades\DB::table('system_settings')
                ->where('setting_key', 'current_planning_month')
                ->value('setting_value');
            if ($val !== null) {
                $setting = trim((string)$val);
            }
        } catch (\Throwable $e) {}

        if (empty($setting) || strtoupper($setting) === 'AUTO') {
            $eth = get_ethiopian_period();
            return $eth['month'];
        }

        return normalize_ethiopian_month($setting);
    }
}

if (!function_exists('get_current_planning_year')) {
    function get_current_planning_year(): string
    {
        $setting = null;
        try {
            $val = \Illuminate\Support\Facades\DB::table('system_settings')
                ->where('setting_key', 'current_planning_year')
                ->value('setting_value');
            if ($val !== null) {
                $setting = trim((string)$val);
            }
        } catch (\Throwable $e) {}

        if (empty($setting) || strtoupper($setting) === 'AUTO') {
            $eth = get_ethiopian_period();
            return $eth['year'];
        }

        return $setting;
    }
}

if (!function_exists('get_current_planning_week')) {
    function get_current_planning_week(?string $year = null, ?string $month = null, ?string $gregorianDate = null): int
    {
        $ts = $gregorianDate ? strtotime($gregorianDate) : time();
        $gy = (int)date('Y', $ts);
        $gm = (int)date('n', $ts);
        $gd = (int)date('j', $ts);

        if ($year && $month && function_exists('kaldis_find_week_number_for_date')) {
            $customWeek = kaldis_find_week_number_for_date($year, $month, $gy, $gm, $gd);
            if ($customWeek !== null) {
                return $customWeek;
            }
        } else {
            $resolvedYear = get_current_planning_year();
            $resolvedMonth = get_current_planning_month();
            if (function_exists('kaldis_find_week_number_for_date')) {
                $customWeek = kaldis_find_week_number_for_date($resolvedYear, $resolvedMonth, $gy, $gm, $gd);
                if ($customWeek !== null) {
                    return $customWeek;
                }
            }
        }

        $period = get_ethiopian_period($gregorianDate);
        return $period['week'];
    }
}

if (!function_exists('kaldis_ethiopian_month_index')) {
    function kaldis_ethiopian_month_index(?string $month): int
    {
        $months = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase', 13 => 'Pagumen'
        ];
        $norm = normalize_ethiopian_month($month);
        $idx = array_search($norm, $months, true);
        return $idx ? (int)$idx : 1;
    }
}

if (!function_exists('kaldis_infer_ethiopian_year_for_month')) {
    /**
     * Resolve exact Ethiopian year for a target month relative to a base planning year & month
     * (handles boundary months like Nehase before Meskerem, or Meskerem after Nehase).
     */
    function kaldis_infer_ethiopian_year_for_month(string $baseYear, string $baseMonth, string $targetMonth, ?int $explicitYear = null): int
    {
        if ($explicitYear && $explicitYear >= 2000) {
            return $explicitYear;
        }
        $baseY = (int)preg_replace('/[^0-9]/', '', $baseYear) ?: 2019;
        $baseM = kaldis_ethiopian_month_index($baseMonth);
        $targetM = kaldis_ethiopian_month_index($targetMonth);

        if ($baseM <= 2 && $targetM >= 11) {
            return $baseY - 1;
        }
        if ($baseM >= 11 && $targetM <= 2) {
            return $baseY + 1;
        }
        return $baseY;
    }
}

if (!function_exists('kaldis_ethiopian_date_to_carbon')) {
    function kaldis_ethiopian_date_to_carbon(int $ethYear, string $ethMonth, int $ethDay, string $timeStr = '12:30'): \Carbon\Carbon
    {
        $mNum = kaldis_ethiopian_month_index($ethMonth);
        $maxDay = ($mNum === 13) ? 6 : 30;
        $safeDay = max(1, min($maxDay, $ethDay));
        [$gy, $gm, $gd] = ethiopian_to_gregorian_date($ethYear, $mNum, $safeDay);

        $parts = explode(':', trim($timeStr));
        $h = max(0, min(23, (int)($parts[0] ?? 12)));
        $m = max(0, min(59, (int)($parts[1] ?? 30)));

        return \Carbon\Carbon::create($gy, $gm, $gd, $h, $m, 0, 'Africa/Addis_Ababa');
    }
}

if (!function_exists('kaldis_get_custom_month_weeks_all')) {
    function kaldis_get_custom_month_weeks_all(): array
    {
        try {
            $raw = \Illuminate\Support\Facades\DB::table('system_settings')
                ->where('setting_key', 'custom_month_weeks')
                ->value('setting_value');
            if (!empty($raw)) {
                $decoded = json_decode((string)$raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        } catch (\Throwable $e) {}

        return [];
    }
}

if (!function_exists('kaldis_find_week_number_for_date')) {
    function kaldis_find_week_number_for_date(string $year, string $month, int $gy, int $gm, int $gd): ?int
    {
        $all = kaldis_get_custom_month_weeks_all();
        $normMonth = normalize_ethiopian_month($month);
        $weeks = $all[$year][$normMonth] ?? null;
        if (!is_array($weeks) || empty($weeks)) {
            return null;
        }

        $target = \Carbon\Carbon::create($gy, $gm, $gd, 12, 0, 0, 'Africa/Addis_Ababa');
        for ($w = 1; $w <= 5; $w++) {
            $entry = $weeks[(string)$w] ?? $weeks[$w] ?? null;
            if (!is_array($entry) || empty($entry['start_month']) || empty($entry['start_day']) || empty($entry['end_month']) || empty($entry['end_day'])) {
                continue;
            }
            $sY = kaldis_infer_ethiopian_year_for_month($year, $normMonth, (string)$entry['start_month'], isset($entry['start_year']) ? (int)$entry['start_year'] : null);
            $eY = kaldis_infer_ethiopian_year_for_month($year, $normMonth, (string)$entry['end_month'], isset($entry['end_year']) ? (int)$entry['end_year'] : null);
            $start = kaldis_ethiopian_date_to_carbon($sY, (string)$entry['start_month'], (int)$entry['start_day'], '00:00');
            $end = kaldis_ethiopian_date_to_carbon($eY, (string)$entry['end_month'], (int)$entry['end_day'], '23:59');
            if ($target->betweenIncluded($start, $end)) {
                return $w;
            }
        }

        return null;
    }
}

if (!function_exists('get_week_schedule_entry')) {
    /**
     * Fetch the configured week definition (start/end dates, plan deadline, perf deadline)
     * from System Settings for a given (year, month, week 1..5). Returns null if not configured.
     */
    function get_week_schedule_entry(string $year, string $month, int $weekNumber): ?array
    {
        if ($weekNumber < 1 || $weekNumber > 5) {
            return null;
        }
        $all = kaldis_get_custom_month_weeks_all();
        $normMonth = normalize_ethiopian_month($month);
        $entry = $all[$year][$normMonth][(string)$weekNumber]
            ?? $all[$year][$normMonth][$weekNumber]
            ?? null;

        if (!is_array($entry) || empty($entry)) {
            return null;
        }

        $startMonth = normalize_ethiopian_month((string)($entry['start_month'] ?? $normMonth));
        $startDay = (int)($entry['start_day'] ?? 1);
        $startYear = kaldis_infer_ethiopian_year_for_month($year, $normMonth, $startMonth, isset($entry['start_year']) ? (int)$entry['start_year'] : null);

        $endMonth = normalize_ethiopian_month((string)($entry['end_month'] ?? $normMonth));
        $endDay = (int)($entry['end_day'] ?? 6);
        $endYear = kaldis_infer_ethiopian_year_for_month($year, $normMonth, $endMonth, isset($entry['end_year']) ? (int)$entry['end_year'] : null);

        $planDueMonth = normalize_ethiopian_month((string)($entry['plan_due_month'] ?? $startMonth));
        $planDueDay = (int)($entry['plan_due_day'] ?? $startDay);
        $planDueTime = trim((string)($entry['plan_due_time'] ?? kaldis_setting('weekly_plan_deadline_time', '12:30'))) ?: '12:30';
        $planDueYear = kaldis_infer_ethiopian_year_for_month($year, $normMonth, $planDueMonth, isset($entry['plan_due_year']) ? (int)$entry['plan_due_year'] : null);

        $perfDueMonth = normalize_ethiopian_month((string)($entry['perf_due_month'] ?? $endMonth));
        $perfDueDay = (int)($entry['perf_due_day'] ?? $endDay);
        $perfDueTime = trim((string)($entry['perf_due_time'] ?? kaldis_setting('weekly_deadline_time', '12:30'))) ?: '12:30';
        $perfDueYear = kaldis_infer_ethiopian_year_for_month($year, $normMonth, $perfDueMonth, isset($entry['perf_due_year']) ? (int)$entry['perf_due_year'] : null);

        $planCarbon = kaldis_ethiopian_date_to_carbon($planDueYear, $planDueMonth, $planDueDay, $planDueTime);
        $perfCarbon = kaldis_ethiopian_date_to_carbon($perfDueYear, $perfDueMonth, $perfDueDay, $perfDueTime);

        return [
            'week' => $weekNumber,
            'start_month' => $startMonth,
            'start_day' => $startDay,
            'start_year' => $startYear,
            'end_month' => $endMonth,
            'end_day' => $endDay,
            'end_year' => $endYear,
            'week_range' => ($startMonth === $endMonth)
                ? "{$startMonth} {$startDay} – {$endDay}"
                : "{$startMonth} {$startDay} – {$endMonth} {$endDay}",
            'plan_due_month' => $planDueMonth,
            'plan_due_day' => $planDueDay,
            'plan_due_year' => $planDueYear,
            'plan_due_time' => $planDueTime,
            'plan_due_carbon' => $planCarbon,
            'perf_due_month' => $perfDueMonth,
            'perf_due_day' => $perfDueDay,
            'perf_due_year' => $perfDueYear,
            'perf_due_time' => $perfDueTime,
            'perf_due_carbon' => $perfCarbon,
        ];
    }
}

if (!function_exists('kaldis_generate_default_month_weeks')) {
    /**
     * Build a complete 12-month x 5-week schedule for a planning year.
     * Modes:
     * - 'six_day_split': W1=1-6, W2=7-12, W3=13-18, W4=19-24, W5=25-30 with Monday cutoffs.
     * - 'monday_cycle': Continuous 7-day Monday cycles starting from Meskerem Week 1 Monday (5 weeks/month).
     */
    function kaldis_generate_default_month_weeks(string $year, string $mode = 'standard_5_week', ?string $firstMondayGregorian = null, string $planTime = '12:30', string $perfTime = '12:30'): array
    {
        $months = get_ethiopian_months();
        $yNum = (int)preg_replace('/[^0-9]/', '', $year) ?: 2019;
        $ethMonthNames = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase', 13 => 'Pagumen'
        ];

        $toEthFields = function (\Carbon\Carbon $dt, string $prefix) use ($ethMonthNames): array {
            [$ey, $em, $ed] = gregorian_to_ethiopian_date((int)$dt->format('Y'), (int)$dt->format('n'), (int)$dt->format('j'));
            return [
                "{$prefix}_year" => $ey,
                "{$prefix}_month" => $ethMonthNames[$em] ?? 'Meskerem',
                "{$prefix}_day" => $ed,
            ];
        };

        $result = [];

        if ($mode === 'monday_cycle') {
            if ($firstMondayGregorian) {
                $cursor = \Carbon\Carbon::parse($firstMondayGregorian, 'Africa/Addis_Ababa')->startOfDay();
            } else {
                // Find first Monday of Meskerem in $yNum E.C.
                [$gy, $gm, $gd] = ethiopian_to_gregorian_date($yNum, 1, 1);
                $cursor = \Carbon\Carbon::create($gy, $gm, $gd, 0, 0, 0, 'Africa/Addis_Ababa');
                while ($cursor->dayOfWeek !== \Carbon\Carbon::MONDAY) {
                    $cursor->addDay();
                }
            }

            foreach ($months as $mName) {
                $result[$mName] = [];
                for ($w = 1; $w <= 5; $w++) {
                    $start = $cursor->copy();
                    $end = $cursor->copy()->addDays(6);
                    $planDue = $start->copy();
                    $perfDue = $start->copy()->addDays(7);

                    $row = array_merge(
                        $toEthFields($start, 'start'),
                        $toEthFields($end, 'end'),
                        $toEthFields($planDue, 'plan_due'),
                        ['plan_due_time' => $planTime],
                        $toEthFields($perfDue, 'perf_due'),
                        ['perf_due_time' => $perfTime]
                    );
                    $result[$mName][(string)$w] = $row;
                    $cursor->addDays(7);
                }
            }
            return $result;
        }

        // Standard 5-Week Ethiopian Month Split: Days 1-7, 8-14, 15-21, 22-28, 29-30
        // Matches get_ethiopian_period() week boundaries and aligns Plan & Perf cutoffs with get_weekly_plan_deadline / get_weekly_cycle_deadline.
        $ranges = [
            1 => [1, 7],
            2 => [8, 14],
            3 => [15, 21],
            4 => [22, 28],
            5 => [29, 30],
        ];

        $planDayName = kaldis_setting('weekly_plan_deadline_day', kaldis_setting('weekly_deadline_day', 'Monday'));
        $perfDayName = kaldis_setting('weekly_deadline_day', 'Monday');

        foreach ($months as $mName) {
            $result[$mName] = [];
            foreach ($ranges as $w => [$sDay, $eDay]) {
                $pDeadline = get_weekly_plan_deadline($year, $mName, $w, null, true);
                $rDeadline = get_weekly_cycle_deadline($year, $mName, $w, null, $perfDayName, $perfTime, true);

                $result[$mName][(string)$w] = array_merge(
                    ['start_year' => $yNum, 'start_month' => $mName, 'start_day' => $sDay],
                    ['end_year' => $yNum, 'end_month' => $mName, 'end_day' => $eDay],
                    $toEthFields($pDeadline['deadline_carbon'], 'plan_due'),
                    ['plan_due_time' => $planTime],
                    $toEthFields($rDeadline['deadline_carbon'], 'perf_due'),
                    ['perf_due_time' => $perfTime]
                );
            }
        }

        return $result;
    }
}

if (!function_exists('get_next_planning_week')) {
    function get_next_planning_week(string $year, string $month, int $weekNumber): array
    {
        if ($weekNumber < 5) {
            return [
                'year' => $year,
                'month' => normalize_ethiopian_month($month),
                'week' => $weekNumber + 1,
            ];
        }

        $months = get_ethiopian_months();
        $norm = normalize_ethiopian_month($month);
        $idx = array_search($norm, $months, true);
        if ($idx === false) {
            $idx = 0;
        }
        $yNum = (int)preg_replace('/[^0-9]/', '', $year) ?: 2019;

        if ($idx >= count($months) - 1) {
            return [
                'year' => ($yNum + 1) . ' E.C.',
                'month' => $months[0],
                'week' => 1,
            ];
        }

        return [
            'year' => $year,
            'month' => $months[$idx + 1],
            'week' => 1,
        ];
    }
}

if (!function_exists('get_previous_planning_week')) {
    function get_previous_planning_week(string $year, string $month, int $weekNumber): array
    {
        if ($weekNumber > 1) {
            return [
                'year' => $year,
                'month' => normalize_ethiopian_month($month),
                'week' => $weekNumber - 1,
            ];
        }

        $months = get_ethiopian_months();
        $norm = normalize_ethiopian_month($month);
        $idx = array_search($norm, $months, true);
        if ($idx === false) {
            $idx = 0;
        }
        $yNum = (int)preg_replace('/[^0-9]/', '', $year) ?: 2019;
        $configuredPrevWeek = (int)kaldis_setting('weekly_prev_month_last_week', 5);
        $prevWeek = in_array($configuredPrevWeek, [4, 5], true) ? $configuredPrevWeek : 5;

        if ($idx === 0) {
            return [
                'year' => ($yNum - 1) . ' E.C.',
                'month' => $months[count($months) - 1],
                'week' => $prevWeek,
            ];
        }

        return [
            'year' => $year,
            'month' => $months[$idx - 1],
            'week' => $prevWeek,
        ];
    }
}

if (!function_exists('kaldis_setting')) {
    function kaldis_setting(string $key, $default = null)
    {
        try {
            $setting = \Illuminate\Support\Facades\DB::table('system_settings')
                ->where('setting_key', $key)
                ->value('setting_value');
            if ($setting !== null && trim((string)$setting) !== '') {
                $val = trim((string)$setting);
                if ($key === 'current_planning_month' && strtoupper($val) === 'AUTO') {
                    return get_current_planning_month();
                }
                if ($key === 'current_planning_year' && strtoupper($val) === 'AUTO') {
                    return get_current_planning_year();
                }
                return $val;
            }
        } catch (\Throwable $e) {}

        if ($key === 'current_planning_month') {
            return get_current_planning_month();
        }
        if ($key === 'current_planning_year') {
            return get_current_planning_year();
        }

        return $default;
    }
}

if (!function_exists('format_et_calendar')) {
    function format_et_calendar(?string $month = null, ?string $year = null): string
    {
        if ($month !== null && $year !== null) {
            return "{$month} {$year}";
        }
        $et = get_ethiopian_period();
        $m = $month ?? $et['month'];
        $y = $year ?? $et['year'];
        return "{$m} {$et['day']}, {$y}";
    }
}

if (!function_exists('format_time_with_ethiopian_lt')) {
    /**
     * Format a 24-hour Western time string (e.g. '12:30' or '17:00') with Ethiopian Local Time indicator.
     * Example: '12:30' => '6:30 LT (12:30 PM)'
     *          '17:00' => '11:00 LT (5:00 PM)'
     */
    function format_time_with_ethiopian_lt(string $timeStr): string
    {
        $parts = explode(':', $timeStr);
        $h = (int)($parts[0] ?? 12);
        $m = (int)($parts[1] ?? 0);
        $ethHour = ($h >= 6) ? ($h - 6) : ($h + 6);
        if ($ethHour === 0) {
            $ethHour = 12;
        }
        $minStr = sprintf('%02d', $m);
        $western12 = date('g:i A', strtotime("2026-01-01 {$timeStr}"));
        return "{$ethHour}:{$minStr} LT ({$western12})";
    }
}

if (!function_exists('get_monthly_plan_deadline_info')) {
    /**
     * Compute the official Monthly Plan submission deadline.
     * Business Governance Rule: The monthly plan is due in the PRECEDING Ethiopian month.
     * Example: Hidar plan package is due on Tikimt 26 at 17:00 (11:00 Ethiopian Local Time).
     *          Tikimt plan package is due on Meskerem 26 at 17:00.
     *          Meskerem plan package is due on Nehase 26 (previous year) at 17:00.
     *
     * @param string $plannedMonth Target planned month (e.g. 'Hidar')
     * @param string $plannedYear Target planned year (e.g. '2019 E.C.')
     * @param mixed $submittedAt Optional datetime/timestamp to evaluate timing status against
     * @return array
     */
    function get_monthly_plan_deadline_info(string $plannedMonth, string $plannedYear, $submittedAt = null): array
    {
        $months = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase'
        ];
        $normalized = normalize_ethiopian_month($plannedMonth);
        $mNum = array_search($normalized, $months);
        if (!$mNum) {
            $mNum = 1;
        }

        $yNum = (int)preg_replace('/[^0-9]/', '', $plannedYear) ?: 2019;

        // Preceding month for submission deadline
        if ($mNum === 1) {
            $deadlineMonthNum = 12; // Nehase
            $deadlineYearNum = $yNum - 1;
        } else {
            $deadlineMonthNum = $mNum - 1;
            $deadlineYearNum = $yNum;
        }

        $deadlineMonthName = $months[$deadlineMonthNum];
        $deadlineYearStr = "{$deadlineYearNum} E.C.";

        $rawDay = (int)kaldis_setting('monthly_plan_deadline_day', kaldis_setting('monthly_deadline_day', 26));
        // Strict Governance Rule: Monthly plan deadline is Day 26 of the preceding Ethiopian month by default.
        // Guard against any misconfigured/corrupted values (< 15) in system_settings.
        $deadlineDay = ($rawDay >= 15 && $rawDay <= 30) ? $rawDay : 26;
        $deadlineTime = kaldis_setting('monthly_plan_deadline_time', '17:00');
        $deadlinePeriod = kaldis_setting('monthly_plan_deadline_period', 'prev_month');

        if ($deadlinePeriod === 'same_month') {
            $deadlineMonthNum = $mNum;
            $deadlineYearNum = $yNum;
            $deadlineMonthName = $months[$deadlineMonthNum];
            $deadlineYearStr = "{$deadlineYearNum} E.C.";
        }

        $timeParts = explode(':', $deadlineTime);
        $hour = (int)($timeParts[0] ?? 17);
        $min = (int)($timeParts[1] ?? 0);

        [$gy, $gm, $gd] = ethiopian_to_gregorian_date($deadlineYearNum, $deadlineMonthNum, $deadlineDay);
        $deadlineCarbon = \Carbon\Carbon::create($gy, $gm, $gd, $hour, $min, 0, 'Africa/Addis_Ababa');
        
        if ($submittedAt instanceof \DateTimeInterface) {
            $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
        } elseif ($submittedAt) {
            $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
        } else {
            $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
        }
        $isLate = $evalTime->gt($deadlineCarbon);

        $ethTimeStr = format_time_with_ethiopian_lt($deadlineTime);

        return [
            'planned_month' => $plannedMonth,
            'planned_year' => $plannedYear,
            'deadline_period' => $deadlinePeriod,
            'deadline_month' => $deadlineMonthName,
            'deadline_year' => $deadlineYearStr,
            'deadline_day' => $deadlineDay,
            'deadline_time' => $deadlineTime,
            'deadline_carbon' => $deadlineCarbon,
            'deadline_formatted' => "{$deadlineMonthName} {$deadlineDay}, {$deadlineYearStr} at {$ethTimeStr}",
            'is_late' => $isLate,
            'status' => $isLate ? 'LATE' : 'ON_TIME',
            'compliance' => $isLate ? 'LATE' : 'ON_TIME',
        ];
    }
}

if (!function_exists('get_monthly_performance_deadline_info')) {
    /**
     * Compute the official Monthly Performance Report submission deadline.
     * Configured in System Settings via:
     * - monthly_performance_deadline_period ('next_month' default or 'same_month')
     * - monthly_performance_deadline_day (default 5 of following month, or 30 for same month)
     * - monthly_performance_deadline_time (default '17:00' / 11:00 LT)
     */
    function get_monthly_performance_deadline_info(string $plannedMonth, string $plannedYear, $submittedAt = null): array
    {
        $months = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase'
        ];
        $normalized = normalize_ethiopian_month($plannedMonth);
        $mNum = array_search($normalized, $months);
        if (!$mNum) {
            $mNum = 1;
        }

        $yNum = (int)preg_replace('/[^0-9]/', '', $plannedYear) ?: 2019;
        $deadlinePeriod = kaldis_setting('monthly_performance_deadline_period', 'next_month');
        $rawDay = (int)kaldis_setting('monthly_performance_deadline_day', $deadlinePeriod === 'same_month' ? 30 : 5);
        $deadlineDay = ($rawDay >= 1 && $rawDay <= 30) ? $rawDay : ($deadlinePeriod === 'same_month' ? 30 : 5);
        $deadlineTime = kaldis_setting('monthly_performance_deadline_time', '17:00');

        if ($deadlinePeriod === 'same_month') {
            $deadlineMonthNum = $mNum;
            $deadlineYearNum = $yNum;
        } else {
            if ($mNum === 12) {
                $deadlineMonthNum = 1; // Meskerem of next year
                $deadlineYearNum = $yNum + 1;
            } else {
                $deadlineMonthNum = $mNum + 1;
                $deadlineYearNum = $yNum;
            }
        }

        $deadlineMonthName = $months[$deadlineMonthNum];
        $deadlineYearStr = "{$deadlineYearNum} E.C.";

        $timeParts = explode(':', $deadlineTime);
        $hour = (int)($timeParts[0] ?? 17);
        $min = (int)($timeParts[1] ?? 0);

        [$gy, $gm, $gd] = ethiopian_to_gregorian_date($deadlineYearNum, $deadlineMonthNum, $deadlineDay);
        $deadlineCarbon = \Carbon\Carbon::create($gy, $gm, $gd, $hour, $min, 0, 'Africa/Addis_Ababa');

        if ($submittedAt instanceof \DateTimeInterface) {
            $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
        } elseif ($submittedAt) {
            $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
        } else {
            $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
        }

        $isLate = $evalTime->gt($deadlineCarbon);
        $ethTimeStr = format_time_with_ethiopian_lt($deadlineTime);

        return [
            'planned_month' => $plannedMonth,
            'planned_year' => $plannedYear,
            'deadline_period' => $deadlinePeriod,
            'deadline_month' => $deadlineMonthName,
            'deadline_year' => $deadlineYearStr,
            'deadline_day' => $deadlineDay,
            'deadline_time' => $deadlineTime,
            'deadline_carbon' => $deadlineCarbon,
            'deadline_formatted' => "{$deadlineMonthName} {$deadlineDay}, {$deadlineYearStr} at {$ethTimeStr}",
            'is_late' => $isLate,
            'status' => $isLate ? 'LATE' : 'ON_TIME',
            'compliance' => $isLate ? 'LATE' : 'ON_TIME',
        ];
    }
}

if (!function_exists('get_weekly_cycle_deadline')) {
    /**
     * Compute the official deadline for a weekly performance report and upcoming plan.
     * Business Governance Rule:
     * Week W performance and Week W+1 plan must be submitted by Week W+1 Monday at 6:30 LT (12:30 PM Western / EAT).
     *
     * Example: Week 1 performance and Week 2 plan are due on Week 2 Monday at 6:30 LT (12:30 PM).
     *          Week 2 performance and Week 3 plan are due on Week 3 Monday at 6:30 LT (12:30 PM).
     *          For Hidar 2019 E.C., Cycle 1 deadline falls on Hidar 7 (Nov 16, 2026 at 12:30 PM).
     *
     * @param string $year Planning Year (e.g. '2019 E.C.')
     * @param string $month Ethiopian Month (e.g. 'Tikimt')
     * @param int $perfWeek Performance Week number (1 to 5)
     * @param mixed $submittedAt Optional datetime/timestamp to evaluate timing status against
     * @return array
     */
    function get_weekly_cycle_deadline(string $year, string $month, int $perfWeek, $submittedAt = null, ?string $overrideDay = null, ?string $overrideTime = null, bool $ignoreCustom = false): array
    {
        $nextPeriod = get_next_planning_week($year, $month, $perfWeek);
        $planWeek = $nextPeriod['week'];

        // Check if custom month-week schedule is defined in System Settings
        if (!$ignoreCustom && $overrideDay === null && $overrideTime === null) {
            $customEntry = get_week_schedule_entry($year, $month, $perfWeek);
            if ($customEntry && !empty($customEntry['perf_due_carbon'])) {
                $deadlineCarbon = $customEntry['perf_due_carbon']->copy();
                if ($submittedAt instanceof \DateTimeInterface) {
                    $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
                } elseif ($submittedAt) {
                    $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
                } else {
                    $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
                }
                $isLate = $evalTime->gt($deadlineCarbon);
                $deadlineDayName = $deadlineCarbon->format('l');
                $ethTimeStr = format_time_with_ethiopian_lt($customEntry['perf_due_time']);
                $ethMonthName = $customEntry['perf_due_month'];
                $ethDayFound = $customEntry['perf_due_day'];
                $ethYearFound = $customEntry['perf_due_year'];

                return [
                    'perf_week' => $perfWeek,
                    'plan_week' => $planWeek,
                    'week_range' => $customEntry['week_range'],
                    'deadline_carbon' => $deadlineCarbon,
                    'deadline_formatted' => $deadlineCarbon->format('Y-m-d H:i:s'),
                    'deadline_display' => "{$ethMonthName} {$ethDayFound} ({$deadlineDayName}) at {$ethTimeStr}",
                    'eth_month' => $ethMonthName,
                    'eth_day' => $ethDayFound,
                    'eth_year' => "{$ethYearFound} E.C.",
                    'eth_full_str' => "{$ethMonthName} {$ethDayFound}, {$ethYearFound} E.C. {$deadlineDayName} at {$ethTimeStr}",
                    'is_late' => $isLate,
                    'compliance' => $isLate ? 'LATE' : 'ON_TIME',
                    'is_custom_schedule' => true,
                ];
            }
        }

        $deadlineDayName = $overrideDay ?: kaldis_setting('weekly_deadline_day', 'Monday');
        $deadlineTime = $overrideTime ?: kaldis_setting('weekly_deadline_time', '12:30');
        $timeParts = explode(':', $deadlineTime);
        $hour = (int)($timeParts[0] ?? 12);
        $min = (int)($timeParts[1] ?? 30);

        $yNum = (int)preg_replace('/[^0-9]/', '', $year) ?: 2019;
        $months = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase', 13 => 'Pagume'
        ];
        $normalizedMonth = normalize_ethiopian_month($month);
        $mNum = array_search($normalizedMonth, $months) ?: 1;

        // Collect all deadline days (e.g. Mondays) in this Ethiopian month (days 1 to 30)
        $targetDays = [];
        $maxDays = ($mNum === 13) ? 6 : 30;
        for ($d = 1; $d <= $maxDays; $d++) {
            [$gy, $gm, $gd] = ethiopian_to_gregorian_date($yNum, $mNum, $d);
            $dt = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            if (date('l', strtotime($dt)) === $deadlineDayName) {
                $targetDays[] = [
                    'day' => $d,
                    'month_num' => $mNum,
                    'year_num' => $yNum,
                    'carbon' => \Carbon\Carbon::create($gy, $gm, $gd, $hour, $min, 0, 'Africa/Addis_Ababa'),
                ];
            }
        }

        // If the first Monday falls in Days 1 to 6, fewer than 7 days of this month have elapsed
        // (and that Monday is when Previous Month Week 5 Performance + New Month Week 1 Plan submit).
        // Therefore Week 1 execution finishes on the following Monday (Days 8 to 13).
        if (isset($targetDays[0]) && $targetDays[0]['day'] <= 6) {
            array_shift($targetDays);
        }

        // Look into next month for additional Mondays to guarantee at least 5 weekly cycles
        $nextM = $mNum + 1;
        $nextY = $yNum;
        if ($nextM > 13) {
            $nextM = 1;
            $nextY++;
        }
        $nextMaxDays = ($nextM === 13) ? 6 : 30;
        for ($d = 1; $d <= $nextMaxDays; $d++) {
            [$gy, $gm, $gd] = ethiopian_to_gregorian_date($nextY, $nextM, $d);
            $dt = sprintf('%04d-%02d-%02d', $gy, $gm, $gd);
            if (date('l', strtotime($dt)) === $deadlineDayName) {
                $targetDays[] = [
                    'day' => $d,
                    'month_num' => $nextM,
                    'year_num' => $nextY,
                    'carbon' => \Carbon\Carbon::create($gy, $gm, $gd, $hour, $min, 0, 'Africa/Addis_Ababa'),
                ];
                if (count($targetDays) >= 6) {
                    break;
                }
            }
        }

        $targetIndex = max(0, min(count($targetDays) - 1, $perfWeek - 1));
        $selectedTarget = $targetDays[$targetIndex] ?? null;

        if ($selectedTarget) {
            $deadlineCarbon = $selectedTarget['carbon'];
            $ethDayFound = $selectedTarget['day'];
            $ethMonthFound = $selectedTarget['month_num'];
            $ethYearFound = $selectedTarget['year_num'];
        } else {
            $deadlineCarbon = \Carbon\Carbon::parse("this {$deadlineDayName} {$deadlineTime}", 'Africa/Addis_Ababa');
            $ethDayFound = 7;
            $ethMonthFound = $mNum;
            $ethYearFound = $yNum;
        }

        if ($submittedAt instanceof \DateTimeInterface) {
            $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
        } elseif ($submittedAt) {
            $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
        } else {
            $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
        }
        $isLate = $evalTime->gt($deadlineCarbon);
        $compliance = $isLate ? 'LATE' : 'ON_TIME';

        $ethMonthName = $months[$ethMonthFound] ?? $month;
        $ethTimeStr = format_time_with_ethiopian_lt($deadlineTime);

        return [
            'perf_week' => $perfWeek,
            'plan_week' => $planWeek,
            'deadline_carbon' => $deadlineCarbon,
            'deadline_formatted' => $deadlineCarbon->format('Y-m-d H:i:s'),
            'deadline_display' => "Week {$planWeek} {$deadlineDayName} at {$ethTimeStr}",
            'eth_month' => $ethMonthName,
            'eth_day' => $ethDayFound,
            'eth_year' => "{$ethYearFound} E.C.",
            'eth_full_str' => "{$ethMonthName} {$ethDayFound}, {$ethYearFound} E.C. {$deadlineDayName} at {$ethTimeStr}",
            'is_late' => $isLate,
            'compliance' => $compliance,
        ];
    }
}

if (!function_exists('get_weekly_plan_deadline')) {
    /**
     * Compute the official deadline for submitting Week $planWeek Plan.
     * - Week 2 Plan is submitted with Week 1 Performance on Week 2 Monday 6:30 LT (12:30 PM).
     * - Week 3 Plan is submitted with Week 2 Performance on Week 3 Monday 6:30 LT (12:30 PM).
     * - Week 1 Plan is due 7 days earlier on Week 1 Monday 6:30 LT (12:30 PM).
     */
    function get_weekly_plan_deadline(string $year, string $month, int $planWeek, $submittedAt = null, bool $ignoreCustom = false): array
    {
        // Check if custom month-week schedule is defined in System Settings
        $customEntry = $ignoreCustom ? null : get_week_schedule_entry($year, $month, $planWeek);
        if ($customEntry && !empty($customEntry['plan_due_carbon'])) {
            $deadlineCarbon = $customEntry['plan_due_carbon']->copy();
            if ($submittedAt instanceof \DateTimeInterface) {
                $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
            } elseif ($submittedAt) {
                $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
            } else {
                $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
            }
            $isLate = $evalTime->gt($deadlineCarbon);
            $deadlineDayName = $deadlineCarbon->format('l');
            $ethTimeStr = format_time_with_ethiopian_lt($customEntry['plan_due_time']);
            $ethMonthName = $customEntry['plan_due_month'];
            $ethDayFound = $customEntry['plan_due_day'];
            $ethYearFound = $customEntry['plan_due_year'];

            return [
                'perf_week' => $planWeek > 1 ? $planWeek - 1 : 5,
                'plan_week' => $planWeek,
                'week_range' => $customEntry['week_range'],
                'deadline_carbon' => $deadlineCarbon,
                'deadline_formatted' => $deadlineCarbon->format('Y-m-d H:i:s'),
                'deadline_display' => "{$ethMonthName} {$ethDayFound} ({$deadlineDayName}) at {$ethTimeStr}",
                'eth_month' => $ethMonthName,
                'eth_day' => $ethDayFound,
                'eth_year' => "{$ethYearFound} E.C.",
                'eth_full_str' => "{$ethMonthName} {$ethDayFound}, {$ethYearFound} E.C. {$deadlineDayName} at {$ethTimeStr}",
                'is_late' => $isLate,
                'compliance' => $isLate ? 'LATE' : 'ON_TIME',
                'is_custom_schedule' => true,
            ];
        }

        $planDayName = kaldis_setting('weekly_plan_deadline_day', kaldis_setting('weekly_deadline_day', 'Monday'));
        $planTime = kaldis_setting('weekly_plan_deadline_time', kaldis_setting('weekly_deadline_time', '12:30'));

        if ($planWeek >= 2) {
            return get_weekly_cycle_deadline($year, $month, $planWeek - 1, $submittedAt, $planDayName, $planTime, $ignoreCustom);
        }

        $cycleOne = get_weekly_cycle_deadline($year, $month, 1, $submittedAt, $planDayName, $planTime, $ignoreCustom);
        $deadlineCarbon = $cycleOne['deadline_carbon']->copy()->subDays(7);

        if ($submittedAt instanceof \DateTimeInterface) {
            $evalTime = \Carbon\Carbon::instance($submittedAt)->timezone('Africa/Addis_Ababa');
        } elseif ($submittedAt) {
            $evalTime = \Carbon\Carbon::parse($submittedAt, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
        } else {
            $evalTime = \Carbon\Carbon::now('Africa/Addis_Ababa');
        }

        $isLate = $evalTime->gt($deadlineCarbon);
        $deadlineDayName = $planDayName;
        $deadlineTime = $planTime;
        $ethTimeStr = format_time_with_ethiopian_lt($deadlineTime);

        [$ey, $em, $ed] = gregorian_to_ethiopian_date(
            (int)$deadlineCarbon->format('Y'),
            (int)$deadlineCarbon->format('n'),
            (int)$deadlineCarbon->format('j')
        );
        $months = [
            1 => 'Meskerem', 2 => 'Tikimt', 3 => 'Hidar', 4 => 'Tahsas',
            5 => 'Tir', 6 => 'Yakatit', 7 => 'Megabit', 8 => 'Miazia',
            9 => 'Ginbot', 10 => 'Sene', 11 => 'Hamle', 12 => 'Nehase', 13 => 'Pagume'
        ];
        $ethMonthName = $months[$em] ?? $month;

        return [
            'perf_week' => 0,
            'plan_week' => 1,
            'deadline_carbon' => $deadlineCarbon,
            'deadline_formatted' => $deadlineCarbon->format('Y-m-d H:i:s'),
            'deadline_display' => "Week 1 {$deadlineDayName} at {$ethTimeStr}",
            'eth_month' => $ethMonthName,
            'eth_day' => $ed,
            'eth_year' => "{$ey} E.C.",
            'eth_full_str' => "{$ethMonthName} {$ed}, {$ey} E.C. {$deadlineDayName} at {$ethTimeStr}",
            'is_late' => $isLate,
            'compliance' => $isLate ? 'LATE' : 'ON_TIME',
        ];
    }
}

if (!function_exists('format_submission_status_badge')) {
    /**
     * Generate uniform HTML badge for submission timing and delay approval status.
     */
    function format_submission_status_badge(?string $status, ?string $delayStatus = null, ?string $delayReason = null): string
    {
        $statusUpper = strtoupper((string)$status);
        $delayUpper = strtoupper((string)$delayStatus);
        $escapedReason = htmlspecialchars($delayReason ?? '', ENT_QUOTES, 'UTF-8');

        if ($delayUpper === 'APPROVED' || $statusUpper === 'DELAY_APPROVED') {
            $title = $escapedReason ? "Delay Approved by General Manager: {$escapedReason}" : "Delay Approved by General Manager (Excused On-Time)";
            return '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1" title="' . $title . '"><i class="fas fa-check-double me-1"></i> Delay Approved</span>';
        }

        if ($delayUpper === 'PENDING') {
            $title = $escapedReason ? "Delay Request Pending GM Review: {$escapedReason}" : "Delay Request Pending GM Review";
            return '<span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1" title="' . $title . '"><i class="fas fa-hourglass-half me-1"></i> Delay Pending</span>';
        }

        if ($delayUpper === 'REJECTED') {
            $title = $escapedReason ? "Delay Request Rejected by GM: {$escapedReason}" : "Delay Request Rejected by GM";
            return '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1" title="' . $title . '"><i class="fas fa-circle-xmark me-1"></i> Delay Rejected</span>';
        }

        return match ($statusUpper) {
            'ON_TIME', 'SUBMITTED' => '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="fas fa-check-circle me-1"></i> On-Time</span>',
            'LATE' => '<span class="badge bg-warning-subtle text-warning border border-warning-subtle px-2 py-1"><i class="fas fa-clock me-1"></i> Late</span>',
            'MISSING', 'NOT_SUBMITTED' => '<span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1"><i class="fas fa-circle-exclamation me-1"></i> Not Submitted</span>',
            'WAITING' => '<span class="badge bg-info-subtle text-info border border-info-subtle px-2 py-1"><i class="fas fa-clock me-1"></i> Waiting</span>',
            default => '<span class="badge bg-secondary-subtle text-secondary border border-secondary-subtle px-2 py-1"><i class="fas fa-file-pen me-1"></i> Draft</span>',
        };
    }
}

if (!function_exists('notify_gm_submission')) {
    function notify_gm_submission(string $title, string $message, ?int $deptId = null, ?string $voucherUrl = null, ?array $customReplyMarkup = null): array
    {
        $deliveredChatIds = [];
        try {
            // 1. Fetch General Management (GM) users ONLY (strictly GM roles, excluding IT / Super Admin so IT only receives its own department notifications)
            $gmUsers = \App\Models\User::where(function ($query) {
                $query->whereHas('role', function ($q) {
                    $q->whereIn('name', ['gm_management', 'gm', 'general_manager']);
                })->orWhere('role_id', 2);
            })->where('is_active', 1)->get();

            // 2. In-app notifications (isolated so DB errors never stop Telegram delivery)
            try {
                foreach ($gmUsers as $gm) {
                    \Illuminate\Support\Facades\DB::table('notifications')->insert([
                        'user_id' => $gm->id,
                        'department_id' => $deptId,
                        'title' => strip_tags($title),
                        'message' => strip_tags($message) . ($voucherUrl ? "\n\nVoucher: " . $voucherUrl : ''),
                        'notification_type' => 'REPORT_SUBMISSION',
                        'created_at' => now(),
                    ]);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("notify_gm_submission in-app notification warning: " . $e->getMessage());
            }

            // 3. Telegram notification dispatch
            $telegram = app(\App\Services\TelegramService::class);
            if ($telegram && $telegram->isConfigured()) {
                $chatIds = [];

                // Valid chat IDs from GM users
                foreach ($gmUsers as $gm) {
                    if (!empty($gm->telegram_chat_id)) {
                        $cid = trim((string)$gm->telegram_chat_id);
                        if ($cid !== '123456789' && (is_numeric($cid) || str_starts_with($cid, '-'))) {
                            $chatIds[] = $cid;
                        }
                    }
                }

                // Check Tseday explicitly (GM Account)
                $tseday = \App\Models\User::where('username', 'Tseday')->first();
                if ($tseday && !empty($tseday->telegram_chat_id) && $tseday->telegram_chat_id !== '123456789') {
                    $chatIds[] = trim((string)$tseday->telegram_chat_id);
                } else {
                    $chatIds[] = '6492922880'; // Guaranteed GM Chat ID
                }

                // Also check telegram_users table for bound GM accounts
                try {
                    $linkedGmIds = \Illuminate\Support\Facades\DB::table('telegram_users')
                        ->whereIn('user_id', $gmUsers->pluck('id'))
                        ->where('is_active', 1)
                        ->pluck('telegram_user_id')
                        ->toArray();
                    foreach ($linkedGmIds as $lcid) {
                        $lcid = trim((string)$lcid);
                        if (!empty($lcid) && $lcid !== '123456789' && (is_numeric($lcid) || str_starts_with($lcid, '-'))) {
                            $chatIds[] = $lcid;
                        }
                    }
                } catch (\Throwable $e) {}

                // Check escalation / GM recipients setting
                $escalationRecipients = kaldis_setting('escalation_recipients_gm', '');
                if (!empty($escalationRecipients)) {
                    foreach (explode(',', $escalationRecipients) as $rec) {
                        $rec = trim($rec);
                        if ($rec !== '123456789' && (is_numeric($rec) || str_starts_with($rec, '-'))) {
                            $chatIds[] = $rec;
                        }
                    }
                }

                // Check general channel/group setting if configured
                $groupChatId = kaldis_setting('telegram_chat_id', env('TELEGRAM_CHAT_ID', ''));
                if (!empty($groupChatId) && (is_numeric($groupChatId) || str_starts_with($groupChatId, '-'))) {
                    $chatIds[] = trim((string)$groupChatId);
                }

                // Ensure IT Department Telegram (814523272 / admin) ONLY receives notifications for IT Department submissions.
                // For all other departments, IT Department is strictly excluded from GM alerts.
                if ($deptId !== null) {
                    $itDept = \App\Models\Department::where(function ($q) {
                        $q->where('department_code', 'IT')
                          ->orWhere('department_name', 'LIKE', '%Information Technology%')
                          ->orWhere('department_name', 'LIKE', '%IT%');
                    })->first();
                    $itDeptId = $itDept ? $itDept->id : 63;

                    if ($deptId != $itDeptId) {
                        $adminChatId = \App\Models\User::where('username', 'admin')->value('telegram_chat_id') ?: '814523272';
                        $chatIds = array_diff($chatIds, [(string)$adminChatId, '814523272']);
                    }
                }

                $chatIds = array_unique(array_filter($chatIds));

                // Format Telegram message cleanly without duplicate URLs
                $safeTitle = str_contains($title, '<') ? $title : "<b>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</b>";
                $telegramText = "{$safeTitle}\n\n{$message}\n\n📅 <i>" . format_ethiopian_datetime() . "</i>";

                $replyMarkup = $customReplyMarkup;
                if (empty($replyMarkup) && $voucherUrl) {
                    $cleanVoucherUrl = trim($voucherUrl);
                    $replyMarkup = [
                        'inline_keyboard' => [
                            [
                                ['text' => '📄 View Official Voucher', 'url' => $cleanVoucherUrl]
                            ]
                        ]
                    ];
                }

                foreach ($chatIds as $cid) {
                    $telegram->sendMessage($cid, $telegramText, $replyMarkup);
                    $deliveredChatIds[] = (string)$cid;
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("notify_gm_submission error: " . $e->getMessage());
        }

        return $deliveredChatIds;
    }
}

if (!function_exists('notify_department_head')) {
    function notify_department_head(int $deptId, string $title, string $message, ?string $url = null, ?array $customReplyMarkup = null, array $skipChatIds = []): void
    {
        try {
            $dept = \App\Models\Department::with('head')->find($deptId);
            if (!$dept) {
                return;
            }

            $head = $dept->head;
            if (!$head && $dept->head_user_id) {
                $head = \App\Models\User::find($dept->head_user_id);
            }
            if (!$head) {
                $head = \App\Models\User::where('department_id', $deptId)
                    ->whereHas('role', fn($q) => $q->whereIn('name', ['dept_head', 'department_head', 'super_admin', 'it_admin']))
                    ->first();
            }
            if (!$head) {
                $head = \App\Models\User::where('department_id', $deptId)
                    ->where('is_active', 1)
                    ->first();
            }
            if (!$head && ($deptId == 63 || ($dept->department_code ?? '') === 'IT')) {
                $head = \App\Models\User::where('username', 'admin')->first();
            }

            if (!$head) {
                return;
            }

            // 1. In-app notification (isolated so DB errors never stop Telegram delivery)
            try {
                \Illuminate\Support\Facades\DB::table('notifications')->insert([
                    'user_id' => $head->id,
                    'department_id' => $deptId,
                    'title' => strip_tags($title),
                    'message' => strip_tags($message) . ($url ? "\n\nLink: " . $url : ''),
                    'notification_type' => 'REPORT_SUBMISSION',
                    'created_at' => now(),
                ]);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("notify_department_head in-app notification warning: " . $e->getMessage());
            }

            // 2. Telegram notification
            $chatId = null;
            if (!empty($head->telegram_chat_id)) {
                $chatId = trim((string)$head->telegram_chat_id);
            } else {
                try {
                    $tu = \Illuminate\Support\Facades\DB::table('telegram_users')
                        ->where('user_id', $head->id)
                        ->where('is_active', 1)
                        ->first();
                    if ($tu) {
                        $chatId = trim((string)$tu->telegram_user_id);
                    }
                } catch (\Throwable $e) {}
            }

            // Deduplication Guard: If recipient already received this notification, skip sending a 2nd time
            if (!empty($chatId) && in_array((string)$chatId, array_map('strval', $skipChatIds), true)) {
                return;
            }

            $telegram = app(\App\Services\TelegramService::class);
            if ($telegram && $telegram->isConfigured() && !empty($chatId) && $chatId !== '123456789') {
                $safeTitle = str_contains($title, '<') ? $title : "<b>" . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . "</b>";
                $telegramText = "{$safeTitle}\n\n{$message}\n\n📅 <i>" . format_ethiopian_datetime() . "</i>";

                $replyMarkup = $customReplyMarkup;
                if (empty($replyMarkup) && $url) {
                    $cleanUrl = trim($url);
                    $replyMarkup = [
                        'inline_keyboard' => [
                            [
                                ['text' => '📄 View Official Voucher / Portal', 'url' => $cleanUrl]
                            ]
                        ]
                    ];
                }

                $telegram->sendMessage($chatId, $telegramText, $replyMarkup);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error("notify_department_head error: " . $e->getMessage());
        }
    }
}

if (!function_exists('notify_both_gm_and_head')) {
    function notify_both_gm_and_head(int $deptId, string $title, string $message, ?string $url = null, ?array $replyMarkup = null): void
    {
        // Deliver to GM recipients first, then pass delivered chat IDs to prevent duplicate delivery to head
        $sentChatIds = notify_gm_submission($title, $message, $deptId, $url, $replyMarkup);
        notify_department_head($deptId, $title, $message, $url, $replyMarkup, $sentChatIds);
    }
}

if (!function_exists('get_greeting')) {
    function get_greeting(): string
    {
        $hour = (int)date('G');
        if ($hour >= 5 && $hour < 12) {
            return 'Good Morning';
        } elseif ($hour >= 12 && $hour < 18) {
            return 'Good Afternoon';
        } else {
            return 'Good Evening';
        }
    }
}

if (!function_exists('get_last_week_performance_data')) {
    /**
     * Retrieve the performance execution record of the preceding week for a given department.
     */
    function get_last_week_performance_data(int $deptId, string $year, string $month, int $weekNumber): array
    {
        $months = get_ethiopian_months();
        $normalizedMonth = normalize_ethiopian_month($month);
        $monthIndex = array_search($normalizedMonth, $months);
        if ($monthIndex === false) {
            $monthIndex = 0;
        }

        $yNum = (int)preg_replace('/[^0-9]/', '', $year) ?: 2019;

        if ($weekNumber > 1) {
            $prevWeek = $weekNumber - 1;
            $prevMonth = $normalizedMonth;
            $prevYear = $year;
        } else {
            // Preceding month for Week 1
            if ($monthIndex === 0) {
                // If Meskerem, previous is Nehase of prior year
                $prevMonthIndex = count($months) - 1;
                $prevYearNum = $yNum - 1;
            } else {
                $prevMonthIndex = $monthIndex - 1;
                $prevYearNum = $yNum;
            }
            $prevMonth = $months[$prevMonthIndex];
            $prevYear = "{$prevYearNum} E.C.";

            // Pair Week 1 of a new month with configured prior-month week (default: Week 5)
            $configuredPrevWeek = (int)kaldis_setting('weekly_prev_month_last_week', 5);
            $prevWeek = in_array($configuredPrevWeek, [4, 5], true) ? $configuredPrevWeek : 5;
        }

        // Query WeeklyReport first
        $report = \App\Models\WeeklyReport::where('department_id', $deptId)
            ->where('year', $prevYear)
            ->where('month', $prevMonth)
            ->where('week_number', $prevWeek)
            ->first();

        // Query Submission record for compliance / timing
        $submission = \App\Models\Submission::where('department_id', $deptId)
            ->where('year', $prevYear)
            ->where('month', $prevMonth)
            ->where('week_number', $prevWeek)
            ->first();

        // Query WeeklyTask with result
        $tasks = \App\Models\WeeklyTask::with('result')
            ->where('department_id', $deptId)
            ->where('year', $prevYear)
            ->where('month', $prevMonth)
            ->where('week_number', $prevWeek)
            ->get();

        $totalTasks = $tasks->count();
        $doneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
        $notDoneTasks = $tasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
        $unratedTasks = $tasks->filter(fn($t) => !$t->result || !in_array($t->result->result, ['DONE', 'NOT_DONE']))->count();
        $calcRate = $totalTasks > 0 ? round(($doneTasks / $totalTasks) * 100, 1) : 0;

        $hasData = ($totalTasks > 0)
            || ($report !== null && !in_array($report->submission_status, ['MISSING', 'NOT_SUBMITTED']) && $report->status !== 'DRAFT')
            || ($submission !== null && !in_array($submission->status, ['MISSING', 'NOT_SUBMITTED', 'DRAFT', 'WAITING']));

        // Always prefer live task calculations when tasks exist so pre-created MISSING placeholders (0/0/0%) never override actual results
        if ($totalTasks > 0) {
            $completionRate = $calcRate;
            $doneCount = $doneTasks;
            $notDoneCount = $notDoneTasks;
            $totalCount = $totalTasks;
        } else {
            $completionRate = $report ? (float)$report->completion_percentage : 0;
            $doneCount = $report ? (int)$report->done_tasks : 0;
            $notDoneCount = $report ? (int)$report->not_done_tasks : 0;
            $totalCount = $report ? (int)$report->total_tasks : 0;
        }

        $timingStatus = ($report && in_array($report->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED']))
            ? $report->submission_status
            : (($submission && !empty($submission->status)) ? $submission->status : ($report->submission_status ?? ($hasData ? 'SUBMITTED' : 'NOT_RECORDED')));
        $remarks = $submission->remarks ?? ($report->notes ?? '');

        // Check if delay was approved by GM
        $isDelayApproved = ($submission && ($submission->status === 'DELAY_APPROVED' || $submission->delay_status === 'APPROVED'))
            || ($report && ($report->submission_status === 'DELAY_APPROVED' || $report->delay_status === 'APPROVED'));

        // Check if officially submitted or approved
        $isSubmitted = ($submission && in_array($submission->status, ['ON_TIME', 'LATE', 'SUBMITTED', 'DELAY_APPROVED']) && !empty($submission->submitted_at))
            || ($report && in_array($report->status, ['SUBMITTED', 'APPROVED']));

        // Evaluation is completed if all scheduled tasks have been evaluated (DONE or NOT_DONE)
        $isEvaluated = ($totalTasks > 0) ? ($unratedTasks === 0) : true;

        // Is last week performance completed / satisfied?
        // Satisfied if: delay is approved, OR already submitted, OR all scheduled tasks evaluated, OR no tasks were scheduled
        $isComplete = $isDelayApproved || $isSubmitted || ($totalTasks > 0 && $unratedTasks === 0) || ($totalTasks === 0);

        // Mandatory check:
        // Last week's performance is ONLY missing if:
        // Prior week had tasks scheduled ($totalTasks > 0) AND has unevaluated tasks ($unratedTasks > 0) AND delay is not approved AND not already submitted.
        $isMandatoryMissing = ($totalTasks > 0 && $unratedTasks > 0 && !$isDelayApproved && !$isSubmitted);

        return [
            'has_data' => $hasData,
            'prev_year' => $prevYear,
            'prev_month' => $prevMonth,
            'prev_week' => $prevWeek,
            'total_tasks' => $totalCount,
            'done_tasks' => $doneCount,
            'not_done_tasks' => $notDoneCount,
            'unrated_tasks' => $unratedTasks,
            'completion_rate' => $completionRate,
            'timing_status' => $timingStatus,
            'is_submitted' => $isSubmitted,
            'is_delay_approved' => $isDelayApproved,
            'is_complete' => $isComplete,
            'is_mandatory_missing' => $isMandatoryMissing,
            'remarks' => $remarks,
            'report' => $report,
            'submission' => $submission,
        ];
    }
}

if (!function_exists('evaluate_weekly_cycle_compliance')) {
    /**
     * Single source of truth for evaluating a department's weekly cycle compliance
     * (Week W Performance + Week W+1 Plan), preventing 0% overrides, stale Plan/Submission
     * collisions, or empty departments counting as 100% compliant.
     */
    function evaluate_weekly_cycle_compliance(int $deptId, string $year, string $month, int $perfWeek, ?array $preloaded = null): array
    {
        $nextPeriod = get_next_planning_week($year, $month, $perfWeek);
        $planYear = $nextPeriod['year'];
        $planMonth = $nextPeriod['month'];
        $planWeek = $nextPeriod['week'];

        $report = ($preloaded && array_key_exists('report', $preloaded))
            ? $preloaded['report']
            : \App\Models\WeeklyReport::where('department_id', $deptId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('week_number', $perfWeek)
                ->first();

        $submission = ($preloaded && array_key_exists('submission', $preloaded))
            ? $preloaded['submission']
            : \App\Models\Submission::where('department_id', $deptId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('week_number', $perfWeek)
                ->first();

        $upcomingPlan = ($preloaded && array_key_exists('upcoming_plan', $preloaded))
            ? $preloaded['upcoming_plan']
            : \App\Models\WeeklyPlan::where('department_id', $deptId)
                ->where('year', $planYear)
                ->where('month', $planMonth)
                ->where('week_number', $planWeek)
                ->first();

        if ($preloaded && isset($preloaded['live_total'])) {
            $liveTotal = (int)$preloaded['live_total'];
            $liveDone = (int)($preloaded['live_done'] ?? 0);
            $liveNotDone = (int)($preloaded['live_not_done'] ?? 0);
            $liveUnrated = (int)($preloaded['live_unrated'] ?? max(0, $liveTotal - $liveDone - $liveNotDone));
        } else {
            $tasks = \App\Models\WeeklyTask::with('result')
                ->where('department_id', $deptId)
                ->where('year', $year)
                ->where('month', $month)
                ->where('week_number', $perfWeek)
                ->get();
            $liveTotal = $tasks->count();
            $liveDone = $tasks->filter(fn($t) => $t->result && $t->result->result === 'DONE')->count();
            $liveNotDone = $tasks->filter(fn($t) => $t->result && $t->result->result === 'NOT_DONE')->count();
            $liveUnrated = max(0, $liveTotal - $liveDone - $liveNotDone);
        }

        $liveRate = $liveTotal > 0 ? round(($liveDone / $liveTotal) * 100, 1) : 0;

        $upcomingPlanTasks = ($preloaded && isset($preloaded['upcoming_plan_tasks']))
            ? (int)$preloaded['upcoming_plan_tasks']
            : \App\Models\WeeklyTask::where('department_id', $deptId)
                ->where('year', $planYear)
                ->where('month', $planMonth)
                ->where('week_number', $planWeek)
                ->count();

        $deadlineCarbon = ($preloaded && !empty($preloaded['deadline_carbon']))
            ? $preloaded['deadline_carbon']
            : get_weekly_cycle_deadline($year, $month, $perfWeek)['deadline_carbon'];

        $normalizeTs = function ($ts) {
            if (!$ts) return null;
            return $ts instanceof \DateTimeInterface
                ? \Carbon\Carbon::instance($ts)->timezone('Africa/Addis_Ababa')
                : \Carbon\Carbon::parse($ts, 'Africa/Addis_Ababa')->timezone('Africa/Addis_Ababa');
        };

        $isPerfDelayApproved = ($submission && $submission->isDelayApproved())
            || ($report && $report->isDelayApproved());
        $isPlanDelayApproved = ($upcomingPlan && ($upcomingPlan->isDelayApproved() || $upcomingPlan->submission_status === 'DELAY_APPROVED'));
        $isDelayApproved = $isPerfDelayApproved || $isPlanDelayApproved;

        $isDelayPending = ($submission && $submission->isDelayPending())
            || ($report && $report->isDelayPending())
            || ($upcomingPlan && $upcomingPlan->isDelayPending());

        $delayReason = $submission->delay_reason ?? ($report->delay_reason ?? ($upcomingPlan->delay_reason ?? null));
        $delayGmNotes = $submission->delay_gm_notes ?? ($report->delay_gm_notes ?? ($upcomingPlan->delay_gm_notes ?? null));

        // Verify genuinely submitted Performance Report (reject pre-created MISSING/DRAFT placeholders and empty 0-task orphans)
        $reportSubmitted = $report
            && !in_array($report->status, ['DRAFT'])
            && !in_array($report->submission_status, ['MISSING', 'NOT_SUBMITTED'])
            && (!empty($report->submitted_at) || in_array($report->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED']))
            && ($liveTotal > 0 || $isPerfDelayApproved);

        $subSubmitted = $submission
            && !empty($submission->submitted_at)
            && !in_array($submission->status, ['MISSING', 'NOT_SUBMITTED', 'DRAFT', 'WAITING'])
            && ($liveTotal > 0 || $isPerfDelayApproved || ($report && !in_array($report->status, ['DRAFT']) && $report->submission_status !== 'MISSING'));

        $perfSubmitted = $isPerfDelayApproved || $reportSubmitted || $subSubmitted;

        // Verify genuinely submitted Upcoming Plan (must have scheduled tasks > 0 or GM delay approval)
        $planSubmitted = $upcomingPlan && ($isPlanDelayApproved || (
            $upcomingPlanTasks > 0
            && (!empty($upcomingPlan->submitted_at) || in_array($upcomingPlan->status, ['SUBMITTED', 'APPROVED', 'LOCKED']))
        ));

        $perfSubmittedAt = null;
        if ($perfSubmitted) {
            $perfSubmittedAt = $normalizeTs($report?->submitted_at ?? $submission?->submitted_at);
        }
        $planSubmittedAt = null;
        if ($planSubmitted) {
            $planSubmittedAt = $normalizeTs($upcomingPlan?->submitted_at ?? $upcomingPlan?->updated_at);
        }

        // Strict late detection across timestamps and recorded statuses (LATE always overrides stale ON_TIME)
        $isPerfLate = false;
        if ($perfSubmitted && !$isPerfDelayApproved) {
            if (($report && $report->submission_status === 'LATE') || ($submission && $submission->status === 'LATE')) {
                $isPerfLate = true;
            } elseif ($perfSubmittedAt && $deadlineCarbon && $perfSubmittedAt->gt($deadlineCarbon)) {
                $isPerfLate = true;
            }
        }

        $isPlanLate = false;
        if ($planSubmitted && !$isPlanDelayApproved) {
            if ($upcomingPlan && $upcomingPlan->submission_status === 'LATE') {
                $isPlanLate = true;
            } elseif ($planSubmittedAt && $deadlineCarbon && $planSubmittedAt->gt($deadlineCarbon)) {
                $isPlanLate = true;
            }
        }

        // Single-week Performance Status (used on GM Dashboard Tab 2 & Scorecard)
        if ($isPerfDelayApproved) {
            $perfStatus = 'DELAY_APPROVED';
        } elseif ($perfSubmitted) {
            $perfStatus = $isPerfLate ? 'LATE' : 'ON_TIME';
        } elseif ($liveTotal > 0) {
            $perfStatus = 'DRAFT';
        } else {
            $perfStatus = 'MISSING';
        }

        // Overall Closing Report Cycle Status (Performance Week W + Plan Week W+1)
        if ($isDelayApproved) {
            $cycleStatus = 'DELAY_APPROVED';
        } elseif ($perfSubmitted || $planSubmitted) {
            $cycleStatus = ($isPerfLate || $isPlanLate) ? 'LATE' : 'ON_TIME';
        } elseif ($liveTotal > 0 || $upcomingPlanTasks > 0) {
            $cycleStatus = 'DRAFT';
        } else {
            $cycleStatus = 'MISSING';
        }

        // Choose most accurate submission timestamp (preferring the late one if late)
        $displaySubmittedAt = $perfSubmittedAt ?? $planSubmittedAt;
        if ($isPlanLate && $planSubmittedAt && (!$isPerfLate || !$perfSubmittedAt || $planSubmittedAt->gt($perfSubmittedAt))) {
            $displaySubmittedAt = $planSubmittedAt;
        } elseif ($perfSubmittedAt && $planSubmittedAt && $planSubmittedAt->gt($perfSubmittedAt)) {
            $displaySubmittedAt = $planSubmittedAt;
        }

        return [
            'perf_week' => $perfWeek,
            'plan_week' => $planWeek,
            'live_total' => $liveTotal,
            'live_done' => $liveDone,
            'live_not_done' => $liveNotDone,
            'live_unrated' => $liveUnrated,
            'live_rate' => $liveRate,
            'upcoming_plan_tasks' => $upcomingPlanTasks,
            'perf_submitted' => $perfSubmitted,
            'plan_submitted' => $planSubmitted,
            'is_delay_approved' => $isDelayApproved,
            'is_delay_pending' => $isDelayPending,
            'is_perf_late' => $isPerfLate,
            'is_plan_late' => $isPlanLate,
            'perf_status' => $perfStatus,
            'status' => $cycleStatus,
            'submitted_at' => $displaySubmittedAt,
            'perf_submitted_at' => $perfSubmittedAt,
            'plan_submitted_at' => $planSubmittedAt,
            'delay_reason' => $delayReason,
            'delay_gm_notes' => $delayGmNotes,
            'approval_status' => $report->approval_status ?? ($submission->approval_status ?? 'PENDING'),
            'report' => $report,
            'submission' => $submission,
            'upcoming_plan' => $upcomingPlan,
        ];
    }
}

if (!function_exists('build_weekly_task_scheduled_notification')) {
    /**
     * Build the consolidated notification for Weekly Task Scheduled with Last Week Performance Report.
     */
    function build_weekly_task_scheduled_notification(
        \App\Models\Department $dept,
        string $year,
        string $month,
        int $weekNumber,
        $tasks,
        array $lastWeekPerf,
        ?string $remarks = null,
        $user = null,
        string $planCompliance = 'ON_TIME'
    ): array {
        $deptCode = htmlspecialchars($dept->department_code ?? "Dept #{$dept->id}", ENT_QUOTES, 'UTF-8');
        $deptName = htmlspecialchars($dept->department_name ?? 'Department', ENT_QUOTES, 'UTF-8');
        $submitterName = $user ? htmlspecialchars($user->full_name ?: ($user->username ?: 'Department Head'), ENT_QUOTES, 'UTF-8') : 'Department Head';

        $totalTasks = $tasks->count();
        $stratCount = $tasks->where('plan_type', 'STRATEGY')->count();
        $opsCount = $tasks->where('plan_type', 'OPERATIONAL')->count();
        $gmAddedCount = $tasks->where('plan_type', 'GM_ADDED')->count();

        $planTimingBadge = match ($planCompliance) {
            'DELAY_APPROVED' => '🔵 DELAY APPROVED (EXCUSED ON-TIME)',
            'LATE' => '🟡 LATE',
            default => '🟢 ON-TIME',
        };

        // 1. Notification Title
        $notifTitle = "📝 Weekly Task Scheduled: {$deptCode}";

        // 2. Scheduled Weekly Tasks Section
        $breakdownParts = ["{$stratCount} Strategic", "{$opsCount} Operational"];
        if ($gmAddedCount > 0) {
            $breakdownParts[] = "{$gmAddedCount} GM Added";
        }
        $msg = "<b>{$deptName}</b> has officially submitted their <b>Weekly Task Schedule</b> for <b>Week {$weekNumber} ({$month} {$year})</b>.\n"
             . "👤 <i>Submitted by:</i> {$submitterName}\n"
             . "⏱️ <b>Plan Timing:</b> <b>{$planTimingBadge}</b>\n\n"
             . "📋 <b>WEEK {$weekNumber} SCHEDULED TASKS ({$totalTasks} Total)</b>\n"
             . "• <b>Breakdown:</b> " . implode(' | ', $breakdownParts) . "\n\n";

        $displayTasks = $tasks->take(10);
        $taskNum = 1;
        foreach ($displayTasks as $t) {
            $tTitle = htmlspecialchars($t->task_title, ENT_QUOTES, 'UTF-8');
            $msg .= "{$taskNum}. <b>{$tTitle}</b>\n";
            $taskNum++;
        }

        if ($totalTasks > 10) {
            $remaining = $totalTasks - 10;
            $msg .= "   <i>... and {$remaining} more task(s) (view Plan Voucher)</i>\n";
        }

        // 3. Last Week Performance Report Section
        $prevWeek = $lastWeekPerf['prev_week'] ?? max(1, $weekNumber - 1);
        $prevMonth = $lastWeekPerf['prev_month'] ?? $month;
        $prevYear = $lastWeekPerf['prev_year'] ?? $year;

        $msg .= "\n━━━━━━━━━━━━━━━━━━━━━━━━━━\n"
              . "📊 <b>LAST WEEK PERFORMANCE REPORT (Week {$prevWeek}, {$prevMonth} {$prevYear})</b>\n";

        if (!empty($lastWeekPerf['has_data'])) {
            $timingRaw = $lastWeekPerf['timing_status'] ?? 'ON_TIME';
            $timingBadge = match ($timingRaw) {
                'ON_TIME' => '🟢 ON-TIME',
                'LATE' => '🟡 LATE',
                'MISSING' => '🔴 MISSING',
                default => '⚪ ' . str_replace('_', ' ', $timingRaw),
            };

            $compRate = $lastWeekPerf['completion_rate'];
            $done = $lastWeekPerf['done_tasks'];
            $notDone = $lastWeekPerf['not_done_tasks'];
            $tot = $lastWeekPerf['total_tasks'];

            $msg .= "• <b>Completion Rate:</b> <b>{$compRate}%</b>\n"
                  . "• <b>Binary Execution:</b> <b>{$done} DONE</b> &bull; <b>{$notDone} NOT DONE</b> ({$tot} planned)\n"
                  . "• <b>Submission Status:</b> <b>{$timingBadge}</b>\n";

            if (!empty($lastWeekPerf['remarks'])) {
                $safeRem = htmlspecialchars($lastWeekPerf['remarks'], ENT_QUOTES, 'UTF-8');
                $msg .= "• <b>Remarks:</b> <i>\"{$safeRem}\"</i>\n";
            }
        } else {
            $msg .= "• <i>Initial cycle — no prior week performance record recorded on portal.</i>\n";
        }

        // Optional Remarks for current submission
        if (!empty($remarks)) {
            $safeNotes = htmlspecialchars($remarks, ENT_QUOTES, 'UTF-8');
            $msg .= "\n💬 <b>Department Head Remarks:</b> <i>\"{$safeNotes}\"</i>\n";
        }

        $msg .= "━━━━━━━━━━━━━━━━━━━━━━━━━━";

        // Vouchers URLs
        $planVoucherUrl = route('weekly.voucher', [
            'department_id' => $dept->id,
            'year' => $year,
            'month' => $month,
            'week' => $weekNumber,
            'type' => 'plan',
        ]);

        $perfVoucherUrl = route('weekly.voucher', [
            'department_id' => $dept->id,
            'year' => $prevYear,
            'month' => $prevMonth,
            'week' => $prevWeek,
            'type' => 'performance',
        ]);

        $replyMarkup = [
            'inline_keyboard' => [
                [
                    ['text' => "📝 View Week {$weekNumber} Plan Voucher", 'url' => $planVoucherUrl],
                ],
                [
                    ['text' => "📊 View Week {$prevWeek} Performance Voucher", 'url' => $perfVoucherUrl],
                ],
            ]
        ];

        return [
            'title' => $notifTitle,
            'message' => $msg,
            'plan_voucher_url' => $planVoucherUrl,
            'perf_voucher_url' => $perfVoucherUrl,
            'reply_markup' => $replyMarkup,
        ];
    }
}

if (!function_exists('get_ethiopian_quarters')) {
    function get_ethiopian_quarters(): array
    {
        return [
            'Q1' => [
                'code' => 'Q1',
                'name' => 'Quarter 1 (1ኛ ሩብ ዓመት)',
                'label' => 'Q1 - 1st Quarter',
                'months' => ['Hamle', 'Nehase', 'Meskerem'],
                'months_am' => ['ሐምሌ', 'ነሐሴ', 'መስከረም'],
                'description' => 'Hamle, Nehase, Meskerem',
            ],
            'Q2' => [
                'code' => 'Q2',
                'name' => 'Quarter 2 (2ኛ ሩብ ዓመት)',
                'label' => 'Q2 - 2nd Quarter',
                'months' => ['Tikimt', 'Hidar', 'Tahsas'],
                'months_am' => ['ጥቅምት', 'ኅዳር', 'ታኅሣሥ'],
                'description' => 'Tikimt, Hidar, Tahsas',
            ],
            'Q3' => [
                'code' => 'Q3',
                'name' => 'Quarter 3 (3ኛ ሩብ ዓመት)',
                'label' => 'Q3 - 3rd Quarter',
                'months' => ['Tir', 'Yakatit', 'Megabit'],
                'months_am' => ['ጥር', 'የካቲት', 'መጋቢት'],
                'description' => 'Tir, Yakatit, Megabit',
            ],
            'Q4' => [
                'code' => 'Q4',
                'name' => 'Quarter 4 (4ኛ ሩብ ዓመት)',
                'label' => 'Q4 - 4th Quarter',
                'months' => ['Miazia', 'Ginbot', 'Sene'],
                'months_am' => ['ሚያዝያ', 'ግንቦት', 'ሰኔ'],
                'description' => 'Miazia, Ginbot, Sene',
            ],
        ];
    }
}

if (!function_exists('get_quarter_by_month')) {
    function get_quarter_by_month(?string $month): string
    {
        $norm = normalize_ethiopian_month($month);
        if ($norm === 'Pagumen' || $norm === 'Pagume') {
            return 'Q1';
        }
        $quarters = get_ethiopian_quarters();
        foreach ($quarters as $code => $info) {
            if (in_array($norm, $info['months'], true)) {
                return $code;
            }
        }
        return 'Q1';
    }
}

if (!function_exists('get_current_planning_quarter')) {
    function get_current_planning_quarter(): string
    {
        $currentMonth = kaldis_setting('current_planning_month', config('kaldis.current_planning_month', 'AUTO'));
        if ($currentMonth === 'AUTO' || empty($currentMonth)) {
            $currentMonth = get_current_ethiopian_month();
        }
        return get_quarter_by_month($currentMonth);
    }
}

if (!function_exists('is_monthly_plan_submitted')) {
    function is_monthly_plan_submitted(?\App\Models\MonthlySubmission $sub): bool
    {
        if (!$sub) {
            return false;
        }
        return $sub->isDelayApproved()
            || $sub->status === 'DELAY_APPROVED'
            || !empty($sub->submitted_at)
            || in_array($sub->status, ['ON_TIME', 'LATE', 'SUBMITTED', 'APPROVED']);
    }
}

if (!function_exists('is_monthly_report_submitted')) {
    function is_monthly_report_submitted(?\App\Models\MonthlyReport $report): bool
    {
        if (!$report) {
            return false;
        }
        return $report->status === 'SUBMITTED'
            || $report->isDelayApproved()
            || !empty($report->submitted_at);
    }
}

if (!function_exists('is_weekly_plan_submitted')) {
    function is_weekly_plan_submitted(?\App\Models\WeeklyPlan $weeklyPlan, ?\App\Models\Submission $submission = null): bool
    {
        if ($weeklyPlan) {
            if (
                in_array($weeklyPlan->status, ['SUBMITTED', 'APPROVED', 'LOCKED'])
                || $weeklyPlan->isDelayApproved()
                || in_array($weeklyPlan->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED', 'SUBMITTED'])
                || !empty($weeklyPlan->submitted_at)
            ) {
                return true;
            }
        }
        if ($submission) {
            if (
                $submission->isDelayApproved()
                || (!empty($submission->submitted_at) && !in_array($submission->status, ['MISSING', 'NOT_SUBMITTED', 'DRAFT', 'WAITING']))
            ) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('is_weekly_performance_submitted')) {
    function is_weekly_performance_submitted(?\App\Models\WeeklyReport $report, ?\App\Models\Submission $submission = null): bool
    {
        if ($report) {
            if ($report->isDelayApproved() || $report->submission_status === 'DELAY_APPROVED') {
                return true;
            }
            if (
                !in_array($report->status, ['DRAFT'])
                && !in_array($report->submission_status, ['MISSING', 'NOT_SUBMITTED'])
                && (
                    $report->status === 'SUBMITTED'
                    || !empty($report->submitted_at)
                    || in_array($report->submission_status, ['ON_TIME', 'LATE', 'DELAY_APPROVED'])
                )
            ) {
                return true;
            }
        }
        if ($submission) {
            if (
                $submission->isDelayApproved()
                || (!empty($submission->submitted_at) && !in_array($submission->status, ['MISSING', 'NOT_SUBMITTED', 'DRAFT', 'WAITING']))
            ) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('kaldis_permission_matrix')) {
    /**
     * Master Role Permissions Matrix (single source of truth for defaults & dynamic overrides).
     */
    function kaldis_permission_matrix(bool $applyCustomOverrides = true): array
    {
        $permissionMatrix = [
            'Strategy & Executive Governance' => [
                'View Corporate Annual Goals' => [
                    'desc' => 'View high-level corporate strategic objectives and department assignments',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Create & Edit Annual Goals' => [
                    'desc' => 'Define and edit annual strategic goals, targets and departmental weightings',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Delete Annual Goals' => [
                    'desc' => 'Delete annual strategic goals and clean up activation links',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Monthly Strategic Activation' => [
                    'desc' => 'Activate and prioritize specific annual goals for current Ethiopian month',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Access GM Executive Dashboard' => [
                    'desc' => 'Executive KPI tracking, cross-department submission heatmaps & scorecards',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Send Executive Telegram Reminders' => [
                    'desc' => 'Dispatch direct executive alerts and nudges to missing department heads',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => true,
                ],
                'GM Item-by-Item Plan & Performance Comments' => [
                    'desc' => 'Allow General Manager to add granular comments on individual plans, tasks, and performance results',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
            ],
            'Department Operations & Planning' => [
                'Formulate Monthly Plans' => [
                    'desc' => 'Create and draft departmental operational initiatives linked to active goals',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Edit Monthly Plans' => [
                    'desc' => 'Modify existing monthly plans (Department Heads limited by Maximum Repeat setting; GM & Admin unlimited)',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
                'Submit Monthly Package (Day 26)' => [
                    'desc' => 'Transmit final monthly plan package before Day 26 (17:00) cutoff in Ethiopian Calendar',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Edit Monthly Performance' => [
                    'desc' => 'Edit evaluated monthly performance status & notes (Department Heads limited by Maximum Repeat; GM & Admin unlimited)',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
                'Schedule Weekly Tasks' => [
                    'desc' => 'Breakdown monthly initiatives into actionable weekly deliverables for staff',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Edit Weekly Plans' => [
                    'desc' => 'Modify existing weekly task plans (Department Heads limited by Maximum Repeat setting; GM & Admin unlimited)',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
                'Evaluate Weekly Execution' => [
                    'desc' => 'Grade task results (DONE / NOT DONE) and record execution details',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Edit Weekly Performance' => [
                    'desc' => 'Edit evaluated weekly performance status & explanations (Department Heads limited by Maximum Repeat; GM & Admin unlimited)',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
            ],
            'Reporting, Compliance & Official Vouchers' => [
                'Submit Weekly Performance Report' => [
                    'desc' => 'Transmit weekly execution scorecard before Monday 6:30 LT (12:30 PM) deadline',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
                'Generate Official Monthly Voucher' => [
                    'desc' => 'Access and print cryptographically-verified official monthly plan voucher with security token',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Generate Official Weekly Voucher' => [
                    'desc' => 'Access and print signed official weekly execution confirmation voucher',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => true,
                ],
                'Organization Scorecard Analytics' => [
                    'desc' => 'View department compliance, timely submission rates and historical trends',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
                'Not Done Tasks Analysis' => [
                    'desc' => 'Review incomplete tasks, explanations, and recovery action plans',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => true, 'it_admin' => false,
                ],
                'Deadline Escalation Tracking' => [
                    'desc' => 'Review multi-tier escalation triggers for consecutive missed submissions',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => false,
                ],
            ],
            'System Administration & Security' => [
                'Master Administration Access' => [
                    'desc' => 'Access core administrative panels, configuration and database parameters',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Manage User Accounts & Roles' => [
                    'desc' => 'Create, edit, reset passwords, and assign system roles and departments',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => false,
                ],
                'Manage Departments' => [
                    'desc' => 'Create, edit, and configure corporate operational departments',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => false,
                ],
                'Configure Deadlines & Parameters' => [
                    'desc' => 'Update Ethiopian calendar cycles, Day 26 cutoff, and Monday reporting rules',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Telegram Bot & Webhook Setup' => [
                    'desc' => 'Configure Bot Father token, webhook URL, diagnostic tester, and polling',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
                'Immutable Audit Trail' => [
                    'desc' => 'Inspect comprehensive security audit logs and system trail',
                    'super_admin' => true, 'gm_management' => false, 'dept_head' => false, 'it_admin' => true,
                ],
            ],
            'Data Scoping & Boundary Rules' => [
                'Enterprise-Wide Data Scope' => [
                    'desc' => 'Unrestricted access to data across all company operational units',
                    'super_admin' => true, 'gm_management' => true, 'dept_head' => false, 'it_admin' => true,
                ],
                'Department-Scoped Isolation' => [
                    'desc' => 'Access is strictly limited to user assigned department only',
                    'super_admin' => false, 'gm_management' => false, 'dept_head' => true, 'it_admin' => false,
                ],
            ],
        ];

        if ($applyCustomOverrides) {
            $customPermsRaw = kaldis_setting('custom_role_permissions', '');
            $customPerms = !empty($customPermsRaw) ? json_decode($customPermsRaw, true) : null;
            if (is_array($customPerms)) {
                foreach ($permissionMatrix as $cat => &$perms) {
                    foreach ($perms as $pName => &$pData) {
                        $pKey = \Illuminate\Support\Str::slug($pName, '_');
                        foreach (['super_admin', 'gm_management', 'dept_head', 'it_admin'] as $rName) {
                            if (isset($customPerms[$rName]) && array_key_exists($pKey, $customPerms[$rName])) {
                                $pData[$rName] = !empty($customPerms[$rName][$pKey]);
                            }
                        }
                    }
                }
                unset($perms, $pData);
            }
        }

        return $permissionMatrix;
    }
}

if (!function_exists('user_has_permission')) {
    /**
     * Evaluate whether a user (default Auth::user()) has the given permission slug
     * based on the Role Permissions Matrix + custom_role_permissions overrides.
     */
    function user_has_permission(string $permissionSlug, ?\App\Models\User $user = null): bool
    {
        $user = $user ?: \Illuminate\Support\Facades\Auth::user();
        if (!$user) {
            return false;
        }

        $roleKey = $user->getPermissionRoleKey();
        $matrix = kaldis_permission_matrix(true);

        foreach ($matrix as $perms) {
            foreach ($perms as $pName => $pData) {
                $pKey = \Illuminate\Support\Str::slug($pName, '_');
                if ($pKey === $permissionSlug) {
                    return !empty($pData[$roleKey]);
                }
            }
        }

        return false;
    }
}

if (!function_exists('kaldis_max_edit_repeats')) {
    /**
     * Get the configured Maximum Edit Repeats for a planning/performance category.
     * Returns -1 for Unlimited, 0 for locked (no edits allowed), or positive integer >= 1.
     */
    function kaldis_max_edit_repeats(string $category): int
    {
        $settingKey = match ($category) {
            'monthly_plan' => 'max_edit_repeat_monthly_plan',
            'weekly_plan' => 'max_edit_repeat_weekly_plan',
            'monthly_performance' => 'max_edit_repeat_monthly_performance',
            'weekly_performance' => 'max_edit_repeat_weekly_performance',
            default => null,
        };

        if ($settingKey === null) {
            return 2;
        }

        $raw = kaldis_setting($settingKey, '2');
        if ($raw === '' || $raw === null) {
            return 2;
        }
        $val = (int)$raw;
        if ($val < 0) {
            return -1;
        }
        return min(100, $val);
    }
}

if (!function_exists('kaldis_can_edit_item')) {
    /**
     * Determine if a user can edit a Monthly Plan, Weekly Task, Monthly Performance, or Weekly Performance
     * based on Role Permissions Matrix and per-item Maximum Repeat limits.
     *
     * Super Admin & GM have unlimited edits when their role has the edit permission.
     * Other roles (e.g., Department Head) are capped by kaldis_max_edit_repeats($category).
     */
    function kaldis_can_edit_item(
        string $category,
        int $currentEditCount = 0,
        ?\App\Models\User $user = null,
        ?int $departmentId = null,
        ?object $item = null
    ): array {
        $user = $user ?: \Illuminate\Support\Facades\Auth::user();
        $used = max(0, $currentEditCount);
        $max = kaldis_max_edit_repeats($category);

        $meta = match ($category) {
            'monthly_plan' => ['slug' => 'edit_monthly_plans', 'label' => 'monthly plans'],
            'weekly_plan' => ['slug' => 'edit_weekly_plans', 'label' => 'weekly plans'],
            'monthly_performance' => ['slug' => 'edit_monthly_performance', 'label' => 'monthly performance evaluations'],
            'weekly_performance' => ['slug' => 'edit_weekly_performance', 'label' => 'weekly performance evaluations'],
            default => ['slug' => '', 'label' => 'items'],
        };

        if (!$user) {
            return [
                'allowed' => false,
                'has_permission' => false,
                'limit_reached' => false,
                'unlimited' => false,
                'used' => $used,
                'max' => $max,
                'remaining' => 0,
                'reason' => 'Authentication required.',
            ];
        }

        if ($departmentId !== null && !$user->canAccessAllDepartments() && (int)$user->department_id !== (int)$departmentId) {
            return [
                'allowed' => false,
                'has_permission' => false,
                'limit_reached' => false,
                'unlimited' => false,
                'used' => $used,
                'max' => $max,
                'remaining' => 0,
                'reason' => 'Unauthorized department.',
            ];
        }

        $isExecutive = $user->isSuperAdmin() || $user->isGM();

        // Protect GM-added directives from being altered by non-GM/non-Admin users
        if (!$isExecutive && $item !== null) {
            if ($category === 'monthly_plan' && ($item->plan_type ?? null) === 'GM_ADDED') {
                return [
                    'allowed' => false,
                    'has_permission' => false,
                    'limit_reached' => false,
                    'unlimited' => false,
                    'used' => $used,
                    'max' => $max,
                    'remaining' => 0,
                    'reason' => 'Only General Management or Administrators can edit GM Added monthly plans.',
                ];
            }
            if ($category === 'weekly_plan' && (($item->plan_type ?? null) === 'GM_ADDED' || ($item->task_type ?? null) === 'GM_ADDED')) {
                return [
                    'allowed' => false,
                    'has_permission' => false,
                    'limit_reached' => false,
                    'unlimited' => false,
                    'used' => $used,
                    'max' => $max,
                    'remaining' => 0,
                    'reason' => 'Only General Management or Administrators can edit GM Added weekly tasks.',
                ];
            }
        }

        $hasPerm = $meta['slug'] !== '' ? user_has_permission($meta['slug'], $user) : false;
        if (!$hasPerm) {
            return [
                'allowed' => false,
                'has_permission' => false,
                'limit_reached' => false,
                'unlimited' => $isExecutive,
                'used' => $used,
                'max' => $max,
                'remaining' => 0,
                'reason' => "Permission denied. Your role does not have permission to edit {$meta['label']}.",
            ];
        }

        if ($isExecutive || $max < 0) {
            return [
                'allowed' => true,
                'has_permission' => true,
                'limit_reached' => false,
                'unlimited' => true,
                'used' => $used,
                'max' => $max,
                'remaining' => null,
                'reason' => null,
            ];
        }

        if ($used >= $max) {
            $reason = $max === 0
                ? "Editing {$meta['label']} is locked (Maximum Repeat is set to 0)."
                : "Maximum edit repeat limit reached ({$used}/{$max} edits used). Contact General Management or Administrator.";

            return [
                'allowed' => false,
                'has_permission' => true,
                'limit_reached' => true,
                'unlimited' => false,
                'used' => $used,
                'max' => $max,
                'remaining' => 0,
                'reason' => $reason,
            ];
        }

        return [
            'allowed' => true,
            'has_permission' => true,
            'limit_reached' => false,
            'unlimited' => false,
            'used' => $used,
            'max' => $max,
            'remaining' => $max - $used,
            'reason' => null,
        ];
    }
}




