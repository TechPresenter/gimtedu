<?php
/**
 * Non-teaching staff endpoints (list/create/update/delete go through /api/crud/staff).
 *   GET  /api/staff/summary                        KPIs + charts for the staff list
 *   GET  /api/staff/{id}/profile                   profile header, stats, account, upcoming leaves, LOP
 *   GET  /api/staff/{id}/attendance?month=YYYY-MM  employee attendance calendar + summary
 *   GET  /api/staff/{id}/activity                  audit trail
 *   GET  /api/staff/{id}/balance                   leave balance (current session)
 *   GET  /api/staff/login-roles                    roles the signed-in user may give to a staff login [{id, name, zone_level, is_default}]
 *   POST /api/staff/{id}/account                   create login account {username?, role_id?}
 *   POST /api/staff/{id}/status                    {status}
 * Document verification is shared: POST /api/faculty/documents/{id}/verify
 */
require_once APP_ROOT . '/app/services/hr.php';

hr_register_employee_routes('staff');

route('GET', '/staff/login-roles', function () {
    api_require('faculty', 'edit');
    require_once APP_ROOT . '/app/services/system.php';
    $ids = system_assignable_role_ids();
    $rows = $ids ? db_all('SELECT id, name, zone_level, slug FROM roles WHERE is_super = 0 AND id IN (' . implode(',', $ids) . ') ORDER BY name') : [];
    api_ok(array_map(fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'zone_level' => $r['zone_level'], 'is_default' => $r['slug'] === 'staff'], $rows));
});
