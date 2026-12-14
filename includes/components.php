<?php
/**
 * Website render helpers (public pages) — "Design v3" (deep navy + orange-red + warm greys, Plus Jakarta Sans / Inter;
 * docs/DESIGN.md). Required by
 * includes/config.php.
 *
 * Three families:
 *  1. Plain server-rendered building blocks that return HTML strings:
 *       reveal_attr(), section_open()/section_close(), button_link(), program_card(), dept_chip(), feature_tile(),
 *       stat_card(), cta_band(), overlay_card(), check_list(), glass_chip()
 *  2. Design v3 decorations + floating widgets: scribble_text()/scribble() (hand-drawn ellipse around a word),
 *       geo_shapes() (floating 2D shapes), blob() (morphing SVG blob), doodle() (original SVGs: swirl, rings, arrows …),
 *       emblem() (generic approval emblems), sticker(), ribbon_label(), pastel_card(), icon_circle(), approvals_card(),
 *       approval_card(), announcement_strip() (ticker), admission_bar(), mobile_cta_bar(), whatsapp_button(),
 *       enquiry_tab() + enquiry_modal(), back_to_top()
 *  3. React island wrappers — each renders a meaningful SEO/no-JS fallback (same layout as the component, so no layout
 *     shift) and the island placeholder: hero_slider(), program_explorer(), carousel(), testimonial_slider(),
 *     logo_marquee(), stat_counter(), typing_text(), faq_accordion(), content_tabs(), video_lightbox(), gallery_grid(),
 *     enquiry_form(), skeleton_list(), auto_scroll_cards(), progress_steps(), countdown()
 *
 * All text arguments are plain text (escaped here). Arguments documented as "HTML" must already be safe.
 * Reference + live examples: docs/WEBSITE.md and /site-kit.php (dev only).
 *
 * Tailwind keeps component classes only when it sees them literally; the helpers build some names dynamically:
 *   btn-primary btn-accent btn-orange btn-ink btn-navy btn-secondary btn-soft btn-outline btn-outline-light btn-white
 *   btn-ghost btn-sm btn-lg tint-blue tint-green tint-cyan tint-amber tint-violet tint-rose tint-navy tint-ink
 *   tint-orange tint-sky tint-aqua tint-sun tint-lavender tint-blush tint-pistachio tint-sand tint-cream
 *   pattern-dots-light pattern-grid-light dept-0 dept-1 dept-2 dept-3 dept-4 dept-5 pastel-lavender pastel-sky
 *   pastel-aqua pastel-cream pastel-sand pastel-blush pastel-pistachio pastel-sun sticker-sun sticker-sky sticker-blush
 *   sticker-lavender sticker-pistachio sticker-white stat-cards stat-rings stat-bars stat-inline stat-divided
 *   enquiry-light enquiry-dark enquiry-glass enquiry-lead enquiry-plain scribble-light scribble-ink
 */

/* ============================================================================ Building blocks */

/**
 * Scroll-reveal attributes for any element: `<div<?= reveal_attr('zoom-in', 150) ?>>`.
 * Effects: fade-up (default) | fade-in | fade-down | zoom-in | slide-left | slide-right | blur-in.
 */
function reveal_attr(string $effect = 'fade-up', int $delay = 0): string
{
    return ' data-reveal="' . e($effect) . '"' . ($delay > 0 ? ' data-reveal-delay="' . $delay . '"' : '');
}

/**
 * Open a page section (+ container). Close it with section_close().
 *
 *   echo section_open(['id' => 'programs', 'bg' => 'light', 'pattern' => true]);
 *   echo section_heading('Explore Our Programs', 'Choose from …', 'Academics', 'left', '', ['highlight' => 'Programs']);
 *   …
 *   echo section_close();
 *
 * @param array $o id, bg (white|light|surface|cream|sand|ink|navy|gradient|brand-soft|paper),
 *                 pattern (dots|grid|true), padding (normal|tight|none), class (extra classes), container (bool,
 *                 default true), label (aria-label), reveal (bool: fade the section content in)
 *                 (navy = ink band with a subtle grid since Design v2; gradient = animated ink/ember gradient)
 */
function section_open(array $o = []): string
{
    $bgKey = $o['bg'] ?? 'white';
    $bg = [
        'white' => 'bg-white',
        'light' => 'section-light',
        'surface' => 'section-surface',
        'cream' => 'section-cream',
        'sand' => 'section-sand',
        'paper' => 'bg-grid-paper',
        'ink' => 'section-ink bg-grid-ink',
        'navy' => 'section-navy bg-grid-ink',
        'gradient' => 'section-navy bg-animated-gradient',
        'brand-soft' => 'bg-gradient-to-b from-brand-50 to-white',
    ][$bgKey] ?? 'bg-white';
    $dark = in_array($bgKey, ['navy', 'gradient', 'ink'], true);
    $pattern = $o['pattern'] ?? false;
    $patternLayer = $pattern ? '<div class="pattern-layer ' . ($pattern === 'grid' ? 'pattern-grid' : 'pattern-dots') . ($dark ? '-light' : '') . ' pattern-fade animate-pattern-drift" aria-hidden="true"></div>' : '';
    $pad = ['normal' => 'section', 'tight' => 'section-tight', 'none' => ''][$o['padding'] ?? 'normal'] ?? 'section';
    $cls = trim("relative isolate $pad $bg " . ($dark ? 'on-dark ' : '') . ($o['class'] ?? ''));
    $html = '<section class="' . e($cls) . '"' . (!empty($o['id']) ? ' id="' . e($o['id']) . '"' : '') . (!empty($o['label']) ? ' aria-label="' . e($o['label']) . '"' : '') . '>' . $patternLayer;
    if ($o['container'] ?? true) {
        $html .= '<div class="container-site"' . (!empty($o['reveal']) ? reveal_attr() : '') . '>';
    }
    $GLOBALS['__section_container'][] = $o['container'] ?? true;
    return $html;
}

function section_close(): string
{
    $container = array_pop($GLOBALS['__section_container']);
    return ($container ?? true ? '</div>' : '') . '</section>';
}

/**
 * Pill button link — Design v3 CTA button system (use these consistently site-wide):
 *   button_link('Apply for Admission', '/apply', 'apply')              primary filled orange-red (#D03E16)
 *   button_link('Explore Courses', '/programs', 'explore')             secondary navy filled
 *   button_link('Download Brochure', '/programs?brochure=1', 'brochure', ['icon_left' => 'download'])   navy outline
 *   button_link('Request a Callback', '#', 'callback', ['attrs' => ['data-modal-open' => '#enquiry-modal']])  soft tint
 * Aliases: accent | orange = apply · primary | navy | ink = explore · outline = brochure · soft = callback; plus
 *          secondary (white, hairline) · outline-light (white outline on navy) · white · ghost.
 * @param array $o icon (trailing lucide name, default 'arrow-right' for apply/accent/orange/explore/primary/ink/navy, '' for none),
 *                 icon_left, size (sm|lg), magnetic (bool|float), shine (bool, light streak on hover — primary CTAs),
 *                 gleam (bool, shine + the streak crosses on its own twice, 2.4 s apart, when the button comes into view —
 *                 a few key CTAs only; not on the 'white' variant, the white streak is invisible there), attention
 *                 (bool, idle glow pulse — the single main hero CTA only), class, target, attrs (array)
 * Every .btn gets the colour-overlay sweep on hover / focus / touch (see "CTA buttons" in assets/css/src/style.css).
 */
function button_link(string $label, string $url, string $variant = 'primary', array $o = []): string
{
    $defaultIcon = in_array($variant, ['apply', 'accent', 'orange', 'explore', 'primary', 'ink', 'navy'], true) ? 'arrow-right' : '';
    $iconR = $o['icon'] ?? $defaultIcon;
    $cls = 'btn btn-' . $variant . (!empty($o['size']) ? ' btn-' . $o['size'] : '') . (!empty($o['class']) ? ' ' . $o['class'] : '');
    $attrs = '';
    foreach (($o['attrs'] ?? []) as $k => $v) {
        $attrs .= ' ' . e($k) . '="' . e($v) . '"';
    }
    if (!empty($o['target'])) {
        $attrs .= ' target="' . e($o['target']) . '"' . ($o['target'] === '_blank' ? ' rel="noopener"' : '');
    }
    return '<a href="' . e(cms_link($url)) . '" class="' . e($cls) . '"' . $attrs . '>'
        . (!empty($o['icon_left']) ? icon($o['icon_left'], 'h-4 w-4') : '') . e($label) . ($iconR ? icon($iconR, 'h-4 w-4') : '') . '</a>';
}

/** Program level code -> label. */
function program_level_label(?string $level): string
{
    return ['UG' => 'Undergraduate', 'PG' => 'Postgraduate', 'PhD' => 'Doctoral', 'Diploma' => 'Diploma', 'Certificate' => 'Certificate'][$level ?? ''] ?? (string) $level;
}

/** Space-separated filter tokens for a program (level + category), used by data-filter / ProgramExplorer. */
function program_filter_tokens(array $p): string
{
    $tokens = [strtolower((string) ($p['level'] ?? ''))];
    $cat = slugify((string) ($p['category'] ?? ''));
    if ($cat !== '') {
        $tokens[] = $cat;
    }
    if ($cat === 'computer-applications') {
        $tokens[] = 'technology';
    }
    return implode(' ', array_unique(array_filter($tokens)));
}

/** Acronym shown after a program name, e.g. "(BBA)" — only for plain acronyms not already part of the name. */
function program_title_suffix(array $p): string
{
    $short = (string) ($p['short_name'] ?? '');
    $name = (string) ($p['name'] ?? '');
    return preg_match('/^[A-Z][A-Za-z.]{1,9}$/', $short) && !str_starts_with($name, $short) && !str_contains($name, '(') ? $short : '';
}

/** Lucide icon for a program category. */
function program_icon(array $p): string
{
    return [
        'management' => 'briefcase-business', 'technology' => 'cpu', 'computer-applications' => 'laptop', 'commerce' => 'chart-column',
        'science' => 'flask-conical', 'diploma' => 'award', 'certificate' => 'badge-check',
    ][slugify((string) ($p['category'] ?? ''))] ?? 'graduation-cap';
}

/**
 * Department chip for a program row (department from site_programs(), else the category), coloured with the
 * department hue from the colour map (site_hues() / dept_hue()).
 */
function dept_chip(array $p, string $class = ''): string
{
    $label = (string) ($p['department_label'] ?? '') ?: (string) ($p['category'] ?? '') ?: program_level_label($p['level'] ?? '');
    if ($label === '') {
        return '';
    }
    return '<span class="dept-chip ' . dept_hue($p) . ($class !== '' ? ' ' . e($class) : '') . '" title="' . e($label) . '">' . e($label) . '</span>';
}

/**
 * Program card (Design v3.1): white bordered card, the course picture shown whole, department line, title, facts
 * (duration · level, fee — no ratings) and the actions. $p is a `programs` row (ideally from site_programs(), which adds
 * the department).
 * $o: reveal (effect or false), delay (ms), ribbon (override tag text; '' = none), heading (h2|h3), variant
 *     ('default' | 'landing' = centred Apply Now pill, eligibility line), summary (bool, default true), actions (bool,
 *     default true), apply_url, details_label, meta (extra facts as [icon, text] pairs).
 */
function program_card(array $p, array $o = []): string
{
    static $depts = null;
    if (!isset($p['department_label']) && isset($p['id'])) {
        $depts ??= array_column(site_programs(), null, 'id');
        if (isset($depts[$p['id']])) {
            $p += ['department_label' => $depts[$p['id']]['department_label'], 'dept_index' => $depts[$p['id']]['dept_index']];
        }
    }
    // a category that only repeats the level ("Diploma" / "Certificate") would show the same word twice
    if (strcasecmp(trim((string) ($p['category'] ?? '')), program_level_label($p['level'] ?? '')) === 0) {
        $p['category'] = '';
    }
    $variant = $o['variant'] ?? 'default';
    $url = site_url('programs/' . ($p['slug'] ?? ''));
    $apply = $o['apply_url'] ?? site_url('apply?program=' . rawurlencode((string) ($p['slug'] ?? '')));
    $ribbon = $o['ribbon'] ?? (!empty($p['is_popular']) ? 'Popular' : (!empty($p['is_featured']) && $variant === 'landing' ? 'Featured' : ''));
    $h = $o['heading'] ?? 'h3';
    $fee = isset($p['fee_per_year']) && (float) $p['fee_per_year'] > 0 ? money($p['fee_per_year']) . ' ' . ($p['fee_label'] ?? '/ Year') : '';
    $reveal = ($o['reveal'] ?? false) ? reveal_attr((string) $o['reveal'], (int) ($o['delay'] ?? 0)) : '';
    $html = '<article class="program-card group ' . dept_hue($p) . ($variant === 'landing' ? ' program-card-landing' : '') . '"' . $reveal . '>';
    // the thumbnail is a finished 16:9 graphic: nothing on top of it — the tags sit in a row under it (owner request 2026-11-10)
    $cardImg = site_image($p['image'] ?? null);
    $html .= '<a href="' . e($url) . '" class="program-card-media" tabindex="-1" aria-hidden="true">'
        . '<img src="' . e($cardImg) . '"' . site_img_attrs($cardImg, 'auto, (min-width: 1280px) 400px, (min-width: 640px) 50vw, 100vw') . ' alt="" loading="lazy" decoding="async" width="640" height="360"></a>';
    // one quiet line above the title: department (the level sits in the meta line), plus a tag only for popular programs
    $dept = trim((string) ($p['department_label'] ?? '')) ?: trim((string) ($p['category'] ?? ''));
    $html .= '<div class="program-tags"><span class="program-kicker">' . e($dept !== '' ? $dept : program_level_label($p['level'] ?? '')) . '</span>'
        . ($ribbon !== '' ? '<span class="program-ribbon">' . e($ribbon) . '</span>' : '') . '</div>';
    $html .= '<div class="program-card-body">';
    $html .= '<' . $h . ' class="program-card-title"><a href="' . e($url) . '" class="hover:text-accent-700">' . e($p['name'] ?? '') . (program_title_suffix($p) !== '' ? ' <span class="whitespace-nowrap">(' . e(program_title_suffix($p)) . ')</span>' : '') . '</a></' . $h . '>';
    $html .= '<ul class="program-meta">';
    if (!empty($p['duration_label'])) {
        $html .= '<li>' . icon('clock', '') . e($p['duration_label']) . ' · ' . e(program_level_label($p['level'] ?? '')) . '</li>';
    } else {
        $html .= '<li>' . icon('graduation-cap', '') . e(program_level_label($p['level'] ?? '')) . '</li>';
    }
    if ($fee !== '') {
        $html .= '<li>' . icon('wallet', '') . e($fee) . '</li>';
    }
    if ($variant === 'landing' && !empty($p['eligibility'])) {
        $html .= '<li class="!items-start">' . icon('graduation-cap', 'mt-0.5') . '<span class="line-clamp-2">' . e(str_limit(strip_tags((string) $p['eligibility']), 90)) . '</span></li>';
    }
    foreach ($o['meta'] ?? [] as [$metaIcon, $metaText]) {
        $html .= '<li>' . icon($metaIcon, '') . e($metaText) . '</li>';
    }
    $html .= '</ul>';
    if (($o['summary'] ?? $variant === 'default') && !empty($p['overview'])) {
        $html .= '<p class="program-card-text">' . e(str_limit(strip_tags((string) $p['overview']), 130)) . '</p>';
    }
    if ($o['actions'] ?? true) {
        $html .= '<div class="program-card-actions">'
            . ($variant === 'landing'
                ? '<a href="' . e($apply) . '" class="btn btn-accent">Apply Now<span class="sr-only"> for ' . e($p['name'] ?? '') . '</span></a>'
                : '<a href="' . e($apply) . '" class="btn btn-accent btn-sm">Apply Now<span class="sr-only"> for ' . e($p['name'] ?? '') . '</span></a>'
                  . '<a href="' . e($url) . '" class="link-arrow text-[13.5px]">' . e($o['details_label'] ?? 'Details') . icon('arrow-right', 'h-4 w-4') . '<span class="sr-only"> about ' . e($p['name'] ?? '') . '</span></a>')
            . '</div>';
    } else {
        $html .= '<div class="h-6"></div>';
    }
    $html .= '</div></article>';
    return $html;
}

/**
 * Icon feature tile ("Why Choose GIMT" cards): white card with a gradient border on hover, tinted icon tile, bold title.
 * @param array $o tint (navy|orange — default navy; subtle accents sky|aqua|sun|lavender|blush|pistachio|sand|warm;
 *                 legacy blue|green|cyan|amber|violet|rose map onto them), variant (card|compact|plain|warm), url, reveal
 *                 (effect or false), delay (ms), heading (h3|h4)
 */
function feature_tile(string $icon, string $title, string $text = '', array $o = []): string
{
    $variant = $o['variant'] ?? 'card';
    $tint = 'tint-' . ($o['tint'] ?? 'navy');
    $h = $o['heading'] ?? 'h3';
    $cls = 'feature-tile group card-lift' . ($variant === 'compact' ? ' feature-tile-compact' : '') . ($variant === 'plain' ? ' feature-tile-plain' : '') . (in_array($variant, ['white', 'warm'], true) ? ' feature-tile-warm' : '');
    $reveal = ($o['reveal'] ?? false) ? reveal_attr((string) $o['reveal'], (int) ($o['delay'] ?? 0)) : '';
    $inner = '<span class="feature-tile-icon ' . $tint . '">' . icon($icon, $variant === 'compact' ? 'h-6 w-6' : 'h-6 w-6') . '</span>'
        . '<span class="min-w-0"><' . $h . ' class="feature-tile-title">' . (!empty($o['url']) ? '<a href="' . e(cms_link($o['url'])) . '" class="stretched-link">' . e($title) . '</a>' : e($title)) . '</' . $h . '>'
        . ($text !== '' ? '<p class="feature-tile-text">' . e($text) . '</p>' : '') . '</span>';
    return '<div class="' . $cls . '"' . $reveal . '>' . $inner . '</div>';
}

/**
 * Stat card with an animated counter (vanilla data-count; server renders the final value). Bold Jakarta number.
 *   stat_card(1000, 'Students', 'users', ['suffix' => '+'])
 * @param array $o prefix, suffix, decimals, tint, dark (bool), reveal, delay
 */
function stat_card($value, string $label, string $icon = '', array $o = []): string
{
    $num = (float) $value;
    $dec = (int) ($o['decimals'] ?? (str_contains((string) $value, '.') ? strlen(substr(strrchr((string) $value, '.'), 1)) : 0));
    $shown = ($o['prefix'] ?? '') . number_format($num, $dec) . ($o['suffix'] ?? '');
    $reveal = ($o['reveal'] ?? false) ? reveal_attr((string) $o['reveal'], (int) ($o['delay'] ?? 0)) : '';
    return '<div class="stat-card' . (!empty($o['dark']) ? ' stat-card-dark' : '') . '"' . $reveal . '>'
        . ($icon !== '' ? '<span class="stat-card-icon tint-' . e($o['tint'] ?? 'navy') . '">' . icon($icon, 'h-6 w-6') . '</span>' : '')
        . '<span><span class="stat-card-value" data-count="' . e((string) $num) . '"' . (isset($o['prefix']) ? ' data-prefix="' . e($o['prefix']) . '"' : '') . (isset($o['suffix']) ? ' data-suffix="' . e($o['suffix']) . '"' : '') . ($dec ? ' data-decimals="' . $dec . '"' : '') . '>' . e($shown) . '</span>'
        . '<span class="stat-card-label">' . e($label) . '</span></span></div>';
}

/**
 * Call-to-action band: navy mesh rounded card with a grid, geometric shapes, a morphing blob and a photo fading in from
 * the right, sitting on the warm-grey footer backdrop (the footer renders it by default).
 *   echo cta_band(['title' => 'Ready to Build a Brighter Future?', 'text' => '…', 'highlight' => 'Future',
 *                  'primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
 *                  'secondary' => ['label' => 'Download Brochure', 'url' => '/programs?brochure=1', 'icon' => 'download']]);
 * @param array $o title, text, primary, secondary, image (path), eyebrow, compact (bool), highlight (word to circle),
 *                 gold (phrase of the title to mark with the yellow-gold highlight instead — never both), shell (bool,
 *                 default true — cream backdrop wrapper; false = just the card, e.g. inside a section)
 */
function cta_band(array $o = []): string
{
    $img = site_image($o['image'] ?? 'assets/images/site/graduation.jpg');
    $title = (string) ($o['title'] ?? 'Ready to Build a Brighter Future?');
    $card = '<div class="cta-band-card"' . reveal_attr('fade-up') . '>';
    // intrinsic size of the bundled default (990×375) so the browser reserves the box (no CLS); uploads keep their ratio via CSS
    [$iw, $ih] = cta_band_image_size((string) ($o['image'] ?? 'assets/images/site/graduation.jpg'));
    $card .= '<img src="' . e($img) . '" alt="" class="cta-band-media" loading="lazy" decoding="async" width="' . $iw . '" height="' . $ih . '"><div class="cta-band-bg"></div>';
    $card .= '<div class="relative flex flex-col items-start gap-7 px-6 ' . (!empty($o['compact']) ? 'py-9' : 'py-10 sm:px-12 sm:py-14') . ' md:max-w-[62%]">';
    $card .= '<div>' . (!empty($o['eyebrow']) ? '<p class="eyebrow mb-3 !text-accent-300">' . e($o['eyebrow']) . '</p>' : '')
        . '<h2 class="cta-band-title">' . (!empty($o['gold']) ? gold_text($title, (string) $o['gold']) : scribble_text($title, !empty($o['highlight']) ? (string) $o['highlight'] : false, 'orange')) . '</h2>'
        . (($o['text'] ?? '') !== '' ? '<p class="mt-3 max-w-xl text-white/75">' . e($o['text']) . '</p>' : '') . '</div>';
    $card .= '<div class="flex flex-wrap gap-3">';
    if (!empty($o['primary'])) {
        $card .= button_link($o['primary']['label'], $o['primary']['url'], 'apply', ['size' => 'lg', 'icon' => $o['primary']['icon'] ?? 'arrow-right']);
    }
    if (!empty($o['secondary'])) {
        $card .= button_link($o['secondary']['label'], $o['secondary']['url'], 'outline-light', ['size' => 'lg', 'icon' => '', 'icon_left' => $o['secondary']['icon'] ?? null]);
    }
    $card .= '</div></div></div>';
    if (($o['shell'] ?? true) === false) {
        return '<div class="cta-band">' . $card . '</div>';
    }
    return '<section class="cta-band cta-band-shell" aria-label="' . e($title) . '"><div class="container-site">' . $card . '</div></section>';
}

/** Intrinsic [width, height] of a local CTA band image (cached per request; 990×375 when it cannot be read). */
function cta_band_image_size(string $path): array
{
    static $cache = [];
    if (!isset($cache[$path])) {
        $cache[$path] = [990, 375];
        $file = str_starts_with($path, 'assets/') ? APP_ROOT . '/' . $path : null;
        if ($file && !str_contains($path, '..') && is_file($file) && ($size = @getimagesize($file)) && $size[0] > 0 && $size[1] > 0) {
            $cache[$path] = [(int) $size[0], (int) $size[1]];
        }
    }
    return $cache[$path];
}

/** Image card with ink fade, bold Jakarta title, text and a white pill link (Campus Life / Placements / News & Events). */
function overlay_card(string $title, string $text, string $url, string $image, string $linkLabel = 'Explore More', array $o = []): string
{
    $reveal = ($o['reveal'] ?? false) ? reveal_attr((string) $o['reveal'], (int) ($o['delay'] ?? 0)) : '';
    return '<article class="overlay-card group"' . $reveal . '><img src="' . e(site_image($image)) . '" alt="" loading="lazy" decoding="async">'
        . '<h3 class="overlay-card-title">' . e($title) . '</h3><p class="overlay-card-text">' . e($text) . '</p>'
        . '<a href="' . e(cms_link($url)) . '" class="overlay-card-link stretched-link">' . e($linkLabel) . icon('arrow-right', 'h-4 w-4') . '</a></article>';
}

/** Bulleted list with orange check icons. */
function check_list(array $items, string $class = ''): string
{
    $html = '<ul class="check-list ' . e($class) . '">';
    foreach ($items as $item) {
        $html .= '<li>' . icon('circle-check', '') . '<span>' . e($item) . '</span></li>';
    }
    return $html . '</ul>';
}

/** Small chip (icon + label) for use over images or on light heroes. $variant: dark | light | white. */
function glass_chip(string $icon, string $label, string $variant = 'dark', string $class = ''): string
{
    $cls = ['dark' => 'glass-dark', 'light' => 'glass-light', 'white' => 'bg-white text-brand-900 shadow-soft'][$variant] ?? 'glass-dark';
    return '<span class="inline-flex items-center gap-2.5 rounded-full py-1.5 pl-1.5 pr-4 text-[13px] font-semibold ' . $cls . ' ' . e($class) . '">'
        . '<span class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-accent-600 text-white">' . icon($icon, 'h-4 w-4') . '</span>' . e($label) . '</span>';
}

/* ============================================================================ Design v2 decorations */

/**
 * Hand-drawn orange-red ellipse around a word (inline span + SVG; draws in when scrolled into view, static for reduced
 * motion / no JS). $tone: orange (default) | light (lighter orange, for navy bands) | ink (navy).
 *   <h2 class="section-title">Top <?= scribble('Programs') ?></h2>
 */
function scribble(string $word, string $tone = 'orange'): string
{
    // Design v3.1: the hand-drawn ellipse became a plain word in the accent colour (one highlight style site-wide)
    return '<span class="hl' . ($tone === 'light' ? ' hl-light' : '') . '">' . e($word) . '</span>';
}

/**
 * Escape $text and circle one word/phrase of it with scribble(). $highlight: string (case-insensitive match; first
 * occurrence), null = the last word of 3+ letters, false = no scribble.
 */
function scribble_text(string $text, $highlight = null, string $tone = 'orange'): string
{
    if ($highlight === false || $highlight === '') {
        return e($text);
    }
    if ($highlight === null) {
        if (!preg_match('/([\p{L}][\p{L}\'’&.-]{2,})[^\p{L}]*$/u', $text, $m)) {
            return e($text);
        }
        $highlight = $m[1];
        $pos = mb_strrpos($text, $highlight);
    } else {
        $pos = mb_stripos($text, (string) $highlight);
    }
    if ($pos === false) {
        return e($text);
    }
    $len = mb_strlen((string) $highlight);
    $before = mb_substr($text, 0, $pos);
    $after = mb_substr($text, $pos + $len);
    // punctuation touching the circled word ("(CSE)", "Programs.") stays on its line: one no-wrap group, which the
    // text-reveal line splitter also measures as a single token
    preg_match('/[(\[“"‘\'¿¡]*$/u', $before, $lead);
    preg_match('/^[)\]”"’\'.,!?:;…]*/u', $after, $trail);
    $lead = $lead[0] ?? '';
    $trail = $trail[0] ?? '';
    $mark = scribble(mb_substr($text, $pos, $len), $tone);
    if ($lead === '' && $trail === '') {
        return e($before) . $mark . e($after);
    }
    return e(mb_substr($before, 0, mb_strlen($before) - mb_strlen($lead))) . '<span class="whitespace-nowrap">' . e($lead) . $mark . e($trail) . '</span>' . e(mb_substr($after, mb_strlen($trail)));
}

/**
 * Yellow-gold highlight (Design v3 addition, client request 2026-10-13 — docs/DESIGN.md / docs/WEBSITE.md §0). Use
 * sparingly (max ~1–2 per screen), never on body paragraphs, never together with a scribble on the same heading. Text
 * on gold is always navy (also in the dark theme).
 *   gold_highlight('Free Counselling')                       marker band behind the phrase (drawn in on reveal)
 *   gold_highlight('Most Popular', ['variant' => 'pill'])     solid gold pill label (data-driven tags only)
 *   gold_highlight('up to 40%', ['variant' => 'soft'])        gold text + soft gold underline, for navy / dark bands
 * React twin: frontend/site/lib/GoldMark.tsx (<GoldMark>, goldText()) renders identical markup.
 * @param array $o variant (marker|pill|soft), draw (bool, default true: marker draws in left → right when it scrolls
 *                 into view; static under reduced motion / automation / print), tall (bool: full-height marker for
 *                 small text), icon (pill: lucide name before the text), size (pill: 'lg'), class, tag (span|mark)
 */
function gold_highlight(string $text, array $o = []): string
{
    $text = trim($text);
    if ($text === '') {
        return '';
    }
    $variant = in_array($o['variant'] ?? 'marker', ['marker', 'pill', 'soft'], true) ? ($o['variant'] ?? 'marker') : 'marker';
    $tag = ($o['tag'] ?? 'span') === 'mark' ? 'mark' : 'span';
    $extra = !empty($o['class']) ? ' ' . e($o['class']) : '';
    if ($variant === 'pill') {
        return '<' . $tag . ' class="pill-gold' . (($o['size'] ?? '') === 'lg' ? ' pill-gold-lg' : '') . $extra . '">' . (!empty($o['icon']) ? icon((string) $o['icon'], '') : '') . e($text) . '</' . $tag . '>';
    }
    if ($variant === 'soft') {
        return '<' . $tag . ' class="hl-gold-soft' . $extra . '">' . e($text) . '</' . $tag . '>';
    }
    // Design v3.1: the yellow marker became the same accent-coloured text as scribble()
    return '<' . $tag . ' class="hl' . $extra . '">' . e($text) . '</' . $tag . '>';
}

/**
 * Escape $text and gold-highlight one phrase of it (first case-insensitive match). $phrase null = the part written in
 * [square brackets] (admin-editable titles such as "Get [Free Counselling]"; the brackets are removed), false/'' = none.
 *   echo '<h2 class="section-title">' . gold_text('Scholarships up to 40%', 'up to 40%') . '</h2>';
 */
function gold_text(string $text, $phrase = null, array $o = []): string
{
    if ($phrase === null) {
        if (!preg_match('/\[([^\[\]]+)\]/u', $text, $m)) {
            return e($text);
        }
        $text = str_replace($m[0], $m[1], $text);
        $phrase = $m[1];
    }
    $text = str_replace(['[', ']'], '', $text);
    if ($phrase === false || trim((string) $phrase) === '') {
        return e($text);
    }
    $pos = mb_stripos($text, (string) $phrase);
    if ($pos === false) {
        return e($text);
    }
    $len = mb_strlen((string) $phrase);
    return e(mb_substr($text, 0, $pos)) . gold_highlight(mb_substr($text, $pos, $len), $o) . e(mb_substr($text, $pos + $len));
}

/**
 * Original Design v2 doodle, inlined from assets/images/site/doodles/{name}.svg (uses currentColor — set a text
 * colour and a size on the wrapper). Names: sparkle, sparkle-outline, star-outline, arrow-loop, arrow-curve-down,
 * burst, squiggle, swirl, rings, scribble-ellipse, emblem-* (see emblem()).
 *   <span class="doodle twinkle h-8 w-8 text-accent-600"><?= doodle('sparkle') ?></span>
 */
function doodle(string $name, string $class = ''): string
{
    static $cache = [];
    if (!preg_match('/^[a-z0-9-]+$/', $name)) {
        return '';
    }
    if (!array_key_exists($name, $cache)) {
        $file = APP_ROOT . '/assets/images/site/doodles/' . $name . '.svg';
        $cache[$name] = is_file($file) ? trim((string) file_get_contents($file)) : '';
    }
    $svg = $cache[$name];
    if ($svg === '' || $class === '') {
        return $svg;
    }
    return preg_replace('/^<svg /', '<svg class="' . e($class) . '" ', $svg, 1);
}

/** Generic approval / accreditation emblem (original artwork, not a real logo): seal | laurel | shield | pillars | globe | book | medal. */
function emblem(string $name, string $class = ''): string
{
    $name = in_array($name, ['seal', 'laurel', 'shield', 'pillars', 'globe', 'book', 'medal'], true) ? $name : 'seal';
    return doodle('emblem-' . $name, $class);
}

/**
 * Rotated sticker tag ("Learn · Grow · Succeed", "Thriving Mindset").
 * @param array $o color (sun|sky|blush|lavender|pistachio|white, default sun), rotate (deg, default -10), wiggle (bool,
 *                 gentle sway), size (sm|md), class, icon (lucide name before the text)
 */
function sticker(string $text, array $o = []): string
{
    return ''; // Design v3.1: rotated sticker tags are retired (they repeated text that is already on the page)
}

/** Red ribbon tab for the top edge of a card (the card needs position: relative). */
function ribbon_label(string $text): string
{
    return '<span class="ribbon-label"><span>' . e($text) . '</span></span>';
}

/**
 * Pastel card with a white pill button (Design v2 "institution" cards) — optional photo bottom-right.
 * @param array $o color (lavender|sky|aqua|cream|sand|blush|pistachio|sun), button ['label', 'url'], image (path),
 *                 ribbon (text), class, reveal, delay, heading (h3)
 */
function pastel_card(string $title, string $text = '', array $o = []): string
{
    $color = in_array($o['color'] ?? 'lavender', ['lavender', 'sky', 'aqua', 'cream', 'sand', 'blush', 'pistachio', 'sun'], true) ? ($o['color'] ?? 'lavender') : 'lavender';
    $h = $o['heading'] ?? 'h3';
    $reveal = ($o['reveal'] ?? false) ? reveal_attr((string) $o['reveal'], (int) ($o['delay'] ?? 0)) : '';
    $html = '<article class="pastel-card pastel-' . $color . ' card-lift' . (!empty($o['class']) ? ' ' . e($o['class']) : '') . '"' . $reveal . '>';
    if (!empty($o['ribbon'])) {
        $html .= '<span class="absolute right-6 top-0">' . str_replace('ribbon-label', 'ribbon-label !left-auto !right-0 !translate-x-0', ribbon_label((string) $o['ribbon'])) . '</span>';
    }
    if (!empty($o['image'])) {
        $html .= '<img src="' . e(site_image($o['image'])) . '" alt="" class="pastel-card-img" loading="lazy" decoding="async">';
    }
    $html .= '<' . $h . ' class="pastel-card-title relative">' . e($title) . '</' . $h . '>';
    if ($text !== '') {
        $html .= '<p class="pastel-card-text relative">' . e($text) . '</p>';
    }
    if (!empty($o['button'])) {
        $html .= '<a href="' . e(cms_link($o['button']['url'] ?? '#')) . '" class="btn btn-white btn-sm relative">' . e($o['button']['label'] ?? 'Learn more') . icon('arrow-right', 'h-4 w-4') . '</a>';
    }
    return $html . '</article>';
}

/** Coloured icon circle (pastel background + ink icon). $tint: sky|aqua|sun|lavender|blush|pistachio|sand|cream|ink|orange. */
function icon_circle(string $icon, string $tint = 'sky', string $class = ''): string
{
    return '<span class="icon-circle tint-' . e($tint) . ($class !== '' ? ' ' . e($class) : '') . '">' . icon($icon, 'h-6 w-6') . '</span>';
}

/**
 * White approvals / affiliations card with generic emblems (data: site_approvals()). Returns '' when empty.
 * @param array|null $items [['title', 'icon'], …]
 */
function approvals_card(?array $items = null, string $class = ''): string
{
    $items ??= site_approvals();
    if (!$items) {
        return '';
    }
    $html = '<div class="approvals-card' . ($class !== '' ? ' ' . e($class) : '') . '" role="list" aria-label="Approvals and affiliations">';
    foreach ($items as $a) {
        $html .= '<span class="approval-item" role="listitem"><span class="approval-emblem">' . emblem((string) ($a['icon'] ?? 'seal')) . '</span><span class="max-w-[9.5rem]">' . e($a['title']) . '</span></span>';
    }
    return $html . '</div>';
}

/** Approval card for carousels: red ribbon label, white emblem tile, caption. $a = ['label', 'title', 'text', 'icon']. */
function approval_card(array $a): string
{
    return '<article class="approval-card">' . ribbon_label((string) ($a['label'] ?? $a['title'])) . '<span class="approval-card-tile">' . emblem((string) ($a['icon'] ?? 'seal')) . '</span>'
        . '<p class="approval-card-text">' . e(($a['text'] ?? '') !== '' ? $a['text'] : $a['title']) . '</p></article>';
}

/**
 * Thin scrolling announcement strip (orange text on a light bar). Items: site_announcement_items() by default.
 * @param array $o links (HTML shown on the right from lg, e.g. portal logins), speed (px/s, default 40)
 */
function announcement_strip(?array $items = null, array $o = []): string
{
    $items ??= site_announcement_items();
    if (!$items) {
        return '';
    }
    $one = '';
    foreach ($items as $it) {
        $text = e($it['text']);
        $one .= '<span class="announce-item">' . (!empty($it['url']) ? '<a href="' . e($it['url']) . '">' . $text . '</a>' : $text) . '</span>';
    }
    // repeat short lists so the loop is always wider than the viewport
    $reps = max(1, (int) ceil(6 / count($items)));
    $group = str_repeat($one, $reps);
    // the ticker has its own clipped + faded area that ends before the pause button and the (lg+) static links
    return '<div class="announce-strip" role="region" aria-label="Announcements" data-marquee-host><div class="announce-ticker"><div class="marquee" data-marquee="' . (int) ($o['speed'] ?? 40) . '"><div class="marquee-track"><div class="marquee-group">' . $group . '</div></div></div></div>'
        . '<button type="button" class="announce-toggle" data-marquee-toggle aria-pressed="false" aria-label="Pause announcements">' . icon('pause', 'h-3 w-3') . '</button>'
        . (!empty($o['links']) ? '<div class="announce-links">' . $o['links'] . '</div>' : '') . '</div>';
}

/**
 * Top bar above the header (Design v3.1, owner request 2026-12-13: purple bar with icon buttons).
 * Left (lg+): phone, WhatsApp, e-mail (xl+) and the admission notice as a badge (setting admission_bar_text, else
 * admissions_open_text). Right: the CMS announcements (topbar / ticker) or the strip text of the settings — more than one
 * line rotates every 7 s with a pause button (core/header.ts, static under reduced motion) — the social profiles that are
 * really set in the settings, and the theme button. Below lg the bar is one line: the admission notice, then the notices.
 * @param array $o full (bool: contact buttons, social links, theme), items (override, like site_announcement_items())
 */
function topbar(array $o = []): string
{
    $full = $o['full'] ?? true;
    $session = trim((string) setting('admission_bar_text', '')) ?: trim((string) setting('admissions_open_text', 'Admissions Open for 2026-27'));
    $items = $session !== '' ? [['text' => $session, 'url' => site_url('admissions-open'), 'narrow' => $full]] : [];
    foreach ((array) ($o['items'] ?? site_announcement_items()) as $it) {
        // the admission line is already there: skip other "Admission(s) Open …" lines and the phone line of the strip text
        // (shown as a button); announcements published in the CMS always show
        if ($items && empty($it['cms']) && preg_match('/^(admissions?\s+open|talk to an admission)/i', (string) $it['text'])) {
            continue;
        }
        $items[] = $it;
    }
    if (!$items) {
        return '';
    }
    $h = '<div class="topbar no-print" role="region" aria-label="Contact and notices"><div class="container-site topbar-in">';
    if ($full) {
        $phone = trim((string) setting('phone', ''));
        $email = trim((string) setting('email', ''));
        $wa = site_whatsapp_url();
        $h .= '<div class="topbar-contact">'
            . ($phone !== '' ? '<a href="' . e(site_tel($phone)) . '" class="topbar-pill">' . icon('phone', 'h-4 w-4') . e($phone) . '</a>' : '')
            . ($wa ? '<a href="' . e($wa) . '" class="topbar-pill topbar-wa" target="_blank" rel="noopener">' . icon('whatsapp-brand', 'h-4 w-4') . 'WhatsApp<span class="sr-only"> (opens in a new tab)</span></a>' : '')
            . ($email !== '' ? '<a href="mailto:' . e($email) . '" class="topbar-mail">' . icon('mail', 'h-4 w-4') . e($email) . '</a>' : '')
            . ($session !== '' ? '<a href="' . e(site_url('admissions-open')) . '" class="topbar-pill topbar-badge">' . icon('graduation-cap', 'h-4 w-4') . e($session) . '</a>' : '')
            . '</div>';
    }
    $others = count(array_filter($items, fn ($it) => empty($it['narrow'])));   // notices shown from lg, where the admission line is the badge
    $h .= '<div class="topbar-news' . ($others ? '' : ' lg:hidden') . '">' . icon('megaphone', 'topbar-news-icon h-4 w-4') . '<div class="topbar-ticker" data-ticker>';
    $wideFirst = $full && $session !== '';   // lg+: the admission line is the badge, so the first notice opens the ticker
    foreach (array_values($items) as $i => $it) {
        $cls = trim(($i === 0 ? 'is-active' : '') . (!empty($it['narrow']) ? ' topbar-narrow' : '') . ($wideFirst && $i === 1 ? ' topbar-first' : ''));
        $h .= '<span data-ticker-item' . ($cls !== '' ? ' class="' . $cls . '"' : '') . '>' . (!empty($it['url']) ? '<a href="' . e($it['url']) . '">' . e($it['text']) . '</a>' : e($it['text'])) . '</span>';
    }
    $h .= '</div>';
    if (count($items) > 1) {
        $h .= '<button type="button" class="topbar-pause' . ($others > 1 ? '' : ' lg:hidden') . '" data-ticker-toggle aria-pressed="false" aria-label="Pause the notices">' . icon('pause', 'h-3 w-3') . '</button>';
    }
    $h .= '</div>';
    if ($full) {
        $labels = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x-twitter' => 'X'];
        $tools = '';
        foreach (social_links() as $k => $url) {
            $tools .= '<a href="' . e($url) . '" class="topbar-social is-' . e($k) . '" target="_blank" rel="noopener" aria-label="GIMT on ' . e($labels[$k] ?? ucfirst($k)) . ' (opens in a new tab)">' . icon($k, 'h-3.5 w-3.5') . '</a>';
        }
        $tools .= function_exists('site_theme_toggle') ? site_theme_toggle(['variant' => 'cycle', 'class' => 'topbar-theme']) : '';
        $h .= $tools !== '' ? '<div class="topbar-tools' . ($others ? '' : ' ml-auto') . '">' . $tools . '</div>' : '';
    }
    return $h . '</div></div>';
}

/**
 * Dismissible admission notification bar (orange-red) — e.g. "Admissions Open 2026-27 · Rolling admissions" + Apply Now.
 * Dismissal is remembered per message in localStorage (core/widgets.ts [data-dismiss]). Returns '' without text.
 * @param array $o text (default setting admission_bar_text, else admissions_open_text + real deadline), cta
 *                 ['label', 'url'], key (storage key, default derived from the text)
 */
function admission_bar(array $o = []): string
{
    $text = trim((string) ($o['text'] ?? setting('admission_bar_text', '')));
    if ($text === '') {
        $deadline = site_admissions_deadline();
        $text = (string) setting('admissions_open_text', 'Admissions Open for 2026-27') . ($deadline ? ' · Last date to apply: ' . date('d M Y', $deadline) : '');
    }
    if ($text === '') {
        return '';
    }
    $cta = $o['cta'] ?? ['label' => setting('header_cta_text', 'Apply Now'), 'url' => setting('header_cta_url', '/apply')];
    $key = 'gimt.bar.' . substr(md5($text), 0, 8);
    return '<div class="admission-bar" role="region" aria-label="Admission notice" data-dismiss="' . e($key) . '">'
        . '<span>' . e($text) . '</span>'
        . (!empty($cta['url']) ? '<a class="admission-bar-cta" href="' . e(cms_link($cta['url'])) . '">' . e($cta['label'] ?? 'Apply Now') . icon('arrow-right', 'h-3.5 w-3.5') . '</a>' : '')
        . '<button type="button" class="admission-bar-close" data-dismiss-close aria-label="Dismiss admission notice">' . icon('x', 'h-4 w-4') . '</button></div>';
}

/**
 * Floating 2D geometric shapes (rings, dots grid, squares, plus, half-circle) for hero / band compositions — absolute
 * positioned, drifting slowly (static for reduced motion). $preset: hero | hero-text (no photo: nothing near the
 * breadcrumb row) | band | card. Parent must be relative.
 */
function geo_shapes(string $preset = 'hero', string $class = ''): string
{
    return ''; // Design v3.1: floating shapes are retired (docs/UI-UX-GUIDE.md: nothing decorative may compete with content)
}

/**
 * Slow morphing SVG blob (SMIL path morph, 22s loop; paused in static mode / reduced motion by core/motion.ts).
 * @param string $class positioning/size classes (e.g. 'right-0 top-0 h-[420px] w-[420px]')
 * @param string $tone  flame (orange-red → transparent) | navy | warm
 */
function blob(string $class = '', string $tone = 'flame'): string
{
    return ''; // Design v3.1: retired
}

/**
 * Floating round WhatsApp button (alternative to the vertical "Chat" tab). '' when no whatsapp_number is set.
 */
function whatsapp_button(string $text = 'Hello GIMT, I would like to know more about admissions.'): string
{
    $url = site_whatsapp_url($text);
    return $url ? '<a href="' . e($url) . '" target="_blank" rel="noopener" class="wa-fab no-print" aria-label="Chat with us on WhatsApp (opens in a new tab)">' . icon('whatsapp-brand', '') . '</a>' : '';
}

/**
 * Inline WhatsApp CTA button (`.btn-whatsapp`: soft green tint, official glyph in a #25D366 circle, darker-green colour
 * overlay on hover/focus). '' when no whatsapp_number is set.
 *   echo whatsapp_cta('Chat with us on WhatsApp', 'Hello GIMT, I would like to know about the MBA program.', ['size' => 'lg']);
 * @param array $o size (sm|lg), class
 */
function whatsapp_cta(string $label = 'Chat with us on WhatsApp', string $text = 'Hello GIMT, I would like to know more about admissions.', array $o = []): string
{
    $url = site_whatsapp_url($text);
    if (!$url) {
        return '';
    }
    $size = in_array($o['size'] ?? '', ['sm', 'lg'], true) ? ' btn-' . $o['size'] : '';
    return '<a href="' . e($url) . '" target="_blank" rel="noopener" class="btn btn-whatsapp' . $size . (!empty($o['class']) ? ' ' . e($o['class']) : '') . '" aria-label="' . e($label) . ' (opens in a new tab)">'
        . '<span class="btn-wa-icon" aria-hidden="true">' . icon('whatsapp-brand', '') . '</span>' . e($label) . '</a>';
}

/**
 * Sticky admission enquiry CTA (desktop vertical side tab on the left edge) that opens the enquiry modal rendered by
 * enquiry_modal(). Rendered by site_footer() unless 'enquiry_tab' => false.
 * Between 1024 and 1535 px the page gutter is only ~32 px, so the tab rests as a slim 24 px strip (text only, icon
 * hidden) that never covers content, and slides out to full size on hover / keyboard focus. From 1536 px it is full size.
 */
function enquiry_tab(string $label = 'Enquire Now', string $modalId = 'enquiry-modal'): string
{
    return '<button type="button" class="enquiry-tab no-print" data-modal-open="#' . e($modalId) . '" aria-haspopup="dialog" title="' . e($label) . '">'
        . '<span class="enquiry-tab-icon">' . icon('message-circle', 'h-5 w-5') . '</span><span class="enquiry-tab-text">' . e($label) . '</span></button>';
}

/** Name of the session admissions are open for ("2026-27"): admissions_open session, else the current one. Cached. */
function site_admission_session_name(): string
{
    static $name = null;
    if ($name === null) {
        $name = '';
        try {
            $row = db_row('SELECT name FROM academic_sessions WHERE admissions_open = 1 ORDER BY is_current DESC, start_date DESC LIMIT 1')
                ?: db_row('SELECT name FROM academic_sessions WHERE is_current = 1 LIMIT 1');
            $name = (string) ($row['name'] ?? '');
        } catch (Throwable $e) {
            $name = '';
        }
    }
    return $name;
}

/**
 * Photo of the enquiry popup: setting enquiry_modal_image (admin upload, Settings › Website › Enquiry popup), else the
 * bundled default (assets/images/site/popup-counsellor.webp — a transparent cut-out of a smiling counsellor, 640×544;
 * client request 2026-10-26).
 * A PNG / WebP upload with an alpha channel is treated as a cut-out (it stands on the gold blob without a frame);
 * anything else is shown in the rounded arch frame (object-cover, face kept in view).
 * @return array{src: string, webp: ?string, cutout: bool, width: int, height: int}
 */
function enquiry_popup_image(): array
{
    static $img = null;
    if ($img !== null) {
        return $img;
    }
    $path = trim((string) setting('enquiry_modal_image', ''));
    $file = $path === '' ? '' : APP_ROOT . '/' . ltrim(str_starts_with($path, 'assets/') ? $path : 'assets/uploads/' . ltrim($path, '/'), '/');
    if ($path === '' || str_contains($path, '..') || !is_file($file)) {
        return $img = ['src' => asset('assets/images/site/popup-counsellor.webp'), 'webp' => null, 'cutout' => true, 'width' => 640, 'height' => 544];
    }
    $size = @getimagesize($file) ?: [0, 0];
    $src = site_image($path);
    // resized WebP copies of the upload (app/upload.php) as the <source>; the photo only loads when the popup opens
    $copies = function_exists('site_image_variants') ? site_image_variants($src) : null;
    return $img = ['src' => $src, 'webp' => $copies['srcset'] ?? null, 'sizes' => $copies ? '(min-width: 640px) 320px, 360px' : null,
        'cutout' => enquiry_image_has_alpha($file), 'width' => (int) $size[0], 'height' => (int) $size[1]];
}

/** True when a PNG / WebP file declares an alpha channel (transparent cut-out photo). Reads the file header only. */
function enquiry_image_has_alpha(string $file): bool
{
    $h = @file_get_contents($file, false, null, 0, 64);
    if (!is_string($h) || strlen($h) < 30) {
        return false;
    }
    if (str_starts_with($h, "\x89PNG")) {
        $type = ord($h[25]); // IHDR colour type: 4 grey + alpha, 6 RGBA, 3 palette (transparent with a tRNS chunk)
        return $type === 4 || $type === 6 || ($type === 3 && str_contains((string) @file_get_contents($file, false, null, 0, 8192), 'tRNS'));
    }
    if (str_starts_with($h, 'RIFF') && substr($h, 8, 4) === 'WEBP') {
        $chunk = substr($h, 12, 4);
        if ($chunk === 'VP8X') {
            return (ord($h[20]) & 0x10) === 0x10; // ALPHA flag
        }
        if ($chunk === 'VP8L') {
            return (ord($h[24]) & 0x10) === 0x10; // alpha_is_used bit of the lossless header
        }
    }
    return false;
}

/**
 * Premium two-panel enquiry popup (client request 2026-10-13; docs/DESIGN.md "attractive enquiry popup"): LEFT (a top
 * strip on phones) a smiling student over a big yellow-gold blob with orange-red accents and doodles, an "Admissions Open
 * <session>" ribbon and white trust chips (generic service wording + the real merit-scholarship maximum); RIGHT a white
 * form panel — heading with a gold marker phrase, the EnquiryForm (international phone, form token, captcha, dedupe,
 * consent, success state, dataLayer event — all from the forms platform), red submit button and a privacy line.
 * Rendered by the footer (Enquire Now tab, "Request a Callback" triggers = any [data-modal-open="#enquiry-modal"], the
 * homepage auto-open) and by landing pages (#lead-modal with the program preselected). Vanilla data-modal: role=dialog,
 * aria-labelledby, focus trap, Esc, focus return and scroll lock (core/overlays.ts); auto-open rules: core/popup.ts.
 * Settings (Settings › Website › Enquiry popup): enquiry_modal_image, enquiry_popup_title ("Get [Free Counselling]" —
 * the [bracketed] words get the gold marker), enquiry_popup_ribbon ({session} = admission session), enquiry_popup_auto,
 * enquiry_popup_delay. The card always stays light, also in the dark theme (.light-scope).
 * @param array $o id, title, subtitle, ribbon, submit, source (hidden source value), program (preselected program id), consent
 *                 (consent checkbox text — campaign landings pass their own, the same as their hero form),
 *                 auto (int seconds: open automatically on this page after that delay — see core/popup.ts; 0 = never)
 */
function enquiry_modal(array $o = []): string
{
    $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) ($o['id'] ?? 'enquiry-modal')) ?: 'enquiry-modal';
    $session = site_admission_session_name();
    $title = trim((string) ($o['title'] ?? '')) ?: (trim((string) setting('enquiry_popup_title', '')) ?: 'Get [Free Counselling]');
    $plainTitle = trim(str_replace(['[', ']'], '', $title));
    $ribbon = (string) ($o['ribbon'] ?? (trim((string) setting('enquiry_popup_ribbon', '')) ?: 'Admissions Open {session}'));
    $ribbon = trim((string) preg_replace('/\s+/', ' ', str_replace('{session}', $session, $ribbon)));
    $subtitle = (string) ($o['subtitle'] ?? 'Share your details — our admission counsellor will call you within one working day.');
    $maxSch = site_max_scholarship();
    $chips = [
        ['user-round-check', 'Free expert counselling'],
        ['award', $maxSch ? 'Scholarships up to ' . $maxSch . '%' : 'Scholarships for eligible students'],
        ['phone', 'Callback within one working day'],
    ];
    $img = enquiry_popup_image();
    $options = site_program_select_options();
    $form = enquiry_form([
        'endpoint' => base_url('api/public/enquiry'), 'theme' => 'plain', 'compact' => true, 'captureUtm' => true,
        'submitLabel' => $o['submit'] ?? 'Get Free Counselling', 'hidden' => ['source' => (string) ($o['source'] ?? 'website'), 'form' => 'enquiry-popup'],
        'successTitle' => 'Thank you!', 'successMessage' => 'Our admission counsellor will call you within one working day.',
        'consent' => (string) ($o['consent'] ?? 'I agree to be contacted by GIMT about admissions by phone, SMS, email or WhatsApp.'),
        'fields' => [
            ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'maxLength' => 150, 'autocomplete' => 'name'],
            ['name' => 'phone', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'country' => 'IN', 'autocomplete' => 'tel'],
            ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'autocomplete' => 'email'],
            home_state_field(['col' => 'half']),
            ['name' => 'program_id', 'label' => 'Program of interest', 'type' => 'select', 'options' => $options, 'placeholder' => 'Program of interest', 'value' => (string) ($o['program'] ?? ''), 'col' => 'half'],
        ],
    ]);
    $picture = '<picture>' . (!empty($img['webp']) ? '<source srcset="' . e($img['webp']) . '"' . (!empty($img['sizes']) ? ' sizes="' . e($img['sizes']) . '"' : '') . ' type="image/webp">' : '')
        . '<img src="' . e($img['src']) . '" alt="" width="' . ((int) $img['width'] ?: 564) . '" height="' . ((int) $img['height'] ?: 594) . '" loading="lazy" decoding="async"></picture>';
    $privacy = function_exists('seo_path_exists') && !seo_path_exists('/privacy-policy') ? '' : ' <a href="' . e(site_url('privacy-policy')) . '" target="_blank" rel="noopener">Privacy Policy</a>';
    $auto = (int) ($o['auto'] ?? 0);

    // visual panel: ribbon on top; the stage (gold blob + orange-red accents + photo + floating trust chips) centred below
    $visual = '<div class="epop-visual' . ($img['cutout'] ? ' is-cutout' : '') . '">'
        . '<span class="epop-quarter" aria-hidden="true"></span><span class="epop-dots" aria-hidden="true"></span>'
        . ($ribbon !== '' ? '<p class="epop-ribbon"><span>' . icon('graduation-cap', '') . e($ribbon) . '</span></p>' : '')
        . '<div class="epop-stage">'
        . '<span class="epop-blob" aria-hidden="true"></span><span class="epop-ring" aria-hidden="true"></span>'
        . '<span class="epop-spark epop-spark-1" aria-hidden="true">' . doodle('sparkle', 'h-full w-full') . '</span>'
        . '<span class="epop-spark epop-spark-2" aria-hidden="true">' . doodle('sparkle', 'h-full w-full') . '</span>'
        . '<span class="epop-squiggle" aria-hidden="true">' . doodle('squiggle', 'h-full w-full') . '</span>'
        . '<div class="epop-photo"><figure class="epop-figure">' . $picture . '</figure>'
        . '<ul class="epop-chips" aria-label="Why talk to us">';
    foreach ($chips as $i => [$ic, $label]) {
        $visual .= '<li class="epop-chip epop-chip-' . ($i + 1) . '"><span class="epop-chip-icon">' . icon($ic, '') . '</span><span>' . e($label) . '</span></li>';
    }
    $visual .= '</ul></div></div></div>';

    $body = '<div class="epop-body">'
        . '<p class="epop-eyebrow">' . icon('sparkles', '') . 'Talk to an admission counsellor</p>'
        . '<h2 class="epop-title" id="' . e($id) . '-title">' . gold_text($title, null, ['draw' => false]) . '</h2>'
        . ($subtitle !== '' ? '<p class="epop-sub">' . e($subtitle) . '</p>' : '')
        . '<div class="epop-form">' . $form . '</div>'
        . '<p class="epop-privacy">' . icon('lock', '') . '<span>Your details are safe with us — no spam.' . $privacy . '</span></p>'
        . '</div>';

    return '<div id="' . e($id) . '" class="modal epop-modal hidden" role="dialog" aria-modal="true" aria-labelledby="' . e($id) . '-title" data-modal data-enquiry-popup'
        . ($auto > 0 ? ' data-popup-auto="' . $auto . '"' : '') . '>'
        . '<div class="modal-scrim" data-modal-close></div>'
        . '<div class="modal-card epop light-scope" tabindex="-1">'
        . '<button type="button" class="epop-x" data-modal-close aria-label="Close">' . icon('x', 'h-5 w-5') . '</button>'
        . $visual . $body . '</div></div>';
}

/** Back-to-top button with a scroll-progress ring (rendered by site_footer()). */
function back_to_top(): string
{
    return '<button type="button" data-back-to-top class="back-to-top no-print" aria-label="Back to top" aria-hidden="true" tabindex="-1">'
        . '<svg class="btt-ring-svg" viewBox="0 0 60 60" aria-hidden="true"><circle class="btt-track" cx="30" cy="30" r="27" pathLength="100"/><circle class="btt-ring" cx="30" cy="30" r="27" pathLength="100"/></svg>'
        . icon('arrow-up', 'btt-arrow h-5 w-5') . '</button>';
}

/**
 * Mobile admission bar: persistent compact Call · Apply Now for phones/tablets (hidden from lg). Rendered by
 * site_footer() unless 'mobile_cta' => false.
 * @param array $o call (phone), apply ['label', 'url'], whatsapp (bool, default true: WhatsApp button when whatsapp_number is set)
 */
function mobile_cta_bar(array $o = []): string
{
    $phone = (string) ($o['call'] ?? setting('phone', '+91 9955446477'));
    $apply = $o['apply'] ?? ['label' => setting('header_cta_text', 'Apply Now'), 'url' => setting('header_cta_url', '/apply')];
    $wa = ($o['whatsapp'] ?? true) ? site_whatsapp_url() : null;
    return '<div class="mobile-cta no-print' . ($wa ? ' has-wa' : '') . '" role="region" aria-label="Quick actions">'
        . '<a href="' . e(site_tel($phone)) . '" class="btn btn-brochure" data-no-ripple>' . icon('phone', 'h-4 w-4') . 'Call</a>'
        . ($wa ? '<a href="' . e($wa) . '" target="_blank" rel="noopener" class="wa-action" aria-label="Chat with us on WhatsApp (opens in a new tab)">' . icon('whatsapp-brand', '') . '</a>' : '')
        . '<a href="' . e(cms_link($apply['url'] ?? '/apply')) . '" class="btn btn-apply">' . e($apply['label'] ?? 'Apply Now') . icon('arrow-right', 'h-4 w-4') . '</a></div>';
}

/* ============================================================================ Island wrappers (fallback + island) */

/**
 * Homepage hero slider (island HeroSlider, mounted eagerly). Design v3: grid-paper (light) or ink grid (dark)
 * background, big bold Plus Jakarta headline with a hand-drawn ellipse around `scribble` (a word of the title), rounded photo
 * frame with doodles + sticker on the right, white pill chips, bold stat numbers with thin dividers. Fallback = first slide.
 *   echo hero_slider([
 *     'slides' => [['image' => site_image(...), 'eyebrow' => 'Shaping Future Leaders', 'title' => 'Shape Your Future.',
 *                   'scribble' => 'Future' (or 'gold' => 'Future': yellow-gold marker instead), 'highlight' => 'Build Your Legacy.', 'text' => '…',
 *                   'cta' => ['label' => 'Apply for Admission', 'url' => '/apply'],
 *                   'cta2' => ['label' => 'Explore Programs', 'url' => '/programs']], …],
 *     'chips' => [['icon' => 'briefcase-business', 'label' => 'Industry Focused'], …],
 *     'stats' => [['value' => 10, 'suffix' => '+', 'label' => 'Programs'], …],
 *     'video' => ['url' => 'https://www.youtube.com/watch?v=…', 'label' => 'Watch Our Campus Tour'],
 *     'tagline' => 'Admissions Open for 2026-27', 'taglineWords' => ['Learn', 'Grow', 'Innovate', 'Succeed'],
 *     'sticker' => 'Onwards & Upwards', 'interval' => 6500, 'theme' => 'light']);
 * Image/CTA URLs must be final URLs (use site_image()/site_url()/cms_link()).
 */
function hero_slider(array $props): string
{
    $slides = array_values($props['slides'] ?? []);
    if (!$slides) {
        return '';
    }
    foreach ($slides as &$s) {
        foreach (['cta', 'cta2'] as $k) {
            if (!empty($s[$k]['url'])) {
                $s[$k]['url'] = cms_link($s[$k]['url']);
            }
        }
    }
    unset($s);
    $props['slides'] = $slides;
    if (!isset($props['sticker']) && !empty($props['taglineWords'])) {
        $props['sticker'] = implode(' · ', array_slice($props['taglineWords'], 0, 3));
    }
    $first = $slides[0];
    $dark = ($props['theme'] ?? 'light') === 'dark';
    $stats = $props['stats'] ?? [];
    $html = '<section class="hero-slider ' . ($dark ? 'hero-dark' : 'hero-light') . ($stats ? ' has-stats' : '') . '" aria-label="' . e($props['ariaLabel'] ?? 'Featured highlights') . '">';
    $html .= '<div class="hero-bg" aria-hidden="true"></div><div class="contents" data-slot="backdrop"></div>';
    $html .= '<div class="container-site hero-inner"><div><div class="hero-copy"><div class="hero-copy-item is-active">';
    if (!empty($first['eyebrow'])) {
        $html .= '<p class="hero-eyebrow"><span class="hero-eyebrow-dot"></span>' . e($first['eyebrow']) . '</p>';
    }
    $html .= '<h1 class="hero-title">' . (!empty($first['gold']) ? gold_text($first['title'], (string) $first['gold']) : scribble_text($first['title'], !empty($first['scribble']) ? $first['scribble'] : false, $dark ? 'light' : 'orange'))
        . (!empty($first['highlight']) ? '<span class="hero-highlight">' . e($first['highlight']) . '</span>' : '') . '</h1>';
    if (!empty($first['text'])) {
        $html .= '<p class="hero-text">' . e($first['text']) . '</p>';
    }
    if (!empty($first['cta']) || !empty($first['cta2'])) {
        $html .= '<div class="hero-actions">'
            . (!empty($first['cta']) ? '<a href="' . e($first['cta']['url']) . '" class="btn btn-accent btn-lg btn-shine">' . e($first['cta']['label']) . icon('arrow-right', 'h-4 w-4') . '</a>' : '')
            . (!empty($first['cta2']) ? '<a href="' . e($first['cta2']['url']) . '" class="btn btn-lg ' . ($dark ? 'btn-outline-light' : 'btn-outline') . '">' . e($first['cta2']['label']) . '</a>' : '')
            . '</div>';
    }
    $html .= '</div>';
    if (!empty($props['tagline']) || !empty($props['taglineWords'])) {
        $html .= '<div class="hero-tagline">'
            . (!empty($props['tagline']) ? '<p class="hero-tagline-main">' . icon('graduation-cap', 'h-6 w-6 text-accent-600') . e($props['tagline']) . '</p>' : '')
            . (!empty($props['taglineWords']) ? '<p class="hero-tagline-words">' . implode('<span class="hero-tagline-sep" aria-hidden="true">•</span>', array_map('e', $props['taglineWords'])) . '</p>' : '')
            . '</div>';
    }
    $html .= '</div>';
    if (count($slides) > 1) {
        // same footprint as the interactive controls
        $html .= '<div class="hero-controls" aria-hidden="true"><span class="hero-arrow">' . icon('chevron-left', 'h-5 w-5') . '</span><span class="hero-bullets">';
        foreach ($slides as $i => $_) {
            $html .= '<span class="hero-bullet' . ($i === 0 ? ' is-active' : '') . '"></span>';
        }
        $html .= '</span><span class="hero-arrow">' . icon('chevron-right', 'h-5 w-5') . '</span>' . (($props['interval'] ?? 6500) > 0 ? '<span class="hero-arrow">' . icon('pause', 'h-4 w-4') . '</span>' : '') . '</div>';
    }
    $html .= '</div>';
    // visual: rounded photo frame + doodles + chips + video
    $html .= '<div class="hero-visual"><div class="hero-frame"><div class="hero-media-item is-active"><picture>'
        . (!empty($first['mobileImage']) ? '<source media="(max-width: 767px)" srcset="' . e($first['mobileImage']) . '">' : '')
        . '<img src="' . e($first['image']) . '" alt="' . e($first['alt'] ?? '') . '" class="hero-img" fetchpriority="high" decoding="sync"></picture></div>';
    if (!empty($props['video']['url'])) {
        $v = $props['video'];
        $html .= '<a href="' . e($v['url']) . '" data-lightbox class="hero-video" data-caption="' . e($v['label'] ?? '') . '"><span class="play-pulse">' . icon('play', 'h-5 w-5 translate-x-px') . '</span>'
            . '<span class="text-left"><span class="block text-sm font-semibold">' . e($v['label'] ?? 'Watch video') . '</span>' . (!empty($v['sublabel']) ? '<span class="block text-xs opacity-75">' . e($v['sublabel']) . '</span>' : '') . '</span></a>';
    }
    $html .= '</div><div class="contents" data-slot="doodles">' . hero_doodles($props['sticker'] ?? '', $dark) . '</div>';
    if (!empty($props['chips'])) {
        $html .= '<ul class="hero-chips" aria-label="Highlights">';
        foreach (array_values($props['chips']) as $i => $c) {
            $html .= '<li class="hero-chip" style="--i:' . $i . '"><span class="hero-chip-icon">' . icon($c['icon'] ?? 'sparkles', 'h-4 w-4') . '</span>' . e($c['label'] ?? '') . '</li>';
        }
        $html .= '</ul>';
    }
    $html .= '</div></div>';
    if ($stats) {
        $html .= '<div class="container-site hero-stats-wrap"><ul class="hero-stats" aria-label="GIMT at a glance">';
        foreach ($stats as $s) {
            $html .= '<li class="hero-stat"><p><span class="hero-stat-value">' . e(($s['prefix'] ?? '') . number_format((float) $s['value']) . ($s['suffix'] ?? '')) . '</span><span class="hero-stat-label">' . e($s['label']) . '</span></p></li>';
        }
        $html .= '</ul></div>';
    }
    $html .= '</section>';
    return island('HeroSlider', $props, $html, ['eager' => true]);
}

/** Layered decoration around the hero photo frame (shared by the HeroSlider fallback; the island re-uses this markup via
 * its 'doodles' slot): gradient ring, morphing blob, geometric shapes and an optional sticker. */
function hero_doodles(string $sticker = '', bool $dark = false): string
{
    return '';
}

/** Default ProgramExplorer categories (keys match program_filter_tokens()). */
function program_categories(): array
{
    return [
        ['key' => 'all', 'label' => 'All Programs', 'icon' => 'layout-grid'],
        ['key' => 'ug', 'label' => 'Undergraduate', 'icon' => 'graduation-cap'],
        ['key' => 'pg', 'label' => 'Postgraduate', 'icon' => 'school'],
        ['key' => 'management', 'label' => 'Management', 'icon' => 'briefcase-business'],
        ['key' => 'technology', 'label' => 'Technology', 'icon' => 'cpu'],
        ['key' => 'commerce', 'label' => 'Commerce', 'icon' => 'chart-column'],
        ['key' => 'diploma', 'label' => 'Diploma', 'icon' => 'award'],
        ['key' => 'certificate', 'label' => 'Certificate', 'icon' => 'badge-check'],
    ];
}

/** Category tile grid for ProgramExplorer (mirror of TILE_GRID in frontend/site/islands/ProgramExplorer.tsx): a single
 * row only where every tile fits (8 tiles from xl, never squeezed into one row below 1280 px). */
function program_tile_grid(int $n): string
{
    return [
        1 => 'grid grid-cols-2 gap-3', 2 => 'grid grid-cols-2 gap-3', 3 => 'grid grid-cols-3 gap-3', 4 => 'grid grid-cols-2 gap-3 sm:grid-cols-4',
        5 => 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5', 6 => 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6',
        7 => 'grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7', 8 => 'grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-8',
    ][$n] ?? 'grid grid-cols-2 gap-3 sm:grid-cols-4';
}

/**
 * Program explorer (island ProgramExplorer): black-active pill tabs (or icon tiles) + search + animated filtering of
 * program cards. Fallback: the same pills wired to the vanilla data-filter behaviour + all program cards.
 *   echo program_explorer(site_programs(), ['layout' => 'pills', 'viewAll' => ['label' => 'View All Programs', 'url' => site_url('programs')]]);
 * @param array $props categories (default program_categories()), layout (pills|tiles), search (bool), syncParam,
 *                     gridClass, tileClass (tile grid classes; default program_tile_grid() by count), itemLabel
 *                     (['one' => 'course', 'many' => 'courses'] for the live count / empty state), viewAll, emptyText,
 *                     initial, card (program_card() options)
 */
function program_explorer(array $programs, array $props = []): string
{
    static $n = 0;
    $group = 'programs-' . (++$n);
    $props['categories'] = $props['categories'] ?? program_categories();
    if (!empty($props['viewAll']['url'])) {
        $props['viewAll']['url'] = cms_link($props['viewAll']['url']);
    }
    $cardOpts = (array) ($props['card'] ?? []);
    unset($props['card']);
    $layout = $props['layout'] ?? 'pills';
    $grid = $props['gridClass'] ?? 'sm:grid-cols-2 lg:grid-cols-3';
    $pills = '';
    foreach ($props['categories'] as $i => $c) {
        $pills .= $layout === 'tiles'
            ? '<button type="button" class="filter-tile' . ($i === 0 ? ' is-active' : '') . '" data-filter="' . e($c['key']) . '" data-filter-group="' . $group . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '">' . (!empty($c['icon']) ? '<span class="filter-tile-icon">' . icon($c['icon'], 'h-5 w-5') . '</span>' : '') . '<span class="text-sm font-semibold">' . e($c['label']) . '</span></button>'
            : '<button type="button" class="chip' . ($i === 0 ? ' chip-active' : '') . '" data-filter="' . e($c['key']) . '" data-filter-group="' . $group . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '">' . e($c['label']) . '</button>';
    }
    $cards = '';
    foreach ($programs as $p) {
        $tokens = program_filter_tokens($p);
        $cards .= '<div class="h-full" data-key="' . e($p['slug'] ?? $p['id'] ?? '') . '" data-category="' . e($tokens) . '" data-search="' . e(trim(($p['name'] ?? '') . ' ' . ($p['short_name'] ?? '') . ' ' . ($p['category'] ?? '') . ' ' . program_level_label($p['level'] ?? ''))) . '" data-filter-item="all ' . e($tokens) . '" data-filter-group="' . $group . '">' . program_card($p, $cardOpts) . '</div>';
    }
    // the island shows a search box unless search => false: the fallback has the same (inactive) field, so the toolbar
    // keeps its height when the island takes over (it hydrates when idle — core/islands.ts — no layout shift then)
    $search = ($props['search'] ?? true) !== false;
    $searchField = $search
        ? '<label class="search-field">' . icon('search', 'h-4 w-4 shrink-0 text-slate-400') . '<span class="sr-only">Search ' . e($props['itemLabel']['many'] ?? 'programs') . '</span>'
          . '<input type="search" placeholder="' . e($props['searchPlaceholder'] ?? 'Search programs…') . '" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0" disabled></label>'
        : '';
    $fallback = '<div class="program-explorer"><div class="mb-8 flex flex-col gap-4' . ($layout === 'pills' ? ' lg:flex-row lg:items-center lg:justify-between' : '') . '">'
        . '<div class="' . e($layout === 'tiles' ? ($props['tileClass'] ?? program_tile_grid(count($props['categories']))) : 'pill-row scrollbar-none') . '" role="toolbar" aria-label="Filter ' . e($props['itemLabel']['many'] ?? 'programs') . ' by category">' . $pills . '</div>'
        . ($search || !empty($props['viewAll']) ? '<div class="flex items-center gap-3">' . $searchField . (!empty($props['viewAll']) ? '<a href="' . e($props['viewAll']['url']) . '" class="btn btn-outline btn-sm hidden shrink-0 sm:inline-flex">' . e($props['viewAll']['label']) . icon('arrow-right', 'h-4 w-4') . '</a>' : '') . '</div>' : '')
        . '</div><div class="grid gap-6 ' . e($grid) . '" data-slot="items">' . $cards . '</div></div>';
    return island('ProgramExplorer', $props, $fallback);
}

/**
 * Generic carousel (island Carousel) over server-rendered cards — round white arrow buttons centred below.
 *   echo carousel(array_map(fn ($p) => program_card($p), $programs), ['perView' => ['base' => 1.1, 'sm' => 2, 'lg' => 3], 'autoplay' => 6000, 'ariaLabel' => 'Featured programs']);
 * @param string[] $slides HTML of each slide (one root element each)
 * @param array    $props  ariaLabel, perView {base,sm,md,lg,xl}, gap (px), autoplay (ms), loop, arrows (default true),
 *                         dots (default false), theme ('light'|'dark' arrow style)
 */
function carousel(array $slides, array $props = []): string
{
    $pv = ($props['perView'] ?? []) + ['base' => 1.15, 'sm' => 2, 'lg' => 3];
    $style = '--gap:' . (int) ($props['gap'] ?? 24) . 'px;--pv-base:' . (float) $pv['base'] . ';--pv-sm:' . (float) ($pv['sm'] ?? $pv['base']) . ';--pv-md:' . (float) ($pv['md'] ?? $pv['sm'] ?? $pv['base'])
        . ';--pv-lg:' . (float) ($pv['lg'] ?? $pv['md'] ?? $pv['sm'] ?? $pv['base']) . ';--pv-xl:' . (float) ($pv['xl'] ?? $pv['lg'] ?? $pv['base']);
    $controls = (($props['arrows'] ?? true) || ($props['dots'] ?? false)) && count($slides) > 1;
    $fallback = '<div class="carousel' . (($props['theme'] ?? '') === 'dark' ? ' on-dark' : '') . '" role="region" aria-label="' . e($props['ariaLabel'] ?? 'Carousel') . '"><div class="carousel-track scrollbar-none" style="' . $style . '" data-slot="slides" tabindex="0">' . implode('', $slides) . '</div>'
        . ($controls ? '<div class="carousel-controls" aria-hidden="true"><span class="carousel-arrow">' . icon('arrow-left', 'h-5 w-5') . '</span><span class="carousel-arrow">' . icon('arrow-right', 'h-5 w-5') . '</span></div>' : '') . '</div>';
    return island('Carousel', $props, $fallback);
}

/** Initials for an avatar placeholder. */
function site_initials(string $name): string
{
    $parts = array_values(array_filter(preg_split('/\s+/', trim($name)) ?: []));
    return strtoupper(mb_substr($parts[0] ?? '', 0, 1) . mb_substr($parts[1] ?? '', 0, 1));
}

/**
 * Testimonial / student-story cards (island TestimonialSlider): photo cards with quote, bold name and program meta,
 * scroll-snap track with round arrows centred below. Fallback: the same cards in a native scroll track.
 * @param array $items [['name', 'quote', 'role', 'company', 'program', 'photo' (URL), 'meta', 'quoteMarks' (bool, default true —
 *                      false for third-person bios)], …]
 * @param array $props autoplay (ms, default 7000), theme (light|dark), ariaLabel, perView {base, sm, lg, xl}
 */
function testimonial_slider(array $items, array $props = []): string
{
    if (!$items) {
        return '';
    }
    $props['items'] = array_values($items);
    $dark = ($props['theme'] ?? 'light') === 'dark';
    $pv = ($props['perView'] ?? []) + ['base' => 1.1, 'sm' => 2, 'lg' => 3, 'xl' => 4];
    $style = '--gap:20px;--pv-base:' . (float) $pv['base'] . ';--pv-sm:' . (float) $pv['sm'] . ';--pv-md:' . (float) $pv['sm'] . ';--pv-lg:' . (float) $pv['lg'] . ';--pv-xl:' . (float) $pv['xl'];
    $pastels = ['#CCC1FF', '#A9D8FF', '#BEFFFE', '#F2DFB4', '#F7BFD8', '#E3EDA0'];
    $html = '<div class="testimonials carousel' . ($dark ? ' testimonials-dark' : '') . '" role="region" aria-label="' . e($props['ariaLabel'] ?? 'Student and alumni stories') . '"><div class="carousel-track scrollbar-none" style="' . $style . '" tabindex="0">';
    foreach ($props['items'] as $i => $t) {
        $meta = $t['meta'] ?? implode(' • ', array_filter([$t['program'] ?? '', $t['company'] ?? '']));
        $html .= '<figure class="carousel-slide tcard"><div class="tcard-photo">'
            . (!empty($t['photo']) ? '<img src="' . e($t['photo']) . '" alt="" loading="lazy" decoding="async">' : '<span class="tcard-initials" style="background:' . $pastels[$i % 6] . '">' . e(site_initials((string) $t['name'])) . '</span>')
            . '</div><blockquote class="tcard-quote">' . (($t['quoteMarks'] ?? true) ? '“' . e($t['quote']) . '”' : e($t['quote'])) . '</blockquote><figcaption><span class="tcard-name block">' . e($t['name']) . '</span>'
            . ($meta !== '' ? '<span class="tcard-meta block">' . e($meta) . '</span>' : '') . '</figcaption></figure>';
    }
    $html .= '</div>' . (count($items) > 1 ? '<div class="carousel-controls" aria-hidden="true"><span class="carousel-arrow">' . icon('arrow-left', 'h-5 w-5') . '</span><span class="carousel-arrow">' . icon('arrow-right', 'h-5 w-5') . '</span></div>' : '') . '</div>';
    return island('TestimonialSlider', $props, $html);
}

/**
 * Recruiter / partner logo marquee (island LogoMarquee) in a light card strip. Fallback is a working CSS marquee.
 * @param array $items [['name', 'logo' (URL, optional), 'url', 'industry'], …]
 * @param array $props rows (1|2), speed (px/s), grayscale (bool), ariaLabel, label (heading inside the card, e.g.
 *                     "Leading Recruiters")
 */
function logo_marquee(array $items, array $props = []): string
{
    if (!$items) {
        return '';
    }
    $props['items'] = array_values($items);
    $rows = $props['rows'] ?? (count($items) >= 8 ? 2 : 1);
    $groups = $rows === 2 ? array_chunk($props['items'], (int) ceil(count($items) / 2)) : [$props['items']];
    $tints = ['tint-lavender', 'tint-sky', 'tint-aqua', 'tint-sand', 'tint-blush', 'tint-pistachio'];
    $tile = function (array $it, int $i, bool $hidden) use ($tints): string {
        $inner = !empty($it['logo'])
            ? '<img src="' . e($it['logo']) . '" alt="' . ($hidden ? '' : e($it['name'])) . '" loading="lazy" decoding="async" class="logo-img">'
            : '<span class="logo-mark ' . $tints[$i % count($tints)] . '" aria-hidden="true">' . e(strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $it['name']), 0, 2))) . '</span><span class="text-[17px] font-bold tracking-tight text-brand-900">' . e($it['name']) . '</span>';
        return '<li><span class="logo-tile">' . $inner . '</span></li>';
    };
    $html = '<div class="logo-marquee' . (($props['grayscale'] ?? true) ? ' logo-grayscale' : '') . '" role="region" aria-label="' . e($props['ariaLabel'] ?? 'Our recruiters') . '">'
        . (!empty($props['label']) ? '<p class="logo-marquee-label">' . e($props['label']) . '</p>' : '');
    foreach ($groups as $g => $list) {
        $a = '';
        $b = '';
        foreach ($list as $i => $it) {
            $a .= $tile($it, $i, false);
            $b .= $tile($it, $i, true);
        }
        $html .= '<div class="marquee marquee-fade' . ($g === 1 ? ' marquee-reverse' : '') . '" style="--marquee-gap:.75rem"><div class="marquee-track"><ul class="marquee-group">' . $a . '</ul><ul class="marquee-group" aria-hidden="true">' . $b . '</ul></div></div>';
    }
    return island('LogoMarquee', $props, $html . '</div>');
}

/**
 * Animated statistics (island StatCounter): bold Plus Jakarta count-up numbers as cards / progress rings / bars / inline / divided
 * (thin dividers between items — use on dark ink bands with theme dark).
 * @param array $items [['value' => 95, 'suffix' => '%', 'label' => 'Placement Rate', 'icon' => 'trending-up', 'progress' => 95, 'caption' => '…'], …]
 * @param array $props variant (cards|rings|bars|inline|divided), theme (light|dark), gridClass
 */
function stat_counter(array $items, array $props = []): string
{
    $props['items'] = array_values($items);
    $variant = $props['variant'] ?? 'cards';
    $grid = $props['gridClass'] ?? ($variant === 'bars' ? 'sm:grid-cols-2' : 'grid-cols-2 lg:grid-cols-4');
    $tints = ['tint-navy', 'tint-orange', 'tint-navy', 'tint-orange', 'tint-navy', 'tint-orange'];
    $html = '<ul class="stat-group grid gap-x-5 gap-y-8 ' . e($grid) . (($props['theme'] ?? '') === 'dark' ? ' stat-dark' : '') . ' is-on">';
    foreach ($props['items'] as $i => $s) {
        $val = e(($s['prefix'] ?? '') . number_format((float) $s['value'], (int) ($s['decimals'] ?? 0)) . ($s['suffix'] ?? ''));
        $html .= '<li class="stat-item stat-' . e($variant) . '">';
        if ($variant === 'rings') {
            $pct = max(0, min(100, (float) ($s['progress'] ?? (str_contains($s['suffix'] ?? '', '%') ? $s['value'] : 100))));
            $html .= '<span class="stat-ring"><svg viewBox="0 0 120 120" aria-hidden="true"><circle cx="60" cy="60" r="52" class="stat-ring-track"/><circle cx="60" cy="60" r="52" pathLength="100" class="stat-ring-fill" style="stroke-dashoffset:' . (100 - $pct) . '"/></svg><span class="stat-ring-value">' . $val . '</span></span><span class="stat-label">' . e($s['label']) . '</span>';
        } elseif ($variant === 'bars') {
            $pct = max(0, min(100, (float) ($s['progress'] ?? 100)));
            $html .= '<span class="flex items-baseline justify-between gap-3"><span class="stat-label !mt-0">' . e($s['label']) . '</span><span class="stat-value">' . $val . '</span></span><span class="progress-track mt-3"><span class="progress-fill" style="--progress:' . ($pct / 100) . '"></span></span>';
        } else {
            $html .= ($variant === 'cards' && !empty($s['icon']) ? '<span class="stat-icon ' . $tints[$i % 6] . '">' . icon($s['icon'], 'h-6 w-6') . '</span>' : '')
                . '<span><span class="stat-value">' . $val . '</span><span class="stat-label">' . e($s['label']) . '</span></span>';
        }
        $html .= (!empty($s['caption']) && $variant !== 'cards' ? '<span class="stat-caption">' . e($s['caption']) . '</span>' : '') . '</li>';
    }
    return island('StatCounter', $props, $html . '</ul>');
}

/**
 * Rotating typed phrases (island TypingText, inline). Fallback = the first phrase.
 *   <h2>Build a career in <?= typing_text(['Management', 'Technology', 'Commerce']) ?></h2>
 * @param array $props prefix, suffix, typeSpeed, deleteSpeed, pause, loop, dots (bool), textClass
 */
function typing_text(array $phrases, array $props = []): string
{
    $props['phrases'] = array_values($phrases);
    $text = $props['textClass'] ?? 'text-accent-600';
    return island('TypingText', $props, e($props['prefix'] ?? '') . '<span class="' . e($text) . '">' . e($phrases[0] ?? '') . '</span>' . e($props['suffix'] ?? ''), ['tag' => 'span']);
}

/**
 * FAQ accordion (island Accordion): grey rounded rows, bold questions, round caret buttons. Fallback = native
 * <details> enhanced by the vanilla accordion.
 * @param array $items [['q' => 'Question', 'a' => "Answer\n\nSecond paragraph", 'category' => 'Admissions'], …]
 * @param array $props mode (single|multi), defaultOpen (index, -1 none), search (bool), categories (bool), columns (1|2), theme
 */
function faq_accordion(array $items, array $props = []): string
{
    $props['items'] = array_values(array_map(fn ($i) => ['q' => (string) ($i['q'] ?? $i['question'] ?? ''), 'a' => (string) ($i['a'] ?? $i['answer'] ?? '')] + (isset($i['category']) ? ['category' => (string) $i['category']] : []), $items));
    $cols = (int) ($props['columns'] ?? 1);
    $open = (int) ($props['defaultOpen'] ?? 0);
    $list = $props['items'];
    $groups = $cols === 2 ? array_chunk($list, max(1, (int) ceil(count($list) / 2)), true) : [$list];
    $html = '<div class="faq"><div class="grid gap-3' . ($cols === 2 ? ' lg:grid-cols-2' : '') . '" data-accordion="' . (($props['mode'] ?? 'single') === 'multi' ? 'multi' : 'single') . '">';
    foreach ($groups as $g) {
        $html .= '<div class="space-y-3">';
        foreach ($g as $idx => $it) {
            $html .= '<details class="acc-item"' . ($idx === $open ? ' open' : '') . '><summary>' . e($it['q']) . '</summary><div>';
            foreach (preg_split('/\n{2,}/', $it['a']) as $para) {
                $html .= '<p class="mb-3 last:mb-0">' . nl2br(e($para)) . '</p>';
            }
            $html .= '</div></details>';
        }
        $html .= '</div>';
    }
    return island('Accordion', $props, $html . '</div></div>');
}

/**
 * Accessible tabs (island Tabs) over server-rendered panels — outlined pills, black active pill.
 *   echo content_tabs([['key' => 'ug', 'label' => 'Undergraduate', 'icon' => 'graduation-cap'], …], [$ugHtml, $pgHtml]);
 * @param array    $tabs   [['key', 'label', 'icon'], …]
 * @param string[] $panels HTML per tab (same order)
 * @param array    $props  variant (pills|underline), initial, syncHash (bool), center (bool)
 */
function content_tabs(array $tabs, array $panels, array $props = []): string
{
    $props['tabs'] = array_values($tabs);
    $variant = $props['variant'] ?? 'pills';
    $html = '<div class="tabs-island tabs-' . e($variant) . '"><div class="tabs-scroll scrollbar-none' . (!empty($props['center']) ? ' justify-center' : '') . '"><div class="tabs-list" role="tablist">';
    foreach ($props['tabs'] as $i => $t) {
        $html .= '<span class="tabs-tab' . ($i === 0 ? ' is-active' : '') . '"' . ($i === 0 && $variant === 'pills' ? ' style="background:#151419;color:#fff;border-color:#151419"' : '') . '>' . (!empty($t['icon']) ? icon($t['icon'], 'h-4 w-4') : '') . e($t['label']) . '</span>';
    }
    $html .= '</div></div><div data-slot="panels">';
    foreach (array_values($panels) as $i => $p) {
        $html .= '<div' . ($i ? ' class="tab-fallback-hidden"' : '') . '>' . $p . '</div>';
    }
    return island('Tabs', $props, $html . '</div></div>');
}

/**
 * Video play trigger + modal (island VideoLightbox). Fallback: a link that the vanilla lightbox opens.
 * @param array $props url (YouTube/Vimeo/MP4), title, label, sublabel, poster (URL), variant (thumb|button|chip), aspect, className
 */
function video_lightbox(array $props): string
{
    $variant = $props['variant'] ?? 'thumb';
    $label = $props['label'] ?? 'Watch video';
    $sub = !empty($props['sublabel']) ? '<span class="block text-xs opacity-80">' . e($props['sublabel']) . '</span>' : '';
    if ($variant === 'thumb') {
        $inner = (!empty($props['poster']) ? '<img src="' . e($props['poster']) . '" alt="" loading="lazy" class="h-full w-full object-cover">' : '')
            . '<span class="video-thumb-overlay"></span><span class="video-thumb-center"><span class="play-pulse play-pulse-lg">' . icon('play', 'h-7 w-7 translate-x-0.5') . '</span></span>'
            . '<span class="video-thumb-label glass-dark"><span class="block text-sm font-semibold">' . e($label) . '</span>' . $sub . '</span>';
        $cls = 'video-thumb group img-zoom ' . ($props['aspect'] ?? 'aspect-video') . ' ' . ($props['className'] ?? '');
    } else {
        $inner = '<span class="play-pulse' . ($variant === 'chip' ? ' play-pulse-sm' : '') . '">' . icon('play', $variant === 'chip' ? 'h-3.5 w-3.5' : 'h-5 w-5') . '</span><span class="text-left"><span class="block text-sm font-semibold">' . e($label) . '</span>' . $sub . '</span>';
        $cls = ($variant === 'chip' ? 'video-chip glass' : 'video-button') . ' ' . ($props['className'] ?? '');
    }
    $fallback = '<a href="' . e($props['url'] ?? '#') . '" data-lightbox data-caption="' . e($props['title'] ?? $label) . '" class="' . e(trim($cls)) . '">' . $inner . '</a>';
    return island('VideoLightbox', $props, $fallback, ['class' => $variant === 'thumb' ? 'block' : 'inline-block']);
}

/**
 * Photo gallery with lightbox (island GalleryLightbox). Fallback: thumbnail grid opening the vanilla lightbox.
 * @param array $items [['src' => URL, 'thumb' => URL, 'alt' => '…', 'caption' => '…', 'category' => '…'], …]
 * @param array $props columns (2|3|4), layout (grid|masonry|bento), filter (bool), ariaLabel,
 *                     captions ('hover' default — caption in the hover overlay | 'always' — captions always visible on a
 *                     soft bottom gradient, the zoom badge appears on hover / focus; applies to the island tiles too),
 *                     class (extra classes on the island wrapper)
 */
function gallery_grid(array $items, array $props = []): string
{
    static $n = 0;
    $props['items'] = array_values($items);
    $group = 'gallery-' . (++$n);
    $cols = (int) ($props['columns'] ?? 3);
    $colCls = [2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-2 lg:grid-cols-3', 4 => 'sm:grid-cols-3 lg:grid-cols-4'][$cols] ?? 'sm:grid-cols-2 lg:grid-cols-3';
    $bento = ($props['layout'] ?? 'grid') === 'bento';
    $always = ($props['captions'] ?? 'hover') === 'always';
    $extra = (string) ($props['class'] ?? '');
    unset($props['captions'], $props['class']);
    $html = '<div class="gallery"><ul class="grid grid-cols-2 gap-3 sm:gap-4 ' . $colCls . ($bento ? ' gallery-bento' : '') . '">';
    foreach ($props['items'] as $it) {
        $caption = (string) ($it['caption'] ?? '');
        $html .= '<li><a href="' . e($it['src']) . '" data-lightbox="' . $group . '" data-caption="' . e($caption !== '' ? $caption : ($it['alt'] ?? '')) . '" class="gallery-tile img-zoom group aspect-[4/3]">'
            . '<img src="' . e($it['thumb'] ?? $it['src']) . '" alt="' . e($it['alt'] ?? '') . '" loading="lazy" decoding="async" class="h-full w-full object-cover">'
            . '<span class="gallery-tile-overlay" aria-hidden="true">' . icon('search', 'h-5 w-5') . ($caption !== '' ? '<span class="gallery-tile-caption">' . e($caption) . '</span>' : '') . '</span></a></li>';
    }
    $html .= '</ul></div>';
    // always-visible captions: overlay shown with a bottom gradient, zoom badge only on hover / keyboard focus
    $wrap = $always ? 'block [&_.gallery-tile-overlay]:opacity-100 [&_.gallery-tile-overlay]:[background:linear-gradient(180deg,rgba(7,26,59,0)_45%,rgba(7,26,59,.8))] [&_.gallery-tile-overlay>svg]:opacity-0 [&_.gallery-tile:hover_.gallery-tile-overlay>svg]:opacity-100 [&_.gallery-tile:focus-visible_.gallery-tile-overlay>svg]:opacity-100 [&_.gallery-tile-caption]:text-white' : '';
    return island('GalleryLightbox', $props, $html, ['class' => trim($wrap . ' ' . $extra) ?: null]);
}

/** UTM / click-id parameters of the current request (sanitised) for lead forms. */
function site_utm_params(): array
{
    $out = [];
    foreach (['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'gclid', 'fbclid'] as $k) {
        $v = trim((string) ($_GET[$k] ?? ''));
        if ($v !== '') {
            $out[$k] = mb_substr((string) preg_replace('/[^\p{L}\p{N}\s._~:+\/|-]/u', '', $v), 0, 100);
        }
    }
    return $out;
}

/**
 * Calling codes + names of every region and the default region, for the server-rendered phone fields — read from a
 * small PHP cache file (storage/cache/site-phone-regions.php, OPcache-friendly) instead of decoding the 117 KB
 * libphonenumber metadata JSON (app/data/phone_meta.json) on every page that renders a form (e.g. the enquiry popup in
 * the footer). Rebuilt automatically when the JSON changes. ['default' => 'IN', 'regions' => ['IN' => ['91', 'India'], …]]
 */
function ef_phone_data(): array
{
    static $data = null;
    if ($data !== null) {
        return $data;
    }
    $json = APP_ROOT . '/app/data/phone_meta.json';
    $cache = APP_ROOT . '/storage/cache/site-phone-regions.php';
    $stamp = is_file($json) ? (int) filemtime($json) : 0;
    $regions = null;
    if (is_file($cache)) {
        $c = @include $cache;
        if (is_array($c) && ($c['stamp'] ?? -1) === $stamp && is_array($c['regions'] ?? null)) {
            $regions = $c['regions'];
        }
    }
    if ($regions === null) {
        require_once APP_ROOT . '/app/services/phone.php';
        $regions = [];
        foreach (phone_meta()['regions'] as $iso => $r) {
            $regions[(string) $iso] = [(string) ($r['c'] ?? ''), phone_country_name((string) $iso)];
        }
        if ($regions && is_dir(dirname($cache)) && is_writable(dirname($cache))) {
            $tmp = $cache . '.' . getmypid() . '.tmp';
            if (@file_put_contents($tmp, '<?php return ' . var_export(['stamp' => $stamp, 'regions' => $regions], true) . ';', LOCK_EX) !== false) {
                @rename($tmp, $cache);
            }
        }
    }
    $def = strtoupper(trim((string) setting('phone_default_country', 'IN')));
    return $data = ['default' => isset($regions[$def]) ? $def : 'IN', 'regions' => $regions];
}

/**
 * Forms platform protection for a plain server-rendered form handled by the vanilla data-ajax-form handler (footer and
 * blog newsletter): attributes for the <form> tag (data-secure + the public captcha config) and the hidden fields
 * (one-time form token "_ft", honeypot, captcha holder, reCAPTCHA notice). core/widgets.ts posts it with the token +
 * captcha answer and fetches a fresh token after a success.
 *   '<form action="…/api/public/newsletter" method="post" data-ajax-form' . site_secure_form_attrs('newsletter') . '>' . csrf_field() . site_secure_form_fields()
 */
function site_secure_form_attrs(string $form): string
{
    require_once APP_ROOT . '/app/services/public_forms.php';
    $captcha = pf_captcha_public();
    return ' data-secure="' . e($form) . '"' . ($captcha ? ' data-captcha="' . e((string) json_encode($captcha)) . '"' : '');
}

function site_secure_form_fields(bool $dark = false): string
{
    require_once APP_ROOT . '/app/services/public_forms.php';
    $captcha = pf_captcha_public();
    $note = ($captcha['provider'] ?? '') === 'recaptcha_v3'
        ? '<p class="mt-1.5 text-[11px] leading-snug ' . ($dark ? 'text-white/60' : 'text-slate-500') . '">Protected by reCAPTCHA — Google <a href="https://policies.google.com/privacy" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">Privacy</a> &amp; <a href="https://policies.google.com/terms" target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">Terms</a> apply.</p>'
        : '';
    return '<input type="hidden" name="_ft" value="' . e(pf_form_token()) . '">'
        . '<input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">'
        . ($captcha ? '<div data-captcha-holder class="flex justify-center empty:hidden"></div>' . $note : '');
}

/**
 * Options of every "Home state" select: the states and union territories of India in alphabetical order, then "Outside India".
 * The server accepts exactly these values (pf_home_state()); the React forms use HOME_STATES (frontend/site/forms/address.ts).
 */
function site_states(): array
{
    require_once APP_ROOT . '/app/services/phone.php';
    $states = address_india_states();
    sort($states);
    return [...$states, 'Outside India'];
}

/** "Home state" field for enquiry_form(): the zone and the counsellor of a lead come from it. $o overrides keys, e.g. ['col' => 'half']. */
function home_state_field(array $o = []): array
{
    return $o + ['name' => 'state', 'label' => 'Home state', 'type' => 'select', 'required' => true, 'options' => site_states(), 'placeholder' => 'Select your state', 'autocomplete' => 'address-level1'];
}

/** Public form key of an endpoint ("…/api/public/event-registration" -> "event"); null for other endpoints. */
function ef_form_key(string $endpoint): ?string
{
    $map = ['contact' => 'contact', 'enquiry' => 'enquiry', 'newsletter' => 'newsletter', 'event-registration' => 'event', 'apply' => 'apply', 'alumni-register' => 'alumni', 'hostel-interest' => 'hostel'];
    return preg_match('#/api/public/([a-z-]+)/?$#', (string) parse_url($endpoint, PHP_URL_PATH), $m) ? ($map[$m[1]] ?? null) : null;
}

/**
 * International phone + address fields for enquiry_form(): a legacy Indian-only tel definition (prefix '+91',
 * pattern ^[6-9][0-9]{9}$, maxLength 10, tel-national) becomes an international phone field with India preselected
 * (per-country validation replaces the pattern; the value is sent as E.164).
 */
function ef_normalize_field(array $f): array
{
    $type = $f['type'] ?? 'text';
    if ($type === 'tel') {
        if (empty($f['country'])) {
            $cc = preg_match('/^\+(\d{1,3})$/', trim((string) ($f['prefix'] ?? '')), $m) ? $m[1] : '';
            $f['country'] = $cc !== '' && $cc !== '91' ? (phone_meta()['codes'][$cc][0] ?? ef_phone_data()['default']) : ef_phone_data()['default'];
        }
        $f['country'] = strtoupper((string) $f['country']);
        unset($f['prefix'], $f['pattern'], $f['patternMessage'], $f['minLength']);
        $f['maxLength'] = 24;
        if (in_array($f['autocomplete'] ?? '', ['', 'tel-national'], true)) {
            $f['autocomplete'] = 'tel';
        }
        if (isset($f['placeholder']) && (str_contains((string) $f['placeholder'], '+') || preg_match('/10-digit/i', (string) $f['placeholder']))) {
            unset($f['placeholder']); // the island shows a national example for the selected country
        }
    } elseif ($type === 'email') {
        $f['autocomplete'] ??= 'email';
        $f['maxLength'] ??= 190;
    } elseif ($type === 'country') {
        $f['autocomplete'] ??= 'country-name';
        $c = address_country((string) ($f['value'] ?? 'IN'));
        $f['value'] = $c ? $c['name'] : 'India';
    } elseif ($type === 'postal') {
        $f['autocomplete'] ??= 'postal-code';
        $f['maxLength'] ??= 12;
    } elseif ($type === 'state') {
        $f['autocomplete'] ??= 'address-level1';
        $f['maxLength'] ??= 80;
    }
    return $f;
}

/**
 * AJAX enquiry / counselling / contact form (island EnquiryForm). Fallback: an equivalent <form data-ajax-form> that
 * the vanilla form handler submits (and that posts normally without JS, with the _csrf field) — it shows the result
 * of a no-JS post inline: success message, errors under each field (aria-describedby, first invalid field focused),
 * typed values refilled.
 *   echo enquiry_form(['endpoint' => base_url('api/public/enquiry'), 'title' => 'Need Help Choosing a Program?',
 *     'theme' => 'dark', 'compact' => true, 'submitLabel' => 'Get Free Counselling', 'hidden' => ['source' => 'programs-page'],
 *     'fields' => [['name' => 'name', 'label' => 'Full Name', 'required' => true, 'maxLength' => 150],
 *                  ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true],
 *                  ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true],
 *                  ['name' => 'program', 'label' => 'Program Interest', 'type' => 'select', 'options' => ['MBA', 'BBA']]]]);
 * Field keys: name, label, type (text|email|tel|number|date|select|textarea|checkbox|country|state|postal), required,
 * placeholder, options (strings or {value,label}), col (full|half), minLength, maxLength, min, max, pattern
 * (+patternMessage), rows, help, value, country (tel: ISO2 preselected in the country-code selector, default India;
 * the browser validates per country with libphonenumber and sends E.164; "<name>_country" carries the ISO2 code),
 * countryField (state/postal: name of the country field they follow, default "country" — India shows the list of
 * states & UTs and a 6-digit PIN code). 'prefix' => '+91' on tel fields is accepted for compatibility (= India).
 * Props: theme (light|dark|glass|lead|plain), compact, title, titleHighlight (part of the title in orange — lead card),
 * subtitle, icon, tags ([{icon, label}] small feature tags under the title — lead card), submitLabel, successTitle,
 * successMessage, resetLabel (success-state button, default "Submit another enquiry"), hidden, consent, captureUtm
 * (bool: add utm_* / gclid from the URL as hidden fields), footer (HTML strip attached below the card, e.g. the yellow
 * deadline/seats strip — server-rendered, outside the island), id (anchor id on the wrapper).
 * Spam / duplicate protection is automatic: one-time form token, honeypot, captcha when configured (Admin › SEO ›
 * Integrations), dedupe windows on the server; a successful send pushes {event: 'generate_lead', form} to dataLayer.
 */
function enquiry_form(array $props): string
{
    require_once APP_ROOT . '/app/services/public_forms.php';
    $theme = $props['theme'] ?? 'light';
    $compact = !empty($props['compact']);
    $hideLabels = $compact && empty($props['showLabels']); // the island (EnquiryForm.tsx) follows the same rule
    if (!empty($props['captureUtm'])) {
        $props['hidden'] = ($props['hidden'] ?? []) + site_utm_params();
    }
    $footer = (string) ($props['footer'] ?? '');
    $wrapId = (string) ($props['id'] ?? '');
    unset($props['footer'], $props['id']);
    $props['fields'] = array_map('ef_normalize_field', array_values($props['fields'] ?? []));
    $endpoint = (string) ($props['endpoint'] ?? '');
    $formKey = ef_form_key($endpoint);
    $fid = 'f' . substr(md5($endpoint . '|' . json_encode($props['fields']) . '|' . ($props['title'] ?? '') . '|' . $theme . '|' . json_encode($props['hidden'] ?? [])), 0, 10);
    $flash = $formKey ? pf_take_flash($formKey, $fid) : null;
    $old = $flash && !$flash['ok'] ? (array) ($flash['old'] ?? []) : [];
    $errs = $flash && !$flash['ok'] ? (array) ($flash['errors'] ?? []) : [];
    $back = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
    $query = (string) (parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY) ?? '');
    $back .= $query !== '' ? '?' . $query : '';
    $props['formKey'] = $formKey;
    $props['fid'] = $fid; // the island keeps values typed into this fallback form before it mounted
    $props['resetLabel'] ??= ['event' => 'Register another person', 'contact' => 'Send another message', 'alumni' => 'Submit another registration', 'hostel' => 'Register another person'][$formKey ?? ''] ?? 'Submit another enquiry';
    $props['formToken'] = pf_form_token();
    $props['captcha'] = pf_captcha_public();
    if ($flash) {
        $props['initial'] = ['ok' => (bool) $flash['ok'], 'message' => (string) $flash['message'], 'errors' => (object) $errs, 'values' => (object) $old];
    }
    $title = (string) ($props['title'] ?? '');
    $titleHtml = e($title);
    if ($title !== '' && !empty($props['titleHighlight']) && ($pos = mb_stripos($title, (string) $props['titleHighlight'])) !== false) {
        $len = mb_strlen((string) $props['titleHighlight']);
        $titleHtml = e(mb_substr($title, 0, $pos)) . '<em>' . e(mb_substr($title, $pos, $len)) . '</em>' . e(mb_substr($title, $pos + $len));
    }
    $html = '<div class="enquiry enquiry-' . e($theme) . ($compact ? ' enquiry-compact' : '') . '">';
    if ($title !== '' || !empty($props['icon'])) {
        $html .= '<div class="mb-5' . ($theme === 'dark' ? ' text-center' : '') . '">' . (!empty($props['icon']) ? '<span class="enquiry-icon">' . icon($props['icon'], 'h-7 w-7') . '</span>' : '')
            . ($title !== '' ? (($props['titleTag'] ?? 'h3') === 'h2' ? '<h2 class="enquiry-title">' . $titleHtml . '</h2>' : '<h3 class="enquiry-title">' . $titleHtml . '</h3>') : '');
        if (!empty($props['tags'])) {
            $html .= '<p class="enquiry-tags">';
            foreach ($props['tags'] as $t) {
                $html .= '<span>' . icon($t['icon'] ?? 'check', '') . e($t['label'] ?? '') . '</span>';
            }
            $html .= '</p>';
        }
        $html .= (!empty($props['subtitle']) ? '<p class="enquiry-subtitle">' . e($props['subtitle']) . '</p>' : '') . '</div>';
    }
    $html .= '<form id="' . e($fid) . '" action="' . e($endpoint) . '" method="post" data-ajax-form data-success="' . e($props['successMessage'] ?? 'Thank you! We will contact you shortly.') . '" class="grid grid-cols-2 gap-3.5" novalidate>'
        . csrf_field() . '<input type="hidden" name="_ft" value="' . e($props['formToken']) . '"><input type="hidden" name="_fid" value="' . e($fid) . '"><input type="hidden" name="_back" value="' . e($back) . '">'
        . '<input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">';
    foreach (($props['hidden'] ?? []) as $k => $v) {
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e($v) . '">';
    }
    if (!empty($props['consent']) && !isset($props['hidden']['consent_required'])) {
        $html .= '<input type="hidden" name="consent_required" value="1">';   // the server then requires the consent box too
    }
    if ($flash) {
        $html .= '<div class="col-span-2 form-message ' . ($flash['ok'] ? 'form-message-success' : 'form-message-error') . '" role="' . ($flash['ok'] ? 'status' : 'alert') . '">'
            . '<p class="flex items-start gap-2">' . icon($flash['ok'] ? 'circle-check' : 'circle-alert', 'mt-0.5 h-4 w-4 shrink-0') . e($flash['message']) . '</p>'
            . (array_diff_key($errs, array_flip(array_column($props['fields'], 'name')), ['consent' => 1]) ? '<ul class="mt-1.5 list-disc pl-6 text-[13px]">' . implode('', array_map(fn ($m) => '<li>' . e($m) . '</li>', array_diff_key($errs, array_flip(array_column($props['fields'], 'name')), ['consent' => 1]))) . '</ul>' : '')
            . '</div>';
    }
    $firstInvalid = true;
    $countryOf = fn (array $f): string => strtoupper((string) (address_country((string) ($old[$f['countryField'] ?? 'country'] ?? ''))['iso'] ?? 'IN'));
    foreach ($props['fields'] as $f) {
        $name = (string) $f['name'];
        $id = $fid . '-' . e($name);
        $req = !empty($f['required']);
        $type = $f['type'] ?? 'text';
        $err = $errs[$name] ?? null;
        $val = array_key_exists($name, $old) ? (string) $old[$name] : (isset($f['value']) ? (string) $f['value'] : null);
        $describedBy = trim(($err ? $id . '-err ' : '') . (!empty($f['help']) ? $id . '-help' : ''));
        $label = '<label for="' . $id . '" class="form-label' . ($hideLabels ? ' sr-only' : '') . '">' . e($f['label']) . ($req ? '<span class="form-required"> *</span>' : '') . '</label>';
        $ph = $f['placeholder'] ?? ($hideLabels ? $f['label'] . ($req ? ' *' : '') : '');
        $common = 'id="' . $id . '" name="' . e($name) . '"' . ($req ? ' required aria-required="true"' : '') . (!empty($f['maxLength']) ? ' maxlength="' . (int) $f['maxLength'] . '"' : '')
            . (!empty($f['pattern']) ? ' pattern="' . e($f['pattern']) . '"' : '') . (!empty($f['autocomplete']) ? ' autocomplete="' . e($f['autocomplete']) . '"' : '')
            . ($err ? ' aria-invalid="true"' . ($firstInvalid ? ' autofocus' : '') : '') . ($describedBy !== '' ? ' aria-describedby="' . $describedBy . '"' : '');
        $inv = $err ? ' is-invalid' : '';
        if ($err) {
            $firstInvalid = false;
        }
        $html .= '<div class="' . (($f['col'] ?? 'full') === 'half' ? 'col-span-2 sm:col-span-1' : 'col-span-2') . '">';
        if ($type === 'select' || $type === 'country') {
            $options = $type === 'country' ? array_map(fn ($c) => ['value' => $c['name'], 'label' => $c['name']], phone_countries()) : ($f['options'] ?? []);
            $opts = '<option value="">' . e(($f['placeholder'] ?? 'Select ' . strtolower($f['label'])) . ($hideLabels && $req ? ' *' : '')) . '</option>';
            $openGroup = null;
            foreach ($options as $o) {
                $o = is_array($o) ? $o : ['value' => $o, 'label' => $o];
                $group = isset($o['group']) ? (string) $o['group'] : null;
                if ($group !== $openGroup) {
                    $opts .= ($openGroup !== null ? '</optgroup>' : '') . ($group !== null ? '<optgroup label="' . e($group) . '">' : '');
                    $openGroup = $group;
                }
                $opts .= '<option value="' . e($o['value']) . '"' . ($val !== null && (string) $val === (string) $o['value'] ? ' selected' : '') . '>' . e($o['label']) . '</option>';
            }
            $opts .= $openGroup !== null ? '</optgroup>' : '';
            $html .= $label . '<select ' . $common . ' class="form-input' . $inv . '">' . $opts . '</select>';
        } elseif ($type === 'textarea') {
            $html .= $label . '<textarea ' . $common . ' rows="' . (int) ($f['rows'] ?? 4) . '" class="form-input' . $inv . '" placeholder="' . e($ph) . '">' . e($val ?? '') . '</textarea>';
        } elseif ($type === 'checkbox') {
            $html .= '<div class="flex items-start gap-2.5"><input ' . $common . ' type="checkbox" value="1" class="form-check mt-0.5' . $inv . '"' . (pf_truthy($val ?? '') ? ' checked' : '') . '>'
                . '<label for="' . $id . '" class="text-sm">' . e($f['label']) . ($req ? '<span class="form-required"> *</span>' : '') . '</label></div>';
        } elseif ($type === 'tel') {
            // country-code selector (common countries; "Other" = type the number with its +code) + national number
            $cur = strtoupper((string) ($old[$name . '_country'] ?? $f['country'] ?? 'IN'));
            $regions = ef_phone_data()['regions'];
            $pref = array_values(array_unique(array_merge([$cur], phone_preferred_countries())));
            $opts = '';
            foreach ($pref as $iso) {
                if (($dial = (string) ($regions[$iso][0] ?? '')) !== '') {
                    $opts .= '<option value="' . e($iso) . '"' . ($iso === $cur ? ' selected' : '') . '>+' . e($dial) . ' ' . e((string) $regions[$iso][1]) . '</option>';
                }
            }
            $opts .= '<option value="">Other — type +code</option>';
            $html .= $label . '<div class="phone-field form-input' . $inv . ' flex items-stretch !p-0 focus-within:border-brand-500 focus-within:ring-4 focus-within:ring-brand-500/10">'
                . '<select name="' . e($name) . '_country" aria-label="Country calling code for ' . e($f['label']) . '" class="w-[6.25rem] shrink-0 cursor-pointer truncate rounded-l-[inherit] border-0 border-r border-black/10 bg-black/[.035] py-0 pl-2 pr-1 text-[14px] font-semibold text-inherit focus:outline-none focus:ring-2 focus:ring-inset focus:ring-accent-500">' . $opts . '</select>'
                . '<input ' . $common . ' type="tel" inputmode="tel" class="min-w-0 flex-1 rounded-r-[inherit] border-0 bg-transparent px-3.5 ' . ($compact ? 'py-2.5' : 'py-3') . ' text-sm text-inherit placeholder:text-slate-400 focus:outline-none focus:ring-0" placeholder="' . e($hideLabels ? $f['label'] . ($req ? ' *' : '') : ($f['placeholder'] ?? '')) . '"' . ($val !== null ? ' value="' . e($val) . '"' : '') . '></div>';
        } elseif ($type === 'state') {
            $listId = $id . '-states';
            $html .= $label . '<input ' . $common . ' type="text" list="' . $listId . '" class="form-input' . $inv . '" placeholder="' . e($ph) . '"' . ($val !== null ? ' value="' . e($val) . '"' : '') . '>'
                . '<datalist id="' . $listId . '">' . implode('', array_map(fn ($s) => '<option value="' . e($s) . '"></option>', address_india_states())) . '</datalist>';
        } elseif ($type === 'postal') {
            $iso = $countryOf($f);
            $html .= $label . '<input ' . $common . ' type="text" class="form-input' . $inv . '" placeholder="' . e($ph) . '"' . ($iso === 'IN' ? ' inputmode="numeric"' : '') . ($val !== null ? ' value="' . e($val) . '"' : '') . '>';
        } else {
            $html .= $label . '<input ' . $common . ' type="' . e($type) . '" class="form-input' . $inv . '" placeholder="' . e($ph) . '"' . ($type === 'email' ? ' inputmode="email" autocapitalize="off" spellcheck="false"' : '')
                . (isset($f['min']) ? ' min="' . e((string) $f['min']) . '"' : '') . (isset($f['max']) ? ' max="' . e((string) $f['max']) . '"' : '') . ($val !== null ? ' value="' . e($val) . '"' : '') . '>';
        }
        if (!empty($f['help'])) {
            $html .= '<p class="form-hint" id="' . $id . '-help">' . e($f['help']) . '</p>';
        }
        $html .= '<p class="form-error" id="' . $id . '-err" data-error-for="' . e($name) . '">' . e($err ?? '') . '</p></div>';
    }
    if (!empty($props['consent'])) {
        $cid = $fid . '-consent';
        $cerr = $errs['consent'] ?? null;
        $html .= '<div class="col-span-2"><div class="flex items-start gap-2.5"><input id="' . $cid . '" name="consent" type="checkbox" value="1" required aria-required="true" class="form-check mt-0.5' . ($cerr ? ' is-invalid' : '') . '"'
            . ($cerr ? ' aria-invalid="true" aria-describedby="' . $cid . '-err"' . ($firstInvalid ? ' autofocus' : '') : '') . (pf_truthy($old['consent'] ?? '') ? ' checked' : '') . '>'
            . '<label for="' . $cid . '" class="enquiry-consent text-sm">' . e($props['consent']) . '<span class="form-required"> *</span></label></div>'
            . '<p class="form-error" id="' . $cid . '-err" data-error-for="consent">' . e($cerr ?? '') . '</p></div>';
    }
    if ($props['captcha']) {
        $html .= '<noscript><p class="col-span-2 form-hint">This form uses an automatic spam check that needs JavaScript. Please enable JavaScript, or call us on ' . e((string) setting('phone', '')) . '.</p></noscript>';
    }
    $html .= '<div class="col-span-2 pt-1"><button type="submit" class="btn btn-accent btn-shine w-full">' . e($props['submitLabel'] ?? 'Submit Enquiry') . icon('arrow-right', 'h-4 w-4') . '</button><p class="form-message" data-form-message></p></div></form></div>';
    $out = island('EnquiryForm', $props, $html);
    if ($footer !== '' || $wrapId !== '') {
        $out = '<div class="enquiry-stack' . ($footer !== '' ? ' has-footer' : '') . '"' . ($wrapId !== '' ? ' id="' . e($wrapId) . '"' : '') . '>' . $out . ($footer !== '' ? '<div class="enquiry-strip">' . $footer . '</div>' : '') . '</div>';
    }
    return $out;
}

/**
 * Countdown to a real deadline (island Countdown). Returns '' when there is no future deadline (no fake urgency).
 *   echo countdown(site_admissions_deadline(), ['label' => 'Application Closes in']);
 * @param int|null $deadline unix timestamp (default site_admissions_deadline())
 * @param array    $o label (text before the time), variant ('inline' | 'boxes'), seconds (bool, default false)
 */
function countdown(?int $deadline = null, array $o = []): string
{
    $deadline ??= site_admissions_deadline();
    if (!$deadline || $deadline <= time()) {
        return '';
    }
    $diff = $deadline - time();
    $d = intdiv($diff, 86400);
    $h = intdiv($diff % 86400, 3600);
    $m = intdiv($diff % 3600, 60);
    $variant = ($o['variant'] ?? 'inline') === 'boxes' ? 'boxes' : 'inline';
    $props = ['deadline' => date('c', $deadline), 'label' => (string) ($o['label'] ?? ''), 'variant' => $variant, 'seconds' => !empty($o['seconds'])];
    $label = $props['label'] !== '' ? '<span class="font-normal">' . e($props['label']) . '</span> ' : '';
    $fallback = $variant === 'boxes'
        ? '<span class="countdown countdown-boxes">' . $label . '<span class="countdown-box"><b>' . $d . '</b><small>Days</small></span><span class="countdown-box"><b>' . $h . '</b><small>Hours</small></span><span class="countdown-box"><b>' . $m . '</b><small>Mins</small></span></span>'
        : '<span class="countdown">' . $label . '<time datetime="' . e($props['deadline']) . '">' . $d . 'd ' . $h . 'h ' . $m . 'm</time></span>';
    return island('Countdown', $props, $fallback, ['tag' => 'span', 'class' => 'inline-flex']);
}

/**
 * Skeleton placeholders that resolve into cards fetched from a JSON endpoint (island SkeletonList).
 * @param array $props endpoint (GET URL returning api_ok(items[])), count, variant (card|list|event), gridClass,
 *                     emptyText, viewAll {label,url}
 */
function skeleton_list(array $props): string
{
    $count = (int) ($props['count'] ?? 3);
    $variant = $props['variant'] ?? 'card';
    $one = $variant === 'card'
        ? '<div class="overflow-hidden rounded-2xl border border-slate-200 bg-white" aria-hidden="true"><span class="skeleton block aspect-[16/10]"></span><span class="block space-y-3 p-5"><span class="skeleton block h-3 w-1/3 rounded"></span><span class="skeleton block h-5 w-11/12 rounded"></span><span class="skeleton block h-3 w-full rounded"></span><span class="skeleton block h-3 w-2/3 rounded"></span></span></div>'
        : '<div class="flex gap-4 rounded-2xl border border-slate-200 bg-white p-4" aria-hidden="true"><span class="skeleton h-16 w-16 shrink-0 rounded-2xl"></span><span class="flex-1 space-y-2.5 py-1"><span class="skeleton block h-3 w-1/4 rounded"></span><span class="skeleton block h-4 w-4/5 rounded"></span><span class="skeleton block h-3 w-1/2 rounded"></span></span></div>';
    $grid = $variant === 'card' ? 'grid gap-6 ' . ($props['gridClass'] ?? 'sm:grid-cols-2 lg:grid-cols-3') : 'grid gap-3';
    $fallback = '<div class="' . e($grid) . '" role="status" aria-busy="true"><span class="sr-only">Loading…</span>' . str_repeat($one, max(1, $count)) . '</div>'
        . (!empty($props['viewAll']) ? '<noscript><a href="' . e(cms_link($props['viewAll']['url'])) . '" class="link-arrow mt-6">' . e($props['viewAll']['label']) . '</a></noscript>' : '');
    if (!empty($props['viewAll']['url'])) {
        $props['viewAll']['url'] = cms_link($props['viewAll']['url']);
    }
    return island('SkeletonList', $props, $fallback);
}

/**
 * Auto-scrolling list of cards (island AutoScrollCards) — events, notices, news tickers.
 * @param string[] $items HTML of each card
 * @param array    $props direction (vertical|horizontal), speed (px/s), height (px, vertical), ariaLabel
 */
function auto_scroll_cards(array $items, array $props = []): string
{
    $vertical = ($props['direction'] ?? 'vertical') === 'vertical';
    $fallback = '<div class="autoscroll ' . ($vertical ? 'autoscroll-y' : 'autoscroll-x') . ' is-static" style="' . ($vertical ? 'height:' . (int) ($props['height'] ?? 420) . 'px' : '') . '" role="region" aria-label="' . e($props['ariaLabel'] ?? 'Latest updates') . '">'
        . '<div class="autoscroll-track" data-slot="items">' . implode('', $items) . '</div></div>';
    return island('AutoScrollCards', $props, $fallback);
}

/**
 * Animated journey / timeline (island ProgressSteps), e.g. the 5-step admission process.
 * @param array $steps [['title' => 'Explore Programs', 'text' => '…', 'icon' => 'search'], …]
 * @param array $props orientation (auto|horizontal|vertical), cta {label,url}, theme (light|dark)
 */
function progress_steps(array $steps, array $props = []): string
{
    $props['steps'] = array_values($steps);
    if (!empty($props['cta']['url'])) {
        $props['cta']['url'] = cms_link($props['cta']['url']);
    }
    $orientation = $props['orientation'] ?? 'auto';
    $html = '<div class="steps ' . ($orientation === 'horizontal' ? 'steps-h' : ($orientation === 'vertical' ? 'steps-v' : 'steps-auto')) . (($props['theme'] ?? '') === 'dark' ? ' steps-dark' : '') . '"><div class="steps-track" style="--n:' . count($steps) . '"><span class="steps-line" aria-hidden="true"><span class="steps-line-fill" style="transform:scale(1)"></span></span><ol class="steps-list">';
    foreach ($props['steps'] as $i => $s) {
        $html .= '<li class="step is-reached"><span class="step-icon">' . (!empty($s['icon']) ? icon($s['icon'], 'h-6 w-6') : '<span class="font-display text-lg font-medium">' . ($i + 1) . '</span>') . '</span>'
            . '<span class="step-body"><span class="step-num">STEP ' . sprintf('%02d', $i + 1) . '</span><span class="step-title">' . e($s['title']) . '</span>' . (!empty($s['text']) ? '<span class="step-text">' . e($s['text']) . '</span>' : '') . '</span></li>';
    }
    $html .= '</ol></div>' . (!empty($props['cta']) ? '<a href="' . e($props['cta']['url']) . '" class="btn btn-accent btn-shine mt-8">' . e($props['cta']['label']) . icon('arrow-right', 'h-4 w-4') . '</a>' : '') . '</div>';
    return island('ProgressSteps', $props, $html);
}

/* ============================================================================ Listing view modes */

/** Default view mode for a listing key: setting view_mode_{key} → setting view_mode_default → $fallback. */
function view_mode_default(string $key, string $fallback = 'grid'): string
{
    $v = (string) setting('view_mode_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($key)), '') ?: (string) setting('view_mode_default', '');
    return in_array($v, ['grid', 'list', 'compact', 'detailed'], true) ? $v : $fallback;
}

/**
 * Accessible segmented control (radiogroup with icons) switching a listing between Grid / List / Compact / Detailed.
 * Pair it with view_mode_open($key) … view_mode_close() around the items (the same $key). Persists per key in
 * localStorage (core/viewmode.ts); SSR default from settings (view_mode_default()).
 *   echo view_mode_toggle('programs');   echo view_mode_open('programs');  foreach … '<article class="view-item">…' ;  echo view_mode_close();
 */
function view_mode_toggle(string $key, array $modes = ['grid', 'list', 'compact', 'detailed'], ?string $default = null, string $class = ''): string
{
    $default ??= view_mode_default($key);
    $meta = ['grid' => ['layout-grid', 'Grid view'], 'list' => ['list', 'List view'], 'compact' => ['list-checks', 'Compact view'], 'detailed' => ['panels-top-left', 'Detailed view']];
    $html = '<div class="view-toggle' . ($class !== '' ? ' ' . e($class) : '') . '" role="radiogroup" aria-label="View mode" data-view-toggle="' . e($key) . '" data-view-default="' . e($default) . '">';
    foreach ($modes as $m) {
        if (!isset($meta[$m])) {
            continue;
        }
        $on = $m === $default;
        $html .= '<button type="button" role="radio" class="view-toggle-btn' . ($on ? ' is-active' : '') . '" data-view-mode="' . $m . '" aria-checked="' . ($on ? 'true' : 'false') . '" tabindex="' . ($on ? '0' : '-1') . '" title="' . e($meta[$m][1]) . '">'
            . icon($meta[$m][0], 'h-4 w-4') . '<span class="sr-only sm:not-sr-only sm:ml-1.5">' . e(ucfirst($m)) . '</span></button>';
    }
    return $html . '</div>';
}

/**
 * Open a view-mode container: `.view-host` with data-view + an inline bootstrap that applies the visitor's saved mode
 * before the items are parsed (no layout shift). Items: `.view-item` with optional parts `.vm-media` (image),
 * `.vm-body`, `.vm-text` (hidden in compact) and `.vm-extra` (only in detailed).
 * @param array $o default (mode), class, id, tag (div|ul)
 */
function view_mode_open(string $key, array $o = []): string
{
    $mode = $o['default'] ?? view_mode_default($key);
    $tag = in_array($o['tag'] ?? 'div', ['div', 'ul', 'ol', 'section'], true) ? ($o['tag'] ?? 'div') : 'div';
    $GLOBALS['__view_mode_tags'][] = $tag;
    $js = '(function(e){try{var v=localStorage.getItem(' . js_json('gimt.view.' . $key) . ');if(/^(grid|list|compact|detailed)$/.test(v||""))e.setAttribute("data-view",v)}catch(x){}})(document.currentScript.parentNode)';
    return '<' . $tag . ' class="view-host' . (!empty($o['class']) ? ' ' . e($o['class']) : '') . '"' . (!empty($o['id']) ? ' id="' . e($o['id']) . '"' : '')
        . ' data-view="' . e($mode) . '" data-view-key="' . e($key) . '"><script' . site_nonce_attr() . '>' . $js . '</script>';
}

function view_mode_close(): string
{
    $tag = array_pop($GLOBALS['__view_mode_tags']) ?? 'div';
    return '</' . $tag . '>';
}

/* ============================================================================ CMS placements (docs/CMS.md §4 / §5)
 * Website CMS › Banners (placements page_header, popup, strip) and › Announcements (types banner, popup) — live rows only
 * (status active + inside the schedule, site_banners() / site_announcements()). Every helper returns '' when nothing is
 * live, so pages render exactly as before without CMS data. */

/** First live banner of a placement that has a heading (cached per request). */
function site_live_banner(string $placement): ?array
{
    static $cache = [];
    if (!array_key_exists($placement, $cache)) {
        $cache[$placement] = null;
        foreach (site_banners($placement) as $b) {
            if (trim((string) ($b['title'] ?? '')) !== '') {
                $cache[$placement] = $b;
                break;
            }
        }
    }
    return $cache[$placement];
}

/** Banner buttons (cta / cta2) as button_link()s; $variants = [first, second]. */
function site_banner_buttons(array $b, array $variants = ['apply', 'brochure'], array $o = []): string
{
    $html = '';
    foreach ([['cta_text', 'cta_url'], ['cta2_text', 'cta2_url']] as $i => [$t, $u]) {
        $label = trim((string) ($b[$t] ?? ''));
        $url = trim((string) ($b[$u] ?? ''));
        if ($label !== '' && $url !== '') {
            $html .= button_link($label, $url, $variants[$i] ?? 'brochure', ['size' => $o['size'] ?? '', 'icon' => $i ? '' : 'arrow-right']);
        }
    }
    return $html;
}

/** <picture> for a banner image (mobile_image below 640 px when set). Decorative unless image_alt is filled in. */
function site_banner_picture(array $b, string $class = '', array $o = []): string
{
    $desk = trim((string) ($b['desktop_image'] ?? ''));
    $mob = trim((string) ($b['mobile_image'] ?? ''));
    if ($desk === '' && $mob === '') {
        return '';
    }
    $src = site_image($desk !== '' ? $desk : $mob);
    return '<picture>' . ($mob !== '' && $desk !== '' ? '<source media="(max-width: 639px)" srcset="' . e(site_image($mob)) . '">' : '')
        . '<img src="' . e($src) . '" alt="' . e((string) ($b['image_alt'] ?? '')) . '" class="' . e($class) . '"'
        . ' width="' . (int) ($o['width'] ?? 640) . '" height="' . (int) ($o['height'] ?? 420) . '" loading="' . (($o['eager'] ?? false) ? 'eager' : 'lazy') . '" decoding="async"></picture>';
}

/**
 * Announcements of type "banner": dismissible alert bars above the header (closures, deadlines). Yellow = urgency
 * (Design v3), navy text. Max 2 bars; a dismissed bar stays hidden in this browser until its text changes (the inline
 * script hides it before the first paint — no flash / layout shift). Rendered by includes/header.php on every page.
 */
function site_alert_bars(): string
{
    $html = '';
    $live = array_values(array_filter(site_announcements('banner'), fn ($a) => trim((string) ($a['title'] ?? '')) !== ''));
    foreach (array_slice($live, 0, 2) as $a) {
        $key = 'gimt.alert.' . (int) $a['id'] . '.' . substr(md5($a['title'] . '|' . ($a['link'] ?? '') . '|' . ($a['link_text'] ?? '')), 0, 6);
        $link = trim((string) ($a['link'] ?? ''));
        $linkText = trim((string) ($a['link_text'] ?? '')) ?: 'Read more';
        $html .= '<div class="alert-bar no-print" role="region" aria-label="Important notice" data-dismiss="' . e($key) . '">'
            . '<p class="alert-bar-inner"><span class="alert-bar-icon">' . icon('megaphone', '') . '</span>'
            . '<span class="alert-bar-text">' . e(trim((string) $a['title'])) . '</span>'
            . ($link !== '' ? '<a class="alert-bar-link" href="' . e(cms_link($link)) . '">' . e($linkText) . icon('arrow-right', '') . '</a>' : '')
            . '</p><button type="button" class="alert-bar-close" data-dismiss-close aria-label="Dismiss this notice">' . icon('x', '') . '</button></div>'
            . '<script' . site_nonce_attr() . '>(function(e){try{if(e&&localStorage.getItem(e.getAttribute("data-dismiss"))==="1")e.classList.add("is-dismissed")}catch(x){}})(document.currentScript.previousElementSibling)</script>';
    }
    return $html;
}

/**
 * Banner placement "page_header": a wide promotional card under the page hero of inner pages (page_hero() prints it on
 * Programs, Admissions, Academics, Campus, Placements, Faculty, Alumni and About — page_hero option 'promo' => true/false
 * overrides). First live banner: image, eyebrow (gold pill), heading + highlighted line, sub-heading, up to 2 buttons.
 */
function site_page_promo(): string
{
    $b = site_live_banner('page_header');
    if (!$b) {
        return '';
    }
    $hl = trim((string) ($b['highlight'] ?? ''));
    $eyebrow = trim((string) ($b['eyebrow'] ?? ''));
    $sub = trim((string) ($b['subheading'] ?? ''));
    $pic = site_banner_picture($b, 'promo-card-img', ['width' => 480, 'height' => 320]);
    $buttons = site_banner_buttons($b, ['explore', 'brochure'], ['size' => 'sm']);
    return '<section class="promo-card-wrap no-print" aria-label="' . e(trim((string) $b['title'])) . '"><div class="container-site">'
        . '<div class="promo-card' . ($pic ? ' has-media' : '') . '"' . reveal_attr('fade-up') . '>'
        . ($pic ? '<div class="promo-card-media">' . $pic . '</div>' : '')
        . '<div class="promo-card-body">'
        . ($eyebrow !== '' ? '<p class="promo-card-eyebrow">' . gold_highlight($eyebrow, ['variant' => 'pill', 'icon' => 'sparkles']) . '</p>' : '')
        . '<h2 class="promo-card-title">' . e(trim((string) $b['title'])) . ($hl !== '' ? ' <span class="promo-card-hl">' . e($hl) . '</span>' : '') . '</h2>'
        . ($sub !== '' ? '<p class="promo-card-text">' . e($sub) . '</p>' : '')
        . '</div>'
        . ($buttons !== '' ? '<div class="promo-card-actions">' . $buttons . '</div>' : '')
        . '</div></div></section>';
}

/**
 * Banner placement "strip": slim full-width navy promo bar between homepage sections (index.php prints it after the
 * Programs section). Round thumbnail, gold eyebrow pill, heading + sub-heading, one or two buttons.
 */
function site_promo_strip(): string
{
    $b = site_live_banner('strip');
    if (!$b) {
        return '';
    }
    $eyebrow = trim((string) ($b['eyebrow'] ?? ''));
    $sub = trim((string) ($b['subheading'] ?? ''));
    $hl = trim((string) ($b['highlight'] ?? ''));
    $pic = site_banner_picture($b, 'promo-strip-img', ['width' => 160, 'height' => 160]);
    $buttons = site_banner_buttons($b, ['apply', 'outline-light'], ['size' => 'sm']);
    return '<section class="promo-strip-wrap no-print" aria-label="' . e(trim((string) $b['title'])) . '"><div class="container-site">'
        . '<div class="promo-strip' . ($pic ? ' has-media' : '') . '"' . reveal_attr('fade-up') . '>'
        . '<span class="promo-strip-glow" aria-hidden="true"></span>'
        . ($pic ? '<div class="promo-strip-media">' . $pic . '</div>' : '')
        . '<div class="promo-strip-body">'
        . ($eyebrow !== '' ? '<p class="promo-strip-eyebrow">' . gold_highlight($eyebrow, ['variant' => 'pill', 'icon' => 'calendar-check']) . '</p>' : '')
        . '<p class="promo-strip-title">' . e(trim((string) $b['title'])) . ($hl !== '' ? ' <span class="promo-strip-hl">' . e($hl) . '</span>' : '') . '</p>'
        . ($sub !== '' ? '<p class="promo-strip-text">' . e($sub) . '</p>' : '')
        . '</div>'
        . ($buttons !== '' ? '<div class="promo-strip-actions">' . $buttons . '</div>' : '')
        . '</div></div></section>';
}

/**
 * The notice popup for this page, or null: on the homepage the first live "popup" banner (Banners › Home popup),
 * otherwise (or when there is none) the first live announcement of type "popup". Never on /apply, /contact, campaign
 * landings (minimal header) or error pages. Returns ['kind' => banner|announcement, 'row' => …, 'key' => storage key].
 */
function site_notice_popup_data(): ?array
{
    $page = $GLOBALS['__site_page'] ?? [];
    $active = (string) ($page['active'] ?? '');
    if (($page['header'] ?? 'full') === 'minimal' || in_array($active, ['apply', 'contact', 'admissions-open'], true) || (int) (http_response_code() ?: 200) >= 400) {
        return null;
    }
    $row = $active === 'home' ? site_live_banner('popup') : null;
    $kind = 'banner';
    if (!$row) {
        $kind = 'announcement';
        foreach (site_announcements('popup') as $a) {
            if (trim((string) ($a['title'] ?? '')) !== '') {
                $row = $a;
                break;
            }
        }
    }
    if (!$row) {
        return null;
    }
    $sig = $kind === 'banner'
        ? $row['title'] . '|' . ($row['subheading'] ?? '') . '|' . ($row['cta_url'] ?? '') . '|' . ($row['desktop_image'] ?? '')
        : $row['title'] . '|' . ($row['content'] ?? '') . '|' . ($row['link'] ?? '');
    // admin banner preview: a fresh key every time, so the popup opens even after it was closed before
    $previewing = $kind === 'banner' && function_exists('site_banner_preview') && (int) (site_banner_preview()['id'] ?? 0) === (int) $row['id'];
    return ['kind' => $kind, 'row' => $row, 'key' => 'gimt.notice.' . ($kind === 'banner' ? 'b' : 'a') . (int) $row['id'] . '.' . substr(md5($sig), 0, 6) . ($previewing ? '.p' . bin2hex(random_bytes(3)) : '')];
}

/**
 * Notice popup (CMS "Home popup" banner / "Popup" announcement): a light card — image | text on wide screens (image on
 * top on phones), or a text card under a gold header for announcements. Opened automatically once per browser session
 * by core/popup.ts (data-notice-delay seconds after load; phones only after 35 % scroll or 20 s; never on top of another
 * layer; on the homepage the enquiry popup goes first and the notice waits for a later page view); ?popup=notice opens it
 * immediately (previews). role=dialog, focus trap, Esc, focus return (core/overlays.ts); a click on its links closes it.
 */
function notice_modal(?array $d = null): string
{
    $d ??= site_notice_popup_data();
    if (!$d) {
        return '';
    }
    $r = $d['row'];
    $id = 'notice-modal';
    if ($d['kind'] === 'banner') {
        $eyebrow = trim((string) ($r['eyebrow'] ?? ''));
        $text = trim((string) ($r['subheading'] ?? ''));
        $hl = trim((string) ($r['highlight'] ?? ''));
        $pic = site_banner_picture($r, 'npop-img', ['width' => 560, 'height' => 640]);
        $buttons = site_banner_buttons($r, ['apply', 'brochure']);
    } else {
        $eyebrow = 'Announcement';
        $text = trim((string) ($r['content'] ?? ''));
        $hl = '';
        $pic = '';
        $link = trim((string) ($r['link'] ?? ''));
        $buttons = $link !== '' ? button_link(trim((string) ($r['link_text'] ?? '')) ?: 'Read more', $link, 'apply') : '';
    }
    $title = trim((string) $r['title']);
    return '<div id="' . $id . '" class="modal npop-modal hidden" role="dialog" aria-modal="true" aria-labelledby="' . $id . '-title"'
        . ($text !== '' ? ' aria-describedby="' . $id . '-text"' : '') . ' data-modal data-notice-popup data-notice-key="' . e($d['key']) . '" data-notice-delay="3">'
        . '<div class="modal-scrim" data-modal-close></div>'
        . '<div class="modal-card npop light-scope' . ($pic ? ' has-media' : '') . '" tabindex="-1">'
        . '<button type="button" class="epop-x" data-modal-close aria-label="Close">' . icon('x', 'h-5 w-5') . '</button>'
        . ($pic
            ? '<div class="npop-media">' . $pic . '<span class="npop-quarter" aria-hidden="true"></span></div>'
            : '<div class="npop-head" aria-hidden="true"><span class="npop-dots"></span><span class="npop-head-icon">' . icon('megaphone', '') . '</span></div>')
        . '<div class="npop-body">'
        . ($eyebrow !== '' ? '<p class="npop-eyebrow">' . gold_highlight($eyebrow, ['variant' => 'pill']) . '</p>' : '')
        . '<h2 class="npop-title" id="' . $id . '-title">' . e($title) . ($hl !== '' ? ' <span class="npop-hl">' . e($hl) . '</span>' : '') . '</h2>'
        . ($text !== '' ? '<p class="npop-text" id="' . $id . '-text">' . e($text) . '</p>' : '')
        . ($buttons !== '' ? '<div class="npop-actions">' . $buttons . '</div>' : '')
        . '</div></div></div>';
}
