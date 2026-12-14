<?php
/**
 * News / Blog + Gallery (unit news_gallery) — data + render helpers shared by blog.php (/blog), post.php (/blog/{slug})
 * and gallery.php (/gallery, /gallery/{slug}). Prefix: ng_.
 *
 * Data sources (read-only except the per-session view counter):
 *   blog_posts + blog_categories + users (author name / designation / avatar only — never email or username),
 *   galleries + gallery_items + media, settings, seo_settings (rendered by includes/header.php via site_header seo refs).
 * Visibility (website): a post is public when status = 'published' and published_at is empty or in the past, or when
 * status = 'scheduled' and its publish time has passed (the admin promotes those with cms_blog_publish_due()); drafts
 * and future posts are 404. Categories must be active. Galleries: status = 'published'.
 */

require_once __DIR__ . '/notices_events.php'; // ne_title()

/* ============================================================================ generic */

/** Run a DB read; on failure log once and return $default (pages must render even when a table is missing). */
function ng_try(callable $fn, $default = null)
{
    try {
        return $fn();
    } catch (Throwable $e) {
        static $logged = false;
        if (!$logged) {
            $logged = true;
            log_system('error', 'news_gallery: ' . $e->getMessage());
        }
        return $default;
    }
}

/** Absolute URL for a stored image path ("assets/…", "assets/uploads/…") or an external URL. */
function ng_abs(?string $path): string
{
    $path = trim((string) $path);
    if ($path === '') {
        return '';
    }
    return preg_match('#^https?://#i', $path) ? $path : absolute_url(ltrim($path, '/'));
}

/**
 * Intrinsic [width, height] of a stored image: the media library row when it has dimensions, else the local file
 * (bundled assets/… or assets/uploads/…). Null for external URLs / unreadable files. Cached per request.
 */
function ng_image_size(?string $path): ?array
{
    static $cache = [];
    $path = trim((string) $path);
    if ($path === '' || preg_match('#^https?://#i', $path) || str_contains($path, '..')) {
        return null;
    }
    if (array_key_exists($path, $cache)) {
        return $cache[$path];
    }
    $row = ng_try(fn () => db_row('SELECT width, height FROM media WHERE path = ? AND width > 0 AND height > 0 LIMIT 1', [$path]), null);
    if ($row) {
        return $cache[$path] = [(int) $row['width'], (int) $row['height']];
    }
    $file = APP_ROOT . '/' . ltrim($path, '/');
    $info = is_file($file) ? @getimagesize($file) : false;
    return $cache[$path] = ($info && $info[0] > 0 && $info[1] > 0 ? [(int) $info[0], (int) $info[1]] : null);
}

/** Escape a LIKE pattern fragment. */
function ng_like(string $s): string
{
    return addcslashes($s, '%_\\');
}

/** BreadcrumbList JSON-LD from [[name, path|null], …] (null = current page). */
function ng_breadcrumb_ld(array $crumbs, string $current): array
{
    require_once APP_ROOT . '/app/services/seo_schema.php';
    return seo_ld_breadcrumb($crumbs, ['current' => $current]);
}

/** Does the admin SEO record already print JSON-LD of one of $types (header.php renders seo_settings.schema_json)? */
function ng_seo_schema_has(array $types, string $entityType, ?int $entityId, ?string $route = null): bool
{
    $row = seo_lookup($entityType, $entityId, $route);
    if (empty($row['schema_json'])) {
        return false;
    }
    foreach ($types as $t) {
        if (preg_match('/"@type"\s*:\s*(\[[^\]]*)?"' . preg_quote($t, '/') . '"/', (string) $row['schema_json'])) {
            return true;
        }
    }
    return false;
}

/**
 * site_header() + extra tags injected just before </head> (rel prev/next, article:* Open Graph meta). header.php has no
 * hook for arbitrary head tags, so its output is buffered once and the tags are inserted.
 */
function ng_site_header(array $page, string $headExtra = ''): void
{
    if (trim($headExtra) === '') {
        site_header($page);
        return;
    }
    ob_start();
    site_header($page);
    $html = (string) ob_get_clean();
    $pos = stripos($html, '</head>');
    echo $pos === false ? $html . $headExtra : substr($html, 0, $pos) . '  ' . $headExtra . "\n" . substr($html, $pos);
}

/** Small round initials avatar or a photo. */
function ng_avatar(?string $photo, string $name, string $class = 'h-11 w-11 text-sm'): string
{
    if ($photo) {
        return '<img src="' . e(upload_url($photo)) . '" alt="" class="' . e($class) . ' shrink-0 rounded-full object-cover" loading="lazy" decoding="async" width="64" height="64">';
    }
    return '<span class="' . e($class) . ' inline-flex shrink-0 items-center justify-center rounded-full bg-brand-900 font-display font-bold text-white" aria-hidden="true">' . e(site_initials($name) ?: 'G') . '</span>';
}

/** Is an internal path served right now (page file or published CMS page)? Used before linking to optional pages. */
function ng_route_ok(string $path): bool
{
    static $cache = [];
    $path = '/' . trim($path, '/');
    if (isset($cache[$path])) {
        return $cache[$path];
    }
    $slug = trim($path, '/');
    $ok = $slug === '' || (preg_match('/^[a-z0-9-]+$/', $slug) && is_file(APP_ROOT . '/' . $slug . '.php'));
    if (!$ok && preg_match('/^[a-z0-9-]+$/', $slug) && is_file(APP_ROOT . '/page.php')) {
        $ok = (bool) ng_try(fn () => db_value("SELECT 1 FROM pages WHERE slug = ? AND status = 'published' AND (published_at IS NULL OR published_at <= ?)", [$slug, date('Y-m-d H:i:s')]), false);
    }
    return $cache[$path] = $ok;
}

/* ============================================================================ blog: URLs + filters */

/** Query string for the blog listing with only meaningful params, in a stable order (canonical-friendly). */
function ng_blog_query(array $params): string
{
    $q = [];
    foreach (['category', 'tag', 'q', 'sort', 'page'] as $k) {
        $v = $params[$k] ?? null;
        if ($v === null || $v === '' || ($k === 'page' && (int) $v <= 1) || ($k === 'sort' && $v !== 'popular')) {
            continue;
        }
        $q[$k] = (string) $v;
    }
    return $q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '';
}

function ng_blog_url(array $params = []): string
{
    return site_url('blog') . ng_blog_query($params);
}

function ng_blog_abs(array $params = []): string
{
    return absolute_url('blog') . ng_blog_query($params);
}

function ng_post_url(string $slug): string
{
    return site_url('blog/' . $slug);
}

/** Normalised tag filter value (lower case, ≤ 60 chars, letters/digits/space/.-&+#). */
function ng_clean_tag($v): string
{
    $v = mb_strtolower(trim((string) (is_string($v) ? $v : '')));
    $v = (string) preg_replace('/[^\p{L}\p{N} .&+#\-]/u', '', $v);
    return mb_substr(trim((string) preg_replace('/\s+/', ' ', $v)), 0, 60);
}

/** Normalised search query (≤ 100 chars, single spaces). */
function ng_clean_query($v): string
{
    $v = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) (is_string($v) ? $v : ''))));
    return mb_substr($v, 0, 100);
}

/** Tags of a post (CSV column) → unique display strings. */
function ng_tags(?string $csv): array
{
    $out = [];
    foreach (explode(',', (string) $csv) as $t) {
        $t = trim($t);
        if ($t !== '' && !isset($out[mb_strtolower($t)])) {
            $out[mb_strtolower($t)] = $t;
        }
    }
    return array_values($out);
}

/** [sql, params] for "post is public now" on alias $a. */
function ng_visible_where(string $a = 'p'): array
{
    $now = date('Y-m-d H:i:s');
    return ["(($a.status = 'published' AND ($a.published_at IS NULL OR $a.published_at <= ?)) OR ($a.status = 'scheduled' AND $a.published_at IS NOT NULL AND $a.published_at <= ?))", [$now, $now]];
}

/** Columns for listings/cards (no full content — word count is computed in SQL from spaces, like ng_reading_minutes()). */
function ng_post_columns(): string
{
    return "p.id, p.title, p.slug, p.thumbnail, p.excerpt, p.tags, p.type, p.is_featured, p.views, p.category_id, p.author_id,
        COALESCE(p.published_at, p.created_at) AS pub_date, COALESCE(p.updated_at, p.published_at, p.created_at) AS mod_date,
        (CHAR_LENGTH(COALESCE(p.content, '')) - CHAR_LENGTH(REPLACE(COALESCE(p.content, ''), ' ', ''))) + 1 AS words,
        c.name AS category_name, c.slug AS category_slug,
        u.name AS author_name, u.username AS author_username, u.designation AS author_designation, u.avatar AS author_avatar";
}

function ng_post_from(): string
{
    return "blog_posts p LEFT JOIN blog_categories c ON c.id = p.category_id AND c.status = 'active' LEFT JOIN users u ON u.id = p.author_id";
}

/** [where, params] for listing filters: category_id, tag, q (every term must match the title, excerpt, tags, category
 * or article text), exclude (ids). */
function ng_post_filters(array $f): array
{
    [$where, $args] = ng_visible_where();
    $w = [$where];
    if (!empty($f['category_id'])) {
        $w[] = 'p.category_id = ?';
        $args[] = (int) $f['category_id'];
    }
    if (($f['tag'] ?? '') !== '') {
        $w[] = "CONCAT(',', REPLACE(REPLACE(LOWER(COALESCE(p.tags, '')), ', ', ','), ' ,', ','), ',') LIKE ?";
        $args[] = '%,' . ng_like(mb_strtolower((string) $f['tag'])) . ',%';
    }
    if (($f['q'] ?? '') !== '') {
        $terms = array_slice(array_values(array_filter(preg_split('/\s+/u', (string) $f['q']) ?: [], fn ($t) => mb_strlen($t) >= 2)), 0, 6) ?: [(string) $f['q']];
        foreach ($terms as $t) {
            $like = '%' . ng_like($t) . '%';
            $w[] = '(p.title LIKE ? OR p.excerpt LIKE ? OR p.tags LIKE ? OR c.name LIKE ? OR p.content LIKE ?)';
            array_push($args, $like, $like, $like, $like, $like);
        }
    }
    if (!empty($f['exclude'])) {
        $ids = array_values(array_map('intval', (array) $f['exclude']));
        $w[] = 'p.id NOT IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
        array_push($args, ...$ids);
    }
    return [implode(' AND ', $w), $args];
}

function ng_count_posts(array $f = []): int
{
    [$w, $a] = ng_post_filters($f);
    return (int) ng_try(fn () => db_value('SELECT COUNT(*) FROM ' . ng_post_from() . " WHERE $w", $a), 0);
}

/** Posts for a listing. $sort: latest | popular. */
function ng_posts(array $f, int $limit, int $offset = 0, string $sort = 'latest'): array
{
    [$w, $a] = ng_post_filters($f);
    $order = $sort === 'popular' ? 'p.views DESC, pub_date DESC, p.id DESC' : 'pub_date DESC, p.id DESC';
    return ng_try(fn () => db_all('SELECT ' . ng_post_columns() . ' FROM ' . ng_post_from() . " WHERE $w ORDER BY $order LIMIT " . max(1, $limit) . ' OFFSET ' . max(0, $offset), $a), []);
}

/** Latest featured posts (is_featured = 1). */
function ng_featured(int $limit = 4): array
{
    [$w, $a] = ng_visible_where();
    return ng_try(fn () => db_all('SELECT ' . ng_post_columns() . ' FROM ' . ng_post_from() . " WHERE $w AND p.is_featured = 1 ORDER BY pub_date DESC, p.id DESC LIMIT " . max(1, $limit), $a), []);
}

/** Active categories with their number of public posts, in admin order. */
function ng_categories(): array
{
    static $rows = null;
    if ($rows !== null) {
        return $rows;
    }
    [$w, $a] = ng_visible_where();
    $rows = ng_try(fn () => db_all("SELECT c.id, c.name, c.slug, c.description, COUNT(p.id) AS posts
        FROM blog_categories c LEFT JOIN blog_posts p ON p.category_id = c.id AND $w
        WHERE c.status = 'active' GROUP BY c.id, c.name, c.slug, c.description, c.sort_order ORDER BY c.sort_order, c.name", $a), null);
    if ($rows === null) { // before schema 37 (no sort_order)
        $rows = ng_try(fn () => db_all("SELECT c.id, c.name, c.slug, c.description, COUNT(p.id) AS posts
            FROM blog_categories c LEFT JOIN blog_posts p ON p.category_id = c.id AND $w
            WHERE c.status = 'active' GROUP BY c.id, c.name, c.slug, c.description ORDER BY c.name", $a), []);
    }
    return $rows;
}

/** Most used tags across public posts: [['tag', 'key', 'count'], …]. */
function ng_popular_tags(int $limit = 14): array
{
    [$w, $a] = ng_visible_where();
    $rows = ng_try(fn () => db_column("SELECT p.tags FROM blog_posts p WHERE $w AND p.tags IS NOT NULL AND p.tags <> '' ORDER BY p.published_at DESC LIMIT 400", $a), []);
    $count = [];
    $label = [];
    foreach ($rows as $csv) {
        foreach (ng_tags($csv) as $t) {
            $k = mb_strtolower($t);
            $count[$k] = ($count[$k] ?? 0) + 1;
            $label[$k] ??= $t;
        }
    }
    uksort($count, fn ($x, $y) => [$count[$y], $x] <=> [$count[$x], $y]);
    $out = [];
    foreach (array_slice($count, 0, $limit, true) as $k => $n) {
        $out[] = ['tag' => $label[$k], 'key' => $k, 'count' => $n];
    }
    return $out;
}

/** Totals for hero chips: posts, latest publish date (optionally within one category). */
function ng_blog_totals(?int $categoryId = null): array
{
    [$w, $a] = ng_visible_where();
    if ($categoryId) {
        $w .= ' AND p.category_id = ?';
        $a[] = $categoryId;
    }
    $row = ng_try(fn () => db_row("SELECT COUNT(*) AS posts, MAX(COALESCE(p.published_at, p.created_at)) AS latest FROM blog_posts p WHERE $w", $a), null);
    return ['posts' => (int) ($row['posts'] ?? 0), 'latest' => $row['latest'] ?? null];
}

/** Reading time in minutes from a word count (200 wpm, min 1). */
function ng_reading_minutes(int $words): int
{
    return max(1, (int) ceil($words / 200));
}

/** Post type → [label, icon]. */
function ng_type_meta(?string $type): array
{
    return [
        'news' => ['News', 'newspaper'], 'blog' => ['Blog', 'pen-line'], 'press' => ['Press Release', 'megaphone'], 'achievement' => ['Achievement', 'trophy'],
    ][$type ?? ''] ?? ['Article', 'file-text'];
}

/**
 * Display author of a post: the user's name + designation; system/admin accounts (or no author) are shown as the
 * institute. Returns ['name', 'role', 'avatar', 'org' (bool)].
 */
function ng_author(array $p): array
{
    $name = trim((string) ($p['author_name'] ?? ''));
    $system = $name === '' || ($p['author_username'] ?? '') === 'admin' || strcasecmp($name, 'Administrator') === 0;
    if ($system) {
        return ['name' => (string) setting('institute_short_name', 'GIMT'), 'role' => institute_name(), 'avatar' => null, 'org' => true];
    }
    $role = trim((string) ($p['author_designation'] ?? ''));
    return ['name' => $name, 'role' => strcasecmp($role, 'Super Admin') === 0 ? '' : $role, 'avatar' => $p['author_avatar'] ?: null, 'org' => false];
}

/** Excerpt for cards/meta: the excerpt column, else the start of the content. */
function ng_excerpt(array $p, int $limit = 160): string
{
    $x = trim((string) ($p['excerpt'] ?? ''));
    return str_limit($x !== '' ? $x : (string) ($p['content'] ?? ''), $limit);
}

/** <time> element. */
function ng_time(?string $date, string $format = 'd M Y'): string
{
    $ts = $date ? strtotime($date) : false;
    return $ts ? '<time datetime="' . e(date('Y-m-d', $ts)) . '">' . e(date($format, $ts)) . '</time>' : '';
}

/* ============================================================================ blog: render */

/** Category label (plain text link) to the category listing; falls back to the post type ("Press Release") without a category. */
function ng_category_tag(array $p, string $class = ''): string
{
    $cls = 'nws-label' . ($class !== '' ? ' ' . e($class) : '');
    if (empty($p['category_slug'])) {
        return '<span class="' . $cls . '">' . e(ng_type_meta($p['type'] ?? null)[0]) . '</span>';
    }
    return '<a href="' . e(ng_blog_url(['category' => $p['category_slug']])) . '" class="' . $cls . ' relative z-[2]">' . e($p['category_name']) . '</a>';
}

/** "12 Dec 2026 · 4 min read · By Asha Verma" (the institute is not named as author: it is the site's own news). */
function ng_meta_line(array $p): string
{
    $author = ng_author($p);
    return '<p class="nws-meta">' . ng_time($p['pub_date'] ?? null) . '<span>' . ng_reading_minutes((int) ($p['words'] ?? 0)) . ' min read</span>'
        . ($author['org'] ? '' : '<span>By ' . e($author['name']) . '</span>') . '</p>';
}

/**
 * Post card for listings (view-mode aware: .view-item / .vm-media / .vm-body / .vm-text / .vm-extra).
 * $o: heading (h2|h3), lazy (bool, default true), show_extra (bool, default true)
 */
function ng_post_card(array $p, array $o = []): string
{
    $url = ng_post_url((string) $p['slug']);
    $h = ($o['heading'] ?? 'h3') === 'h2' ? 'h2' : 'h3';
    $lazy = ($o['lazy'] ?? true) ? ' loading="lazy"' : ' fetchpriority="high"';
    $html = '<article class="view-item nws-card">';
    $html .= '<a href="' . e($url) . '" class="vm-media" tabindex="-1" aria-hidden="true">'
        . '<img src="' . e(site_image($p['thumbnail'] ?? null, 'assets/images/site/news-campus.jpg')) . '" alt=""' . $lazy . ' decoding="async" width="640" height="400"></a>';
    $html .= '<div class="vm-body flex-1"><p class="nws-kicker">' . ng_category_tag($p) . '</p>';
    $html .= '<' . $h . ' class="nws-title"><a href="' . e($url) . '" class="stretched-link">' . ne_title((string) $p['title']) . '</a></' . $h . '>';
    $excerpt = ng_excerpt($p, 150);
    if ($excerpt !== '') {
        $html .= '<p class="vm-text nws-text">' . e($excerpt) . '</p>';
    }
    $html .= '<div class="nws-card-foot">' . ng_meta_line($p) . '</div>';
    if ($o['show_extra'] ?? true) {
        $extra = '';
        foreach (array_slice(ng_tags($p['tags'] ?? ''), 0, 4) as $t) {
            $extra .= '<a href="' . e(ng_blog_url(['tag' => mb_strtolower($t)])) . '" class="nws-tag relative z-[2]">' . e($t) . '</a>';
        }
        $extra .= (int) ($p['views'] ?? 0) > 0 ? '<span class="text-[14px] text-slate-600">' . e(number_format((int) $p['views'])) . ' reads</span>' : '';
        $html .= $extra !== '' ? '<div class="vm-extra nws-extra"><div class="flex flex-wrap items-center gap-2">' . $extra . '</div></div>' : '';
    }
    return $html . '</div></article>';
}

/** Compact post row (thumbnail + title + date) for "More top stories". */
function ng_post_row(array $p, string $class = ''): string
{
    return '<li class="nws-row relative' . ($class !== '' ? ' ' . e($class) : '') . '">'
        . '<img src="' . e(site_image($p['thumbnail'] ?? null, 'assets/images/site/news-campus.jpg')) . '" alt="" loading="lazy" decoding="async" width="192" height="144">'
        . '<span class="min-w-0"><a href="' . e(ng_post_url((string) $p['slug'])) . '" class="stretched-link nws-row-title">' . ne_title((string) $p['title']) . '</a>'
        . '<span class="nws-meta">' . ng_time($p['pub_date'] ?? null) . (!empty($p['category_name']) ? '<span>' . e($p['category_name']) . '</span>' : '') . '</span></span></li>';
}

/** Featured story: photo on top, category, title, excerpt, meta. */
function ng_featured_card(array $p): string
{
    $url = ng_post_url((string) $p['slug']);
    $excerpt = ng_excerpt($p, 200);
    return '<article class="nws-lead relative">'
        . '<img src="' . e(site_image($p['thumbnail'] ?? null, 'assets/images/site/news-campus.jpg')) . '" alt="" fetchpriority="high" decoding="async" width="1200" height="675">'
        . '<p class="nws-kicker mt-5">' . ng_category_tag($p) . '</p>'
        . '<h3 class="nws-lead-title"><a href="' . e($url) . '" class="stretched-link">' . ne_title((string) $p['title']) . '</a></h3>'
        . ($excerpt !== '' ? '<p class="mt-2.5 text-[16px] leading-relaxed text-slate-600">' . e($excerpt) . '</p>' : '')
        . '<div class="mt-3">' . ng_meta_line($p) . '</div></article>';
}

/** Numbered pagination in the site's one pagination style + "Showing 1–9 of 24 articles". $url(int $page): string. */
function ng_pagination(array $pg, callable $url, string $label = 'Pagination', string $noun = 'articles'): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }
    require_once APP_ROOT . '/includes/partials/content.php'; // cp_pagination()
    return cp_pagination($pg, $url, $label)
        . '<p class="mt-3 text-center text-[14px] text-slate-600">Showing ' . (int) $pg['from'] . '–' . (int) $pg['to'] . ' of ' . (int) $pg['total'] . ' ' . e($noun) . '</p>';
}

/** <link rel=prev/next> tags for <head>. */
function ng_rel_links(array $pg, callable $absUrl): string
{
    $h = '';
    if ($pg['page'] > 1) {
        $h .= '<link rel="prev" href="' . e($absUrl($pg['page'] - 1)) . '">';
    }
    if ($pg['page'] < $pg['pages']) {
        $h .= '<link rel="next" href="' . e($absUrl($pg['page'] + 1)) . '">';
    }
    return $h;
}

/** GET search form for the news listing (keeps the category). */
function ng_search_form(string $q = '', ?string $category = null, string $id = 'blog-search'): string
{
    return '<form action="' . e(site_url('blog')) . '" method="get" role="search" class="nws-search">'
        . '<label for="' . e($id) . '" class="sr-only">Search news and articles</label>'
        . '<span class="nws-search-field">' . icon('search', 'h-5 w-5')
        . '<input id="' . e($id) . '" name="q" type="search" value="' . e($q) . '" maxlength="100" placeholder="Search articles" class="form-input" autocomplete="off"></span>'
        . ($category ? '<input type="hidden" name="category" value="' . e($category) . '">' : '')
        . '<button type="submit" class="btn btn-explore">Search</button></form>';
}

/**
 * Newsletter signup (POST /api/public/newsletter via the vanilla data-ajax-form handler; plain POST without JS gets the
 * API's standalone result page): visible label, field and button in one row.
 */
function ng_newsletter_form(string $source): string
{
    static $n = 0;
    $id = 'ng-newsletter-' . (++$n);
    $privacy = ng_route_ok('/privacy-policy') ? ' <a href="' . e(site_url('privacy-policy')) . '" class="underline underline-offset-2 hover:text-brand-900">Privacy policy</a>' : '';
    return '<form action="' . e(base_url('api/public/newsletter')) . '" method="post" data-ajax-form' . site_secure_form_attrs('newsletter') . ' data-success="Thank you for subscribing! You will now receive admission, campus and event updates." class="mt-5 max-w-lg">'
        . csrf_field() . site_secure_form_fields() . '<input type="hidden" name="source" value="' . e($source) . '">'
        . '<label for="' . $id . '" class="form-label">Get news by email</label>'
        . '<div class="flex flex-col gap-2.5 sm:flex-row">'
        . '<input id="' . $id . '" name="email" type="email" required maxlength="190" autocomplete="email" placeholder="Your email address" class="form-input min-w-0 flex-1">'
        . '<button type="submit" class="btn btn-explore shrink-0">Subscribe</button></div>'
        . '<p class="form-error" data-error-for="email"></p><p class="form-message" data-form-message></p>'
        . '<p class="mt-2 text-[14px] text-slate-600">Admission updates, events and campus stories. No spam.' . $privacy . '</p></form>';
}

/** Admissions card: one sentence, Apply (primary) and one text link. */
function ng_admission_card(): string
{
    $deadline = site_admissions_deadline();
    return '<section class="card p-5" aria-labelledby="ng-adm"><h2 id="ng-adm" class="font-display text-[17px] font-bold text-brand-900">' . e((string) setting('admissions_open_text', 'Admissions Open for 2026-27')) . '</h2>'
        . '<p class="mt-1.5 text-[14.5px] leading-relaxed text-slate-600">UG, PG, diploma and certificate programs' . ($deadline ? '. Apply by ' . e(date('d M Y', $deadline)) : '') . '.</p>'
        . '<div class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-3">' . button_link('Apply Now', '/apply', 'apply', ['size' => 'sm', 'icon' => ''])
        . '<a href="' . e(site_url('programs')) . '" class="link-arrow text-[15px]">Explore programs' . icon('arrow-right', 'h-4 w-4') . '</a></div></section>';
}

/* ============================================================================ blog: article */

/**
 * Prepare article HTML: re-sanitise, demote stray <h1>s, give h2/h3 stable ids (table of contents + deep links), lazy
 * images, safe external links. Returns [html, toc [['level', 'id', 'text']], words].
 */
function ng_article_html(?string $raw): array
{
    $html = sanitize_html((string) $raw);
    $html = (string) preg_replace(['#<h1(\s|>)#i', '#</h1>#i'], ['<h2$1', '</h2>'], $html);
    $toc = [];
    // ids already used by the page chrome / post.php sections must not be reused by headings
    $used = array_fill_keys(['main', 'related', 'article-title', 'author-name', 'share-title', 'newsletter-title', 'toc-mobile', 'toc-desktop',
        'site-header', 'mobile-menu', 'site-search', 'enquiry-modal', 'site-loader', 'top', 'content'], true);
    $html = (string) preg_replace_callback('#<(h[23])((?:\s[^>]*)?)>(.*?)</\1>#is', function ($m) use (&$toc, &$used) {
        $text = trim(html_entity_decode(strip_tags($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($text === '') {
            return $m[0];
        }
        $base = mb_substr(slugify($text), 0, 60);
        $id = $base;
        for ($i = 2; isset($used[$id]); $i++) {
            $id = $base . '-' . $i;
        }
        $used[$id] = true;
        $toc[] = ['level' => (int) substr($m[1], 1), 'id' => $id, 'text' => $text];
        return '<' . $m[1] . preg_replace('/\sid\s*=\s*("[^"]*"|\'[^\']*\'|\S+)/i', '', $m[2]) . ' id="' . e($id) . '">' . $m[3] . '</' . $m[1] . '>';
    }, $html);
    $html = (string) preg_replace('#<img(?![^>]*\sloading=)#i', '<img loading="lazy" decoding="async"', $html);
    $html = (string) preg_replace('#<a\s(?=[^>]*target\s*=\s*["\']?_blank)(?![^>]*\srel=)#i', '<a rel="noopener" ', $html);
    $text = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    $words = $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
    return [$html, $toc, $words];
}

/** Share row: copy link + native share (shown by ng_share_script()), WhatsApp, email. */
function ng_share_buttons(string $absUrl, string $title, string $class = ''): string
{
    $btn = 'btn btn-secondary btn-sm';
    return '<div class="nws-share' . ($class !== '' ? ' ' . e($class) : '') . '" role="group" aria-label="Share">'
        . '<button type="button" class="' . $btn . ' hidden" data-ng-copy="' . e($absUrl) . '">' . icon('link', 'h-4 w-4') . '<span data-ng-copy-label>Copy link</span></button>'
        . '<a href="' . e('https://wa.me/?text=' . rawurlencode($title . ' ' . $absUrl)) . '" target="_blank" rel="noopener noreferrer" class="' . $btn . '">' . icon('whatsapp-brand', 'h-4 w-4') . 'WhatsApp<span class="sr-only"> (opens in a new tab)</span></a>'
        . '<a href="' . e('mailto:?subject=' . rawurlencode($title) . '&body=' . rawurlencode($title . "\n\n" . $absUrl)) . '" class="' . $btn . '">' . icon('mail', 'h-4 w-4') . 'Email</a>'
        . '<button type="button" class="' . $btn . ' hidden" data-ng-share="' . e($absUrl) . '" data-title="' . e($title) . '">' . icon('share-2', 'h-4 w-4') . 'Share</button></div>';
}

/** Inline enhancement for the copy-link / native share buttons (they stay hidden without JS). */
function ng_share_script(): string
{
    return '<p class="sr-only" aria-live="polite" data-ng-live></p><script' . site_nonce_attr() . '>(function(d,n){var live=d.querySelector("[data-ng-live]");'
        . 'd.querySelectorAll("[data-ng-copy]").forEach(function(b){b.classList.remove("hidden");b.addEventListener("click",function(){var u=b.getAttribute("data-ng-copy"),l=b.querySelector("[data-ng-copy-label]"),ok=function(){if(live){live.textContent="Link copied to clipboard"}if(l){l.textContent="Link copied"}setTimeout(function(){if(l){l.textContent="Copy link"}if(live){live.textContent=""}},2200)};'
        . 'if(n.clipboard&&n.clipboard.writeText){n.clipboard.writeText(u).then(ok,function(){window.prompt("Copy this link",u)})}else{window.prompt("Copy this link",u)}})});'
        . 'if(n.share){d.querySelectorAll("[data-ng-share]").forEach(function(b){b.classList.remove("hidden");b.addEventListener("click",function(){n.share({title:b.getAttribute("data-title")||d.title,url:b.getAttribute("data-ng-share")}).catch(function(){})})})}})(document,navigator);</script>';
}

/** Table of contents list. */
function ng_toc(array $toc, string $id): string
{
    $html = '<ol class="nws-toc" id="' . e($id) . '">';
    foreach ($toc as $t) {
        $html .= '<li><a href="#' . e($t['id']) . '"' . ($t['level'] === 3 ? ' class="is-sub"' : '') . '>' . e($t['text']) . '</a></li>';
    }
    return $html . '</ol>';
}

/** Public post by slug (null when missing, draft or scheduled in the future). */
function ng_post_by_slug(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]{1,190}$/', $slug)) {
        return null;
    }
    [$w, $a] = ng_visible_where();
    return ng_try(fn () => db_row('SELECT ' . ng_post_columns() . ', p.content FROM ' . ng_post_from() . " WHERE p.slug = ? AND $w LIMIT 1", array_merge([$slug], $a)), null);
}

/**
 * Editor preview: any post by slug (drafts / future posts included) for signed-in staff who can view the blog module.
 * Visitors never reach this (null).
 */
function ng_post_preview(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]{1,190}$/', $slug) || !is_logged_in() || !can('blog', 'view')) {
        return null;
    }
    return ng_try(fn () => db_row('SELECT ' . ng_post_columns() . ', p.content, p.status FROM ' . ng_post_from() . ' WHERE p.slug = ? LIMIT 1', [$slug]), null);
}

/** Alt text stored in the media library for an image path (thumbnail), or null. */
function ng_media_alt(?string $path): ?string
{
    if (!$path) {
        return null;
    }
    $alt = ng_try(fn () => db_value('SELECT alt_text FROM media WHERE path = ? AND alt_text IS NOT NULL AND alt_text <> \'\' LIMIT 1', [$path]), null);
    return $alt ? (string) $alt : null;
}

/** Older / newer neighbour of a post by publish date. $dir: older | newer. */
function ng_adjacent(array $post, string $dir): ?array
{
    [$w, $a] = ng_visible_where();
    $older = $dir === 'older';
    $date = (string) $post['pub_date'];
    $sql = 'SELECT p.id, p.title, p.slug, p.thumbnail, COALESCE(p.published_at, p.created_at) AS pub_date FROM blog_posts p WHERE ' . $w
        . ' AND p.id <> ? AND (COALESCE(p.published_at, p.created_at) ' . ($older ? '<' : '>') . ' ? OR (COALESCE(p.published_at, p.created_at) = ? AND p.id ' . ($older ? '<' : '>') . ' ?))'
        . ' ORDER BY pub_date ' . ($older ? 'DESC' : 'ASC') . ', p.id ' . ($older ? 'DESC' : 'ASC') . ' LIMIT 1';
    return ng_try(fn () => db_row($sql, array_merge($a, [(int) $post['id'], $date, $date, (int) $post['id']])), null);
}

/** Related posts: same category first, then shared tags, then most recent. */
function ng_related(array $post, int $limit = 3): array
{
    [$w, $a] = ng_visible_where();
    $rows = ng_try(fn () => db_all('SELECT ' . ng_post_columns() . ' FROM ' . ng_post_from() . " WHERE $w AND p.id <> ? ORDER BY pub_date DESC LIMIT 60", array_merge($a, [(int) $post['id']])), []);
    $mine = array_map('mb_strtolower', ng_tags($post['tags'] ?? ''));
    foreach ($rows as $i => &$r) {
        $shared = count(array_intersect($mine, array_map('mb_strtolower', ng_tags($r['tags'] ?? ''))));
        $r['_score'] = ((int) $r['category_id'] === (int) $post['category_id'] && $post['category_id'] ? 3 : 0) + $shared * 2 + (60 - $i) / 1000;
    }
    unset($r);
    usort($rows, fn ($x, $y) => $y['_score'] <=> $x['_score']);
    return array_slice($rows, 0, $limit);
}

/** Count a page view once per session (bots/headless browsers skipped; updated_at is kept unchanged). */
function ng_count_view(int $postId): void
{
    $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
    if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|facebookexternalhit|curl|wget|python|java\//i', $ua)) {
        return;
    }
    $seen = (array) ($_SESSION['ng_viewed'] ?? []);
    if (in_array($postId, $seen, true)) {
        return;
    }
    ng_try(fn () => db_exec('UPDATE blog_posts SET views = views + 1, updated_at = updated_at WHERE id = ?', [$postId]));
    $seen[] = $postId;
    $_SESSION['ng_viewed'] = array_slice($seen, -200);
}

/* ============================================================================ gallery */

/** Category key → label. */
function ng_album_category_label(?string $key): string
{
    $key = (string) $key;
    return [
        'campus' => 'Campus', 'labs' => 'Labs & Facilities', 'events' => 'Events', 'sports' => 'Sports', 'cultural' => 'Cultural',
        'convocation' => 'Convocation', 'placements' => 'Placements', 'academics' => 'Academics', 'hostel' => 'Hostel',
    ][$key] ?? ucwords(str_replace(['_', '-'], ' ', $key));
}

function ng_gallery_url(?string $slug = null, array $params = []): string
{
    $q = [];
    foreach (['category', 'page'] as $k) {
        if (!empty($params[$k]) && !($k === 'page' && (int) $params[$k] <= 1)) {
            $q[$k] = (string) $params[$k];
        }
    }
    return site_url('gallery' . ($slug ? '/' . $slug : '')) . ($q ? '?' . http_build_query($q, '', '&', PHP_QUERY_RFC3986) : '');
}

function ng_gallery_abs(?string $slug = null, array $params = []): string
{
    return absolute_url(ltrim(substr(ng_gallery_url($slug, $params), strlen(base_path())), '/'));
}

/**
 * File names of album photos that are not shown: the "hostel common room" photo in the Annual Fest album is left out while
 * the hostel is only proposed (same rule as sa_gallery() on /campus; remove the entry when the photo is replaced in the CMS).
 */
function ng_hidden_photos(): array
{
    return ['c19c0fe0acce3a3176623453a86e32b6.jpg'];
}

/** SQL condition "this item is a photo we show" for gallery_items gi LEFT JOIN media m (constants only, no input). */
function ng_photo_where(): string
{
    $path = "COALESCE(NULLIF(gi.image, ''), m.path)";
    return "(gi.video_url IS NULL OR gi.video_url = '') AND COALESCE(m.type, 'image') <> 'video' AND $path IS NOT NULL"
        . implode('', array_map(fn ($f) => " AND $path NOT LIKE '%" . $f . "'", ng_hidden_photos()));
}

/** SQL for counting an album's photos / videos (correlated, alias g). */
function ng_album_count_sql(): string
{
    return '(SELECT COUNT(*) FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id WHERE gi.gallery_id = g.id AND ' . ng_photo_where() . ") AS photo_count,
        (SELECT COUNT(*) FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id WHERE gi.gallery_id = g.id AND ((gi.video_url IS NOT NULL AND gi.video_url <> '') OR m.type = 'video')) AS video_count";
}

/** Published album categories with counts: [['key', 'label', 'count']]. */
function ng_album_categories(): array
{
    $rows = ng_try(fn () => db_all("SELECT g.category, COUNT(*) AS n, MIN(g.sort_order) AS so FROM galleries g WHERE g.status = 'published' AND g.category IS NOT NULL AND g.category <> '' GROUP BY g.category ORDER BY so, g.category"), []);
    return array_map(fn ($r) => ['key' => (string) $r['category'], 'label' => ng_album_category_label($r['category']), 'count' => (int) $r['n']], $rows);
}

function ng_album_total(?string $category = null): int
{
    return (int) ng_try(fn () => db_value("SELECT COUNT(*) FROM galleries g WHERE g.status = 'published'" . ($category ? ' AND g.category = ?' : ''), $category ? [$category] : []), 0);
}

/** Published albums (+ photo/video counts + up to 3 preview photos as `previews`). */
function ng_albums(?string $category, int $limit, int $offset = 0, array $exclude = []): array
{
    $w = ["g.status = 'published'"];
    $args = [];
    if ($category) {
        $w[] = 'g.category = ?';
        $args[] = $category;
    }
    if ($exclude) {
        $w[] = 'g.id NOT IN (' . implode(',', array_fill(0, count($exclude), '?')) . ')';
        array_push($args, ...array_map('intval', $exclude));
    }
    $rows = ng_try(fn () => db_all('SELECT g.id, g.title, g.slug, g.category, g.description, g.cover_image, g.event_date, g.sort_order, g.created_at, ' . ng_album_count_sql()
        . ' FROM galleries g WHERE ' . implode(' AND ', $w) . ' ORDER BY g.sort_order, g.event_date DESC, g.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset), $args), []);
    return ng_attach_previews($rows);
}

/** Adds `previews` (first 3 photos: src, width, height) and `cover` (cover_image or first photo) to album rows. */
function ng_attach_previews(array $albums): array
{
    if (!$albums) {
        return [];
    }
    $ids = array_map(fn ($a) => (int) $a['id'], $albums);
    $rows = ng_try(fn () => db_all("SELECT gi.gallery_id, COALESCE(NULLIF(gi.image, ''), m.path) AS path, m.width, m.height FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id
        WHERE gi.gallery_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ') AND ' . ng_photo_where() . ' ORDER BY gi.gallery_id, gi.sort_order, gi.id LIMIT 800', $ids), []);
    $by = [];
    $paths = [];
    foreach ($rows as $r) {
        $paths[(int) $r['gallery_id']][(string) $r['path']] = true;
        if (count($by[(int) $r['gallery_id']] ?? []) < 4) {
            $by[(int) $r['gallery_id']][] = $r;
        }
    }
    foreach ($albums as &$a) {
        $prev = $by[(int) $a['id']] ?? [];
        $cover = trim((string) ($a['cover_image'] ?? ''));
        $cover = $cover !== '' && !in_array(basename($cover), ng_hidden_photos(), true) ? $cover : (string) ($prev[0]['path'] ?? '');
        $a['cover'] = $cover;
        $a['previews'] = array_values(array_filter($prev, fn ($p) => $p['path'] !== $cover));
        // an admin-set cover that is not one of the album photos does not count towards the "+N more" badge
        $a['cover_in_items'] = $cover !== '' && isset($paths[(int) $a['id']][$cover]);
    }
    unset($a);
    return $albums;
}

/** Published album by slug. */
function ng_album_by_slug(string $slug): ?array
{
    if (!preg_match('/^[a-z0-9-]{1,190}$/', $slug)) {
        return null;
    }
    $rows = ng_try(fn () => db_all("SELECT g.*, " . ng_album_count_sql() . " FROM galleries g WHERE g.slug = ? AND g.status = 'published' LIMIT 1", [$slug]), []);
    return $rows ? ng_attach_previews($rows)[0] : null;
}

/**
 * Items of an album split into photos [src, thumb, alt, caption, width, height, path] and videos [url, poster, caption,
 * external]. Video = gallery_items.video_url or a media row of type video; its image (if any) is the poster.
 */
function ng_album_items(array $album): array
{
    $rows = ng_try(fn () => db_all("SELECT gi.id, gi.image, gi.video_url, gi.caption, m.path AS media_path, m.type AS media_type, m.width, m.height, m.alt_text, m.title AS media_title, m.caption AS media_caption
        FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id WHERE gi.gallery_id = ? ORDER BY gi.sort_order, gi.id LIMIT 500", [(int) $album['id']]), []);
    require_once __DIR__ . '/site_academic.php'; // sa_photo_caption(): captions that are file names or codes are not shown
    $photos = [];
    $videos = [];
    $n = 0;
    foreach ($rows as $r) {
        $caption = trim((string) ($r['caption'] ?: ($r['media_caption'] ?: $r['media_title'])));
        $video = trim((string) $r['video_url']) ?: ($r['media_type'] === 'video' ? upload_url((string) $r['media_path']) : '');
        if ($video !== '') {
            $poster = trim((string) $r['image']) ?: ($r['media_type'] !== 'video' && $r['media_path'] ? (string) $r['media_path'] : '');
            $videos[] = ['url' => $video, 'poster' => $poster !== '' ? site_image($poster) : null, 'caption' => $caption !== '' ? $caption : $album['title'] . ' — video ' . (count($videos) + 1),
                'external' => (bool) preg_match('#^https?://#i', $video) && !str_starts_with($video, absolute_url(''))];
            continue;
        }
        $path = trim((string) $r['image']) ?: (string) $r['media_path'];
        if ($path === '' || in_array(basename($path), ng_hidden_photos(), true)) {
            continue;
        }
        $n++;
        $caption = sa_photo_caption($caption);
        $alt = sa_photo_caption((string) ($r['alt_text'] ?? '')) ?: ($caption !== '' ? $caption : 'Photo ' . $n . ' in the album ' . $album['title']);
        $w = (int) ($r['width'] ?? 0);
        $h = (int) ($r['height'] ?? 0);
        if ((!$w || !$h || $r['media_path'] !== $path) && $n <= 80) { // gi.image without a media row: read the file header
            [$w, $h] = ng_image_size($path) ?? [0, 0];
        }
        $photos[] = ['src' => site_image($path), 'alt' => $alt, 'caption' => $caption, 'width' => $w ?: null, 'height' => $h ?: null, 'path' => $path];
    }
    return [$photos, $videos];
}

/** Album card: cover (with up to two more photos), title, date and number of photos, description. */
function ng_album_card(array $a, string $heading = 'h3'): string
{
    $photos = (int) $a['photo_count'];
    $videos = (int) $a['video_count'];
    $thumbs = array_slice($a['previews'] ?? [], 0, 2);
    $cover = $a['cover'] !== '' ? site_image($a['cover']) : asset('assets/images/site/campus-building.jpg');
    $img = fn (string $src) => '<img src="' . e($src) . '" alt="" loading="lazy" decoding="async" width="640" height="480">';
    $facts = array_filter([
        !empty($a['category']) ? e(ng_album_category_label($a['category'])) : '',
        !empty($a['event_date']) ? ng_time($a['event_date']) : '',
        $photos ? $photos . ' photo' . ($photos === 1 ? '' : 's') : '',
        $videos ? $videos . ' video' . ($videos === 1 ? '' : 's') : '',
    ]);
    return '<article class="view-item nws-card nws-album"><div class="nws-mosaic is-' . (count($thumbs) + 1) . '" aria-hidden="true">' . $img($cover) . implode('', array_map(fn ($t) => $img(site_image($t['path'])), $thumbs)) . '</div>'
        . '<div class="vm-body flex-1"><' . $heading . ' class="nws-title"><a href="' . e(ng_gallery_url((string) $a['slug'])) . '" class="stretched-link">' . ne_title((string) $a['title']) . '</a></' . $heading . '>'
        . (trim((string) $a['description']) !== '' ? '<p class="nws-text">' . e($a['description']) . '</p>' : '')
        . '<p class="nws-meta">' . implode('', array_map(fn ($f) => '<span>' . $f . '</span>', $facts)) . '</p></div></article>';
}

/**
 * Photo grid → GalleryLightbox island (arrows, ←/→ keys, swipe, zoom, thumbnails). The fallback (no JS / before the
 * island mounts) has the same footprint and opens in the vanilla lightbox (same group = keyboard + swipe gallery).
 * Captions are always visible; a photo without a real caption is shown without overlay (refine-news.css .nws-photos).
 */
function ng_photo_grid(array $photos, array $props = []): string
{
    static $n = 0;
    $group = 'ng-album-' . (++$n);
    $props['items'] = array_map(fn ($p) => array_filter(['src' => $p['src'], 'alt' => $p['alt'], 'caption' => $p['caption'] !== '' ? $p['caption'] : null], fn ($v) => $v !== null), array_values($photos));
    $cols = (int) ($props['columns'] ?? 3);
    $colCls = [2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-2 lg:grid-cols-3', 4 => 'sm:grid-cols-3 lg:grid-cols-4'][$cols] ?? 'sm:grid-cols-2 lg:grid-cols-3';
    $bento = ($props['layout'] ?? 'grid') === 'bento';
    $html = '<div class="gallery"><ul class="grid grid-cols-2 gap-3 sm:gap-4 ' . $colCls . ($bento ? ' gallery-bento' : '') . '">';
    foreach ($photos as $p) {
        $dims = $p['width'] && $p['height'] ? ' width="' . (int) $p['width'] . '" height="' . (int) $p['height'] . '"' : ' width="640" height="480"';
        $html .= '<li><a href="' . e($p['src']) . '" data-lightbox="' . $group . '" data-caption="' . e($p['caption']) . '" class="gallery-tile img-zoom group aspect-[4/3]">'
            . '<img src="' . e($p['src']) . '" alt="' . e($p['alt']) . '" loading="lazy" decoding="async"' . $dims . ' class="h-full w-full object-cover">'
            . '<span class="gallery-tile-overlay" aria-hidden="true">' . icon('search', 'h-5 w-5') . ($p['caption'] !== '' ? '<span class="gallery-tile-caption">' . e($p['caption']) . '</span>' : '') . '</span></a></li>';
    }
    $html .= '</ul></div>';
    $wrap = 'nws-photos block' . (!empty($props['class']) ? ' ' . $props['class'] : ''); // layout classes from ng_photo_layout()
    unset($props['class']);
    return island('GalleryLightbox', $props, $html, ['class' => $wrap]);
}

/**
 * Grid layout for an album's photos with every row filled: [layout, columns, wrapper classes].
 *   - bento (first photo spans 2×2, 4 columns) only for 5, 9, 13 … photos whose first photo is large enough to be shown
 *     that big without blurring (≥ 1000 × 700 px);
 *   - otherwise three photos per row on large screens (6-column track): when the count is not a multiple of three, the
 *     last two (or four) photos become wider tiles, two per row; below lg two per row and an odd last photo spans the row;
 *   - a single photo is shown once, centred.
 * The classes target the markup of both the server fallback and the GalleryLightbox island (.gallery > ul > li).
 */
function ng_photo_layout(array $photos): array
{
    $n = count($photos);
    if ($n <= 1) {
        return ['grid', 2, '[&_.gallery>ul]:mx-auto [&_.gallery>ul]:max-w-3xl [&_.gallery>ul]:grid-cols-1'];
    }
    $first = $photos[0];
    if ($n >= 5 && ($n + 3) % 4 === 0 && (int) ($first['width'] ?? 0) >= 1000 && (int) ($first['height'] ?? 0) >= 700) {
        return ['bento', 4, ''];
    }
    $cls = ['lg:[&_.gallery>ul]:grid-cols-6 lg:[&_.gallery>ul>li]:col-span-2'];
    if ($n % 2 === 1) {
        $cls[] = 'max-lg:[&_.gallery>ul>li:last-child]:col-span-2 max-lg:[&_.gallery>ul>li:last-child_.gallery-tile]:aspect-[2/1]';
    }
    if ($n % 3 === 2) {
        $cls[] = 'lg:[&_.gallery>ul>li:nth-last-child(-n+2)]:col-span-3 lg:[&_.gallery>ul>li:nth-last-child(-n+2)_.gallery-tile]:aspect-[2/1]';
    } elseif ($n % 3 === 1) {
        $cls[] = 'lg:[&_.gallery>ul>li:nth-last-child(-n+4)]:col-span-3 lg:[&_.gallery>ul>li:nth-last-child(-n+4)_.gallery-tile]:aspect-[2/1]';
    }
    return ['grid', 3, implode(' ', $cls)];
}

/** Video tiles (vanilla lightbox: YouTube/Vimeo/MP4 in a modal; other hosts open in a new tab). */
function ng_video_grid(array $videos, string $fallbackPoster): string
{
    static $n = 0;
    $group = 'ng-videos-' . (++$n);
    $html = '<ul class="grid gap-x-5 gap-y-6 sm:grid-cols-2 lg:grid-cols-3">';
    foreach ($videos as $v) {
        $playable = (bool) preg_match('#(youtube\.com|youtu\.be|vimeo\.com|\.(mp4|webm|ogg)(\?|$))#i', $v['url']);
        $html .= '<li><a href="' . e($v['url']) . '"' . ($playable ? ' data-lightbox="' . $group . '"' : '') . ($v['external'] ? ' target="_blank" rel="noopener"' : '') . ' data-caption="' . e($v['caption']) . '" class="nws-video group">'
            . '<span class="nws-video-frame"><img src="' . e($v['poster'] ?? $fallbackPoster) . '" alt="" loading="lazy" decoding="async" width="640" height="360"><span class="nws-video-play" aria-hidden="true">' . icon('play', 'h-5 w-5 translate-x-px') . '</span></span>'
            . '<span class="nws-row-title mt-2.5 block"><span class="sr-only">Play video: </span>' . e($v['caption']) . ($v['external'] && !$playable ? '<span class="sr-only"> (opens in a new tab)</span>' : '') . '</span></a></li>';
    }
    return $html . '</ul>';
}

/** Gallery-wide totals. */
function ng_gallery_totals(): array
{
    $row = ng_try(fn () => db_row("SELECT COUNT(*) AS albums,
            COALESCE(SUM((SELECT COUNT(*) FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id WHERE gi.gallery_id = g.id AND " . ng_photo_where() . ")), 0) AS photos,
            COALESCE(SUM((SELECT COUNT(*) FROM gallery_items gi LEFT JOIN media m ON m.id = gi.media_id WHERE gi.gallery_id = g.id AND ((gi.video_url IS NOT NULL AND gi.video_url <> '') OR m.type = 'video'))), 0) AS videos
        FROM galleries g WHERE g.status = 'published'"), null);
    return ['albums' => (int) ($row['albums'] ?? 0), 'photos' => (int) ($row['photos'] ?? 0), 'videos' => (int) ($row['videos'] ?? 0)];
}

/* ============================================================================ not found */

/**
 * 404 for unknown / unpublished posts, categories, pages and albums. Delegates to the site-wide 404.php when it exists
 * and can be included from a page that already loaded includes/config.php (require_once); otherwise renders the same
 * site chrome with helpful next steps (search, latest articles / albums). Always exits.
 * $kind: post | category | page | album
 */
function ng_not_found(string $kind = 'post'): void
{
    http_response_code(404);
    $file = APP_ROOT . '/404.php';
    if (is_file($file) && preg_match('/(require|include)_once[^;]*includes\/config\.php/', (string) @file_get_contents($file))) {
        (static function (string $__f) {
            require $__f;
        })($file);
        exit;
    }
    $album = $kind === 'album';
    $titles = ['post' => 'Article Not Found', 'category' => 'Category Not Found', 'page' => 'Page Not Found', 'album' => 'Album Not Found'];
    $title = $titles[$kind] ?? 'Page Not Found';
    site_header(['title' => $title, 'description' => $album ? 'The photo album you are looking for could not be found. Browse all GIMT photo albums.' : 'The article you are looking for could not be found. Browse the latest news and articles from GIMT.',
        'active' => $album ? 'gallery' : 'blog', 'robots' => 'noindex,follow', 'canonical' => absolute_url($album ? 'gallery' : 'blog'), 'loader' => false]);
    page_hero($title, $album ? 'This album may have been renamed or unpublished' : 'This page may have moved, been renamed or is not published yet', $album ? ['Gallery' => '/gallery', 'Not Found'] : ['News & Blog' => '/blog', 'Not Found'], '',
        $album ? 'Explore our other photo albums below, or head back to the gallery.' : 'Search our news and articles, or pick one of the latest stories below.', [],
        ['highlight' => false, 'eyebrow' => 'Error 404', 'eyebrow_icon' => 'search',
         'actions' => $album ? button_link('Browse All Albums', '/gallery', 'explore') . button_link('Go to Homepage', '/', 'brochure', ['icon' => ''])
                             : ng_search_form('', null, 'nf-search') . '<div class="flex flex-wrap gap-3">' . button_link('All News & Articles', '/blog', 'explore') . button_link('Go to Homepage', '/', 'brochure', ['icon' => '']) . '</div>']);
    echo section_open(['bg' => 'light']);
    if ($album) {
        $list = ng_albums(null, 6);
        echo section_heading('Photo Albums', 'Moments from campus life, events and celebrations at GIMT.', 'Gallery', 'left', $list ? button_link('View All Albums', '/gallery', 'brochure') : '');
        echo $list ? '<div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">' . implode('', array_map(fn ($a) => ng_album_card($a), $list)) . '</div>'
            : '<div class="empty-state rounded-2xl border border-dashed border-warm-line bg-white"><span class="empty-state-icon">' . icon('images', 'h-6 w-6') . '</span><p class="mt-3 font-semibold text-brand-900">Photo albums are being prepared.</p><a href="' . e(site_url('campus')) . '" class="btn btn-secondary btn-sm mt-4">Explore the campus</a></div>';
    } else {
        $list = ng_posts([], 3);
        echo section_heading('Latest News & Articles', 'Recent stories from the GIMT campus.', 'Keep reading', 'left', $list ? button_link('All Articles', '/blog', 'brochure') : '');
        echo $list ? '<div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">' . implode('', array_map(fn ($p) => ng_post_card($p, ['show_extra' => false]), $list)) . '</div>'
            : '<div class="empty-state rounded-2xl border border-dashed border-warm-line bg-white"><span class="empty-state-icon">' . icon('newspaper', 'h-6 w-6') . '</span><p class="mt-3 font-semibold text-brand-900">News will be published here soon.</p><a href="' . e(site_url('programs')) . '" class="btn btn-secondary btn-sm mt-4">Explore Courses</a></div>';
    }
    echo section_close();
    site_footer(['cta_title' => 'Looking for Admissions Information?', 'cta_text' => 'Explore our programs or talk to an admission counsellor.',
        'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'], 'cta_secondary' => ['label' => 'Explore Courses', 'url' => '/programs', 'icon' => 'graduation-cap']]);
    exit;
}
