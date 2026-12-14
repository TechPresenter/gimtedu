<?php
/**
 * Demo logins for the zone rules (local databases only): two zonal heads and five counsellors in North and East, one
 * person with two zones, and leads spread over them. Password = the demo password of 10_academics_people.php.
 * Re-runnable: it replaces only its own logins (user names zh.* / zc.*) and gives the open leads to them again.
 *
 *   php tools/seed.php 99_zones_demo
 */
return function (array $opts): void {
    require_once APP_ROOT . '/app/services/zones.php';
    $z = array_column(zones_all(), 'id', 'key');
    if (!$z) {
        throw new RuntimeException('Run the seeder 09_zones first.');
    }
    $people = [ // name, username, role, zones, level
        ['Vikram Chauhan', 'zh.north', 'zonal-head', ['north'], 'zone'],
        ['Sunita Prasad', 'zh.east', 'zonal-head', ['east'], 'zone'],
        ['Deepak Rawat', 'zc.north1', 'zone-counsellor', ['north'], 'own'],
        ['Nisha Tomar', 'zc.north2', 'zone-counsellor', ['north'], 'own'],
        ['Amit Kumar Jha', 'zc.east1', 'zone-counsellor', ['east'], 'own'],
        ['Priya Sinha', 'zc.east2', 'zone-counsellor', ['east'], 'own'],
        ['Farhan Ali', 'zc.westsouth', 'zone-counsellor', ['west', 'south'], 'own'],
    ];
    $hash = password_hash('Demo@12345', PASSWORD_DEFAULT);
    $ids = [];
    foreach ($people as $i => [$name, $username, $role, $zones, $level]) {
        $data = ['name' => $name, 'email' => $username . '@gimt.example', 'phone' => '98990000' . sprintf('%02d', $i + 10), 'password_hash' => $hash, 'designation' => $level === 'zone' ? 'Zonal Head' : 'Counsellor',
            'status' => 'active', 'password_changed_at' => date('Y-m-d H:i:s'), 'zone_access' => $level];
        $id = (int) db_value('SELECT id FROM users WHERE username = ?', [$username]);
        $id ? db_update('users', $data, 'id = ?', [$id]) : $id = db_insert('users', $data + ['username' => $username]);
        db_delete('user_roles', 'user_id = ?', [$id]);
        db_delete('user_zones', 'user_id = ?', [$id]);
        db_exec('INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE slug = ?', [$id, $role]);
        foreach ($zones as $key) {
            db_insert('user_zones', ['user_id' => $id, 'zone_id' => $z[$key]]);
        }
        $ids[$username] = $id;
    }
    zone_login_reset();

    // leads of the demo data have a city only: give them a state, some of them abroad / unknown (Head Office list)
    $cityState = ['Delhi' => 'Delhi', 'Faridabad' => 'Haryana', 'Gurugram' => 'Haryana', 'Jaipur' => 'Rajasthan', 'Dehradun' => 'Uttarakhand', 'Patna' => 'Bihar', 'Gaya' => 'Bihar', 'Ranchi' => 'Jharkhand', 'Kolkata' => 'West Bengal'];
    foreach (db_all('SELECT id, city FROM enquiries WHERE state IS NULL ORDER BY id') as $i => $r) {
        $state = $i % 11 === 0 ? null : ($i % 4 === 0 ? ['Bihar', 'Jharkhand', 'Odisha', 'Maharashtra', 'Karnataka'][intdiv($i, 4) % 5] : ($cityState[$r['city']] ?? 'Uttar Pradesh'));
        if ($state) {
            db_update('enquiries', ['state' => $state], 'id = ?', [(int) $r['id']]);
        }
    }
    zone_backfill();

    // open leads, applications and students of North / East go to the demo counsellors in turn; every third one stays with Head Office staff
    $by = [$z['north'] => [$ids['zc.north1'], $ids['zc.north2']], $z['east'] => [$ids['zc.east1'], $ids['zc.east2']], $z['west'] => [$ids['zc.westsouth']], $z['south'] => [$ids['zc.westsouth']]];
    foreach ($by as $zone => $team) {
        foreach (['enquiries' => 'assigned_to', 'admissions' => 'assigned_to'] as $table => $col) {
            foreach (db_column("SELECT id FROM $table WHERE zone_id = ? ORDER BY id", [$zone]) as $i => $id) {
                if ($i % 3 !== 2) {
                    db_update($table, [$col => $team[$i % count($team)], 'assigned_at' => date('Y-m-d H:i:s', strtotime('-2 days'))], 'id = ?', [(int) $id]);
                }
            }
        }
    }
    db_exec('UPDATE students s JOIN admissions a ON a.id = s.admission_id SET s.counsellor_id = a.assigned_to WHERE a.assigned_to IS NOT NULL');
    if (in_array('zone_id', db_table_columns('wa_contacts'), true)) {
        db_exec('UPDATE wa_contacts c JOIN enquiries e ON e.id = c.enquiry_id SET c.zone_id = e.zone_id, c.counsellor_id = e.assigned_to WHERE e.zone_id IS NOT NULL');
        db_exec('UPDATE wa_contacts c JOIN admissions a ON a.id = c.admission_id SET c.zone_id = a.zone_id, c.counsellor_id = a.assigned_to WHERE a.zone_id IS NOT NULL');
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDOUT, '    logins: ' . implode(', ', array_keys($ids)) . "\n");
    }
};
