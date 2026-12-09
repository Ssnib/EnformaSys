<?php
/**
 * EnformaSys Visual Live Theme & Style Controller
 * No-code floating theme customizer with instant live preview and css/live.css persistence.
 */
if (defined('ENFORMASYS_LIVE_CSS_EDITOR_RENDERED')) {
    return;
}

$__liveCssRole = (string)($_SESSION['role'] ?? '');
$__liveCssIsAdmin = in_array($__liveCssRole, ['Admin', 'Dean', 'Rector'], true);
$__liveCssQueryActive = isset($_GET['live_css']) && (string)$_GET['live_css'] === '1' && isset($_SESSION['user']);

if (!$__liveCssIsAdmin && !$__liveCssQueryActive) {
    return;
}
define('ENFORMASYS_LIVE_CSS_EDITOR_RENDERED', true);

require_once __DIR__ . '/url.php';
$__liveCssFile = __DIR__ . '/../css/live.css';
$__liveCssRaw = is_file($__liveCssFile) ? (string)@file_get_contents($__liveCssFile) : '';
$__liveCssAjaxUrl = capstone_url('modules/ajax.php');
$__liveCssHrefBase = capstone_url('css/live.css');
$__liveCssCsrf = (string)($_SESSION['csrf_token'] ?? '');

$__liveThemeDefaults = [
    'preset'  => 'seminary-burgundy',
    'primary' => '#5c3a31',
    'accent'  => '#b8860b',
    'radius'  => '16',
    'density' => 'comfortable',
    'scale'   => '100',
];
$__liveThemeState = $__liveThemeDefaults;

if (preg_match('/@enformasys-theme:\s*(\{[^\r\n]+\})/', $__liveCssRaw, $__m)) {
    $__parsed = json_decode($__m[1], true);
    if (is_array($__parsed)) {
        if (!empty($__parsed['preset']) && preg_match('/^[a-z0-9\-]+$/', (string)$__parsed['preset'])) {
            $__liveThemeState['preset'] = (string)$__parsed['preset'];
        }
        if (!empty($__parsed['primary']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$__parsed['primary'])) {
            $__liveThemeState['primary'] = strtolower((string)$__parsed['primary']);
        }
        if (!empty($__parsed['accent']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)$__parsed['accent'])) {
            $__liveThemeState['accent'] = strtolower((string)$__parsed['accent']);
        }
        if (isset($__parsed['radius']) && in_array((string)$__parsed['radius'], ['8', '16', '24'], true)) {
            $__liveThemeState['radius'] = (string)$__parsed['radius'];
        }
        if (!empty($__parsed['density']) && in_array((string)$__parsed['density'], ['compact', 'comfortable', 'spacious'], true)) {
            $__liveThemeState['density'] = (string)$__parsed['density'];
        }
        if (isset($__parsed['scale']) && in_array((string)$__parsed['scale'], ['95', '100', '105'], true)) {
            $__liveThemeState['scale'] = (string)$__parsed['scale'];
        }
    }
}
?>
<style>
#enformasysLiveCssBtn {
    position: fixed;
    right: 1.25rem;
    bottom: 1.25rem;
    z-index: 9990;
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    height: 2.55rem;
    padding: 0 1rem;
    border-radius: 9999px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.14));
    background: rgba(255, 255, 255, 0.92);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    color: var(--brand-primary, #5c3a31);
    font-family: var(--font-heading, 'Plus Jakarta Sans', 'Inter', sans-serif);
    font-size: 0.76rem;
    font-weight: 700;
    letter-spacing: 0.01em;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75), 0 10px 24px -6px rgba(45, 27, 22, 0.18);
    cursor: pointer;
    transition: transform 180ms cubic-bezier(0.22, 1, 0.36, 1), box-shadow 180ms ease, background-color 180ms ease, border-color 180ms ease;
}
#enformasysLiveCssBtn:hover {
    transform: translateY(-2px);
    border-color: var(--brand-primary, #5c3a31);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75), 0 14px 28px -6px rgba(45, 27, 22, 0.24);
}
#enformasysLiveCssBtn:active {
    transform: scale(0.96) !important;
}
html[data-theme="dark"] #enformasysLiveCssBtn {
    background: rgba(27, 24, 23, 0.92);
    color: #f5f0ec;
    border-color: rgba(245, 240, 236, 0.14);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08), 0 12px 28px -6px rgba(0, 0, 0, 0.60);
}
html[data-theme="dark"] #enformasysLiveCssBtn i {
    color: var(--brand-accent, #e0a943);
}
#enformasysLiveCssBtn .live-css-dot {
    width: 7px;
    height: 7px;
    border-radius: 9999px;
    background: #10b981;
    display: none;
}
#enformasysLiveCssBtn.has-unsaved .live-css-dot {
    display: inline-block;
    background: #f59e0b;
}

#enformasysLiveCssPanel {
    position: fixed;
    right: 1.25rem;
    bottom: 4.4rem;
    z-index: 9991;
    width: min(440px, calc(100vw - 2rem));
    max-height: min(82vh, 660px);
    display: flex;
    flex-direction: column;
    border-radius: 18px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.14));
    background: rgba(255, 255, 255, 0.97);
    backdrop-filter: blur(16px);
    -webkit-backdrop-filter: blur(16px);
    color: var(--text-primary, #3f2822);
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.75), 0 24px 54px -12px rgba(45, 27, 22, 0.26);
    overflow: hidden;
    opacity: 0;
    transform: translateY(10px) scale(0.97);
    pointer-events: none;
    visibility: hidden;
    transition: opacity 180ms ease, transform 200ms cubic-bezier(0.22, 1, 0.36, 1), visibility 180ms ease;
}
#enformasysLiveCssPanel.is-open {
    opacity: 1;
    transform: translateY(0) scale(1);
    pointer-events: auto;
    visibility: visible;
}
html[data-theme="dark"] #enformasysLiveCssPanel {
    background: rgba(27, 24, 23, 0.97);
    border-color: rgba(245, 240, 236, 0.12);
    color: #f5f0ec;
    box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.06), 0 28px 60px -12px rgba(0, 0, 0, 0.72);
}

.live-css-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.75rem;
    padding: 0.85rem 1rem;
    background: var(--surface-subtle, #fcfaf8);
    border-bottom: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.10));
    flex-shrink: 0;
}
html[data-theme="dark"] .live-css-header {
    background: #231f1d;
    border-bottom-color: rgba(245, 240, 236, 0.09);
}
.live-css-title {
    display: flex;
    align-items: center;
    gap: 0.5rem;
    font-family: var(--font-heading, 'Plus Jakarta Sans', 'Inter', sans-serif);
    font-size: 0.86rem;
    font-weight: 800;
    color: var(--text-primary, #3f2822);
    margin: 0;
}
html[data-theme="dark"] .live-css-title {
    color: #f5f0ec;
}
.live-css-status {
    display: inline-flex;
    align-items: center;
    gap: 0.3rem;
    padding: 0.15rem 0.55rem;
    border-radius: 9999px;
    font-size: 0.65rem;
    font-weight: 700;
    background: rgba(16, 185, 129, 0.12);
    color: #047857;
    border: 1px solid rgba(16, 185, 129, 0.25);
}
html[data-theme="dark"] .live-css-status {
    background: rgba(16, 185, 129, 0.16);
    color: #6ee7b7;
    border-color: rgba(16, 185, 129, 0.30);
}
.live-css-status.is-dirty {
    background: rgba(245, 158, 11, 0.14);
    color: #b45309;
    border-color: rgba(245, 158, 11, 0.28);
}
html[data-theme="dark"] .live-css-status.is-dirty {
    color: #fcd34d;
}
.live-css-close {
    width: 1.85rem;
    height: 1.85rem;
    border-radius: 0.6rem;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary, #7b6158);
    display: inline-flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: background-color 150ms ease, color 150ms ease;
}
.live-css-close:hover {
    background: rgba(92, 58, 49, 0.08);
    color: var(--text-primary, #3f2822);
}
html[data-theme="dark"] .live-css-close {
    color: #b8aea7;
}
html[data-theme="dark"] .live-css-close:hover {
    background: rgba(245, 240, 236, 0.08);
    color: #f5f0ec;
}

.live-theme-body {
    padding: 0.95rem 1rem;
    flex: 1 1 auto;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 1rem;
}
.live-theme-section-label {
    display: flex;
    align-items: center;
    justify-content: space-between;
    font-size: 0.67rem;
    font-weight: 800;
    letter-spacing: 0.07em;
    text-transform: uppercase;
    color: var(--text-secondary, #7b6158);
    margin-bottom: 0.45rem;
}
html[data-theme="dark"] .live-theme-section-label {
    color: #b8aea7;
}
.live-theme-value-badge {
    font-size: 0.66rem;
    font-weight: 700;
    text-transform: none;
    letter-spacing: 0;
    color: var(--brand-primary, #5c3a31);
    font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
}
html[data-theme="dark"] .live-theme-value-badge {
    color: #e0a943;
}

/* Preset Grid */
.live-preset-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 0.5rem;
}
.live-preset-btn {
    display: flex;
    align-items: center;
    gap: 0.55rem;
    padding: 0.55rem 0.65rem;
    border-radius: 12px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.14));
    background: var(--surface-subtle, #fcfaf8);
    color: var(--text-primary, #3f2822);
    text-align: left;
    cursor: pointer;
    transition: transform 140ms ease, border-color 140ms ease, background-color 140ms ease, box-shadow 140ms ease;
}
.live-preset-btn:hover {
    border-color: rgba(92, 58, 49, 0.34);
    transform: translateY(-1px);
}
.live-preset-btn[aria-pressed="true"] {
    border-color: var(--brand-primary, #5c3a31);
    background: #ffffff;
    box-shadow: 0 0 0 2px rgba(92, 58, 49, 0.14), 0 4px 12px -2px rgba(45, 27, 22, 0.08);
}
html[data-theme="dark"] .live-preset-btn {
    background: #231f1d;
    border-color: rgba(245, 240, 236, 0.10);
    color: #f5f0ec;
}
html[data-theme="dark"] .live-preset-btn[aria-pressed="true"] {
    background: #2a2422;
    border-color: var(--brand-primary, #c98a6b);
    box-shadow: 0 0 0 2px rgba(201, 138, 107, 0.22);
}
.live-preset-dots {
    display: inline-flex;
    align-items: center;
    flex-shrink: 0;
}
.live-preset-dot {
    width: 16px;
    height: 16px;
    border-radius: 9999px;
    border: 1.5px solid rgba(255, 255, 255, 0.9);
    box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
}
.live-preset-dot + .live-preset-dot {
    margin-left: -6px;
}
.live-preset-name {
    display: block;
    font-size: 0.72rem;
    font-weight: 700;
    line-height: 1.25;
}
.live-preset-sub {
    display: block;
    font-size: 0.62rem;
    color: var(--text-secondary, #7b6158);
    margin-top: 1px;
}
html[data-theme="dark"] .live-preset-sub {
    color: #b8aea7;
}

/* Brand Color Swatches + Native Picker */
.live-color-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.6rem;
    flex-wrap: wrap;
    padding: 0.55rem 0.7rem;
    border-radius: 12px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.12));
    background: var(--surface-subtle, #fcfaf8);
}
html[data-theme="dark"] .live-color-row {
    background: #231f1d;
    border-color: rgba(245, 240, 236, 0.10);
}
.live-swatch-list {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    flex-wrap: wrap;
}
.live-swatch-btn {
    width: 24px;
    height: 24px;
    border-radius: 9999px;
    border: 2px solid #ffffff;
    box-shadow: 0 0 0 1px rgba(0, 0, 0, 0.16);
    cursor: pointer;
    padding: 0;
    transition: transform 140ms ease, box-shadow 140ms ease;
    position: relative;
}
.live-swatch-btn:hover {
    transform: scale(1.1);
}
.live-swatch-btn[aria-pressed="true"] {
    box-shadow: 0 0 0 2px var(--brand-primary, #5c3a31), 0 2px 6px rgba(0, 0, 0, 0.25);
    transform: scale(1.08);
}
html[data-theme="dark"] .live-swatch-btn {
    border-color: #1b1817;
    box-shadow: 0 0 0 1px rgba(245, 240, 236, 0.25);
}
html[data-theme="dark"] .live-swatch-btn[aria-pressed="true"] {
    box-shadow: 0 0 0 2px #f5f0ec;
}
.live-picker-wrap {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
}
#enformasysThemeColorInput {
    width: 28px;
    height: 28px;
    padding: 0;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.20));
    border-radius: 8px;
    background: transparent;
    cursor: pointer;
}
#enformasysThemeColorInput::-webkit-color-swatch-wrapper {
    padding: 2px;
}
#enformasysThemeColorInput::-webkit-color-swatch {
    border-radius: 5px;
    border: none;
}

/* Segmented Pill Groups */
.live-pill-row {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 0.35rem;
    padding: 0.25rem;
    border-radius: 12px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.12));
    background: var(--surface-subtle, #fcfaf8);
}
html[data-theme="dark"] .live-pill-row {
    background: #231f1d;
    border-color: rgba(245, 240, 236, 0.10);
}
.live-pill-opt {
    padding: 0.42rem 0.5rem;
    border-radius: 9px;
    border: 1px solid transparent;
    background: transparent;
    color: var(--text-secondary, #7b6158);
    font-size: 0.71rem;
    font-weight: 700;
    cursor: pointer;
    text-align: center;
    transition: background-color 140ms ease, color 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
    white-space: nowrap;
}
.live-pill-opt:hover {
    color: var(--text-primary, #3f2822);
}
.live-pill-opt[aria-pressed="true"] {
    background: #ffffff;
    color: var(--brand-primary, #5c3a31);
    border-color: rgba(92, 58, 49, 0.14);
    box-shadow: 0 2px 6px rgba(45, 27, 22, 0.08);
}
html[data-theme="dark"] .live-pill-opt {
    color: #b8aea7;
}
html[data-theme="dark"] .live-pill-opt:hover {
    color: #f5f0ec;
}
html[data-theme="dark"] .live-pill-opt[aria-pressed="true"] {
    background: #1b1817;
    color: #f5f0ec;
    border-color: rgba(201, 138, 107, 0.40);
    box-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
}

.live-css-footer {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 0.65rem;
    flex-wrap: wrap;
    padding: 0.75rem 1rem;
    background: var(--surface-subtle, #fcfaf8);
    border-top: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.10));
    flex-shrink: 0;
}
html[data-theme="dark"] .live-css-footer {
    background: #231f1d;
    border-top-color: rgba(245, 240, 236, 0.09);
}
.live-css-hint {
    font-size: 0.68rem;
    color: var(--text-secondary, #7b6158);
    font-weight: 600;
}
html[data-theme="dark"] .live-css-hint {
    color: #b8aea7;
}
.live-css-actions {
    display: inline-flex;
    align-items: center;
    gap: 0.5rem;
}
.live-css-btn-reset {
    padding: 0.45rem 0.78rem;
    border-radius: 10px;
    border: 1px solid var(--border-hairline, rgba(92, 58, 49, 0.18));
    background: #ffffff;
    color: var(--text-primary, #3f2822);
    font-size: 0.73rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
    transition: background-color 150ms ease, border-color 150ms ease;
}
.live-css-btn-reset:hover {
    background: #f8f5f2;
    border-color: rgba(92, 58, 49, 0.32);
}
html[data-theme="dark"] .live-css-btn-reset {
    background: #1b1817;
    color: #f5f0ec;
    border-color: rgba(245, 240, 236, 0.14);
}
html[data-theme="dark"] .live-css-btn-reset:hover {
    background: #2c2623;
}
.live-css-btn-save {
    padding: 0.45rem 0.92rem;
    border-radius: 10px;
    border: none;
    background: linear-gradient(135deg, #674238 0%, #5c3a31 55%, #462a23 100%);
    color: #ffffff;
    font-size: 0.73rem;
    font-weight: 700;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    box-shadow: 0 4px 12px -2px rgba(92, 58, 49, 0.28);
    transition: transform 150ms ease, box-shadow 150ms ease, opacity 150ms ease;
}
.live-css-btn-save:hover {
    transform: translateY(-1px);
    box-shadow: 0 8px 18px -4px rgba(70, 42, 35, 0.34);
}
html[data-theme="dark"] .live-css-btn-save {
    background: linear-gradient(135deg, #c98a6b 0%, #b57556 100%);
    color: #181210;
}
@media print {
    #enformasysLiveCssBtn,
    #enformasysLiveCssPanel {
        display: none !important;
    }
}
</style>

<!-- Discreet Floating Live Theme Trigger -->
<button id="enformasysLiveCssBtn"
        type="button"
        class="print:hidden"
        aria-haspopup="dialog"
        aria-expanded="false"
        aria-controls="enformasysLiveCssPanel"
        title="Open Live Theme &amp; Style Controller">
    <i class="fa-solid fa-wand-magic-sparkles" aria-hidden="true"></i>
    <span>Live Theme</span>
    <span class="live-css-dot" aria-hidden="true"></span>
</button>

<!-- Non-Blocking Visual Live Theme & Style Drawer -->
<aside id="enformasysLiveCssPanel"
       class="print:hidden"
       role="dialog"
       aria-label="Live Theme &amp; Style Controller"
       aria-hidden="true"
       data-ajax-url="<?php echo htmlspecialchars($__liveCssAjaxUrl, ENT_QUOTES, 'UTF-8'); ?>"
       data-css-href="<?php echo htmlspecialchars($__liveCssHrefBase, ENT_QUOTES, 'UTF-8'); ?>"
       data-csrf="<?php echo htmlspecialchars($__liveCssCsrf, ENT_QUOTES, 'UTF-8'); ?>"
       data-can-save="<?php echo $__liveCssIsAdmin ? '1' : '0'; ?>"
       data-initial-state="<?php echo htmlspecialchars(json_encode($__liveThemeState, JSON_UNESCAPED_SLASHES), ENT_QUOTES, 'UTF-8'); ?>">
    <div class="live-css-header">
        <div class="live-css-title">
            <i class="fa-solid fa-palette" style="color: var(--brand-primary, #5c3a31);" aria-hidden="true"></i>
            <span>Live Theme &amp; Style</span>
            <span id="enformasysLiveCssStatus" class="live-css-status">Saved</span>
        </div>
        <button id="enformasysLiveCssCloseBtn" type="button" class="live-css-close" aria-label="Close Live Theme &amp; Style Controller" title="Close (Esc)">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <div class="live-theme-body">
        <!-- 1. Quick Theme Presets -->
        <div>
            <div class="live-theme-section-label">
                <span>Quick Theme Presets</span>
                <span id="liveThemePresetReadout" class="live-theme-value-badge">One-Click</span>
            </div>
            <div class="live-preset-grid">
                <button type="button" class="live-preset-btn" data-theme-preset="seminary-burgundy" data-primary="#5c3a31" data-accent="#b8860b" aria-pressed="false">
                    <span class="live-preset-dots" aria-hidden="true">
                        <span class="live-preset-dot" style="background:#5c3a31;"></span>
                        <span class="live-preset-dot" style="background:#b8860b;"></span>
                    </span>
                    <span>
                        <span class="live-preset-name">Seminary Burgundy</span>
                        <span class="live-preset-sub">Default &middot; Gold Accent</span>
                    </span>
                </button>
                <button type="button" class="live-preset-btn" data-theme-preset="liturgical-gold" data-primary="#4a3228" data-accent="#c59b27" aria-pressed="false">
                    <span class="live-preset-dots" aria-hidden="true">
                        <span class="live-preset-dot" style="background:#4a3228;"></span>
                        <span class="live-preset-dot" style="background:#c59b27;"></span>
                    </span>
                    <span>
                        <span class="live-preset-name">Liturgical Gold</span>
                        <span class="live-preset-sub">Espresso &amp; Gold</span>
                    </span>
                </button>
                <button type="button" class="live-preset-btn" data-theme-preset="deep-forest" data-primary="#244638" data-accent="#a37e2c" aria-pressed="false">
                    <span class="live-preset-dots" aria-hidden="true">
                        <span class="live-preset-dot" style="background:#244638;"></span>
                        <span class="live-preset-dot" style="background:#a37e2c;"></span>
                    </span>
                    <span>
                        <span class="live-preset-name">Deep Forest</span>
                        <span class="live-preset-sub">Forest &amp; Ivory</span>
                    </span>
                </button>
                <button type="button" class="live-preset-btn" data-theme-preset="royal-navy" data-primary="#233858" data-accent="#b8860b" aria-pressed="false">
                    <span class="live-preset-dots" aria-hidden="true">
                        <span class="live-preset-dot" style="background:#233858;"></span>
                        <span class="live-preset-dot" style="background:#b8860b;"></span>
                    </span>
                    <span>
                        <span class="live-preset-name">Royal Navy</span>
                        <span class="live-preset-sub">Navy &amp; Bronze</span>
                    </span>
                </button>
            </div>
        </div>

        <!-- 2. Primary Brand Color Swatches & Color Picker -->
        <div>
            <div class="live-theme-section-label">
                <label for="enformasysThemeColorInput" style="margin:0;cursor:pointer;">Primary Brand Color</label>
                <span id="liveThemeColorHex" class="live-theme-value-badge">#5C3A31</span>
            </div>
            <div class="live-color-row">
                <div class="live-swatch-list" role="group" aria-label="Quick brand color swatches">
                    <button type="button" class="live-swatch-btn" data-color-swatch="#5c3a31" style="background:#5c3a31;" title="Seminary Burgundy (#5c3a31)" aria-label="Seminary Burgundy" aria-pressed="false"></button>
                    <button type="button" class="live-swatch-btn" data-color-swatch="#4a3228" style="background:#4a3228;" title="Deep Espresso (#4a3228)" aria-label="Deep Espresso" aria-pressed="false"></button>
                    <button type="button" class="live-swatch-btn" data-color-swatch="#244638" style="background:#244638;" title="Deep Forest (#244638)" aria-label="Deep Forest" aria-pressed="false"></button>
                    <button type="button" class="live-swatch-btn" data-color-swatch="#233858" style="background:#233858;" title="Royal Navy (#233858)" aria-label="Royal Navy" aria-pressed="false"></button>
                    <button type="button" class="live-swatch-btn" data-color-swatch="#6b2737" style="background:#6b2737;" title="Crimson Claret (#6b2737)" aria-label="Crimson Claret" aria-pressed="false"></button>
                    <button type="button" class="live-swatch-btn" data-color-swatch="#3d405b" style="background:#3d405b;" title="Slate Indigo (#3d405b)" aria-label="Slate Indigo" aria-pressed="false"></button>
                </div>
                <div class="live-picker-wrap">
                    <span style="font-size:0.68rem;font-weight:700;opacity:0.75;">Custom</span>
                    <input type="color" id="enformasysThemeColorInput" value="<?php echo htmlspecialchars($__liveThemeState['primary'], ENT_QUOTES, 'UTF-8'); ?>" aria-label="Custom primary brand color">
                </div>
            </div>
        </div>

        <!-- 3. Card Roundness -->
        <div>
            <div class="live-theme-section-label">
                <span>Card Roundness</span>
                <span id="liveThemeRadiusBadge" class="live-theme-value-badge">16px</span>
            </div>
            <div class="live-pill-row" role="group" aria-label="Card Corner Roundness">
                <button type="button" class="live-pill-opt" data-radius-opt="8" aria-pressed="false">Sharp 8px</button>
                <button type="button" class="live-pill-opt" data-radius-opt="16" aria-pressed="false">Balanced 16px</button>
                <button type="button" class="live-pill-opt" data-radius-opt="24" aria-pressed="false">Soft 24px</button>
            </div>
        </div>

        <!-- 4. Interface Spacing -->
        <div>
            <div class="live-theme-section-label">
                <span>Interface Spacing</span>
                <span id="liveThemeDensityBadge" class="live-theme-value-badge">Comfortable</span>
            </div>
            <div class="live-pill-row" role="group" aria-label="Interface Spacing Density">
                <button type="button" class="live-pill-opt" data-density-opt="compact" aria-pressed="false">Compact</button>
                <button type="button" class="live-pill-opt" data-density-opt="comfortable" aria-pressed="false">Comfortable</button>
                <button type="button" class="live-pill-opt" data-density-opt="spacious" aria-pressed="false">Spacious</button>
            </div>
        </div>

        <!-- 5. Font Scale -->
        <div>
            <div class="live-theme-section-label">
                <span>Text Size</span>
                <span id="liveThemeScaleBadge" class="live-theme-value-badge">100%</span>
            </div>
            <div class="live-pill-row" role="group" aria-label="Text Size Scale">
                <button type="button" class="live-pill-opt" data-scale-opt="95" aria-pressed="false">95%</button>
                <button type="button" class="live-pill-opt" data-scale-opt="100" aria-pressed="false">100% Default</button>
                <button type="button" class="live-pill-opt" data-scale-opt="105" aria-pressed="false">105%</button>
            </div>
        </div>
    </div>

    <div class="live-css-footer">
        <span id="enformasysLiveCssHint" class="live-css-hint">
            <?php echo $__liveCssIsAdmin ? 'Saves automatically to css/live.css' : 'Preview only (Admin required to save)'; ?>
        </span>
        <div class="live-css-actions">
            <button id="enformasysLiveCssResetBtn" type="button" class="live-css-btn-reset" title="Clear customizations and restore the default Pro Max theme">
                <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                <span>Reset to Default</span>
            </button>
            <?php if ($__liveCssIsAdmin): ?>
            <button id="enformasysLiveCssSaveBtn" type="button" class="live-css-btn-save" title="Save generated theme styles globally to css/live.css">
                <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                <span>Save Changes</span>
            </button>
            <?php endif; ?>
        </div>
    </div>
</aside>

<script>
(function () {
    if (window.__enformasysLiveCssInit) return;
    window.__enformasysLiveCssInit = true;

    var DEFAULT_STATE = {
        preset: 'seminary-burgundy',
        primary: '#5c3a31',
        accent: '#b8860b',
        radius: '16',
        density: 'comfortable',
        scale: '100'
    };

    var toggleBtn = document.getElementById('enformasysLiveCssBtn');
    var panel = document.getElementById('enformasysLiveCssPanel');
    var closeBtn = document.getElementById('enformasysLiveCssCloseBtn');
    var saveBtn = document.getElementById('enformasysLiveCssSaveBtn');
    var resetBtn = document.getElementById('enformasysLiveCssResetBtn');
    var statusBadge = document.getElementById('enformasysLiveCssStatus');
    var hintEl = document.getElementById('enformasysLiveCssHint');
    var colorInput = document.getElementById('enformasysThemeColorInput');
    var colorHexEl = document.getElementById('liveThemeColorHex');
    var radiusBadge = document.getElementById('liveThemeRadiusBadge');
    var densityBadge = document.getElementById('liveThemeDensityBadge');
    var scaleBadge = document.getElementById('liveThemeScaleBadge');

    if (!toggleBtn || !panel) return;

    var ajaxUrl = panel.getAttribute('data-ajax-url') || '';
    var cssHrefBase = panel.getAttribute('data-css-href') || '';
    var canSave = panel.getAttribute('data-can-save') === '1';

    var currentState = Object.assign({}, DEFAULT_STATE);
    try {
        var initAttr = panel.getAttribute('data-initial-state');
        if (initAttr) {
            var parsedInit = JSON.parse(initAttr);
            if (parsedInit && typeof parsedInit === 'object') {
                currentState = Object.assign({}, DEFAULT_STATE, parsedInit);
            }
        }
    } catch (_) {}
    var savedStateKey = JSON.stringify(currentState);

    function normalizeHex(hex) {
        var clean = String(hex || '').trim().toLowerCase();
        return /^#[0-9a-f]{6}$/.test(clean) ? clean : '#5c3a31';
    }

    function hexToRgb(hex) {
        var c = normalizeHex(hex).slice(1);
        return {
            r: parseInt(c.slice(0, 2), 16),
            g: parseInt(c.slice(2, 4), 16),
            b: parseInt(c.slice(4, 6), 16)
        };
    }

    function mixHex(hexA, hexB, weightB) {
        var a = hexToRgb(hexA);
        var b = hexToRgb(hexB);
        var w = Math.max(0, Math.min(1, weightB));
        var r = Math.round(a.r * (1 - w) + b.r * w);
        var g = Math.round(a.g * (1 - w) + b.g * w);
        var bl = Math.round(a.b * (1 - w) + b.b * w);
        return '#' + [r, g, bl].map(function (n) {
            return n.toString(16).padStart(2, '0');
        }).join('');
    }

    function relativeLuminance(hex) {
        var rgb = hexToRgb(hex);
        var ch = [rgb.r, rgb.g, rgb.b].map(function (v) {
            var s = v / 255;
            return s <= 0.03928 ? s / 12.92 : Math.pow((s + 0.055) / 1.055, 2.4);
        });
        return 0.2126 * ch[0] + 0.7152 * ch[1] + 0.0722 * ch[2];
    }

    function isDefaultState(st) {
        return normalizeHex(st.primary) === DEFAULT_STATE.primary
            && normalizeHex(st.accent) === DEFAULT_STATE.accent
            && String(st.radius) === DEFAULT_STATE.radius
            && String(st.density) === DEFAULT_STATE.density
            && String(st.scale) === DEFAULT_STATE.scale;
    }

    function compileThemeCss(st) {
        if (isDefaultState(st)) {
            return '';
        }

        var primary = normalizeHex(st.primary);
        var accent = normalizeHex(st.accent);
        var primaryHover = mixHex(primary, '#000000', 0.20);
        var primaryText = relativeLuminance(primary) > 0.42 ? '#181210' : '#ffffff';
        var darkPrimary = mixHex(primary, '#f5e8df', 0.45);
        var darkHover = mixHex(darkPrimary, '#ffffff', 0.14);
        var pRgb = hexToRgb(primary);
        var dpRgb = hexToRgb(darkPrimary);

        var rad = parseInt(st.radius, 10) || 16;
        var radMd = Math.max(6, Math.round(rad * 0.75));
        var radSm = Math.max(4, Math.round(rad * 0.5));
        var radXl = rad + 4;

        var rules = [];
        rules.push('/* EnformaSys Visual Theme Customizations */');

        if (primary !== DEFAULT_STATE.primary || accent !== DEFAULT_STATE.accent || String(st.radius) !== DEFAULT_STATE.radius) {
            rules.push(
                ':root {\n' +
                '  --brand-primary: ' + primary + ';\n' +
                '  --brand-primary-hover: ' + primaryHover + ';\n' +
                '  --brand-accent: ' + accent + ';\n' +
                '  --color-brown: ' + primary + ';\n' +
                '  --focus-ring: 0 0 0 3px rgba(' + pRgb.r + ', ' + pRgb.g + ', ' + pRgb.b + ', 0.16);\n' +
                '  --radius-sm: ' + radSm + 'px;\n' +
                '  --radius-md: ' + radMd + 'px;\n' +
                '  --radius-lg: ' + rad + 'px;\n' +
                '  --radius-bubble: ' + rad + 'px;\n' +
                '  --radius-xl: ' + radXl + 'px;\n' +
                '}'
            );

            rules.push(
                'html[data-theme="dark"] {\n' +
                '  --brand-primary: ' + darkPrimary + ';\n' +
                '  --brand-primary-hover: ' + darkHover + ';\n' +
                '  --brand-accent: ' + mixHex(accent, '#fde68a', 0.25) + ';\n' +
                '  --focus-ring: 0 0 0 3px rgba(' + dpRgb.r + ', ' + dpRgb.g + ', ' + dpRgb.b + ', 0.24);\n' +
                '}'
            );
        }

        if (primary !== DEFAULT_STATE.primary || accent !== DEFAULT_STATE.accent) {
            rules.push(
                '.btn-seminary-primary,\n' +
                '.action-btn-primary,\n' +
                '.btn-primary,\n' +
                '.capstone-btn-primary,\n' +
                '#appShell main button.bg-\\[\\#59443F\\],\n' +
                '#appShell main a.bg-\\[\\#59443F\\],\n' +
                '#appShell main button.bg-\\[\\#5c3a31\\],\n' +
                '#appShell main a.bg-\\[\\#5c3a31\\] {\n' +
                '  background: linear-gradient(135deg, var(--brand-primary) 0%, var(--brand-primary-hover) 100%) !important;\n' +
                '  color: ' + primaryText + ' !important;\n' +
                '}\n' +
                'html[data-theme="dark"] .btn-seminary-primary,\n' +
                'html[data-theme="dark"] .action-btn-primary,\n' +
                'html[data-theme="dark"] .btn-primary,\n' +
                'html[data-theme="dark"] .capstone-btn-primary {\n' +
                '  background: linear-gradient(135deg, var(--brand-primary) 0%, ' + mixHex(darkPrimary, '#000000', 0.12) + ' 100%) !important;\n' +
                '  color: #181210 !important;\n' +
                '}\n' +
                '.nav-item.active,\n' +
                'aside#sidebar nav a.active,\n' +
                '#appShell aside nav a.active {\n' +
                '  border-left-color: var(--brand-primary) !important;\n' +
                '}\n' +
                'body.student-portal-page #sidebarDrawer nav a.bg-\\[\\#E8C7C5\\] {\n' +
                '  border-left: 3px solid var(--brand-primary) !important;\n' +
                '}'
            );
        }

        if (String(st.radius) !== DEFAULT_STATE.radius) {
            rules.push(
                '#appShell .card:not(.soa-document):not(.soa-document-sheet),\n' +
                '#appShell .data-card:not(.soa-document-sheet),\n' +
                '#appShell .stat-card,\n' +
                '#appShell .minimal-card,\n' +
                '#appShell .bubble-card,\n' +
                '#appShell .bubble-card-lg,\n' +
                '#appShell .eval-summary-card,\n' +
                '#appShell main .rounded-2xl:not(.soa-document):not(.soa-document-sheet),\n' +
                '#appShell main .rounded-3xl:not(.soa-document):not(.soa-document-sheet),\n' +
                'body.student-portal-page #studentProfileWidget {\n' +
                '  border-radius: ' + rad + 'px !important;\n' +
                '}'
            );
        }

        if (st.density === 'compact') {
            rules.push(
                '#appShell .card:not(.soa-document-sheet),\n' +
                '#appShell .stat-card,\n' +
                '#appShell .eval-summary-card,\n' +
                '#appShell main .rounded-3xl.p-6,\n' +
                '#appShell main .rounded-2xl.p-6 {\n' +
                '  padding: 0.95rem 1.05rem !important;\n' +
                '}\n' +
                '#appShell main table:not(.soa-table) th,\n' +
                '#appShell main table:not(.soa-table) td {\n' +
                '  padding-top: 0.5rem !important;\n' +
                '  padding-bottom: 0.5rem !important;\n' +
                '}'
            );
        } else if (st.density === 'spacious') {
            rules.push(
                '#appShell .card:not(.soa-document-sheet),\n' +
                '#appShell .stat-card,\n' +
                '#appShell .eval-summary-card,\n' +
                '#appShell main .rounded-3xl.p-6,\n' +
                '#appShell main .rounded-2xl.p-6 {\n' +
                '  padding: 1.65rem 1.8rem !important;\n' +
                '}\n' +
                '#appShell main table:not(.soa-table) th,\n' +
                '#appShell main table:not(.soa-table) td {\n' +
                '  padding-top: 0.95rem !important;\n' +
                '  padding-bottom: 0.95rem !important;\n' +
                '}'
            );
        }

        if (String(st.scale) !== DEFAULT_STATE.scale) {
            var scaleVal = parseInt(st.scale, 10) || 100;
            rules.push(
                'html {\n' +
                '  font-size: ' + scaleVal + '% !important;\n' +
                '}'
            );
        }

        return rules.join('\n\n');
    }

    function ensurePreviewStyle() {
        var styleEl = document.getElementById('enformasys-live-css-preview');
        if (!styleEl) {
            styleEl = document.createElement('style');
            styleEl.id = 'enformasys-live-css-preview';
            document.head.appendChild(styleEl);
        }
        return styleEl;
    }

    function applyLivePreview(cssText) {
        var safeCss = String(cssText || '').replace(/<\s*\/\s*style/gi, '/* blocked */');
        ensurePreviewStyle().textContent = safeCss;
    }

    function refreshLiveLink(mtime) {
        var link = document.getElementById('enformasys-live-css-link');
        if (link && cssHrefBase) {
            link.href = cssHrefBase + '?v=' + String(mtime || Date.now());
        }
    }

    function syncControlsUI() {
        var primary = normalizeHex(currentState.primary);
        if (colorInput) colorInput.value = primary;
        if (colorHexEl) colorHexEl.textContent = primary.toUpperCase();
        if (radiusBadge) radiusBadge.textContent = currentState.radius + 'px';
        if (densityBadge) {
            densityBadge.textContent = currentState.density.charAt(0).toUpperCase() + currentState.density.slice(1);
        }
        if (scaleBadge) scaleBadge.textContent = currentState.scale + '%';

        panel.querySelectorAll('[data-theme-preset]').forEach(function (btn) {
            var active = btn.getAttribute('data-theme-preset') === currentState.preset
                && normalizeHex(btn.getAttribute('data-primary')) === primary;
            btn.setAttribute('aria-pressed', active ? 'true' : 'false');
        });

        panel.querySelectorAll('[data-color-swatch]').forEach(function (sw) {
            var match = normalizeHex(sw.getAttribute('data-color-swatch')) === primary;
            sw.setAttribute('aria-pressed', match ? 'true' : 'false');
        });

        panel.querySelectorAll('[data-radius-opt]').forEach(function (pill) {
            pill.setAttribute('aria-pressed', pill.getAttribute('data-radius-opt') === String(currentState.radius) ? 'true' : 'false');
        });

        panel.querySelectorAll('[data-density-opt]').forEach(function (pill) {
            pill.setAttribute('aria-pressed', pill.getAttribute('data-density-opt') === String(currentState.density) ? 'true' : 'false');
        });

        panel.querySelectorAll('[data-scale-opt]').forEach(function (pill) {
            pill.setAttribute('aria-pressed', pill.getAttribute('data-scale-opt') === String(currentState.scale) ? 'true' : 'false');
        });

        var dirty = JSON.stringify(currentState) !== savedStateKey;
        if (dirty) {
            toggleBtn.classList.add('has-unsaved');
            if (statusBadge) {
                statusBadge.textContent = 'Live Preview';
                statusBadge.classList.add('is-dirty');
            }
        } else {
            toggleBtn.classList.remove('has-unsaved');
            if (statusBadge) {
                statusBadge.textContent = isDefaultState(currentState) ? 'Default' : 'Saved';
                statusBadge.classList.remove('is-dirty');
            }
        }
    }

    function applyStateUpdate() {
        syncControlsUI();
        applyLivePreview(compileThemeCss(currentState));
    }

    function getCsrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        if (meta && meta.content) return meta.content;
        return panel.getAttribute('data-csrf') || '';
    }

    function notify(msg, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(msg, type || 'info', 3200);
        } else if (hintEl) {
            hintEl.textContent = msg;
        }
    }

    function openPanel() {
        panel.classList.add('is-open');
        panel.setAttribute('aria-hidden', 'false');
        toggleBtn.setAttribute('aria-expanded', 'true');
    }

    function closePanel() {
        panel.classList.remove('is-open');
        panel.setAttribute('aria-hidden', 'true');
        toggleBtn.setAttribute('aria-expanded', 'false');
    }

    toggleBtn.addEventListener('click', function () {
        if (panel.classList.contains('is-open')) closePanel();
        else openPanel();
    });
    if (closeBtn) closeBtn.addEventListener('click', closePanel);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && panel.classList.contains('is-open')) {
            closePanel();
        }
    });

    // Presets
    panel.querySelectorAll('[data-theme-preset]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            currentState.preset = btn.getAttribute('data-theme-preset') || 'seminary-burgundy';
            currentState.primary = normalizeHex(btn.getAttribute('data-primary'));
            currentState.accent = normalizeHex(btn.getAttribute('data-accent'));
            applyStateUpdate();
        });
    });

    // Quick Swatches
    panel.querySelectorAll('[data-color-swatch]').forEach(function (sw) {
        sw.addEventListener('click', function () {
            var chosen = normalizeHex(sw.getAttribute('data-color-swatch'));
            currentState.primary = chosen;
            var matchedPreset = panel.querySelector('[data-theme-preset][data-primary="' + chosen + '"]');
            if (matchedPreset) {
                currentState.preset = matchedPreset.getAttribute('data-theme-preset');
                currentState.accent = normalizeHex(matchedPreset.getAttribute('data-accent'));
            } else {
                currentState.preset = 'custom';
            }
            applyStateUpdate();
        });
    });

    // Native Color Input
    if (colorInput) {
        colorInput.addEventListener('input', function () {
            currentState.primary = normalizeHex(colorInput.value);
            currentState.preset = 'custom';
            applyStateUpdate();
        });
    }

    // Roundness Pills
    panel.querySelectorAll('[data-radius-opt]').forEach(function (pill) {
        pill.addEventListener('click', function () {
            currentState.radius = pill.getAttribute('data-radius-opt') || '16';
            applyStateUpdate();
        });
    });

    // Density Pills
    panel.querySelectorAll('[data-density-opt]').forEach(function (pill) {
        pill.addEventListener('click', function () {
            currentState.density = pill.getAttribute('data-density-opt') || 'comfortable';
            applyStateUpdate();
        });
    });

    // Text Size Pills
    panel.querySelectorAll('[data-scale-opt]').forEach(function (pill) {
        pill.addEventListener('click', function () {
            currentState.scale = pill.getAttribute('data-scale-opt') || '100';
            applyStateUpdate();
        });
    });

    async function persistLiveTheme(actionName, btnEl, busyLabel) {
        if (!ajaxUrl) return;
        var origHtml = btnEl ? btnEl.innerHTML : '';
        if (btnEl) {
            btnEl.disabled = true;
            btnEl.innerHTML = '<i class="fa-solid fa-circle-notch fa-spin" aria-hidden="true"></i><span>' + busyLabel + '</span>';
        }
        try {
            var fd = new FormData();
            fd.append('action', actionName);
            fd.append('csrf_token', getCsrfToken());
            if (actionName === 'save_live_css') {
                fd.append('css', compileThemeCss(currentState));
                fd.append('theme_config', JSON.stringify(currentState));
            }

            var res = await fetch(ajaxUrl + '?action=' + encodeURIComponent(actionName), {
                method: 'POST',
                body: fd,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-Token': getCsrfToken()
                }
            });
            var data = await res.json();
            if (!res.ok || !data || !data.ok) {
                throw new Error((data && data.error) ? data.error : 'Unable to save theme settings.');
            }

            if (actionName === 'reset_live_css') {
                currentState = Object.assign({}, DEFAULT_STATE);
            }
            savedStateKey = JSON.stringify(currentState);
            var prevEl = document.getElementById('enformasys-live-css-preview');
            if (prevEl) prevEl.textContent = '';

            refreshLiveLink(data.mtime || Date.now());
            syncControlsUI();
            notify(data.message || 'Live theme updated globally.', 'success');
        } catch (err) {
            notify(err && err.message ? err.message : 'Unable to save Live Theme.', 'error');
        } finally {
            if (btnEl) {
                btnEl.disabled = false;
                btnEl.innerHTML = origHtml;
            }
        }
    }

    if (saveBtn && canSave) {
        saveBtn.addEventListener('click', function () {
            persistLiveTheme('save_live_css', saveBtn, 'Saving...');
        });
    }

    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            if (canSave) {
                persistLiveTheme('reset_live_css', resetBtn, 'Resetting...');
            } else {
                currentState = Object.assign({}, DEFAULT_STATE);
                savedStateKey = JSON.stringify(currentState);
                var prevEl = document.getElementById('enformasys-live-css-preview');
                if (prevEl) prevEl.textContent = '';
                syncControlsUI();
                notify('Live theme preview reset to default.', 'info');
            }
        });
    }

    // Initialize controls to match saved css/live.css state on load
    syncControlsUI();

    try {
        var params = new URLSearchParams(window.location.search);
        if (params.get('live_css') === '1') {
            openPanel();
        }
    } catch (_) {}
})();
</script>
