<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
start_session();
$r = (string)($_GET['r'] ?? 'home');
$user = current_user();

function layout(string $title, string $body): void {
    global $user;
    $name = e(cfg('app_name'));
    $nav = '<a href="?r=home">Home</a><a href="?r=features">Features</a><a href="?r=pricing">Pricing</a><a href="?r=faq">FAQ</a><a href="?r=report">Report abuse</a>';
    if ($user) {
        $nav .= '<a href="?r=dashboard">Dashboard</a><a href="?r=links">My links</a><a href="?r=profile">Profile &amp; API</a>';
        if ((int)$user['is_admin']) $nav .= '<a href="?r=admin">Admin</a>';
        $nav .= '<form method="post" action="?r=logout" class="inline">' . csrf_field() . '<button class="linkbtn">Logout (' . e($user['name']) . ')</button></form>';
    } else $nav .= '<a href="?r=login">Login</a><a class="btn small" href="?r=register">Sign up</a>';
    $flash = '';
    foreach (take_flashes() as [$t,$m]) $flash .= '<div class="alert ' . e($t) . '">' . e($m) . '</div>';
    $demo = is_demo() ? '<div class="demo">DEMO MODE — SQLite demo database, sample pricing, email/GeoIP not connected. Set up MySQL via install.php for production.</div>' : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . e($title) . ' · ' . $name . '</title><link rel="stylesheet" href="assets/style.css"></head><body>'
        . '<header><a class="logo" href="?r=home">' . $name . '</a><nav>' . $nav . '</nav></header>'
        . $demo . '<main>' . $flash . $body . '</main>'
        . '<footer>' . $name . ' (placeholder brand — rename in config) · <a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · <a href="?r=report">Report abuse</a></footer>'
        . '<script src="assets/app.js"></script></body></html>';
}
function err_page(string $msg, int $code=400): void { http_response_code($code); layout('Error','<h1>Something went wrong</h1><div class="alert err">'.e($msg).'</div><p><a href="?r=home">Back home</a></p>'); exit; }
function bars(array $daily): string {
    $max = max(1, max($daily ?: [0])); $h = '<div class="bars">';
    foreach ($daily as $d=>$c) $h .= '<div class="bar" title="'.e($d).': '.$c.'"><div style="height:'.round($c/$max*100).'%"></div><span>'.e(substr($d,5)).'</span></div>';
    return $h . '</div>';
}
function split_table(array $rows, string $label): string {
    if (!$rows) return '<p class="muted">No data yet.</p>';
    $total = array_sum(array_column($rows,'c')); $h='<table><tr><th>'.e($label).'</th><th>Clicks</th><th>%</th></tr>';
    foreach ($rows as $row) $h.='<tr><td>'.e($row['k']?:'(direct/none)').'</td><td>'.(int)$row['c'].'</td><td>'.($total?round($row['c']/$total*100):0).'%</td></tr>';
    return $h.'</table>';
}
function own_link(array $user,int $id): array {
    $link=one('SELECT * FROM links WHERE id=? AND user_id=?',[$id,(int)$user['id']]);
    if (!$link) err_page('Link not found.',404);
    return $link;
}
function link_form_fields(array $v=[], bool $isNew=true): string {
    $f=fn(string $k): string => e($v[$k]??'');
    $h='<label>Destination URL<input name="destination" id="destination" placeholder="https://example.com/very/long/path" value="'.$f('destination').'" required></label>';
    if ($isNew) {
        $h.='<fieldset><legend>UTM builder (optional)</legend><div class="grid3">'
          .'<label>utm_source<input id="utm_source" name="utm_source"></label><label>utm_medium<input id="utm_medium" name="utm_medium"></label>'
          .'<label>utm_campaign<input id="utm_campaign" name="utm_campaign"></label><label>utm_term<input id="utm_term" name="utm_term"></label>'
          .'<label>utm_content<input id="utm_content" name="utm_content"></label></div>'
          .'<p class="muted">Final URL: <code id="utm-preview"></code></p></fieldset>'
          .'<label>Custom slug (optional, 3–64 chars)<input name="slug" placeholder="leave blank for random" value="'.$f('slug').'"></label>';
    }
    $h.='<div class="grid3"><label>Title<input name="title" value="'.$f('title').'"></label><label>Tags (comma separated)<input name="tags" value="'.$f('tags').'"></label>'
      .'<label>Expiry (optional)<input type="datetime-local" name="expires_at" value="'.e(!empty($v['expires_at'])?str_replace(' ','T',substr($v['expires_at'],0,16)):'').'"></label>'
      .'<label>Click cap (optional)<input type="number" name="click_cap" min="1" value="'.$f('click_cap').'"></label>'
      .'<label>'.($isNew?'Link password (optional)':'New link password (blank = keep, "-" = remove)').'<input type="password" name="password"></label></div>'
      .'<label>Notes<textarea name="notes" rows="2">'.$f('notes').'</textarea></label>'
      .'<label class="check"><input type="checkbox" name="interstitial" value="1"'.(!empty($v['interstitial'])?' checked':'').'> Show safety preview page before redirecting</label>';
    return $h;
}

try {
switch ($r) {
case 'home': {
    $body='<section class="hero"><h1>Short links with honest analytics</h1>'
      .'<p>Custom slugs, expiry and click caps, password-protected links, UTM builder, bulk import, CSV export and a token API. Clicks are counted with hashed IPs — no raw tracking, no faked geography.</p>'
      .'<p><a class="btn" href="?r=register">Create free account</a> <a class="btn ghost" href="?r=features">See features</a></p>'
      .'<p class="muted">Link creation is account-only (anti-abuse). Redirects and abuse reports are public.</p></section>'
      .'<section class="cards"><div class="card"><h3>Control</h3><p>Edit destinations, disable, expire or cap clicks anytime.</p></div>'
      .'<div class="card"><h3>Analytics</h3><p>Per-day clicks, referrers, device/browser split, unique-visitor estimate.</p></div>'
      .'<div class="card"><h3>Safety</h3><p>Dangerous schemes and private-IP destinations blocked; public abuse reports with admin queue and safety interstitial.</p></div></section>';
    layout('Home',$body); break; }
case 'features':
    layout('Features','<h1>Features</h1><ul class="feat"><li>Random slugs (unambiguous alphabet, collision retry) + custom slugs with reserved-word blocklist</li>'
      .'<li>Destination validation: http/https only, no embedded credentials, localhost/private-IP blocked by config</li>'
      .'<li>Expiry dates, click caps, password-protected links, enable/disable, edit destination</li>'
      .'<li>Bulk create via CSV paste with per-row errors; UTM builder helper</li>'
      .'<li>Analytics per link + dashboard: totals, per-day chart, referrer/device/browser splits, unique-visitor estimate (labelled)</li>'
      .'<li>CSV export of links and clicks; token-authenticated JSON API (create/list/stats)</li>'
      .'<li>Public abuse report → admin queue → disable / safety interstitial</li></ul>'
      .'<p class="muted">Not connected: email, payment gateway, GeoIP country lookup (country is never faked). See README.</p>'); break;
case 'pricing': {
    $h='<h1>Pricing</h1><p class="alert">SAMPLE pricing — owner must set real prices. No payment gateway is connected; nothing can be charged.</p><section class="cards">';
    foreach (sample_plans() as [$n,$p,$feats]) { $h.='<div class="card"><h3>'.e($n).'</h3><p class="price">₹'.e(number_format($p)).'/month</p><ul>'; foreach($feats as $f)$h.='<li>'.e($f).'</li>'; $h.='</ul></div>'; }
    layout('Pricing',$h.'</section>'); break; }
case 'faq':
    layout('FAQ','<h1>FAQ</h1><h3>Can guests create links?</h3><p>No — creation is account-only to reduce abuse. Anyone can follow a short link or report one.</p>'
      .'<h3>What click data is stored?</h3><p>Time, referrer domain, coarse device/browser, hashed IP/user-agent. Raw IPs are never stored and country lookup is not connected (no GeoIP), so no country stats are shown.</p>'
      .'<h3>API?</h3><p>Generate a token under Profile &amp; API, then call <code>?r=api&amp;action=create|list|stats</code> with <code>Authorization: Bearer TOKEN</code>. See README.</p>'); break;
case 'privacy':
    layout('Privacy','<h1>Privacy policy</h1><p class="alert">Placeholder — owner must review and replace with a real policy before launch.</p><p>Click analytics store hashed identifiers only. Account data is used to provide the service.</p>'); break;
case 'terms':
    layout('Terms','<h1>Terms of service</h1><p class="alert">Placeholder — owner must review and replace with real terms before launch.</p><p>No phishing, malware or illegal destinations. Admins may disable abusive links without notice.</p>'); break;

case 'register': case 'login': {
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        try {
            if ($r==='register') { $u=register_user((string)$_POST['name'],(string)$_POST['email'],(string)$_POST['password']); session_login($u); flash('Welcome!'.((int)$u['is_admin']?' You are the first user, so you are admin.':'')); }
            else { $u=login_user((string)$_POST['email'],(string)$_POST['password']); session_login($u); flash('Logged in.'); }
            redirect('?r=dashboard');
        } catch (Throwable $ex) { flash($ex->getMessage(),'err'); redirect('?r='.$r); }
    }
    $body='<h1>'.($r==='register'?'Create account':'Login').'</h1><form method="post" class="form narrow">'.csrf_field()
      .($r==='register'?'<label>Name<input name="name" required></label>':'')
      .'<label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password" required></label>'
      .'<button class="btn">'.($r==='register'?'Sign up':'Login').'</button>'
      .($r==='login'?'<p><a href="?r=forgot">Forgot password?</a></p>':'<p>Already have an account? <a href="?r=login">Login</a></p>').'</form>';
    layout(ucfirst($r),$body); break; }
case 'logout':
    if ($_SERVER['REQUEST_METHOD']==='POST') { csrf_check(); start_session(); $_SESSION=[]; session_destroy(); }
    redirect('?r=home');
case 'forgot': {
    $msg='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        $u=one('SELECT * FROM users WHERE email=?',[strtolower(trim((string)$_POST['email']))]);
        if ($u) { $token=make_reset_token($u);
            $msg = is_demo()
              ? '<div class="alert">Email is NOT connected. Demo only — reset link: <a href="?r=reset&token='.e($token).'">?r=reset&amp;token='.e($token).'</a> (valid 1 hour)</div>'
              : '<div class="alert err">Email sending is not configured on this installation, so no reset email was sent. Contact the site owner.</div>';
        } else $msg='<div class="alert">If that email exists, a reset link would be sent (email not connected in this build).</div>';
    }
    layout('Forgot password','<h1>Forgot password</h1>'.$msg.'<form method="post" class="form narrow">'.csrf_field().'<label>Email<input type="email" name="email" required></label><button class="btn">Request reset</button></form>');
    break; }
case 'reset': {
    $token=(string)($_GET['token']??$_POST['token']??'');
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        try { reset_password($token,(string)$_POST['password']); flash('Password updated. Login now.'); redirect('?r=login'); }
        catch (Throwable $ex) { flash($ex->getMessage(),'err'); redirect('?r=reset&token='.urlencode($token)); }
    }
    layout('Reset password','<h1>Reset password</h1><form method="post" class="form narrow">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'"><label>New password<input type="password" name="password" required></label><button class="btn">Set password</button></form>');
    break; }
case 'profile': {
    $u=require_login(); $newToken='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check(); $action=(string)($_POST['action']??'');
        try {
            if ($action==='password') {
                if (!password_verify((string)$_POST['current'],$u['password_hash'])) throw new InvalidArgumentException('Current password is wrong.');
                if (strlen((string)$_POST['new'])<8) throw new InvalidArgumentException('New password must be at least 8 characters.');
                q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?',[password_hash((string)$_POST['new'],PASSWORD_DEFAULT),now(),(int)$u['id']]);
                flash('Password changed.'); redirect('?r=profile');
            } elseif ($action==='token_create') {
                $newToken=create_api_token((int)$u['id'],(string)($_POST['token_name']??''));
                flash('API token created — copy it now, it is shown only once.');
            } elseif ($action==='token_revoke') {
                q('UPDATE api_tokens SET revoked_at=? WHERE id=? AND user_id=?',[now(),(int)$_POST['id'],(int)$u['id']]);
                audit((int)$u['id'],'api_token_revoke','#'.(int)$_POST['id']); flash('Token revoked.'); redirect('?r=profile');
            } else {
                $name=trim((string)$_POST['name']); if($name==='') throw new InvalidArgumentException('Name required.');
                q('UPDATE users SET name=?,updated_at=? WHERE id=?',[$name,now(),(int)$u['id']]); flash('Profile updated.'); redirect('?r=profile');
            }
        } catch (Throwable $ex) { flash($ex->getMessage(),'err'); redirect('?r=profile'); }
    }
    $tokens=all('SELECT * FROM api_tokens WHERE user_id=? ORDER BY created_at DESC',[(int)$u['id']]);
    $h='<h1>Profile &amp; API</h1><form method="post" class="form narrow">'.csrf_field().'<label>Name<input name="name" value="'.e($u['name']).'"></label><label>Email<input value="'.e($u['email']).'" disabled></label><button class="btn">Save</button></form>'
      .'<h2>Change password</h2><form method="post" class="form narrow">'.csrf_field().'<input type="hidden" name="action" value="password"><label>Current<input type="password" name="current" required></label><label>New<input type="password" name="new" required></label><button class="btn">Change</button></form>'
      .'<h2>API tokens</h2><p class="muted">Use as <code>Authorization: Bearer TOKEN</code> with <code>?r=api&amp;action=create|list|stats</code>. Only a hash is stored.</p>';
    if ($newToken!=='') $h.='<div class="alert">New token: <code>'.e($newToken).'</code></div>';
    $h.='<form method="post" class="row">'.csrf_field().'<input type="hidden" name="action" value="token_create"><input name="token_name" placeholder="Token name (e.g. Zapier)"><button class="btn small">Generate token</button></form>';
    if ($tokens) { $h.='<table><tr><th>Name</th><th>Created</th><th>Last used</th><th>Status</th><th></th></tr>';
      foreach($tokens as $t) $h.='<tr><td>'.e($t['name']).'</td><td>'.e($t['created_at']).'</td><td>'.e($t['last_used_at']??'never').'</td><td>'.($t['revoked_at']?'revoked':'active').'</td>'
        .'<td>'.($t['revoked_at']?'':'<form method="post">'.csrf_field().'<input type="hidden" name="action" value="token_revoke"><input type="hidden" name="id" value="'.(int)$t['id'].'"><button class="btn small danger">Revoke</button></form>').'</td></tr>';
      $h.='</table>'; }
    layout('Profile & API',$h); break; }

case 'dashboard': {
    $u=require_login();
    $total=(int)one('SELECT COUNT(*) c FROM links WHERE user_id=?',[(int)$u['id']])['c'];
    $clicks=(int)one('SELECT COALESCE(SUM(click_count),0) c FROM links WHERE user_id=?',[(int)$u['id']])['c'];
    $daily=daily_counts('clicks','clicked_at','link_id IN (SELECT id FROM links WHERE user_id=?)',[(int)$u['id']]);
    $top=all('SELECT * FROM links WHERE user_id=? ORDER BY click_count DESC LIMIT 5',[(int)$u['id']]);
    $h='<h1>Dashboard</h1><section class="cards"><div class="card"><h3>'.$total.'</h3><p>Short links</p></div><div class="card"><h3>'.$clicks.'</h3><p>Total clicks</p></div></section>'
      .'<h2>Clicks, last 14 days (UTC)</h2>'.bars($daily)
      .'<p><a class="btn" href="?r=new">New link</a> <a class="btn ghost" href="?r=links">My links</a> <a class="btn ghost" href="?r=bulk">Bulk import</a> <a class="btn ghost" href="?r=export_links">Export links CSV</a></p><h2>Top links</h2>';
    if (!$top) $h.='<p class="muted">No links yet.</p>'; else { $h.='<table><tr><th>Slug</th><th>Destination</th><th>Clicks</th><th></th></tr>';
      foreach($top as $l) $h.='<tr><td>'.e($l['slug']).'</td><td class="wrap">'.e($l['destination']).'</td><td>'.(int)$l['click_count'].'</td><td><a href="?r=view&id='.(int)$l['id'].'">Analytics</a></td></tr>'; $h.='</table>'; }
    layout('Dashboard',$h); break; }

case 'new': {
    $u=require_login();
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        try {
            $dest=build_utm_url((string)$_POST['destination'],[
                'source'=>$_POST['utm_source']??'','medium'=>$_POST['utm_medium']??'','campaign'=>$_POST['utm_campaign']??'',
                'term'=>$_POST['utm_term']??'','content'=>$_POST['utm_content']??'']);
            $link=create_link((int)$u['id'],array_merge($_POST,['destination'=>$dest]));
            flash('Short link created: '.short_url($link)); redirect('?r=view&id='.(int)$link['id']);
        } catch (Throwable $ex) { flash($ex->getMessage(),'err'); redirect('?r=new'); }
    }
    layout('New link','<h1>New short link</h1><form method="post" class="form">'.csrf_field().link_form_fields().'<button class="btn">Create link</button></form>');
    break; }

case 'bulk': {
    $u=require_login(); $result='';
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        $rows=parse_bulk_csv((string)($_POST['csv']??''));
        if (count($rows)>200) { flash('Bulk import is limited to 200 rows at a time.','err'); redirect('?r=bulk'); }
        $ok=0; $lines='';
        foreach ($rows as $i=>$row) {
            try { $link=create_link((int)$u['id'],$row); $ok++; $lines.='<tr><td>'.($i+1).'</td><td>OK</td><td>'.e(short_url($link)).'</td></tr>'; }
            catch (Throwable $ex) { $lines.='<tr><td>'.($i+1).'</td><td>Error</td><td>'.e($ex->getMessage()).' ('.e($row['destination']).')</td></tr>'; }
        }
        $result='<div class="alert">Imported '.$ok.' of '.count($rows).' rows.</div><table><tr><th>Row</th><th>Result</th><th>Detail</th></tr>'.$lines.'</table>';
    }
    layout('Bulk import','<h1>Bulk create links</h1><p class="muted">One per line: <code>destination,custom-slug,title</code> (slug/title optional, header row optional, max 200 rows).</p>'.$result
      .'<form method="post" class="form">'.csrf_field().'<label>CSV<textarea name="csv" rows="10" placeholder="https://example.com/a,offer-a,Offer A&#10;https://example.com/b,,Offer B"></textarea></label><button class="btn">Import</button></form>');
    break; }

case 'links': {
    $u=require_login();
    $search=trim((string)($_GET['q']??''));
    $sql='SELECT * FROM links WHERE user_id=?'; $args=[(int)$u['id']];
    if ($search!==''){ $sql.=' AND (slug LIKE ? OR destination LIKE ? OR title LIKE ? OR tags LIKE ?)'; $like='%'.$search.'%'; $args=[$args[0],$like,$like,$like,$like]; }
    $rows=all($sql.' ORDER BY created_at DESC',$args);
    $h='<h1>My links</h1><form method="get" class="row"><input type="hidden" name="r" value="links"><input name="q" placeholder="Search slug/destination/title/tags" value="'.e($search).'">'
      .'<button class="btn small">Search</button> <a class="btn small ghost" href="?r=new">New</a> <a class="btn small ghost" href="?r=bulk">Bulk</a> <a class="btn small ghost" href="?r=export_links">Export CSV</a></form>';
    if (!$rows) $h.='<p class="muted">No links found.</p>';
    else { $h.='<table><tr><th>Short link</th><th>Destination</th><th>Status</th><th>Clicks</th><th></th></tr>';
      foreach($rows as $l) $h.='<tr><td><a href="'.e(short_url($l)).'" target="_blank" rel="noopener">'.e($l['slug']).'</a> <button class="btn small ghost" data-copy="'.e(short_url($l)).'">Copy</button>'.($l['password_hash']?' 🔒':'').'</td>'
        .'<td class="wrap">'.e($l['destination']).($l['title']?'<br><span class="muted">'.e($l['title']).'</span>':'').'</td><td>'.e(link_status($l)).'</td><td>'.(int)$l['click_count'].'</td>'
        .'<td><a href="?r=view&id='.(int)$l['id'].'">Analytics</a> · <a href="?r=edit&id='.(int)$l['id'].'">Edit</a></td></tr>';
      $h.='</table>'; }
    layout('My links',$h); break; }

case 'edit': {
    $u=require_login(); $link=own_link($u,(int)($_GET['id']??$_POST['id']??0));
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check(); $action=(string)($_POST['action']??'save');
        try {
            if ($action==='toggle') { q('UPDATE links SET is_enabled=?,updated_at=? WHERE id=?',[(int)$link['is_enabled']?0:1,now(),(int)$link['id']]); audit((int)$u['id'],'link_toggle',$link['slug']); flash('Updated.'); }
            elseif ($action==='delete') { q('DELETE FROM clicks WHERE link_id=?',[(int)$link['id']]); q('DELETE FROM links WHERE id=?',[(int)$link['id']]); audit((int)$u['id'],'link_delete',$link['slug']); flash('Deleted.'); redirect('?r=links'); }
            else {
                $dest=validate_destination((string)$_POST['destination']);
                $expires=trim((string)($_POST['expires_at']??''))?:null;
                if ($expires!==null){ $ts=strtotime($expires); if($ts===false) throw new InvalidArgumentException('Invalid expiry.'); $expires=gmdate('Y-m-d H:i:s',$ts); }
                $cap=trim((string)($_POST['click_cap']??'')); $cap=$cap===''?null:max(1,(int)$cap);
                $pw=(string)($_POST['password']??'');
                $pwHash=$pw==='-'?null:($pw!==''?password_hash($pw,PASSWORD_DEFAULT):$link['password_hash']);
                q('UPDATE links SET destination=?,title=?,notes=?,tags=?,expires_at=?,click_cap=?,password_hash=?,interstitial=?,updated_at=? WHERE id=?',
                  [$dest,mb_substr(trim((string)$_POST['title']),0,160),mb_substr(trim((string)$_POST['notes']),0,500),mb_substr(trim((string)$_POST['tags']),0,255),
                   $expires,$cap,$pwHash,!empty($_POST['interstitial'])?1:0,now(),(int)$link['id']]);
                audit((int)$u['id'],'link_edit',$link['slug']); flash('Saved.');
            }
        } catch (Throwable $ex) { flash($ex->getMessage(),'err'); }
        redirect('?r=edit&id='.(int)$link['id']);
    }
    $h='<h1>Edit /'.e($link['slug']).'</h1><p>Short link: <code>'.e(short_url($link)).'</code> <button class="btn small ghost" data-copy="'.e(short_url($link)).'">Copy</button> · Status: '.e(link_status($link)).' · Clicks: '.(int)$link['click_count'].($link['reported_count']?' · Reports: '.(int)$link['reported_count']:'').'</p>'
      .'<form method="post" class="form">'.csrf_field().link_form_fields($link,false).'<button class="btn">Save</button></form>'
      .'<div class="row"><form method="post">'.csrf_field().'<input type="hidden" name="action" value="toggle"><button class="btn ghost">'.((int)$link['is_enabled']?'Disable':'Enable').'</button></form>'
      .'<form method="post" onsubmit="return confirm(\'Delete this link and its click history?\')">'.csrf_field().'<input type="hidden" name="action" value="delete"><button class="btn danger">Delete</button></form></div>';
    layout('Edit link',$h); break; }

case 'view': {
    $u=require_login(); $link=own_link($u,(int)($_GET['id']??0));
    $daily=daily_counts('clicks','clicked_at','link_id=?',[(int)$link['id']]);
    $refs=all('SELECT referrer_domain k,COUNT(*) c FROM clicks WHERE link_id=? GROUP BY referrer_domain ORDER BY c DESC LIMIT 10',[(int)$link['id']]);
    $devices=all('SELECT device k,COUNT(*) c FROM clicks WHERE link_id=? GROUP BY device ORDER BY c DESC',[(int)$link['id']]);
    $browsers=all('SELECT browser k,COUNT(*) c FROM clicks WHERE link_id=? GROUP BY browser ORDER BY c DESC',[(int)$link['id']]);
    $uniq=(int)one('SELECT COUNT(DISTINCT visitor_hash) c FROM clicks WHERE link_id=?',[(int)$link['id']])['c'];
    $recent=all('SELECT * FROM clicks WHERE link_id=? ORDER BY clicked_at DESC LIMIT 20',[(int)$link['id']]);
    $h='<h1>Analytics — /'.e($link['slug']).'</h1><p>Short link: <code>'.e(short_url($link)).'</code> <button class="btn small ghost" data-copy="'.e(short_url($link)).'">Copy</button><br>Destination: <span class="wrap">'.e($link['destination']).'</span></p>'
      .'<section class="cards"><div class="card"><h3>'.(int)$link['click_count'].'</h3><p>Total clicks</p></div>'
      .'<div class="card"><h3>'.$uniq.'</h3><p>Unique visitors (estimate, hashed IP+UA)</p></div><div class="card"><h3>'.e(link_status($link)).'</h3><p>Status</p></div></section>'
      .'<h2>Clicks per day (14 days, UTC)</h2>'.bars($daily)
      .'<div class="grid2"><section><h2>Referrer domains</h2>'.split_table($refs,'Domain').'</section><section><h2>Device</h2>'.split_table($devices,'Device').'<h2>Browser</h2>'.split_table($browsers,'Browser').'</section></div>'
      .'<p class="muted">Country: not available — GeoIP is not connected, so it is not faked. IPs are stored hashed only.</p>'
      .'<p><a class="btn small ghost" href="?r=export_clicks&id='.(int)$link['id'].'">Export clicks CSV</a> <a class="btn small ghost" href="?r=edit&id='.(int)$link['id'].'">Edit link</a></p><h2>Recent clicks</h2>';
    if (!$recent) $h.='<p class="muted">No clicks yet.</p>';
    else { $h.='<table><tr><th>Time (UTC)</th><th>Device</th><th>Browser</th><th>Referrer</th></tr>';
      foreach($recent as $c) $h.='<tr><td>'.e($c['clicked_at']).'</td><td>'.e($c['device']).'</td><td>'.e($c['browser']).'</td><td class="wrap">'.e($c['referrer']?:'(direct)').'</td></tr>'; $h.='</table>'; }
    layout('Analytics',$h); break; }

case 'export_links': {
    $u=require_login();
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="links.csv"');
    echo csv_line(['slug','short_url','destination','title','tags','status','clicks','created_at']);
    foreach (all('SELECT * FROM links WHERE user_id=? ORDER BY created_at',[(int)$u['id']]) as $l)
        echo csv_line([$l['slug'],short_url($l),$l['destination'],$l['title'],$l['tags'],link_status($l),$l['click_count'],$l['created_at']]);
    exit; }
case 'export_clicks': {
    $u=require_login(); $link=own_link($u,(int)($_GET['id']??0));
    header('Content-Type: text/csv'); header('Content-Disposition: attachment; filename="clicks-'.$link['slug'].'.csv"');
    echo csv_line(['clicked_at_utc','referrer','referrer_domain','device','browser']);
    foreach (all('SELECT * FROM clicks WHERE link_id=? ORDER BY clicked_at',[(int)$link['id']]) as $c)
        echo csv_line([$c['clicked_at'],$c['referrer'],$c['referrer_domain'],$c['device'],$c['browser']]);
    exit; }

case 'go': {
    $slug=(string)($_GET['s']??'');
    $link=one('SELECT * FROM links WHERE slug=?',[$slug]);
    if (!$link) err_page('This short link does not exist.',404);
    $status=link_status($link);
    if ($status!=='active') err_page('This link is '.$status.'.',410);
    // Password gate
    if (!empty($link['password_hash']) && empty($_SESSION['unlock_'.(int)$link['id']])) {
        if ($_SERVER['REQUEST_METHOD']==='POST') {
            csrf_check();
            if (password_verify((string)($_POST['password']??''),$link['password_hash'])) {
                $_SESSION['unlock_'.(int)$link['id']]=1;
            } else { flash('Wrong password.','err'); redirect('?r=go&s='.urlencode($slug)); }
        } else {
            layout('Password required','<h1>Password required</h1><p>This link is password-protected.</p><form method="post" class="form narrow">'.csrf_field()
              .'<label>Password<input type="password" name="password" required></label><button class="btn">Unlock</button></form>');
            break;
        }
    }
    // Safety interstitial (owner-enabled or report threshold reached)
    if (link_needs_interstitial($link) && empty($_GET['confirm']) && $_SERVER['REQUEST_METHOD']!=='POST') {
        layout('Check this link','<h1>Before you continue</h1><p>This short link goes to:</p><p><code class="wrap">'.e($link['destination']).'</code></p>'
          .((int)$link['reported_count']>0?'<p class="alert err">This link has been reported '.(int)$link['reported_count'].' time(s). Proceed only if you trust it.</p>':'')
          .'<p><a class="btn" href="?r=go&s='.e(urlencode($slug)).'&confirm=1">Continue to destination</a> <a class="btn ghost" href="?r=report&s='.e(urlencode($slug)).'">Report this link</a></p>');
        break;
    }
    try { $dest=record_click($link,(string)($_SERVER['HTTP_REFERER']??''),(string)($_SERVER['HTTP_USER_AGENT']??''),client_ip()); }
    catch (Throwable $ex) { err_page($ex->getMessage(),410); }
    header('Location: '.$dest,true,302); exit; }

case 'report': {
    $slug=(string)($_GET['s']??$_POST['slug']??'');
    if ($_SERVER['REQUEST_METHOD']==='POST') {
        csrf_check();
        $slug=trim((string)$_POST['slug']); $reason=(string)$_POST['reason'];
        if (!in_array($reason,['phishing','malware','spam','illegal','other'],true)) $reason='other';
        $link=one('SELECT * FROM links WHERE slug=?',[$slug]);
        // Rate-limit: max 5 reports/hour per hashed IP
        $since=gmdate('Y-m-d H:i:s',time()-3600);
        $n=(int)one('SELECT COUNT(*) c FROM reports WHERE reporter_ip_hash=? AND created_at>?',[ip_hash(client_ip()),$since])['c'];
        if ($n>=5) { flash('Report limit reached for now.','err'); redirect('?r=report'); }
        q('INSERT INTO reports(link_id,slug,reason,detail,reporter_ip_hash,created_at) VALUES(?,?,?,?,?,?)',
          [$link?(int)$link['id']:null,mb_substr($slug,0,64),$reason,mb_substr(trim((string)$_POST['detail']),0,500),ip_hash(client_ip()),now()]);
        if ($link) q('UPDATE links SET reported_count=reported_count+1 WHERE id=?',[(int)$link['id']]);
        flash('Report received. An admin will review it.'); redirect('?r=home');
    }
    layout('Report abuse','<h1>Report a short link</h1><form method="post" class="form narrow">'.csrf_field()
      .'<label>Slug (the part after s=)<input name="slug" value="'.e($slug).'" required></label>'
      .'<label>Reason<select name="reason"><option>phishing</option><option>malware</option><option>spam</option><option>illegal</option><option>other</option></select></label>'
      .'<label>Detail<textarea name="detail" rows="3"></textarea></label><button class="btn">Submit report</button></form>');
    break; }

case 'api': {
    header('Content-Type: application/json');
    $auth=(string)($_SERVER['HTTP_AUTHORIZATION']??'');
    $token=str_starts_with($auth,'Bearer ') ? substr($auth,7) : (string)($_SERVER['HTTP_X_API_TOKEN']??'');
    $apiUser=api_user_from_token(trim($token));
    if (!$apiUser) { http_response_code(401); echo json_encode(['error'=>'Invalid or revoked API token.']); exit; }
    $action=(string)($_GET['action']??'');
    try {
        if ($action==='create') {
            if ($_SERVER['REQUEST_METHOD']!=='POST') throw new InvalidArgumentException('Use POST for create.');
            $body=json_decode((string)file_get_contents('php://input'),true) ?: $_POST;
            $link=create_link((int)$apiUser['id'],$body);
            echo json_encode(['slug'=>$link['slug'],'short_url'=>short_url($link),'destination'=>$link['destination']]);
        } elseif ($action==='list') {
            $rows=all('SELECT slug,destination,title,tags,click_count,is_enabled,created_at FROM links WHERE user_id=? ORDER BY created_at DESC LIMIT 200',[(int)$apiUser['id']]);
            foreach ($rows as &$row) $row['short_url']=base_url().'?r=go&s='.$row['slug'];
            echo json_encode(['links'=>$rows]);
        } elseif ($action==='stats') {
            $slug=(string)($_GET['slug']??'');
            $link=one('SELECT * FROM links WHERE slug=? AND user_id=?',[$slug,(int)$apiUser['id']]);
            if (!$link) { http_response_code(404); echo json_encode(['error'=>'Link not found.']); exit; }
            echo json_encode(['slug'=>$link['slug'],'destination'=>$link['destination'],'status'=>link_status($link),
                'total_clicks'=>(int)$link['click_count'],
                'unique_visitors_estimate'=>(int)one('SELECT COUNT(DISTINCT visitor_hash) c FROM clicks WHERE link_id=?',[(int)$link['id']])['c'],
                'daily'=>daily_counts('clicks','clicked_at','link_id=?',[(int)$link['id']])]);
        } else { http_response_code(400); echo json_encode(['error'=>'action must be create, list or stats.']); }
    } catch (Throwable $ex) { http_response_code(422); echo json_encode(['error'=>$ex->getMessage()]); }
    exit; }

case 'admin': {
    $u=require_admin();
    $stats=['Users'=>(int)one('SELECT COUNT(*) c FROM users')['c'],'Links'=>(int)one('SELECT COUNT(*) c FROM links')['c'],
            'Clicks'=>(int)one('SELECT COUNT(*) c FROM clicks')['c'],'Open reports'=>(int)one("SELECT COUNT(*) c FROM reports WHERE status='open'")['c']];
    $h='<h1>Admin</h1><section class="cards">'; foreach($stats as $k=>$v)$h.='<div class="card"><h3>'.$v.'</h3><p>'.e($k).'</p></div>';
    $h.='</section><p><a class="btn" href="?r=admin_reports">Abuse reports</a> <a class="btn ghost" href="?r=admin_links">Moderate links</a> <a class="btn ghost" href="?r=admin_users">Users</a> <a class="btn ghost" href="?r=admin_audit">Audit log</a></p>';
    layout('Admin',$h); break; }
case 'admin_reports': {
    $u=require_admin();
    if ($_SERVER['REQUEST_METHOD']==='POST'){ csrf_check(); $id=(int)$_POST['id']; $action=(string)$_POST['action'];
        $rep=one('SELECT * FROM reports WHERE id=?',[$id]);
        if ($rep){
            if ($action==='disable' && $rep['link_id']) { q('UPDATE links SET is_enabled=0 WHERE id=?',[(int)$rep['link_id']]); audit((int)$u['id'],'admin_link_disable_report',$rep['slug']); }
            if ($action==='interstitial' && $rep['link_id']) { q('UPDATE links SET interstitial=1 WHERE id=?',[(int)$rep['link_id']]); audit((int)$u['id'],'admin_link_interstitial',$rep['slug']); }
            q('UPDATE reports SET status=? WHERE id=?',[$action==='dismiss'?'dismissed':'actioned',$id]);
        }
        redirect('?r=admin_reports'); }
    $rows=all('SELECT * FROM reports ORDER BY (status=\'open\') DESC, created_at DESC LIMIT 200');
    $h='<h1>Abuse reports</h1>'; if(!$rows)$h.='<p class="muted">No reports.</p>';
    else { $h.='<table><tr><th>Slug</th><th>Reason</th><th>Detail</th><th>Status</th><th>Time</th><th></th></tr>';
      foreach($rows as $row) $h.='<tr><td>'.e($row['slug']).'</td><td>'.e($row['reason']).'</td><td class="wrap">'.e($row['detail']).'</td><td>'.e($row['status']).'</td><td>'.e($row['created_at']).'</td>'
        .'<td>'.($row['status']==='open'?'<form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$row['id'].'"><button class="btn small danger" name="action" value="disable">Disable link</button><button class="btn small ghost" name="action" value="interstitial">Interstitial</button><button class="btn small ghost" name="action" value="dismiss">Dismiss</button></form>':'').'</td></tr>';
      $h.='</table>'; }
    layout('Abuse reports',$h); break; }
case 'admin_links': {
    $u=require_admin();
    if ($_SERVER['REQUEST_METHOD']==='POST'){ csrf_check(); $id=(int)$_POST['id']; $action=(string)$_POST['action'];
        $t=one('SELECT * FROM links WHERE id=?',[$id]);
        if ($t){ if($action==='toggle'){ q('UPDATE links SET is_enabled=? WHERE id=?',[(int)$t['is_enabled']?0:1,$id]); audit((int)$u['id'],'admin_link_toggle',$t['slug']); }
                 elseif($action==='interstitial'){ q('UPDATE links SET interstitial=? WHERE id=?',[(int)$t['interstitial']?0:1,$id]); audit((int)$u['id'],'admin_link_interstitial',$t['slug']); }
                 elseif($action==='delete'){ q('DELETE FROM clicks WHERE link_id=?',[$id]); q('DELETE FROM links WHERE id=?',[$id]); audit((int)$u['id'],'admin_link_delete',$t['slug']); } }
        redirect('?r=admin_links'); }
    $rows=all('SELECT l.*,u.email FROM links l JOIN users u ON u.id=l.user_id ORDER BY l.created_at DESC LIMIT 200');
    $h='<h1>Moderate links</h1><table><tr><th>Slug</th><th>Owner</th><th>Destination</th><th>Status</th><th>Clicks/Reports</th><th></th></tr>';
    foreach($rows as $row) $h.='<tr><td>'.e($row['slug']).'</td><td>'.e($row['email']).'</td><td class="wrap">'.e($row['destination']).'</td><td>'.e(link_status($row)).((int)$row['interstitial']?' +interstitial':'').'</td><td>'.(int)$row['click_count'].' / '.(int)$row['reported_count'].'</td>'
      .'<td><form method="post" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$row['id'].'"><button class="btn small ghost" name="action" value="toggle">'.((int)$row['is_enabled']?'Disable':'Enable').'</button><button class="btn small ghost" name="action" value="interstitial">Interstitial</button><button class="btn small danger" name="action" value="delete" onclick="return confirm(\'Delete?\')">Delete</button></form></td></tr>';
    layout('Moderate links',$h.'</table>'); break; }
case 'admin_users': {
    $u=require_admin();
    if ($_SERVER['REQUEST_METHOD']==='POST'){ csrf_check(); $id=(int)$_POST['id'];
        if ($id!==(int)$u['id']){ $t=one('SELECT * FROM users WHERE id=?',[$id]); if($t){ q('UPDATE users SET is_active=? WHERE id=?',[(int)$t['is_active']?0:1,$id]); audit((int)$u['id'],'admin_user_toggle',$t['email']); } }
        redirect('?r=admin_users'); }
    $rows=all('SELECT u.*, (SELECT COUNT(*) FROM links WHERE user_id=u.id) links FROM users u ORDER BY u.created_at');
    $h='<h1>Users</h1><table><tr><th>Name</th><th>Email</th><th>Admin</th><th>Active</th><th>Links</th><th></th></tr>';
    foreach($rows as $row) $h.='<tr><td>'.e($row['name']).'</td><td>'.e($row['email']).'</td><td>'.((int)$row['is_admin']?'yes':'').'</td><td>'.((int)$row['is_active']?'yes':'no').'</td><td>'.(int)$row['links'].'</td><td><form method="post">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$row['id'].'"><button class="btn small ghost">'.((int)$row['is_active']?'Disable':'Enable').'</button></form></td></tr>';
    layout('Admin users',$h.'</table>'); break; }
case 'admin_audit': {
    require_admin();
    $rows=all('SELECT a.*,u.email FROM audit_logs a LEFT JOIN users u ON u.id=a.actor_id ORDER BY a.id DESC LIMIT 200');
    $h='<h1>Audit log</h1><table><tr><th>Time (UTC)</th><th>Actor</th><th>Action</th><th>Detail</th></tr>';
    foreach($rows as $row) $h.='<tr><td>'.e($row['created_at']).'</td><td>'.e($row['email']??'').'</td><td>'.e($row['action']).'</td><td>'.e($row['detail']).'</td></tr>';
    layout('Audit log',$h.'</table>'); break; }

default: err_page('Page not found.',404);
}
} catch (Throwable $ex) {
    error_log($ex->getMessage());
    err_page(is_demo() ? $ex->getMessage() : 'Internal error.', 500);
}
