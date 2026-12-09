<?php
/**
 * Silent Background Live CSS Watcher
 * Polls css/floating_theme.css modification timestamp when the tab is visible
 * and swaps the stylesheet link in place without reloading or losing state.
 */
if (defined('ENFORMASYS_LIVE_CSS_WATCHER_RENDERED')) {
    return;
}
if (!isset($_SESSION['user'])) {
    return;
}
define('ENFORMASYS_LIVE_CSS_WATCHER_RENDERED', true);
require_once __DIR__ . '/url.php';
$__cssVersionEndpoint = capstone_url('modules/ajax.php?action=css_version');
?>
<script>
(function () {
    if (window.__enformasysCssWatcherInit) return;
    window.__enformasysCssWatcherInit = true;

    var activeLink = document.getElementById('enformasys-floating-theme-link')
        || document.querySelector('link[rel="stylesheet"][href*="floating_theme.css"]');
    if (!activeLink || !activeLink.href) return;

    var endpoint = <?php echo json_encode($__cssVersionEndpoint); ?>;
    var baseHref = activeLink.href.split('?')[0];
    var mInit = activeLink.href.match(/[?&]v=(\d+)/);
    var currentVersion = mInit ? parseInt(mInit[1], 10) : 0;
    var inFlight = false;

    function swapStylesheet(nextVersion) {
        if (!activeLink || !activeLink.parentNode) return;
        var nextLink = document.createElement('link');
        nextLink.rel = 'stylesheet';
        nextLink.href = baseHref + '?v=' + String(nextVersion);
        nextLink.onload = function () {
            var oldLink = activeLink;
            nextLink.id = 'enformasys-floating-theme-link';
            activeLink = nextLink;
            currentVersion = nextVersion;
            if (oldLink && oldLink.parentNode) {
                oldLink.removeAttribute('id');
                oldLink.parentNode.removeChild(oldLink);
            }
            if (window.EnformaSysTheme && typeof window.EnformaSysTheme.syncCharts === 'function') {
                try { window.EnformaSysTheme.syncCharts(); } catch (_) {}
            }
        };
        nextLink.onerror = function () {
            if (nextLink.parentNode) nextLink.parentNode.removeChild(nextLink);
        };
        activeLink.parentNode.insertBefore(nextLink, activeLink.nextSibling);
    }

    async function checkCssVersion() {
        if (document.visibilityState !== 'visible' || inFlight) return;
        inFlight = true;
        try {
            var res = await fetch(endpoint + '&_=' + Date.now(), {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!res.ok) return;
            var data = await res.json();
            if (data && data.ok && typeof data.version === 'number' && data.version > 0 && data.version !== currentVersion) {
                swapStylesheet(data.version);
            }
        } catch (_) {
            // Silent ignore on transient network blips
        } finally {
            inFlight = false;
        }
    }

    setInterval(checkCssVersion, 4000);
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            checkCssVersion();
        }
    });
})();
</script>
