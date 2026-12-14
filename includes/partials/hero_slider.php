<?php
/**
 * Homepage hero "slider" layout: text (changes per slide) · enquiry form (stays, so typed values are never lost) · person photo on
 * the far right (changes per slide), on a background whose colours follow the slide.
 *
 * Everything is edited in Admin › Website CMS › Home Page Sections › Hero (fields: cms_section_types()['hero'], colour themes:
 * cms_hero_themes()). Slide 1 = the main fields of the section, slides 2–6 = the "More slides" list.
 * Styles: assets/css/src/refine-hero.css. Behaviour: assets/js/hero.js (without JavaScript the first slide shows).
 */
declare(strict_types=1);

/** The slides to show: [['title','highlight','eyebrow','text','cta','cta2','photo','alt','size','shift','vars'], …] (first = main fields). */
function hx_slides(array $s): array
{
    $c = $s['content'];
    $session = hm_session();
    $badge = trim((string) ($c['badge'] ?? ''));
    if ($badge === '' && $session && (int) $session['admissions_open'] === 1) {
        $badge = (string) setting('admissions_open_text', 'Admissions Open for ' . $session['name']);
    }
    $rows = [['eyebrow' => $badge, 'title' => $s['title'], 'highlight' => $c['highlight'] ?? '', 'text' => $s['subtitle'], 'cta' => $c['primary_cta'] ?? null, 'cta2' => $c['secondary_cta'] ?? null,
        'photo' => $c['person_image'] ?? '', 'alt' => $c['image_alt'] ?? '', 'photo_size' => $c['photo_size'] ?? 100, 'photo_shift' => $c['photo_shift'] ?? 0,
        'theme' => $c['theme'] ?? 'royal', 'color1' => $c['color1'] ?? '', 'color2' => $c['color2'] ?? '', 'color3' => $c['color3'] ?? '']];
    foreach ((array) ($c['slides'] ?? cms_default_hero_slides()) as $sl) {
        if (is_array($sl) && trim((string) ($sl['title'] ?? '')) !== '') {
            $rows[] = $sl;
        }
    }
    $out = [];
    foreach (array_slice($rows, 0, 6) as $i => $r) {
        $photo = trim((string) ($r['photo'] ?? ''));
        if ($photo === '' || cms_photo_hidden($photo)) {
            $photo = 'assets/images/site/lp-hero-counsellor.webp';
        }
        $out[] = [
            'eyebrow' => trim((string) ($r['eyebrow'] ?? '')), 'title' => trim((string) $r['title']), 'highlight' => trim((string) ($r['highlight'] ?? '')), 'text' => trim((string) ($r['text'] ?? '')),
            'cta' => hm_link($r['cta'] ?? null, $i === 0 ? ['label' => 'Apply for Admission', 'url' => '/apply'] : null), 'cta2' => hm_link($r['cta2'] ?? null),
            'photo' => $photo, 'alt' => trim((string) ($r['alt'] ?? '')) ?: 'GIMT student',
            'size' => max(60, min(150, (int) ($r['photo_size'] ?? 100) ?: 100)), 'shift' => max(-40, min(40, (int) ($r['photo_shift'] ?? 0))),
            'cutout' => hx_has_alpha($photo), 'vars' => hx_vars(cms_hero_theme_colors((string) ($r['theme'] ?? 'royal'), [$r['color1'] ?? '', $r['color2'] ?? '', $r['color3'] ?? ''])),
        ];
    }
    return $out;
}

/** Colours of a theme as CSS custom properties (one line, used in style="" and data-hx-vars=""). */
function hx_vars(array $t): string
{
    $out = '';
    foreach ($t as $k => $v) {
        $out .= '--' . $k . ':' . $v . ';';
    }
    return $out;
}

/** True when a photo has a transparent background (PNG / WebP with alpha): it then stands free, other photos fill the frame. */
function hx_has_alpha(string $path): bool
{
    $file = APP_ROOT . '/' . ltrim((string) parse_url($path, PHP_URL_PATH), '/');
    $h = preg_match('/\.(png|webp)$/i', $file) && is_file($file) ? (string) @file_get_contents($file, false, null, 0, 4096) : '';
    if (str_starts_with($h, "\x89PNG") && strlen($h) > 26) {
        return in_array(ord($h[25]), [4, 6], true) || str_contains($h, 'tRNS');
    }
    if (strlen($h) > 25 && str_starts_with($h, 'RIFF')) {
        return match (substr($h, 12, 4)) {
            'VP8X' => (ord($h[20]) & 0x10) !== 0,
            'VP8L' => (ord($h[24]) & 0x10) !== 0,
            default => false,
        };
    }
    return false;
}

/** Button of a slide: filled in the theme's button colour, or a light outline. */
function hx_button(?array $link, bool $solid): string
{
    if (!$link) {
        return '';
    }
    $file = str_contains($link['url'], 'brochure=');
    return '<a href="' . e($link['href']) . '" class="hx-btn ' . ($solid ? 'is-solid' : 'is-line') . '"' . ($file ? ' target="_blank" rel="noopener"' : '') . '>'
        . '<span>' . e($link['label']) . '</span><i>' . icon($file ? 'download' : 'arrow-right', 'h-4 w-4') . '</i></a>';
}

/** Person photo of slide $i (the first one loads at once, the others when the page is ready: data-src). */
function hx_photo(array $sl, int $i): string
{
    $sizes = '(min-width: 1280px) 420px, 340px';
    $v = site_image_variants($sl['photo']);
    [$w, $h] = $v ? [$v['w'], $v['h']] : (@getimagesize(APP_ROOT . '/' . ltrim($sl['photo'], '/')) ?: [900, 1100]);
    $src = site_image($sl['photo']);
    $attr = $i === 0
        ? 'src="' . e($src) . '"' . ($v ? ' srcset="' . e($v['srcset']) . '" sizes="' . e($sizes) . '"' : '') . ' fetchpriority="high"'
        : 'data-src="' . e($src) . '"' . ($v ? ' data-srcset="' . e($v['srcset']) . '" data-sizes="' . e($sizes) . '"' : '');
    return '<div class="hx-person' . ($i === 0 ? ' is-active' : '') . ($sl['cutout'] ? '' : ' is-photo') . '" data-hx-person style="--size:' . ($sl['size'] / 100) . ';--shift:' . $sl['shift'] . '%">'
        . '<img ' . $attr . ' alt="' . e($sl['alt']) . '" width="' . (int) $w . '" height="' . (int) $h . '" decoding="async" draggable="false"></div>';
}

function hm_render_hero_slider(array $s): string
{
    $c = $s['content'];
    $slides = hx_slides($s);
    $n = count($slides);
    $pick = fn (string $k, array $ok, string $d): string => in_array($c[$k] ?? $d, $ok, true) ? (string) ($c[$k] ?? $d) : $d;
    $showForm = (bool) ($c['show_form'] ?? true);
    $effect = $pick('effect', ['slide', 'zoom', 'rise', 'fade'], 'slide');
    $decor = $pick('decor', ['full', 'soft', 'none'], 'full');
    $shape = $pick('photo_shape', ['arch', 'circle', 'card', 'none'], 'arch');
    $seconds = max(0, min(20, (int) ($c['seconds'] ?? 7)));
    $cls = 'hx hx-fx-' . $effect . ' hx-decor-' . $decor . ' hx-shape-' . $shape . ' hx-btn-' . $pick('button_style', ['pill', 'rounded', 'square'], 'pill')
        . ' hx-form-' . $pick('form_style', ['color', 'white', 'dark'], 'color') . ' hx-photo-' . $pick('photo_side', ['right', 'middle'], 'right') . ($showForm ? '' : ' hx-no-form');

    $h = '<section id="top" class="' . $cls . '" aria-labelledby="hm-hero-title" data-hx style="' . e($slides[0]['vars']) . '--secs:' . ($seconds ?: 7) . 's">';
    $h .= '<div class="hx-bg" aria-hidden="true"><span class="hx-glow"></span><span class="hx-glow is-2"></span>'
        . ($decor === 'full' ? '<span class="hx-grid-lines"></span>' . implode('', array_map(fn ($p) => '<svg class="hx-spark" style="' . $p . '" viewBox="0 0 24 24"><path d="M12 0c1 7 4 10 12 12-8 2-11 5-12 12-1-7-4-10-12-12C8 10 11 7 12 0Z"/></svg>',
            ['left:3%;top:16%;--d:0s;--s:16px', 'left:39%;top:9%;--d:1.2s;--s:20px', 'left:47%;bottom:15%;--d:2.1s;--s:13px', 'right:3%;top:12%;--d:.7s;--s:24px', 'right:27%;top:26%;--d:2.8s;--s:14px'])) : '') . '</div>';
    $h .= '<div class="container-site hx-grid">';

    // ---- text
    $h .= '<div class="hx-copy"><div class="hx-slides" data-hx-slides>';
    foreach ($slides as $i => $sl) {
        $tag = $i === 0 ? 'h1' : 'p';
        $h .= '<div class="hx-slide' . ($i === 0 ? ' is-active' : '') . '" data-hx-slide data-hx-vars="' . e($sl['vars']) . '"' . ($n > 1 ? ' role="group" aria-roledescription="slide" aria-label="' . ($i + 1) . ' of ' . $n . '"' : '') . ($i ? ' inert' : '') . '>'
            . ($sl['eyebrow'] !== '' ? '<p class="hx-eyebrow"><span></span>' . e($sl['eyebrow']) . '</p>' : '')
            . '<' . $tag . ($i === 0 ? ' id="hm-hero-title"' : '') . ' class="hx-title"><span class="hx-line"><span>' . e($sl['title']) . '</span></span>'
            . ($sl['highlight'] !== '' ? ' <span class="hx-line is-hl"><span>' . e($sl['highlight']) . '</span></span>' : '')
            . ' <span class="hx-inst">' . e(institute_name()) . '</span></' . $tag . '>'
            . ($sl['text'] !== '' ? '<p class="hx-text">' . e($sl['text']) . '</p>' : '')
            . ($sl['cta'] || $sl['cta2'] ? '<div class="hx-actions">' . hx_button($sl['cta'], true) . hx_button($sl['cta2'], false) . '</div>' : '')
            . '</div>';
    }
    $h .= '</div>';
    if ($n > 1) {
        $h .= '<div class="hx-controls" data-hx-controls hidden role="group" aria-label="Slides">'
            . '<button type="button" class="hx-arrow" data-hx-prev aria-label="Previous slide">' . icon('chevron-left', 'h-5 w-5') . '</button><div class="hx-dots">';
        foreach ($slides as $i => $sl) {
            $h .= '<button type="button" class="hx-dot" data-hx-dot aria-label="Slide ' . ($i + 1) . ': ' . e(trim($sl['title'] . ' ' . $sl['highlight'])) . '"' . ($i === 0 ? ' aria-current="true"' : '') . '><span></span></button>';
        }
        $h .= '</div><button type="button" class="hx-arrow" data-hx-next aria-label="Next slide">' . icon('chevron-right', 'h-5 w-5') . '</button>'
            . ($seconds ? '<button type="button" class="hx-arrow is-pause" data-hx-pause aria-label="Pause the slides">' . icon('pause', 'h-4 w-4 is-pause-icon') . icon('play', 'h-4 w-4 is-play-icon') . '</button>' : '') . '</div>';
    }
    $fees = ($c['show_fees'] ?? true) ? hm_hero_fees() : [];
    $degrees = ($c['show_programs'] ?? true) ? hm_hero_degrees() : [];
    if ($fees || $degrees) {
        $h .= '<div class="hx-facts">' . ($fees ? '<p>Yearly fee: ' . implode(', ', array_map(fn ($label, $fee) => e(str_replace(' programs', '', strtolower($label))) . ' from <strong>' . e($fee) . '</strong>', array_keys($fees), $fees)) . '</p>' : '');
        if ($degrees) {
            $h .= '<ul aria-label="Degree programs">';
            foreach ($degrees as $p) {
                $h .= '<li><a href="' . e(site_url('programs/' . $p['slug'])) . '">' . e($p['short_name']) . '</a></li>';
            }
            $h .= '</ul>';
        }
        $h .= '</div>';
    }
    if ($approvals = site_approvals()) {
        $h .= '<div class="mt-8 max-w-xl">' . approvals_card($approvals) . '</div>';
    }
    $h .= '</div>';

    // ---- person photo (far right from 1280 px, between text and form on smaller screens)
    $h .= '<div class="hx-figure" data-hx-figure>'
        . ($decor === 'full' ? '<span class="hx-ring" aria-hidden="true"></span><span class="hx-ring is-2" aria-hidden="true"></span>' : '')
        . '<span class="hx-shape" aria-hidden="true"></span><div class="hx-persons">';
    foreach ($slides as $i => $sl) {
        $h .= hx_photo($sl, $i);
    }
    $h .= '</div>';
    if ($decor !== 'none') {
        $chips = array_slice(array_values(array_filter((array) ($c['chips'] ?? []), fn ($ch) => trim((string) ($ch['label'] ?? '')) !== '')), 0, 3);
        if ($chips) {
            $h .= '<ul class="hx-chips" aria-label="Highlights">';
            foreach ($chips as $i => $ch) {
                $h .= '<li style="--n:' . $i . '"><i>' . icon((string) ($ch['icon'] ?? '') ?: 'sparkles', 'h-4 w-4') . '</i>' . e($ch['label']) . '</li>';
            }
            $h .= '</ul>';
        }
    }
    $h .= '</div>';

    // ---- enquiry form
    if ($showForm) {
        $h .= '<div class="hx-form" id="hero-enquiry" data-hx-form>' . hm_hero_form(['icon' => 'sparkles', 'title' => trim((string) ($c['form_title'] ?? '')), 'subtitle' => trim((string) ($c['form_subtitle'] ?? '')),
            'button' => trim((string) ($c['form_button'] ?? ''))]) . '</div>';
    }
    return $h . '</div></section>' . ($n > 1 || $decor !== 'none' ? '<script src="' . e(asset('assets/js/hero.js')) . '" defer' . site_nonce_attr() . '></script>' : '');
}
