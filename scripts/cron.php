<?php
declare(strict_types=1);
/* CLI cron: php scripts/cron.php — prune expired resets and old login attempts.
   Schedule daily if your host allows cron. */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('CLI only.'); }
require dirname(__DIR__) . '/app/bootstrap.php';
echo 'expired_resets: ' . q('DELETE FROM password_resets WHERE expires_at<? OR used_at IS NOT NULL', [now()])->rowCount() . "\n";
echo 'old_login_attempts: ' . q('DELETE FROM login_attempts WHERE created_at<?', [gmdate('Y-m-d H:i:s', time() - 30 * 86400)])->rowCount() . "\n";
echo "cron done\n";
