<?php
require_once __DIR__ . '/includes/session_fix.php';
require_once __DIR__ . '/includes/url.php';
require_once __DIR__ . '/includes/seo_meta.php';

http_response_code(404);

$isLoggedIn = !empty($_SESSION['user']);
$primaryHref = $isLoggedIn ? capstone_url('index.php') : capstone_url('login.php');
$primaryLabel = $isLoggedIn ? 'Return to Dashboard' : 'Back to Login';
$logoUrl = capstone_url('assets/LOGO%20(2).jpg');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light">
    <script>
    (function(){try{if(localStorage.getItem('enformasys_theme')==='dark'){document.documentElement.setAttribute('data-theme','dark');var m=document.querySelector('meta[name="color-scheme"]');if(m)m.setAttribute('content','dark');}}catch(e){}})();
    </script>
    <title>404 Page Not Found - EnformaSys | Littleway College Seminary</title>
<?php
enformasys_render_head_meta([
    'title' => '404 Page Not Found — EnformaSys',
    'description' => 'The requested page could not be found on the EnformaSys seminary portal.',
    'robots' => 'noindex, nofollow',
]);
?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        :root {
            --bg-canvas: #f8f5f2;
            --surface-card: #ffffff;
            --surface-subtle: #fcfaf8;
            --text-primary: #2b1e1a;
            --text-secondary: #6e5a53;
            --brand-primary: #5c3a31;
            --brand-primary-hover: #462a23;
            --brand-accent: #b8860b;
            --border-hairline: rgba(92, 58, 49, 0.12);
            --shadow-card: 0 18px 40px -12px rgba(45, 27, 22, 0.10);
        }
        html[data-theme="dark"] {
            --bg-canvas: #12100f;
            --surface-card: #1b1817;
            --surface-subtle: #231f1d;
            --text-primary: #f5f0ec;
            --text-secondary: #b8aea7;
            --brand-primary: #c98a6b;
            --brand-primary-hover: #d89b7d;
            --brand-accent: #e0a943;
            --border-hairline: rgba(245, 240, 236, 0.10);
            --shadow-card: 0 24px 48px -12px rgba(0, 0, 0, 0.50);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: var(--bg-canvas);
            color: var(--text-primary);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            -webkit-font-smoothing: antialiased;
        }
        .card {
            width: 100%;
            max-width: 500px;
            background: var(--surface-card);
            border: 1px solid var(--border-hairline);
            border-radius: 20px;
            padding: 2.5rem 2rem;
            text-align: center;
            box-shadow: var(--shadow-card);
        }
        .crest {
            width: 68px;
            height: 68px;
            border-radius: 16px;
            object-fit: cover;
            margin: 0 auto 1.25rem;
            display: block;
            border: 1px solid var(--border-hairline);
        }
        .code-pill {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.3rem 0.85rem;
            border-radius: 9999px;
            font-size: 0.72rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            background: rgba(184, 134, 11, 0.12);
            color: var(--brand-accent);
            margin-bottom: 0.85rem;
        }
        h1 {
            margin: 0 0 0.65rem;
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
            font-size: 1.65rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        p {
            margin: 0 0 1.75rem;
            font-size: 0.92rem;
            line-height: 1.6;
            color: var(--text-secondary);
        }
        .actions {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            gap: 0.75rem;
        }
        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 44px;
            padding: 0.65rem 1.4rem;
            border-radius: 9999px;
            background: var(--brand-primary);
            color: #ffffff;
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 700;
            transition: transform 0.15s ease, background-color 0.15s ease;
        }
        html[data-theme="dark"] .btn-primary {
            color: #181210;
        }
        .btn-primary:hover {
            background: var(--brand-primary-hover);
            transform: translateY(-1px);
        }
        .btn-ghost {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.5rem;
            min-height: 44px;
            padding: 0.65rem 1.25rem;
            border-radius: 9999px;
            background: var(--surface-subtle);
            border: 1px solid var(--border-hairline);
            color: var(--text-primary);
            text-decoration: none;
            font-size: 0.875rem;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.15s ease;
        }
        .btn-ghost:hover {
            border-color: var(--brand-primary);
        }
    </style>
</head>
<body>
    <main class="card" role="main">
        <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Littleway College Seminary Crest" class="crest">
        <div class="code-pill"><i class="fa-solid fa-compass" aria-hidden="true"></i> Error 404</div>
        <h1>Page Not Found</h1>
        <p>The page or resource you requested does not exist, may have been moved, or is no longer available on the EnformaSys portal.</p>
        <div class="actions">
            <a href="<?php echo htmlspecialchars($primaryHref, ENT_QUOTES, 'UTF-8'); ?>" class="btn-primary">
                <i class="fa-solid fa-house" aria-hidden="true"></i>
                <span><?php echo htmlspecialchars($primaryLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            </a>
            <button type="button" class="btn-ghost" onclick="history.back()">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                <span>Go Back</span>
            </button>
        </div>
    </main>
</body>
</html>
