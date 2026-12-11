<?php
/**
 * Context-aware Back Navigation Helper for EnformaSys.
 * Resolves safe internal return destinations across Admin/Rector/Dean, Registrar,
 * Cashier, Formators, and Seminarian/Student portals without cross-portal leaks or self-loops.
 */
if (defined('ENFORMASYS_NAVIGATION_HELPER_LOADED')) {
    return;
}
define('ENFORMASYS_NAVIGATION_HELPER_LOADED', true);

require_once __DIR__ . '/url.php';

if (!function_exists('enformasys_normalize_role')) {
    function enformasys_normalize_role(?string $role): string {
        $raw = trim((string)($role ?? ''));
        $map = [
            'Academic Formator' => 'AcademicFormator',
            'Pastoral Formator' => 'PastoralFormator',
            'Spiritual Formator' => 'SpiritualDirector',
            'Spiritual Director' => 'SpiritualDirector',
            'Human Formator' => 'HumanFormator',
        ];
        return $map[$raw] ?? $raw;
    }
}

if (!function_exists('enformasys_app_base_prefixes')) {
    function enformasys_app_base_prefixes(): array {
        $prefixes = [];
        $scriptName = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $dir = dirname($scriptName);
        if (basename($dir) === 'modules' || basename($dir) === 'includes') {
            $dir = dirname($dir);
        }
        $dir = rtrim($dir, '/');
        if ($dir !== '' && $dir !== '.') {
            $prefixes[] = $dir . '/';
        }
        $prefixes[] = '/capstone/';
        $prefixes[] = '/';
        return array_values(array_unique($prefixes));
    }
}

if (!function_exists('enformasys_strip_nested_return_params')) {
    function enformasys_strip_nested_return_params(string $relPath): string {
        $qPos = strpos($relPath, '?');
        if ($qPos === false) {
            return $relPath;
        }
        $base = substr($relPath, 0, $qPos);
        $qStr = substr($relPath, $qPos + 1);
        parse_str($qStr, $params);
        if (!is_array($params)) {
            return $base;
        }
        unset($params['return_to'], $params['ref'], $params['ajax'], $params['_']);
        return $base . (!empty($params) ? '?' . http_build_query($params) : '');
    }
}

if (!function_exists('enformasys_normalize_app_rel_path')) {
    /**
     * Normalizes internal target strings such as:
     *   'student_profiles.php?ay=2026-2027' -> 'modules/student_profiles.php?ay=2026-2027' (if in modules/)
     *   'modules/student_profiles.php?ay=2026-2027' -> 'modules/student_profiles.php?ay=2026-2027'
     *   '/capstone/modules/student_profiles.php' -> 'modules/student_profiles.php'
     *   'index.php?foo=1' -> 'index.php?foo=1'
     */
    function enformasys_normalize_app_rel_path(string $target): string {
        $t = trim(str_replace('\\', '/', $target));
        if ($t === '') {
            return 'index.php';
        }
        $frag = '';
        $hashPos = strpos($t, '#');
        if ($hashPos !== false) {
            $frag = substr($t, $hashPos);
            $t = substr($t, 0, $hashPos);
        }

        $q = '';
        $qPos = strpos($t, '?');
        if ($qPos !== false) {
            $q = substr($t, $qPos);
            $t = substr($t, 0, $qPos);
        }

        foreach (enformasys_app_base_prefixes() as $prefix) {
            if ($prefix !== '/' && strpos($t, $prefix) === 0) {
                $t = substr($t, strlen($prefix));
                break;
            }
        }
        $t = ltrim($t, './');
        if ($t === '' || $t === '/') {
            $t = 'index.php';
        }

        if ($t !== 'index.php' && strpos($t, 'modules/') !== 0 && strpos($t, '/') === false) {
            $rootDir = dirname(__DIR__);
            if (is_file($rootDir . '/modules/' . $t)) {
                $t = 'modules/' . $t;
            }
        }
        return $t . $q . $frag;
    }
}

if (!function_exists('enformasys_can_role_access_return_path')) {
    function enformasys_can_role_access_return_path(string $role, string $relPath): bool {
        $role = enformasys_normalize_role($role);
        $clean = strtolower(ltrim(explode('?', $relPath, 2)[0], '/'));

        $blockedAlways = [
            'login.php',
            'logout.php',
            'forgot_password.php',
            'reset_password.php',
            '404.php',
            'privacy.php',
            'terms.php',
            'modules/ajax.php',
            'modules/export_calendar.php',
            'modules/export_excel.php',
            'modules/export_pdf.php',
        ];
        if (in_array($clean, $blockedAlways, true) || strpos($clean, 'migrat') !== false) {
            return false;
        }

        $shared = [
            'index.php',
            'modules/timetable.php',
            'modules/change_password.php',
        ];
        if (in_array($clean, $shared, true)) {
            return $role !== '';
        }

        $studentRoutes = [
            'modules/student_view.php',
            'modules/my_class.php',
            'modules/student_academic.php',
            'modules/student_balance.php',
            'modules/student_soa.php',
            'modules/student_edit_profile.php',
            'modules/student_academic_evaluation.php',
            'modules/student_pastoral_evaluation.php',
            'modules/student_spiritual_evaluation.php',
            'modules/student_human_evaluation.php',
            'modules/afe_report.php',
            'modules/pfe_report.php',
            'modules/sfe_report.php',
            'modules/hfe_report.php',
        ];
        if ($role === 'Student') {
            return in_array($clean, $studentRoutes, true);
        }

        $cashierRoutes = [
            'modules/cashier_dashboard.php',
            'modules/cashier_accounts.php',
            'modules/cashier_payments.php',
            'modules/cashier_reports.php',
            'modules/cashier_requests.php',
            'modules/cashier_receipt.php',
            'modules/cashier_soa.php',
            'modules/manage_balance.php',
            'modules/lodging_payments.php',
            'modules/lodging_reports.php',
        ];
        if ($role === 'Cashier') {
            return in_array($clean, $cashierRoutes, true);
        }

        $academicFormatorRoutes = [
            'modules/afe_dashboard.php',
            'modules/afe_evaluations.php',
            'modules/afe_seminarians.php',
            'modules/afe_questions.php',
            'modules/afe_evaluation_form.php',
            'modules/afe_report.php',
            'modules/afms_dashboard.php',
            'modules/afms_students.php',
            'modules/afms_grades.php',
            'modules/afms_reports.php',
            'modules/afms_analytics.php',
            'modules/afms_subjects.php',
            'modules/afms_student_record.php',
            'modules/afms_report_individual.php',
            'modules/afms_report_irregular.php',
            'modules/afms_report_performance.php',
            'modules/afms_report_standing.php',
            'modules/curriculum_master.php',
            'modules/enrolled_subjects_report.php',
            'modules/grade_edit_requests.php',
        ];
        if ($role === 'AcademicFormator') {
            return in_array($clean, $academicFormatorRoutes, true);
        }

        $pastoralFormatorRoutes = [
            'modules/pfe_dashboard.php',
            'modules/pfe_evaluations.php',
            'modules/pfe_seminarians.php',
            'modules/pfe_reports.php',
            'modules/pfe_evaluation_form.php',
            'modules/pfe_report.php',
        ];
        if ($role === 'PastoralFormator') {
            return in_array($clean, $pastoralFormatorRoutes, true);
        }

        $spiritualDirectorRoutes = [
            'modules/sfe_dashboard.php',
            'modules/sfe_evaluations.php',
            'modules/sfe_seminarians.php',
            'modules/sfe_questions.php',
            'modules/sfe_reports.php',
            'modules/sfe_evaluation_form.php',
            'modules/sfe_report.php',
        ];
        if ($role === 'SpiritualDirector') {
            return in_array($clean, $spiritualDirectorRoutes, true);
        }

        $humanFormatorRoutes = [
            'modules/hfe_dashboard.php',
            'modules/hfe_evaluations.php',
            'modules/hfe_seminarians.php',
            'modules/hfe_questions.php',
            'modules/hfe_reports.php',
            'modules/hfe_evaluation_form.php',
            'modules/hfe_report.php',
        ];
        if ($role === 'HumanFormator') {
            return in_array($clean, $humanFormatorRoutes, true);
        }

        $registrarRoutes = [
            'modules/registrar_analytics.php',
            'modules/academic_years.php',
            'modules/applicants.php',
            'modules/student_profiles.php',
            'modules/seminarian_profile.php',
            'modules/enrollment_records.php',
            'modules/subject_enrollment.php',
            'modules/curriculum_master.php',
            'modules/enrolled_subjects_report.php',
            'modules/graduate_reports.php',
            'modules/backup_audit.php',
            'modules/formation.php',
            'modules/formation_summary.php',
            'modules/academic.php',
            'modules/human.php',
            'modules/pastoral.php',
            'modules/spiritual.php',
            'modules/afms_dashboard.php',
            'modules/afms_students.php',
            'modules/afms_grades.php',
            'modules/afms_reports.php',
            'modules/afms_analytics.php',
            'modules/afms_subjects.php',
            'modules/afms_student_record.php',
            'modules/afms_report_individual.php',
            'modules/afms_report_irregular.php',
            'modules/afms_report_performance.php',
            'modules/afms_report_standing.php',
            'modules/grade_edit_requests.php',
            'modules/afe_report.php',
            'modules/pfe_report.php',
            'modules/pfe_reports.php',
            'modules/sfe_dashboard.php',
            'modules/sfe_evaluations.php',
            'modules/sfe_reports.php',
            'modules/sfe_report.php',
            'modules/hfe_reports.php',
            'modules/hfe_report.php',
        ];
        if ($role === 'Registrar') {
            return in_array($clean, $registrarRoutes, true);
        }

        if (in_array($role, ['Dean', 'Rector', 'Admin'], true)) {
            $adminOnlyRemovedRegistrar = ['modules/enrollment_records.php', 'modules/subject_enrollment.php', 'modules/formation.php'];
            if (in_array($clean, $adminOnlyRemovedRegistrar, true)) {
                return false;
            }
            $adminRoutes = array_merge($registrarRoutes, [
                'modules/admin_analytics.php',
                'modules/cashier_fees.php',
                'modules/cashier_reports.php',
                'modules/lodging_billing.php',
                'modules/lodging_payments.php',
                'modules/lodging_reports.php',
                'modules/seed_default_users.php',
            ]);
            return in_array($clean, $adminRoutes, true);
        }

        return false;
    }
}

if (!function_exists('enformasys_current_return_to')) {
    function enformasys_current_return_to(array $overrideQuery = []): string {
        $script = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $base = basename($script);
        $relPath = 'index.php';
        if ($base !== '' && $base !== 'index.php' && strpos($script, '/modules/') !== false) {
            $relPath = 'modules/' . $base;
        }

        $query = [];
        $reqUri = (string)($_SERVER['REQUEST_URI'] ?? '');
        $rawQuery = parse_url($reqUri, PHP_URL_QUERY);
        if (is_string($rawQuery) && $rawQuery !== '') {
            parse_str($rawQuery, $query);
        } elseif (!empty($_GET) && is_array($_GET)) {
            $query = $_GET;
        }

        unset($query['ajax'], $query['_'], $query['ref']);
        if (!empty($overrideQuery)) {
            foreach ($overrideQuery as $k => $v) {
                if ($v === null || $v === '') {
                    unset($query[$k]);
                } else {
                    $query[$k] = $v;
                }
            }
        }

        // Preserve at most 1 hop of valid nested return_to if total query stays compact
        if (isset($query['return_to'])) {
            $inner = trim((string)$query['return_to']);
            if ($inner === '' || strlen($inner) > 450) {
                unset($query['return_to']);
            } else {
                $query['return_to'] = enformasys_strip_nested_return_params($inner);
            }
        }

        $qs = !empty($query) ? ('?' . http_build_query($query)) : '';
        $result = $relPath . $qs;
        if (strlen($result) > 1000 && isset($query['return_to'])) {
            unset($query['return_to']);
            $qs = !empty($query) ? ('?' . http_build_query($query)) : '';
            $result = $relPath . $qs;
        }
        return $result;
    }
}

if (!function_exists('enformasys_with_return')) {
    function enformasys_with_return(string $target_url, ?string $return_to = null): string {
        $href = trim($target_url);
        if ($href === '' || strpos($href, '#') === 0 || preg_match('#^(?:https?:)?//#i', $href) || preg_match('#^[a-z][a-z0-9+.-]*:#i', $href)) {
            return $target_url;
        }

        $returnTo = $return_to !== null ? trim($return_to) : enformasys_current_return_to();
        if ($returnTo === '') {
            return $target_url;
        }

        // Split fragment
        $frag = '';
        $hashPos = strpos($href, '#');
        if ($hashPos !== false) {
            $frag = substr($href, $hashPos);
            $href = substr($href, 0, $hashPos);
        }

        $targetNorm = strtolower(explode('?', enformasys_normalize_app_rel_path($href), 2)[0]);
        $retNorm = strtolower(explode('?', enformasys_normalize_app_rel_path($returnTo), 2)[0]);
        if ($targetNorm === $retNorm) {
            return $href . $frag;
        }

        // Avoid duplicate return_to parameter if already explicitly set
        $qPos = strpos($href, '?');
        if ($qPos !== false) {
            $base = substr($href, 0, $qPos);
            $qStr = substr($href, $qPos + 1);
            parse_str($qStr, $params);
            if (is_array($params)) {
                unset($params['return_to'], $params['ref']);
                $params['return_to'] = $returnTo;
                return $base . '?' . http_build_query($params) . $frag;
            }
        }

        return $href . '?return_to=' . rawurlencode($returnTo) . $frag;
    }
}

if (!function_exists('enformasys_validate_return_url')) {
    function enformasys_validate_return_url(
        string $rawUrl,
        string $role,
        array $denyBasenames = [],
        bool $isReferer = false
    ): ?array {
        $rawUrl = trim($rawUrl);
        if ($rawUrl === '' || strlen($rawUrl) > 1500) {
            return null;
        }

        $decodedOnce = rawurldecode($rawUrl);
        foreach ([$rawUrl, $decodedOnce] as $probe) {
            if (preg_match('/[\x00-\x1F\x7F\\\\@]/', $probe)) {
                return null;
            }
            if (strpos($probe, '..') !== false) {
                return null;
            }
        }

        if ($isReferer) {
            $parsed = @parse_url($rawUrl);
            if (!is_array($parsed)) {
                return null;
            }
            if (isset($parsed['host']) && $parsed['host'] !== '') {
                $currentHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));
                $currentHostNoPort = strtolower((string)(explode(':', $currentHost)[0]));
                $refHost = strtolower((string)$parsed['host']);
                if ($currentHost !== '' && $refHost !== $currentHostNoPort && $refHost !== $currentHost) {
                    return null;
                }
            }
            if (isset($parsed['scheme']) && !in_array(strtolower((string)$parsed['scheme']), ['http', 'https'], true)) {
                return null;
            }
            $pathPart = (string)($parsed['path'] ?? '');
            $queryPart = isset($parsed['query']) && $parsed['query'] !== '' ? ('?' . $parsed['query']) : '';
            $rawUrl = $pathPart . $queryPart;
        } else {
            if (strpos($rawUrl, '//') === 0 || preg_match('#^[a-z][a-z0-9+.-]*:#i', $rawUrl) || preg_match('#^[a-z][a-z0-9+.-]*:#i', $decodedOnce)) {
                return null;
            }
        }

        // Normalize leading base path (/capstone/, /, ./) and keep clean path
        $fragPos = strpos($rawUrl, '#');
        if ($fragPos !== false) {
            $rawUrl = substr($rawUrl, 0, $fragPos);
        }

        $qPos = strpos($rawUrl, '?');
        $pathOnly = $qPos !== false ? substr($rawUrl, 0, $qPos) : $rawUrl;
        $queryOnly = $qPos !== false ? substr($rawUrl, $qPos + 1) : '';
        $pathOnly = str_replace('\\', '/', $pathOnly);

        foreach (enformasys_app_base_prefixes() as $prefix) {
            if ($prefix !== '/' && strpos($pathOnly, $prefix) === 0) {
                $pathOnly = substr($pathOnly, strlen($prefix));
                break;
            }
        }
        $pathOnly = ltrim($pathOnly, './');
        if ($pathOnly === '' || $pathOnly === '/') {
            $pathOnly = 'index.php';
        }

        // Reject multi-segment non-modules paths or invalid filenames
        if (!preg_match('#^(?:index\.php|modules/[a-zA-Z0-9_]+\.php)$#', $pathOnly)) {
            return null;
        }

        $rootDir = dirname(__DIR__);
        if (!is_file($rootDir . '/' . $pathOnly)) {
            return null;
        }

        $base = basename($pathOnly);
        $selfBase = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $normDeny = array_map('strtolower', $denyBasenames);
        if (in_array(strtolower($base), $normDeny, true)) {
            return null;
        }
        if ($selfBase !== '' && strcasecmp($base, $selfBase) === 0) {
            return null;
        }

        if (!enformasys_can_role_access_return_path($role, $pathOnly)) {
            return null;
        }

        $rel = $pathOnly;
        if ($queryOnly !== '') {
            parse_str($queryOnly, $qParams);
            if (is_array($qParams)) {
                unset($qParams['ajax'], $qParams['_'], $qParams['ref']);
                if (isset($qParams['return_to'])) {
                    $nested = trim((string)$qParams['return_to']);
                    // Recursively validate inner return_to without self-looping
                    $innerValid = enformasys_validate_return_url($nested, $role, $denyBasenames, false);
                    if ($innerValid === null) {
                        unset($qParams['return_to']);
                    } else {
                        $qParams['return_to'] = $innerValid['rel'];
                    }
                }
                if (!empty($qParams)) {
                    $rel .= '?' . http_build_query($qParams);
                }
            }
        }

        return ['rel' => $rel, 'path' => $pathOnly];
    }
}

if (!function_exists('enformasys_resolve_default_fallback')) {
    function enformasys_resolve_default_fallback($default_url, string $role): string {
        $role = enformasys_normalize_role($role);
        $candidate = 'index.php';

        if (is_string($default_url)) {
            $candidate = trim($default_url) !== '' ? $default_url : 'index.php';
        } elseif (is_array($default_url)) {
            if (isset($default_url[$role]) && trim((string)$default_url[$role]) !== '') {
                $candidate = (string)$default_url[$role];
            } elseif (in_array($role, ['Dean', 'Rector', 'Admin'], true)) {
                foreach (['Dean', 'Rector', 'Admin'] as $eqRole) {
                    if (isset($default_url[$eqRole]) && trim((string)$default_url[$eqRole]) !== '') {
                        $candidate = (string)$default_url[$eqRole];
                        break;
                    }
                }
            }
            if ($candidate === 'index.php' && isset($default_url['default']) && trim((string)$default_url['default']) !== '') {
                $candidate = (string)$default_url['default'];
            }
        }

        $rel = enformasys_normalize_app_rel_path($candidate);
        $pathOnly = explode('?', $rel, 2)[0];
        if ($role !== '' && !enformasys_can_role_access_return_path($role, $pathOnly)) {
            return 'index.php';
        }
        return $rel;
    }
}

if (!function_exists('enformasys_back_url')) {
    /**
     * Resolves a safe, context-aware Back URL for the current page & logged-in user:
     *   1. Validated $_GET['return_to'] / $_GET['ref']
     *   2. Validated same-origin $_SERVER['HTTP_REFERER'] (preserving filters, preventing self-loops)
     *   3. Role-aware $default_url fallback (string or role-keyed associative array)
     */
    function enformasys_back_url($default_url = 'index.php', array $deny_basenames = [], array $extra_query = []): string {
        $rawRole = $_SESSION['role'] ?? (is_array($_SESSION['user'] ?? null) ? ($_SESSION['user']['role'] ?? '') : '');
        $role = enformasys_normalize_role((string)$rawRole);

        $rawGet = trim((string)($_GET['return_to'] ?? $_GET['ref'] ?? ''));
        if ($rawGet !== '') {
            $valid = enformasys_validate_return_url($rawGet, $role, $deny_basenames, false);
            if ($valid !== null) {
                $url = capstone_url($valid['rel']);
                if (!empty($extra_query)) {
                    $sep = strpos($url, '?') !== false ? '&' : '?';
                    $url .= $sep . http_build_query($extra_query);
                }
                return $url;
            }
        }

        $rawRef = trim((string)($_SERVER['HTTP_REFERER'] ?? ''));
        if ($rawRef !== '') {
            $validRef = enformasys_validate_return_url($rawRef, $role, $deny_basenames, true);
            if ($validRef !== null) {
                $url = capstone_url($validRef['rel']);
                if (!empty($extra_query)) {
                    $sep = strpos($url, '?') !== false ? '&' : '?';
                    $url .= $sep . http_build_query($extra_query);
                }
                return $url;
            }
        }

        $fallbackRel = enformasys_resolve_default_fallback($default_url, $role);
        $url = capstone_url($fallbackRel);
        if (!empty($extra_query)) {
            $sep = strpos($url, '?') !== false ? '&' : '?';
            $url .= $sep . http_build_query($extra_query);
        }
        return $url;
    }
}

if (!function_exists('enformasys_render_back_button')) {
    /**
     * Returns HTML for a standardized Pro Max Back pill button wired to enformasys_back_url().
     */
    function enformasys_render_back_button($default_url = 'index.php', string $label = 'Back', $options = []): string {
        $opts = is_array($options) ? $options : ['class' => (string)$options];
        $deny = isset($opts['deny']) && is_array($opts['deny']) ? $opts['deny'] : [];
        $extraQuery = isset($opts['query']) && is_array($opts['query']) ? $opts['query'] : [];
        $extraClass = trim((string)($opts['class'] ?? ''));
        $ariaLabel = trim((string)($opts['aria_label'] ?? ('Go back - ' . $label)));
        $idAttr = isset($opts['id']) && $opts['id'] !== '' ? ' id="' . htmlspecialchars((string)$opts['id'], ENT_QUOTES, 'UTF-8') . '"' : '';
        $url = enformasys_back_url($default_url, $deny, $extraQuery);

        $classes = 'enforma-back-btn back-link print:hidden no-print';
        if ($extraClass !== '') {
            $classes .= ' ' . $extraClass;
        }

        return '<a' . $idAttr . ' href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" class="' . htmlspecialchars($classes, ENT_QUOTES, 'UTF-8') . '" aria-label="' . htmlspecialchars($ariaLabel, ENT_QUOTES, 'UTF-8') . '">'
            . '<i class="fas fa-arrow-left" aria-hidden="true"></i>'
            . '<span>' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>'
            . '</a>';
    }
}

if (!function_exists('enformasys_back_button')) {
    function enformasys_back_button($default_url = 'index.php', string $label = 'Back', $options = []): void {
        echo enformasys_render_back_button($default_url, $label, $options);
    }
}
