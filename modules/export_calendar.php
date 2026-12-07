<?php
/**
 * EnformaSys RFC 5545 Calendar Export (.ics) Endpoint
 * Supports Seminary Events (`scope=events`), Student Class Schedules (`scope=classes`),
 * Combined Export (`scope=all`), and Single-Event Export (`event_id=<id>`).
 */
require_once __DIR__ . '/../includes/session_fix.php';
if (!isset($_SESSION['user'])) {
    header('Location: ../login.php');
    exit;
}

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/timetable_helpers.php';
require_once __DIR__ . '/../includes/access_requests.php';

/**
 * Escapes RFC 5545 TEXT property values.
 */
function ics_escape_text(string $value): string
{
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    $value = str_replace('\\', '\\\\', $value);
    $value = str_replace(';', '\;', $value);
    $value = str_replace(',', '\,', $value);
    $value = str_replace("\n", '\n', $value);
    return $value;
}

/**
 * Folds an RFC 5545 content line at 75 octets using CRLF + single space,
 * respecting multi-byte UTF-8 character boundaries.
 */
function ics_fold_line(string $line): string
{
    $maxOctets = 75;
    if (strlen($line) <= $maxOctets) {
        return $line;
    }

    $parts = [];
    $current = '';
    $len = mb_strlen($line, 'UTF-8');
    for ($i = 0; $i < $len; $i++) {
        $ch = mb_substr($line, $i, 1, 'UTF-8');
        $limit = empty($parts) ? $maxOctets : ($maxOctets - 1);
        if (strlen($current . $ch) > $limit && $current !== '') {
            $parts[] = $current;
            $current = ' ' . $ch;
        } else {
            $current .= $ch;
        }
    }
    if ($current !== '') {
        $parts[] = $current;
    }

    return implode("\r\n", $parts);
}

/**
 * Parses lecture day tokens (e.g. "MWF", "TTH", "TTh", "Mon/Wed", "Saturday")
 * into RFC 5545 BYDAY codes (`MO`, `TU`, `WE`, `TH`, `FR`, `SA`, `SU`).
 *
 * @return string[]
 */
function ics_parse_byday(string $daysRaw): array
{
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

    // Exact multi-day shorthand tokens first
    if ($clean === 'MWF') return ['MO', 'WE', 'FR'];
    if ($clean === 'TTH' || $clean === 'T/TH' || $clean === 'T-TH') return ['TU', 'TH'];
    if ($clean === 'TTHS') return ['TU', 'TH', 'SA'];
    if ($clean === 'MW') return ['MO', 'WE'];
    if ($clean === 'WF') return ['WE', 'FR'];
    if ($clean === 'DAILY' || $clean === 'MTWTHF') return ['MO', 'TU', 'WE', 'TH', 'FR'];

    $days = [];
    // Tokenize separated words/abbreviations
    $tokens = preg_split('/[\s,\/\-&]+/', $clean) ?: [];
    foreach ($tokens as $tok) {
        if ($tok === '') continue;
        if (isset($map[$tok])) {
            $days[$map[$tok]] = $map[$tok];
            continue;
        }
        // Parse compact pattern inside token (e.g., "MTWTHF", "TTH", "MWF")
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
 * Finds the first YYYYMMDD date on or after $anchorDate matching one of $byDays.
 *
 * @param string[] $byDays
 */
function ics_first_matching_date(string $anchorDate, array $byDays): string
{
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
        return date('Ymd', strtotime($anchorDate) ?: time());
    }

    $baseTs = strtotime($anchorDate) ?: time();
    for ($offset = 0; $offset < 7; $offset++) {
        $ts = strtotime("+{$offset} days", $baseTs);
        $dow = (int)date('N', $ts);
        if (isset($wanted[$dow])) {
            return date('Ymd', $ts);
        }
    }
    return date('Ymd', $baseTs);
}

/**
 * Builds a single RFC 5545 VEVENT block with built-in VALARM notification.
 *
 * @param array{
 *   uid:string,
 *   dtstamp:string,
 *   dtstart:string,
 *   dtend:string,
 *   summary:string,
 *   description?:string,
 *   location?:string,
 *   categories?:string,
 *   rrule?:string,
 *   alarm_trigger:string,
 *   alarm_description:string
 * } $ev
 * @return string[]
 */
function ics_build_vevent_lines(array $ev): array
{
    $lines = [
        'BEGIN:VEVENT',
        'UID:' . $ev['uid'],
        'DTSTAMP:' . $ev['dtstamp'],
        'DTSTART;TZID=Asia/Manila:' . $ev['dtstart'],
        'DTEND;TZID=Asia/Manila:' . $ev['dtend'],
    ];
    if (!empty($ev['rrule'])) {
        $lines[] = 'RRULE:' . $ev['rrule'];
    }
    $lines[] = 'SUMMARY:' . ics_escape_text($ev['summary']);
    if (!empty($ev['location'])) {
        $lines[] = 'LOCATION:' . ics_escape_text($ev['location']);
    }
    if (!empty($ev['description'])) {
        $lines[] = 'DESCRIPTION:' . ics_escape_text($ev['description']);
    }
    if (!empty($ev['categories'])) {
        $lines[] = 'CATEGORIES:' . ics_escape_text($ev['categories']);
    }
    $lines[] = 'STATUS:CONFIRMED';
    $lines[] = 'TRANSP:OPAQUE';
    $lines[] = 'BEGIN:VALARM';
    $lines[] = 'ACTION:DISPLAY';
    $lines[] = 'TRIGGER:' . $ev['alarm_trigger'];
    $lines[] = 'DESCRIPTION:' . ics_escape_text($ev['alarm_description']);
    $lines[] = 'END:VALARM';
    $lines[] = 'END:VEVENT';
    return $lines;
}

$role = (string)($_SESSION['role'] ?? '');
$roleNorm = strtolower(trim($role));
$userId = (int)($_SESSION['user'] ?? 0);
$canSeeAdminOnly = in_array($roleNorm, ['admin', 'dean', 'rector', 'shrine'], true);

$eventId = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;
$scopeRaw = strtolower(trim((string)($_GET['scope'] ?? 'events')));
$scope = in_array($scopeRaw, ['events', 'classes', 'all'], true) ? $scopeRaw : 'events';

$currentAy = function_exists('get_active_academic_year') ? get_active_academic_year() : '2026-2027';
$currentSem = function_exists('get_active_semester') ? get_active_semester() : '1st';

$filterAy = isset($_GET['academic_year']) && trim((string)$_GET['academic_year']) !== ''
    ? trim((string)$_GET['academic_year'])
    : $currentAy;
$filterSemRaw = isset($_GET['semester']) ? capstone_access_normalize_semester((string)$_GET['semester']) : '';
$filterSem = in_array($filterSemRaw, ['1st', '2nd', 'Summer'], true)
    ? $filterSemRaw
    : capstone_access_normalize_semester((string)$currentSem);
if (!in_array($filterSem, ['1st', '2nd', 'Summer'], true)) {
    $filterSem = '1st';
}

$schema = timetable_ensure_schema($conn);
$endCol = !empty($schema['has_end_time']) ? 'end_time' : 'NULL AS end_time';
$locCol = !empty($schema['has_location']) ? 'location' : "'' AS location";
$hasVisibility = !empty($schema['has_visibility']);

$dtstamp = gmdate('Ymd\THis\Z');
$veventLines = [];

// 1. Single Event Export (?event_id=...)
if ($eventId > 0) {
    $sql = "SELECT id, event, date, time, {$endCol}, {$locCol}, type, note
            FROM timetable
            WHERE id = ? AND archived_at IS NULL";
    if ($hasVisibility && !$canSeeAdminOnly) {
        $sql .= " AND (visibility = 'all' OR visibility IS NULL OR visibility = '')";
    }
    $sql .= " LIMIT 1";

    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param('i', $eventId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    } else {
        $row = null;
    }

    if (!$row || empty($row['date'])) {
        http_response_code(404);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Event not found or unavailable.';
        exit;
    }

    $dateCompact = date('Ymd', strtotime((string)$row['date']));
    $startNorm = timetable_normalize_time((string)($row['time'] ?? '08:00:00')) ?: '08:00:00';
    $endNorm = timetable_effective_end_time($startNorm, $row['end_time'] ?? null);
    $startCompact = str_replace(':', '', $startNorm);
    $endCompact = str_replace(':', '', $endNorm);

    $title = trim((string)($row['event'] ?? 'Seminary Event'));
    $type = trim((string)($row['type'] ?? 'Event'));
    $note = trim((string)($row['note'] ?? ''));
    $descParts = [];
    if ($type !== '') $descParts[] = 'Category: ' . $type;
    if ($note !== '') $descParts[] = $note;
    $descParts[] = 'Exported from EnformaSys Seminary Portal';

    $veventLines = array_merge($veventLines, ics_build_vevent_lines([
        'uid' => 'enformasys-event-' . (int)$row['id'] . '@enformasys.local',
        'dtstamp' => $dtstamp,
        'dtstart' => $dateCompact . 'T' . $startCompact,
        'dtend' => $dateCompact . 'T' . $endCompact,
        'summary' => $title,
        'location' => trim((string)($row['location'] ?? '')),
        'description' => implode("\n", $descParts),
        'categories' => $type,
        'alarm_trigger' => '-PT1H',
        'alarm_description' => 'Upcoming Seminary Event in 1 hour: ' . $title,
    ]));
} else {
    // 2. Seminary Events Export (`scope=events` or `scope=all`)
    if ($scope === 'events' || $scope === 'all') {
        $ayStart = null;
        $ayEnd = null;
        if ($filterAy !== '' && $filterAy !== 'all') {
            $stAy = $conn->prepare("SELECT start_date, end_date FROM academic_years WHERE label = ? AND archived_at IS NULL LIMIT 1");
            if ($stAy) {
                $stAy->bind_param('s', $filterAy);
                $stAy->execute();
                $ayRow = $stAy->get_result()->fetch_assoc();
                $stAy->close();
                if ($ayRow && !empty($ayRow['start_date']) && !empty($ayRow['end_date'])) {
                    $ayStart = (string)$ayRow['start_date'];
                    $ayEnd = (string)$ayRow['end_date'];
                }
            }
        }

        $evSql = "SELECT id, event, date, time, {$endCol}, {$locCol}, type, note
                  FROM timetable
                  WHERE archived_at IS NULL AND date IS NOT NULL";
        if ($hasVisibility && !$canSeeAdminOnly) {
            $evSql .= " AND (visibility = 'all' OR visibility IS NULL OR visibility = '')";
        }
        if ($ayStart !== null && $ayEnd !== null) {
            $evSql .= " AND date BETWEEN ? AND ?";
        }
        $evSql .= " ORDER BY date ASC, time ASC LIMIT 500";

        $stEv = $conn->prepare($evSql);
        if ($stEv) {
            if ($ayStart !== null && $ayEnd !== null) {
                $stEv->bind_param('ss', $ayStart, $ayEnd);
            }
            $stEv->execute();
            $resEv = $stEv->get_result();
            while ($resEv && ($row = $resEv->fetch_assoc())) {
                $dateCompact = date('Ymd', strtotime((string)$row['date']));
                $startNorm = timetable_normalize_time((string)($row['time'] ?? '08:00:00')) ?: '08:00:00';
                $endNorm = timetable_effective_end_time($startNorm, $row['end_time'] ?? null);
                $startCompact = str_replace(':', '', $startNorm);
                $endCompact = str_replace(':', '', $endNorm);

                $title = trim((string)($row['event'] ?? 'Seminary Event'));
                $type = trim((string)($row['type'] ?? 'Event'));
                $note = trim((string)($row['note'] ?? ''));
                $descParts = [];
                if ($type !== '') $descParts[] = 'Category: ' . $type;
                if ($note !== '') $descParts[] = $note;
                $descParts[] = 'EnformaSys Seminary Calendar';

                $veventLines = array_merge($veventLines, ics_build_vevent_lines([
                    'uid' => 'enformasys-event-' . (int)$row['id'] . '@enformasys.local',
                    'dtstamp' => $dtstamp,
                    'dtstart' => $dateCompact . 'T' . $startCompact,
                    'dtend' => $dateCompact . 'T' . $endCompact,
                    'summary' => $title,
                    'location' => trim((string)($row['location'] ?? '')),
                    'description' => implode("\n", $descParts),
                    'categories' => $type,
                    'alarm_trigger' => '-PT1H',
                    'alarm_description' => 'Upcoming Seminary Event in 1 hour: ' . $title,
                ]));
            }
            $stEv->close();
        }
    }

    // 3. Enrolled Class Schedules Export (`scope=classes` or `scope=all` for Student role)
    if (($scope === 'classes' || $scope === 'all') && $role === 'Student') {
        $stSem = $conn->prepare("SELECT id FROM seminarians WHERE user_id = ? LIMIT 1");
        $seminarianId = 0;
        if ($stSem) {
            $stSem->bind_param('i', $userId);
            $stSem->execute();
            $semRow = $stSem->get_result()->fetch_assoc();
            $stSem->close();
            $seminarianId = (int)($semRow['id'] ?? 0);
        }

        if ($seminarianId > 0) {
            $hasScheduleTeacher = false;
            $colChk = @$conn->query("SHOW COLUMNS FROM student_schedules LIKE 'teacher'");
            if ($colChk && $colChk->num_rows > 0) {
                $hasScheduleTeacher = true;
            }
            $teacherSel = $hasScheduleTeacher ? ', ss.teacher' : ', NULL AS teacher';

            $savedSchedules = [];
            $stSched = $conn->prepare("SELECT ss.subject_code, ss.subject_name, ss.days, ss.start_time, ss.end_time, ss.room{$teacherSel}
                FROM student_schedules ss
                WHERE ss.seminarian_id = ?");
            if ($stSched) {
                $stSched->bind_param('i', $seminarianId);
                $stSched->execute();
                $resSched = $stSched->get_result();
                while ($resSched && ($sr = $resSched->fetch_assoc())) {
                    $savedSchedules[(string)$sr['subject_code']] = $sr;
                }
                $stSched->close();
            }

            $enrolledSubjects = [];
            $stSub = $conn->prepare("SELECT es.subject_id, s.subject_code, s.subject_name, s.units,
                    COALESCE(NULLIF(TRIM(sta.teacher_name_override),''), NULLIF(TRIM(up_t.full_name),''), NULLIF(TRIM(u_t.username),''), 'TBA / Faculty') AS official_teacher
                FROM student_enrolled_subjects es
                JOIN subjects s ON s.subject_id = es.subject_id
                LEFT JOIN subject_teacher_assignments sta ON (
                    sta.subject_id = es.subject_id
                    AND sta.academic_year = es.academic_year
                    AND sta.semester = es.semester
                )
                LEFT JOIN users u_t ON u_t.id = sta.teacher_user_id
                LEFT JOIN user_profiles up_t ON up_t.user_id = sta.teacher_user_id
                WHERE es.student_id = ?
                  AND es.academic_year = ?
                  AND es.semester = ?
                  AND es.status <> 'Dropped'
                  AND s.archived_at IS NULL
                ORDER BY s.subject_code ASC");
            if ($stSub) {
                $stSub->bind_param('iss', $seminarianId, $filterAy, $filterSem);
                $stSub->execute();
                $resSub = $stSub->get_result();
                while ($resSub && ($r = $resSub->fetch_assoc())) {
                    $enrolledSubjects[] = $r;
                }
                $stSub->close();
            }

            // Secondary fallback to legacy enrollments table
            if (empty($enrolledSubjects)) {
                $stLeg = $conn->prepare("SELECT es.subject_id, s.subject_code, s.subject_name, es.units,
                        COALESCE(NULLIF(TRIM(sta.teacher_name_override),''), NULLIF(TRIM(up_t.full_name),''), NULLIF(TRIM(u_t.username),''), 'TBA / Faculty') AS official_teacher
                    FROM enrollments e
                    JOIN enrollment_subjects es ON es.enrollment_id = e.id
                    JOIN subjects s ON s.subject_id = es.subject_id
                    LEFT JOIN subject_teacher_assignments sta ON (
                        sta.subject_id = es.subject_id
                        AND sta.academic_year = e.academic_year
                        AND sta.semester = e.semester
                    )
                    LEFT JOIN users u_t ON u_t.id = sta.teacher_user_id
                    LEFT JOIN user_profiles up_t ON up_t.user_id = sta.teacher_user_id
                    WHERE e.student_id = ?
                      AND e.academic_year = ?
                      AND e.semester = ?
                      AND es.subject_status <> 'Dropped'
                      AND s.archived_at IS NULL
                    ORDER BY s.subject_code ASC");
                if ($stLeg) {
                    $stLeg->bind_param('iss', $seminarianId, $filterAy, $filterSem);
                    $stLeg->execute();
                    $resLeg = $stLeg->get_result();
                    while ($resLeg && ($r = $resLeg->fetch_assoc())) {
                        $enrolledSubjects[] = $r;
                    }
                    $stLeg->close();
                }
            }

            $defaultSlots = [
                ['08:00 AM', '09:30 AM', 'MWF', 'St. Thomas Hall 201'],
                ['10:00 AM', '11:30 AM', 'TTH', 'Sacred Heart Pavilion'],
                ['01:30 PM', '03:00 PM', 'MWF', 'Language Lab Room 4'],
                ['03:30 PM', '05:00 PM', 'TTH', 'St. Peter Lecture Hall'],
            ];
            $anchorDate = date('Y-m-d');

            foreach ($enrolledSubjects as $idx => $subj) {
                $code = trim((string)($subj['subject_code'] ?? 'SUBJ'));
                $name = trim((string)($subj['subject_name'] ?? 'Subject'));
                $units = number_format((float)($subj['units'] ?? 3.0), 1);
                $fallback = $defaultSlots[$idx % count($defaultSlots)];
                $saved = $savedSchedules[$code] ?? null;

                $daysRaw = $saved && trim((string)$saved['days']) !== '' ? (string)$saved['days'] : $fallback[2];
                $startRaw = $saved && trim((string)$saved['start_time']) !== '' ? (string)$saved['start_time'] : $fallback[0];
                $endRaw = $saved && trim((string)$saved['end_time']) !== '' ? (string)$saved['end_time'] : $fallback[1];
                $room = $saved && trim((string)$saved['room']) !== '' ? trim((string)$saved['room']) : $fallback[3];
                $customTeacher = $saved ? trim((string)($saved['teacher'] ?? '')) : '';
                $teacher = $customTeacher !== '' ? $customTeacher : trim((string)($subj['official_teacher'] ?? 'TBA / Faculty'));
                if ($teacher === '') $teacher = 'TBA / Faculty';

                $byDays = ics_parse_byday($daysRaw);
                $firstDate = ics_first_matching_date($anchorDate, $byDays);
                $startNorm = timetable_normalize_time($startRaw) ?: '08:00:00';
                $endNorm = timetable_effective_end_time($startNorm, $endRaw);

                $startCompact = str_replace(':', '', $startNorm);
                $endCompact = str_replace(':', '', $endNorm);
                $termSlug = preg_replace('/[^a-zA-Z0-9\-]/', '', $filterAy . '-' . $filterSem);
                $codeSlug = preg_replace('/[^a-zA-Z0-9\-]/', '', $code);
                $countLimit = max(18, count($byDays) * 18);

                $summary = "{$code}: {$name}";
                $description = "Assigned Teacher: {$teacher}\nSubject Code: {$code}\nUnits: {$units}\nTerm: A.Y. {$filterAy} ({$filterSem} Semester)";

                $veventLines = array_merge($veventLines, ics_build_vevent_lines([
                    'uid' => "enformasys-class-{$seminarianId}-{$codeSlug}-{$termSlug}@enformasys.local",
                    'dtstamp' => $dtstamp,
                    'dtstart' => $firstDate . 'T' . $startCompact,
                    'dtend' => $firstDate . 'T' . $endCompact,
                    'rrule' => 'FREQ=WEEKLY;BYDAY=' . implode(',', $byDays) . ';COUNT=' . $countLimit,
                    'summary' => $summary,
                    'location' => $room,
                    'description' => $description,
                    'categories' => 'Class Schedule',
                    'alarm_trigger' => '-PT15M',
                    'alarm_description' => "Class starts in 15 minutes: {$summary} ({$room})",
                ]));
            }
        }
    }
}

$calendarTitle = 'EnformaSys Seminary Calendar';
if ($scope === 'classes' && $eventId <= 0) {
    $calendarTitle = "EnformaSys My Class ({$filterAy} {$filterSem})";
}

$lines = [
    'BEGIN:VCALENDAR',
    'VERSION:2.0',
    'PRODID:-//EnformaSys//Littleway College Seminary Calendar//EN',
    'CALSCALE:GREGORIAN',
    'METHOD:PUBLISH',
    'X-WR-CALNAME:' . ics_escape_text($calendarTitle),
    'X-WR-TIMEZONE:Asia/Manila',
    'BEGIN:VTIMEZONE',
    'TZID:Asia/Manila',
    'X-LIC-LOCATION:Asia/Manila',
    'BEGIN:STANDARD',
    'TZOFFSETFROM:+0800',
    'TZOFFSETTO:+0800',
    'TZNAME:PST',
    'DTSTART:19700101T000000',
    'END:STANDARD',
    'END:VTIMEZONE',
];
$lines = array_merge($lines, $veventLines);
$lines[] = 'END:VCALENDAR';

$foldedLines = array_map('ics_fold_line', $lines);
$icsOutput = implode("\r\n", $foldedLines) . "\r\n";

header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: attachment; filename="enformasys-calendar.ics"');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
echo $icsOutput;
exit;
