<?php
/* ════════════════════════════════════════════════════════════════════
   AthenianKey · Σελίδα «Coming soon» με κωδικό πρόσβασης
   ────────────────────────────────────────────────────────────────────
   • Όσο AK_GATE_ON = true, η αρχική δείχνει «Coming soon». Όποιος βάλει
     τον σωστό κωδικό βλέπει κανονικά το site (index.html) για 30 ημέρες.
   • ΓΙΑ ΤΟ ΑΝΟΙΓΜΑ ΤΟΥ SITE: AK_GATE_ON = false (ή στο .htaccess
     DirectoryIndex index.html και αφαίρεση του κανόνα για index.html).
   • ΚΩΔΙΚΟΙ: ένας για τον ιδιοκτήτη και ένας για κάθε συνεργάτη (AK_CODES).
     Νέος κωδικός: προσθήκη γραμμής με hash από
       php -r 'echo password_hash("ΝΕΟΣ", PASSWORD_BCRYPT);'
     Ακύρωση κωδικού: σβήσιμο της γραμμής του → όποιος μπήκε με αυτόν χάνει αμέσως την πρόσβαση.
     (οι κωδικοί δεν αποθηκεύονται πουθενά σε απλό κείμενο, μόνο ως hash).
   • Κάθε είσοδος καταγράφεται (ποιος κωδικός, πότε) στο www/atheniankey.com/.ak-gate/access.log
   ════════════════════════════════════════════════════════════════════ */
const AK_GATE_ON   = true;
const AK_CODES = [                // όνομα (για αναγνώριση/ακύρωση) => hash κωδικού
  'owner'     => '$2y$12$ObVG9HJdFkk.s805geRZvuxksRS6w3wpqyj3n3nFVr1bZ4jT4A5Ty',
  'partner-1' => '$2y$12$Ale/ej/fnU4qeJzWYhsrk.W9S26iJIBE9OPGWUZ0zAWVc1/tJQ.OK',
  'partner-2' => '$2y$12$9ugsADmZrWysV7vyg97RC.mFna852OsufiZRZWH.QAa/6vVUI6wye',
  'partner-3' => '$2y$12$68nOw5F5DBACjlKuqgdQ.ex2EsBqa.7vgdO9tnETftz1MPRbT3kae',
];
const AK_CODE_HASH = AK_CODES['owner'];
const AK_DAYS      = 30;          // πόσο «θυμάται» τον επισκέπτη
const AK_MAX_TRIES = 8;           // λάθος προσπάθειες ανά 15 λεπτά, μετά κλείδωμα
const AK_COOKIE    = 'ak_access';

function ak_dir() {               // ιδιωτικός φάκελος ΕΞΩ από το public_html
  $d = dirname(__DIR__) . '/.ak-gate';
  if (!is_dir($d)) @mkdir($d, 0700, true);
  return is_dir($d) && is_writable($d) ? $d : null;
}
function ak_secret() {
  $d = ak_dir();
  if ($d) {
    $f = "$d/secret";
    if (!is_file($f)) @file_put_contents($f, bin2hex(random_bytes(32)), LOCK_EX);
    $s = @file_get_contents($f);
    if ($s) return $s;
  }
  return hash('sha256', AK_CODE_HASH . __FILE__);
}
function ak_sign($exp, $who = '') { return hash_hmac('sha256', $who === '' ? "ak|$exp" : "ak|$exp|$who", ak_secret()); }
function ak_has_access() {
  $c = $_COOKIE[AK_COOKIE] ?? '';
  if (preg_match('/^(\d{10})\.([a-z0-9-]{1,40})\.([a-f0-9]{64})$/', $c, $m)) {         // νέα μορφή: λήξη.όνομα.υπογραφή
    return (int)$m[1] > time() && isset(AK_CODES[$m[2]]) && hash_equals(ak_sign($m[1], $m[2]), $m[3]);
  }
  if (preg_match('/^(\d{10})\.([a-f0-9]{64})$/', $c, $m)) {                             // παλιά μορφή (πριν τους πολλούς κωδικούς) = ιδιοκτήτης
    return (int)$m[1] > time() && hash_equals(ak_sign($m[1]), $m[2]);
  }
  return false;
}
function ak_match_code($code) {
  foreach (AK_CODES as $who => $hash) if (password_verify($code, $hash)) return $who;
  return null;
}
function ak_log_access($who) {
  $d = ak_dir(); if (!$d) return;
  @file_put_contents("$d/access.log", gmdate('Y-m-d H:i') . " UTC  $who\n", FILE_APPEND | LOCK_EX);
}
function ak_attempts_file() {
  $d = ak_dir(); if (!$d) return null;
  return "$d/try-" . substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . ak_secret()), 0, 24);
}
function ak_attempts() {
  $f = ak_attempts_file(); if (!$f || !is_file($f)) return [0, 0];
  [$n, $t] = array_map('intval', explode(':', (string)@file_get_contents($f)) + [0, 0]);
  return time() - $t > 900 ? [0, 0] : [$n, $t];
}
function ak_fail() {
  $f = ak_attempts_file(); if (!$f) return;
  [$n, $t] = ak_attempts();
  @file_put_contents($f, ($n + 1) . ':' . ($t ?: time()), LOCK_EX);
}

/* ── Κεφαλίδες ασφαλείας (ισχύουν ό,τι κι αν κάνει ο server με το .htaccess) ── */
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('X-Frame-Options: SAMEORIGIN');

/* Content-Security-Policy για τη σελίδα του site: επιτρέπονται ΜΟΝΟ τα δικά μας scripts
   (τα inline scripts ταυτοποιούνται με το hash τους τη στιγμή που σερβίρονται). Έτσι ένα
   ξένο script ή διαφήμιση που θα «φύτευε» κάποιος δεν εκτελείται στον browser. */
function ak_site_csp($html) {
  $hashes = [];
  if (preg_match_all('#<script(?![^>]*\bsrc=)[^>]*>(.*?)</script>#is', $html, $m)) {
    foreach ($m[1] as $js) $hashes[] = "'sha256-" . base64_encode(hash('sha256', $js, true)) . "'";
  }
  return implode('; ', [
    "default-src 'self'",
    "script-src 'self' " . implode(' ', array_unique($hashes)),
    "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
    "font-src 'self' https://fonts.gstatic.com",
    "img-src 'self' data: blob: https:",
    "media-src 'self' data: blob:",
    "connect-src 'self' https://*.supabase.co",
    "frame-src 'none'",
    "object-src 'none'",
    "base-uri 'none'",
    "form-action 'self'",
    "frame-ancestors 'self'",
    "upgrade-insecure-requests",
  ]);
}

// 1. Ανοιχτό site ή επισκέπτης με πρόσβαση → κανονική σελίδα
if (!AK_GATE_ON || ak_has_access()) {
  $page = dirname(__DIR__) . '/ak-site/index.html';           // εκτός public_html (βλ. deploy workflow)
  $html = (string)@file_get_contents(is_file($page) ? $page : __DIR__ . '/index.html');
  header('Content-Type: text/html; charset=utf-8');
  header('Content-Security-Policy: ' . ak_site_csp($html));
  echo $html;
  exit;
}

// 2. Υποβολή κωδικού
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
  [$n] = ak_attempts();
  $code = strtolower(trim((string)($_POST['code'] ?? '')));
  if ($n >= AK_MAX_TRIES) {
    $error = 'locked';
  } elseif ($code !== '' && strlen($code) < 100 && ($who = ak_match_code($code)) !== null) {
    $exp = (string)(time() + AK_DAYS * 86400);
    ak_log_access($who);
    setcookie(AK_COOKIE, "$exp.$who." . ak_sign($exp, $who), [
      'expires' => (int)$exp, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax',
    ]);
    $f = ak_attempts_file(); if ($f) @unlink($f);
    header('Location: /', true, 303);
    exit;
  } else {
    ak_fail(); usleep(400000);
    $error = 'wrong';
  }
}

// 3. Σελίδα «Coming soon»
http_response_code($error === 'locked' ? 429 : 200);
header('Content-Type: text/html; charset=utf-8');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('X-Frame-Options: DENY', true);
$msg = ['wrong' => 'Wrong code. Please try again.', 'locked' => 'Too many attempts. Please try again in 15 minutes.'][$error] ?? '';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<meta name="theme-color" content="#06204A">
<title>AthenianKey · Coming soon</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Marcellus&family=Hanken+Grotesk:wght@400;500;600&display=swap">
<style>
  :root {
    --bg-1: #06204A; --bg-2: #0A2E66; --bg-3: #0F4AA6;
    --ink: #EAF2FF; --muted: rgba(220, 234, 255, .68); --accent: #9FD2FF; --btn: #ffffff; --btn-ink: #0A2E66;
    --font-display: "Marcellus", Georgia, serif; --font-body: "Hanken Grotesk", system-ui, -apple-system, sans-serif;
  }
  * { box-sizing: border-box; }
  html, body { height: 100%; }
  body {
    margin: 0; color: var(--ink); font-family: var(--font-body); -webkit-font-smoothing: antialiased;
    background: linear-gradient(180deg, var(--bg-1) 0%, var(--bg-2) 52%, var(--bg-3) 100%); background-attachment: fixed;
    min-height: 100svh; display: grid; place-items: center; grid-template-columns: minmax(0, 26rem); justify-content: center; overflow-x: hidden;
    padding: max(1.5rem, env(safe-area-inset-top)) max(1rem, env(safe-area-inset-right)) max(1.5rem, env(safe-area-inset-bottom)) max(1rem, env(safe-area-inset-left));
  }
  .aurora { position: fixed; inset: -20%; pointer-events: none; z-index: 0; }
  .aurora i { position: absolute; border-radius: 50%; filter: blur(60px); opacity: .55; animation: drift 18s ease-in-out infinite alternate; }
  .aurora i:nth-child(1) { width: 60vmax; height: 60vmax; left: 45%; top: 5%; background: radial-gradient(circle, rgba(90,170,255,.45), transparent 65%); }
  .aurora i:nth-child(2) { width: 50vmax; height: 50vmax; left: -10%; top: 45%; background: radial-gradient(circle, rgba(40,120,230,.5), transparent 65%); animation-delay: -6s; }
  .aurora b { position: absolute; inset: 0; background: linear-gradient(115deg, transparent 42%, rgba(140,200,255,.07) 50%, transparent 58%); }
  @keyframes drift { to { transform: translate3d(-6%, 4%, 0) scale(1.08); } }
  main { position: relative; z-index: 1; width: 100%; max-width: 26rem; text-align: center; animation: rise 1s cubic-bezier(.2,.8,.2,1) both; }
  @keyframes rise { from { opacity: 0; transform: translateY(.8rem); } to { opacity: 1; transform: none; } }
  .logo { display: inline-flex; align-items: center; gap: .55rem; font-family: var(--font-display); font-size: 1.35rem; letter-spacing: .01em; }
  .logo svg { width: 1.5rem; height: 1.5rem; color: var(--accent); }
  .logo span b { font-weight: 400; color: var(--accent); }
  h1 { font-family: var(--font-display); font-weight: 400; font-size: clamp(2.6rem, 12vw, 3.6rem); line-height: 1.02; margin: 2.2rem 0 .9rem; letter-spacing: .005em; }
  .sub { margin: 0; color: var(--muted); font-size: .98rem; line-height: 1.5; text-wrap: balance; }
  .places { margin: 1rem 0 0; font-size: .68rem; letter-spacing: .18em; text-transform: uppercase; color: var(--muted); font-weight: 600; }
  .card {
    margin-top: 2.4rem; padding: 1.4rem 1.2rem 1.25rem; border-radius: 1.8rem; text-align: left;
    background: rgba(255,255,255,.08); border: 1px solid rgba(255,255,255,.22);
    box-shadow: inset 0 1px 1px rgba(255,255,255,.35), 0 1.2rem 2.6rem -1rem rgba(0,10,40,.6);
    -webkit-backdrop-filter: blur(20px) saturate(160%); backdrop-filter: blur(20px) saturate(160%);
  }
  label { display: block; font-size: .7rem; letter-spacing: .16em; text-transform: uppercase; font-weight: 600; color: var(--muted); margin: 0 0 .6rem .3rem; }
  .row { display: flex; gap: .5rem; }
  input {
    flex: 1; min-width: 0; height: 3.1rem; padding: 0 1.1rem; border-radius: 999px; font: inherit; font-size: 1rem; color: var(--ink);
    background: rgba(0,20,60,.35); border: 1px solid rgba(255,255,255,.2); outline: none; letter-spacing: .04em;
    transition: border-color .2s, box-shadow .2s;
  }
  input::placeholder { color: rgba(220,234,255,.45); letter-spacing: 0; }
  input:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(159,210,255,.25); }
  button {
    height: 3.1rem; padding: 0 1.25rem; border: 0; border-radius: 999px; font: inherit; font-weight: 600; font-size: .95rem;
    background: var(--btn); color: var(--btn-ink); cursor: pointer; display: inline-flex; align-items: center; gap: .4rem;
    box-shadow: 0 .6rem 1.4rem -.5rem rgba(0,10,40,.6); transition: transform .15s;
  }
  button:active { transform: scale(.97); }
  button svg { width: 1rem; height: 1rem; }
  .err { margin: .8rem 0 0 .3rem; font-size: .85rem; color: #FFC9C9; }
  .card.shake { animation: shake .45s cubic-bezier(.36,.07,.19,.97); }
  @keyframes shake { 20%, 60% { transform: translateX(-6px); } 40%, 80% { transform: translateX(6px); } }
  .note { margin: 1.4rem 0 0; font-size: .8rem; color: var(--muted); }
  @media (prefers-reduced-motion: reduce) { * { animation: none !important; } }
</style>
</head>
<body>
<div class="aurora" aria-hidden="true"><i></i><i></i><b></b></div>
<main>
  <div class="logo"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round"><circle cx="8" cy="12" r="4.2"/><path d="M12.2 12H21M17.5 12v3M20 12v2.2"/></svg><span>Athenian<b>Key</b></span></div>
  <h1>Coming soon</h1>
  <p class="sub">Private concierge in Greece.<br>Transfers, yachts, villas and tables,<br>arranged for you.</p>
  <p class="places">Athens · Zakynthos · Crete</p>

  <form class="card<?= $msg ? ' shake' : '' ?>" method="post" action="/" autocomplete="off">
    <label for="code">Private preview</label>
    <div class="row">
      <input id="code" name="code" type="password" placeholder="Access code" autocapitalize="none" autocorrect="off" spellcheck="false" required <?= $msg ? 'autofocus' : '' ?>>
      <button type="submit">Enter <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
    </div>
    <?php if ($msg): ?><p class="err" role="alert"><?= htmlspecialchars($msg) ?></p><?php endif; ?>
  </form>
  <p class="note">Σύντομα κοντά σας.</p>
</main>
</body>
</html>
