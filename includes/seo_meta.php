<?php
/**
 * Shared Head Metadata, Favicon, and Open Graph / Social Preview Helper for EnformaSys
 */
if (!function_exists('enformasys_absolute_asset_url')) {
    function enformasys_absolute_asset_url(string $relativePath): string
    {
        require_once __DIR__ . '/url.php';
        $rel = capstone_url(ltrim($relativePath, '/'));
        if (preg_match('#^https?://#i', $rel)) {
            return $rel;
        }
        $appUrl = function_exists('enformasys_env') ? trim((string)enformasys_env('APP_URL', '')) : '';
        if ($appUrl !== '' && preg_match('#^https?://#i', $appUrl)) {
            $parsed = @parse_url($appUrl);
            if (is_array($parsed) && !empty($parsed['scheme']) && !empty($parsed['host'])) {
                $origin = $parsed['scheme'] . '://' . $parsed['host'] . (!empty($parsed['port']) ? ':' . (int)$parsed['port'] : '');
                return rtrim($origin, '/') . '/' . ltrim($rel, '/');
            }
        }
        $isHttps = function_exists('enformasys_is_https_request') ? enformasys_is_https_request() : false;
        $scheme = $isHttps ? 'https' : 'http';
        $host = trim((string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return $scheme . '://' . $host . '/' . ltrim($rel, '/');
    }
}

if (!function_exists('enformasys_render_head_meta')) {
    /**
     * Emit meta description, theme-color, favicon links, and Open Graph / Twitter preview tags.
     *
     * @param array{title?:string,description?:string,robots?:string} $opts
     */
    function enformasys_render_head_meta(array $opts = []): void
    {
        require_once __DIR__ . '/url.php';
        $title = trim((string)($opts['title'] ?? 'EnformaSys — Littleway College Seminary'));
        $description = trim((string)($opts['description'] ?? 'EnformaSys is the official seminary formation, academic records, student accounts, and scheduling portal of Littleway College Seminary.'));
        $robots = trim((string)($opts['robots'] ?? ''));

        $rootDir = dirname(__DIR__);
        $ver = static function (string $rel) use ($rootDir): string {
            $ts = (int)@filemtime($rootDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
            return $ts > 0 ? ('?v=' . $ts) : '';
        };

        $favIco = capstone_url('favicon.ico') . $ver('favicon.ico');
        $favPng = capstone_url('assets/favicon-32x32.png') . $ver('assets/favicon-32x32.png');
        $appleIcon = capstone_url('assets/apple-touch-icon.png') . $ver('assets/apple-touch-icon.png');
        $ogImgAbs = enformasys_absolute_asset_url('assets/og-preview.jpg') . $ver('assets/og-preview.jpg');

        $h = static function (string $s): string {
            return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        };

        echo '    <meta name="description" content="' . $h($description) . '">' . "\n";
        if ($robots !== '') {
            echo '    <meta name="robots" content="' . $h($robots) . '">' . "\n";
        }
        echo '    <meta name="theme-color" content="#5c3a31">' . "\n";
        echo '    <link rel="icon" type="image/png" sizes="32x32" href="' . $h($favPng) . '">' . "\n";
        echo '    <link rel="shortcut icon" href="' . $h($favIco) . '">' . "\n";
        echo '    <link rel="icon" href="' . $h($favIco) . '" sizes="any">' . "\n";
        echo '    <link rel="apple-touch-icon" sizes="180x180" href="' . $h($appleIcon) . '">' . "\n";
        echo '    <meta property="og:type" content="website">' . "\n";
        echo '    <meta property="og:site_name" content="EnformaSys — Littleway College Seminary">' . "\n";
        echo '    <meta property="og:title" content="' . $h($title) . '">' . "\n";
        echo '    <meta property="og:description" content="' . $h($description) . '">' . "\n";
        echo '    <meta property="og:image" content="' . $h($ogImgAbs) . '">' . "\n";
        echo '    <meta property="og:image:width" content="1200">' . "\n";
        echo '    <meta property="og:image:height" content="630">' . "\n";
        echo '    <meta name="twitter:card" content="summary_large_image">' . "\n";
        echo '    <meta name="twitter:title" content="' . $h($title) . '">' . "\n";
        echo '    <meta name="twitter:description" content="' . $h($description) . '">' . "\n";
        echo '    <meta name="twitter:image" content="' . $h($ogImgAbs) . '">' . "\n";
    }
}
