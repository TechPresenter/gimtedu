<?php
/**
 * Zones (system data, safe on a live database): the six zones and their states (from zones_list() of the website plus the
 * five union territories it does not name), the settings of the zone rules, the permission rows of the module "zones",
 * the two zone roles, and the zone of records that have none yet. Adds only what is missing: later changes made in the
 * admin panel (System > Zones, Roles) are kept.
 *
 *   php tools/seed.php 09_zones
 */
return function (array $opts): void {
    require_once APP_ROOT . '/includes/partials/zones.php';
    require_once APP_ROOT . '/app/services/phone.php';

    $fresh = !db_value('SELECT COUNT(*) FROM zones');
    $order = 0;
    $stateZone = [];
    foreach (zones_list() as $key => $z) {
        $order++;
        db_exec('INSERT IGNORE INTO zones (zone_key, name, hq_city, color, sort_order) VALUES (?, ?, ?, ?, ?)', [$key, $z['name'], $z['hq'][0], $z['fill'], $order]);
        $id = (int) db_value('SELECT id FROM zones WHERE zone_key = ?', [$key]);
        foreach ($z['states'] as $state => $city) {
            $stateZone[address_state_normalize($state) ?? $state] = [$id, $city];
        }
    }
    // union territories that the plan sheet does not name (owner's answer, 2026-12-14)
    $id = fn (string $key): int => (int) db_value('SELECT id FROM zones WHERE zone_key = ?', [$key]);
    $stateZone += ['Chandigarh' => [$id('north'), null], 'Puducherry' => [$id('south'), null], 'Lakshadweep' => [$id('south'), null],
        'Andaman and Nicobar Islands' => [$id('east'), null], 'Dadra and Nagar Haveli and Daman and Diu' => [$id('west'), null]];
    foreach (address_india_states() as $state) {
        [$zoneId, $city] = $stateZone[$state] ?? [null, null];
        db_exec('INSERT IGNORE INTO zone_states (state, zone_id, office_city) VALUES (?, ?, ?)', [$state, $zoneId, $city]);
    }

    foreach (['zone_auto_assign' => '1', 'zone_first_call_hours' => '24'] as $k => $v) {
        db_exec('INSERT IGNORE INTO settings (`group`, `key`, `value`) VALUES (?, ?, ?)', ['zones', $k, $v]);
    }

    foreach (permission_modules()['zones']['actions'] as $a) {
        db_exec('INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)', ['zones', $a, ucfirst($a) . ' ' . permission_modules()['zones']['label']]);
    }
    $grant = function (string $slug, array $perms): void {
        $roleId = (int) db_value('SELECT id FROM roles WHERE slug = ?', [$slug]);
        foreach ($roleId ? $perms : [] as $module => $actions) {
            foreach ($actions as $a) {
                db_exec('INSERT IGNORE INTO role_permissions (role_id, permission_id) SELECT ?, id FROM permissions WHERE module = ? AND action = ?', [$roleId, $module, $a]);
            }
        }
    };
    if ($fresh) {
        $grant('administrator', ['zones' => permission_modules()['zones']['actions']]);
        $grant('admission-officer', ['zones' => ['view']]);
    }

    // zone roles; what they may do can be changed in Roles & Permissions, never beyond zone_module_limits() (app/zones.php)
    $common = ['dashboard' => ['view'], 'academics' => ['view'], 'notices' => ['view'], 'events' => ['view'], 'fees' => ['view'], 'zones' => ['view']];
    $roles = [
        'zonal-head' => ['Zonal Head', 'Sees the leads, applications, students, team and reports of the own zones only. Fees: view only.', 'purple', 'zone', $common + [
            'enquiries' => ['view', 'create', 'edit', 'export', 'import'], 'admissions' => ['view', 'create', 'edit', 'export'], 'students' => ['view', 'export'],
            'contact_messages' => ['view', 'edit'], 'reports' => ['view', 'export'],
            'whatsapp' => ['view', 'create', 'edit'], 'whatsapp_contacts' => ['view', 'create', 'edit'], 'whatsapp_templates' => ['view'], 'whatsapp_reports' => ['view']]],
        'zone-counsellor' => ['Zone Counsellor', 'Sees only the leads, applications and students given to them in the own zones. Fees: view only.', 'cyan', 'own', $common + [
            'enquiries' => ['view', 'create', 'edit'], 'admissions' => ['view', 'create', 'edit'], 'students' => ['view'],
            'whatsapp' => ['view', 'create', 'edit'], 'whatsapp_contacts' => ['view', 'edit'], 'whatsapp_templates' => ['view']]],
    ];
    foreach ($roles as $slug => [$name, $desc, $color, $level, $perms]) {
        if (db_value('SELECT COUNT(*) FROM roles WHERE slug = ?', [$slug])) {
            continue;
        }
        db_insert('roles', ['name' => $name, 'slug' => $slug, 'description' => $desc, 'is_system' => 1, 'is_super' => 0, 'color' => $color, 'zone_level' => $level]);
        $grant($slug, $perms);
    }

    require_once APP_ROOT . '/app/zones.php';
    $n = zone_backfill();
    if (PHP_SAPI === 'cli') {
        fwrite(STDOUT, '    zones: ' . db_value('SELECT COUNT(*) FROM zones') . ', states: ' . db_value('SELECT COUNT(*) FROM zone_states') . ', records that got a zone: ' . $n . "\n");
    }
};
