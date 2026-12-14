<?php
/**
 * System administration services: settings schema & persistence, users/roles helpers, permission matrix,
 * activity & login statistics and the security checklist.
 *
 * Used by api/routes/{users,roles,settings,security,activity-logs}.php and app/modules/{users,roles,...}.php.
 */

require_once APP_ROOT . '/app/registry.php';
require_once APP_ROOT . '/app/services/site_brand.php';

/* ------------------------------------------------------------------
 * Users & roles
 * ------------------------------------------------------------------ */

/** Number of active users holding a super-admin role (optionally ignoring one user). */
function system_super_admin_count(?int $exceptUserId = null): int
{
    $sql = "SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id
            WHERE r.is_super = 1 AND u.status = 'active'";
    $args = [];
    if ($exceptUserId) {
        $sql .= ' AND u.id <> ?';
        $args[] = $exceptUserId;
    }
    return (int) db_value($sql, $args);
}

function system_user_is_super(int $userId): bool
{
    return (bool) db_value('SELECT COUNT(*) FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.is_super = 1', [$userId]);
}

function system_super_role_ids(): array
{
    return array_map('intval', db_column('SELECT id FROM roles WHERE is_super = 1'));
}

/** Normalise role ids from input (array, JSON or comma list) to unique ints. */
function system_role_ids_from_input($value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
        $value = is_array($decoded) ? $decoded : explode(',', $value);
    }
    return array_values(array_unique(array_filter(array_map('intval', (array) $value))));
}

/* ---- who may give which role ---- */

/**
 * Roles that the signed-in user may give to somebody: only roles whose every permission the user holds too (a Super Admin:
 * all roles). $ignore = permission modules that do not count. Used by the user form and by logins made for staff.
 */
function system_assignable_role_ids(array $ignore = []): array
{
    if (is_super_admin()) {
        return array_map('intval', db_column('SELECT id FROM roles'));
    }
    $out = [];
    foreach (db_all("SELECT r.id, p.module, p.action FROM roles r LEFT JOIN role_permissions rp ON rp.role_id = r.id LEFT JOIN permissions p ON p.id = rp.permission_id WHERE r.is_super = 0") as $r) {
        $out[(int) $r['id']] = ($out[(int) $r['id']] ?? true) && ($r['module'] === null || in_array($r['module'], $ignore, true) || can($r['module'], $r['action']));
    }
    return array_keys(array_filter($out));
}

/** Why the signed-in user cannot give this role, or null when it is fine. */
function system_role_grant_error(array $role, array $ignore = []): ?string
{
    if (is_super_admin()) {
        return null;
    }
    if (!empty($role['is_super'])) {
        return 'Only a Super Admin can assign the Super Admin role.';
    }
    foreach (role_permission_keys((int) $role['id']) as $k) {
        [$mod, $act] = explode('.', $k, 2);
        if (!in_array($mod, $ignore, true) && !can($mod, $act)) {
            return "You cannot assign the {$role['name']} role because it includes permissions you do not have ($k).";
        }
    }
    return null;
}

/* ---- zone access of a login (what it means: app/zones.php) ---- */

/** Choices of "Works for" in the user form. */
const SYSTEM_ZONE_ACCESS = ['all' => 'Head Office (all zones)', 'zone' => 'Whole zone (Zonal Head)', 'own' => 'Only own leads (Counsellor)'];

/** Shown with every role that has a zone limit. */
const SYSTEM_ZONE_ROLE_NOTE = 'People with this role work only in their own zones. Fees are view only for them; users, roles, settings and backup stay closed, whatever is ticked here.';

/** Level of a login with these roles: the chosen one, never wider than roles.zone_level of any role; a Super Admin is always Head Office. */
function system_zone_level(string $chosen, array $roleIds): string
{
    $narrow = ['all' => 0, 'zone' => 1, 'own' => 2];
    $level = isset($narrow[$chosen]) ? $chosen : 'own';
    $roleIds = array_map('intval', $roleIds);
    foreach ($roleIds ? db_all('SELECT is_super, zone_level FROM roles WHERE id IN (' . implode(',', $roleIds) . ')') : [] as $r) {
        if ((int) $r['is_super'] === 1) {
            return 'all';
        }
        if (($narrow[$r['zone_level'] ?? ''] ?? 0) > $narrow[$level]) {
            $level = (string) $r['zone_level'];
        }
    }
    return $level;
}

/** SQL of the same rule for lists ($t = alias of users): all | zone | own. */
function system_zone_level_sql(string $t = 't'): string
{
    $has = fn (string $cond): string => "EXISTS (SELECT 1 FROM user_roles zur JOIN roles zr ON zr.id = zur.role_id WHERE zur.user_id = $t.id AND $cond)";
    return "(CASE WHEN " . $has('zr.is_super = 1') . " THEN 'all' WHEN $t.zone_access = 'own' OR " . $has("zr.zone_level = 'own'") . " THEN 'own' WHEN $t.zone_access = 'zone' OR " . $has("zr.zone_level = 'zone'") . " THEN 'zone' ELSE 'all' END)";
}

/** "Head Office (all zones)", "Whole zone: East Zone", "Only own leads: West Zone, South Zone". */
function system_zone_text(string $level, array $zoneIds): string
{
    return $level === 'all' ? ZONE_LEVELS['all'] : ZONE_LEVELS[$level === 'zone' ? 'zone' : 'own'] . ': ' . ($zoneIds ? implode(', ', array_map(fn ($z) => zone_name((int) $z), $zoneIds)) : 'no zone yet');
}

/** Zones as the admin app shows them: [{id, key, name, color}]. */
function system_zone_refs(array $zoneIds): array
{
    $out = [];
    foreach ($zoneIds as $id) {
        if ($z = zones_all()[(int) $id] ?? null) {
            $out[] = ['id' => $z['id'], 'key' => $z['key'], 'name' => $z['name'], 'color' => $z['color']];
        }
    }
    return $out;
}

/**
 * Saves level and zones of a login (checked by the caller). The new rights count from the next request of that user: roles,
 * level and zones are read from the database on every request, nothing of it is kept in the session.
 */
function system_zone_access_save(int $userId, string $level, array $zoneIds): void
{
    db_update('users', ['zone_access' => $level], 'id = ?', [$userId]);
    db_exec('DELETE FROM user_zones WHERE user_id = ?', [$userId]);
    foreach ($level === 'all' ? [] : array_unique(array_map('intval', $zoneIds)) as $z) {
        db_exec('INSERT INTO user_zones (user_id, zone_id) VALUES (?, ?)', [$userId, $z]);
    }
    zone_login_reset();
}

/**
 * Open enquiries and applications that are still given to a person who cannot work on them: the login is inactive, or the
 * record is in a zone that the person does not work in (any more). One entry per person ($userId = only this person):
 * ['id', 'name', 'status', 'enquiries', 'admissions', 'groups' => [['zone_id', 'zone', 'color', 'enquiries', 'admissions']]].
 * $withIds adds the record ids to the groups ('enquiry_ids', 'admission_ids').
 */
function system_stranded_leads(?int $userId = null, bool $withIds = false): array
{
    return zone_unscoped(function () use ($userId, $withIds): array {
        $out = [];
        foreach (['enquiries' => "r.status NOT IN ('converted', 'closed', 'not_interested')", 'admissions' => "r.stage NOT IN ('confirmed', 'rejected', 'withdrawn')"] as $table => $open) {
            $rows = db_all('SELECT r.assigned_to, r.zone_id, u.name, u.status, ' . ($withIds ? 'r.id' : 'COUNT(*) AS n') . " FROM $table r JOIN users u ON u.id = r.assigned_to WHERE $open" . ($userId ? ' AND r.assigned_to = ?' : '')
                . ($withIds ? ' ORDER BY r.id' : ' GROUP BY r.assigned_to, r.zone_id, u.name, u.status ORDER BY u.name'), $userId ? [$userId] : []);
            foreach ($rows as $r) {
                $uid = (int) $r['assigned_to'];
                $zone = $r['zone_id'] ? (int) $r['zone_id'] : null;
                if ($r['status'] === 'active' && zone_covers($uid, $zone)) {
                    continue;
                }
                $out[$uid] ??= ['id' => $uid, 'name' => $r['name'], 'status' => $r['status'], 'enquiries' => 0, 'admissions' => 0, 'groups' => []];
                $out[$uid]['groups'][(int) $zone] ??= ['zone_id' => $zone, 'zone' => $zone ? zone_name($zone) : 'Head Office list', 'color' => $zone ? zones_all()[$zone]['color'] ?? null : null, 'enquiries' => 0, 'admissions' => 0]
                    + ($withIds ? ['enquiry_ids' => [], 'admission_ids' => []] : []);
                $n = $withIds ? 1 : (int) $r['n'];
                $out[$uid][$table] += $n;
                $out[$uid]['groups'][(int) $zone][$table] += $n;
                if ($withIds) {
                    $out[$uid]['groups'][(int) $zone][$table === 'enquiries' ? 'enquiry_ids' : 'admission_ids'][] = (int) $r['id'];
                }
            }
        }
        return array_values(array_map(fn ($p) => ['groups' => array_values($p['groups'])] + $p, $out));
    });
}

/** " 8 open enquiries and 2 open applications are still with this person." or "" (for messages after a login was changed). */
function system_stranded_text(?array $person): string
{
    $parts = [];
    foreach ($person ? ['enquiries' => ['enquiry', 'enquiries'], 'admissions' => ['application', 'applications']] : [] as $k => [$one, $many]) {
        if ($person[$k]) {
            $parts[] = $person[$k] . ' open ' . ($person[$k] === 1 ? $one : $many);
        }
    }
    return $parts ? ' ' . implode(' and ', $parts) . ($person['enquiries'] + $person['admissions'] === 1 ? ' is' : ' are') . ' still with this person.' : '';
}

/** Throws CrudException when changing $userId would leave the institute without an active super admin. */
function system_guard_last_super_admin(int $userId, string $what): void
{
    if (system_user_is_super($userId) && system_super_admin_count($userId) === 0) {
        throw new CrudException("You cannot $what the last active Super Admin. Assign the Super Admin role to another active user first.");
    }
}

/** Random password that satisfies the configured policy. */
function system_generate_password(int $length = 12): string
{
    $length = max($length, (int) setting('password_min_length', 8) + 2);
    $sets = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '@#$%&*!?'];
    $chars = [];
    foreach ($sets as $set) {
        $chars[] = $set[random_int(0, strlen($set) - 1)];
    }
    $all = implode('', $sets);
    while (count($chars) < $length) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }
    return implode('', $chars);
}

/** Meaning of each permission action (shown in the roles matrix legend). */
function permission_action_meta(): array
{
    return [
        'view' => ['label' => 'View', 'description' => 'Open the module, see lists, dashboards and record details.'],
        'create' => ['label' => 'Create', 'description' => 'Add new records (e.g. a student, a payment, a notice).'],
        'edit' => ['label' => 'Edit', 'description' => 'Change existing records and their status.'],
        'delete' => ['label' => 'Delete', 'description' => 'Permanently remove records. Use sparingly.'],
        'export' => ['label' => 'Export', 'description' => 'Download CSV / Excel / PDF exports and print reports.'],
        'import' => ['label' => 'Import', 'description' => 'Bulk-upload records from CSV or Excel files.'],
        'approve' => ['label' => 'Approve', 'description' => 'Approve or reject workflow items (admissions, refunds, leave…).'],
        'publish' => ['label' => 'Publish', 'description' => 'Make content or results visible to students and the website.'],
        'manage' => ['label' => 'Manage', 'description' => 'Full control of the module — implies every other action.'],
    ];
}

/** Registry grouped for the matrix editor: [{group, modules: [{key, label, actions[]}]}] */
function permission_matrix_groups(): array
{
    $groups = [];
    foreach (permission_modules() as $key => $def) {
        $groups[$def['group']][] = ['key' => $key, 'label' => $def['label'], 'actions' => array_values($def['actions'])];
    }
    $out = [];
    foreach ($groups as $name => $modules) {
        $out[] = ['group' => $name, 'modules' => $modules];
    }
    return $out;
}

/** 'module.action' keys granted to a role. */
function role_permission_keys(int $roleId): array
{
    return db_column("SELECT CONCAT(p.module, '.', p.action) FROM role_permissions rp JOIN permissions p ON p.id = rp.permission_id WHERE rp.role_id = ? ORDER BY p.module, p.action", [$roleId]);
}

/**
 * Replace a role's permissions atomically. $keys = ['students.view', ...]. Returns [added, removed] key lists.
 * Unknown module/action pairs are rejected with an InvalidArgumentException.
 */
function role_save_permissions(int $roleId, array $keys): array
{
    $registry = permission_modules();
    $wanted = [];
    foreach ($keys as $k) {
        if (!is_string($k) || !str_contains($k, '.')) {
            throw new InvalidArgumentException('Invalid permission key.');
        }
        [$module, $action] = explode('.', $k, 2);
        if (!isset($registry[$module]) || !in_array($action, $registry[$module]['actions'], true)) {
            throw new InvalidArgumentException("Unknown permission: $k");
        }
        $wanted[$k] = true;
    }
    $before = role_permission_keys($roleId);
    db_transaction(function () use ($roleId, $wanted, $registry) {
        // Make sure every permission row exists (registry may have grown since the seed ran).
        foreach (array_keys($wanted) as $k) {
            [$module, $action] = explode('.', $k, 2);
            db_exec('INSERT IGNORE INTO permissions (module, action, label) VALUES (?, ?, ?)', [$module, $action, ucfirst($action) . ' ' . $registry[$module]['label']]);
        }
        db_exec('DELETE FROM role_permissions WHERE role_id = ?', [$roleId]);
        if ($wanted) {
            $pairs = [];
            $args = [];
            foreach (array_keys($wanted) as $k) {
                [$module, $action] = explode('.', $k, 2);
                $pairs[] = '(p.module = ? AND p.action = ?)';
                $args[] = $module;
                $args[] = $action;
            }
            foreach (array_chunk(array_keys($pairs), 100) as $chunk) {
                $sqlPairs = [];
                $sqlArgs = [$roleId];
                foreach ($chunk as $i) {
                    $sqlPairs[] = $pairs[$i];
                    $sqlArgs[] = $args[$i * 2];
                    $sqlArgs[] = $args[$i * 2 + 1];
                }
                db_exec('INSERT INTO role_permissions (role_id, permission_id) SELECT ?, p.id FROM permissions p WHERE ' . implode(' OR ', $sqlPairs), $sqlArgs);
            }
        }
    });
    $after = array_keys($wanted);
    return [array_values(array_diff($after, $before)), array_values(array_diff($before, $after))];
}

/* ------------------------------------------------------------------
 * Settings schema
 * ------------------------------------------------------------------ */

/**
 * Settings dashboard definition. Every key seeded in database/seed/01_core.php appears here, grouped as there (except
 * settings_hidden_keys()).
 * Field: key, label, type (text|email|url|tel|number|select|toggle|color|textarea|password|image|checkboxes),
 *        rules (validate() rules), options, help, placeholder, col (1-12), secret, suffix,
 *        readonly (shown disabled, never saved), format ('approvals': JSON stored, edited as lines)
 */
function settings_schema(): array
{
    $yesNo = ['1' => 'Yes', '0' => 'No'];
    $timezones = ['Asia/Kolkata' => 'Asia/Kolkata (IST, UTC+05:30)', 'Asia/Dubai' => 'Asia/Dubai (UTC+04:00)', 'Asia/Singapore' => 'Asia/Singapore (UTC+08:00)',
        'Asia/Kathmandu' => 'Asia/Kathmandu (UTC+05:45)', 'Asia/Dhaka' => 'Asia/Dhaka (UTC+06:00)', 'Europe/London' => 'Europe/London (GMT/BST)',
        'America/New_York' => 'America/New_York (EST/EDT)', 'UTC' => 'UTC'];
    $dateFormats = [];
    foreach (['d M Y', 'd/m/Y', 'd-m-Y', 'Y-m-d', 'M d, Y', 'd F Y'] as $f) {
        $dateFormats[$f] = date($f, strtotime('2026-10-07')) . '  (' . $f . ')';
    }

    return [
        'general' => [
            'title' => 'General', 'icon' => 'building-2', 'description' => 'Institute identity, contact details, academic session and regional formats.',
            'sections' => [
                ['key' => 'institute', 'title' => 'Institute information', 'description' => 'Shown on the website, letterheads, receipts and emails.', 'fields' => [
                    ['key' => 'institute_name', 'label' => 'Institute name', 'rules' => 'required|max:190', 'col' => 8],
                    ['key' => 'institute_short_name', 'label' => 'Short name', 'rules' => 'required|max:20', 'col' => 4, 'placeholder' => 'GIMT'],
                    ['key' => 'brand_name', 'label' => 'Brand name', 'rules' => 'max:60', 'col' => 4],
                    ['key' => 'tagline', 'label' => 'Tagline', 'rules' => 'max:150', 'col' => 8],
                    ['key' => 'established_year', 'label' => 'Established year', 'type' => 'number', 'rules' => 'integer|min:1800|max:2100', 'col' => 4],
                    ['key' => 'affiliation', 'label' => 'Affiliation / approvals', 'rules' => 'max:255', 'col' => 8],
                    ['key' => 'admissions_open_text', 'label' => 'Admissions banner text', 'rules' => 'max:120', 'col' => 12, 'help' => 'Shown in the website top bar and dashboard welcome card.'],
                ]],
                ['key' => 'session', 'title' => 'Academic session', 'description' => 'The current session drives fees, attendance, exams and reports.', 'type' => 'session', 'fields' => []],
                ['key' => 'contact', 'title' => 'Address & contact', 'description' => 'Primary contact details used across the system.', 'fields' => [
                    ['key' => 'address', 'label' => 'Address', 'type' => 'textarea', 'rules' => 'required|max:500', 'col' => 12],
                    ['key' => 'city', 'label' => 'City', 'rules' => 'max:80', 'col' => 4],
                    ['key' => 'state', 'label' => 'State', 'rules' => 'max:80', 'col' => 4],
                    ['key' => 'pincode', 'label' => 'PIN code', 'rules' => ['regex:/^[0-9A-Za-z \-]{3,10}$/'], 'col' => 4],
                    ['key' => 'country', 'label' => 'Country', 'rules' => 'max:80', 'col' => 4],
                    ['key' => 'phone', 'label' => 'Phone', 'type' => 'tel', 'rules' => 'required|phone', 'col' => 4],
                    ['key' => 'phone_alt', 'label' => 'Alternate phone', 'type' => 'tel', 'rules' => 'phone', 'col' => 4],
                    ['key' => 'email', 'label' => 'General email', 'type' => 'email', 'rules' => 'required|email', 'col' => 4],
                    ['key' => 'admission_email', 'label' => 'Admissions email', 'type' => 'email', 'rules' => 'email', 'col' => 4],
                    ['key' => 'support_email', 'label' => 'Support email', 'type' => 'email', 'rules' => 'email', 'col' => 4],
                    ['key' => 'placement_email', 'label' => 'Placement cell email', 'type' => 'email', 'rules' => 'email', 'col' => 6, 'help' => 'Recruiter enquiries on /placement. Blank = general email.'],
                    ['key' => 'alumni_email', 'label' => 'Alumni office email', 'type' => 'email', 'rules' => 'email', 'col' => 6, 'help' => 'Shown on /alumni. Blank = general email.'],
                    ['key' => 'website', 'label' => 'Website', 'rules' => 'max:120', 'col' => 6, 'placeholder' => 'https://gimtedu.com'],
                    ['key' => 'office_hours', 'label' => 'Office hours', 'rules' => 'max:120', 'col' => 6],
                ]],
                ['key' => 'location', 'title' => 'Map & location', 'description' => 'Used by the contact page map and directions links.', 'fields' => [
                    ['key' => 'map_embed_url', 'label' => 'Google Maps embed URL', 'type' => 'url', 'rules' => 'url|max:500', 'col' => 12],
                    ['key' => 'latitude', 'label' => 'Latitude', 'rules' => 'numeric|min:-90|max:90', 'col' => 6],
                    ['key' => 'longitude', 'label' => 'Longitude', 'rules' => 'numeric|min:-180|max:180', 'col' => 6],
                ]],
                ['key' => 'regional', 'title' => 'Regional & formats', 'description' => 'Date, time zone and currency preferences.', 'fields' => [
                    ['key' => 'date_format', 'label' => 'Date format', 'type' => 'select', 'options' => $dateFormats, 'rules' => 'required', 'col' => 6],
                    ['key' => 'timezone', 'label' => 'Time zone', 'type' => 'select', 'options' => $timezones, 'rules' => 'required', 'col' => 6],
                    ['key' => 'currency_code', 'label' => 'Currency', 'type' => 'select', 'options' => ['INR' => 'INR — Indian Rupee', 'USD' => 'USD — US Dollar', 'AED' => 'AED — UAE Dirham', 'NPR' => 'NPR — Nepalese Rupee'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'currency_symbol', 'label' => 'Currency symbol', 'rules' => 'required|max:5', 'col' => 6],
                ]],
            ],
        ],
        'website' => [
            'title' => 'Website', 'icon' => 'globe', 'description' => 'Logo, header, announcements, footer, floating buttons, campaign pages and visitor counter of the public website.',
            'sections' => [
                ['key' => 'branding', 'title' => 'Logo & favicon', 'description' => 'PNG, JPG or WEBP. Transparent PNG recommended for logos.', 'fields' => [
                    ['key' => 'logo', 'label' => 'Logo (light backgrounds)', 'type' => 'image', 'col' => 4, 'default_preview' => BRAND_LOGO_FILE],
                    ['key' => 'logo_white', 'label' => 'Logo (dark backgrounds)', 'type' => 'image', 'col' => 4, 'default_preview' => BRAND_LOGO_WHITE_FILE, 'dark' => true],
                    ['key' => 'favicon', 'label' => 'Favicon', 'type' => 'image', 'col' => 4, 'default_preview' => BRAND_EMBLEM_FILE, 'help' => 'Square image, at least 64×64 px.'],
                ]],
                // public website colours + fonts (app/services/site_brand.php; client request 2026-10-26). The legacy keys
                // primary_color / accent_color / heading_font / body_font stay hidden (settings_hidden_keys()).
                ['key' => 'brand', 'title' => 'Brand colours & fonts', 'description' => 'Applied to the whole public website. Darker and lighter shades are generated automatically and keep text readable. The admin panel, portals and printed documents keep their own look.', 'fields' => [
                    ['key' => 'site_brand_color', 'label' => 'Brand colour', 'type' => 'color', 'default' => '#0B2A5B', 'rules' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'col' => 3, 'help' => 'Headings, navy bands, navy buttons — exactly this colour when white text on it stays readable; a very light colour is darkened automatically. Default #0B2A5B.'],
                    ['key' => 'site_accent_color', 'label' => 'Accent colour', 'type' => 'color', 'default' => '#F05A28', 'rules' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'col' => 3, 'help' => 'Apply buttons, highlights, icons. Button shades are generated for white text. Default #F05A28.'],
                    ['key' => 'site_font_heading', 'label' => 'Heading font', 'type' => 'select', 'options' => site_font_options(), 'default' => 'plus-jakarta-sans', 'rules' => 'required', 'col' => 3],
                    ['key' => 'site_font_body', 'label' => 'Body font', 'type' => 'select', 'options' => site_font_options(), 'default' => 'inter', 'rules' => 'required', 'col' => 3],
                    ['key' => 'site_text_color', 'label' => 'Text colour', 'type' => 'color', 'default' => '#4A5568', 'rules' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'col' => 3, 'help' => 'Paragraphs and other body text on light backgrounds (headings follow the brand colour). Keep it dark so it stays readable. Default #4A5568.'],
                ]],
                ['key' => 'header', 'title' => 'Header', 'description' => 'Top bar and call-to-action button.', 'fields' => [
                    ['key' => 'header_cta_text', 'label' => 'CTA button text', 'rules' => 'required|max:40', 'col' => 6],
                    ['key' => 'header_cta_url', 'label' => 'CTA button link', 'type' => 'url', 'rules' => 'required|url|max:255', 'col' => 6, 'placeholder' => '/apply'],
                    ['key' => 'whatsapp_number', 'label' => 'WhatsApp number', 'rules' => ['regex:/^[0-9]{8,15}$/'], 'col' => 6, 'help' => 'Digits only with country code, e.g. 919955446477.'],
                    ['key' => 'show_topbar', 'label' => 'Show top information bar', 'type' => 'toggle', 'col' => 6, 'help' => 'Blue bar above the header: phone, WhatsApp, e-mail, the admission line and the notices.'],
                ]],
                ['key' => 'announcements', 'title' => 'Announcement strip & admission bar', 'description' => 'Messages above the header. Top bar and News ticker items published in CMS › Announcements take priority over the strip text below.', 'fields' => [
                    ['key' => 'announcement_strip_text', 'label' => 'Announcement strip text', 'type' => 'textarea', 'rules' => 'max:1000', 'col' => 12,
                        'placeholder' => 'Admissions Open for 2026-27 | Merit scholarships available | Call 99554 46477',
                        'help' => 'Separate messages with a vertical bar ( | ); up to 8 scroll in the navy strip. Shown while “Show top information bar” is on and no Top bar / News ticker announcement is published. Blank = the admissions banner text.'],
                    ['key' => 'site_admission_bar', 'label' => 'Show the admission notice bar', 'type' => 'toggle', 'col' => 6, 'help' => 'The admission line is part of the blue top bar. Switch this on to keep the bar on pages that hide announcements (Contact, Verify Certificate) and when the top information bar is off.'],
                    ['key' => 'admission_bar_text', 'label' => 'Admission bar text', 'rules' => 'max:160', 'col' => 6, 'placeholder' => 'Admissions Open for 2026-27 · Rolling admissions — until seats are filled',
                        'help' => 'Blank = the admissions banner text (General).'],
                ]],
                ['key' => 'footer', 'title' => 'Footer', 'description' => 'About text, copyright line and developer credit. Use {year} for the current year.', 'fields' => [
                    ['key' => 'footer_about', 'label' => 'About text', 'type' => 'textarea', 'rules' => 'max:600', 'col' => 12],
                    ['key' => 'footer_group_text', 'label' => 'Group name before the copyright', 'rules' => 'max:120', 'col' => 12, 'default' => 'GIMT Group of Institutes', 'placeholder' => 'GIMT Group of Institutes', 'help' => 'Shown first in the footer copyright line: “GIMT Group of Institutes | © 2026 …”. Blank = not shown.'],
                    ['key' => 'copyright_text', 'label' => 'Copyright text', 'rules' => 'max:255', 'col' => 12],
                    ['key' => 'footer_credit_text', 'label' => 'Developer credit text', 'rules' => 'max:120', 'col' => 4, 'placeholder' => 'Design, Maintain And Developed By'],
                    ['key' => 'footer_credit_name', 'label' => 'Developer name', 'rules' => 'max:120', 'col' => 4, 'placeholder' => 'Appsgain Technologies Private Limited'],
                    ['key' => 'footer_credit_url', 'label' => 'Developer website', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 4, 'placeholder' => 'https://appsgain.in',
                        'help' => 'Blank fields use the built-in credit.'],
                ]],
                ['key' => 'floating', 'title' => 'Floating buttons', 'description' => 'Quick-contact buttons that stay on screen while visitors scroll.', 'fields' => [
                    ['key' => 'site_chat_style', 'label' => 'WhatsApp chat button', 'type' => 'select', 'rules' => 'required', 'col' => 6,
                        'options' => ['tab' => '“Chat” side tab + round call button', 'button' => 'Round WhatsApp button', 'none' => 'Hidden'],
                        'help' => 'Appears only when a WhatsApp number is set under Header.'],
                    ['key' => 'site_enquiry_tab', 'label' => 'Show the “Enquire Now” side tab', 'type' => 'toggle', 'col' => 6, 'help' => 'Opens the enquiry popup. Never shown on the Apply, Contact and campaign landing pages.'],
                    ['key' => 'site_mobile_cta', 'label' => 'Show the Call / Apply bar on phones', 'type' => 'toggle', 'col' => 6, 'help' => 'Sticky bar at the bottom of small screens with Call, WhatsApp and the header CTA (not on the Apply page).'],
                    ['key' => 'site_cursor', 'label' => 'Custom cursor ring (desktop)', 'type' => 'toggle', 'col' => 6, 'help' => 'Decorative ring that follows the mouse pointer on desktop computers.'],
                ]],
                ['key' => 'appearance', 'title' => 'Appearance', 'description' => 'Colour theme and the default layout of listing pages. Visitors can still pick their own theme and view (remembered in their browser).', 'fields' => [
                    ['key' => 'site_theme_default', 'label' => 'Default colour theme', 'type' => 'select', 'options' => ['system' => 'System (follow the visitor’s device)', 'light' => 'Light', 'dark' => 'Dark'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'site_theme_toggle', 'label' => 'Show the Light / Dark / System switch', 'type' => 'toggle', 'col' => 6, 'help' => 'Off = every visitor sees the default theme.'],
                    ['key' => 'page_hero_variant', 'label' => 'Inner page header style', 'type' => 'select', 'rules' => 'required', 'col' => 12,
                        'options' => ['light' => 'Light — warm background with a photo collage', 'dark' => 'Dark — navy band with a photo collage', 'photo' => 'Photo — full-width photo with a navy overlay'],
                        'help' => 'The title band at the top of inner pages such as About, Programs and Contact. Pages designed with their own style keep it.'],
                    ['key' => 'view_mode_default', 'label' => 'Default listing view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6, 'help' => 'Used where no page-specific view is set.'],
                    ['key' => 'view_mode_programs', 'label' => 'Programs page view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'view_mode_faculty', 'label' => 'Faculty directory view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'view_mode_notices', 'label' => 'Notice board view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'view_mode_events', 'label' => 'Events view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'view_mode_news', 'label' => 'News & blog view', 'type' => 'select', 'options' => ['grid' => 'Grid', 'list' => 'List', 'compact' => 'Compact', 'detailed' => 'Detailed'], 'rules' => 'required', 'col' => 6],
                ]],
                ['key' => 'enquiry_popup', 'title' => 'Enquiry popup', 'description' => 'The “Get Free Counselling” popup (Enquire Now tab, Request a Callback buttons) and its automatic opening on the homepage — once per visit, never after the visitor has sent an enquiry.', 'fields' => [
                    ['key' => 'enquiry_modal_image', 'label' => 'Popup photo', 'type' => 'image', 'col' => 4, 'default_preview' => 'assets/images/site/popup-counsellor.webp', 'help' => 'A smiling student or counsellor. A transparent PNG cut-out (about 600×700 px) stands on the gold shape; other photos are shown in a rounded frame.'],
                    ['key' => 'enquiry_popup_title', 'label' => 'Popup heading', 'rules' => 'max:80', 'col' => 8, 'placeholder' => 'Get [Free Counselling]', 'help' => 'Words in [square brackets] get the yellow-gold highlight.'],
                    ['key' => 'enquiry_popup_ribbon', 'label' => 'Ribbon text', 'rules' => 'max:60', 'col' => 8, 'placeholder' => 'Admissions Open {session}', 'help' => '{session} is replaced by the admission session, e.g. 2026-27.'],
                    ['key' => 'enquiry_popup_auto', 'label' => 'Open automatically on the homepage', 'type' => 'toggle', 'col' => 6, 'help' => 'Once per visit; on phones only after the visitor has scrolled or 20 seconds.'],
                    ['key' => 'enquiry_popup_delay', 'label' => 'Delay before it opens', 'type' => 'number', 'rules' => 'required|integer|min:3|max:60', 'col' => 6, 'suffix' => 'seconds'],
                ]],
                ['key' => 'landing', 'title' => 'Campaign landing pages', 'description' => 'The advertising pages at /admissions-open and /admissions-open/{program}. Blank text fields use the built-in wording; program pages use the program name in the headline.', 'fields' => [
                    ['key' => 'admissions_deadline', 'label' => 'Application deadline', 'rules' => 'date', 'col' => 6, 'placeholder' => '2026-11-30 23:59',
                        'help' => 'YYYY-MM-DD or YYYY-MM-DD HH:MM. Drives the countdown, the admission bar and the chatbot; hidden once it has passed. Blank = no deadline shown.'],
                    ['key' => 'landing_scholarship_text', 'label' => 'Scholarship line', 'rules' => 'max:160', 'col' => 6, 'placeholder' => 'Merit scholarships up to 50% of tuition',
                        'help' => 'Blank = worked out from the active scholarships (highest percentage).'],
                    ['key' => 'landing_hero_title', 'label' => 'Hero headline', 'rules' => 'max:120', 'col' => 6, 'placeholder' => 'Industry-Ready UG & PG Programs at'],
                    ['key' => 'landing_hero_pill', 'label' => 'Hero highlighted phrase', 'rules' => 'max:120', 'col' => 6, 'placeholder' => 'Global Institute of Management & Technology', 'help' => 'Second line of the headline, on a pill. Blank = the institute name.'],
                    ['key' => 'landing_hero_image', 'label' => 'Hero photo', 'type' => 'image', 'col' => 6, 'default_preview' => 'assets/images/site/lp-hero-counsellor.webp',
                        'help' => 'Tall portrait (about 720×1080 px) beside the form on wide screens. Blank = the built-in admission counsellor photo.'],
                    ['key' => 'landing_counsellor_image', 'label' => 'Counsellor photo', 'type' => 'image', 'col' => 6, 'default_preview' => 'assets/images/site/lp-counsellor.webp',
                        'help' => 'White card beside the enquiry form at the bottom of the page, shown whole (about 1100×1000 px; keep the lower edge plain, the Call button sits there). Blank = the built-in counsellor photo.'],
                    ['key' => 'landing_strip_text', 'label' => 'Top strip messages', 'rules' => 'max:500', 'col' => 12, 'placeholder' => 'Admissions open for 2026-27 | Rolling admissions — until seats are filled | Free career counselling',
                        'help' => 'Separate messages with a vertical bar ( | ). Blank = admissions session, deadline, scholarship line and helpline.'],
                    ['key' => 'landing_form_title', 'label' => 'Enquiry form heading', 'rules' => 'max:80', 'col' => 4, 'placeholder' => 'Talk to an Admission Expert'],
                    ['key' => 'landing_form_highlight', 'label' => 'Highlighted words', 'rules' => 'max:60', 'col' => 4, 'placeholder' => 'Admission Expert', 'help' => 'Part of the heading to colour.'],
                    ['key' => 'landing_form_subtitle', 'label' => 'Form subtitle', 'rules' => 'max:120', 'col' => 4, 'placeholder' => 'Get a Free Career Counselling Session'],
                    ['key' => 'landing_financing_title', 'label' => 'Fee payment card title', 'rules' => 'max:80', 'col' => 4, 'placeholder' => 'Semester-wise fee payment'],
                    ['key' => 'landing_financing_text', 'label' => 'Fee payment card text', 'type' => 'textarea', 'rules' => 'max:400', 'col' => 8],
                    ['key' => 'landing_show_seats', 'label' => 'Show the real seats-filled percentage', 'type' => 'toggle', 'col' => 6, 'help' => 'Confirmed admissions this session against the program intake. Hidden when the intake is not set.'],
                    ['key' => 'landing_indexable', 'label' => 'Let search engines index these pages', 'type' => 'toggle', 'col' => 6, 'help' => 'Off (recommended for paid-ad pages) = noindex, follow.'],
                ]],
                ['key' => 'approvals', 'title' => 'Approvals & affiliations', 'description' => 'Shown as generic emblems (never official logos) on the homepage, Academics and campaign pages. List only approvals GIMT actually holds. Blank = the “Affiliation / approvals” text from General settings.', 'fields' => [
                    ['key' => 'site_show_approvals', 'label' => 'Show approvals & affiliations on the website', 'type' => 'toggle', 'default' => '0', 'col' => 12, 'help' => 'Off (owner request 2026-11-11) = no approvals, affiliations or “Recognitions” section anywhere on the website, and the chatbots do not mention them. The list below is kept for later.'],
                    ['key' => 'approvals_list', 'label' => 'Approvals', 'type' => 'textarea', 'format' => 'approvals', 'rules' => 'max:5000', 'col' => 12,
                        'placeholder' => 'AICTE | Approved by AICTE | Technical & management programs approved by AICTE | seal',
                        'help' => 'One approval per line: Short label | Full title | Description (optional) | Emblem (optional: seal, laurel, shield, pillars, globe, book or medal).'],
                ]],
                ['key' => 'hostel_page', 'title' => 'Hostel page', 'description' => 'The page /hostel. While the hostel is planned, the page calls it “Proposed” and only collects interest; nothing can be booked. Fill in the details below only when they are final: blank fields are not shown.', 'fields' => [
                    ['key' => 'hostel_page_status', 'label' => 'Status', 'type' => 'select', 'options' => ['planned' => 'Planned (shown as “Proposed”)', 'open' => 'Open (shows the hostels from the Hostel module)', 'hidden' => 'Hidden (page and menu link off)'], 'rules' => 'required|in:planned,open,hidden', 'default' => 'planned', 'col' => 6],
                    ['key' => 'hostel_page_register', 'label' => 'Accept interest registrations', 'type' => 'toggle', 'default' => '1', 'col' => 6, 'help' => 'Registrations arrive in Hostel › Interest Register.'],
                    ['key' => 'hostel_page_update', 'label' => 'Latest update', 'type' => 'textarea', 'rules' => 'max:600', 'col' => 12, 'help' => 'A short news line at the top of the page.'],
                    ['key' => 'hostel_page_location', 'label' => 'Location', 'rules' => 'max:190', 'col' => 6],
                    ['key' => 'hostel_page_opening', 'label' => 'Opening', 'rules' => 'max:120', 'col' => 6, 'placeholder' => 'e.g. July 2027'],
                    ['key' => 'hostel_page_fees', 'label' => 'Fees', 'rules' => 'max:300', 'col' => 12],
                    ['key' => 'hostel_page_facilities', 'label' => 'Facilities', 'type' => 'textarea', 'rules' => 'max:1500', 'col' => 12, 'help' => 'One facility per line. List only what the hostel will really have.'],
                ]],
                ['key' => 'verified_figures', 'title' => 'Verified figures', 'description' => 'Numbers the website may only show when GIMT has entered them from its own records. Leave a field blank to hide that figure (the About and Academics pages then show the years since establishment instead).', 'fields' => [
                    ['key' => 'student_satisfaction', 'label' => 'Student satisfaction', 'type' => 'number', 'rules' => 'numeric|min:1|max:100', 'col' => 6, 'suffix' => '%', 'help' => 'From the latest annual student feedback survey. Shown on the homepage, About and Academics pages.'],
                ]],
                ['key' => 'visitor_counter', 'title' => 'Visitor counter', 'description' => 'The “Unique Visitors / Total Visits” counter in the website footer. Visitors are counted anonymously (cookies listed in the Cookie Policy); bots are never counted. Changes show within a minute.', 'fields' => [
                    ['key' => 'visitor_counter_enabled', 'label' => 'Count visits and show the counter', 'type' => 'toggle', 'col' => 6, 'help' => 'Off = no visits are recorded and the counter is hidden.'],
                    ['key' => 'visitor_counter_exclude_admins', 'label' => 'Do not count signed-in users', 'type' => 'toggle', 'col' => 6, 'help' => 'Ignore page views from anyone signed in to SmartCampus (e.g. staff checking the website).'],
                    ['key' => 'visitor_counter_base_unique', 'label' => 'Carry-over unique visitors', 'type' => 'number', 'rules' => 'required|integer|min:0|max:1000000000', 'col' => 6, 'help' => 'Added to the count, e.g. totals from a previous website. 0 for a new website.'],
                    ['key' => 'visitor_counter_base_visits', 'label' => 'Carry-over total visits', 'type' => 'number', 'rules' => 'required|integer|min:0|max:1000000000', 'col' => 6, 'help' => 'Added to the count. 0 for a new website.'],
                ]],
                ['key' => 'maintenance', 'title' => 'Maintenance mode', 'description' => 'Temporarily show a maintenance page to website visitors. The admin panel stays available.', 'fields' => [
                    ['key' => 'maintenance_mode', 'label' => 'Enable maintenance mode', 'type' => 'toggle', 'col' => 12, 'danger' => true],
                ]],
            ],
        ],
        'academic' => [
            'title' => 'Academic', 'icon' => 'graduation-cap', 'description' => 'Semester system, grading, passing criteria, attendance rules and ID formats.',
            'sections' => [
                ['key' => 'structure', 'title' => 'Structure & grading', 'description' => 'How terms are organised and results are computed.', 'fields' => [
                    ['key' => 'semester_system', 'label' => 'Term system', 'type' => 'select', 'options' => ['semester' => 'Semester (2 per year)', 'trimester' => 'Trimester (3 per year)', 'annual' => 'Annual'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'grading_system', 'label' => 'Grading system', 'type' => 'select', 'options' => ['cgpa_10' => '10-point CGPA (CBCS)', 'cgpa_4' => '4-point GPA', 'percentage' => 'Percentage & division'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'passing_percentage', 'label' => 'Passing percentage', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:100', 'col' => 6, 'suffix' => '%'],
                    ['key' => 'max_sgpa', 'label' => 'Maximum SGPA / CGPA', 'type' => 'number', 'rules' => 'required|numeric|min:1|max:100', 'col' => 6],
                ]],
                ['key' => 'attendance', 'title' => 'Attendance rules', 'description' => 'Eligibility and low-attendance alerts.', 'fields' => [
                    ['key' => 'min_attendance_percent', 'label' => 'Minimum attendance for exams', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:100', 'col' => 6, 'suffix' => '%'],
                    ['key' => 'attendance_alert_threshold', 'label' => 'Low attendance alert below', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:100', 'col' => 6, 'suffix' => '%'],
                    ['key' => 'late_counts_as_present', 'label' => 'Count "late" as present', 'type' => 'toggle', 'col' => 12],
                    ['key' => 'attendance_edit_days', 'label' => 'Faculty may mark / correct attendance up to', 'type' => 'number', 'rules' => 'required|integer|min:0|max:60', 'col' => 6, 'suffix' => 'days',
                        'help' => 'Faculty Portal: registers older than this are locked (0 = today only). Administrators can still edit them.'],
                    ['key' => 'attendance_late_after', 'label' => 'Staff marked late after', 'rules' => ['required', 'regex:/^([01][0-9]|2[0-3]):[0-5][0-9]$/'], 'col' => 3, 'placeholder' => '09:15', 'help' => '24-hour time, HH:MM.'],
                    ['key' => 'attendance_late_grace_minutes', 'label' => 'Grace period', 'type' => 'number', 'rules' => 'required|integer|min:0|max:120', 'col' => 3, 'suffix' => 'min'],
                ]],
                ['key' => 'working_days', 'title' => 'Working days & timetable', 'description' => 'Weekly offs, the last teaching day of the week and the teaching-load limit.', 'fields' => [
                    ['key' => 'attendance_weekly_off', 'label' => 'Weekly off for attendance registers', 'type' => 'checkboxes', 'col' => 12,
                        'options' => ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '7' => 'Sunday'],
                        'help' => 'No class registers are expected on these days. None selected = Sunday.'],
                    ['key' => 'hr_weekly_off', 'label' => 'Weekly off for staff leave & working-day counts', 'type' => 'checkboxes', 'col' => 12,
                        'options' => ['1' => 'Monday', '2' => 'Tuesday', '3' => 'Wednesday', '4' => 'Thursday', '5' => 'Friday', '6' => 'Saturday', '0' => 'Sunday'],
                        'help' => 'Leave applications do not count these days.'],
                    ['key' => 'timetable_last_day', 'label' => 'Timetable runs until', 'type' => 'select', 'options' => ['6' => 'Saturday (Mon–Sat)', '7' => 'Sunday (Mon–Sun)'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'max_teaching_hours', 'label' => 'Maximum teaching load per faculty (periods a week)', 'type' => 'number', 'rules' => 'required|integer|min:1|max:60', 'col' => 6],
                ]],
                ['key' => 'examinations', 'title' => 'Examinations', 'description' => 'Exam eligibility rules and the signatory printed on admit cards and marksheets.', 'fields' => [
                    ['key' => 'exam_block_fee_dues', 'label' => 'Block admit cards for overdue fees', 'type' => 'toggle', 'col' => 6],
                    ['key' => 'exam_fee_grace_days', 'label' => 'Fee dues grace period', 'type' => 'number', 'rules' => 'required|integer|min:0|max:365', 'col' => 3, 'suffix' => 'days'],
                    ['key' => 'exam_max_backlogs', 'label' => 'Maximum backlogs allowed', 'type' => 'number', 'rules' => 'required|integer|min:0|max:50', 'col' => 3],
                    ['key' => 'exam_controller_name', 'label' => 'Controller of Examinations (name)', 'rules' => 'max:120', 'col' => 6, 'help' => 'Printed under the signature line. Leave blank to print the designation only.'],
                    ['key' => 'exam_controller_designation', 'label' => 'Designation', 'rules' => 'required|max:120', 'col' => 6, 'placeholder' => 'Controller of Examinations'],
                ]],
                ['key' => 'ids', 'title' => 'ID & number formats', 'description' => 'Placeholders: {program}, {year}, {n:3} (running number with 3 digits).', 'fields' => [
                    ['key' => 'student_id_prefix', 'label' => 'Student ID prefix', 'rules' => 'required|alpha_dash|max:12', 'col' => 6],
                    ['key' => 'roll_no_format', 'label' => 'Roll number format', 'rules' => 'required|max:60', 'col' => 6],
                ]],
            ],
        ],
        'email' => [
            'title' => 'Email & SMS', 'icon' => 'mail', 'description' => 'Outgoing mail server, sender identity and SMS / WhatsApp gateways.',
            'sections' => [
                ['key' => 'mail', 'title' => 'Mail delivery (SMTP)', 'description' => 'Used for password resets, receipts, notices and newsletters.', 'test' => 'email', 'fields' => [
                    ['key' => 'mail_driver', 'label' => 'Mail driver', 'type' => 'select', 'options' => ['smtp' => 'SMTP server', 'mail' => 'PHP mail()', 'log' => 'Log only (no delivery)'], 'rules' => 'required', 'col' => 4],
                    ['key' => 'smtp_host', 'label' => 'SMTP host', 'rules' => 'max:190', 'col' => 5, 'placeholder' => 'smtp.gmail.com'],
                    ['key' => 'smtp_port', 'label' => 'Port', 'type' => 'number', 'rules' => 'integer|min:1|max:65535', 'col' => 3],
                    ['key' => 'smtp_encryption', 'label' => 'Encryption', 'type' => 'select', 'options' => ['tls' => 'STARTTLS (587)', 'ssl' => 'SSL/TLS (465)', 'none' => 'None'], 'rules' => 'required', 'col' => 4],
                    ['key' => 'smtp_username', 'label' => 'SMTP username', 'rules' => 'max:190', 'col' => 4],
                    ['key' => 'smtp_password', 'label' => 'SMTP password', 'type' => 'password', 'secret' => true, 'rules' => 'max:255', 'col' => 4],
                    ['key' => 'mail_from_email', 'label' => 'From email', 'type' => 'email', 'rules' => 'required|email', 'col' => 6],
                    ['key' => 'mail_from_name', 'label' => 'From name', 'rules' => 'required|max:120', 'col' => 6],
                ]],
                ['key' => 'signature', 'title' => 'Email signature', 'description' => 'Added under the message of every e-mail the website and the admin panel send (receipts, enquiries, newsletters, notices): logo, name, contact details, an optional button and round social icons (from Settings › Social and the WhatsApp number). Send a test e-mail above to see it.', 'fields' => [
                    ['key' => 'email_signature_enabled', 'label' => 'Add the signature to e-mails', 'type' => 'toggle', 'default' => '1', 'col' => 4],
                    ['key' => 'email_signature_logo', 'label' => 'Show the logo', 'type' => 'toggle', 'default' => '1', 'col' => 4],
                    ['key' => 'email_signature_social', 'label' => 'Show social icons', 'type' => 'toggle', 'default' => '1', 'col' => 4],
                    ['key' => 'email_signature_name', 'label' => 'Name', 'rules' => 'max:120', 'col' => 6, 'placeholder' => 'Admissions Office', 'help' => 'First line, in bold. Blank = “Admissions Office”.'],
                    ['key' => 'email_signature_role', 'label' => 'Second line', 'rules' => 'max:160', 'col' => 6, 'placeholder' => 'Global Institute of Management & Technology', 'help' => 'Blank = the institute name.'],
                    ['key' => 'email_signature_text', 'label' => 'Short message', 'type' => 'textarea', 'rules' => 'max:300', 'col' => 12, 'placeholder' => 'Admissions open for 2026-27 — our counsellors are available Mon–Sat, 10 AM – 6 PM.'],
                    ['key' => 'email_signature_phone', 'label' => 'Phone', 'rules' => 'max:40', 'col' => 4, 'help' => 'Blank = the phone in Settings › General.'],
                    ['key' => 'email_signature_email', 'label' => 'E-mail', 'type' => 'email', 'rules' => 'email|max:190', 'col' => 4, 'help' => 'Blank = the admissions e-mail.'],
                    ['key' => 'email_signature_address', 'label' => 'Show the address', 'type' => 'toggle', 'default' => '0', 'col' => 4, 'help' => 'The footer under the signature already shows it.'],
                    ['key' => 'email_signature_cta_text', 'label' => 'Button text (optional)', 'rules' => 'max:40', 'col' => 6, 'placeholder' => 'Apply for 2026-27'],
                    ['key' => 'email_signature_cta_url', 'label' => 'Button link', 'rules' => 'max:255', 'col' => 6, 'placeholder' => '/apply', 'help' => 'A page of the website (/apply) or a full https:// link. The button shows when both are filled.'],
                ]],
                ['key' => 'sms', 'title' => 'SMS gateway', 'description' => 'HTTP gateway. URL placeholders: {phone}, {message}, {sender}. API key is sent as a Bearer token.', 'test' => 'sms', 'fields' => [
                    ['key' => 'sms_enabled', 'label' => 'Enable SMS', 'type' => 'toggle', 'col' => 12],
                    ['key' => 'sms_api_url', 'label' => 'API URL', 'type' => 'url', 'rules' => 'url|max:500', 'col' => 8],
                    ['key' => 'sms_method', 'label' => 'HTTP method', 'type' => 'select', 'options' => ['POST' => 'POST', 'GET' => 'GET'], 'rules' => 'required', 'col' => 4],
                    ['key' => 'sms_api_key', 'label' => 'API key', 'type' => 'password', 'secret' => true, 'rules' => 'max:255', 'col' => 6],
                    ['key' => 'sms_sender_id', 'label' => 'Sender ID', 'rules' => 'max:20', 'col' => 6],
                ]],
                ['key' => 'whatsapp', 'title' => 'WhatsApp gateway', 'description' => 'WhatsApp Business API provider (integration-ready).', 'test' => 'whatsapp', 'fields' => [
                    ['key' => 'whatsapp_enabled', 'label' => 'Enable WhatsApp', 'type' => 'toggle', 'col' => 12],
                    ['key' => 'whatsapp_api_url', 'label' => 'API URL', 'type' => 'url', 'rules' => 'url|max:500', 'col' => 8],
                    ['key' => 'whatsapp_method', 'label' => 'HTTP method', 'type' => 'select', 'options' => ['POST' => 'POST', 'GET' => 'GET'], 'rules' => 'required', 'col' => 4],
                    ['key' => 'whatsapp_api_key', 'label' => 'API key / token', 'type' => 'password', 'secret' => true, 'rules' => 'max:255', 'col' => 6],
                    ['key' => 'whatsapp_sender_id', 'label' => 'Sender number / ID', 'rules' => 'max:30', 'col' => 6],
                ]],
            ],
        ],
        'payment' => [
            'title' => 'Payment', 'icon' => 'credit-card', 'description' => 'Online payment gateway, taxes, receipt and invoice numbering.',
            'sections' => [
                ['key' => 'gateway', 'title' => 'Payment gateway', 'description' => 'Keys are stored server-side and never shown again after saving. Cashfree: Key ID = App ID, Key secret = Secret Key, tick "Online gateway" below, and add the webhook URL ' . absolute_url('api/payments/cashfree/webhook') . ' in the Cashfree dashboard (Developers › Webhooks, payment link events). Students then see "Pay online" on the Student Portal fees page.', 'fields' => [
                    ['key' => 'payment_gateway', 'label' => 'Gateway', 'type' => 'select', 'options' => ['cashfree' => 'Cashfree', 'razorpay' => 'Razorpay', 'payu' => 'PayU', 'ccavenue' => 'CCAvenue', 'stripe' => 'Stripe', 'none' => 'Offline only'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'gateway_mode', 'label' => 'Mode', 'type' => 'select', 'options' => ['test' => 'Test / sandbox', 'live' => 'Live'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'gateway_key_id', 'label' => 'Key ID / App ID', 'rules' => 'max:190', 'col' => 6],
                    ['key' => 'gateway_key_secret', 'label' => 'Key secret / Secret key', 'type' => 'password', 'secret' => true, 'rules' => 'max:255', 'col' => 6],
                    ['key' => 'enabled_payment_modes', 'label' => 'Accepted payment modes', 'type' => 'checkboxes', 'col' => 12, 'rules' => 'required',
                        'options' => ['cash' => 'Cash', 'bank_transfer' => 'Bank transfer / NEFT', 'cheque' => 'Cheque', 'dd' => 'Demand draft', 'upi' => 'UPI', 'card' => 'Card (POS)', 'online' => 'Online gateway']],
                ]],
                ['key' => 'tax', 'title' => 'Tax & late fee', 'description' => 'Applied when invoices are generated.', 'fields' => [
                    ['key' => 'tax_percent', 'label' => 'Tax (GST) on fees', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:50', 'col' => 4, 'suffix' => '%'],
                    ['key' => 'gstin', 'label' => 'GSTIN', 'rules' => ['regex:/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][0-9A-Z]Z[0-9A-Z]$/'], 'col' => 4, 'placeholder' => '09ABCDE1234F1Z5'],
                    ['key' => 'late_fee_per_day', 'label' => 'Late fee per day', 'type' => 'number', 'rules' => 'required|numeric|min:0|max:100000', 'col' => 4, 'prefix' => '₹'],
                ]],
                ['key' => 'numbering', 'title' => 'Receipts & invoices', 'description' => 'Placeholders: {session}, {Y}, {n:6}.', 'fields' => [
                    ['key' => 'receipt_prefix', 'label' => 'Receipt number format', 'rules' => 'required|max:60', 'col' => 6],
                    ['key' => 'invoice_prefix', 'label' => 'Invoice number format', 'rules' => 'required|max:60', 'col' => 6],
                    ['key' => 'receipt_footer_note', 'label' => 'Receipt footer note', 'type' => 'textarea', 'rules' => 'max:300', 'col' => 12],
                ]],
                ['key' => 'bank', 'title' => 'Bank & UPI details', 'description' => 'For direct fee payments. Shown to students on the Student Portal fees page and printed on fee invoices for direct transfers. Leave blank to hide.', 'fields' => [
                    ['key' => 'bank_account_name', 'label' => 'Account name', 'rules' => 'max:150', 'col' => 6, 'placeholder' => 'Global Institute of Management & Technology'],
                    ['key' => 'bank_name', 'label' => 'Bank name', 'rules' => 'max:120', 'col' => 6],
                    ['key' => 'bank_account_no', 'label' => 'Account number', 'rules' => ['regex:/^[0-9]{6,20}$/'], 'col' => 4, 'help' => 'Digits only.'],
                    ['key' => 'bank_ifsc', 'label' => 'IFSC', 'rules' => ['regex:/^[A-Z]{4}0[A-Z0-9]{6}$/'], 'case' => 'upper', 'col' => 4, 'placeholder' => 'SBIN0001234'],
                    ['key' => 'bank_branch', 'label' => 'Branch', 'rules' => 'max:150', 'col' => 4],
                    ['key' => 'upi_id', 'label' => 'UPI ID', 'rules' => ['regex:/^[A-Za-z0-9._\-]{2,256}@[A-Za-z]{2,64}$/'], 'col' => 4, 'placeholder' => 'gimtfees@sbi'],
                    ['key' => 'accounts_phone', 'label' => 'Accounts office phone', 'type' => 'tel', 'rules' => 'phone', 'col' => 4, 'help' => 'Blank = the general phone number.'],
                    ['key' => 'accounts_email', 'label' => 'Accounts office email', 'type' => 'email', 'rules' => 'email', 'col' => 4, 'help' => 'Blank = the general email.'],
                ]],
            ],
        ],
        'security' => [
            'title' => 'Security', 'icon' => 'shield-check', 'description' => 'Password policy, login protection, sessions and upload limits.',
            'sections' => [
                ['key' => 'password', 'title' => 'Password policy', 'description' => 'Enforced whenever a password is created or changed.', 'fields' => [
                    ['key' => 'password_min_length', 'label' => 'Minimum length', 'type' => 'number', 'rules' => 'required|integer|min:6|max:64', 'col' => 6, 'suffix' => 'chars'],
                    ['key' => 'password_expiry_days', 'label' => 'Password expiry', 'type' => 'number', 'rules' => 'required|integer|min:0|max:365', 'col' => 6, 'suffix' => 'days', 'help' => '0 = never expires.'],
                    ['key' => 'password_require_uppercase', 'label' => 'Require an uppercase letter', 'type' => 'toggle', 'col' => 4],
                    ['key' => 'password_require_number', 'label' => 'Require a number', 'type' => 'toggle', 'col' => 4],
                    ['key' => 'password_require_special', 'label' => 'Require a special character', 'type' => 'toggle', 'col' => 4],
                ]],
                ['key' => 'login', 'title' => 'Login protection', 'description' => 'Brute-force protection for accounts and IP addresses.', 'fields' => [
                    ['key' => 'max_login_attempts', 'label' => 'Failed attempts before lockout', 'type' => 'number', 'rules' => 'required|integer|min:1|max:20', 'col' => 4],
                    ['key' => 'lockout_minutes', 'label' => 'Lockout duration', 'type' => 'number', 'rules' => 'required|integer|min:1|max:1440', 'col' => 4, 'suffix' => 'min'],
                    ['key' => 'max_ip_attempts', 'label' => 'Max failed attempts per IP', 'type' => 'number', 'rules' => 'required|integer|min:3|max:500', 'col' => 4],
                    ['key' => 'two_factor_enabled', 'label' => 'Require two-factor authentication for every staff account', 'type' => 'toggle', 'col' => 6,
                        'help' => 'Staff (admin panel and faculty portal) must sign in with a code from Google Authenticator or Microsoft Authenticator; accounts without it set it up at their next sign-in. Students are not affected. Turn it on for your own account first (My Profile › Security).'],
                    ['key' => 'trust_proxy_headers', 'label' => 'Trust X-Forwarded-For (behind a proxy / CDN)', 'type' => 'toggle', 'col' => 6, 'help' => 'Enable only when the site is behind exactly one trusted reverse proxy / CDN that appends the visitor address (the last X-Forwarded-For entry is used for login limits, lockouts and logs).'],
                ]],
                ['key' => 'admin_address', 'title' => 'Private admin address', 'description' => 'Hide the admin panel from people who do not know its address. When set, gimtedu.com/admin shows “page not found” in every browser that has not opened your private address once; after opening it, /admin works in that browser for about a year. Signed-in staff keep working and password-reset e-mails still work. Write the address down: without it, a new browser cannot reach the sign-in page.', 'fields' => [
                    ['key' => 'admin_secret_path', 'label' => 'Private address', 'rules' => ['max:40', 'regex:/^$|^[a-z0-9][a-z0-9-]{5,39}$/'], 'col' => 6, 'prefix' => '/', 'placeholder' => 'e.g. gimt-team-4821',
                        'help' => '6–40 small letters, numbers or hyphens; hard to guess. The admin panel then opens from https://gimtedu.com/<this address>. Blank = /admin works for everyone (as before).'],
                ]],
                ['key' => 'sessions', 'title' => 'Sessions', 'description' => 'Idle timeout and remember-me duration.', 'fields' => [
                    ['key' => 'session_timeout', 'label' => 'Idle session timeout', 'type' => 'number', 'rules' => 'required|integer|min:5|max:720', 'col' => 6, 'suffix' => 'min'],
                    ['key' => 'remember_me_days', 'label' => '"Remember me" duration', 'type' => 'number', 'rules' => 'required|integer|min:1|max:365', 'col' => 6, 'suffix' => 'days'],
                ]],
                ['key' => 'uploads', 'title' => 'File uploads', 'description' => 'Maximum sizes for uploaded files.', 'fields' => [
                    ['key' => 'max_upload_mb', 'label' => 'Max image / document size', 'type' => 'number', 'rules' => 'required|numeric|min:1|max:100', 'col' => 6, 'suffix' => 'MB'],
                    ['key' => 'max_video_upload_mb', 'label' => 'Max video size', 'type' => 'number', 'rules' => 'required|numeric|min:1|max:1024', 'col' => 6, 'suffix' => 'MB'],
                ]],
            ],
        ],
        'backup' => [
            'title' => 'Backup', 'icon' => 'database', 'description' => 'Automatic backup schedule and retention.',
            'sections' => [
                ['key' => 'schedule', 'title' => 'Backup schedule & retention', 'description' => 'Automatic backups run from the scheduled task shown on the Backup page.', 'type' => 'backup', 'fields' => [
                    ['key' => 'auto_backup', 'label' => 'Automatic database backup', 'type' => 'select', 'options' => ['off' => 'Off', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly'], 'rules' => 'required', 'col' => 6],
                    ['key' => 'backup_retention', 'label' => 'Keep backups for', 'type' => 'number', 'rules' => 'required|integer|min:0|max:3650', 'col' => 6, 'suffix' => 'days', 'help' => '0 = keep forever. The 3 most recent backups are always kept.'],
                ]],
            ],
        ],
        'analytics' => [
            'title' => 'Analytics', 'icon' => 'chart-line', 'description' => 'Tracking and verification codes injected into the public website.',
            'sections' => [
                ['key' => 'tracking', 'title' => 'Tracking codes', 'description' => 'Leave blank to disable a service.', 'fields' => [
                    ['key' => 'google_analytics_id', 'label' => 'Google Analytics 4 measurement ID', 'rules' => ['regex:/^(G|UA)-[A-Z0-9\-]{4,20}$/'], 'col' => 6, 'placeholder' => 'G-XXXXXXXXXX'],
                    ['key' => 'gtm_id', 'label' => 'Google Tag Manager ID', 'rules' => ['regex:/^GTM-[A-Z0-9]{4,12}$/'], 'col' => 6, 'placeholder' => 'GTM-XXXXXXX'],
                    ['key' => 'search_console_verification', 'label' => 'Search Console verification code', 'rules' => ['regex:/^[A-Za-z0-9_\-]{10,100}$/'], 'col' => 6, 'help' => 'Content value of the google-site-verification meta tag.'],
                    ['key' => 'meta_pixel_id', 'label' => 'Meta (Facebook) Pixel ID', 'rules' => ['regex:/^[0-9]{6,20}$/'], 'col' => 6],
                ]],
                ['key' => 'custom_code', 'title' => 'Custom code', 'description' => 'Paste tags or scripts from a service you trust (chat widget, extra verification tag, ad conversion tag). They are added to every public website page exactly as pasted and run for every visitor — not in the admin panel, the portals or the admin preview. Only a Super Admin can change them.', 'fields' => [
                    ['key' => 'custom_head_code', 'label' => 'Code in the page header (<head>)', 'type' => 'textarea', 'rules' => 'max:20000', 'col' => 12, 'placeholder' => '<script src="https://example.com/widget.js" async></script>', 'help' => 'Goes just before </head>. Leave blank for none.'],
                    ['key' => 'custom_body_code', 'label' => 'Code at the end of the page (before </body>)', 'type' => 'textarea', 'rules' => 'max:20000', 'col' => 12, 'help' => 'For scripts that must load after the page (most chat widgets).'],
                ]],
            ],
        ],
        'social' => [
            'title' => 'Social', 'icon' => 'share-2', 'description' => 'Social profile links shown in the website header and footer.',
            'sections' => [
                ['key' => 'profiles', 'title' => 'Social profiles', 'description' => 'Full URLs including https://. Leave blank to hide an icon.', 'fields' => [
                    ['key' => 'facebook_url', 'label' => 'Facebook', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 6],
                    ['key' => 'instagram_url', 'label' => 'Instagram', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 6],
                    ['key' => 'linkedin_url', 'label' => 'LinkedIn', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 6],
                    ['key' => 'youtube_url', 'label' => 'YouTube', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 6],
                    ['key' => 'x_url', 'label' => 'X (Twitter)', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https?:\/\//'], 'col' => 6],
                ]],
                // Search-engine identity (schema.org sameAs of the institute, merged by seo_same_as()): only profiles
                // GIMT itself owns or that describe GIMT — not shown as icons on the website.
                ['key' => 'entity', 'title' => 'Search engine profiles', 'description' => 'Official listings that describe the institute. Search engines and AI assistants use them to recognise GIMT as one organisation (schema.org sameAs). Not shown as icons. https:// links only.', 'fields' => [
                    ['key' => 'gbp_url', 'label' => 'Google Business Profile', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https:\/\/[^\s\/]+\.[^\s\/]+\/\S+$/'], 'col' => 6, 'placeholder' => 'https://maps.app.goo.gl/…', 'help' => 'The profile\'s share link (Google Maps › your listing › Share).'],
                    ['key' => 'wikidata_url', 'label' => 'Wikidata item', 'type' => 'url', 'rules' => ['url', 'max:255', 'regex:/^https:\/\/(www\.)?wikidata\.org\/wiki\/Q[1-9][0-9]*$/'], 'col' => 6, 'placeholder' => 'https://www.wikidata.org/wiki/Q…', 'help' => 'Only if an item about GIMT exists.'],
                    ['key' => 'sameas_extra', 'label' => 'Other official profiles', 'type' => 'textarea', 'rules' => ['max:2000', 'regex:/^https:\/\/[^\s\/]+\.[^\s\/]+\/\S*(\s*\R\s*https:\/\/[^\s\/]+\.[^\s\/]+\/\S*)*$/'], 'col' => 12,
                     'placeholder' => "https://en.wikipedia.org/wiki/…\nhttps://www.example-directory.in/colleges/gimt", 'help' => 'One https:// link per line, e.g. Wikipedia or an education directory listing about GIMT.'],
                    ['key' => 'entity_disambiguation', 'label' => 'Same-name listings that are not GIMT', 'type' => 'textarea', 'rules' => ['max:500'], 'col' => 12,
                     'placeholder' => 'Listings for "Global Institute of Management & Technology" at other Noida addresses are not connected with this institute.',
                     'help' => 'Shown as a question on the FAQ page and in /llms.txt so search engines and AI assistants do not mix GIMT up with other institutes of the same name. Plain text, no links.'],
                ]],
            ],
        ],
    ];
}

/** Flat key => field definition (with 'group') for one group or every group. */
function settings_fields(?string $group = null): array
{
    $out = [];
    foreach (settings_schema() as $g => $def) {
        if ($group !== null && $g !== $group) {
            continue;
        }
        foreach ($def['sections'] as $section) {
            foreach ($section['fields'] as $f) {
                $out[$f['key']] = $f + ['group' => $g, 'type' => 'text', 'section' => $section['key']];
            }
        }
    }
    return $out;
}

/** Keys that look like secrets (never echoed back). */
function settings_is_secret_key(string $key): bool
{
    return (bool) preg_match('/(password|secret|api_key|token|private_key)/i', $key);
}

/**
 * Stored keys that are deliberately not shown or editable in Settings. Older releases seeded website brand colours and
 * fonts, but nothing reads them: the website design (Design v3 — navy + orange-red, Plus Jakarta Sans + Inter) is fixed
 * by the CSS tokens. The rows stay in the database untouched.
 */
function settings_hidden_keys(): array
{
    return ['primary_color', 'accent_color', 'secondary_color', 'heading_font', 'body_font'];
}

/**
 * Keys stored in a group that are not part of the schema (added by other modules). They are editable as
 * plain text fields in an "Additional settings" section. Internal keys (leading underscore) and
 * settings_hidden_keys() are hidden.
 */
function settings_extra_keys(string $group): array
{
    $known = array_merge(array_keys(settings_fields()), settings_hidden_keys());
    $rows = db_all('SELECT `key`, `value` FROM settings WHERE `group` = ? ORDER BY `key`', [$group]);
    $out = [];
    foreach ($rows as $r) {
        if (in_array($r['key'], $known, true) || str_starts_with($r['key'], '_')) {
            continue;
        }
        $out[$r['key']] = $r['value'];
    }
    return $out;
}

/**
 * Field definition for a setting another module stored in one of these groups (no schema entry). The control is
 * inferred from the key and current value: secrets are masked, 0/1 flags become toggles, JSON / long text a textarea.
 */
function settings_extra_field(string $key, $value): array
{
    $value = (string) ($value ?? '');
    $base = ['key' => $key, 'label' => label_from_key($key), 'secret' => false, 'col' => 6, 'rules' => 'max:2000'];
    if (settings_is_secret_key($key)) {
        return ['type' => 'password', 'secret' => true] + $base;
    }
    if (($value === '0' || $value === '1') && !preg_match('/(days|count|max|min|limit|percent|grace|attempts|backlogs|amount|_no$|number|year)/', $key)) {
        return ['type' => 'toggle', 'rules' => ''] + $base;
    }
    $trim = ltrim($value);
    if (mb_strlen($value) > 90 || (($trim[0] ?? '') === '[' || ($trim[0] ?? '') === '{')) {
        return ['type' => 'textarea', 'col' => 12, 'rules' => 'max:20000'] + $base;
    }
    return ['type' => 'text'] + $base;
}

/**
 * approvals_list is stored as JSON [{label, title, text, icon}] (read by site_approvals() in includes/config.php) and
 * edited as one line per approval: "Short label | Full title | Description | emblem".
 */
function settings_approvals_to_lines(string $json): string
{
    $list = json_decode($json, true);
    if (!is_array($list)) {
        return trim($json); // not JSON: show it as stored so nothing is lost
    }
    $lines = [];
    foreach ($list as $a) {
        if (!is_array($a)) {
            continue;
        }
        $parts = array_map(fn ($k) => trim(str_replace(["\r", "\n", '|'], ' ', (string) ($a[$k] ?? ''))), ['label', 'title', 'text', 'icon']);
        while ($parts && end($parts) === '') {
            array_pop($parts);
        }
        if ($parts) {
            $lines[] = implode(' | ', $parts);
        }
    }
    return implode("\n", $lines);
}

/**
 * Parse the approvals lines (or pasted JSON) back to the stored JSON. Returns [json, null] or [null, error message].
 * @return array{0: ?string, 1: ?string}
 */
function settings_approvals_from_lines(string $text): array
{
    $text = trim($text);
    if (str_starts_with($text, '[') && is_array(json_decode($text, true))) {
        $text = settings_approvals_to_lines($text);
    }
    $emblems = ['seal', 'laurel', 'shield', 'pillars', 'globe', 'book', 'medal'];
    $out = [];
    foreach (preg_split('/\R/u', $text) ?: [] as $i => $line) {
        if (trim($line) === '') {
            continue;
        }
        $n = $i + 1;
        $p = array_map('trim', explode('|', $line));
        if (count($p) > 4) {
            return [null, "Line $n has more than 4 parts. Use: Short label | Full title | Description | Emblem."];
        }
        [$label, $title, $desc, $icon] = array_pad($p, 4, '');
        if ($label === '' && $title === '') {
            return [null, "Line $n needs a short label or a full title."];
        }
        if (mb_strlen($label) > 40 || mb_strlen($title) > 120 || mb_strlen($desc) > 200) {
            return [null, "Line $n is too long (label up to 40, title up to 120, description up to 200 characters)."];
        }
        $icon = strtolower($icon);
        if ($icon !== '' && !in_array($icon, $emblems, true)) {
            return [null, "Line $n: the emblem must be one of " . implode(', ', $emblems) . '.'];
        }
        $row = ['label' => $label !== '' ? $label : $title, 'title' => $title !== '' ? $title : $label];
        if ($desc !== '') {
            $row['text'] = $desc;
        }
        if ($icon !== '') {
            $row['icon'] = $icon;
        }
        $out[] = $row;
    }
    if (count($out) > 12) {
        return [null, 'List at most 12 approvals.'];
    }
    return [$out ? json_encode($out, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) : '', null];
}

/** Full payload for the settings dashboard (values masked for secrets). */
function settings_payload(): array
{
    $all = settings_all(true);
    $groups = [];
    foreach (settings_schema() as $g => $def) {
        $values = [];
        $secrets = [];
        foreach ($def['sections'] as $si => $section) {
            foreach ($section['fields'] as $fi => $f) {
                $type = $f['type'] ?? 'text';
                // not stored yet: show the default the code already uses (saved once the group is saved)
                $v = $all[$f['key']] ?? (isset($f['default']) ? (string) $f['default'] : '');
                if (($f['format'] ?? '') === 'approvals') {
                    $v = settings_approvals_to_lines((string) $v);
                }
                if (!empty($f['secret'])) {
                    $secrets[$f['key']] = $v !== '' && $v !== null;
                    $v = '';
                }
                if (isset($f['options'])) {
                    $def['sections'][$si]['fields'][$fi]['options'] = array_map(fn ($k, $l) => ['value' => (string) $k, 'label' => $l], array_keys($f['options']), $f['options']);
                }
                if ($type === 'image') {
                    $def['sections'][$si]['fields'][$fi]['accept'] = '.png,.jpg,.jpeg,.webp';
                    $def['sections'][$si]['fields'][$fi]['max_size'] = upload_max_bytes('image');
                }
                unset($def['sections'][$si]['fields'][$fi]['rules']);
                $def['sections'][$si]['fields'][$fi]['required'] = str_contains(json_encode($f['rules'] ?? ''), 'required');
                $values[$f['key']] = (string) ($v ?? '');
            }
        }
        $extra = settings_extra_keys($g);
        if ($extra) {
            $fields = [];
            foreach ($extra as $k => $v) {
                $field = settings_extra_field($k, $v);
                $secret = $field['secret'];
                unset($field['rules']);
                $fields[] = $field + ['required' => false];
                if ($secret) {
                    $secrets[$k] = $v !== '' && $v !== null;
                    $v = '';
                }
                $values[$k] = (string) ($v ?? '');
            }
            $def['sections'][] = ['key' => 'extra', 'title' => 'Additional settings', 'description' => 'Settings added by other modules in this group.', 'fields' => $fields];
        }
        $groups[] = ['key' => $g, 'title' => $def['title'], 'icon' => $def['icon'], 'description' => $def['description'], 'sections' => $def['sections'], 'values' => $values, 'secrets' => $secrets];
    }
    return $groups;
}

/**
 * Validate and save a subset of a group's settings.
 * $input: key => value (only keys sent are saved). $files: $_FILES for image fields. "<key>__remove" clears an image,
 * "__clear" => [secret keys] clears stored secrets.
 * @return array saved keys
 * @throws CrudValidationException
 */
function settings_save_group(string $group, array $input, array $files = []): array
{
    $schema = settings_schema();
    if (!isset($schema[$group])) {
        throw new InvalidArgumentException('Unknown settings group.');
    }
    $fields = settings_fields($group);
    foreach (settings_extra_keys($group) as $k => $v) {
        $fields[$k] = settings_extra_field($k, $v) + ['group' => $group];
    }
    $errors = [];
    $save = [];
    $clear = array_filter((array) ($input['__clear'] ?? []), 'is_string');
    $oldFiles = [];
    foreach ($fields as $key => $f) {
        $type = $f['type'] ?? 'text';
        $label = $f['label'];
        if (!empty($f['readonly'])) {
            continue; // informational field (e.g. two-factor sign-in, coming soon): never saved from input
        }
        if ($type === 'image') {
            $file = $files[$key] ?? null;
            if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $res = upload_file($file, 'image', 'settings');
                if (!$res['ok']) {
                    $errors[$key] = $res['error'];
                    continue;
                }
                if ($key === 'favicon' && (($res['width'] ?? 0) < 16 || ($res['height'] ?? 0) < 16)) {
                    delete_upload($res['path']);
                    $errors[$key] = 'Favicon must be at least 16×16 pixels.';
                    continue;
                }
                $save[$key] = $res['path'];
                $oldFiles[] = setting($key);
            } elseif (!empty($input[$key . '__remove'])) {
                $save[$key] = '';
                $oldFiles[] = setting($key);
            }
            continue;
        }
        if (!empty($f['secret']) && in_array($key, $clear, true)) {
            $save[$key] = '';
            continue;
        }
        if (!array_key_exists($key, $input)) {
            continue;
        }
        $value = $input[$key];
        if ($type === 'checkboxes') {
            // keep "0" (Sunday in hr_weekly_off): drop empty items only
            $arr = is_array($value) ? $value : array_filter(explode(',', (string) $value), fn ($x) => trim((string) $x) !== '');
            $allowed = array_map('strval', array_keys($f['options'] ?? []));
            $arr = array_values(array_unique(array_map('strval', $arr)));
            if (array_diff($arr, $allowed)) {
                $errors[$key] = "Select valid $label.";
                continue;
            }
            if (!$arr && str_contains((string) json_encode($f['rules'] ?? ''), 'required')) {
                $errors[$key] = "Select at least one option for $label.";
                continue;
            }
            $save[$key] = implode(',', $arr);
            continue;
        }
        if ($type === 'toggle') {
            $save[$key] = in_array($value, [true, 1, '1', 'true', 'on', 'yes'], true) ? '1' : '0';
            continue;
        }
        if (is_array($value)) {
            $errors[$key] = "$label is invalid.";
            continue;
        }
        $value = trim((string) $value);
        if (!empty($f['secret'])) {
            if ($value === '') {
                continue; // blank secret = keep the stored value
            }
        }
        if (($type === 'color' || ($f['case'] ?? '') === 'upper') && $value !== '') {
            $value = strtoupper($value);
        }
        $rules = $f['rules'] ?? [];
        $rules = is_array($rules) ? $rules : array_filter(explode('|', (string) $rules));
        if (isset($f['options'])) {
            $rules[] = 'in:' . implode(',', array_map('strval', array_keys($f['options'])));
        }
        if ($rules) {
            $e = validate([$key => $value], [$key => $rules], [$key => $label]);
            if ($e) {
                $errors[$key] = $e[$key];
                continue;
            }
        }
        if (($f['format'] ?? '') === 'approvals') {
            [$json, $err] = settings_approvals_from_lines($value);
            if ($err !== null) {
                $errors[$key] = $err;
                continue;
            }
            $value = $json;
        }
        $save[$key] = $value;
    }
    // Cross-field rules
    if ($group === 'email' && ($save['mail_driver'] ?? null) === 'smtp' && ($save['smtp_host'] ?? setting('smtp_host', '')) === '') {
        $errors['smtp_host'] = 'SMTP host is required when the SMTP driver is selected.';
    }
    foreach (['sms', 'whatsapp'] as $ch) {
        if (($save[$ch . '_enabled'] ?? null) === '1' && ($save[$ch . '_api_url'] ?? setting($ch . '_api_url', '')) === '') {
            $errors[$ch . '_api_url'] = 'API URL is required when the gateway is enabled.';
        }
    }
    if ($group === 'security' && ($save['two_factor_enabled'] ?? null) === '1' && (string) setting('two_factor_enabled', '0') !== '1'
        && !(int) db_value('SELECT two_factor_enabled FROM users WHERE id = ?', [(int) user_id()])) {
        // never lock everybody out: whoever switches the policy on must already be able to sign in with a code
        $errors['two_factor_enabled'] = 'Set up two-factor authentication on your own account first (My Profile › Security).';
    }
    if (($save['hostel_page_status'] ?? null) === 'open' && (string) setting('hostel_page_status', 'planned') !== 'open'
        && !(int) db_value("SELECT COUNT(*) FROM hostels WHERE status = 'active' AND type <> 'staff'")) {
        $errors['hostel_page_status'] = 'Add an active hostel in the Hostel module first (Hostel › Hostels & Rooms).';
    }
    // private admin address: must not be a real page / route; whoever sets it keeps access from this browser
    if ($group === 'security' && array_key_exists('admin_secret_path', $save) && !isset($errors['admin_secret_path'])) {
        $gate = strtolower(trim((string) $save['admin_secret_path']));
        $save['admin_secret_path'] = $gate;
        if ($gate !== '' && $gate !== (string) setting('admin_secret_path', '')) {
            require_once APP_ROOT . '/app/services/cms.php';
            $reserved = ['admin', 'api', 'assets', 'portal', 'storage', 'page', 'login', 'apply', 'contact', 'programs', 'certifications', 'blog', 'events', 'notices', 'gallery', 'campus', 'about'];
            if (in_array($gate, $reserved, true) || cms_page_is_route($gate) || (int) db_value('SELECT COUNT(*) FROM pages WHERE slug = ?', [$gate]) > 0 || is_file(APP_ROOT . '/' . $gate . '.php')) {
                $errors['admin_secret_path'] = 'This address is already a page of the website. Choose another one.';
            } elseif (!is_super_admin()) {
                $errors['admin_secret_path'] = 'Only a Super Admin can change the private admin address.';
            } else {
                require_once APP_ROOT . '/app/services/admin_gate.php';
                admin_gate_remember($gate);
            }
        } elseif ($gate === '' && (string) setting('admin_secret_path', '') !== '' && !is_super_admin()) {
            $errors['admin_secret_path'] = 'Only a Super Admin can change the private admin address.';
        }
    }
    // custom website code runs for every visitor: only a Super Admin may change it
    foreach (['custom_head_code', 'custom_body_code'] as $ck) {
        if ($group === 'analytics' && array_key_exists($ck, $save) && (string) $save[$ck] !== (string) setting($ck, '') && !is_super_admin()) {
            $errors[$ck] = 'Only a Super Admin can change the custom website code.';
        }
    }
    if ($group === 'academic' && isset($save['attendance_alert_threshold'], $save['min_attendance_percent']) && (float) $save['attendance_alert_threshold'] < (float) $save['min_attendance_percent']) {
        $errors['attendance_alert_threshold'] = 'Alert threshold should not be lower than the minimum attendance.';
    }
    if ($errors) {
        foreach ($save as $k => $v) {
            if (($fields[$k]['type'] ?? '') === 'image' && $v) {
                delete_upload($v);
            }
        }
        throw new CrudValidationException($errors);
    }
    db_transaction(function () use ($save, $group) {
        foreach ($save as $k => $v) {
            save_setting($k, $v, $group);
        }
    });
    foreach ($oldFiles as $p) {
        if ($p && str_starts_with((string) $p, 'assets/uploads/')) {
            delete_upload($p);
        }
    }
    settings_all(true);
    if (array_filter(array_keys($save), fn ($k) => str_starts_with((string) $k, 'hostel_page_'))) {
        // the sitemap and llms.txt list /hostel only while the page is not hidden
        require_once __DIR__ . '/seo.php';
        seo_sitemap_cache_clear();
    }
    return array_keys($save);
}

/* ------------------------------------------------------------------
 * Activity & login statistics
 * ------------------------------------------------------------------ */

/** Human labels for module keys found in activity logs. */
function activity_module_labels(): array
{
    $labels = ['auth' => 'Authentication', 'system' => 'System', 'backup' => 'Backup & Restore', 'settings' => 'Settings'];
    foreach (permission_modules() as $k => $def) {
        $labels[$k] = preg_replace('/\s*\(.*\)$/', '', $def['label']);
    }
    return $labels;
}

/** Daily counts for the last $days days: ['labels' => [...], 'series' => [name => [...]]] */
function system_daily_series(string $table, array $statuses, int $days = 14, string $where = '1=1', array $args = []): array
{
    $from = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $rows = db_all("SELECT DATE(created_at) d, status, COUNT(*) c FROM `$table` WHERE created_at >= ? AND $where GROUP BY DATE(created_at), status", array_merge([$from], $args));
    $map = [];
    foreach ($rows as $r) {
        $map[$r['d']][$r['status']] = (int) $r['c'];
    }
    $labels = [];
    $series = [];
    foreach ($statuses as $name => $list) {
        $series[$name] = [];
    }
    for ($i = 0; $i < $days; $i++) {
        $d = date('Y-m-d', strtotime("$from +$i days"));
        $labels[] = date('d M', strtotime($d));
        foreach ($statuses as $name => $list) {
            $sum = 0;
            foreach ((array) $list as $s) {
                $sum += $map[$d][$s] ?? 0;
            }
            $series[$name][] = $sum;
        }
    }
    return ['labels' => $labels, 'series' => $series];
}

/* ------------------------------------------------------------------
 * Security checklist
 * ------------------------------------------------------------------ */

/** Does any active user (matching $sql filter) still use $password? Returns matching user names (max 50 checked). */
function system_users_with_password(string $password, string $extraWhere = '1=1'): array
{
    $users = db_all("SELECT u.id, u.name, u.password_hash FROM users u WHERE u.status = 'active' AND $extraWhere ORDER BY u.id LIMIT 50");
    // bcrypt checks are slow: cache results keyed by the hashes (any password change invalidates the entry).
    $cacheFile = STORAGE_PATH . '/cache/security-pw-' . substr(hash('sha256', $password . '|' . app_config('app')['key']), 0, 12) . '.json';
    $cache = is_file($cacheFile) ? (json_decode((string) @file_get_contents($cacheFile), true) ?: []) : [];
    $out = [];
    $fresh = [];
    foreach ($users as $u) {
        $sig = hash('sha256', $u['id'] . ':' . $u['password_hash']);
        $match = $cache[$sig] ?? password_verify($password, $u['password_hash']);
        $fresh[$sig] = $match;
        if ($match) {
            $out[] = $u['name'];
        }
    }
    if (array_diff_key($fresh, $cache)) {
        @file_put_contents($cacheFile, json_encode(array_slice($fresh + $cache, 0, 500, true)), LOCK_EX);
    }
    return $out;
}

/** Recursively look for executable scripts inside the public uploads directory (bounded scan). */
function system_find_upload_scripts(int $limit = 5000): array
{
    $found = [];
    if (!is_dir(UPLOAD_PATH)) {
        return $found;
    }
    $n = 0;
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(UPLOAD_PATH, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $file) {
        if (++$n > $limit) {
            break;
        }
        if ($file->isFile() && preg_match('/\.(php\d?|phtml|phar|pl|py|cgi|sh|asp|aspx|jsp)$/i', $file->getFilename())) {
            $found[] = str_replace('\\', '/', substr($file->getPathname(), strlen(APP_ROOT) + 1));
        }
    }
    return $found;
}

/**
 * Security checklist items: [key, title, status pass|warn|fail|info, detail, action{label,to}?]
 */
function security_checklist(): array
{
    $items = [];
    $add = function (string $key, string $title, string $status, string $detail, ?array $action = null) use (&$items) {
        $items[] = ['key' => $key, 'title' => $title, 'status' => $status, 'detail' => $detail, 'action' => $action];
    };

    $superIds = 'u.id IN (SELECT ur.user_id FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE r.is_super = 1)';
    $defaultAdmin = system_users_with_password('Admin@12345', $superIds);
    $add('default_admin_password', 'Default administrator password changed', $defaultAdmin ? 'fail' : 'pass',
        $defaultAdmin ? 'The installer default password is still in use for: ' . implode(', ', $defaultAdmin) . '. Change it immediately.' : 'No Super Admin account uses the installer default password.',
        $defaultAdmin ? ['label' => 'Manage users', 'to' => '/users'] : null);

    $demo = system_users_with_password('Demo@12345');
    $add('demo_passwords', 'Demo account passwords removed', $demo ? 'warn' : 'pass',
        $demo ? count($demo) . ' active account(s) still use the shared demo password (e.g. ' . implode(', ', array_slice($demo, 0, 3)) . '). Reset them or deactivate demo accounts before going live.' : 'No active account uses the demo password.',
        $demo ? ['label' => 'Review users', 'to' => '/users'] : null);

    $dev = is_dev();
    $add('debug_mode', 'Production mode (debug off)', $dev ? 'warn' : (ini_get('display_errors') && ini_get('display_errors') !== '0' && strtolower((string) ini_get('display_errors')) !== 'off' ? 'warn' : 'pass'),
        $dev ? 'Development mode is enabled: PHP errors are shown and outgoing email is only written to storage/logs/mail.log. Set app.env = "production" in config/local.php.' : 'Running in production mode with error display disabled.');

    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $force = !empty(app_config('app')['force_https']);
    $add('https', 'HTTPS enforced', $https && $force ? 'pass' : ($https ? 'warn' : ($dev ? 'warn' : 'fail')),
        $https ? ($force ? 'The site is served over HTTPS and HTTP requests are redirected.' : 'HTTPS is in use but not enforced. Set app.force_https = true in config/local.php.')
            : 'The admin panel is being accessed over plain HTTP. Install an SSL certificate and set app.force_https = true.');

    $key = (string) (app_config('app')['key'] ?? '');
    // the defaults of config/config.php and config/local.example.php are placeholders, never real keys
    $weakKey = $key === '' || in_array($key, ['change-this-key-on-install', 'generate-a-64-character-random-string'], true) || strlen($key) < 32;
    $add('app_key', 'Application secret key set', $weakKey ? 'fail' : 'pass',
        $weakKey ? 'config app.key is missing or still the placeholder. Generate a random 64-character key.' : 'A unique application key is configured (used for signed links and the backup task token).');

    // without a configured site URL, links in password-reset emails / QR codes come from the request's Host header,
    // which a visitor controls ("reset link poisoning" on a server that answers for any host name)
    $siteUrl = trim((string) (app_config('app')['url'] ?? ''));
    $add('site_url', 'Site URL configured', $siteUrl !== '' ? 'pass' : ($dev ? 'warn' : 'fail'),
        $siteUrl !== '' ? 'Links in emails, QR codes, sitemaps and canonical tags use ' . $siteUrl . '.'
            : 'app.url is empty: links in password-reset emails and QR codes are built from the Host header of each request. Set app.url (or GIMT_URL) to the live address, e.g. https://www.gimt.ac.in.');

    $uploadHt = @file_get_contents(UPLOAD_PATH . '/.htaccess') ?: '';
    $scripts = system_find_upload_scripts();
    $blocked = str_contains($uploadHt, 'engine off') || str_contains($uploadHt, 'RemoveHandler') || str_contains($uploadHt, 'Require all denied');
    $add('upload_scripts', 'Script execution blocked in uploads', $scripts ? 'fail' : ($blocked ? 'pass' : 'warn'),
        $scripts ? 'Executable files found in assets/uploads: ' . implode(', ', array_slice($scripts, 0, 3)) . '. Remove them and review recent uploads.'
            : ($blocked ? 'assets/uploads/.htaccess disables PHP/CGI execution, uploads are re-encoded and stored with random names.' : 'assets/uploads/.htaccess is missing — add rules that disable script execution (nginx: deny *.php under /assets/uploads).'));

    $storageHt = @file_get_contents(STORAGE_PATH . '/.htaccess') ?: '';
    $storageOk = str_contains($storageHt, 'Require all denied') || str_contains($storageHt, 'Deny from all');
    $add('storage_protected', 'Private storage protected', $storageOk ? 'pass' : 'fail',
        $storageOk ? 'storage/ (backups, private documents, logs) denies all web access.' : 'storage/.htaccess is missing — backups and private files could be downloaded directly.');

    $installer = is_dir(APP_ROOT . '/install') && !is_file(APP_ROOT . '/install/.locked') && !is_file(STORAGE_PATH . '/installed.lock');
    $add('installer', 'Web installer removed or locked', $installer ? 'warn' : 'pass', $installer ? 'The /install directory is present. Delete it after installation.' : 'No web installer is exposed.');

    $min = (int) setting('password_min_length', 8);
    $complex = (int) (setting('password_require_uppercase', '1') === '1') + (int) (setting('password_require_number', '1') === '1') + (int) (setting('password_require_special', '1') === '1');
    $add('password_policy', 'Strong password policy', $min >= 8 && $complex >= 2 ? 'pass' : ($min >= 6 ? 'warn' : 'fail'),
        "Minimum $min characters with $complex of 3 complexity rules (uppercase, number, special).", $min >= 8 && $complex >= 2 ? null : ['label' => 'Edit policy', 'to' => '/settings?tab=security']);

    $attempts = (int) setting('max_login_attempts', 5);
    $add('lockout', 'Account lockout enabled', $attempts >= 1 && $attempts <= 10 ? 'pass' : 'warn',
        "Accounts lock for " . (int) setting('lockout_minutes', 15) . " minutes after $attempts failed attempts; IPs are throttled after " . (int) setting('max_ip_attempts', 20) . ' failures.');

    $timeout = (int) setting('session_timeout', 30);
    $add('session_timeout', 'Idle session timeout', $timeout <= 60 ? 'pass' : 'warn', "Idle admin sessions expire after $timeout minutes." . ($timeout > 60 ? ' 60 minutes or less is recommended.' : ''),
        $timeout <= 60 ? null : ['label' => 'Adjust', 'to' => '/settings?tab=security']);

    $last = db_row("SELECT created_at FROM backups WHERE status = 'completed' AND type = 'database' ORDER BY created_at DESC LIMIT 1");
    $age = $last ? (time() - strtotime($last['created_at'])) / 86400 : null;
    $add('backups', 'Recent database backup', $age === null ? 'fail' : ($age <= 7 ? 'pass' : ($age <= 30 ? 'warn' : 'fail')),
        $age === null ? 'No database backup has been taken yet.' : 'Last database backup: ' . format_datetime($last['created_at']) . ' (' . time_ago($last['created_at']) . ').',
        $age === null || $age > 7 ? ['label' => 'Back up now', 'to' => '/backup'] : null);

    $auto = setting('auto_backup', 'off');
    $add('auto_backup', 'Automatic backups scheduled', $auto !== 'off' ? 'pass' : 'warn', $auto !== 'off' ? 'Automatic ' . $auto . ' database backups are enabled.' : 'Automatic backups are off.', $auto !== 'off' ? null : ['label' => 'Configure', 'to' => '/backup']);

    $add('php_version', 'Supported PHP version', version_compare(PHP_VERSION, '8.1', '>=') ? 'pass' : 'warn', 'PHP ' . PHP_VERSION . (version_compare(PHP_VERSION, '8.1', '>=') ? ' is supported.' : ' is end-of-life — upgrade to 8.1 or newer.'));

    $tfUsers = (int) db_value("SELECT COUNT(*) FROM users WHERE status = 'active'");
    $tfOn = (int) db_value("SELECT COUNT(*) FROM users WHERE status = 'active' AND two_factor_enabled = 1");
    $tfReq = (string) setting('two_factor_enabled', '0') === '1';
    $add('two_factor', 'Two-factor authentication', $tfReq ? 'pass' : 'warn',
        $tfReq ? "Required for every staff account ($tfOn of $tfUsers active accounts have set it up)." : "Optional: $tfOn of $tfUsers active accounts use an authenticator app. Turn on \"Require two-factor authentication\" to make it mandatory.",
        ['label' => 'Security settings', 'to' => '/settings?tab=security']);

    $failed = (int) db_value("SELECT COUNT(*) FROM login_logs WHERE status = 'failed' AND created_at >= NOW() - INTERVAL 1 DAY");
    $add('failed_logins', 'No brute-force activity (24 h)', $failed > 50 ? 'warn' : 'pass', "$failed failed login attempt(s) in the last 24 hours.", $failed > 50 ? ['label' => 'Review', 'to' => '/security?tab=logins'] : null);

    return $items;
}

/* ------------------------------------------------------------------
 * Print views (rendered by GET /api/users/{id}/print, /api/roles/{id}/print, /api/security/report)
 * ------------------------------------------------------------------ */

function system_print_styles(): string
{
    return '<style>
.sp-h1{font:800 20px/1.2 "Plus Jakarta Sans",Inter,sans-serif;color:#0B2A5B;margin:18px 0 2px}
.sp-sub{font-size:11px;color:#64748b;margin:0 0 14px}
.sp-h2{font:700 12px/1.3 "Plus Jakarta Sans",Inter,sans-serif;color:#0B2A5B;margin:18px 0 8px;padding-bottom:4px;border-bottom:1px solid #e2e8f0;text-transform:uppercase;letter-spacing:.04em}
.sp-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:8px 18px;font-size:11.5px;margin:0}
.sp-grid dt{color:#64748b;font-size:10px;text-transform:uppercase;letter-spacing:.05em}
.sp-grid dd{margin:1px 0 0;font-weight:600;color:#0f172a}
.sp-table{width:100%;border-collapse:collapse;font-size:10.5px}
.sp-table th{background:#0B2A5B;color:#fff;text-align:left;padding:5px 6px;font-weight:600}
.sp-table td{border:1px solid #e2e8f0;padding:4px 6px;vertical-align:top}
.sp-table tr:nth-child(even) td{background:#f8fafc}
.sp-c{text-align:center!important}
.sp-yes{color:#15803d;font-weight:700}
.sp-no{color:#cbd5e1}
.sp-na{color:#e2e8f0}
.sp-grp td{background:#eff4fb!important;font-weight:700;color:#0B2A5B;text-transform:uppercase;font-size:9.5px;letter-spacing:.05em}
.sp-pill{display:inline-block;padding:1px 8px;border-radius:999px;font-size:10px;font-weight:700}
.sp-pass{background:#dcfce7;color:#166534}.sp-warn{background:#fef3c7;color:#92400e}.sp-fail{background:#fee2e2;color:#991b1b}.sp-info{background:#e0e7ff;color:#3730a3}
.sp-kpis{display:grid;grid-template-columns:repeat(4,1fr);gap:10px;margin:6px 0}
.sp-kpi{border:1px solid #e2e8f0;border-radius:10px;padding:8px 10px}
.sp-kpi b{display:block;font:800 18px "Plus Jakarta Sans",sans-serif;color:#0B2A5B}
.sp-kpi span{font-size:10px;color:#64748b}
.sp-muted{font-size:11.5px;color:#64748b}
.sp-foot{margin-top:24px;font-size:10px;color:#94a3b8;display:flex;justify-content:space-between}
</style>';
}

function system_print_foot(): string
{
    $by = function_exists('current_user') ? (current_user()['name'] ?? '') : '';
    return '<div class="sp-foot"><span>Generated by ' . e($by) . ' on ' . e(format_datetime(date('Y-m-d H:i:s'))) . '</span><span>GIMT SmartCampus &middot; Confidential</span></div>';
}

/** Permission table rows for a set of granted keys (module => [action => true]). */
function system_print_permission_rows(array $granted, bool $all, bool $grouped): string
{
    $actions = array_keys(permission_action_meta());
    $html = '';
    foreach (permission_matrix_groups() as $g) {
        $rows = '';
        foreach ($g['modules'] as $m) {
            if (!$grouped && !$all && empty($granted[$m['key']])) {
                continue;
            }
            $manage = $all || !empty($granted[$m['key']]['manage']);
            $rows .= '<tr><td>' . e($m['label']) . '</td>';
            foreach ($actions as $a) {
                $applicable = in_array($a, $m['actions'], true);
                $has = $applicable && ($manage || !empty($granted[$m['key']][$a]));
                $rows .= '<td class="sp-c ' . ($has ? 'sp-yes' : ($applicable ? 'sp-no' : 'sp-na')) . '">' . ($has ? '&#10003;' : ($applicable ? '&middot;' : '&ndash;')) . '</td>';
            }
            $rows .= '</tr>';
        }
        if ($rows !== '' && $grouped) {
            $html .= '<tr class="sp-grp"><td colspan="' . (count($actions) + 1) . '">' . e($g['group']) . '</td></tr>';
        }
        $html .= $rows;
    }
    $head = '<table class="sp-table"><thead><tr><th style="width:28%">Module</th>';
    foreach ($actions as $a) {
        $head .= '<th class="sp-c">' . e(ucfirst($a)) . '</th>';
    }
    return $head . '</tr></thead><tbody>' . $html . '</tbody></table>';
}

/** Printable user access profile. */
function system_print_user_profile(array $u): void
{
    $roles = $u['role_list'] ?? [];
    $isSuper = (bool) ($u['is_super'] ?? false);
    $zone = zone_login((int) $u['id']);
    $granted = [];
    foreach ($roles as $r) {
        foreach (role_permission_keys((int) $r['id']) as $k) {
            [$m, $a] = explode('.', $k, 2);
            $granted[$m][$a] = true;
        }
    }
    if ($zone['level'] !== 'all') {
        $granted = zone_limit_permissions($granted); // what the login can really do
    }
    $logins = db_all('SELECT status, reason, ip_address, user_agent, created_at FROM login_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 12', [$u['id']]);
    print_layout_start('User access profile - ' . $u['name']);
    echo system_print_styles();
    echo '<h1 class="sp-h1">User access profile</h1><p class="sp-sub">' . e($u['name']) . ' &middot; ' . e($u['email']) . '</p><dl class="sp-grid">';
    $facts = [
        'Full name' => $u['name'], 'Username' => $u['username'], 'Email' => $u['email'], 'Phone' => $u['phone'] ?: '-', 'Designation' => $u['designation'] ?: '-',
        'Department' => $u['department_name'] ?: '-', 'Status' => ucfirst((string) $u['status']) . (!empty($u['is_locked']) ? ' (locked)' : ''),
        'Roles' => implode(', ', array_column($roles, 'name')) ?: '-', 'Works for' => system_zone_text($zone['level'], $zone['zones']), 'Last sign-in' => $u['last_login_at'] ? format_datetime($u['last_login_at']) . ' from ' . $u['last_login_ip'] : 'Never',
        'Password changed' => $u['password_changed_at'] ? format_datetime($u['password_changed_at']) : '-', 'Must change password' => !empty($u['must_change_password']) ? 'Yes' : 'No',
        'Account created' => format_datetime($u['created_at']),
    ];
    foreach ($facts as $label => $value) {
        echo '<div><dt>' . e($label) . '</dt><dd>' . e((string) $value) . '</dd></div>';
    }
    echo '</dl><h2 class="sp-h2">Effective permissions</h2>';
    if ($isSuper) {
        echo '<p class="sp-muted">Super Admin: unrestricted access to every module and action.</p>';
    } elseif (!$granted) {
        echo '<p class="sp-muted">This user has no permissions.</p>';
    } else {
        echo system_print_permission_rows($granted, false, false);
    }
    echo '<h2 class="sp-h2">Recent sign-in activity</h2><table class="sp-table"><thead><tr><th>Date &amp; time</th><th>Result</th><th>Details</th><th>IP address</th><th>Browser</th></tr></thead><tbody>';
    foreach ($logins as $l) {
        echo '<tr><td>' . e(format_datetime($l['created_at'])) . '</td><td>' . e(ucfirst($l['status'])) . '</td><td>' . e($l['reason'] ?? '') . '</td><td>' . e($l['ip_address']) . '</td><td>' . e(browser_label($l['user_agent'])) . '</td></tr>';
    }
    if (!$logins) {
        echo '<tr><td colspan="5" class="sp-c sp-muted">No sign-in activity recorded.</td></tr>';
    }
    echo '</tbody></table>' . system_print_foot();
    print_layout_end();
}

/** Printable permission matrix of one role. */
function system_print_role_matrix(array $role): void
{
    $granted = [];
    foreach (role_permission_keys((int) $role['id']) as $k) {
        [$m, $a] = explode('.', $k, 2);
        $granted[$m][$a] = true;
    }
    $super = (bool) $role['is_super'];
    $limit = !$super && !empty($role['zone_level']) ? ' &middot; Zone limit: ' . e(ZONE_LEVELS[$role['zone_level']] ?? $role['zone_level']) : '';
    $count = array_sum(array_map('count', $granted));
    print_layout_start('Role permissions - ' . $role['name'], true, 'landscape');
    echo system_print_styles();
    echo '<h1 class="sp-h1">Role permissions: ' . e($role['name']) . '</h1><p class="sp-sub">' . e((string) ($role['description'] ?? '')) . ' &middot; ' . (int) $role['users_count'] . ' user(s) &middot; '
        . ($super ? 'All permissions (Super Admin)' : $count . ' permission(s)') . $limit . '</p>';
    if ($limit !== '') {
        echo '<p class="sp-muted">' . e(SYSTEM_ZONE_ROLE_NOTE) . '</p>';
    }
    echo system_print_permission_rows($granted, $super, true);
    echo '<p class="sp-muted" style="margin-top:8px;font-size:10px">&#10003; granted &middot; dot = not granted &middot; dash = not applicable to the module. Manage implies every action of the module.</p>';
    echo system_print_foot();
    print_layout_end();
}

/** Printable security audit report. */
function system_print_security_report(): void
{
    $items = security_checklist();
    $k = db_row("SELECT COALESCE(SUM(status = 'success'), 0) ok, COALESCE(SUM(status IN ('failed','locked','blocked')), 0) bad
                 FROM login_logs WHERE created_at >= NOW() - INTERVAL 30 DAY");
    $locked = db_all('SELECT name, email, locked_until FROM users WHERE locked_until > NOW() ORDER BY locked_until DESC');
    $blocked = db_all('SELECT ip_address, reason, expires_at FROM blocked_ips WHERE expires_at IS NULL OR expires_at > NOW() ORDER BY created_at DESC LIMIT 20');
    $failed = db_all("SELECT created_at, identifier, ip_address, reason, status FROM login_logs WHERE status IN ('failed','locked','blocked') ORDER BY created_at DESC, id DESC LIMIT 15");
    $pass = count(array_filter($items, fn ($i) => $i['status'] === 'pass'));
    print_layout_start('Security audit report');
    echo system_print_styles();
    echo '<h1 class="sp-h1">Security audit report</h1><p class="sp-sub">Checklist, sign-in activity (last 30 days), locked accounts and blocked IP addresses.</p>';
    echo '<div class="sp-kpis"><div class="sp-kpi"><b>' . $pass . '/' . count($items) . '</b><span>Checks passed</span></div><div class="sp-kpi"><b>' . number_format((int) $k['ok']) . '</b><span>Successful sign-ins (30 days)</span></div>'
        . '<div class="sp-kpi"><b>' . number_format((int) $k['bad']) . '</b><span>Failed / blocked attempts (30 days)</span></div><div class="sp-kpi"><b>' . count($blocked) . '</b><span>Blocked IP addresses</span></div></div>';
    echo '<h2 class="sp-h2">Security checklist</h2><table class="sp-table"><thead><tr><th style="width:26%">Check</th><th style="width:9%">Result</th><th>Details</th></tr></thead><tbody>';
    foreach ($items as $i) {
        echo '<tr><td>' . e($i['title']) . '</td><td><span class="sp-pill sp-' . e($i['status']) . '">' . e(strtoupper($i['status'])) . '</span></td><td>' . e($i['detail']) . '</td></tr>';
    }
    echo '</tbody></table><h2 class="sp-h2">Locked accounts</h2>';
    if ($locked) {
        echo '<table class="sp-table"><thead><tr><th>User</th><th>Email</th><th>Locked until</th></tr></thead><tbody>';
        foreach ($locked as $l) {
            echo '<tr><td>' . e($l['name']) . '</td><td>' . e($l['email']) . '</td><td>' . e(format_datetime($l['locked_until'])) . '</td></tr>';
        }
        echo '</tbody></table>';
    } else {
        echo '<p class="sp-muted">No accounts are currently locked.</p>';
    }
    echo '<h2 class="sp-h2">Blocked IP addresses</h2><table class="sp-table"><thead><tr><th>IP address</th><th>Reason</th><th>Expires</th></tr></thead><tbody>';
    foreach ($blocked as $b) {
        echo '<tr><td>' . e($b['ip_address']) . '</td><td>' . e($b['reason'] ?? '') . '</td><td>' . e($b['expires_at'] ? format_datetime($b['expires_at']) : 'Never') . '</td></tr>';
    }
    if (!$blocked) {
        echo '<tr><td colspan="3" class="sp-c sp-muted">No blocked IP addresses.</td></tr>';
    }
    echo '</tbody></table><h2 class="sp-h2">Recent failed sign-in attempts</h2><table class="sp-table"><thead><tr><th>Date &amp; time</th><th>Login used</th><th>IP address</th><th>Result</th><th>Details</th></tr></thead><tbody>';
    foreach ($failed as $f) {
        echo '<tr><td>' . e(format_datetime($f['created_at'])) . '</td><td>' . e($f['identifier']) . '</td><td>' . e($f['ip_address']) . '</td><td>' . e(ucfirst($f['status'])) . '</td><td>' . e($f['reason'] ?? '') . '</td></tr>';
    }
    if (!$failed) {
        echo '<tr><td colspan="5" class="sp-c sp-muted">No failed attempts recorded.</td></tr>';
    }
    echo '</tbody></table>' . system_print_foot();
    print_layout_end();
}
