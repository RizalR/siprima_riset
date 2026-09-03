<?php

const SERVICE_HOURS_TIMEZONE = 'Asia/Makassar';
const SERVICE_HOURS_ENABLED = false; // Set to true to enable service hours enforcement
const SERVICE_HOURS_OPEN_SECONDS = 8 * 3600; // 08:00:00
const SERVICE_HOURS_CLOSE_SECONDS = 15 * 3600 + 30 * 60; // 15:30:00

function service_hours_special_events(): array
{
    return [
        '2026-09-02' => [
            'type' => 'network_maintenance',
            'title' => 'Pemberitahuan Perbaikan Jaringan',
            'announcement_seconds' => SERVICE_HOURS_OPEN_SECONDS,
            'close_seconds' => 13 * 3600, // 13:00:00 WITA
            //'close_seconds' => (10 * 3600) + (23 * 60),
            'reason' => 'perbaikan jaringan',
            'message_upcoming' => 'Sehubungan dengan perbaikan jaringan, layanan Identitas Online (Umum) dan ADD akan ditutup sementara mulai pukul {close_time} WITA. Layanan KUA/PASUTRI, AHLAK/Puskesmas, dan ST SEHATI tetap tersedia 24 jam.',
            'message_active' => 'Sehubungan dengan perbaikan jaringan, layanan Identitas Online (Umum) dan ADD ditutup sementara sejak pukul {close_time} WITA. Layanan KUA/PASUTRI, AHLAK/Puskesmas, dan ST SEHATI tetap tersedia 24 jam.',
            'button_label' => 'Saya Mengerti',
        ],
    ];
}

function service_hours_special_close_seconds(): array
{
    $closeSeconds = [
        '2026-05-26' => 14 * 3600, // 14:00:00 WITA
    ];

    foreach (service_hours_special_events() as $date => $event) {
        $closeSeconds[$date] = (int)$event['close_seconds'];
    }

    return $closeSeconds;
}

function service_hours_special_close_reasons(): array
{
    $reasons = [];

    foreach (service_hours_special_events() as $date => $event) {
        $reasons[$date] = (string)$event['reason'];
    }

    return $reasons;
}

function service_hours_event_notice(?DateTimeImmutable $now = null): ?array
{
    $timezone = new DateTimeZone(SERVICE_HOURS_TIMEZONE);
    $current = $now ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $currentDate = $current->format('Y-m-d');
    $event = service_hours_special_events()[$currentDate] ?? null;

    if ($event === null) {
        return null;
    }

    $secondsNow = ((int)$current->format('H') * 3600) + ((int)$current->format('i') * 60) + (int)$current->format('s');
    $announcementSeconds = (int)($event['announcement_seconds'] ?? 0);

    if ($secondsNow < $announcementSeconds) {
        return null;
    }

    $closeSeconds = (int)$event['close_seconds'];
    $closeLabel = sprintf('%02d.%02d', intdiv($closeSeconds, 3600), intdiv($closeSeconds % 3600, 60));
    $isActive = $secondsNow >= $closeSeconds;
    $messageTemplate = $isActive ? (string)$event['message_active'] : (string)$event['message_upcoming'];
    $message = str_replace('{close_time}', $closeLabel, $messageTemplate);

    return [
        'type' => (string)$event['type'],
        'title' => (string)$event['title'],
        'message' => $message,
        'state' => $isActive ? 'active' : 'upcoming',
        'close_time' => str_replace('.', ':', $closeLabel) . ':00',
        'button_label' => (string)$event['button_label'],
    ];
}

function service_hours_holidays(): array
{
    return [
        '2026-05-01' => 'Hari Buruh Internasional (May Day)',
        '2026-05-14' => 'Libur Nasional Kenaikan Yesus Kristus',
        '2026-05-15' => 'Cuti Bersama Kenaikan Yesus Kristus',
        '2026-05-27' => 'Hari Raya Idul Adha',
        '2026-05-28' => 'Cuti Bersama Idul Adha',
        '2026-06-01' => 'Libur Nasional Hari Lahir Pancasila',
        '2026-06-16' => 'Tahun Baru Islam 1448 Hijriah',
        '2026-06-24' => 'Perbaikan jaringan',
    ];
}

function service_hours_status(?DateTimeImmutable $now = null): array
{
    $timezone = new DateTimeZone(SERVICE_HOURS_TIMEZONE);
    $current = $now ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);

    $currentDate = $current->format('Y-m-d');
    $closeSeconds = service_hours_special_close_seconds()[$currentDate] ?? SERVICE_HOURS_CLOSE_SECONDS;
    $specialCloseReason = service_hours_special_close_reasons()[$currentDate] ?? null;
    $closeLabel = sprintf('%02d.%02d', intdiv($closeSeconds, 3600), intdiv($closeSeconds % 3600, 60));
    $label = 'Senin - Jumat, 08.00 - ' . $closeLabel . ' WITA';
    $secondsNow = ((int)$current->format('H') * 3600) + ((int)$current->format('i') * 60) + (int)$current->format('s');
    $dayOfWeek = (int)$current->format('N'); // 1=Senin ... 7=Minggu
    $isWeekday = $dayOfWeek >= 1 && $dayOfWeek <= 5;
    $isWithinTimeRange = $secondsNow >= SERVICE_HOURS_OPEN_SECONDS && $secondsNow < $closeSeconds;
    $holidays = service_hours_holidays();
    $holidayName = $holidays[$currentDate] ?? null;
    $isHoliday = $holidayName !== null;
    $isOpen = !$isHoliday && $isWeekday && $isWithinTimeRange;
    $closedReason = null;

    if ($isHoliday) {
        $closedReason = 'holiday';
    } elseif (!$isWeekday) {
        $closedReason = 'weekend';
    } elseif (!$isWithinTimeRange) {
        $closedReason = 'outside_hours';
    }

    if (!SERVICE_HOURS_ENABLED) {
        $isOpen = true;
        $closedReason = null;
    }

    return [
        'is_open' => $isOpen,
        'is_weekday' => $isWeekday,
        'is_holiday' => $isHoliday,
        'holiday_name' => $holidayName,
        'special_close_reason' => $specialCloseReason,
        'closed_reason' => $closedReason,
        'timezone' => SERVICE_HOURS_TIMEZONE,
        'label' => $label,
        'close_time' => str_replace('.', ':', $closeLabel) . ':00',
        'current_time' => $current->format('H:i:s'),
        'current_date' => $currentDate
    ];
}

function service_hours_closed_message(): string
{
    $status = service_hours_status();
    if (($status['closed_reason'] ?? null) === 'holiday') {
        return 'Layanan Identitas Online (Umum) dan ADD (Adminduk Dari Desa) tutup sementara pada ' . $status['current_date'] . ' karena ' . $status['holiday_name'] . '. Layanan akan normal kembali setelah hari tersebut. Layanan KUA/PASUTRI, AHLAK/Puskesmas, dan ST SEHATI tetap buka 24 jam.';
    }

    $reason = !empty($status['special_close_reason'])
        ? ' karena ' . $status['special_close_reason']
        : '';

    return 'Layanan Identitas Online (Umum) dan ADD (Adminduk Dari Desa) saat ini tutup' . $reason . '. Jam pelayanan: ' . $status['label'] . '. Layanan KUA/PASUTRI, AHLAK/Puskesmas, dan ST SEHATI tetap buka 24 jam.';
}

function service_hours_seconds_until_close(?DateTimeImmutable $now = null): ?int
{
    if (!SERVICE_HOURS_ENABLED) {
        return null;
    }

    $timezone = new DateTimeZone(SERVICE_HOURS_TIMEZONE);
    $current = $now ? $now->setTimezone($timezone) : new DateTimeImmutable('now', $timezone);
    $status = service_hours_status($current);

    if (!$status['is_open']) {
        return null;
    }

    $currentDate = $current->format('Y-m-d');
    $closeSeconds = service_hours_special_close_seconds()[$currentDate] ?? SERVICE_HOURS_CLOSE_SECONDS;
    $secondsNow = ((int)$current->format('H') * 3600) + ((int)$current->format('i') * 60) + (int)$current->format('s');

    return max(0, $closeSeconds - $secondsNow);
}

function service_hours_register_auto_logout_reload(): void
{
    static $registered = false;

    if ($registered) {
        return;
    }

    $secondsUntilClose = service_hours_seconds_until_close();
    if ($secondsUntilClose === null) {
        return;
    }

    $registered = true;
    $delayMs = max(0, $secondsUntilClose * 1000);

    ob_start(function (string $buffer) use ($delayMs): string {
        foreach (headers_list() as $header) {
            if (stripos($header, 'Content-Type:') === 0 && stripos($header, 'text/html') === false) {
                return $buffer;
            }
        }

        if (stripos($buffer, '</body>') === false) {
            return $buffer;
        }

        $script = "\n<script>\n(function () {\n    window.setTimeout(function () {\n        window.location.reload();\n    }, " . $delayMs . ");\n}());\n</script>\n";
        $updatedBuffer = preg_replace('/<\/body\s*>/i', $script . '</body>', $buffer, 1);

        return $updatedBuffer ?? $buffer;
    });
}
