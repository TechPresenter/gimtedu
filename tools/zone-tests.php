<?php
/**
 * Tests of the zone filter (app/zones.php): rewriting of SQL statements, and that every table with a link to a lead,
 * applicant, student or WhatsApp contact has a rule.
 *
 *   php tools/zone-tests.php            (uses the configured database, reads only; GIMT_DB_NAME=... picks another one)
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../app/init.php';

$zone = ['level' => 'zone', 'zones' => [1, 3], 'user' => 9, 'view' => false];
$own = ['level' => 'own', 'zones' => [1], 'user' => 9, 'view' => false];
$none = ['level' => 'zone', 'zones' => [], 'user' => 9, 'view' => false];
$view = ['level' => 'zone', 'zones' => [5], 'user' => 2, 'view' => true];
$S = '`students`.zone_id IN (1,3)';
$E = '`enquiries`.zone_id IN (1,3)';

$cases = [ // [scope, statement, expected]
    'plain' => [$zone, 'SELECT * FROM students WHERE id = ?', "SELECT * FROM (SELECT * FROM `students` WHERE $S) `students` WHERE id = ?"],
    'alias' => [$zone, 'SELECT s.id FROM students s WHERE s.id = ?', "SELECT s.id FROM (SELECT * FROM `students` WHERE $S) s WHERE s.id = ?"],
    'as alias, backticks' => [$zone, 'SELECT 1 FROM `students` AS `s` LIMIT 1', "SELECT 1 FROM (SELECT * FROM `students` WHERE $S) `s` LIMIT 1"],
    'joins' => [$zone, 'SELECT 1 FROM programs p LEFT JOIN students s ON s.program_id = p.id JOIN enquiries e ON e.id = s.x', "SELECT 1 FROM programs p LEFT JOIN (SELECT * FROM `students` WHERE $S) s ON s.program_id = p.id JOIN (SELECT * FROM `enquiries` WHERE $E) e ON e.id = s.x"],
    'join without alias' => [$zone, 'SELECT 1 FROM programs JOIN students ON students.program_id = programs.id', "SELECT 1 FROM programs JOIN (SELECT * FROM `students` WHERE $S) `students` ON students.program_id = programs.id"],
    'comma list' => [$zone, 'SELECT 1 FROM alumni_jobs a, students s, enquiries WHERE 1', "SELECT 1 FROM alumni_jobs a, (SELECT * FROM `students` WHERE $S) s, (SELECT * FROM `enquiries` WHERE $E) `enquiries` WHERE 1"],
    'commas elsewhere' => [$zone, 'SELECT a, b FROM programs p WHERE p.id IN (1, 2) ORDER BY a, students', 'SELECT a, b FROM programs p WHERE p.id IN (1, 2) ORDER BY a, students'],
    'subquery in select' => [$zone, 'SELECT (SELECT COUNT(*) FROM students s WHERE s.program_id = p.id) n FROM programs p', "SELECT (SELECT COUNT(*) FROM (SELECT * FROM `students` WHERE $S) s WHERE s.program_id = p.id) n FROM programs p"],
    'derived table' => [$zone, 'SELECT * FROM (SELECT id FROM students) x JOIN programs p ON p.id = x.id', "SELECT * FROM (SELECT id FROM (SELECT * FROM `students` WHERE $S) `students`) x JOIN programs p ON p.id = x.id"],
    'bracketed join' => [$zone, 'SELECT 1 FROM programs p LEFT JOIN (students s JOIN batches b ON b.id = s.batch_id) ON s.program_id = p.id', "SELECT 1 FROM programs p LEFT JOIN ((SELECT * FROM `students` WHERE $S) s JOIN batches b ON b.id = s.batch_id) ON s.program_id = p.id"],
    'bracketed comma list' => [$zone, 'SELECT COUNT(DISTINCT s.id) FROM (programs p, students s), (a, (b, enquiries e)) WHERE x IN (1, students)', "SELECT COUNT(DISTINCT s.id) FROM (programs p, (SELECT * FROM `students` WHERE $S) s), (a, (b, (SELECT * FROM `enquiries` WHERE $E) e)) WHERE x IN (1, students)"],
    'strings and comments' => [$zone, "SELECT 'from students' /* from students */ FROM programs WHERE name = \"join enquiries e\"", "SELECT 'from students' /* from students */ FROM programs WHERE name = \"join enquiries e\""],
    'extract / trim' => [$zone, 'SELECT EXTRACT(YEAR FROM students), TRIM(BOTH " " FROM enquiries) FROM programs', 'SELECT EXTRACT(YEAR FROM students), TRIM(BOTH " " FROM enquiries) FROM programs'],
    'named placeholders' => [$zone, 'SELECT 1 FROM programs WHERE d BETWEEN :from AND :to', 'SELECT 1 FROM programs WHERE d BETWEEN :from AND :to'],
    'other schema' => [$zone, 'SELECT 1 FROM information_schema.students', 'SELECT 1 FROM information_schema.students'],
    'union' => [$zone, '(SELECT id FROM students) UNION ALL (SELECT id FROM programs)', "(SELECT id FROM (SELECT * FROM `students` WHERE $S) `students`) UNION ALL (SELECT id FROM programs)"],
    'index hint' => [$zone, 'SELECT 1 FROM enquiries e FORCE INDEX (idx_a, idx_b) WHERE 1', "SELECT 1 FROM (SELECT * FROM `enquiries` FORCE INDEX (idx_a, idx_b) WHERE $E) e WHERE 1"],
    'update' => [$zone, 'UPDATE `enquiries` SET status = :set_status WHERE id = :w0 OR id = :w1', "UPDATE `enquiries` SET status = :set_status WHERE $E AND ( id = :w0 OR id = :w1) "],
    'update without where' => [$zone, 'UPDATE enquiries SET status = 1 LIMIT 5', "UPDATE enquiries SET status = 1  WHERE $E LIMIT 5"],
    'update join' => [$zone, 'UPDATE enquiries e JOIN students s ON s.id = e.x SET e.a = 1 WHERE e.id = ?', 'UPDATE enquiries e JOIN students s ON s.id = e.x SET e.a = 1 WHERE e.zone_id IN (1,3) AND ( e.id = ?) '],
    'update, other table' => [$zone, 'UPDATE users SET a = (SELECT COUNT(*) FROM enquiries) WHERE id = 1', "UPDATE users SET a = (SELECT COUNT(*) FROM (SELECT * FROM `enquiries` WHERE $E) `enquiries`) WHERE id = 1"],
    'delete through a join' => [$zone, 'DELETE t FROM programs t JOIN enquiries e ON e.program_id = t.id WHERE t.id = 1', "DELETE t FROM programs t JOIN (SELECT * FROM `enquiries` WHERE $E) e ON e.program_id = t.id WHERE t.id = 1"],
    'for update through a join' => [$zone, 'SELECT s.id FROM programs p JOIN students s ON s.program_id = p.id FOR UPDATE', "SELECT s.id FROM programs p JOIN (SELECT * FROM `students` WHERE $S) s ON s.program_id = p.id FOR UPDATE"],
    'delete' => [$zone, 'DELETE FROM `enquiries` WHERE id = ?', "DELETE FROM `enquiries` WHERE $E AND ( id = ?) "],
    'for update' => [$zone, 'SELECT * FROM enquiries WHERE id = ? ORDER BY id FOR UPDATE', "SELECT * FROM enquiries WHERE $E AND ( id = ? ) ORDER BY id FOR UPDATE"],
    'insert select' => [$zone, 'INSERT INTO x (a) SELECT id FROM students', "INSERT INTO x (a) SELECT id FROM (SELECT * FROM `students` WHERE $S) `students`"],
    'insert' => [$zone, 'INSERT INTO students (a, b) VALUES (:a, :b)', 'INSERT INTO students (a, b) VALUES (:a, :b)'],
    'show' => [$zone, 'SHOW COLUMNS FROM students', 'SHOW COLUMNS FROM students'],
    'child table' => [$zone, 'SELECT SUM(amount) FROM student_fees f', 'SELECT SUM(amount) FROM (SELECT * FROM `student_fees` WHERE `student_fees`.student_id IN (SELECT z0_students.id FROM students z0_students WHERE z0_students.zone_id IN (1,3))) f'],
    'own lead' => [$own, 'SELECT 1 FROM enquiries', 'SELECT 1 FROM (SELECT * FROM `enquiries` WHERE (`enquiries`.assigned_to = 9 AND `enquiries`.zone_id IN (1))) `enquiries`'],
    'no zone = nothing' => [$none, 'SELECT 1 FROM enquiries', 'SELECT 1 FROM (SELECT * FROM `enquiries` WHERE 0 = 1) `enquiries`'],
    'register, zone login' => [$zone, 'SELECT 1 FROM expenses', 'SELECT 1 FROM (SELECT * FROM `expenses` WHERE 0 = 1) `expenses`'],
    'register, head office view' => [$view, 'SELECT 1 FROM expenses', 'SELECT 1 FROM expenses'],
];

$norm = fn (string $s): string => trim((string) preg_replace('/\s+/', ' ', $s));
$bad = 0;
foreach ($cases as $name => [$scope, $sql, $want]) {
    $got = zone_scope_sql($sql, $scope);
    if ($norm($got) !== $norm($want)) {
        $bad++;
        echo "FAIL  $name\n  got:  $got\n  want: $want\n";
    }
}

// every table that points to a person needs a rule, or a reason to be open
$open = [
    'alumni_event_registrations' => '', 'library_members' => '',
    'users' => 'people lists use the module "users" (Head Office only)', 'faculty' => 'teaching staff, shared', 'wa_campaign_uploads' => 'no person',
    'enquiries' => '', 'admissions' => '',
];
$links = db_all("SELECT TABLE_NAME AS t, GROUP_CONCAT(COLUMN_NAME) AS c FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME IN ('student_id','admission_id','enquiry_id','contact_id','alumni_id','student_fee_id','payment_id','member_id','person_id') AND TABLE_NAME NOT LIKE 'bak%' GROUP BY TABLE_NAME");
foreach ($links as $r) {
    if (zone_table_rule($r['t'], 't', $zone) === null && empty($open[$r['t']])) {
        $bad++;
        echo "FAIL  table {$r['t']} ({$r['c']}) has no rule in zone_table_rule()\n";
    }
}
// the rules must be valid SQL on this database
$tables = array_merge(array_keys(ZONE_ROOTS), array_keys(zone_child_tables()), ['attendance_records', 'attendance_punches', 'staff']);
foreach ($tables as $table) {
    if (!db_table_exists($table)) {
        continue;
    }
    foreach ([$zone, $own, $none] as $scope) {
        try {
            db_value(zone_scope_sql('SELECT COUNT(*) FROM ' . $table, $scope));
        } catch (PDOException $e) {
            $bad++;
            echo "FAIL  rule of $table: " . $e->getMessage() . "\n";
        }
    }
}
try {
    zone_scope_sql('SELECT 1 FROM gimt.students', $zone);
    $bad++;
    echo "FAIL  a limited table with the name of the database must be refused\n";
} catch (RuntimeException $e) {
    // refused, as it should be
}
echo $bad ? "$bad problem(s)\n" : 'OK: ' . count($cases) . ' statements, ' . count($links) . ' linked tables, ' . count($tables) . " rules\n";
exit($bad ? 1 : 0);
