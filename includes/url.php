<?php

$capstone_dir = str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '')));
if ($capstone_dir === '\\' || $capstone_dir === '.') {
    $capstone_dir = '';
}
$capstone_dir = rtrim($capstone_dir, '/');
$capstone_base_url = preg_replace('#/modules$#', '', $capstone_dir);
if ($capstone_base_url === '/') {
    $capstone_base_url = '';
}

function capstone_url(string $path): string {
    global $capstone_base_url;
    return $capstone_base_url . '/' . ltrim($path, '/');
}

/**
 * Strip transient AJAX/cache-bust query params and rebuild a safe relative return_to string
 * for the current page (e.g., "modules/seminarian_profile.php?seminarian_id=5").
 */
function capstone_current_return_to(array $overrideQuery = []): string {
    global $capstone_base_url;
    $rawUri = (string)($_SERVER['REQUEST_URI'] ?? ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($rawUri === '') {
        return '';
    }
    $parsed = @parse_url($rawUri);
    $path = str_replace('\\', '/', (string)($parsed['path'] ?? ''));
    if ($capstone_base_url !== '' && strpos($path, $capstone_base_url . '/') === 0) {
        $path = substr($path, strlen($capstone_base_url));
    } elseif ($capstone_base_url !== '' && $path === $capstone_base_url) {
        $path = '/index.php';
    }
    $path = ltrim($path, '/');
    if ($path === '') {
        $path = 'index.php';
    }

    $params = [];
    if (!empty($parsed['query'])) {
        parse_str((string)$parsed['query'], $params);
    }
    unset($params['ajax'], $params['_'], $params['return_to'], $params['ref']);
    foreach ($overrideQuery as $k => $v) {
        if ($v === null || $v === '') {
            unset($params[$k]);
        } else {
            $params[$k] = $v;
        }
    }

    $qs = !empty($params) ? http_build_query($params) : '';
    return $path . ($qs !== '' ? ('?' . $qs) : '');
}

/**
 * Safely append return_to=<encoded> to a relative or module URL.
 */
function capstone_append_return_to(string $href, ?string $returnTo = null): string {
    $rt = $returnTo !== null ? $returnTo : capstone_current_return_to();
    if ($rt === '') {
        return $href;
    }
    $sep = strpos($href, '?') === false ? '?' : '&';
    return $href . $sep . 'return_to=' . rawurlencode($rt);
}

/**
 * Role/portal allowlist guarding return_to / HTTP_REFERER targets so Back buttons
 * never cross into another portal's routes.
 */
function capstone_can_role_access_return_path(string $role, string $relPath): bool {
    $clean = ltrim(str_replace('\\', '/', $relPath), '/');
    if ($role === 'Student') {
        $allowed = [
            'index.php',
            'modules/student_view.php',
            'modules/student_academic_evaluation.php',
            'modules/student_pastoral_evaluation.php',
            'modules/student_spiritual_evaluation.php',
            'modules/student_human_evaluation.php',
            'modules/student_academic.php',
            'modules/student_balance.php',
            'modules/my_class.php',
        ];
        return in_array($clean, $allowed, true);
    }
    if ($role === 'AcademicFormator') {
        $allowed = [
            'index.php',
            'modules/afe_dashboard.php',
            'modules/afe_evaluations.php',
            'modules/afe_evaluation_form.php',
            'modules/afe_seminarians.php',
            'modules/afe_questions.php',
        ];
        return in_array($clean, $allowed, true);
    }
    if ($role === 'PastoralFormator') {
        $allowed = [
            'index.php',
            'modules/pfe_dashboard.php',
            'modules/pfe_evaluations.php',
            'modules/pfe_evaluation_form.php',
            'modules/pfe_reports.php',
            'modules/pfe_seminarians.php',
        ];
        return in_array($clean, $allowed, true);
    }
    if ($role === 'SpiritualDirector') {
        $allowed = [
            'index.php',
            'modules/sfe_dashboard.php',
            'modules/sfe_evaluations.php',
            'modules/sfe_evaluation_form.php',
            'modules/sfe_reports.php',
            'modules/sfe_seminarians.php',
        ];
        return in_array($clean, $allowed, true);
    }
    if ($role === 'HumanFormator') {
        $allowed = [
            'index.php',
            'modules/hfe_dashboard.php',
            'modules/hfe_evaluations.php',
            'modules/hfe_evaluation_form.php',
            'modules/hfe_reports.php',
            'modules/hfe_questions.php',
            'modules/hfe_seminarians.php',
        ];
        return in_array($clean, $allowed, true);
    }
    if (in_array($role, ['Registrar', 'Dean', 'Rector', 'Admin'], true)) {
        $allowed = [
            'index.php',
            'modules/formation_summary.php',
            'modules/seminarian_profile.php',
            'modules/student_profiles.php',
            'modules/applicants.php',
            'modules/enrollment_records.php',
            'modules/afe_evaluations.php',
            'modules/afe_evaluation_form.php',
            'modules/pfe_reports.php',
            'modules/pfe_evaluations.php',
            'modules/pfe_evaluation_form.php',
            'modules/sfe_reports.php',
            'modules/sfe_evaluations.php',
            'modules/sfe_evaluation_form.php',
            'modules/hfe_reports.php',
            'modules/hfe_evaluations.php',
            'modules/hfe_evaluation_form.php',
            'modules/afms_reports.php',
            'modules/afms_student_record.php',
            'modules/afms_report_individual.php',
        ];
        return in_array($clean, $allowed, true);
    }
    return $clean === 'index.php';
}

/**
 * Validate a candidate return_to or same-host HTTP_REFERER into a safe normalized portal-relative path + query.
 *
 * @return array{rel:string,path:string}|null
 */
function capstone_validate_internal_return_url(
    string $raw,
    string $role = '',
    array $denyBasenames = ['afe_report.php', 'pfe_report.php', 'sfe_report.php', 'hfe_report.php', 'login.php', 'logout.php', 'forgot_password.php', 'ajax.php'],
    bool $allowSameHostAbsolute = false
): ?array {
    global $capstone_base_url;
    $cand = trim($raw);
    if ($cand === '' || preg_match('/[\x00-\x1F\x7F\\\\@]/', $cand)) {
        return null;
    }

    if (!$allowSameHostAbsolute) {
        if (strpos($cand, '//') === 0 || preg_match('/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $cand)) {
            return null;
        }
    }

    $parsed = @parse_url($cand);
    if (!is_array($parsed)) {
        return null;
    }

    if (!empty($parsed['scheme']) || !empty($parsed['host'])) {
        if (!$allowSameHostAbsolute) {
            return null;
        }
        $scheme = strtolower((string)($parsed['scheme'] ?? ''));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $refHost = strtolower((string)($parsed['host'] ?? ''));
        $rawServerHost = strtolower(trim((string)($_SERVER['HTTP_HOST'] ?? '')));
        $serverHost = preg_replace('/:\d+$/', '', $rawServerHost);
        if ($refHost === '' || $serverHost === '' || $refHost !== $serverHost) {
            return null;
        }
    }

    $path = str_replace('\\', '/', (string)($parsed['path'] ?? ''));
    if ($path === '' || strpos($path, '..') !== false || strpos($path, '//') !== false) {
        return null;
    }

    if ($capstone_base_url !== '' && strpos($path, $capstone_base_url . '/') === 0) {
        $path = substr($path, strlen($capstone_base_url));
    } elseif ($capstone_base_url !== '' && $path === $capstone_base_url) {
        $path = '/index.php';
    }
    $path = ltrim($path, '/');

    $rootDir = dirname(__DIR__);
    if (preg_match('/^[a-zA-Z0-9_]+\.php$/', $path)) {
        if ($path === 'index.php' && is_file($rootDir . '/index.php')) {
            $path = 'index.php';
        } elseif (is_file($rootDir . '/modules/' . $path)) {
            $path = 'modules/' . $path;
        } else {
            return null;
        }
    }

    if (!preg_match('#^(index\.php|modules/[a-zA-Z0-9_]+\.php)$#', $path)) {
        return null;
    }
    if (!is_file($rootDir . '/' . $path)) {
        return null;
    }
    if (in_array(basename($path), $denyBasenames, true)) {
        return null;
    }
    if ($role !== '' && !capstone_can_role_access_return_path($role, $path)) {
        return null;
    }

    $qs = '';
    if (!empty($parsed['query'])) {
        $qParams = [];
        parse_str((string)$parsed['query'], $qParams);
        unset($qParams['ajax'], $qParams['_'], $qParams['return_to'], $qParams['ref']);
        if (!empty($qParams)) {
            $qs = '?' . http_build_query($qParams);
        }
    }

    return [
        'rel' => $path . $qs,
        'path' => $path,
    ];
}

/**
 * Resolve the smart context-aware Back destination for any of the 4 Individual Evaluation Report pages.
 * Order:
 *  1) Validated $_GET['return_to'] / $_GET['ref'] within user's current role/portal
 *  2) Validated same-host $_SERVER['HTTP_REFERER'] within user's current role/portal (excluding report self-loops)
 *  3) Role/portal-appropriate default fallback page
 *
 * @return array{url:string,rel:string,path:string}
 */
function capstone_resolve_eval_report_back(string $pillar, string $role): array {
    $pillarKey = strtolower(trim($pillar));
    $deny = ['afe_report.php', 'pfe_report.php', 'sfe_report.php', 'hfe_report.php', 'login.php', 'logout.php', 'forgot_password.php', 'ajax.php'];

    $rawGet = trim((string)($_GET['return_to'] ?? $_GET['ref'] ?? ''));
    if ($rawGet !== '') {
        $v = capstone_validate_internal_return_url($rawGet, $role, $deny, false);
        if ($v !== null) {
            return ['url' => capstone_url($v['rel']), 'rel' => $v['rel'], 'path' => $v['path']];
        }
    }

    $rawRef = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
    if ($rawRef !== '') {
        $vRef = capstone_validate_internal_return_url($rawRef, $role, $deny, true);
        if ($vRef !== null) {
            return ['url' => capstone_url($vRef['rel']), 'rel' => $vRef['rel'], 'path' => $vRef['path']];
        }
    }

    $fallbackRel = 'index.php';
    if ($role === 'Student') {
        $studentMap = [
            'academic' => 'modules/student_academic_evaluation.php',
            'pastoral' => 'modules/student_pastoral_evaluation.php',
            'spiritual' => 'modules/student_spiritual_evaluation.php',
            'human' => 'modules/student_human_evaluation.php',
        ];
        $fallbackRel = $studentMap[$pillarKey] ?? 'modules/student_academic_evaluation.php';
    } elseif ($role === 'AcademicFormator') {
        $fallbackRel = 'modules/afe_evaluations.php';
    } elseif ($role === 'PastoralFormator') {
        $fallbackRel = 'modules/pfe_reports.php';
    } elseif ($role === 'SpiritualDirector') {
        $fallbackRel = 'modules/sfe_reports.php';
    } elseif ($role === 'HumanFormator') {
        $fallbackRel = 'modules/hfe_reports.php';
    } elseif (in_array($role, ['Registrar', 'Dean', 'Rector', 'Admin'], true)) {
        $fallbackRel = 'modules/formation_summary.php';
    }

    return [
        'url' => capstone_url($fallbackRel),
        'rel' => $fallbackRel,
        'path' => $fallbackRel,
    ];
}

/**
 * Derive sidebar active navigation key cleanly from resolved Back context and role.
 */
function capstone_resolve_eval_report_nav(string $backPath, string $role, string $defaultNav): string {
    if ($role === 'Student') {
        return 'evaluations';
    }
    if ($backPath === 'modules/formation_summary.php') {
        return 'formation_summary';
    }
    if ($backPath === 'modules/seminarian_profile.php' || $backPath === 'modules/student_profiles.php') {
        return 'student_profiles';
    }
    if ($backPath === 'modules/afe_dashboard.php') {
        return 'afe_dashboard';
    }
    if ($backPath === 'modules/pfe_dashboard.php') {
        return 'pfe_dashboard';
    }
    if ($backPath === 'modules/sfe_dashboard.php') {
        return 'sfe_dashboard';
    }
    if ($backPath === 'modules/hfe_dashboard.php') {
        return 'hfe_dashboard';
    }
    if (in_array($backPath, ['modules/afe_evaluations.php', 'modules/pfe_evaluations.php', 'modules/sfe_evaluations.php', 'modules/hfe_evaluations.php'], true)) {
        return basename($backPath, '.php');
    }
    if (in_array($backPath, ['modules/pfe_reports.php', 'modules/sfe_reports.php', 'modules/hfe_reports.php'], true)) {
        return basename($backPath, '.php');
    }
    return $defaultNav;
}

require_once __DIR__ . '/navigation_helper.php';


