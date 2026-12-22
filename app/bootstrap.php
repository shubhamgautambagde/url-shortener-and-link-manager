<?php
declare(strict_types=1);
/* Core bootstrap: config, PDO, schema, helpers, domain logic.
   Production = MySQL via config/config.php (see config.example.php).
   No config file => labelled SQLite DEMO fallback (storage/demo.sqlite).
   Link creation is account-only (anti-abuse choice); redirect/report are public. */
define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg = null;
    if ($cfg !== null) return $cfg;
    $defaults = [
        'app_name' => 'LinkPulse', // generic placeholder brand — owner should rename
        'driver' => 'sqlite', 'sqlite_path' => APP_ROOT . '/storage/demo.sqlite',
        'db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'','db_user'=>'','db_pass'=>'',
        'demo_mode' => true, 'base_url' => '', 'app_salt' => 'change-me-in-production',
        'mail_from' => '', 'block_private_destinations' => true,
        'report_interstitial_threshold' => 3,
    ];
    $file = APP_ROOT . '/config/config.php';
    if (is_file($file)) {
        $loaded = require $file;
        if (is_array($loaded)) $defaults = array_merge($defaults, $loaded);
        if (($defaults['driver'] ?? '') === 'mysql') $defaults['demo_mode'] = (bool)($loaded['demo_mode'] ?? false);
    }
    if (getenv('APP_SQLITE_PATH')) { $defaults['driver']='sqlite'; $defaults['sqlite_path']=getenv('APP_SQLITE_PATH'); $defaults['demo_mode']=true; }
    if (getenv('APP_DEMO_MODE') !== false) $defaults['demo_mode'] = getenv('APP_DEMO_MODE') === '1';
    return $cfg = $defaults;
}
function cfg(string $k, $d=null){ $c=app_config(); return $c[$k] ?? $d; }
function is_demo(): bool { return (bool)cfg('demo_mode', true); }

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $c = app_config();
    if (($c['driver'] ?? 'sqlite') === 'mysql') {
        $pdo = new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['db_host'], (int)$c['db_port'], $c['db_name']), $c['db_user'], $c['db_pass']);
    } else {
        $dir = dirname((string)$c['sqlite_path']);
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $pdo = new PDO('sqlite:' . $c['sqlite_path']);
        $pdo->exec('PRAGMA foreign_keys=ON');
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    create_tables($pdo);
    return $pdo;
}
function driver(PDO $pdo): string { return (string)$pdo->getAttribute(PDO::ATTR_DRIVER_NAME); }
function create_tables(PDO $pdo): void {
    $my = driver($pdo) === 'mysql';
    $id = $my ? 'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $t = [
    "users(id $id, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, is_admin INT NOT NULL DEFAULT 0, is_active INT NOT NULL DEFAULT 1, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
    "links(id $id, user_id INT NOT NULL, slug VARCHAR(64) NOT NULL UNIQUE, destination VARCHAR(2048) NOT NULL, title VARCHAR(160) NOT NULL DEFAULT '', notes VARCHAR(500) NOT NULL DEFAULT '', tags VARCHAR(255) NOT NULL DEFAULT '', is_enabled INT NOT NULL DEFAULT 1, expires_at VARCHAR(19) NULL, click_cap INT NULL, click_count INT NOT NULL DEFAULT 0, password_hash VARCHAR(255) NULL, reported_count INT NOT NULL DEFAULT 0, interstitial INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL, updated_at VARCHAR(19) NOT NULL)",
    "clicks(id $id, link_id INT NOT NULL, clicked_at VARCHAR(19) NOT NULL, referrer VARCHAR(255) NOT NULL DEFAULT '', referrer_domain VARCHAR(190) NOT NULL DEFAULT '', device VARCHAR(20) NOT NULL DEFAULT 'unknown', browser VARCHAR(30) NOT NULL DEFAULT 'unknown', ua_hash VARCHAR(64) NOT NULL DEFAULT '', ip_hash VARCHAR(64) NOT NULL DEFAULT '', visitor_hash VARCHAR(64) NOT NULL DEFAULT '')",
    "reports(id $id, link_id INT NULL, slug VARCHAR(64) NOT NULL, reason VARCHAR(80) NOT NULL, detail VARCHAR(500) NOT NULL DEFAULT '', reporter_ip_hash VARCHAR(64) NOT NULL DEFAULT '', status VARCHAR(20) NOT NULL DEFAULT 'open', created_at VARCHAR(19) NOT NULL)",
    "api_tokens(id $id, user_id INT NOT NULL, name VARCHAR(80) NOT NULL DEFAULT '', token_hash VARCHAR(64) NOT NULL UNIQUE, last_used_at VARCHAR(19) NULL, revoked_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)",
    "audit_logs(id $id, actor_id INT NULL, action VARCHAR(80) NOT NULL, detail VARCHAR(255) NOT NULL DEFAULT '', created_at VARCHAR(19) NOT NULL)",
    "login_attempts(id $id, email VARCHAR(190) NOT NULL, ip VARCHAR(64) NOT NULL DEFAULT '', success INT NOT NULL DEFAULT 0, created_at VARCHAR(19) NOT NULL)",
    "password_resets(id $id, user_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL, expires_at VARCHAR(19) NOT NULL, used_at VARCHAR(19) NULL, created_at VARCHAR(19) NOT NULL)",
    ];
    foreach ($t as $sql) $pdo->exec("CREATE TABLE IF NOT EXISTS $sql$eng");
    $idx = [['idx_links_user','links','user_id,created_at'],['idx_clicks_link','clicks','link_id,clicked_at'],['idx_reports_status','reports','status,created_at']];
    foreach ($idx as [$n,$tb,$cols]) {
        if ($my) { $q=$pdo->prepare("SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?"); $q->execute([$n]); if(!(int)$q->fetch()['c']) $pdo->exec("CREATE INDEX $n ON $tb($cols)"); }
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}

/* ---------- helpers ---------- */
function now(): string { return gmdate('Y-m-d H:i:s'); }
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function q(string $sql, array $args=[]): PDOStatement { $st=db()->prepare($sql); $st->execute($args); return $st; }
function one(string $sql, array $args=[]): ?array { $r=q($sql,$args)->fetch(); return $r ?: null; }
function all(string $sql, array $args=[]): array { return q($sql,$args)->fetchAll(); }
function audit(?int $actor, string $action, string $detail=''): void {
    try { q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)',[$actor,$action,mb_substr($detail,0,255),now()]); } catch (Throwable) {}
}
function start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE || PHP_SAPI === 'cli') return;
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    session_name('linkpulse_sess'); session_start();
}
function csrf_token(): string { start_session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_check(): void {
    start_session();
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) { http_response_code(419); exit('Invalid CSRF token. Go back and retry.'); }
}
function flash(string $msg, string $type='ok'): void { start_session(); $_SESSION['flash'][] = [$type,$msg]; }
function take_flashes(): array { start_session(); $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function base_url(): string {
    $b = trim((string)cfg('base_url',''));
    if ($b !== '') return rtrim($b,'/') . '/';
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $dir = rtrim(str_replace('\\','/',dirname($_SERVER['SCRIPT_NAME'] ?? '/index.php')),'/');
    return ($https?'https':'http') . '://' . $host . $dir . '/';
}
function short_url(array $link): string { return base_url() . '?r=go&s=' . $link['slug']; }
function client_ip(): string { return (string)($_SERVER['REMOTE_ADDR'] ?? ''); }
function ip_hash(string $ip): string { return hash('sha256', cfg('app_salt') . '|ip|' . $ip); }
function visitor_hash(string $ip, string $ua): string { return hash('sha256', cfg('app_salt') . '|vis|' . $ip . '|' . $ua); }
function ua_parse(string $ua): array {
    $device = 'desktop';
    if (preg_match('/iPad|Tablet/i',$ua)) $device='tablet';
    elseif (preg_match('/Mobile|Android|iPhone/i',$ua)) $device='mobile';
    elseif ($ua==='' || preg_match('/bot|crawl|spider|curl|wget/i',$ua)) $device='bot/other';
    $browser='other';
    foreach (['Edg'=>'Edge','OPR'=>'Opera','Chrome'=>'Chrome','Firefox'=>'Firefox','Safari'=>'Safari'] as $k=>$v)
        if (str_contains($ua,$k)) { $browser=$v; break; }
    if ($ua==='' || preg_match('/curl|wget/i',$ua)) $browser='other';
    return [$device,$browser];
}

/* ---------- auth ---------- */
function current_user(): ?array {
    start_session();
    if (empty($_SESSION['uid'])) return null;
    $u = one('SELECT * FROM users WHERE id=?', [(int)$_SESSION['uid']]);
    return ($u && (int)$u['is_active']===1) ? $u : null;
}
function require_login(): array { $u=current_user(); if (!$u) redirect('?r=login'); return $u; }
function require_admin(): array { $u=require_login(); if (!(int)$u['is_admin']) { http_response_code(403); exit('Admin only.'); } return $u; }
function register_user(string $name, string $email, string $pass): array {
    $name=trim($name); $email=strtolower(trim($email));
    if ($name==='' || !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Enter a name and a valid email.');
    if (strlen($pass)<8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    if (one('SELECT id FROM users WHERE email=?',[$email])) throw new InvalidArgumentException('That email is already registered.');
    $isFirst = (int)one('SELECT COUNT(*) c FROM users')['c'] === 0;
    q('INSERT INTO users(name,email,password_hash,is_admin,is_active,created_at,updated_at) VALUES(?,?,?,?,1,?,?)',
      [$name,$email,password_hash($pass,PASSWORD_DEFAULT),$isFirst?1:0,now(),now()]);
    $id=(int)db()->lastInsertId();
    audit($id,'register',$email . ($isFirst?' (first user = admin)':''));
    return one('SELECT * FROM users WHERE id=?',[$id]);
}
function login_user(string $email, string $pass): array {
    $email=strtolower(trim($email));
    $since=gmdate('Y-m-d H:i:s', time()-900);
    $fails=(int)one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>?',[$email,$since])['c'];
    if ($fails>=8) throw new InvalidArgumentException('Too many failed attempts. Try again in 15 minutes.');
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    $ok=$u && (int)$u['is_active']===1 && password_verify($pass,$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip,success,created_at) VALUES(?,?,?,?)',[$email,ip_hash(client_ip()),$ok?1:0,now()]);
    if (!$ok) throw new InvalidArgumentException('Invalid email or password (or account disabled).');
    return $u;
}
function session_login(array $u): void { start_session(); session_regenerate_id(true); $_SESSION['uid']=(int)$u['id']; $_SESSION['csrf']=bin2hex(random_bytes(32)); }
function make_reset_token(array $u): string {
    $token=bin2hex(random_bytes(32));
    q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',
      [(int)$u['id'],hash('sha256',$token),gmdate('Y-m-d H:i:s',time()+3600),now()]);
    return $token;
}
function reset_password(string $token, string $pass): void {
    if (strlen($pass)<8) throw new InvalidArgumentException('Password must be at least 8 characters.');
    $r=one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?',[hash('sha256',$token),now()]);
    if (!$r) throw new InvalidArgumentException('Reset link is invalid or expired.');
    q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),now(),(int)$r['user_id']]);
    q('UPDATE password_resets SET used_at=? WHERE id=?',[now(),(int)$r['id']]);
    audit((int)$r['user_id'],'password_reset','');
}

/* ---------- link domain ---------- */
const RESERVED_SLUGS = ['admin','api','login','logout','register','dashboard','links','link','new','edit','go','report','profile','pricing','features','faq','privacy','terms','home','index','install','assets','public','app','config','help','support','about','bulk','export','unlock','forgot','reset','my','view','analytics','www','mail','ftp'];
function validate_slug(string $slug): string {
    $slug = trim($slug);
    if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{2,63}$/', $slug))
        throw new InvalidArgumentException('Slug must be 3–64 chars: letters, numbers, hyphen, underscore; start alphanumeric.');
    if (in_array(strtolower($slug), RESERVED_SLUGS, true))
        throw new InvalidArgumentException('That slug is reserved. Choose another.');
    return $slug;
}
function make_slug(int $len=7): string {
    $alpha='abcdefghjkmnpqrstuvwxyz23456789'; // unambiguous (no 0/O/1/l/i)
    for ($try=0;$try<30;$try++) {
        $s=''; for($i=0;$i<$len;$i++) $s.=$alpha[random_int(0,strlen($alpha)-1)];
        if (!one('SELECT id FROM links WHERE slug=?',[$s])) return $s;
    }
    throw new RuntimeException('Could not allocate a unique slug.');
}
function is_private_host(string $host): bool {
    $host=strtolower(trim($host,'[]'));
    if ($host==='localhost' || str_ends_with($host,'.local') || str_ends_with($host,'.internal')) return true;
    if (filter_var($host,FILTER_VALIDATE_IP)) {
        return filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE) === false;
    }
    return false; // hostnames are not resolved here (no DNS lookup on create)
}
/** Validate destination; returns normalised URL or throws. http/https only. */
function validate_destination(string $url): string {
    $url=trim($url);
    if ($url==='') throw new InvalidArgumentException('Enter a destination URL.');
    if (strlen($url)>2048) throw new InvalidArgumentException('Destination URL is too long (max 2048 chars).');
    if (preg_match('/[\x00-\x20\x7f]/',$url)) throw new InvalidArgumentException('Destination URL contains invalid characters.');
    $scheme=strtolower((string)parse_url($url,PHP_URL_SCHEME));
    if (!in_array($scheme,['http','https'],true))
        throw new InvalidArgumentException('Only http:// and https:// destinations are allowed.');
    if (!filter_var($url,FILTER_VALIDATE_URL)) throw new InvalidArgumentException('Enter a valid URL.');
    $parts=parse_url($url);
    if (!empty($parts['user']) || !empty($parts['pass']))
        throw new InvalidArgumentException('URLs with embedded credentials are not allowed.');
    $host=(string)($parts['host']??'');
    if ($host==='' || !str_contains($host,'.') && !filter_var($host,FILTER_VALIDATE_IP) && $host!=='localhost')
        throw new InvalidArgumentException('Destination host looks invalid.');
    if (cfg('block_private_destinations',true) && is_private_host($host))
        throw new InvalidArgumentException('Localhost / private-IP destinations are blocked by site config.');
    return $url;
}
function link_status(array $link): string {
    if (!(int)$link['is_enabled']) return 'disabled';
    if (!empty($link['expires_at']) && $link['expires_at'] <= now()) return 'expired';
    if (!empty($link['click_cap']) && (int)$link['click_count'] >= (int)$link['click_cap']) return 'click cap reached';
    return 'active';
}
function link_needs_interstitial(array $link): bool {
    return (int)$link['interstitial']===1
        || (int)$link['reported_count'] >= max(1,(int)cfg('report_interstitial_threshold',3));
}
/** Create a link. $f keys: destination, slug?, title, notes, tags, expires_at, click_cap, password, interstitial */
function create_link(int $userId, array $f): array {
    $dest=validate_destination((string)($f['destination']??''));
    $slug=trim((string)($f['slug']??''));
    $slug=$slug==='' ? make_slug() : validate_slug($slug);
    if (one('SELECT id FROM links WHERE slug=?',[$slug])) throw new InvalidArgumentException('That slug is already taken.');
    $expires=trim((string)($f['expires_at']??''))?:null;
    if ($expires!==null){ $ts=strtotime($expires); if($ts===false) throw new InvalidArgumentException('Invalid expiry date.'); $expires=gmdate('Y-m-d H:i:s',$ts); }
    $cap=trim((string)($f['click_cap']??'')); $cap=$cap===''?null:max(1,(int)$cap);
    $pw=(string)($f['password']??'');
    q('INSERT INTO links(user_id,slug,destination,title,notes,tags,expires_at,click_cap,password_hash,interstitial,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',
      [$userId,$slug,$dest,mb_substr(trim((string)($f['title']??'')),0,160),mb_substr(trim((string)($f['notes']??'')),0,500),
       mb_substr(trim((string)($f['tags']??'')),0,255),$expires,$cap,$pw!==''?password_hash($pw,PASSWORD_DEFAULT):null,
       !empty($f['interstitial'])?1:0,now(),now()]);
    $id=(int)db()->lastInsertId();
    audit($userId,'link_create',"$slug -> $dest");
    return one('SELECT * FROM links WHERE id=?',[$id]);
}
/** Record click and return destination; throws with user-facing reason if blocked. */
function record_click(array $link, string $referrer, string $ua, string $ip): string {
    $status=link_status($link);
    if ($status!=='active') throw new RuntimeException('This link is ' . $status . '.');
    [$device,$browser]=ua_parse($ua);
    $domain=strtolower((string)(parse_url($referrer,PHP_URL_HOST)??''));
    q('INSERT INTO clicks(link_id,clicked_at,referrer,referrer_domain,device,browser,ua_hash,ip_hash,visitor_hash) VALUES(?,?,?,?,?,?,?,?,?)',
      [(int)$link['id'],now(),mb_substr($referrer,0,255),$domain,$device,$browser,hash('sha256',$ua),ip_hash($ip),visitor_hash($ip,$ua)]);
    q('UPDATE links SET click_count=click_count+1 WHERE id=?',[(int)$link['id']]);
    return (string)$link['destination'];
}
/** UTM builder: append utm_* params, preserving existing query. */
function build_utm_url(string $url, array $utm): string {
    $url=validate_destination($url);
    $params=[];
    foreach (['source','medium','campaign','term','content'] as $k) {
        $v=trim((string)($utm[$k]??'')); if ($v!=='') $params['utm_'.$k]=$v;
    }
    if (!$params) return $url;
    $sep=str_contains($url,'?') ? (str_ends_with($url,'?')||str_ends_with($url,'&')?'':'&') : '?';
    return $url.$sep.http_build_query($params,'','&',PHP_QUERY_RFC3986);
}
/** Parse bulk CSV paste: one per line "destination[,slug[,title]]" (header optional). */
function parse_bulk_csv(string $text): array {
    $rows=[]; $lines=preg_split('/\r\n|\r|\n/',trim($text)) ?: [];
    foreach ($lines as $i=>$line) {
        $line=trim($line); if ($line==='') continue;
        $cols=str_getcsv($line);
        if ($i===0 && strtolower(trim((string)($cols[0]??'')))==='destination') continue;
        $rows[]=['destination'=>trim((string)($cols[0]??'')),'slug'=>trim((string)($cols[1]??'')),'title'=>trim((string)($cols[2]??''))];
    }
    return $rows;
}
function csv_escape($v): string {
    $s=(string)$v;
    if (preg_match('/^[=+\-@\t\r]/',$s)) $s="'".$s; // spreadsheet formula-injection guard
    return '"'.str_replace('"','""',$s).'"';
}
function csv_line(array $cols): string { return implode(',',array_map('csv_escape',$cols))."\r\n"; }
function daily_counts(string $table, string $timeCol, string $where, array $args, int $days=14): array {
    $since=gmdate('Y-m-d',time()-($days-1)*86400);
    $rows=all("SELECT substr($timeCol,1,10) d, COUNT(*) c FROM $table WHERE $where AND $timeCol>=? GROUP BY substr($timeCol,1,10)",[...$args,$since]);
    $map=[]; foreach($rows as $r) $map[$r['d']]=(int)$r['c'];
    $out=[]; for($i=$days-1;$i>=0;$i--){ $d=gmdate('Y-m-d',time()-$i*86400); $out[$d]=$map[$d]??0; }
    return $out;
}
/* ---------- API tokens ---------- */
function create_api_token(int $userId, string $name=''): string {
    $token='lp_'.bin2hex(random_bytes(24));
    q('INSERT INTO api_tokens(user_id,name,token_hash,created_at) VALUES(?,?,?,?)',
      [$userId,mb_substr(trim($name),0,80),hash('sha256',$token),now()]);
    audit($userId,'api_token_create',$name);
    return $token; // shown once; only the hash is stored
}
function api_user_from_token(string $token): ?array {
    if ($token==='') return null;
    $row=one('SELECT * FROM api_tokens WHERE token_hash=? AND revoked_at IS NULL',[hash('sha256',$token)]);
    if (!$row) return null;
    $u=one('SELECT * FROM users WHERE id=? AND is_active=1',[(int)$row['user_id']]);
    if (!$u) return null;
    q('UPDATE api_tokens SET last_used_at=? WHERE id=?',[now(),(int)$row['id']]);
    return $u;
}
function sample_plans(): array {
    // SAMPLE pricing only — owner must set real prices. No payment gateway connected.
    return [
        ['Free (sample)',0,['100 short links','Click analytics','Custom slugs']],
        ['Pro (sample)',999,['2,000 short links','Password links + expiry','Bulk import + CSV export','API access']],
        ['Team (sample)',2499,['20,000 short links','Everything in Pro','Priority support (owner to provide)']],
    ];
}
