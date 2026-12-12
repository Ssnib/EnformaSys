<?php
/**
 * EnformaSys Top Header / Navbar Component
 * Unified Floating Card with Role-Based Search Bar & Soft Aesthetics
 *
 * Theme Palette:
 * - Header Card Background: White (#FFFFFF) with soft shadow (shadow-soft)
 * - Primary Text (Title): Dirty brown (#59443F)
 * - Secondary Text (Subtitle): Mocha (#8B7168)
 * - Page Background: Light pink (#F8EEEE)
 * - Highlight & Accents: #D6A6A6 & #E8C7C5
 */

require_once __DIR__ . '/url.php';
if (!function_exists('get_header_user_label')) {
    @require_once __DIR__ . '/session_fix.php';
}

$headerRole = (string)($_SESSION['role'] ?? '');
$headerRoleLower = strtolower(trim($headerRole));

// Role-Based Access for Search Bar:
// Enabled for every authenticated EnformaSys portal; results are strictly role-scoped in ajax.php?action=global_search.
$canSearch = !empty($_SESSION['user']);
$searchPlaceholder = ($headerRoleLower === 'student' || $headerRoleLower === 'seminarian' || $headerRoleLower === 'shrine')
    ? 'Search courses, schedules, events, pages...'
    : 'Search records, students, courses...';
$globalSearchAjaxUrl = capstone_url('modules/ajax.php');

// Display Variables
$headerTitle = isset($pageTitle) && (string)$pageTitle !== '' ? (string)$pageTitle : 'Dashboard';
$headerUserLabel = function_exists('get_header_user_label') ? get_header_user_label() : ($headerRole ?: 'User');
$headerUsername = (string)($_SESSION['username'] ?? '');
$headerGreetingName = !empty($headerUsername) ? $headerUsername : ($headerUserLabel ?: 'User');
if (!isset($academic_year_label) || $academic_year_label === '') {
    $academic_year_label = function_exists('get_current_academic_year') ? trim((string)get_current_academic_year()) : '';
    if ($academic_year_label === '') {
        $academic_year_label = '2026-2027';
    }
}

// Global Filter Variables: Capture GET parameters with fallback to page filter and active DB term
$selected_header_ay = isset($_GET['academic_year']) && trim((string)$_GET['academic_year']) !== '' && trim((string)$_GET['academic_year']) !== 'all'
    ? trim((string)$_GET['academic_year'])
    : (isset($filter_ay) && $filter_ay !== '' && $filter_ay !== 'all'
        ? (string)$filter_ay
        : (isset($filter_academic_year) && $filter_academic_year !== '' && $filter_academic_year !== 'all'
            ? (string)$filter_academic_year
            : (isset($academic_year_label) && $academic_year_label !== ''
                ? (string)$academic_year_label
                : (function_exists('get_active_academic_year') ? get_active_academic_year() : (function_exists('get_current_academic_year') ? get_current_academic_year() : '2026-2027')))));

$__normSem = static function (?string $v): string {
    if (function_exists('enformasys_normalize_semester')) {
        return enformasys_normalize_semester($v);
    }
    $s = strtolower(trim((string)($v ?? '')));
    if (strpos($s, '2nd') !== false || strpos($s, 'second') !== false || $s === '2') return '2nd';
    if (strpos($s, 'summer') !== false) return 'Summer';
    if (strpos($s, '1st') !== false || strpos($s, 'first') !== false || $s === '1') return '1st';
    return '';
};
$selected_header_sem = '';
foreach ([
    $_GET['semester'] ?? null,
    $filter_sem ?? null,
    $filter_semester ?? null,
    function_exists('get_active_semester') ? get_active_semester() : '1st',
] as $__candSem) {
    if ($__candSem === null) {
        continue;
    }
    $__n = $__normSem((string)$__candSem);
    if (in_array($__n, ['1st', '2nd', 'Summer'], true)) {
        $selected_header_sem = $__n;
        break;
    }
}
if ($selected_header_sem === '') {
    $selected_header_sem = '1st';
}

// Populate Academic Year options (cached in $_SESSION via get_all_academic_years)
$header_ay_list = [];
if (!empty($ay_options) && is_array($ay_options)) {
    $header_ay_list = $ay_options;
} elseif (function_exists('get_all_academic_years')) {
    $header_ay_list = get_all_academic_years(false);
} else {
    global $conn;
    if (isset($conn) && $conn instanceof mysqli) {
        $ay_res = $conn->query("SELECT label FROM academic_years WHERE archived_at IS NULL ORDER BY start_year DESC, end_year DESC");
        if ($ay_res) {
            while ($r = $ay_res->fetch_assoc()) {
                $lbl = trim((string)($r['label'] ?? ''));
                if ($lbl !== '' && !in_array($lbl, $header_ay_list, true)) {
                    $header_ay_list[] = $lbl;
                }
            }
        }
    }
}
if (empty($header_ay_list)) {
    $header_ay_list = ['2026-2027', '2025-2026', '2024-2025'];
}
if ($selected_header_ay !== '' && !in_array($selected_header_ay, $header_ay_list, true)) {
    array_unshift($header_ay_list, $selected_header_ay);
}
?>
<!-- Unified Frosted Floating Top Navbar Card (z-50 on desktop/mobile content; sidebar drawer sits at z-[1050]) -->
<header class="topbar print:hidden sticky top-0 lg:top-4 z-50 flex flex-wrap lg:flex-nowrap items-center justify-between gap-2.5 sm:gap-3 lg:gap-4 bg-white/85 backdrop-blur-md text-[#3f2822] px-3.5 py-2.5 sm:px-5 sm:py-3 lg:px-6 lg:py-3.5 rounded-none lg:rounded-2xl border-b lg:border border-[#5c3a31]/10 shadow-soft <?= isset($headerMbClass) ? $headerMbClass : 'mb-5' ?>">
    <!-- Left Section: Hamburger + Page Title & Greeting Subtitle -->
    <div class="order-1 flex items-center gap-2 sm:gap-3 min-w-0 flex-1 lg:flex-initial">
        <button id="openSidebar" type="button" class="inline-flex h-11 w-11 lg:h-10 lg:w-10 items-center justify-center rounded-xl border border-[#5c3a31]/12 bg-[#fcfaf8] text-[#5c3a31] hover:bg-[#f8f5f2] transition shadow-2xs lg:hidden shrink-0 cursor-pointer" aria-label="Open sidebar" aria-controls="sidebar" aria-expanded="false">
            <i class="fa-solid fa-bars text-sm"></i>
        </button>
        <div class="min-w-0">
            <h1 class="text-base sm:text-lg font-bold text-[#3f2822] font-heading leading-tight tracking-[-0.02em] truncate">
                <?= htmlspecialchars($headerTitle) ?>
            </h1>
            <p class="text-[11px] sm:text-xs font-medium text-[#7b6158] mt-0.5 truncate">
                Welcome, <?= htmlspecialchars($headerGreetingName) ?>
            </p>
        </div>
    </div>

    <!-- Center Section: Role-Based Live Search Bar (Collapsed behind icon on mobile < lg, expanded inline on desktop) -->
    <?php if ($canSearch): ?>
    <div id="headerSearchWrap" class="order-4 lg:order-2 hidden lg:flex w-full lg:w-auto lg:flex-1 lg:max-w-md lg:mx-4 items-center justify-center pt-1 lg:pt-0 relative z-[70]">
        <div id="topbarSearchContainer" class="relative w-full">
            <i class="fa-solid fa-magnifying-glass absolute left-4 top-1/2 -translate-y-1/2 text-xs text-[#7b6158] pointer-events-none"></i>
            <input type="text"
                   id="topbarSearch"
                   name="q"
                   data-ajax-url="<?= htmlspecialchars($globalSearchAjaxUrl, ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="<?= htmlspecialchars($searchPlaceholder, ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full h-10 pl-10 pr-10 py-2 rounded-full bg-[#fcfaf8] text-xs font-semibold text-[#3f2822] border border-[#5c3a31]/12 placeholder-[#7b6158]/70 focus:outline-none focus:border-[#5c3a31] focus:ring-[3px] focus:ring-[#5c3a31]/15 focus:bg-white transition-all shadow-2xs"
                   role="combobox"
                   aria-autocomplete="list"
                   aria-expanded="false"
                   aria-controls="topbarSearchResults"
                   autocomplete="off">
            <kbd class="hidden sm:inline-flex absolute right-3.5 top-1/2 -translate-y-1/2 text-[10px] font-bold text-[#7b6158] bg-white px-1.5 py-0.5 rounded-full border border-[#5c3a31]/12 shadow-2xs pointer-events-none">/</kbd>
            <div id="topbarSearchResults"
                 class="topbar-search-results hidden absolute left-0 right-0 top-full mt-2 rounded-2xl border shadow-2xl overflow-hidden z-[160]"
                 role="listbox"
                 aria-label="Search results"></div>
        </div>
    </div>
    <?php else: ?>
    <div class="hidden lg:flex lg:order-2 lg:flex-1"></div>
    <?php endif; ?>

    <!-- Right Actions: Mobile Compact Search Icon + Theme Toggle + Notification Bell -->
    <div class="order-2 lg:order-3 flex items-center gap-1.5 sm:gap-2 shrink-0">
        <?php if ($canSearch): ?>
            <button id="mobileSearchToggle" type="button" class="inline-flex lg:hidden h-11 w-11 items-center justify-center rounded-full bg-[#fcfaf8] hover:bg-white text-[#5c3a31] border border-[#5c3a31]/12 hover:border-[#5c3a31]/25 transition shadow-2xs cursor-pointer" aria-label="Toggle search" aria-expanded="false" aria-controls="headerSearchWrap">
                <i class="fa-solid fa-magnifying-glass text-xs"></i>
            </button>
        <?php endif; ?>
        <button id="enformasysThemeToggle"
                type="button"
                data-theme-toggle="1"
                class="enformasys-theme-toggle inline-flex h-11 w-11 lg:h-9 lg:w-9 items-center justify-center rounded-full bg-[#F8EEEE] hover:bg-white text-[#59443F] border border-[#E8C7C5]/70 hover:border-[#D6A6A6] transition shadow-2xs hover:shadow-xs cursor-pointer shrink-0"
                aria-label="Toggle dark mode"
                aria-pressed="false"
                title="Switch to dark mode">
            <i class="fa-regular fa-moon text-sm theme-icon-moon" aria-hidden="true"></i>
            <i class="fa-regular fa-sun text-sm theme-icon-sun" aria-hidden="true"></i>
            <span class="sr-only">Toggle color theme</span>
        </button>
        <?php require __DIR__ . '/notification_bell.php'; ?>
    </div>

    <!-- Academic Year & Semester Dropdown Filters (Neat 2-col row on mobile, inline on tablet/desktop) -->
    <form method="GET" action="" id="topbarFilterForm" class="order-3 lg:order-4 grid grid-cols-2 sm:flex sm:flex-row items-center gap-2 sm:gap-2.5 w-full lg:w-auto shrink-0 m-0 p-0">
        <?php foreach ($_GET as $gk => $gv): ?>
            <?php if ($gk !== 'academic_year' && $gk !== 'semester' && is_scalar($gv)): ?>
                <input type="hidden" name="<?= htmlspecialchars((string)$gk) ?>" value="<?= htmlspecialchars((string)$gv) ?>">
            <?php endif; ?>
        <?php endforeach; ?>

        <!-- Academic Year Filter -->
        <div class="relative min-w-0">
            <select id="filterAcademicYear" name="academic_year" onchange="this.form.submit()" class="w-full sm:w-auto h-11 lg:h-10 appearance-none bg-[#fcfaf8] hover:bg-white text-xs font-bold text-[#3f2822] pl-3.5 sm:pl-4 pr-8 sm:pr-9 py-2 rounded-full border border-[#5c3a31]/14 hover:border-[#5c3a31]/30 focus:outline-none focus:border-[#5c3a31] focus:ring-[3px] focus:ring-[#5c3a31]/15 focus:bg-white shadow-2xs hover:shadow-xs cursor-pointer transition truncate">
                <?php foreach ($header_ay_list as $ay): ?>
                    <option value="<?= htmlspecialchars($ay) ?>" <?= ($selected_header_ay === $ay) ? 'selected' : '' ?>>
                        A.Y. <?= htmlspecialchars($ay) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <i class="fa-solid fa-chevron-down text-[10px] text-[#7b6158] absolute right-3 sm:right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
        </div>

        <!-- Semester Filter -->
        <div class="relative min-w-0">
            <select id="filterSemester" name="semester" onchange="this.form.submit()" class="w-full sm:w-auto h-11 lg:h-10 appearance-none bg-[#fcfaf8] hover:bg-white text-xs font-bold text-[#3f2822] pl-3.5 sm:pl-4 pr-8 sm:pr-9 py-2 rounded-full border border-[#5c3a31]/14 hover:border-[#5c3a31]/30 focus:outline-none focus:border-[#5c3a31] focus:ring-[3px] focus:ring-[#5c3a31]/15 focus:bg-white shadow-2xs hover:shadow-xs cursor-pointer transition truncate">
                <option value="1st" <?= ($selected_header_sem === '1st') ? 'selected' : '' ?>>1st Semester</option>
                <option value="2nd" <?= ($selected_header_sem === '2nd') ? 'selected' : '' ?>>2nd Semester</option>
                <option value="Summer" <?= ($selected_header_sem === 'Summer') ? 'selected' : '' ?>>Summer Term</option>
            </select>
            <i class="fa-solid fa-chevron-down text-[10px] text-[#7b6158] absolute right-3 sm:right-3.5 top-1/2 -translate-y-1/2 pointer-events-none"></i>
        </div>
    </form>
</header>

<?php
// EnformaSys Flash Toast Notification Trigger (supports flash_success/flash_error + toast_* + session success/error)
$activeToast = null;
if (!empty($_SESSION['flash_success'])) {
    $activeToast = ['msg' => (string)$_SESSION['flash_success'], 'type' => 'success'];
    unset($_SESSION['flash_success']);
} elseif (!empty($_SESSION['flash_error'])) {
    $activeToast = ['msg' => (string)$_SESSION['flash_error'], 'type' => 'error'];
    unset($_SESSION['flash_error']);
} elseif (!empty($_SESSION['toast_success'])) {
    $activeToast = ['msg' => (string)$_SESSION['toast_success'], 'type' => 'success'];
    unset($_SESSION['toast_success']);
} elseif (!empty($_SESSION['toast_error'])) {
    $activeToast = ['msg' => (string)$_SESSION['toast_error'], 'type' => 'error'];
    unset($_SESSION['toast_error']);
} elseif (!empty($_SESSION['toast_info'])) {
    $activeToast = ['msg' => (string)$_SESSION['toast_info'], 'type' => 'info'];
    unset($_SESSION['toast_info']);
} elseif (!empty($_SESSION['success'])) {
    $activeToast = ['msg' => (string)$_SESSION['success'], 'type' => 'success'];
    unset($_SESSION['success']);
} elseif (!empty($_SESSION['error'])) {
    $activeToast = ['msg' => (string)$_SESSION['error'], 'type' => 'error'];
    unset($_SESSION['error']);
}

if ($activeToast !== null):
    $GLOBALS['__enformasys_toast_fired'] = true;
?>
<script>
(function() {
    function fireToast() {
        if (typeof window.showToast === 'function') {
            window.showToast(<?= json_encode(trim(strip_tags(html_entity_decode($activeToast['msg'], ENT_QUOTES, 'UTF-8')))) ?>, <?= json_encode($activeToast['type']) ?>, 3500);
        } else {
            setTimeout(fireToast, 50);
        }
    }
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', fireToast);
    } else {
        fireToast();
    }
})();
</script>
<?php endif; ?>
<?php
if (function_exists('enformasys_release_session_lock_on_get')) {
    enformasys_release_session_lock_on_get();
}
?>

