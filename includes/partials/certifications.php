<?php
/**
 * Certificate courses: compact course cards, the grouped course explorer and certificate-specific copy shared by
 * /certifications, /programs and the course page. Groups come from site_cert_groups() (programs.category of
 * level-Certificate programs, seed 62_certificate_courses).
 */
require_once __DIR__ . '/site_academic.php';

/** Active module (subject) counts per program id. */
function cert_module_counts(): array
{
    static $rows = null;
    return $rows ??= sa_try(fn () => array_map('intval', db_pairs("SELECT program_id, COUNT(*) FROM subjects WHERE status = 'active' GROUP BY program_id")), []);
}

/** Group meta of a certificate program (falls back to a plain "Certificate" group). */
function cert_group_meta(array $p): array
{
    $key = site_cert_group_key($p);
    return ($key !== '' ? site_cert_groups()[$key] : ['label' => 'Certificate Courses', 'icon' => 'badge-check', 'hue' => 'cert', 'blurb' => '']) + ['key' => $key];
}

/** Certificate courses per group key, in site_cert_groups() order (empty groups dropped; ungrouped under 'other'). */
function cert_by_group(array $programs): array
{
    $out = array_fill_keys(array_keys(site_cert_groups()), []);
    foreach ($programs as $p) {
        $out[site_cert_group_key($p) ?: 'other'][] = $p;
    }
    return array_filter($out);
}

/** "3 Months · 6 Modules" style facts for a certificate course; the fee only when it is published. */
function cert_facts(array $p): array
{
    $modules = cert_module_counts()[(int) $p['id']] ?? 0;
    $fee = sa_program_fee($p);
    return array_values(array_filter([
        ['clock', (string) ($p['duration_label'] ?: '')],
        $modules ? ['layers', $modules . ' module' . ($modules === 1 ? '' : 's')] : null,
        $fee !== '' ? ['wallet', $fee] : null,
    ], fn ($f) => $f && $f[1] !== ''));
}

/** One short line for a course card: the overview up to its first dash, cut at a comma or a whole word when it is still long. */
function cert_summary(string $overview, int $max = 96): string
{
    $text = rtrim(trim((preg_split('/\s+[—–]\s+/u', trim(strip_tags($overview)), 2) ?: [''])[0]), '.');
    if ($text === '') {
        return '';
    }
    if (mb_strlen($text) <= $max) {
        return $text . '.';
    }
    $text = rtrim((string) preg_replace('/\s+\S*$/u', '', mb_substr($text, 0, $max)), ' ,;');
    $comma = (int) mb_strrpos($text, ',');
    $text = $comma > $max / 2 ? mb_substr($text, 0, $comma) : $text;
    return preg_replace('/\s+(with|and|or|for|in|of|to|the|a|is|it)$/i', '', $text) . '…';
}

/**
 * Certificate course card: the course thumbnail (16:9, shown whole, nothing on top of it — when the course has one),
 * group name, title, one-line summary (cert_summary()), duration · modules · published fee, Apply Now + Details. On phones the cards of a
 * .pg-cards list become compact rows (assets/css/src/refine-programs.css).
 * $o: heading (h2|h3), summary (bool, default true), image (bool, default true).
 */
function cert_card(array $p, array $o = []): string
{
    $g = cert_group_meta($p);
    $url = site_url('programs/' . $p['slug']);
    $h = $o['heading'] ?? 'h3';
    $thumb = ($o['image'] ?? true) ? trim((string) ($p['image'] ?? '')) : '';
    $html = '<article class="cert-card' . ($thumb !== '' ? ' cert-card-has-media' : '') . '">'
        . ($thumb !== '' ? '<a href="' . e($url) . '" class="cert-card-media" tabindex="-1" aria-hidden="true"><img src="' . e(site_image($thumb)) . '" alt="" class="course-thumb" loading="lazy" decoding="async" width="640" height="360"></a>' : '')
        . '<div class="cert-card-body"><p class="cert-card-group">' . e($g['label']) . '</p>'
        . '<' . $h . ' class="cert-card-title"><a href="' . e($url) . '">' . e($p['name']) . '</a></' . $h . '>';
    if (($o['summary'] ?? true) && trim((string) $p['overview']) !== '') {
        $html .= '<p class="cert-card-text">' . e(cert_summary((string) $p['overview'])) . '</p>';
    }
    $html .= '<ul class="cert-card-meta">';
    foreach (cert_facts($p) as [$ic, $text]) {
        $html .= '<li>' . icon($ic, 'h-4 w-4') . e($text) . '</li>';
    }
    $html .= '</ul><div class="cert-card-actions">'
        . '<a href="' . e(site_url('apply?program=' . rawurlencode((string) $p['slug']))) . '" class="btn btn-outline btn-sm">Apply Now<span class="sr-only"> for ' . e($p['name']) . '</span></a>'
        . '<a href="' . e($url) . '" class="link-arrow text-[14.5px]">Details' . icon('arrow-right', 'h-4 w-4') . '<span class="sr-only"> about ' . e($p['name']) . '</span></a>'
        . '</div></div></article>';
    return $html;
}

/**
 * Course explorer for /certifications: ProgramExplorer island (group chips + search + count, ?group= / ?q= kept in the
 * URL) over cert_card()s in group order. The list starts with the first $pageSize courses ("Show all" = ?all=1 without
 * JavaScript); every course is in the HTML. The fallback has the same footprint and its chips are real links.
 */
function cert_explorer(array $courses, string $initial = 'all', int $pageSize = 8): string
{
    $groups = cert_by_group($courses);
    $categories = [['key' => 'all', 'label' => 'All courses']];
    foreach ($groups as $key => $rows) {
        if ($key !== 'other') {
            $categories[] = ['key' => $key, 'label' => site_cert_groups()[$key]['label']];
        }
    }
    $props = ['categories' => $categories, 'layout' => 'pills', 'bar' => true, 'search' => true, 'syncParam' => 'group', 'searchParam' => 'q', 'initial' => $initial, 'pageSize' => $pageSize,
        'gridClass' => 'sm:grid-cols-2', 'searchPlaceholder' => 'Search courses, e.g. Excel',
        'emptyText' => 'No courses match your search. Try another group or keyword.', 'itemLabel' => ['one' => 'course', 'many' => 'courses']];
    $chips = '';
    foreach ($categories as $c) {
        $chips .= sa_explorer_chip($c['label'], site_url('certifications' . ($c['key'] === 'all' ? '' : '?group=' . rawurlencode($c['key']))) . '#courses', $c['key'] === $initial);
    }
    $cards = '';
    $shown = 0;
    foreach (array_merge(...array_values($groups)) as $p) {
        $key = site_cert_group_key($p);
        $match = $initial === 'all' || $initial === $key;
        $shown += $match ? 1 : 0;
        $off = !$match || ($initial === 'all' && $pageSize > 0 && $shown > $pageSize);
        $search = trim($p['name'] . ' ' . $p['short_name'] . ' ' . ($p['category'] ?? '') . ' certificate course ' . strip_tags((string) $p['overview']));
        $cards .= '<div class="h-full" data-key="' . e($p['slug']) . '" data-category="' . e($key) . '" data-search="' . e($search) . '"' . ($off ? ' data-off' : '') . '>' . cert_card($p) . '</div>';
    }
    $more = $initial === 'all' && $pageSize > 0 && $shown > $pageSize ? site_url('certifications?all=1') . '#courses' : '';
    return island('ProgramExplorer', $props, sa_explorer_fallback($props, $chips, $cards, $shown, '', $more, $shown), ['eager' => true]);
}

/** Course groups as a plain link list to /certifications?group=… (title, blurb, course count) — used on /programs. */
function cert_group_list(array $courses): string
{
    $html = '<ul class="linklist">';
    foreach (cert_by_group($courses) as $key => $rows) {
        if ($key === 'other') {
            continue;
        }
        $g = site_cert_groups()[$key];
        $n = count($rows);
        $html .= '<li><a href="' . e(site_url('certifications?group=' . $key) . '#courses') . '"><span class="min-w-0 flex-1"><span class="linklist-title">' . e($g['label']) . '</span>'
            . '<span class="linklist-text">' . e($g['blurb']) . '</span></span><span class="linklist-meta">' . $n . ' course' . ($n === 1 ? '' : 's') . '</span>' . icon('arrow-right') . '</a></li>';
    }
    return $html . '</ul>';
}
