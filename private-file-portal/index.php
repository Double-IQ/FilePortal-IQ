<?php
declare(strict_types=1);

/*
 * BTM-SA Private File Portal
 * Place this folder on a PHP-enabled Apache/cPanel server.
 * Put downloadable files in ./files/
 */

const FILES_DIR = __DIR__ . '/files';
const AUTH_FILE = __DIR__ . '/.portal-auth.php';
const DATA_DIR = __DIR__ . '/data';
const ACTIVITY_LOG = DATA_DIR . '/activity.jsonl';
const MAX_PASSWORD_LENGTH = 200;

$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

if (!isset($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

function e(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function isAuthenticated(): bool {
    return !empty($_SESSION['portal_authenticated']);
}

function authHash(): ?string {
    if (!is_file(AUTH_FILE)) {
        return null;
    }
    $hash = require AUTH_FILE;
    return is_string($hash) ? $hash : null;
}

function validCsrf(): bool {
    return isset($_POST['csrf'], $_SESSION['csrf'])
        && hash_equals((string)$_SESSION['csrf'], (string)$_POST['csrf']);
}

function safeFilePath(string $name): ?string {
    if ($name === '' || $name !== basename($name) || str_contains($name, "\0")) {
        return null;
    }
    $root = realpath(FILES_DIR);
    $path = realpath(FILES_DIR . DIRECTORY_SEPARATOR . $name);
    if ($root === false || $path === false || !is_file($path) || is_link(FILES_DIR . DIRECTORY_SEPARATOR . $name)) {
        return null;
    }
    if (dirname($path) !== $root) {
        return null;
    }
    return $path;
}

function mimeType(string $path): string {
    if (class_exists('finfo')) {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $type = $finfo->file($path);
        if (is_string($type) && $type !== '') return $type;
    }
    return 'application/octet-stream';
}

function displaySize(int $bytes): string {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $size = (float)$bytes;
    $i = 0;
    while ($size >= 1024 && $i < count($units) - 1) {
        $size /= 1024;
        $i++;
    }
    return ($i === 0 ? (string)$bytes : number_format($size, 1)) . ' ' . $units[$i];
}

function fileIcon(string $name, string $mime): string {
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if ($mime === 'application/pdf' || $ext === 'pdf') return 'PDF';
    if (str_starts_with($mime, 'image/')) return 'IMG';
    if (str_starts_with($mime, 'video/')) return 'VID';
    if (str_starts_with($mime, 'audio/')) return 'AUD';
    if (in_array($ext, ['zip','rar','7z','tar','gz'], true)) return 'ZIP';
    if (in_array($ext, ['doc','docx','odt'], true)) return 'DOC';
    if (in_array($ext, ['xls','xlsx','csv'], true)) return 'XLS';
    if (in_array($ext, ['txt','log','md'], true)) return 'TXT';
    return 'FILE';
}

function safeDownloadName(string $name): string {
    return str_replace(["\r", "\n", '"'], '', $name);
}

function logActivity(string $name, string $action, int $bytes, ?int $durationMs = null, ?int $bytesSent = null): void {
    if (!is_dir(DATA_DIR)) { @mkdir(DATA_DIR, 0750, true); }
    if (!is_dir(DATA_DIR) || !is_writable(DATA_DIR)) return;
    $record = ['at' => gmdate('c'), 'file' => $name, 'action' => $action, 'bytes' => $bytes];
    if ($durationMs !== null) $record['duration_ms'] = max(0, $durationMs);
    if ($bytesSent !== null) $record['bytes_sent'] = max(0, $bytesSent);
    $line = json_encode($record, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($line !== false) { @file_put_contents(ACTIVITY_LOG, $line . "\n", FILE_APPEND | LOCK_EX); }
}

// First-time setup: the first visitor creates the portal password.
$setupMode = !is_file(AUTH_FILE);
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['set_password'])) {
    if (!$setupMode) {
        $error = 'The portal has already been configured. Please sign in.';
    } elseif (!validCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $password = (string)($_POST['password'] ?? '');
        $confirm = (string)($_POST['confirm_password'] ?? '');
        if (strlen($password) < 6 || strlen($password) > MAX_PASSWORD_LENGTH || !preg_match('/[0-9]/', $password)) {
            $error = 'Choose a password of at least 6 characters and include at least one number.';
        } elseif (!hash_equals($password, $confirm)) {
            $error = 'The passwords do not match.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $content = "<?php\n// Private portal password hash. Do not edit manually.\nreturn " . var_export($hash, true) . ";\n";
            $written = @file_put_contents(AUTH_FILE, $content, LOCK_EX);
            if ($written === false) {
                $error = 'Could not save the password. Check that this folder is writable by PHP.';
            } else {
                @chmod(AUTH_FILE, 0600);
                session_regenerate_id(true);
                $_SESSION['portal_authenticated'] = true;
                header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
                exit;
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    if (!isAuthenticated()) {
        $error = 'Please sign in before changing the password.';
    } elseif (!validCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $current = (string)($_POST['current_password'] ?? '');
        $new = (string)($_POST['new_password'] ?? '');
        $confirm = (string)($_POST['confirm_new_password'] ?? '');
        $hash = authHash();
        if ($hash === null || !password_verify($current, $hash)) {
            $error = 'Your current password is incorrect.';
        } elseif (strlen($new) < 6 || strlen($new) > MAX_PASSWORD_LENGTH || !preg_match('/[0-9]/', $new)) {
            $error = 'Choose a new password of at least 6 characters and include at least one number.';
        } elseif (!hash_equals($new, $confirm)) {
            $error = 'The new passwords do not match.';
        } elseif (hash_equals($current, $new)) {
            $error = 'Your new password must be different from the current password.';
        } else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);
            $content = "<?php\n// Private portal password hash. Do not edit manually.\nreturn " . var_export($newHash, true) . ";\n";
            $written = @file_put_contents(AUTH_FILE, $content, LOCK_EX);
            if ($written === false) {
                $error = 'Could not update the password. Check that this folder is writable by PHP.';
            } else {
                @chmod(AUTH_FILE, 0600);
                session_regenerate_id(true);
                $success = 'Your password has been changed successfully.';
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login'])) {
    if (!validCsrf()) {
        $error = 'Your session expired. Please refresh and try again.';
    } else {
        $hash = authHash();
        $password = (string)($_POST['password'] ?? '');
        if ($hash !== null && password_verify($password, $hash)) {
            session_regenerate_id(true);
            $_SESSION['portal_authenticated'] = true;
            header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
            exit;
        }
        $error = 'Incorrect password. Please try again.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['logout'])) {
    if (validCsrf()) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], '', $params['secure'], $params['httponly']);
        }
        session_destroy();
    }
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// All file access is routed through this script after authentication.
if (isAuthenticated() && isset($_GET['action'], $_GET['file'])) {
    $name = (string)$_GET['file'];
    $path = safeFilePath($name);
    if ($path === null) {
        http_response_code(404);
        exit('File not found.');
    }

    $mime = mimeType($path);
    $action = (string)$_GET['action'];
    $inlineTypes = [
        'application/pdf',
        'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif',
        'text/plain', 'text/csv',
    ];

    if ($action === 'view') {
        if (!in_array($mime, $inlineTypes, true)) {
            http_response_code(415);
            exit('Preview is not available for this file type. Please download it instead.');
        }
        logActivity($name, 'view', (int)filesize($path));
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($path));
        header('Content-Disposition: inline; filename="' . safeDownloadName($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Content-Security-Policy: sandbox');
        readfile($path);
        exit;
    }

    if ($action === 'download') {
        $fileSize = (int)filesize($path);
        header('Content-Type: application/octet-stream');
        header('Content-Length: ' . (string)$fileSize);
        header('Content-Disposition: attachment; filename="' . safeDownloadName($name) . '"; filename*=UTF-8\'\'' . rawurlencode($name));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('X-Accel-Buffering: no');

        // Stream in chunks and measure the time spent delivering the response.
        // This is a server-side transfer duration, not proof that the recipient
        // saved/opened the file after the browser received it.
        while (ob_get_level() > 0) { @ob_end_clean(); }
        @ini_set('zlib.output_compression', '0');
        @set_time_limit(0);
        ignore_user_abort(false);
        $startedAt = microtime(true);
        $bytesSent = 0;
        $handle = @fopen($path, 'rb');
        if ($handle === false) { http_response_code(500); exit('Could not read file.'); }
        while (!feof($handle)) {
            $chunk = fread($handle, 1024 * 1024);
            if ($chunk === false || $chunk === '') break;
            echo $chunk;
            $bytesSent += strlen($chunk);
            flush();
            if (connection_aborted()) break;
        }
        fclose($handle);
        $durationMs = (int)round((microtime(true) - $startedAt) * 1000);
        logActivity($name, 'download', $fileSize, $durationMs, $bytesSent);
        exit;
    }
    http_response_code(400);
    exit('Invalid action.');
}

$files = [];
if (isAuthenticated() && is_dir(FILES_DIR)) {
    foreach (scandir(FILES_DIR) ?: [] as $name) {
        if ($name === '.' || $name === '..') continue;
        $path = safeFilePath($name);
        if ($path === null || str_starts_with($name, '.')) continue;
        $mime = mimeType($path);
        $files[] = [
            'name' => $name,
            'size' => displaySize((int)filesize($path)),
            'bytes' => (int)filesize($path),
            'mime' => $mime,
            'icon' => fileIcon($name, $mime),
            'modified' => date('d M Y', (int)filemtime($path)),
            'viewable' => in_array($mime, [
                'application/pdf', 'image/jpeg', 'image/png', 'image/gif',
                'image/webp', 'image/avif', 'text/plain', 'text/csv'
            ], true),
        ];
    }
    usort($files, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
}
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#0b1220">
<title>Private File Portal | BTM-SA</title>
<style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#17263a;--panel2:#1c2d43;--line:#2a3b52;--muted:#9aabc1;--text:#f4f7fb;--blue:#2878e8;--blue2:#60a5fa;--green:#34d399}
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 50% -20%,#1a3150 0,transparent 48%),var(--bg);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:var(--text);padding:24px 16px}
.shell{max-width:760px;margin:0 auto}.top{display:flex;align-items:center;justify-content:space-between;padding:8px 2px 20px;border-bottom:1px solid var(--line)}
.brand{display:flex;align-items:center;gap:12px;font-weight:800;letter-spacing:.04em}.logo{width:42px;height:42px;border-radius:13px;background:#19345b;display:grid;place-items:center;color:var(--blue2);font-size:22px}
.online{font-size:11px;font-weight:800;letter-spacing:.08em;color:#6ee7b7;background:#123b35;padding:7px 10px;border-radius:30px}
.hero{text-align:center;padding:42px 12px 28px}.hero-icon{width:70px;height:70px;margin:0 auto 18px;border-radius:22px;background:#19345b;display:grid;place-items:center;color:var(--blue2);font-size:32px}
h1{font-size:clamp(27px,5vw,38px);margin:0 0 10px;letter-spacing:-.04em}.sub{color:var(--muted);font-size:15px;line-height:1.6;margin:0}.server{margin-top:13px;color:var(--blue2);font-size:13px;font-weight:650}
.section-head{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin:8px 2px 13px}.section-head h2{font-size:13px;letter-spacing:.1em;margin:0}.section-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap}.section-action{display:inline-flex;align-items:center;justify-content:center;border:1px solid #45617f;background:#1b2d43;color:#9bc8ff;text-decoration:none;border-radius:9px;padding:8px 11px;font-size:11px;font-weight:850;letter-spacing:.05em}.section-action:hover{filter:brightness(1.15)}
.file-list{display:grid;gap:12px}.file{background:linear-gradient(145deg,var(--panel2),var(--panel));border:1px solid #263950;border-radius:17px;padding:16px;box-shadow:0 8px 25px #00000016}
.file-top{display:flex;align-items:center;gap:13px}.file-icon{width:46px;height:46px;flex:0 0 46px;border-radius:13px;background:#243d5d;color:#9bc8ff;display:grid;place-items:center;font-size:11px;font-weight:900;letter-spacing:.04em}
.file-info{min-width:0;flex:1}.filename{font-weight:750;font-size:15px;overflow-wrap:anywhere}.meta{color:var(--muted);font-size:12px;margin-top:5px}.ready{font-size:10px;letter-spacing:.06em;font-weight:800;color:#6ee7b7;background:#123b35;padding:6px 8px;border-radius:20px}
.actions{display:grid;grid-template-columns:1fr 1fr;gap:9px;margin-top:14px}.btn{display:flex;align-items:center;justify-content:center;gap:8px;text-decoration:none;border-radius:10px;padding:11px 12px;font-size:12px;font-weight:850;letter-spacing:.04em;transition:transform .15s,filter .15s}.btn:hover{filter:brightness(1.12);transform:translateY(-1px)}.view{border:1px solid #45617f;color:#e2efff;background:#1b2d43}.download{background:var(--blue);color:white}
.empty{border:1px dashed #40536b;border-radius:16px;padding:28px 18px;text-align:center;color:var(--muted);line-height:1.6}
.footer{text-align:center;border-top:1px solid var(--line);margin-top:30px;padding:22px 8px 8px;color:var(--muted);font-size:12px}.footer strong{display:block;color:#e8eef7;font-size:14px;letter-spacing:.08em;margin-bottom:4px}.footer small{display:block;color:#71839a;margin-top:12px}
.auth-card{max-width:430px;margin:54px auto 0;background:var(--panel);border:1px solid var(--line);border-radius:20px;padding:26px;box-shadow:0 18px 55px #0005}.auth-card h1{text-align:center;font-size:25px}.auth-card .sub{text-align:center;margin:8px 0 22px}.field{display:block;margin:14px 0 6px;font-size:12px;color:#c4d1e1;font-weight:700}.input{width:100%;padding:13px 14px;border-radius:10px;border:1px solid #40536b;background:#0e1929;color:white;font:inherit;outline:none}.input:focus{border-color:var(--blue2);box-shadow:0 0 0 3px #60a5fa22}.submit{width:100%;border:0;cursor:pointer;margin-top:18px}.error{background:#48232b;color:#fecdd3;border:1px solid #7f3341;border-radius:10px;padding:11px 12px;font-size:13px;margin:14px 0}
.logout{margin:16px auto 0;display:block;background:transparent;border:0;color:#9aabc1;text-decoration:underline;cursor:pointer;font:inherit;font-size:12px}.account-actions{display:flex;justify-content:center;gap:18px;flex-wrap:wrap;margin-top:16px}.account-actions a{color:#9bc8ff;font-size:12px;text-decoration:underline}.success{background:#123b35;color:#a7f3d0;border:1px solid #236b59;border-radius:10px;padding:11px 12px;font-size:13px;margin:14px 0}.password-card{max-width:430px;margin:24px auto;background:var(--panel);border:1px solid var(--line);border-radius:16px;padding:20px}.password-card h2{font-size:15px;margin:0 0 10px}

.update-tools{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;margin:0 2px 16px}.update-btn{border:1px solid #45617f;background:#1b2d43;color:#dbeafe;border-radius:9px;padding:9px 12px;font:inherit;font-size:11px;font-weight:850;letter-spacing:.04em;cursor:pointer}.update-btn:disabled{opacity:.55;cursor:wait}.update-status{color:var(--muted);font-size:12px;line-height:1.5;white-space:pre-wrap}
@media(min-width:640px){body{padding:34px 24px}.hero{padding-top:50px}.file{padding:18px}.file-list{gap:14px}}
@media(max-width:380px){.ready{display:none}.file{padding:13px}.actions{gap:7px}.btn{font-size:11px;padding:11px 8px}}

:root[data-theme="light"]{color-scheme:light;--bg:#f3f6fb;--panel:#ffffff;--panel2:#f7f9fc;--line:#d8e0eb;--muted:#64748b;--text:#172033;--blue:#2878e8;--blue2:#2563eb;--green:#059669}
:root[data-theme="light"] body{background:radial-gradient(ellipse at 50% -20%,#dce9fb 0,transparent 52%),var(--bg);color:var(--text)}
:root[data-theme="light"] .logo,:root[data-theme="light"] .hero-icon{background:#e4efff;color:#2563eb}
:root[data-theme="light"] .download-hero-icon{background:#2878e8;color:#fff}
:root[data-theme="light"] .online{color:#047857;background:#d1fae5}
:root[data-theme="light"] .section-action,:root[data-theme="light"] .view,:root[data-theme="light"] .update-btn{border-color:#cbd5e1;background:#edf3fb;color:#24528b}
:root[data-theme="light"] .file{background:linear-gradient(145deg,#fff,#f7f9fc);border-color:#d8e0eb;box-shadow:0 8px 25px #1720330d}
:root[data-theme="light"] .file-icon{background:#e5efff;color:#2457a6}
:root[data-theme="light"] .ready{color:#047857;background:#d1fae5}
:root[data-theme="light"] .download{color:#fff;background:var(--blue)}
:root[data-theme="light"] .empty{border-color:#cbd5e1}
:root[data-theme="light"] .footer strong{color:#24364f}
:root[data-theme="light"] .footer small{color:#718096}
:root[data-theme="light"] .auth-card,:root[data-theme="light"] .password-card{background:#fff;border-color:var(--line);box-shadow:0 12px 35px #17203312}
:root[data-theme="light"] .field{color:#475569}
:root[data-theme="light"] .input{background:#fff;color:#172033;border-color:#cbd5e1}
:root[data-theme="light"] .logout{color:#475569}
:root[data-theme="light"] .account-actions a,:root[data-theme="light"] .server{color:#2563eb}
:root[data-theme="light"] .success{background:#ecfdf5;color:#065f46;border-color:#a7f3d0}
:root[data-theme="light"] .error{background:#fff1f2;color:#9f1239;border-color:#fecdd3}

</style>
</head>
<body>
<div class="shell">
<header class="top">
  <div class="brand"><div class="logo">⬡</div><div>PRIVATE FILE PORTAL</div></div>
  <?php if (isAuthenticated() && (isset($_GET['settings']) || isset($_GET['password']))): ?>
    <a class="section-action" href="<?= isset($_GET['password']) ? '?settings=1' : 'index.php' ?>">← BACK</a>
  <?php else: ?>
    <div class="online">● ONLINE</div>
  <?php endif; ?>
</header>

<?php if (!isAuthenticated()): ?>
  <main class="auth-card">
    <div class="hero-icon">🔒</div>
    <?php if ($setupMode): ?>
      <h1>Set up your private portal</h1>
      <p class="sub">Create a strong password to protect access to your files.</p>
      <p class="sub">This setup screen appears only once.</p>
      <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <label class="field" for="password">NEW PASSWORD</label>
        <input class="input" id="password" type="password" name="password" minlength="6" maxlength="200" pattern="(?=.*[0-9]).{6,}" title="At least 6 characters and at least one number" autocomplete="new-password" required>
        <label class="field" for="confirm_password">CONFIRM PASSWORD</label>
        <input class="input" id="confirm_password" type="password" name="confirm_password" minlength="6" maxlength="200" pattern="(?=.*[0-9]).{6,}" title="At least 6 characters and at least one number" autocomplete="new-password" required>
        <button class="btn download submit" type="submit" name="set_password" value="1">CREATE PRIVATE PORTAL</button>
      </form>
    <?php else: ?>
      <h1>Welcome back</h1>
      <p class="sub">Enter your password to access the private downloads.</p>
      <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <label class="field" for="password">PORTAL PASSWORD</label>
        <input class="input" id="password" type="password" name="password" autocomplete="current-password" required autofocus>
        <button class="btn download submit" type="submit" name="login" value="1">UNLOCK PORTAL</button>
      </form>
    <?php endif; ?>
  </main>
<?php else: ?>
  <main>
    <section class="hero">
      <div class="hero-icon download-hero-icon">⇩</div>
      <h1>Your Files. Your Access.</h1>
      <p class="sub">Welcome to your private download area.</p>
      <div class="server">◈ Hosted on bichet.co.za</div>
    </section>
    <?php if (isset($_GET['password'])): ?>
      <section class="password-card">
        <h2>CHANGE PORTAL PASSWORD</h2>
        <?php if ($error !== ''): ?><div class="error"><?= e($error) ?></div><?php endif; ?>
        <?php if ($success !== ''): ?><div class="success"><?= e($success) ?></div><?php endif; ?>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
          <label class="field" for="current_password">CURRENT PASSWORD</label>
          <input class="input" id="current_password" type="password" name="current_password" autocomplete="current-password" required>
          <label class="field" for="new_password">NEW PASSWORD</label>
          <input class="input" id="new_password" type="password" name="new_password" minlength="6" maxlength="200" pattern="(?=.*[0-9]).{6,}" title="At least 6 characters and at least one number" autocomplete="new-password" required>
          <label class="field" for="confirm_new_password">CONFIRM NEW PASSWORD</label>
          <input class="input" id="confirm_new_password" type="password" name="confirm_new_password" minlength="6" maxlength="200" pattern="(?=.*[0-9]).{6,}" title="At least 6 characters and at least one number" autocomplete="new-password" required>
          <button class="btn download submit" type="submit" name="change_password" value="1">UPDATE PASSWORD</button>
        </form>
        <div class="account-actions"><a href="?settings=1">Back to settings</a><a href="index.php">Back to files</a></div>
      </section>
    <?php elseif (isset($_GET['settings'])): ?>
      <section class="password-card">
        <h2>ACTIVITY DASHBOARD</h2>
        <p class="sub" style="text-align:left;margin:0 0 14px">Review file views, downloads and download transfer times.</p>
        <a class="btn view" href="stats.php">OPEN ACTIVITY DASHBOARD</a>
      </section>
      <section class="password-card">
        <h2>APPEARANCE</h2>
        <p class="sub" style="text-align:left;margin:0 0 14px">Choose how FilePortal-IQ looks on this device.</p>
        <label class="field" for="themeSelect">THEME</label>
        <select class="input" id="themeSelect">
          <option value="system">Follow device</option>
          <option value="light">Light</option>
          <option value="dark">Dark</option>
        </select>
      </section>
      <section class="password-card">
        <h2>PORTAL UPDATES</h2>
        <p class="sub" style="text-align:left;margin:0 0 14px">Check for the latest FilePortal-IQ release and install updates.</p>
        <div class="update-tools">
          <button class="update-btn" id="checkUpdates" type="button">↻ CHECK FOR UPDATES</button>
          <span class="update-status" id="updateStatus" role="status" aria-live="polite">Installed version: <?= e(is_file(__DIR__ . '/VERSION') ? trim((string)file_get_contents(__DIR__ . '/VERSION')) : 'Unversioned') ?></span>
        </div>
      </section>
      <section class="password-card">
        <h2>PASSWORD</h2>
        <p class="sub" style="text-align:left;margin:0 0 14px">Update the password used to access this private portal.</p>
        <a class="btn view" href="?password=1">CHANGE PASSWORD</a>
      </section>
    <?php else: ?>
    <div class="section-head">
      <h2>AVAILABLE FILES/FOLDERS : <?= count($files) ?></h2>
      <div class="section-actions">
        <a class="section-action" href="?settings=1" aria-label="Settings"><svg class="settings-icon" xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.22 2h-.44a2 2 0 0 0-2 1.72l-.13.96a2 2 0 0 1-1 1.73l-.83.48a2 2 0 0 1-2-.01l-.83-.48a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.83.48a2 2 0 0 1 1 1.73v.96a2 2 0 0 1-1 1.73l-.83.48a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.83-.48a2 2 0 0 1 2 .01l.83.48a2 2 0 0 1 1 1.73l.13.96A2 2 0 0 0 11.78 22h.44a2 2 0 0 0 2-1.72l.13-.96a2 2 0 0 1 1-1.73l.83-.48a2 2 0 0 1 2 .01l.83.48a2 2 0 0 0 2.73-.73l.22-.38a2 2 0 0 0-.73-2.73l-.83-.48a2 2 0 0 1-1-1.73v-.96a2 2 0 0 1 1-1.73l.83-.48a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.83.48a2 2 0 0 1-2-.01l-.83-.48a2 2 0 0 1-1-1.73l-.13-.96A2 2 0 0 0 12.22 2z"/><circle cx="12" cy="12" r="3"/></svg></a>
      </div>
    </div>
    <section class="file-list">
      <?php if (!$files): ?>
        <div class="empty">No files have been added yet.<br>Upload files into the <strong>files</strong> folder and refresh this page.</div>
      <?php else: foreach ($files as $file): ?>
        <article class="file">
          <div class="file-top">
            <div class="file-icon"><?= e($file['icon']) ?></div>
            <div class="file-info">
              <div class="filename"><?= e($file['name']) ?></div>
              <div class="meta"><?= e($file['size']) ?> · Added <?= e($file['modified']) ?></div>
            </div>
            <div class="ready">READY</div>
          </div>
          <div class="actions">
            <?php if ($file['viewable']): ?>
              <a class="btn view" target="_blank" rel="noopener" data-view-size="<?= (int)$file['bytes'] ?>" data-download-url="?action=download&amp;file=<?= rawurlencode($file['name']) ?>" href="?action=view&amp;file=<?= rawurlencode($file['name']) ?>">◎ VIEW</a>
            <?php else: ?>
              <span class="btn view" style="opacity:.5;cursor:not-allowed" title="Preview is not supported for this file type">◎ VIEW N/A</span>
            <?php endif; ?>
            <a class="btn download" href="?action=download&amp;file=<?= rawurlencode($file['name']) ?>">↓ DOWNLOAD</a>
          </div>
        </article>
      <?php endforeach; endif; ?>
    </section>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <button class="logout" type="submit" name="logout" value="1">Sign out</button>
    </form>
    <?php endif; ?>
  </main>
<?php endif; ?>

<footer class="footer">
  <div>Hosted on <strong style="display:inline;color:#9bc8ff;font-size:inherit;letter-spacing:0">bichet.co.za</strong></div>
  <div style="margin-top:14px"><strong>BTM-SA</strong>Border Technology Maintenance</div>
  <small>Designed by BTM-SA © <?= date('Y') ?></small>
</footer>
</div>

<script>
(() => {
  const key = 'fileportal-theme';
  const select = document.getElementById('themeSelect');
  const saved = localStorage.getItem(key) || 'system';
  const apply = value => {
    const mode = value === 'system' ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : value;
    document.documentElement.dataset.theme = mode;
  };
  apply(saved);
  if (select) {
    select.value = saved;
    select.addEventListener('change', () => {
      localStorage.setItem(key, select.value);
      apply(select.value);
    });
  }
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if ((localStorage.getItem(key) || 'system') === 'system') apply('system');
  });
})();
</script>

<script>
(() => {
  const button = document.getElementById('checkUpdates');
  const status = document.getElementById('updateStatus');
  if (!button || !status) return;
  const csrf = <?= json_encode($_SESSION['csrf'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>;
  button.addEventListener('click', async () => {
    button.disabled = true;
    status.textContent = 'Checking GitHub for updates…';
    try {
      const response = await fetch('update.php?action=check', {credentials:'same-origin', cache:'no-store'});
      const result = await response.json();
      if (!response.ok || !result.ok) throw new Error(result.message || 'Could not check for updates.');
      if (!result.available) {
        status.textContent = 'You are up to date (' + result.current + ').';
        return;
      }
      const notes = (result.notes || 'No release notes were provided.').slice(0, 2500);
      status.textContent = 'Update available: ' + result.latest;
      if (!window.confirm('FilePortal-IQ ' + result.latest + ' is available.\n\n' + notes + '\n\nInstall this update now?')) return;
      status.textContent = 'Downloading, verifying and installing update…';
      const body = new URLSearchParams({action:'install', csrf});
      const installResponse = await fetch('update.php', {method:'POST', body, credentials:'same-origin', cache:'no-store'});
      const installed = await installResponse.json();
      if (!installResponse.ok || !installed.ok) throw new Error(installed.message || 'Update installation failed.');
      status.textContent = 'Updated successfully to ' + installed.version + '. Reloading…';
      window.location.reload();
    } catch (error) {
      status.textContent = error && error.message ? error.message : 'Update check failed.';
    } finally {
      button.disabled = false;
    }
  });
})();
</script>
<script>
(() => {
  const viewLimit = 20 * 1024 * 1024;
  document.querySelectorAll('a[data-view-size]').forEach(link => {
    link.addEventListener('click', event => {
      if (Number(link.dataset.viewSize) <= viewLimit) return;
      event.preventDefault();
      if (window.confirm('This file is too large to view - please download it instead.\n\nWould you like to download it now?')) {
        window.location.href = link.dataset.downloadUrl;
      }
    });
  });
})();
</script>
</body>
</html>