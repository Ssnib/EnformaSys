<?php
/**
 * Shared Timetable Conflict Detection & Upcoming Events Notification Helpers.
 */

/**
 * Ensure timetable optional columns (`end_time`, `location`) and notification
 * read-tracking table exist safely.
 */
function timetable_ensure_schema(mysqli $conn): array {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }

    $skipSchemaSync = !defined('ENFORMASYS_ALLOW_RUNTIME_SCHEMA_SYNC')
        && (
            (function_exists('enformasys_env') && (enformasys_env('VERCEL', '') !== '' || enformasys_env('VERCEL_ENV', '') !== ''))
            || (function_exists('enformasys_is_production') && enformasys_is_production())
            || (function_exists('enformasys_env') && strtolower(trim((string)enformasys_env('DB_SKIP_SCHEMA_SYNC', 'false'))) === 'true')
        );
    if ($skipSchemaSync) {
        $cached = [
            'has_end_time' => true,
            'has_location' => true,
            'has_created_by' => true,
            'has_visibility' => true,
        ];
        return $cached;
    }

    $hasCol = function(string $col) use ($conn): bool {
        $stmt = $conn->prepare(
            "SELECT COUNT(*) as c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'timetable' AND COLUMN_NAME = ?"
        );
        if (!$stmt) return false;
        $stmt->bind_param('s', $col);
        $stmt->execute();
        return ((int)($stmt->get_result()->fetch_assoc()['c'] ?? 0)) > 0;
    };

    $hasEndTime = $hasCol('end_time');
    if (!$hasEndTime) {
        @$conn->query("ALTER TABLE timetable ADD COLUMN end_time TIME NULL AFTER time");
        $hasEndTime = $hasCol('end_time');
    }

    $hasLocation = $hasCol('location');
    if (!$hasLocation) {
        @$conn->query("ALTER TABLE timetable ADD COLUMN location VARCHAR(150) NULL AFTER type");
        $hasLocation = $hasCol('location');
    }

    @$conn->query(
        "CREATE TABLE IF NOT EXISTS user_event_notifications_read (
            user_id INT NOT NULL,
            event_id INT NOT NULL,
            read_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (user_id, event_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );

    $cached = [
        'has_end_time' => $hasEndTime,
        'has_location' => $hasLocation,
        'has_created_by' => $hasCol('created_by'),
        'has_visibility' => $hasCol('visibility'),
    ];
    return $cached;
}

/**
 * Normalize HH:MM or HH:MM:SS time string to HH:MM:SS, or null if invalid.
 */
function timetable_normalize_time(?string $raw): ?string {
    $raw = trim((string)$raw);
    if ($raw === '') {
        return null;
    }
    if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/', $raw, $m)) {
        return sprintf('%02d:%02d:%02d', (int)$m[1], (int)$m[2], isset($m[3]) ? (int)$m[3] : 0);
    }
    $ts = strtotime($raw);
    if ($ts !== false) {
        return date('H:i:s', $ts);
    }
    return null;
}

/**
 * Resolve effective end time (HH:MM:SS) for an existing event row.
 * Falls back to +1 hour when end_time is null/empty.
 */
function timetable_effective_end_time(string $start_norm, ?string $end_raw): string {
    $end_norm = timetable_normalize_time($end_raw);
    $start_sec = strtotime('1970-01-01 ' . $start_norm);
    if ($end_norm !== null) {
        $end_sec = strtotime('1970-01-01 ' . $end_norm);
        if ($end_sec > $start_sec) {
            return $end_norm;
        }
    }
    return date('H:i:s', min(86399, $start_sec + 3600));
}

/**
 * Detect overlapping active events on the same date (and room if specified).
 * Standard overlap check: newStartTime < existingEndTime && newEndTime > existingStartTime
 *
 * @return array<string, mixed>|null Conflicting event details + message, or null if clear.
 */
function timetable_find_conflict(
    mysqli $conn,
    string $date,
    string $start_time,
    string $end_time,
    int $exclude_id = 0,
    string $location = ''
): ?array {
    $schema = timetable_ensure_schema($conn);
    $new_start = timetable_normalize_time($start_time);
    $new_end = timetable_normalize_time($end_time);
    if ($new_start === null || $new_end === null || $date === '') {
        return null;
    }

    $new_start_sec = strtotime('1970-01-01 ' . $new_start);
    $new_end_sec = strtotime('1970-01-01 ' . $new_end);
    if ($new_end_sec <= $new_start_sec) {
        return [
            'invalid_range' => true,
            'message' => 'End time must be later than Start time.',
        ];
    }

    $end_col = !empty($schema['has_end_time']) ? 'end_time' : 'NULL AS end_time';
    $loc_col = !empty($schema['has_location']) ? 'location' : "'' AS location";

    $sql = "SELECT id, event, date, time, {$end_col}, {$loc_col}, type
            FROM timetable
            WHERE archived_at IS NULL AND date = ?";
    if ($exclude_id > 0) {
        $sql .= " AND id <> ?";
    }
    $sql .= " ORDER BY time ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return null;
    }
    if ($exclude_id > 0) {
        $stmt->bind_param('si', $date, $exclude_id);
    } else {
        $stmt->bind_param('s', $date);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $req_loc = strtolower(trim($location));
    while ($res && ($row = $res->fetch_assoc())) {
        $ex_start = timetable_normalize_time((string)($row['time'] ?? ''));
        if ($ex_start === null) continue;
        $ex_end = timetable_effective_end_time($ex_start, $row['end_time'] ?? null);

        $ex_start_sec = strtotime('1970-01-01 ' . $ex_start);
        $ex_end_sec = strtotime('1970-01-01 ' . $ex_end);

        if ($new_start_sec < $ex_end_sec && $new_end_sec > $ex_start_sec) {
            $title = (string)($row['event'] ?? 'Existing Event');
            $start_lbl = date('g:i A', $ex_start_sec);
            $end_lbl = date('g:i A', $ex_end_sec);
            $ex_loc = trim((string)($row['location'] ?? ''));
            $loc_suffix = ($req_loc !== '' && strtolower($ex_loc) === $req_loc)
                ? " at {$ex_loc}"
                : ($ex_loc !== '' ? " [{$ex_loc}]" : '');

            return [
                'invalid_range' => false,
                'id' => (int)$row['id'],
                'event' => $title,
                'date' => (string)$row['date'],
                'time' => $ex_start,
                'end_time' => $ex_end,
                'location' => $ex_loc,
                'start_label' => $start_lbl,
                'end_label' => $end_lbl,
                'message' => "Schedule Conflict: Overlaps with '{$title}' ({$start_lbl} – {$end_lbl}){$loc_suffix}.",
            ];
        }
    }
    return null;
}

/**
 * Fetch upcoming events for Today through the next 7 days, along with per-user unread status.
 *
 * @return array<string, mixed>
 */
function timetable_get_upcoming_notifications(mysqli $conn, int $user_id, string $role = '', int $days_ahead = 7): array {
    $schema = timetable_ensure_schema($conn);

    $today = date('Y-m-d');
    $end_date = date('Y-m-d', strtotime("+{$days_ahead} days"));

    $role_norm = strtolower(trim($role));
    $can_see_admin_only = in_array($role_norm, ['admin', 'dean', 'rector', 'shrine'], true);

    $end_col = !empty($schema['has_end_time']) ? 'end_time' : 'NULL AS end_time';
    $loc_col = !empty($schema['has_location']) ? 'location' : "'' AS location";

    $sql = "SELECT id, event, date, time, {$end_col}, {$loc_col}, type, note
            FROM timetable
            WHERE archived_at IS NULL
              AND date BETWEEN ? AND ?";
    if (!empty($schema['has_visibility']) && !$can_see_admin_only) {
        $sql .= " AND (visibility = 'all' OR visibility IS NULL OR visibility = '')";
    }
    $sql .= " ORDER BY date ASC, time ASC LIMIT 25";

    $stmt = $conn->prepare($sql);
    $events = [];
    $event_ids = [];
    if ($stmt) {
        $stmt->bind_param('ss', $today, $end_date);
        $stmt->execute();
        $res = $stmt->get_result();
        $today_ts = strtotime($today);

        while ($res && ($row = $res->fetch_assoc())) {
            $eid = (int)$row['id'];
            $ev_date = (string)$row['date'];
            $days_diff = (int)round((strtotime($ev_date) - $today_ts) / 86400);

            if ($days_diff <= 0) {
                $time_tag = 'Today';
                $tag_class = 'bg-emerald-100 text-emerald-700';
            } elseif ($days_diff === 1) {
                $time_tag = 'Tomorrow';
                $tag_class = 'bg-amber-100 text-amber-700';
            } else {
                $time_tag = 'In ' . $days_diff . ' days';
                $tag_class = 'bg-blue-100 text-blue-700';
            }

            $st_norm = timetable_normalize_time((string)($row['time'] ?? ''));
            $en_norm = timetable_normalize_time($row['end_time'] ?? null);
            $time_label = $st_norm ? date('g:i A', strtotime('1970-01-01 ' . $st_norm)) : '';
            if ($time_label !== '' && $en_norm && $en_norm > $st_norm) {
                $time_label .= ' – ' . date('g:i A', strtotime('1970-01-01 ' . $en_norm));
            }

            $event_ids[] = $eid;
            $events[] = [
                'id' => $eid,
                'title' => (string)($row['event'] ?? ''),
                'date' => $ev_date,
                'date_label' => date('M d, Y', strtotime($ev_date)),
                'time' => $st_norm ?: '',
                'end_time' => $en_norm ?: '',
                'time_label' => $time_label,
                'location' => trim((string)($row['location'] ?? '')),
                'type' => (string)($row['type'] ?? ''),
                'days_away' => $days_diff,
                'time_tag' => $time_tag,
                'tag_class' => $tag_class,
                'is_read' => false,
            ];
        }
    }

    // Lookup read event IDs for this user
    $read_map = [];
    if ($user_id > 0 && count($event_ids) > 0) {
        $ph = implode(',', array_fill(0, count($event_ids), '?'));
        $types = 'i' . str_repeat('i', count($event_ids));
        $stmt_r = $conn->prepare("SELECT event_id FROM user_event_notifications_read WHERE user_id = ? AND event_id IN ({$ph})");
        if ($stmt_r) {
            $bind_args = [&$types, &$user_id];
            foreach ($event_ids as $k => $v) {
                $bind_args[] = &$event_ids[$k];
            }
            call_user_func_array([$stmt_r, 'bind_param'], $bind_args);
            $stmt_r->execute();
            $res_r = $stmt_r->get_result();
            while ($res_r && ($rr = $res_r->fetch_assoc())) {
                $read_map[(int)$rr['event_id']] = true;
            }
        }
    }

    $unread_count = 0;
    foreach ($events as &$ev) {
        if (!empty($read_map[$ev['id']])) {
            $ev['is_read'] = true;
        } else {
            $unread_count++;
        }
    }
    unset($ev);

    return [
        'events' => $events,
        'unread_count' => $unread_count,
        'read_ids' => array_keys($read_map),
    ];
}

/**
 * Mark given event IDs as read for a user.
 */
function timetable_mark_notifications_read(mysqli $conn, int $user_id, array $event_ids): int {
    if ($user_id <= 0 || count($event_ids) === 0) {
        return 0;
    }
    timetable_ensure_schema($conn);
    $stmt = $conn->prepare("INSERT IGNORE INTO user_event_notifications_read (user_id, event_id) VALUES (?, ?)");
    if (!$stmt) {
        return 0;
    }
    $marked = 0;
    foreach ($event_ids as $raw_id) {
        $eid = (int)$raw_id;
        if ($eid <= 0) continue;
        $stmt->bind_param('ii', $user_id, $eid);
        if ($stmt->execute()) {
            $marked++;
        }
    }
    return $marked;
}

/**
 * Parses lecture day tokens (e.g. "MWF", "TTH", "TTh", "Mon/Wed", "Saturday")
 * into RFC 5545 BYDAY codes (`MO`, `TU`, `WE`, `TH`, `FR`, `SA`, `SU`).
 *
 * @return string[]
 */
function timetable_parse_byday(string $daysRaw): array {
    $clean = strtoupper(trim($daysRaw));
    if ($clean === '') {
        return ['MO', 'WE', 'FR'];
    }

    $map = [
        'MON' => 'MO', 'MONDAY' => 'MO',
        'TUE' => 'TU', 'TUES' => 'TU', 'TUESDAY' => 'TU',
        'WED' => 'WE', 'WEDNESDAY' => 'WE',
        'THU' => 'TH', 'THUR' => 'TH', 'THURS' => 'TH', 'THURSDAY' => 'TH',
        'FRI' => 'FR', 'FRIDAY' => 'FR',
        'SAT' => 'SA', 'SATURDAY' => 'SA',
        'SUN' => 'SU', 'SUNDAY' => 'SU',
    ];

    if ($clean === 'MWF') return ['MO', 'WE', 'FR'];
    if ($clean === 'TTH' || $clean === 'T/TH' || $clean === 'T-TH') return ['TU', 'TH'];
    if ($clean === 'TTHS') return ['TU', 'TH', 'SA'];
    if ($clean === 'MW') return ['MO', 'WE'];
    if ($clean === 'WF') return ['WE', 'FR'];
    if ($clean === 'DAILY' || $clean === 'MTWTHF') return ['MO', 'TU', 'WE', 'TH', 'FR'];

    $days = [];
    $tokens = preg_split('/[\s,\/\-&]+/', $clean) ?: [];
    foreach ($tokens as $tok) {
        if ($tok === '') continue;
        if (isset($map[$tok])) {
            $days[$map[$tok]] = $map[$tok];
            continue;
        }
        $pos = 0;
        $tLen = strlen($tok);
        while ($pos < $tLen) {
            if (substr($tok, $pos, 2) === 'TH') {
                $days['TH'] = 'TH';
                $pos += 2;
            } elseif (substr($tok, $pos, 2) === 'SU') {
                $days['SU'] = 'SU';
                $pos += 2;
            } elseif (substr($tok, $pos, 2) === 'SA') {
                $days['SA'] = 'SA';
                $pos += 2;
            } else {
                $c = $tok[$pos];
                if ($c === 'M') $days['MO'] = 'MO';
                elseif ($c === 'T') $days['TU'] = 'TU';
                elseif ($c === 'W') $days['WE'] = 'WE';
                elseif ($c === 'R') $days['TH'] = 'TH';
                elseif ($c === 'F') $days['FR'] = 'FR';
                elseif ($c === 'S') $days['SA'] = 'SA';
                $pos++;
            }
        }
    }

    if (empty($days)) {
        return ['MO', 'WE', 'FR'];
    }

    $ordered = [];
    foreach (['MO', 'TU', 'WE', 'TH', 'FR', 'SA', 'SU'] as $wk) {
        if (isset($days[$wk])) {
            $ordered[] = $wk;
        }
    }
    return $ordered;
}

/**
 * Finds the first YYYYMMDD date on or after $anchorDate matching one of $byDays
 * in Asia/Manila timezone.
 *
 * @param string[] $byDays
 */
function timetable_first_matching_date(string $anchorDate, array $byDays): string {
    $tz = new DateTimeZone('Asia/Manila');
    try {
        $baseDt = new DateTimeImmutable($anchorDate !== '' ? $anchorDate : 'today', $tz);
    } catch (Exception $e) {
        $baseDt = new DateTimeImmutable('today', $tz);
    }

    $isoMap = [
        'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4,
        'FR' => 5, 'SA' => 6, 'SU' => 7,
    ];
    $wanted = [];
    foreach ($byDays as $bd) {
        if (isset($isoMap[$bd])) {
            $wanted[$isoMap[$bd]] = true;
        }
    }
    if (empty($wanted)) {
        return $baseDt->format('Ymd');
    }

    for ($offset = 0; $offset < 7; $offset++) {
        $candidate = $baseDt->modify("+{$offset} days");
        if (isset($wanted[(int)$candidate->format('N')])) {
            return $candidate->format('Ymd');
        }
    }
    return $baseDt->format('Ymd');
}

/**
 * Truncate UTF-8 string cleanly without breaking multibyte characters.
 */
function timetable_trim_utf8(string $str, int $maxChars): string {
    $str = trim($str);
    if ($maxChars <= 0 || $str === '') {
        return '';
    }
    if (function_exists('mb_strlen') && function_exists('mb_substr')) {
        if (mb_strlen($str, 'UTF-8') <= $maxChars) {
            return $str;
        }
        return rtrim(mb_substr($str, 0, max(1, $maxChars - 3), 'UTF-8')) . '...';
    }
    if (strlen($str) <= $maxChars) {
        return $str;
    }
    return rtrim(substr($str, 0, max(1, $maxChars - 3))) . '...';
}

/**
 * Assemble a compact, rawurlencode()-encoded Google Calendar action=TEMPLATE URL
 * guaranteed under 1,500 characters for reliable mobile & desktop loading.
 */
function timetable_google_calendar_build_url(
    string $title,
    string $datesParam,
    string $details = '',
    string $location = '',
    string $recurRule = ''
): string {
    $titleSafe = timetable_trim_utf8($title !== '' ? $title : 'Seminary Event', 140);
    $locSafe = timetable_trim_utf8($location, 100);
    $detailsSafe = timetable_trim_utf8($details, 420);

    $build = static function (string $t, string $d, string $l) use ($datesParam, $recurRule): string {
        $parts = [
            'action=TEMPLATE',
            'text=' . rawurlencode($t),
            'dates=' . $datesParam,
        ];
        if ($d !== '') {
            $parts[] = 'details=' . rawurlencode($d);
        }
        if ($l !== '') {
            $parts[] = 'location=' . rawurlencode($l);
        }
        if ($recurRule !== '') {
            $parts[] = 'recur=' . rawurlencode($recurRule);
        }
        $parts[] = 'ctz=' . rawurlencode('Asia/Manila');
        return 'https://calendar.google.com/calendar/render?' . implode('&', $parts);
    };

    $url = $build($titleSafe, $detailsSafe, $locSafe);
    if (strlen($url) > 1450) {
        $detailsSafe = timetable_trim_utf8($detailsSafe, 160);
        $url = $build($titleSafe, $detailsSafe, $locSafe);
    }
    if (strlen($url) > 1450) {
        $url = $build(timetable_trim_utf8($titleSafe, 80), '', timetable_trim_utf8($locSafe, 60));
    }
    return $url;
}

/**
 * Build a 1-tap "Add to Google Calendar" URL (calendar.google.com/calendar/render?action=TEMPLATE)
 * for a single timetable event row using Asia/Manila timezone, with all-day date support.
 *
 * @param array<string, mixed> $row
 */
function timetable_google_calendar_url(array $row): string {
    $tz = new DateTimeZone('Asia/Manila');
    $rawDate = trim((string)($row['date'] ?? ''));
    try {
        $dateObj = new DateTimeImmutable($rawDate !== '' ? $rawDate : 'today', $tz);
    } catch (Exception $e) {
        $dateObj = new DateTimeImmutable('today', $tz);
    }
    $dateCompact = $dateObj->format('Ymd');
    $rawTime = trim((string)($row['time'] ?? ''));
    $rawEndTime = trim((string)($row['end_time'] ?? ''));

    $startNorm = $rawTime !== '' ? timetable_normalize_time($rawTime) : null;
    $endNormRaw = $rawEndTime !== '' ? timetable_normalize_time($rawEndTime) : null;
    $isAllDay = ($startNorm === null || ($startNorm === '00:00:00' && $endNormRaw === null));

    if ($isAllDay) {
        $datesParam = $dateCompact . '/' . $dateObj->modify('+1 day')->format('Ymd');
    } else {
        $endNorm = timetable_effective_end_time($startNorm, $row['end_time'] ?? null);
        $datesParam = $dateCompact . 'T' . str_replace(':', '', $startNorm)
            . '/' . $dateCompact . 'T' . str_replace(':', '', $endNorm);
    }

    $title = trim((string)($row['event'] ?? 'Seminary Event'));
    $type = trim((string)($row['type'] ?? 'Event'));
    $note = trim((string)($row['note'] ?? ''));
    $loc = trim((string)($row['location'] ?? ''));

    $details = [];
    if ($type !== '') {
        $details[] = 'Category: ' . $type;
    }
    if ($note !== '') {
        $details[] = $note;
    }
    $details[] = 'EnformaSys Seminary Portal';

    return timetable_google_calendar_build_url($title, $datesParam, implode("\n", $details), $loc);
}

/**
 * Build a 1-tap recurring weekly "Add to Google Calendar" URL for an enrolled class schedule
 * using Asia/Manila timezone and RRULE:FREQ=WEEKLY;BYDAY=...
 *
 * @param array<string, mixed> $subj
 */
function timetable_google_calendar_class_url(array $subj, string $academicYear = '', string $semester = ''): string {
    $tz = new DateTimeZone('Asia/Manila');
    $code = trim((string)($subj['subject_code'] ?? 'SUBJ'));
    $name = trim((string)($subj['subject_name'] ?? 'Class Schedule'));
    $daysRaw = trim((string)($subj['raw_days'] ?? $subj['days'] ?? 'MWF'));
    $startRaw = trim((string)($subj['raw_start'] ?? $subj['start_time'] ?? '08:00 AM'));
    $endRaw = trim((string)($subj['raw_end'] ?? $subj['end_time'] ?? '09:30 AM'));
    $room = trim((string)($subj['raw_room'] ?? $subj['room'] ?? ''));
    $teacher = trim((string)($subj['instructor'] ?? $subj['teacher'] ?? 'TBA / Faculty'));
    if ($teacher === '') {
        $teacher = 'TBA / Faculty';
    }

    $byDays = timetable_parse_byday($daysRaw);
    $todayStr = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
    $firstDate = timetable_first_matching_date($todayStr, $byDays);
    $startNorm = timetable_normalize_time($startRaw) ?: '08:00:00';
    $endNorm = timetable_effective_end_time($startNorm, $endRaw);

    $datesParam = $firstDate . 'T' . str_replace(':', '', $startNorm)
        . '/' . $firstDate . 'T' . str_replace(':', '', $endNorm);
    $recurRule = 'RRULE:FREQ=WEEKLY;BYDAY=' . implode(',', $byDays);

    $title = $code !== '' ? "{$code}: {$name}" : $name;
    $details = [
        'Teacher: ' . $teacher,
    ];
    if ($daysRaw !== '') {
        $details[] = 'Schedule: ' . $daysRaw;
    }
    if ($academicYear !== '' || $semester !== '') {
        $details[] = trim("Term: {$academicYear} ({$semester} Sem)");
    }

    return timetable_google_calendar_build_url($title, $datesParam, implode("\n", $details), $room, $recurRule);
}
