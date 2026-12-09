<?php
require_once __DIR__ . '/includes/session_fix.php';
require_once __DIR__ . '/includes/url.php';
require_once __DIR__ . '/includes/seo_meta.php';

$isLoggedIn = !empty($_SESSION['user']);
$backHref = $isLoggedIn ? capstone_url('index.php') : capstone_url('login.php');
$backLabel = $isLoggedIn ? 'Back to Dashboard' : 'Back to Login';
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
    <title>Privacy Policy - EnformaSys | Littleway College Seminary</title>
<?php
enformasys_render_head_meta([
    'title' => 'Privacy Policy — EnformaSys | Littleway College Seminary',
    'description' => 'Learn how EnformaSys and Littleway College Seminary collect, safeguard, and govern seminarian academic, formation, and financial records.',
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
            --text-secondary: #68554e;
            --brand-primary: #5c3a31;
            --brand-primary-hover: #462a23;
            --brand-accent: #b8860b;
            --border-hairline: rgba(92, 58, 49, 0.12);
            --shadow-card: 0 12px 32px -10px rgba(45, 27, 22, 0.08);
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
            --shadow-card: 0 18px 36px -12px rgba(0, 0, 0, 0.45);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            background: var(--bg-canvas);
            color: var(--text-primary);
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
            line-height: 1.65;
            padding: 1.5rem 1rem 3rem;
        }
        .container {
            max-width: 820px;
            margin: 0 auto;
        }
        .topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 1.25rem;
        }
        .brand {
            display: inline-flex;
            align-items: center;
            gap: 0.75rem;
            text-decoration: none;
            color: var(--text-primary);
        }
        .brand img {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            object-fit: cover;
            border: 1px solid var(--border-hairline);
        }
        .brand-title {
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
            font-weight: 800;
            font-size: 1rem;
            letter-spacing: -0.01em;
        }
        .brand-sub {
            font-size: 0.72rem;
            color: var(--text-secondary);
            display: block;
        }
        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            min-height: 40px;
            padding: 0.45rem 1rem;
            border-radius: 9999px;
            border: 1px solid var(--border-hairline);
            background: var(--surface-card);
            color: var(--text-primary);
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 600;
        }
        .back-btn:hover {
            border-color: var(--brand-primary);
        }
        .doc-card {
            background: var(--surface-card);
            border: 1px solid var(--border-hairline);
            border-radius: 20px;
            padding: 2rem;
            box-shadow: var(--shadow-card);
        }
        .kicker {
            font-size: 0.7rem;
            font-weight: 800;
            letter-spacing: 0.08em;
            text-transform: uppercase;
            color: var(--brand-accent);
            margin-bottom: 0.35rem;
        }
        h1 {
            margin: 0 0 0.4rem;
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
            font-size: 1.75rem;
            font-weight: 800;
            letter-spacing: -0.02em;
        }
        .meta {
            font-size: 0.82rem;
            color: var(--text-secondary);
            margin-bottom: 1.5rem;
            padding-bottom: 1.25rem;
            border-bottom: 1px solid var(--border-hairline);
        }
        h2 {
            margin: 1.65rem 0 0.5rem;
            font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--text-primary);
        }
        p, li {
            font-size: 0.92rem;
            color: var(--text-secondary);
        }
        ul {
            padding-left: 1.25rem;
            margin: 0.45rem 0 0.85rem;
        }
        li { margin-bottom: 0.35rem; }
        .notice-box {
            background: var(--surface-subtle);
            border: 1px solid var(--border-hairline);
            border-left: 4px solid var(--brand-primary);
            border-radius: 12px;
            padding: 0.95rem 1.1rem;
            margin: 1.25rem 0;
            font-size: 0.87rem;
            color: var(--text-primary);
        }
        .footer-links {
            margin-top: 1.75rem;
            padding-top: 1.25rem;
            border-top: 1px solid var(--border-hairline);
            display: flex;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 0.75rem;
            font-size: 0.82rem;
            color: var(--text-secondary);
        }
        .footer-links a {
            color: var(--brand-primary);
            font-weight: 600;
            text-decoration: none;
        }
        .footer-links a:hover { text-decoration: underline; }
        @media (max-width: 600px) {
            .doc-card { padding: 1.35rem 1.15rem; border-radius: 16px; }
            h1 { font-size: 1.4rem; }
        }
    </style>
</head>
<body>
    <div class="container">
        <header class="topbar">
            <a href="<?php echo htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8'); ?>" class="brand">
                <img src="<?php echo htmlspecialchars($logoUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Littleway College Seminary Crest">
                <span>
                    <span class="brand-title">EnformaSys</span>
                    <span class="brand-sub">Littleway College Seminary</span>
                </span>
            </a>
            <a href="<?php echo htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8'); ?>" class="back-btn">
                <i class="fa-solid fa-arrow-left" aria-hidden="true"></i>
                <span><?php echo htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8'); ?></span>
            </a>
        </header>

        <main class="doc-card">
            <div class="kicker">Data Privacy Notice</div>
            <h1>Privacy Policy</h1>
            <div class="meta">Littleway College Seminary &middot; EnformaSys Seminary Portal &middot; Effective Academic Year 2026–2027</div>

            <div class="notice-box">
                Littleway College Seminary respects your privacy and safeguards personal, academic, formation, and financial records in accordance with the <strong>Philippine Data Privacy Act of 2012 (Republic Act No. 10173)</strong> and institutional seminary confidentiality standards.
            </div>

            <h2>1. Information We Collect</h2>
            <p>EnformaSys collects and maintains only the information necessary for seminary administration, holistic formation, and student services:</p>
            <ul>
                <li><strong>Account &amp; Profile Records:</strong> Full name, student number, year level, formation stage, username, contact information, profile photograph, and linked email address used for password recovery (OTP verification).</li>
                <li><strong>Academic Records:</strong> Subject enrollments, class timetables, Prelim/Midterm/Final term grades, weighted general averages, and academic standing.</li>
                <li><strong>Holistic Formation Evaluations:</strong> Authorized assessments conducted across the Academic, Spiritual, Human, and Pastoral pillars by assigned formators.</li>
                <li><strong>Financial &amp; Lodging Records:</strong> Assessed seminary fees, lodging charges, official payment receipts, and Statements of Account (SOA).</li>
                <li><strong>Security &amp; Audit Logs:</strong> Sign-in timestamps, IP addresses for brute-force protection, password reset events, and administrative action logs.</li>
            </ul>

            <h2>2. How Your Information Is Used &amp; Protected</h2>
            <ul>
                <li><strong>Role-Based Confidentiality:</strong> Access is strictly compartmentalized by seminary role (Rector, Dean, Registrar, Cashier, assigned Formators, and Seminarian). Detailed questionnaire items in formation evaluations remain confidential to authorized formators and administrators.</li>
                <li><strong>Security Safeguards:</strong> Passwords and 6-digit email verification codes are stored using one-way cryptographic hashes (<code>password_hash</code>), forms are protected against CSRF, and production traffic is secured over HTTPS.</li>
                <li><strong>No Commercial Sharing:</strong> Personal records are never sold, rented, or disclosed to external advertisers or unauthorized third parties.</li>
            </ul>

            <h2>3. Cookies &amp; Local Browser Storage</h2>
            <p>EnformaSys does <strong>not</strong> use third-party advertising or cross-site tracking cookies. The portal uses only:</p>
            <ul>
                <li><strong>Strictly Necessary Session Cookie (<code>PHPSESSID</code>):</strong> Configured with <code>HttpOnly</code> and <code>SameSite=Strict</code> solely to keep you securely signed in and validate CSRF tokens.</li>
                <li><strong>Browser Local Storage:</strong> Used optionally on your device to remember your Light/Dark Mode display preference (<code>enformasys_theme</code>) and, if you check "Remember me", your login username.</li>
            </ul>

            <h2>4. Data Accuracy, Access &amp; Inquiries</h2>
            <p>Seminarians may view their authorized academic, schedule, and financial records inside the portal and request corrections or report privacy concerns through the <strong>Office of the Registrar</strong> or the <strong>EnformaSys System Administrator</strong> at Littleway College Seminary.</p>

            <div class="footer-links">
                <span>&copy; <?php echo date('Y'); ?> Littleway College Seminary</span>
                <span>
                    <a href="<?php echo htmlspecialchars(capstone_url('terms.php'), ENT_QUOTES, 'UTF-8'); ?>">Terms of Use</a>
                    &nbsp;&middot;&nbsp;
                    <a href="<?php echo htmlspecialchars($backHref, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8'); ?></a>
                </span>
            </div>
        </main>
    </div>
</body>
</html>
