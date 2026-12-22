<?php
declare(strict_types=1);
/* One-time installer: writes config/config.php for MySQL production.
   DELETE this file after installing. Without it (no config.php) the app
   runs in labelled SQLite DEMO mode. */
session_start();
$root = dirname(__DIR__);
$configFile = $root . '/config/config.php';
$msg = '';
if (is_file($configFile)) $msg = 'config/config.php already exists. Delete public/install.php now.';
elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) $msg = 'Invalid CSRF token.';
    else {
        $cfg = [
            'app_name' => trim((string)$_POST['app_name']) ?: 'LinkPulse',
            'driver' => 'mysql',
            'db_host' => trim((string)$_POST['db_host']) ?: '127.0.0.1',
            'db_port' => (int)$_POST['db_port'] ?: 3306,
            'db_name' => trim((string)$_POST['db_name']),
            'db_user' => trim((string)$_POST['db_user']),
            'db_pass' => (string)$_POST['db_pass'],
            'demo_mode' => false,
            'base_url' => trim((string)$_POST['base_url']),
            'app_salt' => bin2hex(random_bytes(32)),
            'mail_from' => '', 'block_private_destinations' => true, 'report_interstitial_threshold' => 3,
        ];
        try {
            $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['db_host'], $cfg['db_port'], $cfg['db_name']), $cfg['db_user'], $cfg['db_pass']);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            if (!file_put_contents($configFile, "<?php\nreturn " . var_export($cfg, true) . ";\n"))
                throw new RuntimeException('Could not write config/config.php — check folder permissions.');
            $msg = 'Installed. Tables are created automatically on first load. DELETE public/install.php now, then open index.php and register (first user = admin).';
        } catch (Throwable $ex) { $msg = 'Install failed: ' . $ex->getMessage(); }
    }
}
$_SESSION['csrf'] = bin2hex(random_bytes(32));
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Install</title><link rel="stylesheet" href="assets/style.css"></head><body><main>
<h1>Install (MySQL production)</h1>
<?php if ($msg): ?><div class="alert"><?= htmlspecialchars($msg) ?></div><?php endif; ?>
<p>No config yet? The app already runs in SQLite <strong>demo mode</strong>. Use this form only for production MySQL. Create the database + user first (cPanel → MySQL Databases).</p>
<form method="post" class="form">
<input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf']) ?>">
<label>App name<input name="app_name" value="LinkPulse"></label>
<label>Base URL (short links are built from this)<input name="base_url" placeholder="https://your-domain.example/"></label>
<label>DB host<input name="db_host" value="127.0.0.1"></label>
<label>DB port<input name="db_port" type="number" value="3306"></label>
<label>DB name<input name="db_name" required></label>
<label>DB user<input name="db_user" required></label>
<label>DB password<input name="db_pass" type="password"></label>
<button class="btn">Install</button></form></main></body></html>
