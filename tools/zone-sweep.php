<?php
/**
 * Leak test of the zone rules: signs in as zone logins, opens every GET endpoint of the admin API, every CRUD list /
 * record / export, every lookup, report, search and print page, and looks for phone numbers, e-mails and document numbers
 * of people outside the zone. Also reports every 5xx answer and every PHP warning in an answer. Needs the demo logins of database/seed/99_zones_demo.php.
 *
 *   GIMT_DB_NAME=gimt_wa php tools/zone-sweep.php --base http://127.0.0.1:8002 [--user zh.east,zc.north1] [--only crud,reports] [--verbose]
 *   --signin admissions   proves that the test finds something: the rules of --user, but signed in as Head Office staff
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../app/init.php';
require APP_ROOT . '/app/crud.php';
set_time_limit(0);
$opt = getopt("", ["base:", "user:", "only:", "verbose", "pass:", "signin:"]);
$base = rtrim($opt['base'] ?? 'http://127.0.0.1:8002', '/');
$users = explode(',', $opt['user'] ?? 'zh.east,zc.north1');
$only = isset($opt['only']) ? explode(',', $opt['only']) : [];

/* ---------------------------------------------------------------- http */
$jar = tempnam(sys_get_temp_dir(), 'zsw');
$http = function (string $method, string $url, ?array $json = null, string $csrf = '') use (&$jar, $base): array {
    $c = curl_init($base . $url);
    curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar, CURLOPT_USERAGENT => 'gimt-zone-sweep', CURLOPT_TIMEOUT => 90,
        CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => array_merge(['Accept: application/json', 'X-Requested-With: XMLHttpRequest', 'X-CSRF-Token: ' . $csrf], $json !== null ? ['Content-Type: application/json'] : [])]);
    if ($json !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, json_encode($json));
    }
    $body = (string) curl_exec($c);
    $code = (int) curl_getinfo($c, CURLINFO_RESPONSE_CODE);
    return [$code, $body];
};
$signIn = function (string $user, string $pass) use ($http, &$jar): void {
    @unlink($jar);
    $jar = tempnam(sys_get_temp_dir(), 'zsw');
    [, $b] = $http('GET', '/api/auth/session');
    $csrf = json_decode($b, true)['data']['csrf_token'] ?? '';
    [$code, $b] = $http('POST', '/api/auth/login', ['login' => $user, 'identifier' => $user, 'username' => $user, 'password' => $pass], $csrf);
    if ($code !== 200) {
        exit("Sign-in of $user failed ($code): " . substr($b, 0, 200) . "\n");
    }
};

/* ---------------------------------------------------------------- endpoints */
$routes = [];
foreach (array_merge(glob(APP_ROOT . '/api/routes/*.php'), glob(APP_ROOT . '/api/routes/whatsapp/*.php'), glob(APP_ROOT . '/app/services/*.php')) as $f) {
    preg_match_all("/route\\(\\s*'GET',\\s*'([^']+)'/", (string) file_get_contents($f), $m);
    $routes = array_merge($routes, $m[1]);
}
foreach (['staff', 'faculty'] as $t) { // registered in a loop by app/services/hr.php
    foreach (['profile', 'attendance', 'activity', 'balance'] as $r) {
        $routes[] = "/$t/{id}/$r";
    }
}
$skip = ['#^/(public|portal|chat|visit|payments)(/|$)#', '#/cron$#', '#^/backup/#', '#^/auth/#', '#/sse|/stream#', '#^/crud/#', '#^/lookup/#', '#\{.*\$#', '#^/seo/|^/integrations/|^/cms/|^/pagebuilder#'];
$routes = array_values(array_unique(array_filter($routes, fn ($r) => !array_filter($skip, fn ($s) => preg_match($s, $r)))));
$modules = array_map(fn ($f) => basename($f, '.php'), glob(APP_ROOT . '/app/modules/*.php'));
$prints = array_map(fn ($f) => basename($f), glob(APP_ROOT . '/admin/print/*.php'));
require_once APP_ROOT . '/app/lookups.php';
$lookups = array_keys(lookup_sources());
require_once APP_ROOT . '/app/services/reports.php';
$reports = function_exists('reports_catalog') ? array_keys(reports_catalog()) : [];
if (!$reports) {
    preg_match_all("/^\\s{8}'([a-z_]+)'\\s*=>\\s*\\[/m", (string) file_get_contents(APP_ROOT . '/app/services/reports.php'), $m);
    $reports = array_unique($m[1]);
}

/* ---------------------------------------------------------------- what must not be seen */
$marks = [ // table => [alias join, marker columns]
    'enquiries' => ['phone', 'email'], 'admissions' => ['phone', 'email', 'application_no'], 'students' => ['mobile', 'email', 'student_uid', 'roll_no'],
    'student_fees' => ['invoice_no'], 'payments' => ['receipt_no'], 'contact_messages' => ['phone', 'email'], 'hostel_interests' => ['phone', 'email', 'reference_no'],
    'wa_contacts' => ['phone', 'email'], 'student_parents' => ['phone', 'email'], 'certificates' => ['certificate_no'], 'marksheets' => ['marksheet_no'], 'alumni' => ['email', 'phone'],
];
$key = function (?string $v): ?string {
    $v = strtolower(trim((string) $v));
    if ($v === '') {
        return null;
    }
    $digits = preg_replace('/\D/', '', $v);
    if (preg_match('/^[+\d\s()\-]+$/', $v)) {
        return strlen($digits) >= 10 ? substr($digits, -10) : null;
    }
    return strlen($v) >= 6 ? $v : null;
};
$collect = function (array $scope, bool $inside) use ($marks, $key): array {
    $set = [];
    foreach ($marks as $table => $cols) {
        if (!db_table_exists($table)) {
            continue;
        }
        $rule = zone_table_rule($table, 't', $scope);
        $cols = array_values(array_intersect($cols, db_table_columns($table)));
        foreach (db_all('SELECT ' . implode(', ', $cols) . " FROM $table t WHERE " . ($inside ? $rule : "NOT COALESCE($rule, 0)")) as $r) {
            foreach ($r as $c => $v) {
                if (($k = $key((string) $v)) !== null) {
                    $set[$k] = "$table.$c";
                }
            }
        }
    }
    return $set;
};
$staffMarks = [];
foreach (db_all('SELECT phone, email FROM users UNION SELECT phone, email FROM faculty UNION SELECT phone, email FROM staff') as $r) {
    foreach ($r as $v) {
        if (($k = $key((string) $v)) !== null) {
            $staffMarks[$k] = 1; // staff contact data is not zone data
        }
    }
}

$total = 0;
$problems = [];
foreach ($users as $user) {
    $u = db_row('SELECT id FROM users WHERE username = ?', [$user]) ?: exit("No login $user: run the seeder 99_zones_demo first.\n");
    $scope = zone_login((int) $u['id']);
    $outside = array_diff_key($collect($scope, false), $collect($scope, true), $staffMarks);
    $signIn($opt['signin'] ?? $user, $opt['pass'] ?? 'Demo@12345');

    // ids of records outside the zone (and two inside) for {id} parameters and searches
    $ids = [];
    foreach (['students', 'admissions', 'enquiries', 'student_fees', 'payments', 'wa_contacts', 'wa_conversations', 'contact_messages', 'student_documents', 'admission_documents', 'admission_followups'] as $t) {
        if (db_table_exists($t)) {
            $rule = zone_table_rule($t, 't', $scope);
            foreach (db_column("SELECT id FROM $t t WHERE NOT COALESCE($rule, 0) ORDER BY id DESC LIMIT 1") as $i) {
                $ids[(int) $i] = 1;
            }
        }
    }
    $ids += array_fill_keys(array_map('intval', db_column('SELECT id FROM students t WHERE ' . zone_table_rule('students', 't', $scope) . ' ORDER BY id LIMIT 2')), 1);
    $ids = array_keys($ids);
    $who = db_row('SELECT name, phone FROM enquiries t WHERE NOT (' . zone_table_rule('enquiries', 't', $scope) . ') ORDER BY id LIMIT 1') ?: ['name' => 'a', 'phone' => '9'];
    $stu = db_row('SELECT id, first_name, student_uid, program_id FROM students t WHERE NOT (' . zone_table_rule('students', 't', $scope) . ') ORDER BY id LIMIT 1') ?: ['id' => 1, 'first_name' => 'a', 'student_uid' => 'x', 'program_id' => 1];

    $urls = [];
    $add = function (string $group, string $url) use (&$urls, $only): void {
        if (!$only || in_array($group, $only, true)) {
            $urls[$url] = $group;
        }
    };
    foreach ($routes as $r) {
        if (!str_contains($r, '{')) {
            $add('api', '/api' . $r);
            $add('api', '/api' . $r . '?per_page=100&q=' . rawurlencode($stu['first_name']) . '&search=' . rawurlencode($stu['first_name']) . '&program_id=' . $stu['program_id']);
            foreach (['student_id', 'id', 'admission_id', 'enquiry_id', 'contact_id'] as $p) {
                $add('api', '/api' . $r . "?$p=" . $stu['id']);
            }
            continue;
        }
        foreach ($ids as $i) {
            $add('api', '/api' . preg_replace('/\{[^}]+\}/', (string) $i, $r));
        }
    }
    foreach ($modules as $m) {
        $add('crud', "/api/crud/$m?per_page=100");
        $add('crud', "/api/crud/$m?per_page=100&ids=" . implode(',', $ids));
        $add('crud', "/api/crud/$m?per_page=50&search=" . rawurlencode(substr(preg_replace('/\D/', '', $who['phone']), -10)));
        $add('crud', "/api/crud/$m/meta");
        $add('crud', "/api/crud/$m/export?format=csv");
        foreach ($ids as $i) {
            $add('crud', "/api/crud/$m/$i");
        }
    }
    foreach ($lookups as $l) {
        $add('lookup', "/api/lookup/$l?limit=200");
        $add('lookup', "/api/lookup/$l?ids=" . implode(',', $ids));
        $add('lookup', "/api/lookup/$l?q=" . rawurlencode($stu['first_name']));
    }
    foreach ([$who['name'], substr(preg_replace('/\D/', '', $who['phone']), -10), $stu['first_name'], $stu['student_uid']] as $q) {
        $add('search', '/api/search?q=' . rawurlencode($q));
    }
    foreach ($reports as $r) {
        foreach (["/api/reports/$r", "/api/reports/$r/export?format=csv", "/api/reports/run/$r", "/admin/print/report.php?report=$r&key=$r"] as $x) {
            $add('reports', $x);
        }
    }
    foreach ($prints as $p) {
        foreach ($ids as $i) {
            $add('print', "/admin/print/$p?id=$i&student_id=$i&ids=$i");
        }
    }

    $count = $leaks = $errors = 0;
    $codes = [];
    foreach ($urls as $url => $group) {
        [$code, $body] = $http('GET', $url);
        $count++;
        $codes[$code] = ($codes[$code] ?? 0) + 1;
        if ($code >= 500 || $code === 0) {
            $errors++;
            $problems["$user  HTTP $code  $url"] = substr(trim(strip_tags($body)), 0, 200);
        } elseif (preg_match('~<b>(Deprecated|Notice|Warning|Fatal error)</b>:(.{1,300}?)<br~s', $body, $m)) {
            $errors++; // a PHP message in front of the JSON breaks the screen
            $problems["$user  PHP $m[1]  $url"] = trim(strip_tags($m[2]));
        }
        if ($code === 401) {
            $signIn($opt['signin'] ?? $user, $opt['pass'] ?? 'Demo@12345');
        }
        $found = [];
        if ($code < 400) {
            preg_match_all('~[a-z0-9._%+\-]+@[a-z0-9.\-]+\.[a-z]{2,}|\d{10,}|[a-z]{2,}[a-z0-9]*[/\-][a-z0-9/\-]{3,}|[a-z]{3,}\d[a-z0-9]{4,}~i', str_replace('\\/', '/', $body), $m);
            foreach (array_unique($m[0]) as $tok) {
                $k = $key($tok);
                if ($k !== null && isset($outside[$k])) {
                    // what was asked for may be repeated in the answer
                    if (!str_contains(strtolower(rawurldecode($url)), $k)) {
                        $found[$k] = $outside[$k];
                    }
                }
            }
        }
        // sample numbers in the help texts of the WhatsApp templates
        unset($found['rcpt/2026-27/000123'], $found['inv/2026-27/000456'], $found['app/2026-27/00301']);
        if ($found) {
            $leaks++;
            $problems["$user  LEAK  $url"] = count($found) . ' markers, e.g. ' . implode('; ', array_map(fn ($k, $v) => "$v $k", array_keys(array_slice($found, 0, 3, true)), array_slice($found, 0, 3, true)));
        }
        if (isset($opt['verbose'])) {
            echo "$code $url\n";
        }
    }
    ksort($codes);
    $total += $leaks + $errors;
    echo "$user: $count addresses, $leaks with data of other zones, $errors server errors; answers " . json_encode($codes) . ', markers ' . count($outside) . "\n";
}
foreach ($problems as $k => $v) {
    echo "  $k\n      $v\n";
}
@unlink($jar);
exit($total ? 1 : 0);
