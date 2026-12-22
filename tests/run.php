<?php
declare(strict_types=1);
/* Unit tests on a temp SQLite DB. Usage: php tests/run.php (exit 1 on failure). */
$tmp = sys_get_temp_dir() . '/linkpulse_test_' . bin2hex(random_bytes(6)) . '.sqlite';
putenv('APP_SQLITE_PATH=' . $tmp);
register_shutdown_function(fn() => @unlink($tmp));
require dirname(__DIR__) . '/app/bootstrap.php';

$pass = 0; $fail = 0;
function ok(bool $cond, string $name): void { global $pass,$fail; if ($cond) { $pass++; echo "PASS $name\n"; } else { $fail++; echo "FAIL $name\n"; } }
function throws(callable $fn, string $name): void { try { $fn(); ok(false,$name); } catch (Throwable) { ok(true,$name); } }

/* ---- slug validation ---- */
ok(validate_slug('my-link_1')==='my-link_1','valid custom slug');
throws(fn()=>validate_slug('ab'),'slug too short rejected');
throws(fn()=>validate_slug('-abc'),'slug leading hyphen rejected');
throws(fn()=>validate_slug('bad slug!'),'slug bad chars rejected');
throws(fn()=>validate_slug('admin'),'reserved slug admin rejected');
throws(fn()=>validate_slug('API'),'reserved slug case-insensitive');
throws(fn()=>validate_slug('login'),'reserved slug login rejected');
$slugs=[]; for($i=0;$i<50;$i++) $slugs[]=make_slug();
ok(count(array_unique($slugs))===50,'random slugs unique-ish');
ok(!preg_match('/[0O1li]/',implode('',$slugs)),'random slug alphabet unambiguous');

/* ---- destination validation ---- */
ok(validate_destination('https://example.com/path?q=1')==='https://example.com/path?q=1','https destination ok');
ok(validate_destination('http://sub.example.co.in/')==='http://sub.example.co.in/','http destination ok');
throws(fn()=>validate_destination('javascript:alert(1)'),'javascript: rejected');
throws(fn()=>validate_destination('data:text/html;base64,PHNjcmlwdD4='),'data: rejected');
throws(fn()=>validate_destination('file:///etc/passwd'),'file: rejected');
throws(fn()=>validate_destination('ftp://example.com/'),'ftp: rejected');
throws(fn()=>validate_destination('https://user:pass@example.com/'),'embedded credentials rejected');
throws(fn()=>validate_destination('https://localhost/admin'),'localhost blocked');
throws(fn()=>validate_destination('http://127.0.0.1:8080/'),'loopback IP blocked');
throws(fn()=>validate_destination('http://192.168.1.1/router'),'private IP blocked');
throws(fn()=>validate_destination('http://10.0.0.5/'),'10.x private blocked');
throws(fn()=>validate_destination('http://[::1]/'),'IPv6 loopback blocked');
throws(fn()=>validate_destination('not a url'),'garbage rejected');
throws(fn()=>validate_destination(''),'empty rejected');

/* ---- UTM + CSV ---- */
ok(build_utm_url('https://example.com/p',['source'=>'google','medium'=>'cpc'])==='https://example.com/p?utm_source=google&utm_medium=cpc','UTM append');
ok(build_utm_url('https://example.com/p?a=1',['campaign'=>'diwali sale'])==='https://example.com/p?a=1&utm_campaign=diwali%20sale','UTM preserves query + encodes');
ok(build_utm_url('https://example.com/p',[])==='https://example.com/p','UTM empty no-op');
$rows=parse_bulk_csv("destination,slug,title\nhttps://example.com/a,offer-a,Offer A\nhttps://example.com/b,,\n");
ok(count($rows)===2 && $rows[0]['slug']==='offer-a' && $rows[1]['destination']==='https://example.com/b','bulk CSV parse with header');
ok(csv_line(['a"b','c,d'])==="\"a\"\"b\",\"c,d\"\r\n",'CSV quoting/escaping');
ok(str_contains(csv_line(['=SUM(A1:A2)']),"'=SUM"),'CSV formula-injection guard');

/* ---- auth ---- */
$admin=register_user('Admin','admin@test.local','password123');
ok((int)$admin['is_admin']===1,'first user is admin');
$u2=register_user('User','user@test.local','password123');
ok((int)$u2['is_admin']===0,'second user not admin');
throws(fn()=>register_user('Dup','admin@test.local','password123'),'duplicate email rejected');
ok(login_user('admin@test.local','password123')['id']===$admin['id'],'login works');
throws(fn()=>login_user('admin@test.local','wrong-password'),'wrong password rejected');
$token=make_reset_token($u2); reset_password($token,'newpassword99');
ok(login_user('user@test.local','newpassword99')['id']===$u2['id'],'password reset works');
throws(fn()=>reset_password($token,'anotherpass1'),'reset token single-use');

/* ---- link lifecycle ---- */
$link=create_link((int)$admin['id'],['destination'=>'https://example.com/landing','slug'=>'promo','title'=>'Promo']);
ok($link['slug']==='promo','custom slug link created');
throws(fn()=>create_link((int)$admin['id'],['destination'=>'https://example.com/x','slug'=>'promo']),'duplicate slug rejected');
throws(fn()=>create_link((int)$admin['id'],['destination'=>'javascript:alert(1)']),'dangerous destination rejected on create');
$rand=create_link((int)$admin['id'],['destination'=>'https://example.com/r']);
ok(strlen($rand['slug'])===7,'random slug link created');
$dest=record_click($link,'https://www.google.com/search','Mozilla/5.0 (iPhone) Safari/604','1.2.3.4');
ok($dest==='https://example.com/landing','redirect destination returned');
$click=one('SELECT * FROM clicks WHERE link_id=?',[(int)$link['id']]);
ok($click && $click['referrer_domain']==='www.google.com' && $click['device']==='mobile','click recorded with referrer domain/device');
ok(!str_contains(json_encode($click),'1.2.3.4'),'raw IP not stored');
ok((int)one('SELECT click_count FROM links WHERE id=?',[(int)$link['id']])['click_count']===1,'click_count incremented');
record_click($link,'','Mozilla/5.0 (Windows) Chrome/120','5.6.7.8');
$daily=daily_counts('clicks','clicked_at','link_id=?',[(int)$link['id']]);
ok(array_sum($daily)===2 && count($daily)===14,'daily analytics aggregation');
ok((int)one('SELECT COUNT(DISTINCT visitor_hash) c FROM clicks WHERE link_id=?',[(int)$link['id']])['c']===2,'unique visitor estimate counts distinct hashes');

q('UPDATE links SET is_enabled=0 WHERE id=?',[(int)$link['id']]);
throws(fn()=>record_click(one('SELECT * FROM links WHERE id=?',[(int)$link['id']]),'','','1.2.3.4'),'disabled link blocks click');
ok(link_status(one('SELECT * FROM links WHERE id=?',[(int)$link['id']]))==='disabled','status disabled');
q('UPDATE links SET is_enabled=1,expires_at=? WHERE id=?',[gmdate('Y-m-d H:i:s',time()-60),(int)$link['id']]);
throws(fn()=>record_click(one('SELECT * FROM links WHERE id=?',[(int)$link['id']]),'','','1.2.3.4'),'expired link blocks click');
q('UPDATE links SET expires_at=NULL,click_cap=2 WHERE id=?',[(int)$link['id']]);
throws(fn()=>record_click(one('SELECT * FROM links WHERE id=?',[(int)$link['id']]),'','','1.2.3.4'),'click cap blocks click');
q('UPDATE links SET click_cap=NULL WHERE id=?',[(int)$link['id']]);

/* password + interstitial logic */
$pwLink=create_link((int)$admin['id'],['destination'=>'https://example.com/secret','password'=>'open-sesame']);
ok(!empty($pwLink['password_hash']) && password_verify('open-sesame',$pwLink['password_hash']),'link password hashed + verifies');
ok(!password_verify('wrong',$pwLink['password_hash']),'link password rejects wrong');
ok(link_needs_interstitial($pwLink)===false,'no interstitial by default');
q('UPDATE links SET reported_count=3 WHERE id=?',[(int)$pwLink['id']]);
ok(link_needs_interstitial(one('SELECT * FROM links WHERE id=?',[(int)$pwLink['id']]))===true,'interstitial after report threshold');
q('UPDATE links SET reported_count=0,interstitial=1 WHERE id=?',[(int)$pwLink['id']]);
ok(link_needs_interstitial(one('SELECT * FROM links WHERE id=?',[(int)$pwLink['id']]))===true,'interstitial when owner-enabled');

/* ---- API tokens ---- */
$apiToken=create_api_token((int)$admin['id'],'test');
ok(str_starts_with($apiToken,'lp_'),'api token format');
$apiUser=api_user_from_token($apiToken);
ok($apiUser && (int)$apiUser['id']===(int)$admin['id'],'api token auth succeeds');
ok(api_user_from_token('lp_wrongtoken')===null,'api token auth fails on wrong token');
ok(api_user_from_token('')===null,'api token auth fails on empty');
$row=one('SELECT * FROM api_tokens WHERE user_id=?',[(int)$admin['id']]);
ok($row['token_hash']===hash('sha256',$apiToken) && $row['token_hash']!==$apiToken,'only token hash stored');
q('UPDATE api_tokens SET revoked_at=? WHERE id=?',[now(),(int)$row['id']]);
ok(api_user_from_token($apiToken)===null,'revoked token rejected');

echo "\n$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
