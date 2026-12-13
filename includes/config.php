<?php
/**
 * Public website configuration/bootstrap + helpers. Every public page starts with:
 *
 *   require __DIR__ . '/includes/config.php';
 *   site_header(['title' => 'About GIMT', 'description' => '...', 'active' => 'about', 'seo' => ['route', '/about']]);
 *   ... page content ...
 *   site_footer();
 *
 * Data comes from the CMS tables (menus, homepage_sections, banners, pages, seo_settings ...) and settings.
 * Interactivity: React + TypeScript islands and vanilla TS enhancements built from frontend/site (see island(),
 * site_assets_head()/site_assets_footer() below, includes/components.php and docs/WEBSITE.md).
 */
require_once __DIR__ . '/../app/init.php';
/* Public pages only take scalar query parameters and cookies: an array (?category[]=x, ?q[a][b]=x, cookie gimt_theme[]=x)
 * is dropped before any page code runs, so no page can raise "Array to string conversion" warnings or a TypeError (500)
 * from crafted URLs (security audit 2026-10-17). API requests that load this file (e.g. marksheets) are left untouched. */
if (!defined('API_REQUEST')) {
    foreach ($_GET as $k => $v) {
        if (is_array($v)) {
            unset($_GET[$k], $_REQUEST[$k]);
        }
    }
    foreach ($_COOKIE as $k => $v) {
        if (is_array($v)) {
            unset($_COOKIE[$k], $_REQUEST[$k]);
        }
    }
}
require_once __DIR__ . '/errors.php';   // branded 500 page + logging for public pages (production)
require_once __DIR__ . '/../app/auth.php';     // starts the session (CSRF for public forms); no login required
require_once __DIR__ . '/components.php';      // reusable website render helpers (program_card, feature_tile, cta_band …)

/* ------------------------------------------------------------------ Maintenance mode */
if (setting('maintenance_mode', '0') === '1' && !is_logged_in() && basename($_SERVER['SCRIPT_NAME'] ?? '') !== 'verify-certificate.php') {
    http_response_code(503);
    header('Retry-After: 3600');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Maintenance</title>'
        . '<div style="font-family:system-ui;max-width:560px;margin:15vh auto;padding:24px;text-align:center;color:#0B2A5B">'
        . '<img src="' . e(logo_url()) . '" alt="GIMT" style="height:64px"><h1>We will be back shortly</h1><p style="color:#475569">Our website is undergoing scheduled maintenance. Please check back soon.</p></div>';
    exit;
}

/** URL for a public route: site_url('programs/mba') -> /programs/mba */
function site_url(string $path = ''): string
{
    return base_url(ltrim($path, '/'));
}

/** Resolve a CMS link (relative "/about", "about", absolute URL or "#anchor"). */
function cms_link(?string $url): string
{
    $url = trim((string) $url);
    if ($url === '') {
        return '#';
    }
    if (preg_match('#^(https?:|mailto:|tel:|\#)#i', $url)) {
        return $url;
    }
    // retired portal URLs (they 302 to the portal logins): link the target directly, whatever older CMS menus still hold
    $url = ['/student-portal' => '/portal/student/login', '/faculty-portal' => '/portal/faculty/login'][rtrim(strtolower($url), '/')] ?? $url;
    return site_url($url);
}

/**
 * Image URL with fallback to bundled campus imagery. Responsive copies of the same image: site_img_attrs($path, $sizes)
 * (srcset + sizes for the <img>) / site_image_variants($path).
 */
function site_image(?string $path, string $fallback = 'assets/images/site/campus-building.jpg'): string
{
    if ($path) {
        return str_starts_with($path, 'assets/') ? asset($path) : upload_url($path);
    }
    return asset($fallback);
}

/**
 * Relative path (assets/…) of a local jpg / png / webp image, from a stored path or from a URL made by site_image() /
 * asset() / upload_url() (HTML entities, the base path, the query string and this site's own origin are stripped).
 * Null for anything else (external URLs, data: URIs, SVG, GIF, the generated copies themselves).
 */
function site_image_rel_path(?string $src): ?string
{
    $src = trim(html_entity_decode((string) $src, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    if ($src === '' || str_starts_with($src, 'data:') || !function_exists('image_variant_source_ok')) {
        return null;
    }
    if (preg_match('#^(https?:)?//#i', $src)) {
        $origin = (string) preg_replace('#^(https?://[^/]+).*$#i', '$1', absolute_url(''));
        if (stripos($src, $origin . '/') !== 0) {
            return null;
        }
        $src = substr($src, strlen($origin));
    }
    $src = (string) preg_replace('/[?#].*$/', '', $src);
    $base = base_path();
    if ($base !== '' && str_starts_with($src, $base . '/')) {
        $src = substr($src, strlen($base));
    }
    $src = ltrim(rawurldecode($src), '/');
    return image_variant_source_ok($src) ? $src : null;
}

/**
 * The responsive WebP copies of a local image that exist on disk (made at upload time and by tools/img-variants.php —
 * app/upload.php image_variants_generate()), as a srcset: ['w' => original width, 'h' => height, 'srcset' =>
 * '…-480w.webp?v=… 480w, …-960w.webp?v=… 960w, … <original width>w']. The widest candidate is the full-size WebP copy,
 * else the original file. Null when the image has no (fresh) copies — callers then keep the plain src.
 */
function site_image_variants(?string $src): ?array
{
    static $cache = [];
    $rel = site_image_rel_path($src);
    if ($rel === null) {
        return null;
    }
    if (array_key_exists($rel, $cache)) {
        return $cache[$rel];
    }
    $abs = APP_ROOT . '/' . $rel;
    $info = is_file($abs) ? @getimagesize($abs) : false;
    if (!$info || $info[0] < 2) {
        return $cache[$rel] = null;
    }
    [$w, $h] = $info;
    $srcTime = (int) filemtime($abs);
    $enc = fn (string $p): string => base_url(implode('/', array_map('rawurlencode', explode('/', $p))));
    $set = [];
    foreach (array_merge(array_filter(image_variant_widths(), fn ($t) => $t < $w), [$w]) as $t) {
        $v = image_variant_path($rel, (int) $t);
        $va = APP_ROOT . '/' . $v;
        if (is_file($va) && ($mt = (int) filemtime($va)) >= $srcTime) {
            $set[(int) $t] = $enc($v) . '?v=' . $mt;
        }
    }
    if (!$set) {
        return $cache[$rel] = null;
    }
    $set[$w] ??= $enc($rel) . '?v=' . $srcTime;
    ksort($set);
    return $cache[$rel] = ['w' => (int) $w, 'h' => (int) $h, 'srcset' => implode(', ', array_map(fn ($u, $t) => $u . ' ' . $t . 'w', $set, array_keys($set)))];
}

/**
 * ' srcset="…" sizes="…"' for an <img> showing $src (stored path or site_image() URL) when responsive copies exist,
 * else ''. Keep the original as the img's src (fallback, image search). $sizes = the displayed width per breakpoint,
 * e.g. '(min-width: 1024px) 40vw, 100vw'; lazy images may start with 'auto, …'. The img needs width + height (or CSS
 * width / height) so the chosen candidate never changes its layout size.
 */
function site_img_attrs(?string $src, string $sizes = '100vw'): string
{
    $v = site_image_variants($src);
    return $v ? ' srcset="' . e($v['srcset']) . '" sizes="' . e($sizes) . '"' : '';
}

/**
 * Output filter of every public page (ob_start() in includes/header.php; it only runs on the complete page):
 *  1. hero / LCP images marked fetchpriority="high" that have width + height attributes but no srcset get the WebP
 *     copies as srcset (sizes from a data-sizes attribute, else 100vw — the upper bound, never too small), so templates
 *     that print a plain site_image() src still send phones a small WebP;
 *  2. every <link rel="preload" as="image"> gets the same imagesrcset / imagesizes as the <img> that shows that image —
 *     otherwise the browser preloads one file and the img downloads another.
 * Any failure returns the page unchanged.
 */
function site_perf_html(string $html, int $phase = 0): string
{
    if (!($phase & PHP_OUTPUT_HANDLER_START) || !($phase & PHP_OUTPUT_HANDLER_FINAL) || ($phase & PHP_OUTPUT_HANDLER_CLEAN)) {
        return $html; // flushed in pieces (or discarded): leave it alone
    }
    try {
        $headEnd = stripos($html, '</head>');
        if ($headEnd === false || !function_exists('image_variant_path')) {
            return $html;
        }
        $head = substr($html, 0, $headEnd);
        $body = substr($html, $headEnd);
        $body = preg_replace_callback('/<img\b[^>]*\bfetchpriority=(["\'])high\1[^>]*>/i', function (array $m): string {
            $tag = $m[0];
            if (preg_match('/\ssrcset=/i', $tag) || !preg_match('/\swidth=/i', $tag) || !preg_match('/\sheight=/i', $tag)
                || !preg_match('/\ssrc=(["\'])([^"\']+)\1/i', $tag, $s) || !($v = site_image_variants($s[2]))) {
                return $tag;
            }
            $sizes = preg_match('/\sdata-sizes=(["\'])([^"\']+)\1/i', $tag, $z) ? $z[2] : '100vw';
            return '<img srcset="' . e($v['srcset']) . '" sizes="' . $sizes . '"' . substr($tag, 4);
        }, $body) ?? $body;
        $head = preg_replace_callback('/<link\b[^>]*\brel=(["\'])preload\1[^>]*>/i', function (array $m) use ($body): string {
            $tag = $m[0];
            if (!preg_match('/\sas=(["\'])image\1/i', $tag) || preg_match('/\simagesrcset=/i', $tag) || !preg_match('/\shref=(["\'])([^"\']+)\1/i', $tag, $h)) {
                return $tag;
            }
            if (!preg_match('/<img\b[^>]*\ssrc=(["\'])' . preg_quote($h[2], '/') . '\1[^>]*>/i', $body, $img)
                || !preg_match('/\ssrcset=(["\'])([^"\']+)\1/i', $img[0], $ss)) {
                return $tag;
            }
            $sizes = preg_match('/\ssizes=(["\'])([^"\']+)\1/i', $img[0], $z) ? (string) preg_replace('/^\s*auto\s*,\s*/i', '', $z[2]) : '100vw';
            return rtrim(substr($tag, 0, -1), ' /') . ' imagesrcset="' . $ss[2] . '" imagesizes="' . ($sizes !== '' && strcasecmp($sizes, 'auto') !== 0 ? $sizes : '100vw') . '">';
        }, $head) ?? $head;
        return $head . $body;
    } catch (Throwable $e) {
        return $html;
    }
}

/* ------------------------------------------------------------------ CMS data */

/** Menu tree for a location (header, footer_quick, footer_academics, footer_support, legal, topbar). */
/** True for a link to the approvals / affiliations section (/about#approvals, /approvals…). */
function site_is_approvals_link(string $url): bool
{
    return (bool) preg_match('~(?:#|/)(?:approvals|affiliations|approvals-affiliations|approvals-and-affiliations)(?:$|[/?#])~i', $url);
}

/** True for a link to something switched off in Settings › Website: the approvals section, or the hidden hostel page. */
function site_is_hidden_link(string $url): bool
{
    return ((string) setting('site_show_approvals', '0') !== '1' && site_is_approvals_link($url))
        || ((string) setting('hostel_page_status', 'planned') === 'hidden' && (bool) preg_match('~^/?hostel/?(?:$|[?#])~i', $url));
}

/** "Hostel (Proposed)" in a menu loses its "(Proposed)" as soon as the hostel page is set to Open. */
function site_menu_label(array $it): array
{
    if ((string) setting('hostel_page_status', 'planned') === 'open' && preg_match('~^/?hostel/?(?:$|[?#])~i', (string) ($it['url'] ?? ''))) {
        $it['title'] = trim(str_ireplace('(Proposed)', '', (string) ($it['title'] ?? ''))) ?: 'Hostel';
    }
    return $it;
}

/** Built-in menu arrays (fallbacks): drop the links that are switched off (site_is_hidden_link()). */
function site_menu_visible(array $items): array
{
    $out = [];
    foreach ($items as $k => $it) {
        if (is_array($it) && site_is_hidden_link((string) ($it['url'] ?? ''))) {
            continue;
        }
        if (is_array($it) && !empty($it['children']) && is_array($it['children'])) {
            $it['children'] = site_menu_visible($it['children']);
        }
        $out[$k] = is_array($it) ? site_menu_label($it) : $it;
    }
    return array_is_list($items) ? array_values($out) : $out;
}

function site_menu(string $location): array
{
    static $cache = [];
    if (isset($cache[$location])) {
        return $cache[$location];
    }
    $items = [];
    try {
        $rows = db_all("SELECT mi.* FROM menu_items mi JOIN menus m ON m.id = mi.menu_id
                        WHERE m.location = ? AND m.status = 'active' AND mi.status = 'active' ORDER BY mi.sort_order, mi.id", [$location]);
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int) $r['parent_id']][] = $r;
        }
        // no menu link to what is switched off in Settings › Website (approvals section, hostel page)
        $build = function ($parentId) use (&$build, $byParent) {
            $out = [];
            foreach ($byParent[$parentId] ?? [] as $r) {
                if (site_is_hidden_link((string) ($r['url'] ?? ''))) {
                    continue;
                }
                $r['children'] = $build((int) $r['id']);
                $out[] = site_menu_label($r);
            }
            return $out;
        };
        $items = $build(0);
    } catch (Throwable $e) {
        $items = [];
    }
    return $cache[$location] = $items;
}

/** Enabled home page section by key (content JSON decoded) or null. */
function site_section(string $key): ?array
{
    static $all = null;
    if ($all === null) {
        $all = [];
        try {
            foreach (db_all('SELECT * FROM homepage_sections ORDER BY sort_order') as $r) {
                $r['content'] = $r['content'] ? (json_decode($r['content'], true) ?: []) : [];
                $all[$r['section_key']] = $r;
            }
        } catch (Throwable $e) {
        }
    }
    $s = $all[$key] ?? null;
    return $s && (int) $s['is_enabled'] === 1 ? $s : null;
}

function site_banners(string $placement = 'home_hero'): array
{
    try {
        $rows = db_all("SELECT * FROM banners WHERE placement = ? AND status = 'active' AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) ORDER BY sort_order, id", [$placement]);
    } catch (Throwable $e) {
        $rows = [];
    }
    // admin preview of one banner: it comes first in its own placement (site_banner_preview())
    $preview = function_exists('site_banner_preview') ? site_banner_preview() : null;
    if ($preview && ($preview['placement'] ?? '') === $placement) {
        $rows = array_merge([$preview], array_values(array_filter($rows, fn ($r) => (int) $r['id'] !== (int) $preview['id'])));
    }
    return $rows;
}

function site_announcements(string $type = 'ticker'): array
{
    try {
        return db_all("SELECT * FROM announcements WHERE type = ? AND status = 'active' AND (starts_at IS NULL OR starts_at <= NOW()) AND (ends_at IS NULL OR ends_at >= NOW()) ORDER BY sort_order, id DESC", [$type]);
    } catch (Throwable $e) {
        return [];
    }
}

/** SEO row for an entity (page/program/post/event/notice) or a route ("/contact"). */
function seo_lookup(?string $type, ?int $id, ?string $route): ?array
{
    try {
        if ($type && $type !== 'route' && $id) {
            return db_row('SELECT * FROM seo_settings WHERE entity_type = ? AND entity_id = ?', [$type, $id]);
        }
        if ($route) {
            return db_row("SELECT * FROM seo_settings WHERE entity_type = 'route' AND route = ?", [$route]);
        }
    } catch (Throwable $e) {
    }
    return null;
}

/**
 * Social profile links from settings (Settings › Social). Placeholders without a profile path such as
 * "https://facebook.com/" (the seeded defaults) are skipped: a link to a network's home page is a decorative control
 * pretending to work — the icons appear once GIMT enters its real profile URLs.
 */
function social_links(): array
{
    $map = ['facebook' => 'facebook_url', 'instagram' => 'instagram_url', 'linkedin' => 'linkedin_url', 'youtube' => 'youtube_url', 'x-twitter' => 'x_url'];
    $out = [];
    foreach ($map as $icon => $key) {
        $url = trim((string) setting($key, ''));
        $p = $url !== '' ? parse_url($url) : false;
        if (!$p || empty($p['host']) || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)
            || trim((string) ($p['path'] ?? ''), '/') === '' && trim((string) ($p['query'] ?? '')) === '') {
            continue;
        }
        $out[$icon] = $url;
    }
    return $out;
}

/**
 * SEO title that fits a search result: the first candidate whose "{title} | GIMT" (the suffix seo_page_meta() adds)
 * stays within $max characters, else the shortest candidate. Pages pass their richest wording first.
 */
function site_fit_title(array $candidates, int $max = 66): string
{
    $suffix = mb_strlen(' | ' . (string) setting('institute_short_name', 'GIMT'));
    $list = array_values(array_filter(array_map(fn ($c) => trim((string) $c), $candidates), fn ($c) => $c !== ''));
    foreach ($list as $c) {
        if (mb_strlen($c) + $suffix <= $max) {
            return $c;
        }
    }
    usort($list, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));
    return $list[0] ?? '';
}

/** Meta description of at most $max characters (search results show ~155–160), cut on a word boundary. */
function site_meta_description(string $text, int $max = 158): string
{
    $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags($text)));
    if (mb_strlen($t) <= $max) {
        return $t;
    }
    $cut = mb_substr($t, 0, $max - 1);
    $space = mb_strrpos($cut, ' ');
    if ($space !== false && $space > $max * 0.6) {
        $cut = mb_substr($cut, 0, $space);
    }
    return rtrim($cut, " ,;:.-–—(") . '…';
}

/* ------------------------------------------------------------------ Design v2 data helpers (DB first, graceful fallbacks) */

/**
 * Active website programs with their department (cached per request), ordered like the admin sort order.
 * Each row = programs.* + department_name, department_code, department_label (name without "Department of"),
 * dept_index (0-5, stable per department → pastel colour .dept-N).
 */
function site_programs(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }
    $rows = [];
    try {
        $rows = db_all("SELECT p.*, d.name AS department_name, d.code AS department_code FROM programs p LEFT JOIN departments d ON d.id = p.department_id
                        WHERE p.status = 'active' AND p.show_on_website = 1 ORDER BY p.sort_order, p.name");
    } catch (Throwable $e) {
        $rows = [];
    }
    $deptIds = array_values(array_unique(array_map(fn ($p) => (int) ($p['department_id'] ?? 0), $rows)));
    foreach ($rows as &$p) {
        $p['department_label'] = site_department_label((string) ($p['department_name'] ?? ''));
        $p['dept_index'] = max(0, (int) array_search((int) ($p['department_id'] ?? 0), $deptIds, true)) % 6;
    }
    unset($p);
    return $rows;
}

/** "Department of Management Studies" → "Management Studies"; "School of X" stays. */
function site_department_label(string $name): string
{
    return trim((string) preg_replace('/^Department of\s+/i', '', $name));
}

/** Departments that have website programs: [['id', 'name', 'label', 'index', 'count'], …] in program order. */
function site_program_departments(): array
{
    $out = [];
    foreach (site_programs() as $p) {
        $id = (int) ($p['department_id'] ?? 0);
        if (!$id) {
            continue;
        }
        $out[$id] ??= ['id' => $id, 'name' => (string) $p['department_name'], 'label' => $p['department_label'], 'index' => $p['dept_index'], 'count' => 0];
        $out[$id]['count']++;
    }
    return array_values($out);
}

/** Program levels present on the website (key => label) in a fixed order. */
function site_program_levels(): array
{
    $present = array_unique(array_map(fn ($p) => (string) ($p['level'] ?? ''), site_programs()));
    $map = ['UG' => 'Undergraduate', 'PG' => 'Postgraduate', 'PhD' => 'Doctoral', 'Diploma' => 'Diploma', 'Certificate' => 'Certificate'];
    return array_filter($map, fn ($k) => in_array($k, $present, true), ARRAY_FILTER_USE_KEY);
}

/**
 * Certificate course groups in display order (programs.category of level-Certificate programs, set by seed
 * 62_certificate_courses): key => label, icon, hue (.hue-* class key), blurb. Keys double as /certifications?group= values.
 */
function site_cert_groups(): array
{
    return [
        'management-business' => ['label' => 'Management & Business', 'icon' => 'briefcase-business', 'hue' => 'mgt', 'blurb' => 'Business, HR, marketing, office administration and entrepreneurship.'],
        'computer-technology' => ['label' => 'Computer & Technology', 'icon' => 'laptop', 'hue' => 'tech', 'blurb' => 'Computer basics, MS Office, Excel, digital marketing and IT skills.'],
        'skill-development' => ['label' => 'Skill Development', 'icon' => 'messages-square', 'hue' => 'com', 'blurb' => 'Communication, spoken English, soft skills, interviews and leadership.'],
        'emerging-skills' => ['label' => 'Emerging Skills', 'icon' => 'sparkles', 'hue' => 'ca', 'blurb' => 'Artificial intelligence, AI tools, generative AI and the digital workplace.'],
        'academic-career-preparation' => ['label' => 'Academic & Career Preparation', 'icon' => 'target', 'hue' => 'sci', 'blurb' => 'Competitive exams, career planning and employability skills.'],
    ];
}

/** Group key of a certificate program ('' for other levels or a category that is not a group). */
function site_cert_group_key(array $p): string
{
    if (($p['level'] ?? '') !== 'Certificate') {
        return '';
    }
    $key = slugify((string) ($p['category'] ?? ''));
    return isset(site_cert_groups()[$key]) ? $key : '';
}

/** Active website certificate courses (site_programs() order). */
function site_cert_programs(): array
{
    return array_values(array_filter(site_programs(), fn ($p) => $p['level'] === 'Certificate'));
}

/**
 * Program options for enquiry / application selects, grouped by level (and certificate group) so a long list stays
 * scannable: [['value' => id, 'label' => name, 'group' => 'Undergraduate Programs'], …] — `group` renders as <optgroup>.
 * $suffix appends the acronym ("Bachelor of Business Administration (BBA)").
 */
function site_program_select_options(?array $programs = null, bool $suffix = false): array
{
    $groups = site_cert_groups();
    $levelGroup = ['UG' => 'Undergraduate Programs', 'PG' => 'Postgraduate Programs', 'PhD' => 'Doctoral Programs', 'Diploma' => 'Diploma Programs'];
    $order = array_merge(array_values($levelGroup), array_map(fn ($g) => 'Certificate — ' . $g['label'], array_values($groups)), ['Certificate Courses', 'Other Programs']);
    $buckets = array_fill_keys($order, []);
    foreach ($programs ?? site_programs() as $p) {
        $level = (string) ($p['level'] ?? '');
        $group = $levelGroup[$level] ?? ($level === 'Certificate' ? (($g = site_cert_group_key($p)) !== '' ? 'Certificate — ' . $groups[$g]['label'] : 'Certificate Courses') : 'Other Programs');
        $label = (string) $p['name'] . ($suffix && program_title_suffix($p) !== '' ? ' (' . program_title_suffix($p) . ')' : '');
        $buckets[$group][] = ['value' => (string) $p['id'], 'label' => $label, 'group' => $group];
    }
    return array_merge(...array_values($buckets));
}

/** Specialisations (courses) per program id: [program_id => [course rows]] — empty when the table is unavailable. */
function site_program_courses(): array
{
    static $map = null;
    if ($map !== null) {
        return $map;
    }
    $map = [];
    try {
        foreach (db_all("SELECT id, program_id, name FROM courses WHERE status = 'active' ORDER BY program_id, name") as $c) {
            $map[(int) $c['program_id']][] = $c;
        }
    } catch (Throwable $e) {
    }
    return $map;
}

/** tel: href for a display phone number. */
function site_tel(string $phone): string
{
    return 'tel:' . preg_replace('/[^0-9+]/', '', $phone);
}

/** wa.me link for the configured WhatsApp number (setting whatsapp_number) or null. */
function site_whatsapp_url(string $text = 'Hello GIMT, I would like to know more about admissions.'): ?string
{
    $n = preg_replace('/\D/', '', (string) setting('whatsapp_number', ''));
    return $n !== '' ? 'https://wa.me/' . $n . '?text=' . rawurlencode($text) : null;
}

/**
 * Approvals / affiliations shown as generic emblems (no real logos). Source: setting `approvals_list` (JSON array of
 * {label, title, icon}) → else the `affiliation` setting split on "•", "|" or "," → else empty.
 * icon = emblem name (seal|laurel|shield|pillars|globe|book|medal) rendered by emblem().
 */
function site_approvals(): array
{
    static $list = null;
    if ($list !== null) {
        return $list;
    }
    $list = [];
    // master switch (Settings › Website › Approvals & affiliations): off = nothing anywhere on the website
    if ((string) setting('site_show_approvals', '0') !== '1') {
        return $list;
    }
    $json = json_decode((string) setting('approvals_list', ''), true);
    if (is_array($json)) {
        foreach ($json as $i => $a) {
            $title = trim((string) ($a['title'] ?? $a['label'] ?? ''));
            if ($title !== '') {
                $list[] = ['label' => trim((string) ($a['label'] ?? $title)), 'title' => $title, 'text' => trim((string) ($a['text'] ?? '')), 'icon' => (string) ($a['icon'] ?? ['seal', 'pillars', 'shield', 'laurel', 'globe', 'book'][$i % 6])];
            }
        }
    }
    if (!$list) {
        $parts = preg_split('/\s*[•|,·]\s*|\s+\?\s+/u', (string) setting('affiliation', '')) ?: [];
        foreach (array_values(array_filter(array_map('trim', $parts))) as $i => $title) {
            $list[] = ['label' => $title, 'title' => $title, 'text' => '', 'icon' => ['pillars', 'seal', 'shield', 'laurel', 'globe', 'book'][$i % 6]];
        }
    }
    return $list;
}

/**
 * Real application deadline: setting `admissions_deadline` (Y-m-d or Y-m-d H:i), else the admissions page's
 * `admission_last_date` (end of that day). Returns a timestamp or null when unset/invalid/past.
 */
function site_admissions_deadline(): ?int
{
    foreach (['admissions_deadline', 'admission_last_date'] as $key) {
        $v = trim((string) setting($key, ''));
        if ($v === '' || !($ts = strtotime($v))) {
            continue;
        }
        if (!preg_match('/\d{1,2}:\d{2}/', $v)) {
            $ts = strtotime(date('Y-m-d 23:59:59', $ts));
        }
        return $ts > time() ? $ts : null;
    }
    return null;
}

/**
 * Real seats-filled percentage for the current admission session: confirmed admissions (or converted to students) vs
 * the summed intake capacity of active website programs. null when it cannot be computed (no session/intake data),
 * or when setting landing_show_seats = 0.
 */
function site_seats_filled(): ?int
{
    static $pct = false;
    if ($pct !== false) {
        return $pct;
    }
    $pct = null;
    if (setting('landing_show_seats', '1') !== '1') {
        return $pct;
    }
    try {
        $session = db_row("SELECT id FROM academic_sessions WHERE admissions_open = 1 ORDER BY is_current DESC, start_date DESC LIMIT 1")
            ?: db_row('SELECT id FROM academic_sessions WHERE is_current = 1 LIMIT 1');
        $intake = (int) db_value("SELECT COALESCE(SUM(intake_capacity), 0) FROM programs WHERE status = 'active' AND show_on_website = 1");
        if ($session && $intake > 0) {
            $filled = (int) db_value("SELECT COUNT(*) FROM admissions WHERE academic_session_id = ? AND (stage = 'confirmed' OR student_id IS NOT NULL)", [(int) $session['id']]);
            $pct = (int) max(0, min(100, round($filled * 100 / $intake)));
        }
    } catch (Throwable $e) {
        $pct = null;
    }
    return $pct;
}

/** Highest active merit/sports/general scholarship percentage (for "Scholarships up to X%") or null. */
function site_max_scholarship(): ?int
{
    try {
        $v = db_value("SELECT MAX(value) FROM scholarships WHERE status = 'active' AND type = 'percentage' AND category IN ('merit','sports','scholarship')");
        return $v !== null && (float) $v > 0 ? (int) round((float) $v) : null;
    } catch (Throwable $e) {
        return null;
    }
}

/**
 * Announcement strip items (plain text + optional link): announcements of type "topbar" first, then the "ticker" news
 * items (both scroll in the one navy strip above the header; max 8), else setting announcement_strip_text ("A | B | C"),
 * else the admissions-open line.
 * @return array<int, array{text: string, url: ?string}>
 */
function site_announcement_items(?string $override = null): array
{
    $items = [];
    if ($override !== null && trim($override) !== '') {
        foreach (preg_split('/\s*\|\s*/', trim($override)) as $t) {
            if ($t !== '') {
                $items[] = ['text' => $t, 'url' => null];
            }
        }
        return $items;
    }
    foreach (array_merge(site_announcements('topbar'), site_announcements('ticker')) as $a) {
        if (trim((string) ($a['title'] ?? '')) === '') {
            continue;
        }
        $items[] = ['text' => (string) $a['title'], 'url' => !empty($a['link']) ? cms_link($a['link']) : null];
    }
    if (!$items) {
        foreach (preg_split('/\s*\|\s*/', (string) setting('announcement_strip_text', '')) as $t) {
            if (trim($t) !== '') {
                $items[] = ['text' => trim($t), 'url' => null];
            }
        }
    }
    if (!$items) {
        $items[] = ['text' => (string) setting('admissions_open_text', 'Admissions Open for 2026-27'), 'url' => site_url('admissions')];
    }
    return array_slice($items, 0, 8);
}

/* ------------------------------------------------------------------ Website bundle: React islands + TS enhancements */

/**
 * Parsed Vite manifest of the website bundle (assets/site/.vite/manifest.json, written by
 * `cd frontend && npm run build:site`), or null when it has not been built.
 */
function site_manifest(): ?array
{
    static $manifest = false;
    if ($manifest === false) {
        $file = APP_ROOT . '/assets/site/.vite/manifest.json';
        $manifest = is_file($file) ? (json_decode((string) file_get_contents($file), true) ?: null) : null;
    }
    return $manifest;
}

/**
 * Origin of the website Vite dev server (`npm run dev:site`) when config app.site_dev_server is set, the app runs
 * in dev mode and the server answers; otherwise null (pages then use the built manifest). Checked once per request.
 */
function site_dev_server(): ?string
{
    static $origin = false;
    if ($origin !== false) {
        return $origin;
    }
    $origin = null;
    $url = rtrim((string) (app_config('app')['site_dev_server'] ?? ''), '/');
    if ($url !== '' && is_dev()) {
        $p = parse_url($url);
        $fp = @fsockopen($p['host'] ?? '127.0.0.1', (int) ($p['port'] ?? 80), $errno, $errstr, 0.2);
        if ($fp) {
            fclose($fp);
            $origin = $url;
        }
    }
    return $origin;
}

/** Collect a manifest chunk's static imports (recursively) — used for modulepreload hints. */
function site_manifest_imports(array $manifest, string $key, array &$seen = []): array
{
    $files = [];
    foreach ($manifest[$key]['imports'] ?? [] as $imp) {
        if (isset($seen[$imp]) || !isset($manifest[$imp])) {
            continue;
        }
        $seen[$imp] = true;
        $files[] = $manifest[$imp]['file'];
        array_push($files, ...site_manifest_imports($manifest, $imp, $seen));
    }
    return $files;
}

/* ------------------------------------------------------------------ Content-Security-Policy (report-only) */

/**
 * Per-request CSP nonce. Every <script> the website itself prints carries it (nonce="…" via site_nonce_attr()), so the
 * strict "nonce + 'strict-dynamic'" policy below can be enforced one day without touching the templates; scripts
 * that those trusted scripts load (islands, analytics after consent, captcha widgets) are allowed by 'strict-dynamic'.
 */
function site_csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= base64_encode(random_bytes(18));
}

/** ' nonce="…"' for a <script> / <link rel="modulepreload"> tag the site prints itself (never for page content). */
function site_nonce_attr(): string
{
    return ' nonce="' . site_csp_nonce() . '"';
}

/**
 * Add the nonce to the <script> and <link rel="modulepreload"> tags of TRUSTED server-generated head markup (the SEO
 * platform's error reporter / Sentry loader / extra head tags). Never run it over CMS or visitor content: a nonce
 * given to injected markup would defeat the policy.
 */
function site_csp_tag(string $html): string
{
    if ($html === '' || stripos($html, '<') === false) {
        return $html;
    }
    return (string) preg_replace('/<(script|link(?=[^>]*\brel=["\']?modulepreload))\b(?![^>]*\bnonce=)/i', '<$1' . site_nonce_attr(), $html);
}

/**
 * Content-Security-Policy-Report-Only for public pages (security audit 2026-10-17). Report-only: browsers never block
 * anything, they only report violations (DevTools console, plus a report-uri when configured). On by default; switch
 * off with env GIMT_CSP_REPORT_ONLY=0 or config app.csp_report_only = false. Reports go to env GIMT_CSP_REPORT_URI /
 * config app.csp_report_uri when set. See docs/WEBSITE.md "Content-Security-Policy".
 */
function site_csp_enabled(): bool
{
    $env = getenv('GIMT_CSP_REPORT_ONLY');
    if ($env !== false && $env !== '') {
        return !in_array(strtolower(trim($env)), ['0', 'off', 'false', 'no'], true);
    }
    $cfg = app_config('app')['csp_report_only'] ?? true;
    return $cfg !== false && $cfg !== 0 && $cfg !== '0';
}

function site_csp_policy(): string
{
    $dev = site_dev_server();   // Vite dev server (HMR socket + modules) — development only
    $devSrc = $dev ? ' ' . $dev . ' ' . preg_replace('#^http#', 'ws', $dev) : '';
    $policy = [
        "default-src 'self'",
        // nonce + strict-dynamic (CSP3 browsers); https: and 'unsafe-inline' are only the fallback for CSP1/2 browsers
        // ('unsafe-hashes' + the hash of "window.print()": the three Print buttons' onclick, nothing else)
        "script-src 'nonce-" . site_csp_nonce() . "' 'strict-dynamic' 'unsafe-hashes' 'sha256-MguIPR6qNR8D3B+eAlK+bIRTZe8t3wkOY4B/56Me9FU=' https: 'unsafe-inline'",
        "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com" . ($dev ? ' ' . $dev : ''),
        "img-src 'self' data: blob: https:",
        "font-src 'self' data: https://fonts.gstatic.com",
        "connect-src 'self' https:" . $devSrc,
        "media-src 'self' blob: https:",
        "frame-src 'self' https:",
        "worker-src 'self' blob:",
        "manifest-src 'self'",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'self'",
    ];
    $uri = (string) (getenv('GIMT_CSP_REPORT_URI') ?: (app_config('app')['csp_report_uri'] ?? ''));
    if ($uri !== '' && preg_match('#^(https?://|/)[^\s;,]+$#', $uri)) {
        $policy[] = 'report-uri ' . $uri;
    }
    return implode('; ', $policy);
}

/** Send the report-only CSP header (site_header() calls it before any output). */
function site_csp_header(): void
{
    if (!headers_sent() && site_csp_enabled()) {
        header('Content-Security-Policy-Report-Only: ' . site_csp_policy());
    }
}

/**
 * Tags for <head>: an inline bootstrap script (adds the `js` class so scroll-reveal states apply before first
 * paint, decides whether the first-visit loader shows, and un-hides content if the bundle never boots) plus either
 * the Vite dev client (with the React refresh preamble) or modulepreload/CSS links from the production manifest.
 */
function site_assets_head(): string
{
    $out = '<script' . site_nonce_attr() . '>(function(d,w){var h=d.documentElement;h.classList.add("js");try{if(w.sessionStorage.getItem("gimt.visited")||w.matchMedia("(prefers-reduced-motion: reduce)").matches||navigator.webdriver){h.classList.add("loader-skip")}}catch(e){h.classList.add("loader-skip")}'
        . 'w.setTimeout(function(){if(!w.__gimtSite){h.classList.add("no-motion");h.classList.add("loader-skip")}},4000)})(document,window);</script>' . "\n";
    if ($dev = site_dev_server()) {
        return $out
            . '  <script type="module"' . site_nonce_attr() . '>import RefreshRuntime from "' . e($dev) . '/@react-refresh";RefreshRuntime.injectIntoGlobalHook(window);window.$RefreshReg$=()=>{};window.$RefreshSig$=()=>(t)=>t;window.__vite_plugin_react_preamble_installed__=true;</script>' . "\n"
            . '  <script type="module" src="' . e($dev) . '/@vite/client"' . site_nonce_attr() . '></script>' . "\n";
    }
    $m = site_manifest();
    $entry = $m['site/main.tsx'] ?? null;
    if (!$entry) {
        return $out;
    }
    $base = base_url('assets/site/');
    $out .= '  <link rel="modulepreload" href="' . e($base . $entry['file']) . '"' . site_nonce_attr() . '>' . "\n";
    foreach (site_manifest_imports($m, 'site/main.tsx') as $file) {
        $out .= '  <link rel="modulepreload" href="' . e($base . $file) . '"' . site_nonce_attr() . '>' . "\n";
    }
    foreach ($entry['css'] ?? [] as $css) {
        $out .= '  <link rel="stylesheet" href="' . e($base . $css) . '">' . "\n";
    }
    return $out;
}

/**
 * Scripts before </body>: modulepreload hints for the chunks of eager (above-the-fold) islands rendered on this page,
 * then the entry module. Falls back to the dependency-free assets/js/main.js when the bundle is not built.
 */
function site_assets_footer(): string
{
    if ($dev = site_dev_server()) {
        return '<script type="module" src="' . e($dev) . '/site/main.tsx"' . site_nonce_attr() . '></script>' . "\n";
    }
    $m = site_manifest();
    $entry = $m['site/main.tsx'] ?? null;
    if (!$entry) {
        return '<script src="' . e(asset('assets/js/main.js')) . '" defer' . site_nonce_attr() . '></script>' . "\n";
    }
    $base = base_url('assets/site/');
    $out = '';
    $eager = array_keys(array_filter($GLOBALS['__site_islands'] ?? []));
    if ($eager) {
        $seen = [];
        $files = [];
        foreach (array_merge(['site/runtime/mount.tsx'], array_map(fn ($n) => 'site/islands/' . $n . '.tsx', $eager)) as $key) {
            if (isset($m[$key]) && !isset($seen[$key])) {
                $seen[$key] = true;
                $files[] = $m[$key]['file'];
                array_push($files, ...site_manifest_imports($m, $key, $seen));
            }
        }
        foreach (array_unique($files) as $file) {
            if ($file !== $entry['file']) {
                $out .= '<link rel="modulepreload" href="' . e($base . $file) . '"' . site_nonce_attr() . '>' . "\n";
            }
        }
    }
    return $out . '<script type="module" src="' . e($base . $entry['file']) . '"' . site_nonce_attr() . '></script>' . "\n";
}

/**
 * Render a React island placeholder. The fallback HTML is what search engines, no-JS visitors and the first paint
 * see; the island component replaces it (same dimensions) once its chunk has loaded — immediately for eager islands,
 * otherwise when it comes within 200px of the viewport.
 *
 *   echo island('TestimonialSlider', ['items' => $items], $fallbackHtml);
 *   echo island('HeroSlider', $props, $fallback, ['eager' => true, 'class' => 'block']);
 *   echo island('TypingText', ['phrases' => [...]], 'Management', ['tag' => 'span']);
 *
 * @param string $name     Registered island name (frontend/site/islands/index.ts)
 * @param array  $props    JSON-serialisable props (strings are escaped by React on render)
 * @param string $fallback Server-rendered HTML (already escaped!). Children of `[data-slot="x"]` elements become
 *                         the island's `slots.x` (e.g. program cards for ProgramExplorer).
 * @param array  $attrs    tag (div|span|section…), eager (bool: mount immediately + preload chunks), class, id,
 *                         any other HTML attribute (true = boolean attribute, false/null = omitted)
 */
function island(string $name, array $props = [], string $fallback = '', array $attrs = []): string
{
    $tag = preg_match('/^[a-z][a-z0-9-]*$/', (string) ($attrs['tag'] ?? '')) ? $attrs['tag'] : 'div';
    $eager = !empty($attrs['eager']);
    unset($attrs['tag'], $attrs['eager']);
    $GLOBALS['__site_islands'][$name] = ($GLOBALS['__site_islands'][$name] ?? false) || $eager;
    $json = json_encode($props, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PARTIAL_OUTPUT_ON_ERROR);
    $html = '<' . $tag . ' data-island="' . e($name) . '"' . ($props ? ' data-props="' . e($json ?: '{}') . '"' : '') . ($eager ? ' data-eager' : '');
    foreach ($attrs as $k => $v) {
        if ($v === null || $v === false || !preg_match('/^[a-zA-Z_:][a-zA-Z0-9_:.-]*$/', (string) $k)) {
            continue;
        }
        $html .= $v === true ? ' ' . $k : ' ' . $k . '="' . e($v) . '"';
    }
    return $html . '>' . $fallback . '</' . $tag . '>';
}


/* ------------------------------------------------------------------ Layout */

/**
 * Output <head>, announcement strip and the floating header (Design v2).
 * $page keys: title, description, active (nav key or URL path), image (OG), seo => [type, id] or ['route', '/path'],
 *             canonical, robots, schema (array JSON-LD), body_class, transparent_header (bool),
 *             cursor (bool, custom cursor ring — default setting site_cursor = 1), motion (false = no entrance
 *             animations on this page), loader (false = never show the first-visit loading screen), preload (array of
 *             image URLs — or ['href' => url, 'media' => '(min-width: 1280px)'] — to <link rel=preload as=image>,
 *             e.g. the LCP hero image),
 *             header ('full' default | 'minimal' = logo · phone · Apply Now, for campaign landing pages),
 *             header_cta (['label', 'url'] overrides the Apply Now button), announce (bool — thin announcement
 *             marquee above the header; default setting show_topbar = 1 — or a "A | B | C" string of items),
 *             chat (bool — floating WhatsApp "Chat" tab + round call button; default on when whatsapp_number is set)
 */
/**
 * Admin "Real website" preview (?preview=admin — the page inside the Home Page Sections preview frame): no popups that
 * open by themselves, no cookie banner, no analytics / ad tags, never indexed. Everything else renders as for a visitor.
 */
function site_admin_preview(): bool
{
    return ($_GET['preview'] ?? '') === 'admin';
}

/**
 * Custom code from Settings › Analytics › Custom code ('head' = before </head>, 'body' = before </body>), printed as
 * pasted on every public page (a Super Admin sets it). Never in the admin preview frame (?preview=admin).
 */
function site_custom_code(string $where): string
{
    if (site_admin_preview()) {
        return '';
    }
    $code = trim((string) setting($where === 'head' ? 'custom_head_code' : 'custom_body_code', ''));
    return $code === '' ? '' : "\n<!-- custom code (Settings › Analytics) -->\n" . $code . "\n<!-- /custom code -->\n";
}

/**
 * Admin banner preview (?preview=admin&banner=<id>, Banners / Sliders › Preview): for a signed-in user who may view the
 * CMS, that banner shows in its placement ahead of the live ones, even when it is inactive, scheduled or expired.
 * Everyone else (and every other request) gets null, so unpublished banners never leak.
 */
function site_banner_preview(): ?array
{
    static $row = false;
    if ($row !== false) {
        return $row;
    }
    $row = null;
    $id = (int) ($_GET['banner'] ?? 0);
    if ($id < 1 || !site_admin_preview()) {
        return $row;
    }
    require_once APP_ROOT . '/app/auth.php';
    if (!is_logged_in() || !can('cms', 'view')) {
        return $row;
    }
    try {
        $row = db_row('SELECT * FROM banners WHERE id = ?', [$id]) ?: null;
    } catch (Throwable $e) {
        $row = null;
    }
    return $row;
}

function site_header(array $page = []): void
{
    $GLOBALS['__site_page'] = $page;
    site_csp_header();
    if (site_admin_preview() && !headers_sent()) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    include __DIR__ . '/header.php';
}

/**
 * Close <main>, render the CTA band + footer + floating helpers and the bundle scripts.
 * $opts: cta (bool, default true), cta_title, cta_text, cta_primary [label,url], cta_secondary [label,url,icon],
 *        cta_image, cta_highlight (word of cta_title to circle), cta_gold (phrase of cta_title with the yellow-gold
 *        marker instead — the default title marks "Brighter Future"), popup_auto (bool: auto-open the enquiry popup on
 *        this page; default only the homepage + setting enquiry_popup_auto), footer ('full' default | 'minimal' = copyright bar for
 *        campaign pages), directory (bool, default true — expandable "All Programs" directory in the footer card),
 *        mobile_cta (bool | ['call' => phone, 'apply' => ['label', 'url']] — sticky Call · Apply bar on phones;
 *        default setting site_mobile_cta = 1, off on /apply), chat ('tab' | 'button' | 'none' — floating WhatsApp
 *        widget; default setting site_chat_style), enquiry_tab (bool), chatbot (bool, default true — assistant widget)
 */
function site_footer(array $opts = []): void
{
    $GLOBALS['__site_footer'] = $opts;
    include __DIR__ . '/footer.php';
}

/**
 * Footer options for form pages (apply, contact, verify certificate): the form stays the only focus — no CTA band, no
 * program directory, no floating WhatsApp / enquiry tab / chatbot / mobile Call · Apply bar. $opts override.
 */
function site_form_page_footer(array $opts = []): array
{
    return $opts + ['cta' => false, 'directory' => false, 'chat' => 'none', 'enquiry_tab' => false, 'mobile_cta' => false, 'chatbot' => false];
}

/**
 * Compact text-only header for form pages: breadcrumb, title, one line of text and optional small facts
 * ([['icon', 'text'], …] as a quiet inline list) — no photo, chips, stickers or shapes.
 * $breadcrumbs: ['Label' => '/url', 'Current page'] like page_hero().
 */
function site_form_page_hero(string $title, string $text = '', array $breadcrumbs = [], array $facts = []): void
{
    $h = '<section class="form-hero"><div class="container-site form-hero-inner">';
    if ($breadcrumbs) {
        $h .= '<nav aria-label="Breadcrumb"><ol class="page-hero-crumbs"><li><a href="' . e(site_url('')) . '" class="underline-grow">Home</a></li>';
        foreach ($breadcrumbs as $label => $url) {
            $h .= '<li aria-hidden="true">' . icon('chevron-right', 'h-3.5 w-3.5 opacity-60') . '</li>'
                . (is_string($label) ? '<li><a class="underline-grow" href="' . e(cms_link($url)) . '">' . e($label) . '</a></li>' : '<li class="font-medium" aria-current="page">' . e($url) . '</li>');
        }
        $h .= '</ol></nav>';
    }
    $h .= '<h1 class="form-hero-title">' . e($title) . '</h1>' . ($text !== '' ? '<p class="form-hero-text">' . e($text) . '</p>' : '');
    if ($facts) {
        $h .= '<ul class="form-hero-facts">' . implode('', array_map(fn ($f) => '<li>' . icon($f[0], 'h-4 w-4') . e($f[1]) . '</li>', $facts)) . '</ul>';
    }
    echo $h . '</div></section>';
}

/**
 * Inner page hero with breadcrumbs (About, Programs, Contact … style). Design v3 variants:
 *   light (default, setting page_hero_variant): warm mesh + faint navy grid, bold Plus Jakarta headline revealed line by
 *         line (text mask) with a hand-drawn orange-red ellipse around one word, layered photo composition on the right
 *         (arch-cut main photo with a clip-path reveal, inset secondary photo, gradient ring, glass badge, morphing blob,
 *         floating geometric shapes);
 *   dark:  navy mesh band with a grid, same composition in white;
 *   photo: legacy full-bleed photo with a navy overlay (glass chips).
 *
 *   page_hero('Academic Programs', 'Future-Ready Programs for a Brighter Tomorrow', ['Programs'],
 *       'assets/images/site/students-laptop.jpg', 'Explore our wide range of …',
 *       [['icon' => 'briefcase-business', 'label' => 'Industry Relevant Curriculum'], …],
 *       ['script' => 'Learn Grow Innovate Succeed', 'actions' => button_link('Apply Now', '/apply', 'accent'),
 *        'highlight' => 'Programs']);
 *
 * $breadcrumbs: ['Label' => '/url', 'Current page'] (string keys = links, numeric = current page).
 * $features:    [['icon' => lucide name, 'label' => text], …] shown as pill chips.
 * $image:       '' = no photo (text only).
 * $opts (all optional): variant (light|dark|photo), highlight (word/phrase of $title to circle; default the last word
 *       of 3+ letters; false = none), parallax (bool, default true — photo drifts inside its frame, desktop only),
 *       pattern (bool, default true), glass (bool, photo variant chips), eyebrow (string), eyebrow_icon (lucide name),
 *       script (string — sticker tag on the photo, e.g. "Learn Grow Succeed"), actions (HTML buttons), size
 *       ('md'|'lg'), align ('left'|'center'), id (section id), image_alt (string), image2 (inset secondary photo path;
 *       default a different campus photo; false = none), badge (['icon', 'text'] glass badge on the photo; default the
 *       admissions_open_text setting; false = none), gold (phrase of $title to mark with the yellow-gold highlight
 *       instead of the scribble — never both on one heading).
 */
function page_hero(string $title, string $subtitle = '', array $breadcrumbs = [], string $image = 'assets/images/site/campus-building.jpg', string $text = '', array $features = [], array $opts = []): void
{
    $variant = $opts['variant'] ?? (string) setting('page_hero_variant', 'light');
    $variant = in_array($variant, ['light', 'dark', 'photo'], true) ? $variant : 'light';
    $center = ($opts['align'] ?? 'left') === 'center';
    $idAttr = !empty($opts['id']) ? ' id="' . e($opts['id']) . '"' : '';
    $highlight = array_key_exists('highlight', $opts) ? $opts['highlight'] : null;
    $gold = !empty($opts['gold']) ? (string) $opts['gold'] : '';
    $titleHtml = fn (string $tone): string => $gold !== '' ? gold_text($title, $gold) : scribble_text($title, $highlight, $tone);
    $crumbs = function () use ($breadcrumbs, $center): string {
        if (!$breadcrumbs) {
            return '';
        }
        $h = '<nav aria-label="Breadcrumb" class="animate-fade-down"><ol class="page-hero-crumbs' . ($center ? ' justify-center' : '') . '">';
        $h .= '<li><a href="' . e(site_url('')) . '" class="underline-grow">Home</a></li>';
        foreach ($breadcrumbs as $label => $url) {
            $h .= '<li aria-hidden="true">' . icon('chevron-right', 'h-3.5 w-3.5 opacity-60') . '</li>';
            $h .= is_string($label) ? '<li><a class="underline-grow" href="' . e(cms_link($url)) . '">' . e($label) . '</a></li>' : '<li class="font-medium" aria-current="page">' . e($url) . '</li>';
        }
        return $h . '</ol></nav>';
    };
    $eyebrow = !empty($opts['eyebrow'])
        ? '<p class="page-hero-eyebrow animate-fade-up"><span class="page-hero-eyebrow-icon">' . icon($opts['eyebrow_icon'] ?? 'sparkles', 'h-4 w-4') . '</span>' . e($opts['eyebrow']) . '</p>'
        : '';
    $chips = function (string $chipClass) use ($features, $center): string {
        if (!$features) {
            return '';
        }
        $h = '<ul class="mt-8 flex flex-wrap gap-2.5' . ($center ? ' justify-center' : '') . '">';
        foreach (array_values($features) as $i => $f) {
            $h .= '<li class="page-hero-chip ' . $chipClass . ' animate-fade-up" style="animation-delay:' . (350 + $i * 90) . 'ms"><span class="page-hero-chip-icon">' . icon($f['icon'] ?? 'check', 'h-4 w-4') . '</span>' . e($f['label'] ?? '') . '</li>';
        }
        return $h . '</ul>';
    };

    if ($variant === 'photo') {
        $img = site_image($image !== '' ? $image : 'assets/images/site/campus-building.jpg');
        $parallax = $opts['parallax'] ?? true;
        $pad = ($opts['size'] ?? 'md') === 'lg' ? 'py-20 sm:py-28 lg:py-32' : 'py-14 sm:py-20';
        echo '<section class="page-hero page-hero-photo"' . $idAttr . '>';
        echo '<div class="page-hero-media"><img src="' . e($img) . '"' . site_img_attrs($img, '100vw') . ' alt="' . e($opts['image_alt'] ?? '') . '" class="' . ($parallax ? 'parallax-media' : '') . '"'
            . ($parallax ? ' data-parallax="0.12"' : '') . ' fetchpriority="high" decoding="async"></div>';
        echo '<div class="absolute inset-0 -z-[1] bg-hero-overlay"></div>';
        if ($opts['pattern'] ?? true) {
            echo '<div class="pointer-events-none absolute inset-y-0 left-0 -z-[1] w-2/3 pattern-grid-light pattern-fade opacity-70" aria-hidden="true"></div>';
        }
        echo '<div class="container-site relative ' . $pad . ($center ? ' text-center' : '') . '">' . $crumbs() . $eyebrow;
        echo '<h1 class="page-hero-title max-w-3xl animate-fade-up' . ($center ? ' mx-auto' : '') . '">' . $titleHtml('light') . '</h1>';
        if ($subtitle !== '') {
            echo '<p class="page-hero-subtitle animate-fade-up delay-1">' . e($subtitle) . '</p>';
        }
        if ($text !== '') {
            echo '<p class="page-hero-text animate-fade-up delay-2' . ($center ? ' mx-auto' : '') . '">' . e($text) . '</p>';
        }
        if (!empty($opts['actions'])) {
            echo '<div class="mt-8 flex flex-wrap gap-3 animate-fade-up delay-3' . ($center ? ' justify-center' : '') . '">' . $opts['actions'] . '</div>';
        }
        echo $chips(($opts['glass'] ?? true) ? 'glass-light' : '') . '</div>';
        if (!empty($opts['script'])) {
            echo '<p class="page-hero-script float-slow" aria-hidden="true">' . implode('<br>', array_map('e', preg_split('/\s+/', trim($opts['script'])))) . '</p>';
        }
        echo '</section>';
        echo page_hero_promo($opts);
        return;
    }

    $dark = $variant === 'dark';
    $img = $image !== '' ? site_image($image) : null;
    $split = $img && !$center;
    $parallax = $opts['parallax'] ?? true;
    $pad = ($opts['size'] ?? 'md') === 'lg' ? 'py-12 sm:py-16 lg:py-24' : 'py-10 sm:py-12 lg:py-16';
    $backdrop = preg_match('/^(lavender|sky|aqua|sand|cream|blush|pistachio|sun)$/', (string) ($opts['backdrop'] ?? '')) ? $opts['backdrop'] : 'sky';
    $ink = $dark ? 'text-white/80' : 'text-brand-900';
    echo '<section class="page-hero page-hero-' . $variant . '"' . $idAttr . '>';
    if (!$dark && ($opts['pattern'] ?? true)) {
        echo '<div class="page-hero-paper" aria-hidden="true"></div>';
    }
    echo geo_shapes($split ? 'hero' : 'hero-text');
    echo '<div class="container-site relative grid items-center gap-10 ' . $pad . ($split ? ' lg:grid-cols-12 lg:gap-12' : '') . '">';
    echo '<div class="' . ($split ? 'lg:col-span-7' : ($center ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl')) . '">' . $crumbs() . $eyebrow;
    echo '<h1 class="page-hero-title' . ($center ? ' mx-auto' : '') . '" data-text-reveal>' . $titleHtml($dark ? 'light' : 'orange') . '</h1>';
    if ($subtitle !== '') {
        echo '<p class="page-hero-subtitle animate-fade-up delay-1">' . e($subtitle) . '</p>';
    }
    if ($text !== '') {
        echo '<p class="page-hero-text animate-fade-up delay-2' . ($center ? ' mx-auto' : '') . '">' . e($text) . '</p>';
    }
    if (!empty($opts['actions'])) {
        echo '<div class="mt-8 flex flex-wrap gap-3 animate-fade-up delay-3' . ($center ? ' justify-center' : '') . '">' . $opts['actions'] . '</div>';
    }
    echo $chips($dark ? 'glass-light' : '') . '</div>';
    if ($split) {
        // neutral photos only (owner decision 2026-11-17: no lawns, sports grounds or hostels)
        $pool = ['assets/images/site/students-laptop.jpg', 'assets/images/site/facility-library.jpg', 'assets/images/site/facility-classroom.jpg', 'assets/images/site/facility-labs.jpg'];
        $inset = $opts['image2'] ?? null;
        if ($inset === null) {
            foreach ($pool as $cand) {
                if (!str_contains($image, basename($cand))) {
                    $inset = $cand;
                    break;
                }
            }
        }
        $badge = $opts['badge'] ?? ['icon' => 'calendar-check', 'text' => (string) setting('admissions_open_text', 'Admissions Open for 2026-27')];
        echo '<div class="page-hero-visual lg:col-span-5 lg:pl-6">';
        echo '<span class="page-hero-ring" aria-hidden="true"></span>';
        echo blob('-left-16 -top-14 h-[125%] w-[125%]', $dark ? 'navy' : 'flame');
        echo '<div class="page-hero-frame clip-in"><img src="' . e($img) . '"' . site_img_attrs($img, '(min-width: 1024px) 40vw, 100vw') . ' alt="' . e($opts['image_alt'] ?? '') . '"' . ($parallax ? ' class="parallax-media" data-parallax="0.06"' : '') . ' fetchpriority="high" decoding="async" width="800" height="672"></div>';
        if ($inset) {
            $insetSrc = site_image($inset);
            echo '<div class="page-hero-inset"' . reveal_attr('zoom-in', 300) . '><img src="' . e($insetSrc) . '"' . site_img_attrs($insetSrc, 'auto, (min-width: 1024px) 180px, 124px') . ' alt="" loading="lazy" decoding="async" width="300" height="300"></div>';
        }
        if ($badge && !empty($badge['text'])) {
            echo '<div class="page-hero-badge glass-panel"' . reveal_attr('fade-up', 450) . '><span class="page-hero-badge-icon">' . icon($badge['icon'] ?? 'sparkles', 'h-5 w-5') . '</span><span>' . e($badge['text']) . '</span></div>';
        }
        echo '<span class="geo geo-dots -bottom-8 right-6 h-20 w-24" style="--d:1s" aria-hidden="true"></span>';
        echo '<span class="geo geo-square -right-2 top-[62%] h-3.5 w-3.5" style="--d:2s;--rot:20deg" aria-hidden="true"></span>';
        if (!empty($opts['script'])) {
            echo '<span class="absolute -top-4 left-6 z-[3]">' . sticker(implode(' · ', preg_split('/\s+/', trim($opts['script']))), ['color' => 'white', 'rotate' => -6, 'size' => 'sm']) . '</span>';
        }
        echo '</div>';
    }
    echo '</div></section>';
    echo page_hero_promo($opts);
}

/**
 * CMS banner placement "page_header" (site_page_promo()) under the hero: on the main inner pages by default, or wherever
 * page_hero() gets 'promo' => true ('promo' => false hides it).
 */
function page_hero_promo(array $opts = []): string
{
    $active = (string) (($GLOBALS['__site_page'] ?? [])['active'] ?? '');
    $on = $opts['promo'] ?? in_array($active, ['programs', 'admissions', 'academics', 'campus', 'placement', 'faculty', 'alumni', 'about'], true);
    return $on && (int) (http_response_code() ?: 200) < 400 && function_exists('site_page_promo') ? site_page_promo() : '';
}

/**
 * Section heading block (bold Plus Jakarta title; optional hand-drawn ellipse around a word, sticker tag, action link).
 *   echo section_heading('Top Programs', 'Choose from …', 'Academics', 'left', button_link('View all', '/programs', 'outline'),
 *                        ['highlight' => 'Programs', 'sticker' => ['text' => 'Future ready', 'color' => 'blush']]);
 * @param array $o highlight (word/phrase of $title to circle), sticker (string | ['text', 'color', 'rotate']),
 *                 tag (h2|h1|h3, default h2), class (extra wrapper classes), lead_class, scribble ('orange'|'light'|'ink'),
 *                 reveal (bool, default true — text-mask line reveal of the title), gold (word/phrase of $title to mark
 *                 with the yellow-gold highlight — replaces the scribble: never both on one heading; max one per section)
 */
function section_heading(string $title, string $lead = '', string $eyebrow = '', string $align = 'left', string $action = '', array $o = []): string
{
    $center = $align === 'center';
    $tag = in_array($o['tag'] ?? 'h2', ['h1', 'h2', 'h3'], true) ? ($o['tag'] ?? 'h2') : 'h2';
    $sticker = '';
    if (!empty($o['sticker'])) {
        $st = is_array($o['sticker']) ? $o['sticker'] : ['text' => (string) $o['sticker']];
        $sticker = ' <span class="ml-2 inline-block align-middle">' . sticker((string) ($st['text'] ?? ''), ['color' => $st['color'] ?? 'blush', 'rotate' => $st['rotate'] ?? -12, 'size' => 'sm']) . '</span>';
    }
    $titleHtml = !empty($o['gold']) ? gold_text($title, (string) $o['gold'])
        : (!empty($o['highlight']) ? scribble_text($title, (string) $o['highlight'], $o['scribble'] ?? 'orange') : e($title));
    return '<div class="mb-10 flex flex-col gap-5 ' . ($center ? 'items-center text-center' : 'sm:flex-row sm:items-end sm:justify-between') . (!empty($o['class']) ? ' ' . e($o['class']) : '') . '">'
        . '<div class="' . ($center ? 'mx-auto max-w-3xl' : 'max-w-3xl') . '">'
        . ($eyebrow !== '' ? '<p class="eyebrow mb-3"' . (($o['reveal'] ?? true) ? ' data-reveal="wipe"' : '') . '>' . e($eyebrow) . '</p>' : '')
        . '<' . $tag . ' class="section-title"' . (($o['reveal'] ?? true) ? ' data-text-reveal' : '') . '>' . $titleHtml . $sticker . '</' . $tag . '>'
        . ($lead !== '' ? '<p class="section-lead' . ($center ? ' mx-auto' : '') . (!empty($o['lead_class']) ? ' ' . e($o['lead_class']) : '') . '">' . e($lead) . '</p>' : '')
        . '</div>' . ($action !== '' && !$center ? '<div class="shrink-0">' . $action . '</div>' : '') . '</div>';
}

/* ------------------------------------------------------------------ Colour map: program levels, departments, tags */

/**
 * Single source of the website's accent colour coding (Design v3: navy + orange-red base, these hues as accents only).
 * Keys map to CSS classes `.hue-{key}` (assets/css/src/style.css: --hue strong colour ≥ 4.5:1 on white and with white
 * text, --tint pastel background, --ink dark text ≥ 7:1 on the tint) and to frontend/site/lib/hues.ts for islands.
 *   levels:      UG = ug (sky) · PG/PhD = pg (violet) · Diploma = diploma (teal) · Certificate = cert (amber)
 *   departments: by departments.code — MGT = mgt (orange-red) · CSE = tech (blue) · DCA = ca (purple) · COM = com
 *                (emerald) · SCI = sci (cyan) · PSD = skill (rose); unknown codes fall back to the program category, then other (indigo)
 *   tags:        popular (yellow) · featured (orange-red tint)
 */
function site_hues(): array
{
    return [
        'levels' => ['UG' => 'ug', 'PG' => 'pg', 'PhD' => 'pg', 'Diploma' => 'diploma', 'Certificate' => 'cert'],
        'departments' => ['MGT' => 'mgt', 'CSE' => 'tech', 'DCA' => 'ca', 'COM' => 'com', 'SCI' => 'sci', 'PSD' => 'skill'],
        'categories' => ['management' => 'mgt', 'technology' => 'tech', 'computer-applications' => 'ca', 'commerce' => 'com', 'science' => 'sci', 'diploma' => 'skill', 'certificate' => 'skill'],
    ];
}

/** CSS hue class for a program level code ('UG' → 'hue-ug'). */
function level_hue(?string $level): string
{
    return 'hue-' . (site_hues()['levels'][(string) $level] ?? 'other');
}

/** CSS hue class for a program's department (by department code, then category). */
function dept_hue(array $p): string
{
    $h = site_hues();
    $code = strtoupper((string) ($p['department_code'] ?? ''));
    if ($code === '' && isset($p['department_id'])) {
        foreach (site_programs() as $sp) {
            if ((int) $sp['department_id'] === (int) $p['department_id']) {
                $code = strtoupper((string) $sp['department_code']);
                break;
            }
        }
    }
    return 'hue-' . ($h['departments'][$code] ?? $h['categories'][slugify((string) ($p['category'] ?? ''))] ?? 'other');
}

/** Real tags of a program from DB flags (omitted when there is no data): [['key' => 'popular', 'label' => 'Most Popular'], …]. */
function program_tags(array $p): array
{
    $tags = [];
    if (!empty($p['is_popular'])) {
        $tags[] = ['key' => 'popular', 'label' => 'Most Popular'];
    }
    if (!empty($p['is_featured'])) {
        $tags[] = ['key' => 'featured', 'label' => 'Featured'];
    }
    return $tags;
}
