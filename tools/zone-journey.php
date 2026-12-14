<?php
/**
 * Full journey of a lead through the zones, against a throw-away copy of the demo database (it creates and changes
 * records, also as zone logins that must be refused): website form -> zone -> counsellor -> application -> student ->
 * fee -> move to another zone. Needs the logins of database/seed/99_zones_demo.php.
 *
 *   GIMT_DB_NAME=gimt_zone_e2e php tools/zone-journey.php --base http://127.0.0.1:8014
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../app/init.php';
require APP_ROOT . '/app/crud.php';
require_once APP_ROOT . '/app/services/zones.php';
if (!str_contains((string) db_value('SELECT DATABASE()'), 'e2e')) {
    exit("Only for a throw-away copy whose name contains \"e2e\".\n");
}
$base = rtrim(getopt('', ['base:'])['base'] ?? 'http://127.0.0.1:8014', '/');
$jars = [];
$csrf = [];
$call = function (string $who, string $method, string $path, ?array $body = null, bool $form = false) use ($base, &$jars, &$csrf): array {
    $jars[$who] ??= tempnam(sys_get_temp_dir(), 'zj');
    $c = curl_init($base . $path);
    $h = ['Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . ($csrf[$who] ?? '')];
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jars[$who], CURLOPT_COOKIEFILE => $jars[$who], CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 90, CURLOPT_USERAGENT => 'gimt-zone-journey',
        CURLOPT_HTTPHEADER => $body !== null && !$form ? array_merge($h, ['Content-Type: application/json']) : $h]);
    if ($body !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, $form ? http_build_query($body) : json_encode($body));
    }
    $raw = (string) curl_exec($c);
    return [(int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode($raw, true) ?? $raw];
};
$login = function (string $user) use ($call, &$csrf): void {
    $csrf[$user] = $call($user, 'GET', '/api/auth/session')[1]['data']['csrf_token'] ?? '';
    [$code, $r] = $call($user, 'POST', '/api/auth/login', ['identifier' => $user, 'password' => 'Demo@12345']);
    $csrf[$user] = $r['data']['csrf_token'] ?? '';
    if ($code !== 200) {
        exit("Sign-in of $user failed: $code\n");
    }
};
$ok = $bad = 0;
$check = function (string $what, bool $cond, $info = '') use (&$ok, &$bad): void {
    $cond ? $ok++ : $bad++;
    echo ($cond ? '  ok    ' : '  FAIL  ') . $what . ($cond ? '' : '   -> ' . (is_string($info) ? $info : substr((string) json_encode($info), 0, 300))) . "\n";
};
$tag = substr((string) time(), -5); // other names and numbers on every run
$ph = '981' . $tag . '0';
$tag = ucfirst(strtr($tag, '0123456789', 'abcdefghij')); // a name has letters only
$z = array_column(zones_all(), 'id', 'key');
$uid = db_pairs("SELECT username, id FROM users WHERE username LIKE 'z%' OR username IN ('administrator', 'accounts', 'admissions')");
foreach (['administrator', 'accounts', 'zh.east', 'zh.north', 'zc.east1', 'zc.east2', 'zc.north1', 'zc.westsouth'] as $u) {
    $login($u);
}

echo "1. Website enquiry\n";
$html = $call('web', 'GET', '/contact')[1];
$csrf['web'] = is_string($html) && preg_match('/name="csrf-token" content="([^"]+)"/', $html, $m) ? $m[1] : '';
$enquiry = function (string $name, string $phone, ?string $state) use ($call): array {
    db_exec('DELETE FROM rate_limits');
    $token = $call('web', 'GET', '/api/public/form-token')[1]['data']['token'] ?? '';
    sleep(4); // the form refuses answers that come faster than a person can type
    return $call('web', 'POST', '/api/public/enquiry', array_filter(['name' => $name, 'phone' => $phone, 'email' => strtolower(str_replace(' ', '.', $name)) . '@example.com', 'state' => $state, 'consent' => '1', '_ft' => $token], fn ($v) => $v !== null), true);
};
$lead = fn (string $phone) => db_row('SELECT * FROM enquiries WHERE phone LIKE ? ORDER BY id DESC LIMIT 1', ['%' . $phone]) ?: [];
[$c, $r] = $enquiry('Ztest Bihar One ' . $tag, $ph . '1', 'Bihar');
$a = $lead($ph . '1');
$check('lead from Bihar is accepted', $c < 300, $r);
$check('it is in the East Zone with an East counsellor', (int) ($a['zone_id'] ?? 0) === $z['east'] && in_array((int) ($a['assigned_to'] ?? 0), [(int) $uid['zc.east1'], (int) $uid['zc.east2']], true), $a);
if (!$a) {
    exit("\nThe first lead was not saved, the rest cannot be tested.\n");
}
$enquiry('Ztest Bihar Two ' . $tag, $ph . '2', 'Bihar');
$b = $lead($ph . '2');
$check('the next lead goes to the other counsellor', (int) ($b['assigned_to'] ?? 0) !== (int) ($a['assigned_to'] ?? 0) && $b, $b);
$enquiry('Ztest Abroad ' . $tag, $ph . '3', 'Outside India');
$o = $lead($ph . '3');
$check('a lead from abroad is in the Head Office list', $o && $o['zone_id'] === null && $o['assigned_to'] === null, $o);
$enquiry('Ztest Assam ' . $tag, $ph . '4', 'Assam');
$n = $lead($ph . '4');
$check('a zone without counsellor keeps the lead open', $n && (int) $n['zone_id'] === $z['north-east'] && $n['assigned_to'] === null, $n);
[$c] = $enquiry('Ztest No State ' . $tag, $ph . '5', '');
$check('the state is required', $c === 422, (string) $c);

echo "2. Who sees the lead\n";
$mine = (int) $a['assigned_to'] === (int) $uid['zc.east1'] ? 'zc.east1' : 'zc.east2';
$other = $mine === 'zc.east1' ? 'zc.east2' : 'zc.east1';
foreach (['administrator' => 200, 'zh.east' => 200, $mine => 200, $other => 404, 'zh.north' => 404, 'zc.north1' => 404, 'zc.westsouth' => 404] as $u => $want) {
    [$c, $r] = $call($u, 'GET', '/api/crud/enquiries/' . $a['id']);
    $check("$u gets $want", $c === $want, $r);
}
$bell = fn (string $u) => (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND type = 'enquiry' AND CONCAT(title, ' ', COALESCE(message, '')) LIKE '%Ztest Bihar One $tag%'", [(int) $uid[$u]]);
$check('the counsellor and the zonal head were told once, the others not', $bell($mine) === 1 && $bell('zh.east') === 1 && $bell($other) + $bell('zh.north') + $bell('zc.north1') === 0, [$mine => $bell($mine), 'zh.east' => $bell('zh.east'), 'other' => $bell($other), 'zh.north' => $bell('zh.north')]);
$check('Head Office was told', $bell('administrator') >= 1, (string) $bell('administrator'));

echo "3. Work on the lead and refused actions\n";
[$c, $r] = $call($mine, 'POST', '/api/enquiries/' . $a['id'] . '/followups', ['type' => 'call', 'notes' => 'Ztest first call', 'next_followup_date' => date('Y-m-d', strtotime('+2 days')), 'status' => 'contacted']);
$check('the counsellor logs a call', $c < 300, $r);
foreach ([['zh.north', 'POST', '/api/enquiries/' . $a['id'] . '/followups', ['type' => 'call', 'notes' => 'x']], ['zh.north', 'PUT', '/api/crud/enquiries/' . $a['id'], ['name' => 'Hacked', 'phone' => $ph . '1']],
    ['zh.north', 'DELETE', '/api/crud/enquiries/' . $a['id'], []], ['zh.north', 'POST', '/api/crud/enquiries/bulk', ['action' => 'delete', 'ids' => [$a['id']]]], ['zh.north', 'POST', '/api/crud/enquiries/bulk', ['action' => 'status', 'ids' => [$a['id']], 'value' => 'closed']],
    ['zh.north', 'POST', '/api/zones/assign', ['table' => 'enquiries', 'ids' => [$a['id']], 'user_id' => $uid['zc.north1']]], ['zh.north', 'POST', '/api/zones/transfer', ['table' => 'enquiries', 'ids' => [$a['id']], 'zone_id' => $z['north']]],
    [$mine, 'POST', '/api/zones/assign', ['table' => 'enquiries', 'ids' => [$a['id']], 'user_id' => $uid[$other]]], [$mine, 'POST', '/api/enquiries/' . $a['id'] . '/assign', ['assigned_to' => $uid[$other]]],
    ['zh.east', 'POST', '/api/zones/assign', ['table' => 'enquiries', 'ids' => [$a['id']], 'user_id' => $uid['zc.north1']]], ['zh.east', 'POST', '/api/zones/transfer', ['table' => 'enquiries', 'ids' => [$a['id']], 'zone_id' => $z['north']]]] as [$u, $m, $path, $body]) {
    $before = db_row('SELECT name, status, zone_id, assigned_to FROM enquiries WHERE id = ?', [(int) $a['id']]);
    [$c, $r] = $call($u, $m, $path, $body);
    $after = db_row('SELECT name, status, zone_id, assigned_to FROM enquiries WHERE id = ?', [(int) $a['id']]);
    $check("$u: $m " . substr($path, 4) . ' changes nothing' . " ($c)", $before == $after && ($c >= 400 || ($r['data']['changed'] ?? null) === 0), $r);
}
[$c, $r] = $call('zh.east', 'POST', '/api/zones/assign', ['table' => 'enquiries', 'ids' => [$a['id']], 'user_id' => $uid[$other]]);
$check('the zonal head gives it to the other counsellor', $c === 200 && (int) $lead($ph . '1')['assigned_to'] === (int) $uid[$other], $r);
$check('the first counsellor no longer sees it', $call($mine, 'GET', '/api/crud/enquiries/' . $a['id'])[0] === 404);

echo "4. Application, student, fee\n";
$prog = (int) db_value("SELECT id FROM programs WHERE status = 'active' ORDER BY id LIMIT 1");
[$c, $r] = $call($other, 'GET', '/api/enquiries/' . $a['id'] . '/prefill');
$check('the application form gets the home state of the lead', ($r['data']['values']['state'] ?? '') === 'Bihar', $r);
$app = ['enquiry_id' => $a['id'], 'first_name' => 'Ztest', 'last_name' => 'Biharone', 'gender' => 'male', 'dob' => '2006-05-05', 'phone' => $ph . '1', 'email' => "ztest.bihar.$tag@example.com", 'program_id' => $prog, 'state' => 'Bihar', 'city' => 'Patna', 'category' => 'general', 'source' => 'website', 'stage' => 'application', 'academic_session_id' => 4,
    'previous_qualification' => 'Class 12', 'previous_board' => 'CBSE', 'passing_year' => '2025', 'previous_percentage' => '71', 'father_name' => 'Ztest Father', 'address' => 'Ztest road 1', 'pincode' => '800001'];
[$c, $r] = $call($other, 'POST', '/api/crud/admissions', $app);
$aid = (int) (db_value("SELECT id FROM admissions WHERE email = 'ztest.bihar.$tag@example.com' ORDER BY id DESC LIMIT 1") ?: 0);
$ad = db_row('SELECT * FROM admissions WHERE id = ?', [$aid]) ?: [];
$check('the counsellor makes the application', $c < 300 && $aid > 0, $r);
$check('the application has the same zone and counsellor', (int) ($ad['zone_id'] ?? 0) === $z['east'] && (int) ($ad['assigned_to'] ?? 0) === (int) $uid[$other], $ad);
$check('the North does not see it', $call('zh.north', 'GET', "/api/admissions/$aid/profile")[0] === 404);
$check('a counsellor cannot take the fee', $call($other, 'POST', "/api/admissions/$aid/fee", ['amount' => 1000, 'mode' => 'cash'])[0] === 403);
$check('a counsellor cannot make the student', $call($other, 'POST', "/api/admissions/$aid/convert", [])[0] === 403);
db_update('admissions', ['stage' => 'fee_payment', 'admission_fee' => 25000, 'fee_paid' => 25000], 'id = ?', [$aid]); // the payment itself is not part of this test
[$c, $r] = $call('administrator', 'POST', "/api/admissions/$aid/convert", []);
$sid = (int) (db_value('SELECT student_id FROM admissions WHERE id = ?', [$aid]) ?: 0);
$st = db_row('SELECT * FROM students WHERE id = ?', [$sid]) ?: [];
$check('Head Office makes the student', $c < 300 && $sid > 0, $r);
$check('the student has the zone and the counsellor', (int) ($st['zone_id'] ?? 0) === $z['east'] && (int) ($st['counsellor_id'] ?? 0) === (int) $uid[$other], $st);
if ($sid) {
    [$c, $r] = $call('accounts', 'POST', '/api/fees/invoices', ['student_id' => $sid, 'title' => 'Ztest fee', 'due_date' => date('Y-m-d', strtotime('+10 days')), 'items' => [['fee_head_id' => (int) db_value("SELECT id FROM fee_heads WHERE status = 'active' ORDER BY id LIMIT 1"), 'amount' => 5000]]]);
    $fid = (int) db_value('SELECT id FROM student_fees WHERE student_id = ? ORDER BY id DESC LIMIT 1', [$sid]);
    $check('accounts make an invoice', $c < 300 && $fid > 0, $r);
    $pay = ['student_id' => $sid, 'items' => [['student_fee_id' => $fid, 'amount' => 2000]], 'allocations' => [['student_fee_id' => $fid, 'amount' => 2000], ], 'amount' => 2000, 'mode' => 'cash', 'payment_date' => date('Y-m-d')];
    foreach (['zh.east', $other] as $u) {
        $check("$u cannot collect the fee", $call($u, 'POST', '/api/fees/collect', $pay)[0] === 403);
    }
    [$c, $r] = $call('accounts', 'POST', '/api/fees/collect', $pay);
    $check('accounts collect it', $c < 300, $r);
    $has = fn (string $u) => str_contains((string) json_encode($call($u, 'GET', "/api/crud/payments?per_page=100&f[student_id]=$sid")[1]), (string) $st['student_uid']);
    $check('the East sees the payment, the North does not', $has('zh.east') && !$has('zh.north'));
    foreach (['zh.east' => 200, $other => 200, $mine => 404, 'zh.north' => 404] as $u => $want) {
        $check("$u: student record $want", $call($u, 'GET', "/api/students/$sid/profile")[0] === $want, $call($u, 'GET', "/api/students/$sid/profile")[1]);
    }
}

echo "5. Head Office moves everything to the North\n";
[$c, $r] = $call('administrator', 'POST', '/api/zones/transfer', ['table' => 'enquiries', 'ids' => [$a['id']], 'zone_id' => $z['north'], 'reason' => 'Ztest family lives in Delhi']);
$check('moved', $c === 200 && ($r['data']['moved'] ?? 0) === 1, $r);
$rows = [db_row('SELECT zone_id, assigned_to AS p FROM enquiries WHERE id = ?', [(int) $a['id']]), db_row('SELECT zone_id, assigned_to AS p FROM admissions WHERE id = ?', [$aid]), db_row('SELECT zone_id, counsellor_id AS p FROM students WHERE id = ?', [$sid])];
$check('lead, application and student are with one North counsellor', count(array_unique(array_map('json_encode', $rows))) === 1 && (int) $rows[0]['zone_id'] === $z['north'] && in_array((int) $rows[0]['p'], [(int) $uid['zc.north1'], (int) $uid['zc.north2']], true), $rows);
$check('the East sees nothing of it any more', $call('zh.east', 'GET', '/api/crud/enquiries/' . $a['id'])[0] === 404 && $call('zh.east', 'GET', "/api/admissions/$aid/profile")[0] === 404 && $call('zh.east', 'GET', "/api/students/$sid/profile")[0] === 404);
$check('the North sees it', $call('zh.north', 'GET', '/api/crud/enquiries/' . $a['id'])[0] === 200 && $call('zh.north', 'GET', "/api/students/$sid/profile")[0] === 200);
[$c, $r] = $call('administrator', 'GET', '/api/zones/history?table=enquiries&id=' . $a['id']);
$check('the history shows the reason', str_contains((string) json_encode($r), 'Ztest family lives in Delhi'), $r);
$check('the new counsellor was told', (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE '%moved to you%'", [(int) $rows[0]['p']]) > 0);

echo "6. Alert when nobody calls\n";
db_exec("UPDATE enquiries SET created_at = DATE_SUB(NOW(), INTERVAL 3 DAY), assigned_at = DATE_SUB(NOW(), INTERVAL 2 DAY) WHERE id = ?", [(int) $b['id']]);
db_exec('UPDATE enquiries SET escalated_at = NOW() WHERE id <> ? AND status = ?', [(int) $b['id'], 'new']);
zone_escalate_due(true);
zone_escalate_due(true);
$late = fn (string $u) => (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND message LIKE '%Ztest Bihar Two $tag%' AND title LIKE '%not called yet%'", [(int) $uid[$u]]);
$check('the East head is told once, the North head not', $late('zh.east') === 1 && $late('zh.north') === 0, [$late('zh.east'), $late('zh.north')]);

echo "7. Head Office without a chosen zone sees what it saw before\n";
foreach (['enquiries', 'admissions', 'students', 'student_fees', 'payments'] as $t) {
    [, $r] = $call('administrator', 'GET', "/api/crud/$t?per_page=5");
    $where = $t === 'students' ? '' : '';
    $check("$t: every record", (int) ($r['data']['total'] ?? -1) === (int) db_value("SELECT COUNT(*) FROM $t $where"), $r['data']['total'] ?? $r);
}

echo "8. Excel / CSV import as a zone login\n";
$upload = function (string $who, string $path, string $file, string $name, string $mime, array $fields) use ($base, &$jars, &$csrf): array {
    $c = curl_init($base . $path);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jars[$who], CURLOPT_COOKIEFILE => $jars[$who], CURLOPT_USERAGENT => 'gimt-zone-journey', CURLOPT_TIMEOUT => 90,
        CURLOPT_POSTFIELDS => $fields + ['file' => new CURLFile($file, $mime, $name)], CURLOPT_HTTPHEADER => ['Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $csrf[$who]]]);
    $raw = (string) curl_exec($c);
    return [(int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode($raw, true) ?? $raw];
};
$csv = tempnam(sys_get_temp_dir(), 'zj');
file_put_contents($csv, "name,phone,email,city,state,source\nZtest Import Patna,{$ph}6,,Patna,Bihar,website\nZtest Import Delhi,{$ph}7,,Delhi,Delhi,website\n");
$can = in_array('enquiries.import', db_column("SELECT CONCAT(pm.module, '.', pm.action) FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions pm ON pm.id = rp.permission_id WHERE ur.user_id = ?", [(int) $uid['zh.east']]), true);
[$c, $r] = $upload('zh.east', '/api/crud/enquiries/import', $csv, 'leads.csv', 'text/csv', ['mode' => 'insert']);
$in = $lead($ph . '6');
$out = $lead($ph . '7');
if ($can) {
    $check('the Bihar row is in the East Zone with an East counsellor', (int) ($in['zone_id'] ?? 0) === $z['east'] && in_array((int) ($in['assigned_to'] ?? 0), [(int) $uid['zc.east1'], (int) $uid['zc.east2']], true), [$c, $r, $in]);
    $check('the Delhi row stays with the zone that brought it', (int) ($out['zone_id'] ?? 0) === $z['east'], [$r, $out]);
    $check('and the Head Office is told, to move it if needed', (int) db_value("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND title LIKE '%from another zone%' AND created_at > DATE_SUB(NOW(), INTERVAL 2 MINUTE)", [(int) $uid['administrator']]) > 0, $r);
} else {
    $check('without the import right nothing is imported', $c === 403 && !$in && !$out, $r);
}

echo "9. Documents as a zone login\n";
$em = strtolower($tag);
$call('zc.east1', 'POST', '/api/crud/admissions', ['first_name' => 'Ztest', 'last_name' => 'Papers', 'phone' => $ph . '8', 'email' => "ztest.papers.$em@example.com", 'enquiry_id' => null] + $app);
$did = (int) db_value('SELECT id FROM admissions WHERE email = ?', ["ztest.papers.$em@example.com"]);
$png = tempnam(sys_get_temp_dir(), 'zj');
$im = imagecreatetruecolor(400, 500);
imagefill($im, 0, 0, imagecolorallocate($im, 200, 220, 240));
imagepng($im, $png);
$docs = fn () => (int) db_value('SELECT COUNT(*) FROM admission_documents WHERE admission_id = ?', [$did]);
[$c, $r] = $upload('zc.north1', "/api/admissions/$did/documents", $png, 'x.png', 'image/png', ['doc_type' => 'other']);
$check('the North cannot add a document', $did > 0 && $c === 404 && $docs() === 0, $r);
[$c, $r] = $upload('zc.east1', "/api/admissions/$did/documents", $png, 'x.png', 'image/png', ['doc_type' => 'other']);
$doc = db_row('SELECT * FROM admission_documents WHERE admission_id = ? ORDER BY id DESC LIMIT 1', [$did]) ?: ['id' => 0, 'file_path' => ''];
$check('the own counsellor adds one', $c < 300 && $docs() === 1, $r);
$open = fn (string $u) => $call($u, 'GET', '/api/crud/admission_documents/' . $doc['id'])[0];
$check('the own counsellor opens it, the other one and the North do not', $open('zc.east1') === 200 && $open('zc.east2') === 404 && $open('zc.north1') === 404, [$open('zc.east1'), $open('zc.east2'), $open('zc.north1')]);
if (str_starts_with($doc['file_path'], 'storage/')) {
    @unlink(APP_ROOT . '/' . $doc['file_path']);
}

echo "10. WhatsApp chats as a counsellor\n";
$chat = fn (string $u) => db_row('SELECT c.id, c.status, c.assigned_to FROM wa_conversations c JOIN wa_contacts k ON k.id = c.contact_id WHERE k.counsellor_id = ? ORDER BY c.id LIMIT 1', [(int) $uid[$u]]) ?: ['id' => 0];
foreach (['zc.north1' => 'zc.east1', 'zc.east1' => 'zc.north1'] as $u => $foreign) {
    $mineChat = $chat($u);
    if (!$mineChat['id']) {
        echo "        ($u has no chat in this data)\n";
        continue;
    }
    $check("$u opens and reads an own chat", $call($u, 'POST', '/api/whatsapp/inbox/conversations/' . $mineChat['id'] . '/read', [])[0] < 300 && $call($u, 'POST', '/api/whatsapp/inbox/conversations/' . $mineChat['id'] . '/notes', ['note' => 'Ztest note', 'body' => 'Ztest note'])[0] < 300);
    $other2 = $chat($foreign);
    if ($other2['id']) {
        $check("$u gets 404 for a chat of $foreign", $call($u, 'POST', '/api/whatsapp/inbox/conversations/' . $other2['id'] . '/read', [])[0] === 404 && $call($u, 'POST', '/api/whatsapp/inbox/conversations/' . $other2['id'] . '/notes', ['note' => 'x', 'body' => 'x'])[0] === 404);
    }
}
@unlink($csv);
@unlink($png);
array_map('unlink', $jars);
echo "\n$ok ok, $bad failed\n";
exit($bad ? 1 : 0);
