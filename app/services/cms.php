<?php
/**
 * Gallery photos the website leaves out: a "hostel common room" picture in the Annual Fest album, while the hostel is
 * only proposed. Remove the entry when the photo is unpublished in the CMS.
 */
function cms_photo_hidden(?string $path): bool
{
    return in_array(basename((string) $path), ['c19c0fe0acce3a3176623453a86e32b6.jpg'], true);
}

/** A photo caption worth showing; '' when the stored caption is only a file name or a number ("45345348", "IMG_0042"). */
function cms_photo_caption(?string $caption): string
{
    $c = trim((string) $caption);
    $bad = $c === '' || mb_strlen($c) <= 4 || preg_match('/^[\d\s._-]+$/', $c) || preg_match('/\.(jpe?g|png|gif|webp|avif|svg|heic|bmp|tiff?)\b/i', $c)
        || preg_match('/^(img|dsc|pxl|photo|image|wa)[\s_-]?\d+/i', $c);
    return $bad ? '' : $c;
}

/**
 * Website CMS domain logic (unit cms_site) — shared by the CRUD modules, api/routes/{cms,menus,seo}.php, the seeders
 * and the public website. The content contract lives in docs/CMS.md; the definitions below are its source of truth:
 *
 *   cms_section_types() / cms_block_types()   field definitions (served to the admin via GET /api/cms/schema)
 *   cms_validate_section() / cms_validate_blocks()   server-side validation against those definitions
 *   cms_default_sections()                    complete home page content (seeder + "Reset to default")
 *   cms_page_url() / cms_page_blocks() / cms_paragraphs()            helpers for the website
 *   cms_menu_tree() / cms_menu_save_tree() / cms_sync_program_menu()  menus
 *   cms_seo_entries() / cms_seo_overview() / cms_sitemap_urls() / cms_robots_txt()   SEO
 *   cms_stat_values() / cms_stat_value()      live numbers for stat items with a `source`
 */

if (function_exists('cms_section_types')) {
    return;
}
// CrudException / CrudValidationException (menus) — the website and CLI seeders do not load the CRUD engine themselves.
require_once APP_ROOT . '/app/crud.php';

/* =====================================================================================================================
 * Option lists
 * ===================================================================================================================*/

/** Curated lucide icon names available to editors (all exist in the PHP icon() set and the website Icon map). */
function cms_icon_names(): array
{
    return ['graduation-cap', 'school', 'book-open', 'library', 'landmark', 'building-2', 'building', 'university', 'users', 'user', 'users-round',
        'user-round', 'user-check', 'briefcase-business', 'briefcase', 'handshake', 'factory', 'trophy', 'award', 'medal', 'badge-check',
        'shield-check', 'target', 'eye', 'heart', 'lightbulb', 'rocket', 'sparkles', 'star', 'globe', 'compass', 'cpu', 'code-xml', 'laptop',
        'monitor', 'microscope', 'flask-conical', 'chart-column', 'trending-up', 'calculator', 'wallet', 'indian-rupee', 'badge-indian-rupee',
        'calendar-days', 'calendar-check', 'clock', 'clipboard-check', 'file-text', 'file-check', 'newspaper', 'megaphone', 'message-circle',
        'mail', 'phone', 'map-pin', 'map', 'bus', 'bed-double', 'dumbbell', 'trees', 'leaf', 'palette', 'pen-tool', 'presentation', 'layout-grid',
        'search', 'upload', 'download', 'circle-play', 'image', 'check', 'circle-check', 'arrow-right', 'send', 'network', 'layers', 'zap',
        'flag', 'gift', 'smile', 'thumbs-up', 'stethoscope', 'utensils', 'lock'];
}

/**
 * Permission guard for the CMS / SEO API routes: a readable 403 ("…edit website content") instead of the generic
 * module label, then the standard api_require() check.
 */
function cms_api_require(string $module, string $action = 'view'): void
{
    if (!can($module, $action)) {
        $what = $module === 'seo' ? 'SEO settings' : 'website content';
        $verb = ['view' => 'view', 'create' => 'add', 'edit' => 'change', 'delete' => 'delete', 'publish' => 'publish', 'manage' => 'manage'][$action] ?? $action;
        api_error('You do not have permission to ' . $verb . ' ' . $what . '. Ask an administrator for access.', 403);
    }
    api_require($module, $action);
}

/** Turn ['a' => 'A'] into [['value' => 'a', 'label' => 'A']]. */
function cms_opts(array $map): array
{
    $out = [];
    foreach ($map as $k => $v) {
        $out[] = ['value' => (string) $k, 'label' => (string) $v];
    }
    return $out;
}

function cms_tints(): array
{
    return ['lavender' => 'Lavender', 'sky' => 'Sky', 'aqua' => 'Aqua', 'cream' => 'Cream', 'sand' => 'Sand', 'orange' => 'Orange-red', 'ink' => 'Navy'];
}

function cms_page_templates(): array
{
    return ['default' => 'Default (page hero + content)', 'full_width' => 'Full width', 'landing' => 'Landing page (no hero)', 'sidebar' => 'With enquiry sidebar'];
}

/** location => [label, description, max depth] */
function cms_menu_locations(): array
{
    return [
        'header' => ['label' => 'Header (main navigation)', 'short' => 'Header', 'description' => 'Main navigation with dropdowns and the Programs mega menu (also used by the side drawer).', 'depth' => 3],
        'header_quick' => ['label' => 'Header · second bar (icons)', 'short' => 'Second bar', 'description' => 'Quick links with icons under the main navigation, shown on computers and wide tablets (up to 9).', 'depth' => 1],
        'footer_quick' => ['label' => 'Footer · Institute', 'short' => 'Footer · Institute', 'description' => 'First footer link column ("Institute").', 'depth' => 1],
        'footer_academics' => ['label' => 'Footer · Programs', 'short' => 'Footer · Programs', 'description' => 'Second footer link column ("Programs").', 'depth' => 1],
        'footer_admissions' => ['label' => 'Footer · Admissions', 'short' => 'Footer · Admissions', 'description' => 'Third footer link column ("Admissions").', 'depth' => 1],
        'footer_support' => ['label' => 'Footer · Student Corner', 'short' => 'Footer · Students', 'description' => 'Fourth footer link column ("Student Corner").', 'depth' => 1],
        'legal' => ['label' => 'Footer · Legal bar', 'short' => 'Legal bar', 'description' => 'Policy links in the bottom bar.', 'depth' => 1],
        'topbar' => ['label' => 'Top bar links (optional)', 'short' => 'Top bar', 'description' => 'Optional login links for a top bar; the current design shows the announcement strip there.', 'depth' => 1],
        'mobile' => ['label' => 'Mobile drawer (override)', 'short' => 'Mobile drawer', 'description' => 'Optional; when empty the drawer uses the header menu.', 'depth' => 2],
    ];
}

function cms_banner_placements(): array
{
    return ['home_hero' => 'Home hero slider', 'page_header' => 'Inner page promo', 'popup' => 'Home popup', 'strip' => 'Promo strip'];
}

function cms_announcement_types(): array
{
    return ['topbar' => 'Top bar', 'ticker' => 'News ticker', 'popup' => 'Popup', 'banner' => 'Alert banner'];
}

function cms_program_category_options(): array
{
    return ['all' => 'All Programs', 'ug' => 'Undergraduate', 'pg' => 'Postgraduate', 'management' => 'Management', 'technology' => 'Technology',
        'commerce' => 'Commerce', 'diploma' => 'Diploma', 'certificate' => 'Certificate'];
}

function cms_faq_categories(): array
{
    return ['general' => 'General', 'admissions' => 'Admissions', 'academics' => 'Academics', 'fees' => 'Fees', 'hostel' => 'Hostel', 'placement' => 'Placement', 'campus' => 'Campus'];
}

function cms_testimonial_types(): array
{
    return ['student' => 'Students', 'alumni' => 'Alumni', 'parent' => 'Parents', 'recruiter' => 'Recruiters'];
}

function cms_robots_options(): array
{
    return ['index,follow' => 'index, follow (default)', 'noindex,follow' => 'noindex, follow', 'index,nofollow' => 'index, nofollow', 'noindex,nofollow' => 'noindex, nofollow'];
}

function cms_changefreq_options(): array
{
    return ['always' => 'Always', 'hourly' => 'Hourly', 'daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly', 'never' => 'Never'];
}

/* =====================================================================================================================
 * Live statistics
 * ===================================================================================================================*/

function cms_stat_sources(): array
{
    return [
        'programs' => 'Programs offered', 'departments' => 'Departments', 'specialisations' => 'Specialisations', 'students' => 'Active students', 'faculty' => 'Faculty members',
        'alumni' => 'Alumni', 'recruiters' => 'Recruiting companies', 'offers' => 'Placement offers', 'placement_rate' => 'Placement rate (%)',
        'highest_package' => 'Highest package (LPA)', 'average_package' => 'Average package (LPA)',
        'satisfaction' => 'Student satisfaction (%)',
    ];
}

/** Live values for every stat source (null when the data is not available). */
function cms_stat_values(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $q = function (string $sql, array $args = []) {
        try {
            $v = db_value($sql, $args);
            return $v === null || $v === false ? null : $v + 0;
        } catch (Throwable $e) {
            return null;
        }
    };
    $applied = $q('SELECT COUNT(DISTINCT student_id) FROM placement_applications');
    $placed = $q("SELECT COUNT(DISTINCT student_id) FROM placement_offers WHERE status IN ('offered','accepted','joined')");
    $cache = [
        'programs' => $q("SELECT COUNT(*) FROM programs WHERE status = 'active' AND show_on_website = 1"),
        'departments' => $q("SELECT COUNT(*) FROM departments WHERE status = 'active'"),
        'specialisations' => $q("SELECT COUNT(*) FROM courses c JOIN programs p ON p.id = c.program_id WHERE c.status = 'active' AND p.status = 'active' AND p.show_on_website = 1"),
        'students' => $q("SELECT COUNT(*) FROM students WHERE status = 'active'"),
        'faculty' => $q("SELECT COUNT(*) FROM faculty WHERE status = 'active'"),
        'alumni' => $q('SELECT COUNT(*) FROM alumni'),
        'recruiters' => $q("SELECT COUNT(*) FROM companies WHERE status = 'active' AND is_recruiter = 1"),
        'offers' => $q("SELECT COUNT(*) FROM placement_offers WHERE status IN ('offered','accepted','joined')"),
        'placement_rate' => $applied ? (int) round(($placed ?? 0) / $applied * 100) : null,
        'highest_package' => ($v = $q("SELECT MAX(package_lpa) FROM placement_offers WHERE status <> 'declined'")) !== null ? round((float) $v, 1) : null,
        'average_package' => ($v = $q("SELECT AVG(package_lpa) FROM placement_offers WHERE status <> 'declined'")) !== null ? round((float) $v, 1) : null,
        // no founding-year figure (owner decision 2026-11-17); kept as null so old 'years' stat items simply hide
        'years' => null,
        // only a figure the institute has entered (Settings): never a made-up default
        'satisfaction' => is_numeric($sv = setting('student_satisfaction', '')) && (float) $sv > 0 ? (int) $sv : null,
    ];
    return $cache;
}

/** Live value of a stat source, or $fallback. */
function cms_stat_value(?string $source, $fallback = null)
{
    if (!$source) {
        return $fallback;
    }
    $v = cms_stat_values()[$source] ?? null;
    return $v === null ? $fallback : $v;
}

/* =====================================================================================================================
 * Homepage hero (slider) and number cards: colours
 * ===================================================================================================================*/

/**
 * Colour themes of the hero slides: key => [label, colours]. Colours: h1–h3 background from left to right (white text on them:
 * at least 4.5:1), hl highlighted line, b1/b2/bt button (two colours + text), a1/a2 frame behind the person, f1/f2 form header.
 */
function cms_hero_themes(): array
{
    $t = fn (string $label, string ...$c): array => ['label' => $label, 'colors' => array_combine(['h1', 'h2', 'h3', 'hl', 'b1', 'b2', 'bt', 'a1', 'a2', 'f1', 'f2'], $c)];
    return [
        'royal' => $t('Royal blue and violet', '#0B1554', '#27299A', '#5B34C8', '#FFD166', '#D9360B', '#C2185B', '#FFFFFF', '#A393FF', '#3D6BFF', '#2A36B8', '#6A2FD0'),
        'teal' => $t('Emerald teal', '#02302F', '#07605C', '#0B7F73', '#FFE08A', '#FFC93C', '#FFA41B', '#1F1300', '#5CF0CB', '#0FA3A0', '#056B66', '#0B7F73'),
        'sunset' => $t('Sunset orange', '#3A0B33', '#93204F', '#C53D1D', '#FFD08A', '#FFC93C', '#FFA41B', '#1F1300', '#FFC15E', '#FF6B4A', '#A8244F', '#C53D1D'),
        'berry' => $t('Purple and pink', '#2A0A4F', '#6C1B96', '#B01F78', '#A5F0FF', '#FFC93C', '#FFA41B', '#1F1300', '#FF8FD0', '#A259FF', '#6C1B96', '#B01F78'),
        'ink' => $t('Calm navy', '#0A1330', '#16224F', '#24397E', '#FF9A70', '#D03E16', '#B9340F', '#FFFFFF', '#93A6E6', '#3E55A6', '#1B2C66', '#3E4F9E'),
    ];
}

/** WCAG contrast ratio of two #RRGGBB colours. */
function cms_contrast(string $a, string $b): float
{
    $lum = function (string $hex): float {
        $c = array_map(function ($i) use ($hex) {
            $v = hexdec(substr($hex, $i, 2)) / 255;
            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, [1, 3, 5]);
        return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
    };
    $x = [$lum($a), $lum($b)];
    return (max($x) + 0.05) / (min($x) + 0.05);
}

/** Mix two #RRGGBB colours ($w = share of $b, 0–1). */
function cms_mix(string $a, string $b, float $w): string
{
    $out = '#';
    foreach ([1, 3, 5] as $i) {
        $out .= sprintf('%02X', (int) round(hexdec(substr($a, $i, 2)) * (1 - $w) + hexdec(substr($b, $i, 2)) * $w));
    }
    return $out;
}

/**
 * Colours of a hero theme. 'custom' = the admin's own three colours (left background, right background, highlight + button):
 * backgrounds too light for white text are darkened and a highlight too dark for them is lightened, so the text stays readable.
 */
function cms_hero_theme_colors(string $theme, array $own = []): array
{
    $themes = cms_hero_themes();
    if ($theme !== 'custom') {
        return ($themes[$theme] ?? $themes['royal'])['colors'];
    }
    $own = array_values($own) + ['', '', ''];
    $hex = fn ($v, string $d): string => preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtoupper((string) $v) : $d;
    $dark = function (string $c): string {
        for ($i = 0; $i < 20 && cms_contrast($c, '#FFFFFF') < 4.6; $i++) {
            $c = cms_mix($c, '#000000', 0.08);
        }
        return $c;
    };
    [$a, $b, $hl] = [$hex($own[0], '#0B1554'), $hex($own[1], '#5B34C8'), $hex($own[2], '#FFD166')];
    $h1 = $dark($a);
    $h3 = $dark($b);
    $h2 = $dark(cms_mix($h1, $h3, 0.5));
    $light = $hl;
    for ($i = 0; $i < 20 && min(cms_contrast($light, $h1), cms_contrast($light, $h2), cms_contrast($light, $h3)) < 3.1; $i++) {
        $light = cms_mix($light, '#FFFFFF', 0.12);
    }
    $bt = cms_contrast($hl, '#1F1300') >= 4.6 ? '#1F1300' : '#FFFFFF';
    $b1 = $bt === '#FFFFFF' ? $dark($hl) : $hl;
    return ['h1' => $h1, 'h2' => $h2, 'h3' => $h3, 'hl' => $light, 'b1' => $b1, 'b2' => cms_mix($b1, $bt === '#FFFFFF' ? '#000000' : '#FFFFFF', 0.15), 'bt' => $bt,
        'a1' => cms_mix($h3, '#FFFFFF', 0.5), 'a2' => cms_mix($h3, '#FFFFFF', 0.15), 'f1' => $h2, 'f2' => $h3];
}

/** Slides 2–4 of the hero when the section has no slide list of its own yet (slide 1 = the main fields of the section). */
function cms_default_hero_slides(): array
{
    $img = fn (string $f): string => 'assets/images/site/' . $f;
    $slide = fn (array $s): array => $s + ['photo_size' => 100, 'photo_shift' => 0, 'color1' => '', 'color2' => '', 'color3' => ''];
    return [
        $slide(['theme' => 'teal', 'photo_size' => 94, 'photo_shift' => 3, 'photo' => $img('lp-hero-counsellor.webp'), 'alt' => 'Student in a navy blazer with a clipboard', 'eyebrow' => 'Computing and technology',
            'title' => 'Study Technology.', 'highlight' => 'Create What’s Next.', 'text' => 'B.Tech in CSE and in AI & Data Science, BCA, MCA and DCA. See the subjects, fees and eligibility of each program.',
            'cta' => ['label' => 'Technology Programs', 'url' => '/programs?category=technology'], 'cta2' => ['label' => 'Apply Now', 'url' => '/apply']]),
        $slide(['theme' => 'sunset', 'photo' => $img('enquiry-girl.webp'), 'alt' => 'Admission counsellor with a headset', 'eyebrow' => 'Management and commerce',
            'title' => 'Learn Business.', 'highlight' => 'Lead With Purpose.', 'text' => 'BBA, MBA, B.Com (Hons) and M.Com with expert mentorship and placement assistance.',
            'cta' => ['label' => 'Management Programs', 'url' => '/programs?category=management'], 'cta2' => ['label' => 'Scholarships', 'url' => '/admissions#scholarships'], 'photo_size' => 95, 'photo_shift' => 4]),
        $slide(['theme' => 'berry', 'photo' => $img('popup-counsellor.webp'), 'alt' => 'Counsellor in a purple kurta pointing to the enquiry form', 'eyebrow' => 'Certificate courses',
            'title' => 'Short on Time?', 'highlight' => 'Start With a Skill.', 'text' => 'Certificate courses in AI tools, Advanced Excel, digital marketing, data analytics, spoken English and more.',
            'cta' => ['label' => 'Certificate Courses', 'url' => '/certifications'], 'cta2' => ['label' => 'Contact Us', 'url' => '/contact'], 'photo_shift' => -16]),
    ];
}

/** Colours of the number cards: key => label. */
function cms_stat_colors(): array
{
    return ['blue' => 'Blue', 'teal' => 'Teal', 'orange' => 'Orange', 'pink' => 'Pink', 'violet' => 'Violet', 'green' => 'Green'];
}

/* =====================================================================================================================
 * Field definitions (schema)
 * ===================================================================================================================*/

/** Field descriptor: cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 190]) */
function cms_fd(string $type, string $name, string $label, array $o = []): array
{
    return ['type' => $type, 'name' => $name, 'label' => $label] + $o;
}

function cms_link_fd(string $name, string $label, array $o = []): array
{
    return cms_fd('link', $name, $label, $o + ['col' => 12]);
}

function cms_stat_item_fields(): array
{
    return [
        cms_fd('text', 'value', 'Value', ['required' => true, 'max' => 20, 'col' => 4, 'placeholder' => '1000']),
        cms_fd('text', 'prefix', 'Prefix', ['max' => 5, 'col' => 4, 'placeholder' => '₹']),
        cms_fd('text', 'suffix', 'Suffix', ['max' => 10, 'col' => 4, 'placeholder' => '+']),
        cms_fd('text', 'label', 'Label', ['required' => true, 'max' => 60, 'col' => 12]),
        cms_fd('icon', 'icon', 'Icon', ['col' => 6]),
        cms_fd('select', 'source', 'Live value', ['col' => 6, 'options' => cms_opts(['' => 'None — use the value above'] + cms_stat_sources()),
            'help' => 'When set, the website shows the live number from the database.']),
    ];
}

/** Extra fields of the colourful number cards on the home page. */
function cms_stat_card_fields(): array
{
    return [
        ...cms_stat_item_fields(),
        cms_fd('select', 'color', 'Card colour', ['col' => 6, 'options' => cms_opts(['' => 'Automatic'] + cms_stat_colors())]),
        cms_fd('url', 'url', 'Link of the card', ['col' => 6, 'placeholder' => '/programs', 'help' => 'Empty = the matching page.']),
        cms_fd('text', 'detail', 'Text under the number', ['max' => 140, 'col' => 12, 'help' => 'Empty = written automatically. The breakdown below it always comes from the database.']),
    ];
}

function cms_heading_fields(bool $subheading = true): array
{
    $f = [
        cms_fd('text', 'eyebrow', 'Eyebrow', ['max' => 120, 'col' => 4, 'placeholder' => 'Small label']),
        cms_fd('text', 'heading', 'Heading', ['max' => 190, 'col' => 8]),
    ];
    if ($subheading) {
        $f[] = cms_fd('textarea', 'subheading', 'Intro text', ['max' => 500, 'rows' => 2]);
    }
    return $f;
}

/**
 * Home page sections: key => [label, icon, description, title_label, subtitle_label, title_required, fields].
 * `title` and `subtitle` are table columns; `fields` describe the `content` JSON.
 */
function cms_section_types(): array
{
    $eyebrow = cms_fd('text', 'eyebrow', 'Eyebrow', ['max' => 120, 'col' => 6, 'placeholder' => 'Small label above the heading']);
    $anchor = cms_fd('text', 'anchor', 'Anchor id', ['max' => 60, 'col' => 6, 'placeholder' => 'e.g. programs', 'pattern' => 'anchor', 'help' => 'For links such as /#programs']);
    $slider = ['when' => ['layout' => 'slider']];
    $themes = [...array_map(fn ($k, $t) => ['value' => $k, 'label' => $t['label'], 'colors' => array_values(array_intersect_key($t['colors'], ['h1' => 1, 'h3' => 1, 'hl' => 1, 'b1' => 1]))], array_keys(cms_hero_themes()), cms_hero_themes()),
        ['value' => 'custom', 'label' => 'My own colours', 'colors' => []]];
    $themeFields = fn (array $when): array => [
        cms_fd('palette', 'theme', 'Colours', ['col' => 12, 'default' => 'royal', 'options' => $themes] + ($when ? ['when' => $when] : [])),
        cms_fd('color', 'color1', 'Background, left', ['col' => 4, 'placeholder' => '#0B1554', 'when' => $when + ['theme' => 'custom']]),
        cms_fd('color', 'color2', 'Background, right', ['col' => 4, 'placeholder' => '#5B34C8', 'when' => $when + ['theme' => 'custom']]),
        cms_fd('color', 'color3', 'Second line and button', ['col' => 4, 'placeholder' => '#FFD166', 'when' => $when + ['theme' => 'custom'], 'help' => 'Colours that would make the text hard to read are adjusted automatically.']),
    ];
    $photoFields = fn (array $when): array => [
        cms_fd('number', 'photo_size', 'Photo size (%)', ['col' => 6, 'min' => 60, 'max' => 150, 'default' => 100] + ($when ? ['when' => $when] : [])),
        cms_fd('number', 'photo_shift', 'Move photo left / right', ['col' => 6, 'min' => -40, 'max' => 40, 'default' => 0, 'help' => 'Minus = left, plus = right.'] + ($when ? ['when' => $when] : [])),
    ];
    return [
        'hero' => ['label' => 'Hero', 'icon' => 'panels-top-left', 'description' => 'Slider with headline, person photo, enquiry form and buttons. Texts, photos, colours and effects are edited here.',
            'title_label' => 'Headline (line 1)', 'subtitle_label' => 'Paragraph', 'title_required' => true, 'fields' => [
                cms_fd('select', 'layout', 'Layout', ['col' => 12, 'default' => 'slider', 'options' => cms_opts(['slider' => 'Colourful slider: text, form and person photo', 'split' => 'Navy split: headline, photo and enquiry form', 'layered' => 'Light layered photos'])]),
                cms_fd('group', 'g_text', 'Texts and buttons', ['help' => 'In the slider these are the texts and the photo of slide 1. The headline and the paragraph are above.']),
                cms_fd('text', 'eyebrow', 'Eyebrow / tagline', ['max' => 120, 'col' => 6, 'placeholder' => 'Shaping Future Leaders', 'when' => ['layout' => ['split', 'layered']]]),
                cms_fd('text', 'highlight', 'Highlighted line', ['max' => 120, 'col' => 6, 'placeholder' => 'Build Your Legacy.', 'help' => 'Shown in the accent colour.']),
                cms_fd('image', 'person_image', 'Person photo (slide 1)', ['col' => 6, 'when' => ['layout' => ['slider', 'split']], 'help' => 'A photo with a transparent background (PNG or WebP) looks best; other photos fill the frame.']),
                cms_fd('image', 'image', 'Hero photo', ['required' => true, 'col' => 6, 'when' => ['layout' => 'layered']]),
                cms_fd('text', 'image_alt', 'Photo description (alt text)', ['max' => 190, 'col' => 6]),
                cms_link_fd('primary_cta', 'Primary button'),
                cms_link_fd('secondary_cta', 'Secondary button'),
                cms_fd('text', 'badge', 'Small label above the headline', ['max' => 120, 'col' => 6, 'placeholder' => 'Admissions Open for 2026-27', 'help' => 'Empty = the admissions text of the current session.']),
                cms_fd('list', 'tagline_words', 'Tagline words', ['max_items' => 6, 'item_max' => 20, 'col' => 6, 'placeholder' => 'Learn', 'when' => ['layout' => 'layered']]),
                cms_fd('repeater', 'chips', 'Floating labels', ['max_items' => 6, 'item_label' => 'label', 'help' => 'The slider shows the first three around the person.', 'when' => ['layout' => ['slider', 'layered']], 'fields' => [
                    cms_fd('icon', 'icon', 'Icon', ['col' => 5]), cms_fd('text', 'label', 'Label', ['required' => true, 'max' => 40, 'col' => 7])]]),
                cms_fd('url', 'video_url', 'Campus tour video URL', ['col' => 6, 'placeholder' => 'https://www.youtube.com/watch?v=…', 'when' => ['layout' => 'layered']]),
                cms_fd('text', 'video_label', 'Video button label', ['max' => 60, 'col' => 6, 'placeholder' => 'Watch Our Campus Tour', 'when' => ['layout' => 'layered']]),
                cms_fd('group', 'g_slide1', 'Colours and photo of slide 1', $slider),
                ...$themeFields(['layout' => 'slider']),
                ...$photoFields(['layout' => 'slider']),
                cms_fd('repeater', 'slides', 'More slides', ['max_items' => 5, 'item_label' => 'title', 'help' => 'Slides 2 to 6. Drag to change the order, remove all of them for a hero without slides.', 'fields' => [
                    cms_fd('text', 'title', 'Headline (line 1)', ['required' => true, 'max' => 60, 'col' => 6]), cms_fd('text', 'highlight', 'Coloured line', ['max' => 60, 'col' => 6]),
                    cms_fd('text', 'eyebrow', 'Small label', ['max' => 80, 'col' => 6]), cms_fd('image', 'photo', 'Person photo', ['col' => 6]),
                    cms_fd('textarea', 'text', 'Text', ['max' => 220, 'rows' => 2]),
                    cms_link_fd('cta', 'Button 1'), cms_link_fd('cta2', 'Button 2'),
                    cms_fd('text', 'alt', 'Photo description', ['max' => 190, 'col' => 12]),
                    ...$photoFields([]), ...$themeFields([])]] + $slider),
                cms_fd('group', 'g_design', 'Slider design and effects', $slider),
                cms_fd('select', 'effect', 'Slide change effect', ['col' => 6, 'default' => 'slide', 'options' => cms_opts(['slide' => 'Slide in from the side', 'zoom' => 'Zoom in', 'rise' => 'Rise from below', 'fade' => 'Soft fade'])] + $slider),
                cms_fd('number', 'seconds', 'Seconds per slide (0 = no autoplay)', ['col' => 6, 'min' => 0, 'max' => 20, 'default' => 7] + $slider),
                cms_fd('select', 'decor', 'Decoration', ['col' => 6, 'default' => 'full', 'options' => cms_opts(['full' => 'Rings, stars and labels', 'soft' => 'Labels only', 'none' => 'None'])] + $slider),
                cms_fd('select', 'photo_shape', 'Shape behind the person', ['col' => 6, 'default' => 'arch', 'options' => cms_opts(['arch' => 'Arch', 'circle' => 'Circle', 'card' => 'Rounded card', 'none' => 'No shape'])] + $slider),
                cms_fd('select', 'photo_side', 'Place of the person photo', ['col' => 6, 'default' => 'right', 'options' => cms_opts(['right' => 'Far right', 'middle' => 'Between text and form'])] + $slider),
                cms_fd('select', 'button_style', 'Button shape', ['col' => 6, 'default' => 'pill', 'options' => cms_opts(['pill' => 'Fully round', 'rounded' => 'Rounded corners', 'square' => 'Square'])] + $slider),
                cms_fd('toggle', 'show_programs', 'Show the links to the degree programs', ['col' => 6, 'default' => true] + $slider),
                cms_fd('toggle', 'show_fees', 'Show the lowest yearly fees', ['col' => 6, 'default' => true] + $slider),
                cms_fd('group', 'g_form', 'Enquiry form', $slider),
                cms_fd('toggle', 'show_form', 'Show the enquiry form', ['col' => 6, 'default' => true] + $slider),
                cms_fd('select', 'form_style', 'Form style', ['col' => 6, 'default' => 'color', 'options' => cms_opts(['color' => 'Colourful, like the slide', 'white' => 'Plain white', 'dark' => 'Dark'])] + $slider),
                cms_fd('text', 'form_title', 'Form heading', ['max' => 60, 'col' => 6, 'placeholder' => 'Talk to an Admission Expert'] + $slider),
                cms_fd('text', 'form_subtitle', 'Form text', ['max' => 90, 'col' => 6, 'placeholder' => 'Get a Free Career Counselling Session'] + $slider),
                cms_fd('text', 'form_button', 'Form button', ['max' => 30, 'col' => 6, 'placeholder' => 'Request a free call'] + $slider),
                cms_fd('toggle', 'use_banners', 'Use Banners / Sliders as hero slides', ['when' => ['layout' => 'layered'], 'help' => 'When active "Home hero slider" banners exist, the hero becomes a slider built from them.']),
            ]],
        'stats' => ['label' => 'Key statistics', 'icon' => 'chart-column', 'description' => 'Numbers card overlapping the hero (or a dark stats band).',
            'title_label' => 'Heading (optional)', 'subtitle_label' => 'Intro (optional)', 'fields' => [
                cms_fd('select', 'variant', 'Style', ['col' => 6, 'default' => 'details', 'options' => cms_opts(['details' => 'Colourful cards with details', 'overlap' => 'One plain card overlapping the hero', 'band' => 'Dark navy band', 'cards' => 'Separate plain cards'])]),
                $anchor,
                cms_fd('repeater', 'items', 'Statistics', ['required' => true, 'min_items' => 2, 'max_items' => 6, 'item_label' => 'label', 'fields' => cms_stat_card_fields()]),
            ]],
        'features' => ['label' => 'Feature strip', 'icon' => 'layout-grid', 'description' => 'Icon strip under the hero (Academic Excellence, Industry-Focused Curriculum …).',
            'title_label' => 'Heading (screen readers)', 'subtitle_label' => 'Intro (optional)', 'fields' => [
                cms_fd('repeater', 'items', 'Features', ['required' => true, 'min_items' => 3, 'max_items' => 8, 'item_label' => 'title', 'fields' => [
                    cms_fd('icon', 'icon', 'Icon', ['required' => true, 'col' => 4]), cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 60, 'col' => 8]),
                    cms_fd('text', 'text', 'Short text', ['max' => 160])]]),
            ]],
        'programs' => ['label' => 'Programs', 'icon' => 'graduation-cap', 'description' => 'Program explorer with category pills, from the Programs table.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, $anchor,
                cms_fd('multiselect', 'categories', 'Filter pills', ['options' => cms_opts(cms_program_category_options()), 'help' => 'Category pills shown above the cards.']),
                cms_fd('select', 'mode', 'Programs to show', ['col' => 6, 'default' => 'all', 'options' => cms_opts(['all' => 'All active programs', 'featured' => 'Featured programs only', 'selected' => 'Hand-picked programs'])]),
                cms_fd('number', 'limit', 'Maximum cards', ['col' => 6, 'min' => 3, 'max' => 24, 'default' => 6]),
                cms_fd('programs', 'program_ids', 'Hand-picked programs', ['when' => ['mode' => 'selected'], 'required' => true, 'help' => 'Shown in this order.']),
                cms_link_fd('view_all', 'View all link'),
            ]],
        'why' => ['label' => 'Why choose GIMT', 'icon' => 'sparkles', 'description' => 'Icon cards with the reasons to choose GIMT.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, cms_fd('image', 'image', 'Side photo (optional)', ['col' => 6]),
                cms_fd('repeater', 'items', 'Reasons', ['required' => true, 'min_items' => 4, 'max_items' => 12, 'item_label' => 'title', 'fields' => [
                    cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 60, 'col' => 12]), cms_fd('icon', 'icon', 'Icon', ['required' => true, 'col' => 6]),
                    cms_fd('select', 'tint', 'Tint', ['col' => 6, 'options' => cms_opts(['' => 'Auto'] + cms_tints())]),
                    cms_fd('textarea', 'text', 'Text', ['max' => 200, 'rows' => 2])]]),
            ]],
        'academic_excellence' => ['label' => 'About & academic excellence', 'icon' => 'landmark', 'description' => 'About GIMT text, check list, campus photo and Vision / Mission cards.',
            'title_label' => 'Heading', 'subtitle_label' => 'Lead', 'title_required' => true, 'fields' => [
                $eyebrow, cms_link_fd('cta', 'Button'),
                cms_fd('textarea', 'text', 'Text', ['max' => 2000, 'rows' => 5, 'help' => 'Leave a blank line between paragraphs.']),
                cms_fd('list', 'bullets', 'Check list', ['max_items' => 8, 'item_max' => 120]),
                cms_fd('image', 'image', 'Photo', ['col' => 6]), cms_fd('text', 'image_alt', 'Photo description', ['max' => 190, 'col' => 6]),
                cms_fd('url', 'video_url', 'Virtual tour video URL', ['col' => 6]), cms_fd('text', 'video_label', 'Video chip label', ['max' => 60, 'col' => 6]),
                cms_fd('repeater', 'cards', 'Overlay cards', ['max_items' => 3, 'item_label' => 'title', 'fields' => [
                    cms_fd('icon', 'icon', 'Icon', ['col' => 4]), cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 60, 'col' => 8]),
                    cms_fd('textarea', 'text', 'Text', ['max' => 300, 'rows' => 2])]]),
            ]],
        'admission_process' => ['label' => 'Admission journey', 'icon' => 'clipboard-check', 'description' => 'Numbered admission steps with a call to action.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, cms_link_fd('cta', 'Button'),
                cms_fd('image', 'image', 'Photo', ['col' => 6]), cms_fd('text', 'image_alt', 'Photo description', ['max' => 190, 'col' => 6]),
                cms_fd('repeater', 'steps', 'Steps', ['required' => true, 'min_items' => 3, 'max_items' => 7, 'item_label' => 'title', 'fields' => [
                    cms_fd('icon', 'icon', 'Icon', ['col' => 4]), cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 60, 'col' => 8]),
                    cms_fd('textarea', 'text', 'Text', ['max' => 200, 'rows' => 2])]]),
            ]],
        'campus_life' => ['label' => 'Campus life cards', 'icon' => 'trees', 'description' => 'Photo cards with overlay: Campus Life, Placements, News & Events.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'fields' => [
                $eyebrow, $anchor,
                cms_fd('repeater', 'cards', 'Cards', ['required' => true, 'min_items' => 2, 'max_items' => 6, 'item_label' => 'title', 'fields' => [
                    cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 80, 'col' => 6]), cms_fd('image', 'image', 'Photo', ['required' => true, 'col' => 6]),
                    cms_fd('textarea', 'text', 'Text', ['max' => 200, 'rows' => 2]),
                    cms_fd('url', 'url', 'Link', ['col' => 6]), cms_fd('text', 'link_label', 'Link label', ['max' => 40, 'col' => 6])]]),
                cms_fd('toggle', 'show_map', 'Show the campus map', ['col' => 6, 'default' => false, 'help' => 'The interactive "Take a walk around the campus" map below the photo slider.']),
            ]],
        'zones' => ['label' => 'Our Zones (map of India)', 'icon' => 'map', 'description' => 'Proposed zone-wise offices on the map of India, with a panel per zone (the same map as on the Our Zones page).',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, $anchor, cms_link_fd('view_all', 'Button'),
            ]],
        'placements' => ['label' => 'Placement highlights', 'icon' => 'briefcase-business', 'description' => 'Placement statistics, text and the latest top offers.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, cms_link_fd('cta', 'Button'),
                cms_fd('textarea', 'text', 'Text', ['max' => 1000, 'rows' => 3]),
                cms_fd('image', 'image', 'Photo', ['col' => 6]), cms_fd('text', 'image_alt', 'Photo description', ['max' => 190, 'col' => 6]),
                cms_fd('repeater', 'stats', 'Statistics', ['max_items' => 4, 'item_label' => 'label', 'fields' => cms_stat_item_fields()]),
                cms_fd('toggle', 'show_top_offers', 'Show latest top offers', ['col' => 6, 'help' => 'From Placement › Offers (accepted offers, highest package first).']),
                cms_fd('number', 'offers_limit', 'Offers to show', ['col' => 6, 'min' => 3, 'max' => 12, 'default' => 6, 'when' => ['show_top_offers' => true]]),
            ]],
        'recruiters' => ['label' => 'Recruiters', 'icon' => 'handshake', 'description' => 'Logo marquee of recruiting companies.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'fields' => [
                $eyebrow, cms_link_fd('cta', 'Button'),
                cms_fd('select', 'source', 'Companies', ['col' => 12, 'default' => 'companies', 'options' => cms_opts(['companies' => 'From Placement › Companies', 'manual' => 'Enter manually'])]),
                cms_fd('number', 'limit', 'Maximum logos', ['col' => 6, 'min' => 6, 'max' => 48, 'default' => 24]),
                cms_fd('select', 'rows', 'Rows', ['col' => 6, 'default' => '2', 'options' => cms_opts(['1' => 'One row', '2' => 'Two rows'])]),
                cms_fd('repeater', 'items', 'Companies', ['when' => ['source' => 'manual'], 'required' => true, 'min_items' => 1, 'max_items' => 48, 'item_label' => 'name', 'fields' => [
                    cms_fd('text', 'name', 'Name', ['required' => true, 'max' => 80, 'col' => 6]), cms_fd('image', 'logo', 'Logo', ['col' => 6]),
                    cms_fd('url', 'url', 'Website', ['col' => 6]), cms_fd('text', 'industry', 'Industry', ['max' => 60, 'col' => 6])]]),
            ]],
        'testimonials' => ['label' => 'Success stories', 'icon' => 'message-circle', 'description' => 'Testimonial slider from Website CMS › Testimonials.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, cms_link_fd('cta', 'Button'),
                cms_fd('multiselect', 'types', 'Show', ['options' => cms_opts(cms_testimonial_types()), 'help' => 'Leave empty to show every type.']),
                cms_fd('number', 'limit', 'Maximum stories', ['col' => 6, 'min' => 3, 'max' => 20, 'default' => 8]),
                cms_fd('number', 'autoplay', 'Autoplay (ms, 0 = off)', ['col' => 6, 'min' => 0, 'max' => 20000, 'step' => 500, 'default' => 7000]),
            ]],
        'events_news' => ['label' => 'Events & news', 'icon' => 'newspaper', 'description' => 'Upcoming events, latest news and notices.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, $anchor,
                cms_fd('toggle', 'show_events', 'Upcoming events', ['col' => 6, 'default' => true]),
                cms_fd('number', 'events_limit', 'Events to show', ['col' => 6, 'min' => 1, 'max' => 6, 'default' => 3]),
                cms_fd('toggle', 'show_news', 'Latest news', ['col' => 6, 'default' => true]),
                cms_fd('number', 'news_limit', 'News to show', ['col' => 6, 'min' => 1, 'max' => 6, 'default' => 3]),
                cms_fd('toggle', 'show_notices', 'Notice board', ['col' => 6, 'default' => true]),
                cms_fd('number', 'notices_limit', 'Notices to show', ['col' => 6, 'min' => 1, 'max' => 10, 'default' => 5]),
                cms_link_fd('view_all_events', 'All events link'), cms_link_fd('view_all_news', 'All news link'),
            ]],
        'faqs' => ['label' => 'FAQs', 'icon' => 'circle-help', 'description' => 'Accordion of frequently asked questions from Website CMS › FAQs.',
            'title_label' => 'Heading', 'subtitle_label' => 'Intro', 'title_required' => true, 'fields' => [
                $eyebrow, cms_link_fd('view_all', 'View all link'),
                cms_fd('multiselect', 'categories', 'Categories', ['options' => cms_opts(cms_faq_categories()), 'help' => 'Leave empty for every category.']),
                cms_fd('toggle', 'home_only', 'Only FAQs marked "Show on home"', ['col' => 12, 'default' => true]),
                cms_fd('number', 'limit', 'Maximum questions', ['col' => 6, 'min' => 3, 'max' => 20, 'default' => 8]),
                cms_fd('select', 'columns', 'Columns', ['col' => 6, 'default' => '2', 'options' => cms_opts(['1' => 'One', '2' => 'Two'])]),
            ]],
        'cta' => ['label' => 'Call to action', 'icon' => 'megaphone', 'description' => 'Closing band with buttons and an optional enquiry form.',
            'title_label' => 'Heading', 'subtitle_label' => 'Text', 'title_required' => true, 'fields' => [
                $eyebrow, cms_fd('select', 'theme', 'Theme', ['col' => 6, 'default' => 'dark', 'options' => cms_opts(['dark' => 'Dark (navy)', 'orange' => 'Orange-red', 'light' => 'Light (warm grey)'])]),
                cms_link_fd('primary', 'Primary button'), cms_link_fd('secondary', 'Secondary button'),
                cms_fd('image', 'image', 'Photo', ['col' => 6]),
                cms_fd('toggle', 'show_enquiry_form', 'Show enquiry form', ['col' => 6, 'help' => 'Leads go to Enquiries (source: home_cta).']),
            ]],
    ];
}

/** Page builder block types: type => [label, icon, group, description, fields, default data]. */
function cms_block_types(): array
{
    $stock = fn (string $f) => 'assets/images/site/' . $f;
    return [
        'hero' => ['label' => 'Hero', 'icon' => 'panels-top-left', 'group' => 'Layout', 'description' => 'Large heading with photo and buttons.', 'fields' => [
            cms_fd('text', 'eyebrow', 'Eyebrow', ['max' => 120, 'col' => 4]), cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 190, 'col' => 8]),
            cms_fd('text', 'highlight', 'Highlighted line', ['max' => 120, 'col' => 12]),
            cms_fd('select', 'align', 'Alignment', ['col' => 6, 'default' => 'left', 'options' => cms_opts(['left' => 'Left', 'center' => 'Centre'])]),
            cms_fd('select', 'size', 'Size', ['col' => 6, 'default' => 'md', 'options' => cms_opts(['md' => 'Medium', 'lg' => 'Large'])]),
            cms_fd('textarea', 'text', 'Text', ['max' => 600, 'rows' => 3]),
            cms_fd('image', 'image', 'Photo', ['col' => 6]), cms_fd('text', 'image_alt', 'Photo description', ['max' => 190, 'col' => 6]),
            cms_fd('image', 'image2', 'Small photo', ['col' => 6, 'help' => 'Small square photo on the corner of the main photo, when this block is the banner at the top of the page (about 600×600 px). Blank = a campus photo picked automatically.']),
            cms_link_fd('primary_cta', 'Primary button'), cms_link_fd('secondary_cta', 'Secondary button'),
            cms_fd('repeater', 'chips', 'Feature chips', ['max_items' => 6, 'item_label' => 'label', 'fields' => [
                cms_fd('icon', 'icon', 'Icon', ['col' => 5]), cms_fd('text', 'label', 'Label', ['required' => true, 'max' => 40, 'col' => 7])]]),
        ], 'default' => ['title' => 'A heading that inspires', 'highlight' => 'and a line that stands out.', 'text' => 'Introduce this page in one or two sentences.',
            'image' => $stock('campus-building.jpg'), 'image_alt' => 'GIMT campus', 'align' => 'left', 'size' => 'md',
            'primary_cta' => ['label' => 'Apply Now', 'url' => '/apply'], 'secondary_cta' => ['label' => 'Contact Us', 'url' => '/contact'], 'chips' => []]],
        'text' => ['label' => 'Rich text', 'icon' => 'file-text', 'group' => 'Content', 'description' => 'Formatted text with headings, lists and links.', 'fields' => [
            cms_fd('text', 'heading', 'Heading', ['max' => 190, 'col' => 12]),
            cms_fd('select', 'align', 'Alignment', ['col' => 6, 'default' => 'left', 'options' => cms_opts(['left' => 'Left', 'center' => 'Centre'])]),
            cms_fd('select', 'width', 'Width', ['col' => 6, 'default' => 'normal', 'options' => cms_opts(['narrow' => 'Narrow', 'normal' => 'Normal', 'wide' => 'Wide'])]),
            cms_fd('richtext', 'html', 'Content', ['required' => true]),
        ], 'default' => ['heading' => 'Section heading', 'html' => '<p>Write your content here. Use headings, lists and links to make it easy to scan.</p>', 'align' => 'left', 'width' => 'normal']],
        'image' => ['label' => 'Image', 'icon' => 'image', 'group' => 'Media', 'description' => 'A single photo with caption.', 'fields' => [
            cms_fd('image', 'image', 'Image', ['required' => true, 'col' => 6]), cms_fd('text', 'alt', 'Description (alt text)', ['required' => true, 'max' => 190, 'col' => 6]),
            cms_fd('text', 'caption', 'Caption', ['max' => 255, 'col' => 12]),
            cms_fd('select', 'width', 'Width', ['col' => 6, 'default' => 'normal', 'options' => cms_opts(['normal' => 'Normal', 'wide' => 'Wide', 'full' => 'Full width'])]),
            cms_fd('url', 'link', 'Link (optional)', ['col' => 6]),
        ], 'default' => ['image' => $stock('campus-main.jpg'), 'alt' => 'GIMT main campus', 'caption' => '', 'width' => 'normal']],
        'video' => ['label' => 'Video', 'icon' => 'circle-play', 'group' => 'Media', 'description' => 'YouTube, Vimeo or MP4 video with a poster.', 'fields' => [
            cms_fd('url', 'url', 'Video URL', ['required' => true, 'col' => 12, 'placeholder' => 'https://www.youtube.com/watch?v=…', 'pattern' => 'video']),
            cms_fd('select', 'aspect', 'Aspect ratio', ['col' => 6, 'default' => '16:9', 'options' => cms_opts(['16:9' => '16:9', '4:3' => '4:3', '1:1' => '1:1'])]),
            cms_fd('text', 'title', 'Title', ['max' => 190, 'col' => 6]), cms_fd('image', 'poster', 'Poster image', ['col' => 6]),
            cms_fd('text', 'caption', 'Caption', ['max' => 255]),
        ], 'default' => ['url' => '', 'title' => 'Campus tour', 'poster' => $stock('campus-building.jpg'), 'aspect' => '16:9']],
        'cards' => ['label' => 'Cards', 'icon' => 'layout-grid', 'group' => 'Content', 'description' => 'Icon, photo, people or pastel cards in a grid.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'style', 'Card style', ['col' => 6, 'default' => 'icon', 'options' => cms_opts(['icon' => 'Icon cards', 'image' => 'Photo cards', 'person' => 'People (name, role, bio)', 'pastel' => 'Tinted cards'])]),
            cms_fd('select', 'columns', 'Columns', ['col' => 6, 'default' => '3', 'options' => cms_opts(['2' => '2', '3' => '3', '4' => '4'])]),
            cms_fd('repeater', 'items', 'Cards', ['required' => true, 'min_items' => 1, 'max_items' => 24, 'item_label' => 'title', 'fields' => [
                cms_fd('text', 'title', 'Title / name', ['required' => true, 'max' => 120, 'col' => 12]),
                cms_fd('text', 'subtitle', 'Subtitle / role', ['max' => 120, 'col' => 6]), cms_fd('icon', 'icon', 'Icon', ['col' => 6]),
                cms_fd('image', 'image', 'Photo', ['col' => 12]),
                cms_fd('textarea', 'text', 'Text', ['max' => 500, 'rows' => 2]),
                cms_fd('url', 'url', 'Link', ['col' => 6]), cms_fd('text', 'link_label', 'Link label', ['max' => 40, 'col' => 6]),
                cms_fd('select', 'tint', 'Tint', ['col' => 6, 'options' => cms_opts(['' => 'Auto'] + cms_tints())])]]),
        ]), 'default' => ['heading' => 'What makes us different', 'style' => 'icon', 'columns' => '3', 'items' => [
            ['icon' => 'graduation-cap', 'title' => 'Academic excellence', 'text' => 'Rigorous, outcome-based programs taught by experienced faculty.'],
            ['icon' => 'briefcase-business', 'title' => 'Industry ready', 'text' => 'Live projects, internships and certifications built into every program.'],
            ['icon' => 'users', 'title' => 'Mentorship', 'text' => 'Every student has a faculty mentor from the first semester.']]]],
        'statistics' => ['label' => 'Statistics', 'icon' => 'chart-column', 'group' => 'Content', 'description' => 'Animated numbers (live from the database or typed).', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'variant', 'Style', ['col' => 6, 'default' => 'cards', 'options' => cms_opts(['cards' => 'Cards', 'inline' => 'Inline row', 'band' => 'Dark navy band'])]),
            cms_fd('repeater', 'items', 'Statistics', ['required' => true, 'min_items' => 1, 'max_items' => 8, 'item_label' => 'label', 'fields' => cms_stat_item_fields()]),
        ]), 'default' => ['heading' => 'GIMT at a glance', 'variant' => 'cards', 'items' => [
            ['value' => '12', 'suffix' => '+', 'label' => 'Programs', 'icon' => 'graduation-cap', 'source' => 'programs'],
            ['value' => '1000', 'suffix' => '+', 'label' => 'Students', 'icon' => 'users', 'source' => 'students'],
            ['value' => '50', 'suffix' => '+', 'label' => 'Faculty', 'icon' => 'user-check', 'source' => 'faculty'],
            ['value' => '95', 'suffix' => '%', 'label' => 'Student satisfaction', 'icon' => 'smile', 'source' => 'satisfaction']]]],
        'testimonials' => ['label' => 'Testimonials', 'icon' => 'message-circle', 'group' => 'Social proof', 'description' => 'Student and alumni stories.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'source', 'Stories', ['col' => 6, 'default' => 'auto', 'options' => cms_opts(['auto' => 'From Website CMS › Testimonials', 'manual' => 'Enter manually'])]),
            cms_fd('number', 'limit', 'Maximum stories', ['col' => 6, 'min' => 1, 'max' => 20, 'default' => 6, 'when' => ['source' => 'auto']]),
            cms_fd('multiselect', 'types', 'Types', ['options' => cms_opts(cms_testimonial_types()), 'when' => ['source' => 'auto']]),
            cms_fd('repeater', 'items', 'Stories', ['when' => ['source' => 'manual'], 'required' => true, 'min_items' => 1, 'max_items' => 12, 'item_label' => 'name', 'fields' => [
                cms_fd('text', 'name', 'Name', ['required' => true, 'max' => 120, 'col' => 6]), cms_fd('text', 'role', 'Program / role', ['max' => 120, 'col' => 6]),
                cms_fd('textarea', 'quote', 'Quote', ['required' => true, 'max' => 600, 'rows' => 3]),
                cms_fd('image', 'photo', 'Photo', ['col' => 6]), cms_fd('number', 'rating', 'Rating', ['col' => 6, 'min' => 1, 'max' => 5, 'default' => 5])]]),
        ]), 'default' => ['heading' => 'Hear it from our students', 'source' => 'auto', 'limit' => 6, 'types' => [], 'items' => []]],
        'faq' => ['label' => 'FAQ', 'icon' => 'circle-help', 'group' => 'Social proof', 'description' => 'Accordion of questions and answers.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'source', 'Questions', ['col' => 6, 'default' => 'auto', 'options' => cms_opts(['auto' => 'From Website CMS › FAQs', 'manual' => 'Enter manually'])]),
            cms_fd('select', 'columns', 'Columns', ['col' => 6, 'default' => '1', 'options' => cms_opts(['1' => '1', '2' => '2'])]),
            cms_fd('select', 'category', 'Category', ['col' => 6, 'options' => cms_opts(['' => 'All categories'] + cms_faq_categories()), 'when' => ['source' => 'auto']]),
            cms_fd('number', 'limit', 'Maximum', ['col' => 6, 'min' => 1, 'max' => 30, 'default' => 8, 'when' => ['source' => 'auto']]),
            cms_fd('repeater', 'items', 'Questions', ['when' => ['source' => 'manual'], 'required' => true, 'min_items' => 1, 'max_items' => 30, 'item_label' => 'q', 'fields' => [
                cms_fd('text', 'q', 'Question', ['required' => true, 'max' => 300]), cms_fd('textarea', 'a', 'Answer', ['required' => true, 'max' => 2000, 'rows' => 3])]]),
        ]), 'default' => ['heading' => 'Frequently asked questions', 'source' => 'auto', 'category' => '', 'limit' => 6, 'columns' => '1', 'items' => []]],
        'cta' => ['label' => 'Call to action', 'icon' => 'megaphone', 'group' => 'Layout', 'description' => 'A band with a heading and buttons.', 'fields' => [
            cms_fd('text', 'eyebrow', 'Eyebrow', ['max' => 120, 'col' => 4]), cms_fd('text', 'title', 'Title', ['required' => true, 'max' => 190, 'col' => 8]),
            cms_fd('textarea', 'text', 'Text', ['max' => 400, 'rows' => 2]),
            cms_link_fd('primary', 'Primary button'), cms_link_fd('secondary', 'Secondary button'),
            cms_fd('image', 'image', 'Photo', ['col' => 6]),
            cms_fd('select', 'theme', 'Theme', ['col' => 6, 'default' => 'dark', 'options' => cms_opts(['dark' => 'Dark (navy)', 'orange' => 'Orange-red', 'light' => 'Light (warm grey)'])]),
        ], 'default' => ['title' => 'Ready to Build a Brighter Future?', 'text' => 'Join GIMT and take the next step towards your academic and professional success.',
            'primary' => ['label' => 'Apply for Admission', 'url' => '/apply'], 'secondary' => ['label' => 'Talk to a Counsellor', 'url' => '/contact'], 'theme' => 'dark']],
        'gallery' => ['label' => 'Gallery', 'icon' => 'images', 'group' => 'Media', 'description' => 'Photo grid with a lightbox.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'source', 'Photos', ['col' => 6, 'default' => 'manual', 'options' => cms_opts(['manual' => 'Pick photos', 'gallery' => 'From a gallery album'])]),
            cms_fd('gallery', 'gallery_id', 'Gallery album', ['col' => 6, 'when' => ['source' => 'gallery'], 'required' => true]),
            cms_fd('select', 'layout', 'Layout', ['col' => 6, 'default' => 'grid', 'options' => cms_opts(['grid' => 'Grid', 'masonry' => 'Masonry', 'bento' => 'Bento'])]),
            cms_fd('select', 'columns', 'Columns', ['col' => 6, 'default' => '3', 'options' => cms_opts(['2' => '2', '3' => '3', '4' => '4'])]),
            cms_fd('repeater', 'items', 'Photos', ['when' => ['source' => 'manual'], 'required' => true, 'min_items' => 1, 'max_items' => 40, 'item_label' => 'caption', 'fields' => [
                cms_fd('image', 'image', 'Photo', ['required' => true, 'col' => 6]), cms_fd('text', 'alt', 'Description', ['max' => 190, 'col' => 6]),
                cms_fd('text', 'caption', 'Caption', ['max' => 190])]]),
        ]), 'default' => ['heading' => 'Campus in pictures', 'source' => 'manual', 'layout' => 'grid', 'columns' => '3', 'items' => [
            ['image' => $stock('facility-classroom.jpg'), 'alt' => 'Smart classroom', 'caption' => 'Smart Classrooms'],
            ['image' => $stock('facility-labs.jpg'), 'alt' => 'Computer laboratory', 'caption' => 'Advanced Laboratories'],
            ['image' => $stock('facility-library.jpg'), 'alt' => 'Digital library', 'caption' => 'Digital Library']]]],
        'course_listing' => ['label' => 'Course listing', 'icon' => 'graduation-cap', 'group' => 'Data', 'description' => 'Program cards from the Programs table.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('select', 'mode', 'Programs', ['col' => 6, 'default' => 'all', 'options' => cms_opts(['all' => 'All active programs', 'featured' => 'Featured programs', 'level' => 'By level', 'department' => 'By department', 'selected' => 'Hand-picked'])]),
            cms_fd('number', 'limit', 'Maximum cards', ['col' => 6, 'min' => 1, 'max' => 24, 'default' => 6]),
            cms_fd('select', 'level', 'Level', ['col' => 6, 'when' => ['mode' => 'level'], 'required' => true, 'options' => cms_opts(['UG' => 'Undergraduate', 'PG' => 'Postgraduate', 'PhD' => 'Doctoral', 'Diploma' => 'Diploma', 'Certificate' => 'Certificate'])]),
            cms_fd('department', 'department_id', 'Department', ['col' => 6, 'when' => ['mode' => 'department'], 'required' => true]),
            cms_fd('programs', 'program_ids', 'Programs', ['when' => ['mode' => 'selected'], 'required' => true]),
            cms_fd('toggle', 'show_filters', 'Show category filters', ['col' => 6]), cms_link_fd('cta', 'Button'),
        ]), 'default' => ['heading' => 'Explore our programs', 'mode' => 'all', 'limit' => 6, 'show_filters' => true, 'cta' => ['label' => 'View All Programs', 'url' => '/programs']]],
        'faculty_listing' => ['label' => 'Faculty listing', 'icon' => 'users', 'group' => 'Data', 'description' => 'Faculty cards from Faculty & Staff.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('department', 'department_id', 'Department', ['col' => 6, 'help' => 'Leave empty for every department.']),
            cms_fd('number', 'limit', 'Maximum', ['col' => 6, 'min' => 1, 'max' => 48, 'default' => 8]),
            cms_fd('toggle', 'show_qualification', 'Show qualification', ['col' => 6, 'default' => true]), cms_fd('toggle', 'show_bio', 'Show short bio', ['col' => 6]),
            cms_link_fd('cta', 'Button'),
        ]), 'default' => ['heading' => 'Meet our faculty', 'limit' => 8, 'show_qualification' => true, 'show_bio' => false, 'cta' => ['label' => 'View All Faculty', 'url' => '/faculty']]],
        'placement_section' => ['label' => 'Placement section', 'icon' => 'briefcase-business', 'group' => 'Data', 'description' => 'Placement assistance, with real placement numbers, recruiters and offers when recorded.', 'fields' => array_merge(cms_heading_fields(), [
            cms_fd('repeater', 'stats', 'Statistics', ['max_items' => 4, 'item_label' => 'label', 'fields' => cms_stat_item_fields()]),
            cms_fd('toggle', 'show_recruiters', 'Show recruiter logos', ['col' => 6, 'default' => true]),
            cms_fd('number', 'recruiters_limit', 'Logos', ['col' => 6, 'min' => 4, 'max' => 48, 'default' => 16, 'when' => ['show_recruiters' => true]]),
            cms_fd('toggle', 'show_offers', 'Show top offers', ['col' => 6, 'default' => true]),
            cms_fd('number', 'offers_limit', 'Offers', ['col' => 6, 'min' => 3, 'max' => 12, 'default' => 6, 'when' => ['show_offers' => true]]),
            cms_link_fd('cta', 'Button'),
        ]), 'default' => ['heading' => 'Placement assistance', 'stats' => [
            ['value' => '', 'suffix' => '%', 'label' => 'Placement rate', 'icon' => 'trending-up', 'source' => 'placement_rate'],
            ['value' => '', 'prefix' => '₹', 'suffix' => ' LPA', 'label' => 'Highest package', 'icon' => 'trophy', 'source' => 'highest_package'],
            ['value' => '', 'suffix' => '+', 'label' => 'Recruiters', 'icon' => 'handshake', 'source' => 'recruiters']],
            'show_recruiters' => true, 'recruiters_limit' => 16, 'show_offers' => true, 'offers_limit' => 6, 'cta' => ['label' => 'View Placement Details', 'url' => '/placement']]],
    ];
}

/* =====================================================================================================================
 * Validation
 * ===================================================================================================================*/

/** Allowed link targets: /path, #anchor, http(s)://, mailto:, tel: */
function cms_valid_url(string $v): bool
{
    if (preg_match('/[\s<>"]/', $v) || preg_match('#^\s*(javascript|data|vbscript):#i', $v)) {
        return false;
    }
    if (str_starts_with($v, '/') || str_starts_with($v, '#') || str_starts_with($v, '?')) {
        return !str_starts_with($v, '//');
    }
    if (preg_match('#^(mailto:|tel:)\S+$#i', $v)) {
        return true;
    }
    return (bool) preg_match('#^https?://[^\s/$.?\#][^\s]*$#i', $v) && filter_var($v, FILTER_VALIDATE_URL) !== false;
}

/** Image values: bundled/uploaded relative path (no traversal) or an absolute http(s) URL. */
function cms_valid_image(string $v): bool
{
    if (preg_match('#^https?://#i', $v)) {
        return filter_var($v, FILTER_VALIDATE_URL) !== false;
    }
    return (bool) preg_match('#^(assets/(images|uploads)/)[A-Za-z0-9_\-./]+\.(jpe?g|png|webp|gif|svg)$#i', $v) && !str_contains($v, '..');
}

function cms_valid_video(string $v): bool
{
    return (bool) preg_match('#^https?://(www\.)?(youtube\.com/(watch\?v=|embed/|shorts/)|youtu\.be/|(player\.)?vimeo\.com/)#i', $v)
        || (bool) preg_match('#\.(mp4|webm)(\?.*)?$#i', $v);
}

/** Is the 'when' condition of a field satisfied by the sibling values? */
function cms_when_matches(array $field, array $values): bool
{
    foreach ((array) ($field['when'] ?? []) as $k => $expected) {
        $actual = $values[$k] ?? null;
        if (is_bool($expected)) {
            if ((bool) $actual !== $expected) {
                return false;
            }
        } elseif (!in_array((string) $actual, array_map('strval', (array) $expected), true)) {
            return false;
        }
    }
    return true;
}

/**
 * Validate data against field definitions. Unknown keys are dropped, values are typed and trimmed.
 * Errors are written to $errors keyed by dotted path ("content.items.2.title").
 */
function cms_validate_fields(array $fields, $data, string $path, array &$errors): array
{
    $data = is_array($data) ? $data : [];
    // Resolve select/toggle values first so 'when' conditions see typed values.
    $clean = [];
    $deferred = [];
    $fields = array_values(array_filter($fields, fn ($f) => $f['type'] !== 'group'));   // sub-headings of the form: no value
    foreach ($fields as $f) {
        if (!empty($f['when'])) {
            $deferred[] = $f;
            continue;
        }
        $clean[$f['name']] = cms_validate_value($f, $data[$f['name']] ?? null, $path . '.' . $f['name'], $errors, true);
    }
    foreach ($deferred as $f) {
        // Fields hidden by their condition keep their value (so switching back loses nothing) but report no errors.
        $active = cms_when_matches($f, $clean);
        $ignored = [];
        $clean[$f['name']] = $active
            ? cms_validate_value($f, $data[$f['name']] ?? null, $path . '.' . $f['name'], $errors, true)
            : cms_validate_value($f, $data[$f['name']] ?? null, $path . '.' . $f['name'], $ignored, false);
    }
    // keep definition order
    $ordered = [];
    foreach ($fields as $f) {
        $ordered[$f['name']] = $clean[$f['name']];
    }
    return $ordered;
}

/** Validate one value. $active = false skips required checks (field hidden by its 'when' condition). */
function cms_validate_value(array $f, $v, string $path, array &$errors, bool $active = true)
{
    $label = $f['label'];
    $required = !empty($f['required']) && $active;
    $type = $f['type'];
    $str = function ($v): string {
        return is_scalar($v) ? trim((string) $v) : '';
    };
    switch ($type) {
        case 'text':
        case 'textarea':
        case 'icon':
        case 'url':
        case 'image':
            $s = $str($v);
            if ($type === 'text' || $type === 'icon') {
                $s = preg_replace('/\s+/u', ' ', $s);
            } else {
                $s = str_replace("\r\n", "\n", $s);
            }
            if ($s === '') {
                if ($required) {
                    $errors[$path] = "$label is required.";
                }
                return '';
            }
            $max = $f['max'] ?? ($type === 'textarea' ? 1000 : 255);
            if (mb_strlen($s) > $max) {
                $errors[$path] = "$label may not be longer than $max characters.";
                return mb_substr($s, 0, $max);
            }
            if ($type === 'url' && !cms_valid_url($s)) {
                $errors[$path] = 'Enter a valid link, e.g. /about, #section or https://example.com.';
            } elseif ($type === 'url' && ($f['pattern'] ?? '') === 'video' && !cms_valid_video($s)) {
                $errors[$path] = 'Enter a YouTube or Vimeo link, or a direct .mp4 / .webm file URL.';
            } elseif ($type === 'image' && !cms_valid_image($s)) {
                $errors[$path] = 'Choose an image from the media library or upload one.';
            } elseif ($type === 'icon' && !in_array($s, cms_icon_names(), true)) {
                $errors[$path] = 'Choose an icon from the list.';
            } elseif (($f['pattern'] ?? '') === 'anchor' && !preg_match('/^[a-z0-9][a-z0-9\-]*$/', $s)) {
                $errors[$path] = 'Use lowercase letters, numbers and dashes only.';
            }
            return $s;
        case 'richtext':
            $html = sanitize_html(is_string($v) ? $v : '');
            if (trim(strip_tags($html, '<img><iframe>')) === '') {
                if ($required) {
                    $errors[$path] = "$label is required.";
                }
                return '';
            }
            if (mb_strlen($html) > 60000) {
                $errors[$path] = "$label is too long.";
            }
            return $html;
        case 'link':
            $l = is_array($v) ? $v : [];
            $labelV = preg_replace('/\s+/u', ' ', $str($l['label'] ?? ''));
            $urlV = $str($l['url'] ?? '');
            if ($labelV === '' && $urlV === '') {
                if ($required) {
                    $errors[$path] = "$label is required.";
                }
                return ['label' => '', 'url' => ''];
            }
            if ($labelV === '') {
                $errors[$path . '.label'] = 'Add the button text.';
            } elseif (mb_strlen($labelV) > 60) {
                $errors[$path . '.label'] = 'Button text may not be longer than 60 characters.';
            }
            if ($urlV === '') {
                $errors[$path . '.url'] = 'Add the link.';
            } elseif (mb_strlen($urlV) > 255 || !cms_valid_url($urlV)) {
                $errors[$path . '.url'] = 'Enter a valid link, e.g. /apply or https://example.com.';
            }
            return ['label' => mb_substr($labelV, 0, 60), 'url' => mb_substr($urlV, 0, 255)];
        case 'color':
            $s = strtoupper($str($v));
            if ($s !== '' && !preg_match('/^#[0-9A-F]{6}$/', $s)) {
                $errors[$path] = 'Choose a colour, for example #0B1554.';
                return '';
            }
            return $s;
        case 'select':
        case 'palette':
            $s = $str($v);
            if ($s === '' && isset($f['default'])) {
                $s = (string) $f['default'];
            }
            $allowed = array_map(fn ($o) => (string) $o['value'], $f['options'] ?? []);
            if ($s !== '' && !in_array($s, $allowed, true)) {
                $errors[$path] = "Select a valid $label.";
                return api_str($f['default'] ?? null);
            }
            if ($s === '' && $required) {
                $errors[$path] = "$label is required.";
            }
            return $s;
        case 'multiselect':
            $allowed = array_map(fn ($o) => (string) $o['value'], $f['options'] ?? []);
            $vals = array_values(array_unique(array_filter(array_map($str, is_array($v) ? $v : []), fn ($x) => $x !== '')));
            $bad = array_diff($vals, $allowed);
            if ($bad) {
                $errors[$path] = "Select valid $label.";
                $vals = array_values(array_intersect($vals, $allowed));
            }
            if (!$vals && $required) {
                $errors[$path] = "$label is required.";
            }
            return $vals;
        case 'number':
            if ($v === null || $v === '' || !is_scalar($v)) {
                if ($required) {
                    $errors[$path] = "$label is required.";
                }
                return $f['default'] ?? null;
            }
            if (!is_numeric($v)) {
                $errors[$path] = "$label must be a number.";
                return $f['default'] ?? null;
            }
            $n = (isset($f['step']) && floor((float) $f['step']) != (float) $f['step']) ? (float) $v : (int) round((float) $v);
            if (isset($f['min']) && $n < $f['min']) {
                $errors[$path] = "$label must be at least {$f['min']}.";
            } elseif (isset($f['max']) && $n > $f['max']) {
                $errors[$path] = "$label may not be greater than {$f['max']}.";
            }
            return $n;
        case 'toggle':
            if ($v === null) {
                return (bool) ($f['default'] ?? false);
            }
            return in_array($v, [true, 1, '1', 'true', 'on', 'yes'], true);
        case 'list':
            $max = $f['item_max'] ?? 60;
            $vals = [];
            foreach (is_array($v) ? $v : [] as $item) {
                $s = preg_replace('/\s+/u', ' ', $str($item));
                if ($s === '') {
                    continue;
                }
                if (mb_strlen($s) > $max) {
                    $errors[$path] = "Each entry may not be longer than $max characters.";
                    $s = mb_substr($s, 0, $max);
                }
                $vals[] = $s;
            }
            if (isset($f['max_items']) && count($vals) > $f['max_items']) {
                $errors[$path] = "Add at most {$f['max_items']} entries.";
            }
            if (!$vals && $required) {
                $errors[$path] = "$label is required.";
            }
            return $vals;
        case 'repeater':
            $items = [];
            foreach (array_values(is_array($v) ? $v : []) as $i => $item) {
                $items[] = cms_validate_fields($f['fields'], $item, $path . '.' . $i, $errors);
            }
            $min = $f['min_items'] ?? ($required ? 1 : 0);
            if ($active && $required && count($items) < $min) {
                $errors[$path] = $min === 1 ? "Add at least one item to $label." : "Add at least $min items to $label.";
            } elseif ($active && !$required && !empty($f['min_items']) && count($items) > 0 && count($items) < $f['min_items']) {
                $errors[$path] = "Add at least {$f['min_items']} items to $label.";
            }
            if (isset($f['max_items']) && count($items) > $f['max_items']) {
                $errors[$path] = "$label may have at most {$f['max_items']} items.";
            }
            return $items;
        case 'programs':
            $ids = array_values(array_unique(array_filter(array_map('intval', is_array($v) ? $v : []))));
            if ($ids) {
                $found = array_map('intval', db_column('SELECT id FROM programs WHERE id IN (' . implode(',', $ids) . ')'));
                if (count($found) !== count($ids)) {
                    $errors[$path] = 'One or more selected programs no longer exist.';
                    $ids = array_values(array_intersect($ids, $found));
                }
            }
            if (!$ids && $required) {
                $errors[$path] = "Select at least one program.";
            }
            return $ids;
        case 'department':
        case 'gallery':
            $id = (int) (is_scalar($v) ? $v : 0);
            if ($id <= 0) {
                if ($required) {
                    $errors[$path] = "$label is required.";
                }
                return null;
            }
            $table = $type === 'department' ? 'departments' : 'galleries';
            if (!(int) db_value('SELECT COUNT(*) FROM ' . $table . ' WHERE id = ?', [$id])) {
                $errors[$path] = "Selected $label no longer exists.";
                return null;
            }
            return $id;
    }
    return null;
}

/**
 * Validate a home page section update. $input: title, subtitle, content, is_enabled (optional).
 * @return array [clean ['title','subtitle','content'], errors]
 */
function cms_validate_section(string $key, array $input): array
{
    $def = cms_section_types()[$key] ?? null;
    if (!$def) {
        return [[], ['section_key' => 'Unknown home page section.']];
    }
    $errors = [];
    $title = preg_replace('/\s+/u', ' ', trim(api_str($input['title'] ?? null)));
    $subtitle = trim(str_replace("\r\n", "\n", api_str($input['subtitle'] ?? null)));
    if ($title === '' && !empty($def['title_required'])) {
        $errors['title'] = $def['title_label'] . ' is required.';
    } elseif (mb_strlen($title) > 190) {
        $errors['title'] = $def['title_label'] . ' may not be longer than 190 characters.';
    }
    if (mb_strlen($subtitle) > 500) {
        $errors['subtitle'] = $def['subtitle_label'] . ' may not be longer than 500 characters.';
    }
    $content = $input['content'] ?? [];
    if (is_string($content)) {
        $content = json_decode($content, true) ?? [];
    }
    $clean = cms_validate_fields($def['fields'], $content, 'content', $errors);
    return [['title' => $title === '' ? null : $title, 'subtitle' => $subtitle === '' ? null : $subtitle, 'content' => $clean], $errors];
}

function cms_block_id(): string
{
    return 'b' . substr(bin2hex(random_bytes(5)), 0, 8);
}

/**
 * Validate page builder blocks (docs/CMS.md §2).
 * @return array [clean blocks, errors keyed "blocks.{i}.data.{field}"]
 */
function cms_validate_blocks($blocks): array
{
    if ($blocks === null || $blocks === '') {
        return [[], []];
    }
    if (is_string($blocks)) {
        $blocks = json_decode($blocks, true);
    }
    if (!is_array($blocks)) {
        return [[], ['blocks' => 'Blocks must be a list.']];
    }
    $types = cms_block_types();
    $errors = [];
    $clean = [];
    $ids = [];
    if (count($blocks) > 60) {
        $errors['blocks'] = 'A page can have at most 60 blocks.';
    }
    foreach (array_values($blocks) as $i => $b) {
        $b = is_array($b) ? $b : [];
        $type = (string) ($b['type'] ?? '');
        if (!isset($types[$type])) {
            $errors["blocks.$i.type"] = 'Unknown block type "' . mb_substr($type, 0, 30) . '".';
            continue;
        }
        $id = (string) ($b['id'] ?? '');
        if (!preg_match('/^[a-z0-9_\-]{1,40}$/i', $id) || isset($ids[$id])) {
            $id = cms_block_id();
        }
        $ids[$id] = true;
        $settings = is_array($b['settings'] ?? null) ? $b['settings'] : [];
        $anchor = trim((string) ($settings['anchor'] ?? ''));
        if ($anchor !== '' && !preg_match('/^[a-z0-9][a-z0-9\-]{0,59}$/', $anchor)) {
            $errors["blocks.$i.settings.anchor"] = 'Anchor: use lowercase letters, numbers and dashes only.';
            $anchor = slugify($anchor);
        }
        $bg = (string) ($settings['background'] ?? 'white');
        $pad = (string) ($settings['padding'] ?? 'normal');
        // legacy flat blocks {type, ...fields}
        $data = isset($b['data']) && is_array($b['data']) ? $b['data'] : array_diff_key($b, array_flip(['id', 'type', 'hidden', 'settings']));
        $clean[] = [
            'id' => $id,
            'type' => $type,
            'hidden' => in_array($b['hidden'] ?? false, [true, 1, '1', 'true'], true),
            'settings' => [
                'anchor' => $anchor,
                'background' => in_array($bg, ['white', 'light', 'cream', 'sand', 'dark'], true) ? $bg : 'white',
                'padding' => in_array($pad, ['normal', 'tight', 'none'], true) ? $pad : 'normal',
            ],
            'data' => cms_validate_fields($types[$type]['fields'], $data, "blocks.$i.data", $errors),
        ];
    }
    return [$clean, $errors];
}

/** Blocks stored on a page row, normalised to {id, type, hidden, settings, data} (no validation, unknown types dropped). */
function cms_normalize_blocks($raw): array
{
    $blocks = is_string($raw) ? json_decode($raw, true) : $raw;
    if (!is_array($blocks)) {
        return [];
    }
    $types = cms_block_types();
    $out = [];
    $seen = [];
    foreach ($blocks as $b) {
        if (!is_array($b) || !isset($types[$b['type'] ?? ''])) {
            continue;
        }
        $id = (string) ($b['id'] ?? '');
        if ($id === '' || isset($seen[$id])) {
            $id = cms_block_id();
        }
        $seen[$id] = true;
        $data = isset($b['data']) && is_array($b['data']) ? $b['data'] : array_diff_key($b, array_flip(['id', 'type', 'hidden', 'settings']));
        $out[] = ['id' => $id, 'type' => $b['type'], 'hidden' => !empty($b['hidden']),
            'settings' => (is_array($b['settings'] ?? null) ? $b['settings'] : []) + ['anchor' => '', 'background' => 'white', 'padding' => 'normal'], 'data' => $data];
    }
    return $out;
}

/** Visible blocks of a page for rendering on the website. */
function cms_page_blocks(array $page): array
{
    return array_values(array_filter(cms_normalize_blocks($page['blocks'] ?? null), fn ($b) => !$b['hidden']));
}

/** Escaped paragraphs from plain text (blank line = new paragraph). */
function cms_paragraphs(?string $text, string $class = ''): string
{
    $out = '';
    foreach (preg_split('/\n\s*\n/', trim((string) $text)) as $p) {
        if (trim($p) !== '') {
            $out .= '<p' . ($class ? ' class="' . e($class) . '"' : '') . '>' . nl2br(e(trim($p))) . '</p>';
        }
    }
    return $out;
}

/* =====================================================================================================================
 * Pages
 * ===================================================================================================================*/

/** Slugs that have a dedicated PHP template in the web root (about.php → about). */
function cms_template_slugs(): array
{
    static $slugs = null;
    if ($slugs === null) {
        $slugs = [];
        foreach (glob(APP_ROOT . '/*.php') ?: [] as $f) {
            $slugs[] = basename($f, '.php');
        }
        // Detail/utility scripts and the error pages are never route templates for a CMS page.
        $slugs = array_values(array_diff($slugs, ['index', 'page', 'post', 'event', 'notice', 'gallery', 'program', 'sitemap', 'robots', 'llms', 'indexnow', 'site-kit', 'install', '404', '500']));
    }
    return $slugs;
}

/**
 * Slugs a NEW page may not take: URL prefixes the router owns, top-level folders, and every slug that already has its
 * own PHP template or public route (a page called "apply" would never be shown — apply.php answers /apply).
 */
function cms_reserved_slugs(): array
{
    static $list = null;
    if ($list === null) {
        $list = ['admin', 'api', 'assets', 'page', 'blog', 'events', 'notices', 'gallery', 'programs', 'verify-certificate', 'sitemap', 'robots', 'storage',
            'portal', 'search', 'home', 'index', 'login', 'logout', 'includes', 'config', 'database', 'docs', 'frontend', 'tools', 'app', 'vendor', '404', '500',
            'llms', 'llms-full', 'indexnow'];
        foreach (glob(APP_ROOT . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $list[] = strtolower(basename($dir));
        }
        foreach (glob(APP_ROOT . '/*.php') ?: [] as $file) {
            $list[] = strtolower(basename($file, '.php'));
        }
        foreach (array_keys(cms_public_routes()) as $route) {
            $list[] = ltrim($route, '/');
        }
        $list = array_values(array_unique(array_filter($list)));
    }
    return $list;
}

/** Does a page slug belong to a dedicated website template / known public route (about → about.php, /placement …)? */
function cms_page_is_route(string $slug): bool
{
    return in_array($slug, cms_template_slugs(), true) || isset(cms_public_routes()['/' . $slug]);
}

/**
 * Public path of a CMS page: the system route /{slug} for system pages and pages with a dedicated template
 * (the router maps /{slug} to page.php when no {slug}.php exists), otherwise /page/{slug}.
 */
function cms_page_url(array $page): string
{
    $slug = (string) ($page['slug'] ?? '');
    if ($slug === '' || $slug === 'home') {
        return '/';
    }
    return !empty($page['is_system']) || cms_page_is_route($slug) ? '/' . $slug : '/page/' . $slug;
}

/** Where the SEO of a page is stored: ['route', '/about'] for template/route pages, ['page', id] for pages served by page.php. */
function cms_page_seo_ref(array $page): array
{
    $slug = (string) ($page['slug'] ?? '');
    return cms_page_is_route($slug) ? ['route', '/' . $slug] : ['page', (int) $page['id']];
}

/** Unique slug for a new page (adds -2, -3 …). */
function cms_unique_page_slug(string $base, ?int $ignoreId = null): string
{
    $base = slugify($base) ?: 'page';
    $slug = $base;
    $n = 1;
    while ((int) db_value('SELECT COUNT(*) FROM pages WHERE slug = ?' . ($ignoreId ? ' AND id <> ?' : ''), $ignoreId ? [$slug, $ignoreId] : [$slug])) {
        $slug = $base . '-' . (++$n);
    }
    return $slug;
}

/* =====================================================================================================================
 * Menus
 * ===================================================================================================================*/

/** Menu row for a location, created on demand. */
function cms_menu_ensure(string $location): array
{
    $loc = cms_menu_locations()[$location] ?? null;
    if (!$loc) {
        throw new InvalidArgumentException('Unknown menu location.');
    }
    $row = db_row('SELECT * FROM menus WHERE location = ?', [$location]);
    if (!$row) {
        $id = db_insert('menus', ['name' => $loc['label'], 'location' => $location, 'status' => 'active']);
        $row = db_row('SELECT * FROM menus WHERE id = ?', [$id]);
    }
    return $row;
}

/** Items of a menu as a tree (children arrays). */
function cms_menu_tree(int $menuId, bool $activeOnly = false): array
{
    $rows = db_all('SELECT mi.*, p.title AS page_title, p.slug AS page_slug, p.status AS page_status FROM menu_items mi LEFT JOIN pages p ON p.id = mi.page_id
                    WHERE mi.menu_id = ?' . ($activeOnly ? " AND mi.status = 'active'" : '') . ' ORDER BY mi.sort_order, mi.id', [$menuId]);
    $by = [];
    foreach ($rows as $r) {
        $r['id'] = (int) $r['id'];
        $r['menu_id'] = (int) $r['menu_id'];
        $r['parent_id'] = $r['parent_id'] !== null ? (int) $r['parent_id'] : null;
        $r['page_id'] = $r['page_id'] !== null ? (int) $r['page_id'] : null;
        $r['is_mega'] = (bool) $r['is_mega'];
        $r['sort_order'] = (int) $r['sort_order'];
        $by[(int) $r['parent_id']][] = $r;
    }
    $build = function (int $parent) use (&$build, $by): array {
        $out = [];
        foreach ($by[$parent] ?? [] as $r) {
            $r['children'] = $build($r['id']);
            $out[] = $r;
        }
        return $out;
    };
    return $build(0);
}

/**
 * Save a whole menu tree in one transaction (insert new, update existing, delete removed items).
 * $items: [{id?, title, url, page_id, target, icon, description, is_mega, status, children: [...]}]
 * @throws CrudValidationException
 */
function cms_menu_save_tree(string $location, array $items, array $menuPatch = []): array
{
    $loc = cms_menu_locations()[$location] ?? null;
    if (!$loc) {
        throw new CrudException('Unknown menu location.');
    }
    $menu = cms_menu_ensure($location);
    $menuId = (int) $menu['id'];
    $errors = [];
    $pages = [];
    foreach (db_all('SELECT id, slug, title, is_system FROM pages') as $p) {
        $pages[(int) $p['id']] = $p;
    }
    $icons = cms_icon_names();
    $count = 0;
    $clean = function (array $list, int $depth, string $path, bool $parentMega) use (&$clean, &$errors, &$count, $pages, $icons, $loc, $location): array {
        $out = [];
        foreach (array_values($list) as $i => $it) {
            $p = "$path.$i";
            $it = is_array($it) ? $it : [];
            $count++;
            $title = preg_replace('/\s+/u', ' ', trim((string) ($it['title'] ?? '')));
            $url = trim((string) ($it['url'] ?? ''));
            $pageId = (int) ($it['page_id'] ?? 0) ?: null;
            if ($title === '') {
                $errors["$p.title"] = 'Title is required.';
            } elseif (mb_strlen($title) > 100) {
                $errors["$p.title"] = 'Title may not be longer than 100 characters.';
            }
            if ($pageId !== null) {
                if (!isset($pages[$pageId])) {
                    $errors["$p.page_id"] = 'The selected page no longer exists.';
                    $pageId = null;
                } else {
                    // keep a ?query / #anchor typed after the page URL (e.g. /admissions#fees)
                    $base = cms_page_url($pages[$pageId]);
                    $suffix = str_starts_with($url, $base) && in_array(substr($url, strlen($base), 1), ['?', '#'], true) ? substr($url, strlen($base)) : '';
                    $url = $base . $suffix;
                }
            }
            if ($url === '') {
                $errors["$p.url"] = 'Enter a URL or choose a page.';
            } elseif (mb_strlen($url) > 255 || !cms_valid_url($url)) {
                $errors["$p.url"] = 'Enter a valid link, e.g. /about, /programs#mba or https://example.com.';
            }
            $icon = trim((string) ($it['icon'] ?? ''));
            if ($icon !== '' && !in_array($icon, $icons, true)) {
                $errors["$p.icon"] = 'Choose an icon from the list.';
                $icon = '';
            }
            $desc = preg_replace('/\s+/u', ' ', trim((string) ($it['description'] ?? '')));
            if (mb_strlen($desc) > 190) {
                $errors["$p.description"] = 'Description may not be longer than 190 characters.';
            }
            $isMega = !empty($it['is_mega']) && $depth === 0 && $location === 'header';
            $children = is_array($it['children'] ?? null) ? $it['children'] : [];
            $maxDepth = (int) $loc['depth'];
            if ($children && $depth + 1 >= $maxDepth) {
                $errors["$p.children"] = $maxDepth === 1 ? 'This menu is a flat list — sub-items are not allowed.' : 'Too many levels for this menu.';
                $children = [];
            }
            if ($children && $location === 'header' && $depth === 1 && !$parentMega) {
                $errors["$p.children"] = 'Third-level links are only allowed inside a mega menu.';
                $children = [];
            }
            $out[] = [
                'id' => (int) ($it['id'] ?? 0) ?: null,
                'title' => mb_substr($title, 0, 100),
                'url' => mb_substr($url, 0, 255),
                'page_id' => $pageId,
                'target' => ($it['target'] ?? '_self') === '_blank' ? '_blank' : '_self',
                'icon' => $icon ?: null,
                'description' => $desc === '' ? null : mb_substr($desc, 0, 190),
                'is_mega' => $isMega ? 1 : 0,
                'status' => ($it['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
                'children' => $clean($children, $depth + 1, "$p.children", $isMega),
            ];
        }
        return $out;
    };
    $tree = $clean($items, 0, 'items', false);
    if ($count > 250) {
        $errors['items'] = 'A menu can have at most 250 items.';
    }
    $name = trim((string) ($menuPatch['name'] ?? $menu['name']));
    if ($name === '' || mb_strlen($name) > 100) {
        $errors['name'] = 'Menu name is required (max 100 characters).';
    }
    if ($errors) {
        throw new CrudValidationException($errors, 'Please fix the highlighted menu items and try again.');
    }
    $status = ($menuPatch['status'] ?? $menu['status']) === 'inactive' ? 'inactive' : 'active';
    db_transaction(function () use ($menuId, $tree, $name, $status) {
        db_update('menus', ['name' => $name, 'status' => $status], 'id = ?', [$menuId]);
        $existing = array_map('intval', db_column('SELECT id FROM menu_items WHERE menu_id = ?', [$menuId]));
        $kept = [];
        $write = function (array $list, ?int $parentId) use (&$write, &$kept, $existing, $menuId) {
            foreach ($list as $i => $it) {
                $row = ['menu_id' => $menuId, 'parent_id' => $parentId, 'title' => $it['title'], 'url' => $it['url'], 'page_id' => $it['page_id'],
                    'target' => $it['target'], 'icon' => $it['icon'], 'description' => $it['description'], 'is_mega' => $it['is_mega'],
                    'sort_order' => $i + 1, 'status' => $it['status']];
                if ($it['id'] && in_array($it['id'], $existing, true) && !in_array($it['id'], $kept, true)) {
                    db_update('menu_items', $row, 'id = ?', [$it['id']]);
                    $id = $it['id'];
                } else {
                    $id = db_insert('menu_items', $row);
                }
                $kept[] = $id;
                $write($it['children'], $id);
            }
        };
        // detach everything first so moving an item under a node that is later deleted cannot cascade-delete it
        db_exec('UPDATE menu_items SET parent_id = NULL WHERE menu_id = ?', [$menuId]);
        $write($tree, null);
        $remove = array_diff($existing, $kept);
        if ($remove) {
            db_exec('DELETE FROM menu_items WHERE menu_id = ? AND id IN (' . implode(',', array_map('intval', $remove)) . ')', [$menuId]);
        }
    });
    return ['menu' => db_row('SELECT * FROM menus WHERE id = ?', [$menuId]), 'items' => cms_menu_tree($menuId), 'count' => $count];
}

/**
 * Built-in links of each location — identical to the fallbacks in includes/navbar.php and includes/footer.php
 * (the website shows them while a menu is empty). Used by the core seeder and "Load default links" in the admin.
 */
function cms_menu_fallback(string $location): array
{
    $l = fn (string $title, string $url, array $o = []) => $o + ['title' => $title, 'url' => $url, 'children' => []];
    $session = current_session()['name'] ?? '2026-27';
    return match ($location) {
        'header' => [
            $l('Home', '/'),
            $l('Programs', '/programs', ['is_mega' => true]),
            $l('Admissions', '/admissions', ['children' => [
                $l('Admissions Open ' . $session, '/admissions-open', ['icon' => 'sparkles', 'description' => 'Programs, fees and how to apply']),
                $l('Admission Process', '/admissions#process', ['icon' => 'clipboard-check', 'description' => 'Five simple steps to join GIMT']),
                $l('Apply Online', '/apply', ['icon' => 'file-text', 'description' => 'Start your application in minutes']),
                $l('Fees & Scholarships', '/admissions#fees', ['icon' => 'wallet', 'description' => 'Fee structure, instalments & awards']),
                $l('Eligibility & Documents', '/admissions#eligibility', ['icon' => 'file-check', 'description' => 'Who can apply and what to upload']),
                $l('Important Dates', '/admissions#dates', ['icon' => 'calendar-days', 'description' => 'Key dates of the ' . $session . ' session']),
                $l('FAQs', '/faq', ['icon' => 'message-circle', 'description' => 'Answers to common questions']),
            ]]),
            $l('Academics', '/academics', ['children' => [
                $l('Academics Overview', '/academics', ['icon' => 'school', 'description' => 'Departments, pedagogy and calendar']),
                $l('Departments', '/academics#departments', ['icon' => 'building-2', 'description' => 'Schools and departments at GIMT']),
                $l('Our Faculty', '/faculty', ['icon' => 'graduation-cap', 'description' => 'Departments and teaching staff']),
                $l('Academic Calendar', '/academics#calendar', ['icon' => 'calendar-days', 'description' => 'Semesters, exams and holidays']),
                $l('Research & Innovation', '/research', ['icon' => 'microscope', 'description' => 'Projects, publications and incubation']),
                $l('Verify Certificate', '/verify-certificate', ['icon' => 'circle-check', 'description' => 'Check a GIMT certificate online']),
            ]]),
            $l('Campus Life', '/campus', ['children' => [
                $l('Campus & Facilities', '/campus', ['icon' => 'building', 'description' => 'Classrooms, computer lab and library']),
                $l('Student Life & Clubs', '/campus-life', ['icon' => 'palette', 'description' => 'Clubs, fests and student activities']),
                $l('Hostel (Proposed)', '/hostel', ['icon' => 'bed-double', 'description' => 'Plans and interest registration']),
                $l('Placements', '/placement', ['icon' => 'briefcase-business', 'description' => 'Placement assistance and career guidance']),
                $l('Alumni', '/alumni', ['icon' => 'users', 'description' => 'Alumni network and registration']),
                $l('Photo Gallery', '/gallery', ['icon' => 'image', 'description' => 'Campus moments in pictures']),
            ]]),
            $l('News & Events', '/blog', ['children' => [
                $l('News & Blog', '/blog', ['icon' => 'newspaper', 'description' => 'Stories, achievements and articles']),
                $l('Events', '/events', ['icon' => 'calendar-check', 'description' => 'Seminars, fests and workshops']),
                $l('Notice Board', '/notices', ['icon' => 'megaphone', 'description' => 'Circulars, exam and holiday notices']),
            ]]),
            $l('About', '/about', ['children' => [
                $l('About GIMT', '/about', ['icon' => 'landmark', 'description' => 'Our story, campus and values']),
                $l('Vision & Mission', '/vision-mission', ['icon' => 'target', 'description' => 'What drives us every day']),
                $l('Our Zones', '/office-network', ['icon' => 'network', 'description' => 'Six proposed zones across India']),
                $l('Approvals & Affiliations', '/about#approvals', ['icon' => 'badge-check', 'description' => 'Recognitions of our programs']),
                $l('Mandatory Disclosure', '/mandatory-disclosure', ['icon' => 'file-text', 'description' => 'Statutory information about GIMT']),
                $l('Policies', '/policies', ['icon' => 'shield-check', 'description' => 'Anti-ragging, grievance & POSH']),
                // the top-level Contact item shows in the bar only from 1536 px
                $l('Contact Us', '/contact', ['icon' => 'map-pin', 'description' => 'Address, phone and directions']),
            ]]),
            $l('Contact', '/contact'),
        ],
        // the footer links every public page of the website (owner request 2026-12-13), policies only up to the Disclaimer (2026-12-14)
        'footer_quick' => [$l('About GIMT', '/about'), $l('Vision & Mission', '/vision-mission'), $l('Our Faculty', '/faculty'), $l('Approvals', '/about#approvals'),
            $l('Academics', '/academics'), $l('Research & Innovation', '/research'), $l('Campus & Facilities', '/campus'), $l('Student Life & Clubs', '/campus-life'),
            $l('Hostel (Proposed)', '/hostel'), $l('Photo Gallery', '/gallery'), $l('Our Zones', '/office-network'), $l('Contact Us', '/contact')],
        'header_quick' => [$l('Certificate Courses', '/certifications', ['icon' => 'award']), $l('Fees & Scholarships', '/admissions#fees', ['icon' => 'wallet']),
            $l('Admission Process', '/admissions#process', ['icon' => 'clipboard-check']), $l('Placements', '/placement', ['icon' => 'briefcase-business']),
            $l('Notices', '/notices', ['icon' => 'megaphone']), $l('Events', '/events', ['icon' => 'calendar-days']), $l('Our Zones', '/office-network', ['icon' => 'map']),
            $l('Contact Us', '/contact', ['icon' => 'map-pin'])],
        'footer_academics' => [$l('All Programs', '/programs'), $l('Undergraduate', '/programs?category=ug'), $l('Postgraduate', '/programs?category=pg'), $l('Diploma', '/programs?category=diploma'),
            $l('Certificate Courses', '/certifications'), $l('Management', '/programs/management-studies'), $l('Computer Science', '/programs/computer-science-engineering'), $l('Computer Applications', '/programs/computer-applications'),
            $l('Commerce', '/programs/commerce'), $l('Compare Programs', '/programs#compare')],
        'footer_admissions' => [$l('Apply Online', '/apply'), $l('Admissions Open', '/admissions-open'), $l('Admission Process', '/admissions#process'), $l('Eligibility', '/admissions#eligibility'),
            $l('Fees & Scholarships', '/admissions#fees'), $l('Scholarships', '/admissions#scholarships'), $l('Important Dates', '/admissions#dates'), $l('Enquire Now', '/admissions#enquiry'),
            $l('Verify Certificate', '/verify-certificate')],
        // the portals' sign-in pages directly (the old /student-portal and /faculty-portal URLs only redirect there)
        'footer_support' => [$l('Student Portal', '/portal/student/login'), $l('Faculty Portal', '/portal/faculty/login'), $l('Placements', '/placement'), $l('Alumni', '/alumni'),
            $l('Academic Calendar', '/academics#calendar'), $l('News & Blog', '/blog'), $l('Events', '/events'), $l('Notices', '/notices'),
            $l('FAQs', '/faq'), $l('Search', '/search')],
        'legal' => [$l('Privacy Policy', '/privacy-policy'), $l('Terms & Conditions', '/terms-and-conditions'), $l('Cookie Policy', '/cookie-policy'), $l('Refund Policy', '/refund-policy'),
            $l('Refund & Cancellation', '/refund-and-cancellation-policy'), $l('Disclaimer', '/disclaimer')],
        'topbar' => [$l('Student Login', '/portal/student/login', ['icon' => 'user']), $l('Faculty Login', '/portal/faculty/login', ['icon' => 'user-round']), $l('Admin', '/admin/login', ['icon' => 'lock'])],
        default => [],
    };
}

/** Link fallback items to CMS pages whose URL matches (keeps the URL — anchors included — unchanged). */
function cms_menu_link_pages(array $items, array $pagesBySlug): array
{
    foreach ($items as &$it) {
        $path = trim((string) parse_url((string) $it['url'], PHP_URL_PATH), '/');
        if ($path !== '' && !str_contains($path, '/') && isset($pagesBySlug[$path]) && cms_page_url($pagesBySlug[$path]) === '/' . $path) {
            $it['page_id'] = (int) $pagesBySlug[$path]['id'];
        }
        $it['children'] = cms_menu_link_pages($it['children'] ?? [], $pagesBySlug);
    }
    return $items;
}

/** Icon for a program row (mirrors program_icon() in includes/components.php). */
function cms_program_icon(array $p): string
{
    return ['management' => 'briefcase-business', 'technology' => 'cpu', 'computer-applications' => 'laptop', 'commerce' => 'chart-column',
        'science' => 'flask-conical', 'diploma' => 'award', 'certificate' => 'badge-check'][slugify(api_str($p['category'] ?? null))] ?? 'graduation-cap';
}

/** Mega-menu columns built from the programs table: [[title, url, children: [...]]] */
function cms_program_menu_columns(): array
{
    $groups = ['Undergraduate' => ['ug', []], 'Postgraduate' => ['pg', []], 'Diploma & Certificate' => ['diploma', []]];
    foreach (db_all("SELECT name, short_name, slug, level, category, duration_label FROM programs WHERE status = 'active' AND show_on_website = 1 ORDER BY sort_order, name") as $p) {
        $g = $p['level'] === 'UG' ? 'Undergraduate' : (in_array($p['level'], ['PG', 'PhD'], true) ? 'Postgraduate' : 'Diploma & Certificate');
        $groups[$g][1][] = ['title' => $p['short_name'] ?: $p['name'], 'url' => '/programs/' . $p['slug'], 'icon' => cms_program_icon($p),
            'description' => trim(($p['category'] ?: '') . ($p['duration_label'] ? ' · ' . $p['duration_label'] : ''), ' ·'), 'children' => []];
    }
    $cols = [];
    foreach ($groups as $title => [$cat, $children]) {
        if ($children) {
            $cols[] = ['title' => $title, 'url' => '/programs?category=' . $cat, 'children' => $children];
        }
    }
    return $cols;
}

/**
 * Header "Programs" mega menu. $mode 'auto' removes its children so the website auto-fills it with program cards and
 * level / department filters (recommended); 'columns' writes editable Undergraduate / Postgraduate / Diploma &
 * Certificate columns built from the programs table. Returns the number of programs.
 */
function cms_sync_program_menu(string $mode = 'auto'): int
{
    $menu = cms_menu_ensure('header');
    $tree = cms_menu_tree((int) $menu['id']);
    $cols = $mode === 'columns' ? cms_program_menu_columns() : [];
    $found = false;
    foreach ($tree as &$item) {
        if ($item['is_mega'] || str_starts_with((string) $item['url'], '/programs')) {
            $item['is_mega'] = true;
            $item['children'] = $cols;
            $found = true;
            break;
        }
    }
    unset($item);
    if (!$found) {
        array_splice($tree, min(1, count($tree)), 0, [['title' => 'Programs', 'url' => '/programs', 'is_mega' => true, 'children' => $cols]]);
    }
    cms_menu_save_tree('header', $tree);
    return (int) db_value("SELECT COUNT(*) FROM programs WHERE status = 'active' AND show_on_website = 1");
}

/* =====================================================================================================================
 * Media
 * ===================================================================================================================*/

/** Bundled photography (assets/images/site) offered in the image picker. */
function cms_stock_images(): array
{
    $out = [];
    foreach (glob(APP_ROOT . '/assets/images/site/*') ?: [] as $f) {
        if (!preg_match('/\.(jpe?g|png|webp)$/i', $f)) {
            continue;
        }
        $info = @getimagesize($f);
        $name = basename($f);
        $out[] = ['id' => null, 'path' => 'assets/images/site/' . $name, 'title' => ucwords(str_replace(['-', '_'], ' ', pathinfo($name, PATHINFO_FILENAME))),
            'width' => $info[0] ?? null, 'height' => $info[1] ?? null, 'size' => (int) filesize($f), 'source' => 'stock'];
    }
    return $out;
}

/** Register an uploaded image in the media library (table `media`). Returns the media id. */
function cms_register_media(array $res, string $folder = 'page-builder', ?string $alt = null): int
{
    return db_insert('media', [
        'filename' => basename($res['path']), 'original_name' => $res['original_name'] ?? null, 'path' => $res['path'], 'mime' => $res['mime'] ?? null,
        'size_bytes' => $res['size'] ?? null, 'type' => 'image', 'width' => $res['width'] ?? null, 'height' => $res['height'] ?? null,
        'alt_text' => $alt ? mb_substr($alt, 0, 255) : null, 'title' => $res['original_name'] ? mb_substr(pathinfo($res['original_name'], PATHINFO_FILENAME), 0, 190) : null,
        'folder' => $folder, 'uploaded_by' => user_id(),
    ]);
}

/* =====================================================================================================================
 * SEO
 * ===================================================================================================================*/

function cms_seo_entity_types(): array
{
    return ['route' => 'Routes', 'page' => 'Pages', 'program' => 'Programs', 'post' => 'Blog posts', 'event' => 'Events', 'notice' => 'Notices'];
}

/** Known public routes: path => [label, template file, description, priority, changefreq] */
function cms_public_routes(): array
{
    $d = fn (string $label, string $file, string $desc, float $prio = 0.8, string $freq = 'weekly') => ['label' => $label, 'file' => $file, 'description' => $desc, 'priority' => $prio, 'changefreq' => $freq];
    // the hostel page answers 404 while it is hidden (Settings › Website › Hostel page)
    $hostelStatus = (string) setting('hostel_page_status', 'planned');
    $hostel = $hostelStatus === 'hidden' ? [] : ['/hostel' => $hostelStatus === 'open' ? $d('Hostel', 'hostel.php', 'Hostel accommodation for GIMT students and how to ask for a room.', 0.6, 'monthly')
        : $d('Hostel (Proposed)', 'hostel.php', 'Status of the proposed GIMT hostel and free interest registration for students.', 0.6, 'monthly')];
    return [
        '/' => $d('Home', 'index.php', 'Global Institute of Management & Technology (GIMT), Noida — industry-focused UG, PG, diploma and certificate programs.', 1.0, 'daily'),
        '/about' => $d('About GIMT', 'about.php', 'Our story, vision and mission, programs and campus.', 0.8, 'monthly'),
        '/office-network' => $d('Our Zones', 'office-network.php', 'Proposed All India zone-wise office network of GIMT Group of Institutes: head office, six zonal offices and state offices on a map of India.', 0.6, 'monthly'),
        '/programs' => $d('Programs', 'programs.php', 'Explore undergraduate, postgraduate, diploma and certificate programs at GIMT.', 0.9, 'weekly'),
        '/certifications' => $d('Certificate Courses', 'certifications.php', 'Short certificate courses in management, computers, communication, AI and career skills at GIMT Noida.', 0.8, 'weekly'),
        '/admissions' => $d('Admissions', 'admissions.php', 'Admission process, eligibility, fees, scholarships and important dates.', 0.9, 'weekly'),
        '/admissions-open' => $d('Admissions Open (campaign)', 'admissions-open.php', 'Admissions open — apply now and get free career counselling.', 0.7, 'weekly'),
        '/academics' => $d('Academics', 'academics.php', 'Departments, faculty, academic calendar and research at GIMT.', 0.8, 'monthly'),
        '/campus' => $d('Campus Life', 'campus.php', 'Classrooms, computer lab, library, clubs and student life at GIMT.', 0.7, 'monthly'),
        '/placement' => $d('Placements', 'placement.php', 'Placement statistics, recruiters and career development at GIMT.', 0.8, 'monthly'),
        '/alumni' => $d('Alumni', 'alumni.php', 'The GIMT alumni network, success stories and events.', 0.6, 'monthly'),
        '/faculty' => $d('Faculty', 'faculty.php', 'Meet the experienced faculty members of GIMT.', 0.6, 'monthly'),
        '/contact' => $d('Contact Us', 'contact.php', 'Contact GIMT admissions and student support — phone, email, address and map.', 0.7, 'yearly'),
        '/blog' => $d('News & Blog', 'blog.php', 'Latest news, achievements and articles from GIMT.', 0.7, 'daily'),
        '/events' => $d('Events', 'events.php', 'Upcoming and past events at GIMT.', 0.6, 'weekly'),
        '/notices' => $d('Notice Board', 'notices.php', 'Official notices and circulars from GIMT.', 0.6, 'daily'),
        '/gallery' => $d('Gallery', 'gallery.php', 'Photo albums from the GIMT campus and events.', 0.5, 'monthly'),
        '/faq' => $d('FAQs', 'faq.php', 'Answers to frequently asked questions about admissions, fees and campus life.', 0.6, 'monthly'),
        '/apply' => $d('Apply Online', 'apply.php', 'Apply online for admission to GIMT programs.', 0.8, 'monthly'),
        '/verify-certificate' => $d('Verify a Certificate', 'verify-certificate.php', 'Verify the authenticity of a certificate issued by GIMT.', 0.3, 'yearly'),
    ] + $hostel;
}

/** All SEO rows keyed "type:id" / "route:/path". */
function cms_seo_rows(): array
{
    $out = [];
    foreach (db_all('SELECT * FROM seo_settings') as $r) {
        $out[$r['entity_type'] === 'route' ? 'route:' . $r['route'] : $r['entity_type'] . ':' . (int) $r['entity_id']] = $r;
    }
    return $out;
}

function cms_seo_suffix(): string
{
    return ' | ' . setting('institute_short_name', 'GIMT');
}

/**
 * Coverage entries for one entity type (or all), each with effective values, issues and a 0-100 score.
 * Entry keys: key, type, entity_id, route, title, url, status, is_public, has_seo, seo_id, meta_title, effective_title,
 * title_length, meta_description, effective_description, description_length, og_image, effective_og_image, robots,
 * include_in_sitemap, issues[], score, updated_at.
 */
function cms_seo_entries(?string $type = null): array
{
    $seo = cms_seo_rows();
    $types = $type ? [$type] : array_keys(cms_seo_entity_types());
    $raw = [];
    $try = function (string $sql, array $args = []): array {
        try {
            return db_all($sql, $args);
        } catch (Throwable $e) {
            return [];
        }
    };
    foreach ($types as $t) {
        switch ($t) {
            case 'route':
                $known = cms_public_routes();
                foreach ($known as $path => $r) {
                    $raw[] = ['type' => 'route', 'entity_id' => null, 'route' => $path, 'title' => $r['label'], 'url' => $path, 'status' => is_file(APP_ROOT . '/' . $r['file']) ? 'live' : 'planned',
                        'is_public' => is_file(APP_ROOT . '/' . $r['file']), 'fallback_description' => $r['description'], 'fallback_image' => 'assets/images/og/gimt-share.jpg', 'updated_at' => null];
                }
                foreach ($seo as $k => $row) {
                    if ($row['entity_type'] === 'route' && !isset($known[$row['route']])) {
                        $raw[] = ['type' => 'route', 'entity_id' => null, 'route' => $row['route'], 'title' => $row['meta_title'] ?: $row['route'], 'url' => $row['route'], 'status' => 'custom',
                            'is_public' => true, 'fallback_description' => '', 'fallback_image' => null, 'updated_at' => $row['updated_at']];
                    }
                }
                break;
            case 'page':
                foreach ($try('SELECT id, title, slug, is_system, status, published_at, excerpt, subtitle, banner_image, content, blocks, updated_at, created_at FROM pages ORDER BY title') as $p) {
                    [$refType, $ref] = cms_page_seo_ref($p);
                    // draft text waiting for the institute ("[To be confirmed by GIMT: …]", placeholder people cards): page.php
                    // renders such a page noindex,follow and the sitemap leaves it out — flagged so the owner sees what to fill
                    $visible = array_values(array_filter(json_decode(api_str($p['blocks'] ?? null), true) ?: [], fn ($b) => is_array($b) && empty($b['hidden'])));
                    $draftText = (string) $p['content'] . ' ' . json_encode($visible, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    $drafts = $refType === 'route' ? 0 : substr_count($draftText, '[To be confirmed') + substr_count($draftText, '(placeholder)');
                    $raw[] = ['type' => 'page', 'entity_id' => (int) $p['id'], 'route' => $refType === 'route' ? $ref : null, 'title' => $p['title'], 'url' => cms_page_url($p), 'status' => $p['status'],
                        'is_public' => $p['status'] === 'published', 'fallback_description' => $p['excerpt'] ?: $p['subtitle'], 'fallback_image' => $p['banner_image'],
                        'updated_at' => $p['updated_at'] ?: $p['created_at'], 'seo_key' => $refType === 'route' ? 'route:' . $ref : 'page:' . $p['id'], 'placeholders' => $drafts];
                }
                break;
            case 'program':
                foreach ($try('SELECT id, name, slug, status, show_on_website, overview, image, updated_at, created_at FROM programs ORDER BY sort_order, name') as $p) {
                    $raw[] = ['type' => 'program', 'entity_id' => (int) $p['id'], 'route' => null, 'title' => $p['name'], 'url' => '/programs/' . $p['slug'],
                        'status' => $p['status'] === 'active' && $p['show_on_website'] ? 'published' : 'hidden', 'is_public' => $p['status'] === 'active' && (int) $p['show_on_website'] === 1,
                        'fallback_description' => $p['overview'], 'fallback_image' => $p['image'], 'updated_at' => $p['updated_at'] ?: $p['created_at']];
                }
                break;
            case 'post':
                foreach ($try('SELECT id, title, slug, status, published_at, excerpt, content, thumbnail, updated_at, created_at FROM blog_posts ORDER BY COALESCE(published_at, created_at) DESC LIMIT 2000') as $p) {
                    $raw[] = ['type' => 'post', 'entity_id' => (int) $p['id'], 'route' => null, 'title' => $p['title'], 'url' => '/blog/' . $p['slug'], 'status' => $p['status'],
                        'is_public' => $p['status'] === 'published', 'fallback_description' => $p['excerpt'] ?: $p['content'], 'fallback_image' => $p['thumbnail'], 'updated_at' => $p['updated_at'] ?: $p['created_at']];
                }
                break;
            case 'event':
                foreach ($try('SELECT id, title, slug, status, show_on_website, excerpt, description, image, updated_at, created_at FROM events ORDER BY start_datetime DESC LIMIT 2000') as $p) {
                    $public = in_array($p['status'], ['published', 'completed'], true) && (int) $p['show_on_website'] === 1;
                    $raw[] = ['type' => 'event', 'entity_id' => (int) $p['id'], 'route' => null, 'title' => $p['title'], 'url' => '/events/' . $p['slug'], 'status' => $public ? 'published' : $p['status'],
                        'is_public' => $public, 'fallback_description' => $p['excerpt'] ?: $p['description'], 'fallback_image' => $p['image'], 'updated_at' => $p['updated_at'] ?: $p['created_at']];
                }
                break;
            case 'notice':
                foreach ($try('SELECT id, title, slug, status, show_on_website, description, updated_at, created_at FROM notices ORDER BY COALESCE(publish_date, created_at) DESC LIMIT 2000') as $p) {
                    $public = $p['status'] === 'published' && (int) $p['show_on_website'] === 1;
                    $raw[] = ['type' => 'notice', 'entity_id' => (int) $p['id'], 'route' => null, 'title' => $p['title'], 'url' => '/notices/' . $p['slug'], 'status' => $public ? 'published' : $p['status'],
                        'is_public' => $public, 'fallback_description' => $p['description'], 'fallback_image' => null, 'updated_at' => $p['updated_at'] ?: $p['created_at']];
                }
                break;
        }
    }
    $suffix = cms_seo_suffix();
    $audit = cms_seo_audit_index();
    $sitemapPaths = [];
    foreach (cms_sitemap_urls() as $u) {
        $sitemapPaths[$u['path']] = true;
    }
    $generic = cms_seo_generic_schema_types();
    $routesWithSchema = array_flip(cms_seo_routes_with_schema());
    $out = [];
    foreach ($raw as $r) {
        $key = $r['seo_key'] ?? ($r['type'] === 'route' ? 'route:' . $r['route'] : $r['type'] . ':' . $r['entity_id']);
        $s = $seo[$key] ?? null;
        $path = strtok((string) $r['url'], '?') ?: '/';
        $a = $audit[$path === '/' ? '/' : rtrim($path, '/')] ?? null;
        $metaTitle = trim((string) ($s['meta_title'] ?? ''));
        $metaDesc = trim((string) ($s['meta_description'] ?? ''));
        // Effective values = what the page really prints: the custom value, else the title/description the latest
        // audit crawled from the live page, else the template default.
        $crawledTitle = trim((string) ($a['title'] ?? ''));
        $crawledDesc = trim((string) ($a['description'] ?? ''));
        $effTitle = $metaTitle !== '' ? $metaTitle : ($crawledTitle !== '' ? $crawledTitle : ($r['type'] === 'route' && $r['route'] === '/' ? institute_name() . $suffix : $r['title'] . $suffix));
        $fallbackDesc = trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $r['fallback_description'], ENT_QUOTES | ENT_HTML5, 'UTF-8'))));
        $effDesc = $metaDesc !== '' ? $metaDesc : ($crawledDesc !== '' ? $crawledDesc : ($fallbackDesc !== '' ? str_limit($fallbackDesc, 160) : ''));
        $titleSource = $metaTitle !== '' ? 'custom' : ($crawledTitle !== '' ? 'crawled' : 'automatic');
        $descSource = $metaDesc !== '' ? 'custom' : ($crawledDesc !== '' ? 'crawled' : ($effDesc !== '' ? 'automatic' : 'none'));
        $og = trim((string) ($s['og_image'] ?? ''));
        $effOg = $og !== '' ? $og : ((string) $r['fallback_image']);
        $robots = $s['robots'] ?? 'index,follow';
        $focus = trim((string) ($s['focus_keyword'] ?? ''));
        $canonical = trim((string) ($s['canonical_url'] ?? ''));
        $tl = mb_strlen($effTitle);
        $dl = mb_strlen($effDesc);
        $issues = [];
        if ($effTitle === '') {
            $issues[] = 'missing_title';
        } elseif ($tl > 60) {
            $issues[] = 'title_long';
        } elseif ($tl < 30) {
            $issues[] = 'title_short';
        }
        if ($effDesc === '') {
            $issues[] = 'missing_description';
        } elseif ($dl > 160) {
            $issues[] = 'description_long';
        } elseif ($dl < 70) {
            $issues[] = 'description_short';
        }
        if ($descSource === 'automatic') {
            $issues[] = 'auto_description';
        }
        $ogMissingFile = $effOg !== '' && cms_seo_image_file_missing($effOg);
        if ($effOg === '') {
            $issues[] = 'missing_og_image';
        } elseif ($ogMissingFile) {
            $issues[] = 'og_image_file_missing';
        }
        $drafts = (int) ($r['placeholders'] ?? 0);
        if ($drafts > 0) {
            $issues[] = 'draft_placeholder';
            if (!str_contains($robots, 'noindex')) {
                $robots = 'noindex,follow'; // what page.php prints while draft text remains
            }
        }
        if (str_contains($robots, 'noindex')) {
            $issues[] = 'noindex';
            if (isset($sitemapPaths[$path])) {
                $issues[] = 'noindex_in_sitemap';
            }
        }
        if ($a && in_array('noindex_in_sitemap', $a['issues'], true) && !in_array('noindex_in_sitemap', $issues, true)) {
            $issues[] = 'noindex_in_sitemap';
        }
        if ($canonical !== '' && cms_seo_canonical_elsewhere($canonical, $path)) {
            $issues[] = 'canonical_elsewhere';
        }
        if ($focus !== '') {
            if (!cms_seo_contains($effTitle, $focus)) {
                $issues[] = 'keyword_not_in_title';
            }
            if ($effDesc !== '' && !cms_seo_contains($effDesc, $focus)) {
                $issues[] = 'keyword_not_in_description';
            }
            if ($a && trim((string) $a['h1']) !== '' && !cms_seo_contains($a['h1'], $focus)) {
                $issues[] = 'keyword_not_in_h1';
            }
        } elseif (in_array($r['type'], ['route', 'page', 'program'], true)) {
            $issues[] = 'no_focus_keyword';
        }
        // Structured data: admin JSON-LD, else page-specific types the audit found, else what the template is known to print
        $hasSchema = trim((string) ($s['schema_json'] ?? '')) !== '';
        if (!$hasSchema) {
            if ($a && $a['schema_known']) {
                $hasSchema = (bool) array_diff(array_map('strtolower', $a['schema_types']), $generic);
            } else {
                $hasSchema = in_array($r['type'], ['page', 'program', 'post', 'event', 'notice'], true) || isset($routesWithSchema[(string) $r['route']]);
            }
        }
        if (!$hasSchema) {
            $issues[] = 'no_schema';
        }
        if ($a) {
            foreach (['h1_missing', 'img_alt_missing', 'broken_links'] as $code) {
                if (in_array($code, $a['issues'], true)) {
                    $issues[] = $code;
                }
            }
            if (array_filter($a['issues'], fn ($i) => is_string($i) && str_starts_with($i, 'schema_') && $i !== 'schema_none')) {
                $issues[] = 'schema_invalid';
            }
        }
        $penalty = cms_seo_issue_penalties() + ['draft_placeholder' => 20];
        $score = max(0, 100 - array_sum(array_map(fn ($i) => $penalty[$i] ?? 0, $issues)));
        $out[] = [
            'key' => $key, 'type' => $r['type'], 'entity_id' => $r['entity_id'], 'route' => $r['route'], 'title' => $r['title'], 'url' => $r['url'],
            'status' => $r['status'], 'is_public' => (bool) $r['is_public'], 'has_seo' => (bool) $s, 'seo_id' => $s ? (int) $s['id'] : null,
            'meta_title' => $metaTitle, 'effective_title' => $effTitle, 'title_length' => $tl, 'title_source' => $titleSource,
            'meta_description' => $metaDesc, 'effective_description' => $effDesc, 'description_length' => $dl, 'description_source' => $descSource,
            'og_image' => $og, 'effective_og_image' => $effOg, 'og_image_exists' => !$ogMissingFile, 'robots' => $robots, 'include_in_sitemap' => $s ? (bool) $s['include_in_sitemap'] : true,
            'canonical_url' => $canonical, 'focus_keyword' => $focus, 'index_status' => $s['index_status'] ?? null, 'index_checked_at' => $s['index_checked_at'] ?? null,
            'h1' => $a['h1'] ?? null, 'audited_at' => $a['crawled_at'] ?? null,
            'issues' => $issues, 'score' => $score, 'updated_at' => $s['updated_at'] ?? $r['updated_at'],
            'placeholder_count' => $drafts,
        ];
    }
    // Duplicate titles / descriptions across public URLs (one SEO record counted once: route-template pages share a key)
    $titles = [];
    $descs = [];
    $seenKey = [];
    foreach ($out as $e) {
        if (!$e['is_public'] || isset($seenKey[$e['key']]) || in_array('noindex', $e['issues'], true) || in_array('canonical_elsewhere', $e['issues'], true)) {
            continue;
        }
        $seenKey[$e['key']] = true;
        if ($e['effective_title'] !== '') {
            $titles[mb_strtolower($e['effective_title'])][$e['key']] = true;
        }
        if ($e['effective_description'] !== '') {
            $descs[mb_strtolower($e['effective_description'])][$e['key']] = true;
        }
    }
    $penalty = cms_seo_issue_penalties() + ['draft_placeholder' => 20];
    foreach ($out as &$e) {
        if (!$e['is_public']) {
            continue;
        }
        $add = [];
        if ($e['effective_title'] !== '' && count($titles[mb_strtolower($e['effective_title'])] ?? []) > 1) {
            $add[] = 'duplicate_title';
        }
        if ($e['effective_description'] !== '' && count($descs[mb_strtolower($e['effective_description'])] ?? []) > 1) {
            $add[] = 'duplicate_description';
        }
        if ($add) {
            $e['issues'] = array_merge($e['issues'], $add);
            $e['score'] = max(0, 100 - array_sum(array_map(fn ($i) => $penalty[$i] ?? 0, $e['issues'])));
        }
    }
    unset($e);
    return $out;
}

/** Score penalty per issue (100 - sum = score). Informational codes cost nothing. */
function cms_seo_issue_penalties(): array
{
    return ['missing_title' => 30, 'title_long' => 10, 'title_short' => 5, 'missing_description' => 25, 'description_long' => 5, 'description_short' => 5,
        'auto_description' => 0, 'missing_og_image' => 10, 'og_image_file_missing' => 10, 'noindex' => 0, 'duplicate_title' => 15, 'duplicate_description' => 10,
        'canonical_elsewhere' => 0, 'noindex_in_sitemap' => 15, 'no_focus_keyword' => 5, 'keyword_not_in_title' => 10, 'keyword_not_in_description' => 5,
        'keyword_not_in_h1' => 5, 'no_schema' => 5, 'h1_missing' => 10, 'img_alt_missing' => 5, 'broken_links' => 15, 'schema_invalid' => 10];
}

function cms_seo_issue_labels(): array
{
    return ['missing_title' => 'No title', 'title_long' => 'Title over 60 characters', 'title_short' => 'Title under 30 characters', 'missing_description' => 'No description',
        'description_long' => 'Description over 160 characters', 'description_short' => 'Description under 70 characters',
        'auto_description' => 'Auto-generated description', 'missing_og_image' => 'No social share image', 'og_image_file_missing' => 'Share image file not found', 'noindex' => 'Hidden from search (noindex)',
        'duplicate_title' => 'Duplicate title', 'duplicate_description' => 'Duplicate description', 'canonical_elsewhere' => 'Canonical points elsewhere',
        'noindex_in_sitemap' => 'noindex but listed in the sitemap', 'no_focus_keyword' => 'No focus keyword', 'keyword_not_in_title' => 'Focus keyword not in title',
        'keyword_not_in_description' => 'Focus keyword not in description', 'keyword_not_in_h1' => 'Focus keyword not in H1', 'no_schema' => 'No page structured data',
        'h1_missing' => 'Missing H1 (audit)', 'img_alt_missing' => 'Images without alt text (audit)', 'broken_links' => 'Broken links (audit)',
        'schema_invalid' => 'Structured data errors (audit)',
        'draft_placeholder' => 'Draft placeholder text (“[To be confirmed …]”) — kept out of search until filled in'];
}

/** Issue codes that are information only (not counted as "issues to fix"). */
function cms_seo_info_issues(): array
{
    return ['noindex', 'auto_description', 'canonical_elsewhere'];
}

/** SEO dashboard numbers. */
function cms_seo_overview(): array
{
    $entries = cms_seo_entries();
    $public = array_values(array_filter($entries, fn ($e) => $e['is_public']));
    $byType = []; // per-type counts keep every entry (a route-template page appears under Routes AND Pages)
    // site-wide totals and the score count each SEO record once: a route-template page (/programs ...) shares its route's key
    $uniquePublic = [];
    foreach ($public as $e) {
        $uniquePublic[$e['key']] ??= $e;
    }
    $uniquePublic = array_values($uniquePublic);
    $info = cms_seo_info_issues();
    foreach (cms_seo_entity_types() as $t => $label) {
        $list = array_values(array_filter($public, fn ($e) => $e['type'] === $t));
        $all = array_values(array_filter($entries, fn ($e) => $e['type'] === $t));
        $byType[] = ['type' => $t, 'label' => $label, 'total' => count($all), 'public' => count($list),
            'custom' => count(array_filter($list, fn ($e) => $e['has_seo'])),
            'issues' => count(array_filter($list, fn ($e) => array_diff($e['issues'], $info))),
            'score' => $list ? (int) round(array_sum(array_column($list, 'score')) / count($list)) : null];
    }
    $issues = [];
    foreach (array_keys(cms_seo_issue_labels()) as $code) {
        $issues[$code] = count(array_filter($uniquePublic, fn ($e) => in_array($code, $e['issues'], true)));
    }
    $indexStatus = array_fill_keys(array_keys(cms_seo_index_statuses()), 0);
    foreach ($uniquePublic as $e) {
        $indexStatus[$e['index_status'] && isset($indexStatus[$e['index_status']]) ? $e['index_status'] : 'unknown']++;
    }
    usort($uniquePublic, fn ($a, $b) => $a['score'] <=> $b['score'] ?: strcmp($a['title'], $b['title']));
    $sitemap = cms_sitemap_urls(true);
    $auditIndex = cms_seo_audit_index();
    $firstAudit = $auditIndex ? reset($auditIndex) : null;
    return [
        'info_issues' => $info,
        'index_status' => $indexStatus,
        'index_status_labels' => cms_seo_index_statuses(),
        'audit' => $firstAudit ? ['id' => $firstAudit['audit_id'], 'finished_at' => $firstAudit['audit_finished_at'], 'pages' => count($auditIndex)] : null,
        'score' => $uniquePublic ? (int) round(array_sum(array_column($uniquePublic, 'score')) / count($uniquePublic)) : 0,
        'total' => count($uniquePublic),
        'custom' => count(array_filter($uniquePublic, fn ($e) => $e['has_seo'])),
        'coverage' => $uniquePublic ? (int) round(count(array_filter($uniquePublic, fn ($e) => $e['has_seo'])) / count($uniquePublic) * 100) : 0,
        'by_type' => $byType,
        'issues' => $issues,
        'issue_labels' => cms_seo_issue_labels(),
        'worst' => array_slice(array_values(array_filter($uniquePublic, fn ($e) => $e['score'] < 100)), 0, 8),
        'sitemap' => ['urls' => count(array_filter($sitemap, fn ($u) => !$u['pending'])), 'pending' => count(array_filter($sitemap, fn ($u) => $u['pending']))],
        'robots_custom' => trim((string) setting('robots_txt', '')) !== '',
        'noindex' => $issues['noindex'],
    ];
}

/** Resolve an SEO target. Returns ['ref_type','ref_id','ref_route','entity' => [...]] or null when it does not exist. */
function cms_seo_resolve(string $type, ?int $id, ?string $route): ?array
{
    if (!isset(cms_seo_entity_types()[$type])) {
        return null;
    }
    if ($type === 'route') {
        $route = '/' . ltrim(trim((string) $route), '/');
        if ($route !== '/') {
            $route = rtrim($route, '/');
        }
        if (!preg_match('#^/[A-Za-z0-9\-_/.]*$#', $route) || mb_strlen($route) > 190) {
            return null;
        }
        $known = cms_public_routes()[$route] ?? null;
        return ['ref_type' => 'route', 'ref_id' => null, 'ref_route' => $route, 'entity' => ['type' => 'route', 'id' => null, 'route' => $route,
            'title' => $known['label'] ?? $route, 'url' => $route, 'status' => $known ? (is_file(APP_ROOT . '/' . $known['file']) ? 'live' : 'planned') : 'custom',
            'fallback_description' => $known['description'] ?? '', 'fallback_image' => 'assets/images/og/gimt-share.jpg']];
    }
    if (!$id) {
        return null;
    }
    $map = [
        'page' => ['SELECT id, title, slug, is_system, status, COALESCE(excerpt, subtitle) AS d, banner_image AS img FROM pages WHERE id = ?', null],
        'program' => ["SELECT id, name AS title, slug, IF(status = 'active' AND show_on_website = 1, 'published', 'hidden') AS status, overview AS d, image AS img FROM programs WHERE id = ?", '/programs/'],
        'post' => ['SELECT id, title, slug, status, COALESCE(excerpt, content) AS d, thumbnail AS img FROM blog_posts WHERE id = ?', '/blog/'],
        'event' => ['SELECT id, title, slug, status, COALESCE(excerpt, description) AS d, image AS img FROM events WHERE id = ?', '/events/'],
        'notice' => ['SELECT id, title, slug, status, description AS d, NULL AS img FROM notices WHERE id = ?', '/notices/'],
    ];
    try {
        $row = db_row($map[$type][0], [$id]);
    } catch (Throwable $e) {
        $row = null;
    }
    if (!$row) {
        return null;
    }
    $url = $type === 'page' ? cms_page_url($row) : $map[$type][1] . $row['slug'];
    $entity = ['type' => $type, 'id' => (int) $row['id'], 'route' => null, 'title' => $row['title'], 'url' => $url, 'status' => $row['status'],
        'fallback_description' => trim(preg_replace('/\s+/u', ' ', strip_tags(html_entity_decode((string) $row['d'], ENT_QUOTES | ENT_HTML5, 'UTF-8')))), 'fallback_image' => $row['img']];
    if ($type === 'page') {
        [$rt, $ref] = cms_page_seo_ref($row);
        if ($rt === 'route') {
            $entity['route'] = $ref;
            return ['ref_type' => 'route', 'ref_id' => null, 'ref_route' => $ref, 'entity' => $entity];
        }
    }
    return ['ref_type' => $type, 'ref_id' => (int) $row['id'], 'ref_route' => null, 'entity' => $entity];
}

/** Find the SEO row of a resolved target. */
function cms_seo_find(array $target): ?array
{
    return $target['ref_type'] === 'route'
        ? db_row("SELECT * FROM seo_settings WHERE entity_type = 'route' AND route = ?", [$target['ref_route']])
        : db_row('SELECT * FROM seo_settings WHERE entity_type = ? AND entity_id = ?', [$target['ref_type'], $target['ref_id']]);
}

/** Indexing status of a URL (set by people after checking Search Console / Bing Webmaster Tools). */
function cms_seo_index_statuses(): array
{
    return ['unknown' => 'Not checked', 'submitted' => 'Submitted', 'indexed' => 'Indexed', 'excluded' => 'Excluded', 'error' => 'Error'];
}

/** Does a plain-text SEO field contain HTML / script markup? (SEO text is printed into meta tags and must stay plain text.) */
function cms_seo_has_markup(string $v): bool
{
    return $v !== '' && (bool) preg_match('/<\s*[a-z!\/?]|&lt;\s*\/?\s*[a-z]|javascript\s*:|vbscript\s*:|data\s*:\s*text\/html|\bon[a-z]{3,}\s*=\s*["\']?/i', $v);
}

/** "a, b ,a,, c" → "a, b, c" (comma separated keyword list, de-duplicated case-insensitively). */
function cms_seo_keyword_list(string $v): string
{
    $out = [];
    foreach (preg_split('/\s*[,;\n]\s*/u', $v) ?: [] as $k) {
        $k = trim($k);
        if ($k !== '') {
            $out[mb_strtolower($k)] ??= $k;
        }
    }
    return implode(', ', $out);
}

/** Lower-case text with punctuation folded to spaces — for "does the title contain the focus keyword" checks. */
function cms_seo_fold(?string $v): string
{
    $v = mb_strtolower(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    return trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v)));
}

/** Does $text contain $keyword (case / punctuation insensitive)? */
function cms_seo_contains(?string $text, ?string $keyword): bool
{
    $k = cms_seo_fold($keyword);
    return $k !== '' && str_contains(' ' . cms_seo_fold($text) . ' ', ' ' . $k . ' ');
}

/** Path of a canonical URL when it points to this website ("/x"), the absolute URL when it points elsewhere, '' when empty. */
function cms_seo_canonical_path(?string $canonical): string
{
    $c = trim((string) $canonical);
    if ($c === '') {
        return '';
    }
    if (preg_match('#^https?://#i', $c)) {
        $origin = strtolower((string) preg_replace('#^(https?://[^/]+).*$#i', '$1', absolute_url('')));
        $host = strtolower((string) parse_url($c, PHP_URL_HOST));
        if ($host !== '' && $host === strtolower((string) parse_url($origin, PHP_URL_HOST))) {
            $c = (string) (parse_url($c, PHP_URL_PATH) ?: '/') . (($q = parse_url($c, PHP_URL_QUERY)) ? '?' . $q : '');
            $base = rtrim(base_url(''), '/');
            if ($base !== '' && str_starts_with($c, $base)) {
                $c = substr($c, strlen($base)) ?: '/';
            }
        } else {
            return $c;
        }
    }
    $c = '/' . ltrim($c, '/');
    return $c === '/' ? '/' : rtrim($c, '/');
}

/** Does the admin canonical URL of a record point to another address than $url? */
function cms_seo_canonical_elsewhere(?string $canonical, string $url): bool
{
    $c = cms_seo_canonical_path($canonical);
    if ($c === '') {
        return false;
    }
    $u = '/' . ltrim($url, '/');
    $u = $u === '/' ? '/' : rtrim($u, '/');
    return mb_strtolower(rawurldecode($c)) !== mb_strtolower(rawurldecode($u));
}

/**
 * Pages of the latest completed site audit, keyed by path: [path => [title, description, h1, h1_count, images_no_alt,
 * schema_types[], issues[], status_code, crawled_at]]. Empty when no audit has completed yet.
 */
function cms_seo_audit_index(): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $cache = [];
    try {
        $audit = db_row("SELECT id, finished_at FROM seo_audits WHERE status = 'completed' ORDER BY id DESC LIMIT 1");
        if (!$audit) {
            return $cache;
        }
        foreach (db_all("SELECT path, title, description, h1, h1_count, images_no_alt, schema_types, issues, status_code, crawled_at
                         FROM seo_audit_pages WHERE audit_id = ? AND kind = 'page' AND state = 'done'", [$audit['id']]) as $r) {
            $path = (string) $r['path'];
            $path = $path === '/' ? '/' : rtrim($path, '/');
            $issues = json_decode((string) $r['issues'], true);
            $cache[$path] = ['title' => $r['title'], 'description' => $r['description'], 'h1' => $r['h1'], 'h1_count' => $r['h1_count'] !== null ? (int) $r['h1_count'] : null,
                'images_no_alt' => (int) $r['images_no_alt'], 'status_code' => $r['status_code'] !== null ? (int) $r['status_code'] : null,
                'schema_types' => array_values(array_filter(array_map('trim', preg_split('/[,|;\s]+/', (string) $r['schema_types']) ?: []))),
                'schema_known' => $r['schema_types'] !== null,
                'issues' => is_array($issues) ? $issues : [], 'crawled_at' => $r['crawled_at'], 'audit_id' => (int) $audit['id'], 'audit_finished_at' => $audit['finished_at']];
        }
    } catch (Throwable $e) {
        $cache = [];
    }
    return $cache;
}

/** Is $path a local image (assets/…) whose file does not exist on this server? (remote URLs are not checked) */
function cms_seo_image_file_missing(string $path): bool
{
    $p = trim($path);
    if ($p === '' || preg_match('#^(https?:)?//#i', $p) || str_contains($p, '..')) {
        return false;
    }
    $p = (string) preg_replace('#^' . preg_quote(rtrim(base_url(''), '/'), '#') . '/#', '', $p);
    return !is_file(APP_ROOT . '/' . ltrim(strtok($p, '?#') ?: $p, '/'));
}

/** Schema.org types every page carries (site graph + breadcrumbs) — not counted as page-specific structured data. */
function cms_seo_generic_schema_types(): array
{
    return ['organization', 'collegeoruniversity', 'educationalorganization', 'website', 'breadcrumblist', 'searchaction', 'entrypoint', 'postaladdress',
        'geocoordinates', 'contactpoint', 'imageobject', 'listitem', 'thing'];
}

/** Routes whose template prints page-specific JSON-LD (used when no audit data is available). */
function cms_seo_routes_with_schema(): array
{
    return ['/', '/about', '/contact', '/admissions', '/faculty', '/certifications', '/alumni', '/programs', '/blog', '/events', '/notices', '/gallery', '/faq'];
}

/**
 * Validate SEO input. @return array [clean columns, errors]
 */
function cms_seo_check_input(array $in): array
{
    $errors = [];
    // single-line text: collapse whitespace (incl. new lines), drop control characters
    $s = fn (string $k) => trim((string) preg_replace(['/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '/\s+/u'], ['', ' '], api_str($in[$k] ?? null)));
    $data = [
        'meta_title' => $s('meta_title'), 'meta_description' => $s('meta_description'),
        'meta_keywords' => $s('meta_keywords'), 'focus_keyword' => $s('focus_keyword'), 'secondary_keywords' => cms_seo_keyword_list($s('secondary_keywords')),
        'canonical_url' => $s('canonical_url'), 'og_title' => $s('og_title'),
        'og_description' => $s('og_description'), 'og_image' => $s('og_image'),
        'twitter_title' => $s('twitter_title'), 'twitter_description' => $s('twitter_description'), 'image_alt' => $s('image_alt'),
        'robots' => $s('robots') ?: 'index,follow', 'schema_json' => trim(api_str($in['schema_json'] ?? null)),
        'include_in_sitemap' => in_array($in['include_in_sitemap'] ?? true, [true, 1, '1', 'true', 'on'], true) ? 1 : 0,
        'sitemap_priority' => $in['sitemap_priority'] ?? 0.7, 'sitemap_changefreq' => $s('sitemap_changefreq') ?: 'weekly',
        'index_status' => $s('index_status') ?: 'unknown', 'index_checked_at' => $s('index_checked_at'), 'index_note' => $s('index_note'),
    ];
    $textFields = ['meta_title' => [190, 'SEO title'], 'meta_description' => [320, 'Meta description'], 'meta_keywords' => [255, 'Keywords'],
        'focus_keyword' => [120, 'Focus keyword'], 'secondary_keywords' => [500, 'Secondary keywords'], 'canonical_url' => [255, 'Canonical URL'],
        'og_title' => [190, 'Social title'], 'og_description' => [320, 'Social description'], 'og_image' => [255, 'Social image'],
        'twitter_title' => [190, 'X (Twitter) title'], 'twitter_description' => [320, 'X (Twitter) description'], 'image_alt' => [190, 'Image alt text'],
        'index_note' => [255, 'Indexing note']];
    foreach ($textFields as $k => [$max, $label]) {
        if (mb_strlen($data[$k]) > $max) {
            $errors[$k] = "$label may not be longer than $max characters.";
        } elseif (cms_seo_has_markup($data[$k])) {
            $errors[$k] = "$label may not contain HTML tags or scripts. Use plain text only.";
        }
    }
    if ($data['canonical_url'] !== '' && !isset($errors['canonical_url']) && !preg_match('#^(https?://[^\s"\'<>]+|/[^\s"\'<>]*)$#i', $data['canonical_url'])) {
        $errors['canonical_url'] = 'Use an absolute URL (https://…) or a path starting with /.';
    }
    if (!isset(cms_seo_index_statuses()[$data['index_status']])) {
        $errors['index_status'] = 'Select a valid indexing status.';
    }
    if ($data['index_checked_at'] !== '') {
        $t = strtotime($data['index_checked_at']);
        if (!$t || !preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)?$/', $data['index_checked_at'])) {
            $errors['index_checked_at'] = 'Enter a valid date.';
        } elseif ($t > time() + 86400) {
            $errors['index_checked_at'] = 'The checked date cannot be in the future.';
        } else {
            $data['index_checked_at'] = date('Y-m-d H:i:s', $t);
        }
    }
    if ($data['og_image'] !== '' && !cms_valid_image($data['og_image'])) {
        $errors['og_image'] = 'Choose an image from the media library or upload one.';
    }
    if (!isset(cms_robots_options()[$data['robots']])) {
        $errors['robots'] = 'Select a valid robots directive.';
    }
    if (!isset(cms_changefreq_options()[$data['sitemap_changefreq']])) {
        $errors['sitemap_changefreq'] = 'Select a valid change frequency.';
    }
    if (!is_numeric($data['sitemap_priority']) || $data['sitemap_priority'] < 0 || $data['sitemap_priority'] > 1) {
        $errors['sitemap_priority'] = 'Priority must be between 0.0 and 1.0.';
    } else {
        $data['sitemap_priority'] = round((float) $data['sitemap_priority'], 1);
    }
    if ($data['schema_json'] !== '') {
        $decoded = json_decode($data['schema_json'], true);
        if (!is_array($decoded)) {
            $errors['schema_json'] = 'Schema must be valid JSON-LD (an object or an array): ' . json_last_error_msg() . '.';
        } elseif (preg_match('/<\s*\/?\s*script|<!--|javascript\s*:/i', $data['schema_json'])) {
            $errors['schema_json'] = 'Schema may not contain <script> tags, HTML comments or javascript: links.';
        } else {
            $data['schema_json'] = json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if (mb_strlen($data['schema_json']) > 60000) {
                $errors['schema_json'] = 'Schema is too large.';
            }
        }
    }
    foreach ($data as $k => $v) {
        if ($v === '') {
            $data[$k] = null;
        }
    }
    return [$data, $errors];
}

/**
 * Default robots.txt (used when the robots_txt setting is empty) — the recommended rules of the SEO platform,
 * including the managed AI crawler block (app/services/seo.php seo_default_robots_txt()).
 */
function cms_default_robots_txt(): string
{
    require_once APP_ROOT . '/app/services/seo.php';
    return seo_default_robots_txt();
}

/** robots.txt exactly as /robots.txt serves it (custom rules + managed AI block + Sitemap line, or the defaults). */
function cms_robots_txt(): string
{
    require_once APP_ROOT . '/app/services/seo.php';
    return seo_robots_txt();
}

/** Validate robots.txt content. Returns error message or null. */
function cms_robots_error(string $content): ?string
{
    if (mb_strlen($content) > 10000) {
        return 'robots.txt may not be longer than 10,000 characters.';
    }
    foreach (preg_split('/\r?\n/', $content) as $n => $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!preg_match('/^(user-agent|allow|disallow|sitemap|crawl-delay|host|clean-param)\s*:\s*\S.*$/i', $line) && !preg_match('/^disallow\s*:\s*$/i', $line)) {
            return 'Line ' . ($n + 1) . ' is not a valid robots.txt directive: "' . mb_substr($line, 0, 60) . '". Use User-agent, Allow, Disallow, Sitemap or Crawl-delay.';
        }
    }
    return null;
}

/**
 * URLs for the sitemaps: [{loc, path, type, title, lastmod, changefreq, priority, pending}]. Only indexable canonical
 * URLs: excludes noindex and include_in_sitemap = 0 records, records whose admin canonical points elsewhere, drafts / scheduled content, campaign landing pages
 * (/admissions-open and pages with the "landing" template) unless setting landing_indexable = 1, empty CMS pages
 * (rendered noindex by page.php), error pages, admin and portal URLs. Types: route, page, program, post,
 * blog_category (/blog?category=…), event, notice, gallery. Entries whose template file does not exist yet are only
 * returned with $includePending. The website serves them as a sitemap index (sitemap.php, app/services/seo.php).
 */
function cms_sitemap_urls(bool $includePending = false): array
{
    $seo = cms_seo_rows();
    $out = [];
    $seen = [];
    $landingIndexable = setting('landing_indexable', '0') === '1';
    $add = function (string $type, string $title, string $path, ?string $lastmod, string $key, float $prio, string $freq, bool $pending) use (&$out, &$seen, $seo, $includePending) {
        if (isset($seen[$path]) || ($pending && !$includePending)) {
            return;
        }
        $s = $seo[$key] ?? null;
        if ($s && (str_contains((string) $s['robots'], 'noindex') || !(int) $s['include_in_sitemap'])) {
            return;
        }
        // A URL whose admin canonical points to another address is a duplicate: only canonical URLs belong in a sitemap.
        if ($s && trim((string) ($s['canonical_url'] ?? '')) !== '' && cms_seo_canonical_elsewhere((string) $s['canonical_url'], strtok($path, '?') ?: '/')) {
            return;
        }
        $seen[$path] = true;
        $out[] = ['loc' => absolute_url(ltrim($path, '/')), 'path' => $path, 'type' => $type, 'title' => $title,
            'lastmod' => $lastmod ? min(date('Y-m-d', strtotime($lastmod)), date('Y-m-d')) : null, // never in the future
            'changefreq' => $s['sitemap_changefreq'] ?? $freq, 'priority' => $s ? (float) $s['sitemap_priority'] : $prio, 'pending' => $pending];
    };
    $tpl = fn (string $file) => !is_file(APP_ROOT . '/' . $file);
    $try = function (string $sql): array {
        try {
            return db_all($sql);
        } catch (Throwable $e) {
            return [];
        }
    };
    // lastmod of a route = newest of: its template file, its CMS page / SEO record, and the content it lists.
    $latest = [];
    foreach ($try("SELECT 'programs' k, MAX(updated_at) m FROM programs WHERE status = 'active' AND show_on_website = 1
                   UNION ALL SELECT 'blog', MAX(COALESCE(updated_at, published_at)) FROM blog_posts WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW())
                   UNION ALL SELECT 'events', MAX(updated_at) FROM events WHERE show_on_website = 1 AND status IN ('published','completed')
                   UNION ALL SELECT 'notices', MAX(updated_at) FROM notices WHERE status = 'published' AND show_on_website = 1 AND (publish_date IS NULL OR publish_date <= NOW())
                   UNION ALL SELECT 'gallery', MAX(updated_at) FROM galleries WHERE status = 'published'") as $r) {
        $latest['/' . $r['k']] = $r['m'];
    }
    $latest['/'] = max(array_filter($latest) ?: [null]);
    $pageDates = [];
    foreach ($try("SELECT slug, updated_at FROM pages WHERE status = 'published'") as $r) {
        $pageDates['/' . $r['slug']] = $r['updated_at'];
    }
    // Listing pages that are empty are thin content (noindex while empty) — not sitemap material (cms_thin_listing_paths()).
    $emptyRoutes = cms_thin_listing_paths();
    // CMS pages with draft text ("[To be confirmed by GIMT: …]") or /leadership without one confirmed profile render
    // noindex,follow (page.php) — leave them out too.
    $draftCount = function (array $p): int {
        $blocks = array_values(array_filter(json_decode(api_str($p['blocks'] ?? null), true) ?: [], fn ($b) => is_array($b) && empty($b['hidden'])));
        return substr_count((string) $p['content'] . ' ' . json_encode($blocks, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), '[To be confirmed');
    };
    $noRealPeople = function (array $p): bool {
        $real = 0;
        foreach (json_decode(api_str($p['blocks'] ?? null), true) ?: [] as $b) {
            if (is_array($b) && empty($b['hidden']) && ($b['type'] ?? '') === 'cards' && (($b['data']['style'] ?? '') === 'person')) {
                foreach ((array) ($b['data']['items'] ?? []) as $it) {
                    $t = is_array($it) ? (string) ($it['title'] ?? '') . ' ' . ($it['subtitle'] ?? '') . ' ' . ($it['text'] ?? '') : '';
                    $real += trim((string) ($it['title'] ?? '')) !== '' && !preg_match('/placeholder|to be confirmed|\[\s*tbc|lorem ipsum|sample name/i', $t) ? 1 : 0;
                }
            }
        }
        return $real === 0;
    };
    foreach (cms_public_routes() as $path => $r) {
        if ($path === '/admissions-open' && !$landingIndexable) {
            continue; // campaign landing page: noindex,follow unless the institute opts in
        }
        if (isset($emptyRoutes[$path])) {
            continue;
        }
        $file = APP_ROOT . '/' . $r['file'];
        $dates = array_filter([is_file($file) ? date('Y-m-d H:i:s', (int) filemtime($file)) : null, $pageDates[$path] ?? null,
            $seo['route:' . $path]['updated_at'] ?? null, $latest[$path] ?? null]);
        $add('route', $r['label'], $path, $dates ? max($dates) : null, 'route:' . $path, $r['priority'], $r['changefreq'], $tpl($r['file']));
    }
    foreach ($try("SELECT id, title, slug, template, is_system, content, blocks, updated_at, created_at FROM pages WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW()) ORDER BY sort_order, title") as $p) {
        [$rt, $ref] = cms_page_seo_ref($p);
        if (in_array($p['slug'], ['404', '500', 'home'], true) || ($p['template'] === 'landing' && !$landingIndexable)) {
            continue;
        }
        // Pages served by page.php with no text and no visible blocks are rendered noindex (thin content) — leave them out.
        if ($rt !== 'route' && $p['slug'] !== 'policies' && trim(strip_tags((string) $p['content'])) === ''
            && !array_filter(json_decode(api_str($p['blocks'] ?? null), true) ?: [], fn ($b) => is_array($b) && empty($b['hidden']))) {
            continue;
        }
        if (isset($emptyRoutes[cms_page_url($p)]) || ($rt !== 'route' && ($draftCount($p) > 0 || ($p['slug'] === 'leadership' && $noRealPeople($p))))) {
            continue;
        }
        $add('page', $p['title'], cms_page_url($p), $p['updated_at'] ?: $p['created_at'], $rt === 'route' ? 'route:' . $ref : 'page:' . $p['id'], 0.6, 'monthly',
            $rt === 'route' ? $tpl(basename($ref) . '.php') : $tpl('page.php'));
    }
    foreach ($try("SELECT id, name, slug, updated_at, created_at FROM programs WHERE status = 'active' AND show_on_website = 1 ORDER BY sort_order, name") as $p) {
        $add('program', $p['name'], '/programs/' . $p['slug'], $p['updated_at'] ?: $p['created_at'], 'program:' . $p['id'], 0.8, 'monthly', $tpl('program.php'));
    }
    // Level / department landing pages served by program.php (/programs/undergraduate, /programs/{department})
    try {
        require_once APP_ROOT . '/includes/partials/site_academic.php';
        foreach (sa_landing_pages() as $lp) {
            $dates = array_filter(array_map(fn ($x) => $x['updated_at'] ?? null, $lp['programs']));
            $add('program', $lp['title'], '/programs/' . $lp['slug'], $dates ? max($dates) : null, 'route:/programs/' . $lp['slug'], 0.7, 'monthly', $tpl('program.php'));
        }
    } catch (Throwable $e) {
    }
    foreach ($try("SELECT id, title, slug, updated_at, published_at FROM blog_posts WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW()) ORDER BY published_at DESC LIMIT 5000") as $p) {
        $add('post', $p['title'], '/blog/' . $p['slug'], $p['updated_at'] ?: $p['published_at'], 'post:' . $p['id'], 0.6, 'monthly', $tpl('post.php'));
    }
    // News category pages (/blog?category=slug — indexable, self-canonical) that have published posts.
    foreach ($try("SELECT c.id, c.name, c.slug, MAX(COALESCE(p.updated_at, p.published_at)) AS lastmod FROM blog_categories c
                   JOIN blog_posts p ON p.category_id = c.id AND p.status = 'published' AND (p.published_at IS NULL OR p.published_at <= NOW())
                   WHERE c.status = 'active' GROUP BY c.id, c.name, c.slug ORDER BY c.sort_order, c.name") as $c) {
        $add('blog_category', $c['name'] . ' — News', '/blog?category=' . rawurlencode((string) $c['slug']), $c['lastmod'], 'blog_category:' . $c['id'], 0.5, 'weekly', $tpl('blog.php'));
    }
    foreach ($try("SELECT id, title, slug, updated_at, created_at FROM events WHERE show_on_website = 1 AND status IN ('published','completed') ORDER BY start_datetime DESC LIMIT 5000") as $p) {
        $add('event', $p['title'], '/events/' . $p['slug'], $p['updated_at'] ?: $p['created_at'], 'event:' . $p['id'], 0.5, 'weekly', $tpl('event.php'));
    }
    foreach ($try("SELECT id, title, slug, updated_at, publish_date FROM notices WHERE status = 'published' AND show_on_website = 1 AND (publish_date IS NULL OR publish_date <= NOW()) AND (expiry_date IS NULL OR expiry_date >= NOW()) ORDER BY publish_date DESC LIMIT 5000") as $p) {
        $add('notice', $p['title'], '/notices/' . $p['slug'], $p['updated_at'] ?: $p['publish_date'], 'notice:' . $p['id'], 0.4, 'weekly', $tpl('notice.php'));
    }
    // Album pages keep their SEO on route records (/gallery/{slug}), so a noindex route row removes them here too.
    foreach ($try("SELECT id, title, slug, created_at, updated_at FROM galleries WHERE status = 'published' ORDER BY sort_order, title") as $p) {
        if (isset($emptyRoutes['/gallery/' . $p['slug']])) {
            continue; // fewer than 3 photos: thin album page
        }
        $add('gallery', $p['title'], '/gallery/' . $p['slug'], $p['updated_at'] ?: $p['created_at'], 'route:/gallery/' . $p['slug'], 0.4, 'monthly', $tpl('gallery.php'));
    }
    return $out;
}

/**
 * Listing pages that are thin while empty: path => reason. They render noindex,follow (blog.php, faculty.php,
 * gallery.php) and stay out of the sitemaps (cms_sitemap_urls()) — one rule for both:
 *   /blog without a published post, /faculty without a public profile, /gallery when all published albums together
 *   hold fewer than 3 items, /gallery/{slug} for an album with fewer than 3 items.
 * An unknown count (query error) never marks a page thin. Cached per request.
 */
function cms_thin_listing_paths(): array
{
    static $out = null;
    if ($out !== null) {
        return $out;
    }
    $out = [];
    $count = function (string $sql): int {
        try {
            return (int) db_value($sql);
        } catch (Throwable $e) {
            return -1; // unknown → keep the URL
        }
    };
    if ($count("SELECT COUNT(*) FROM blog_posts WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW())") === 0) {
        $out['/blog'] = 'no published posts';
    }
    if ($count("SELECT COUNT(*) FROM faculty WHERE show_on_website = 1 AND status IN ('active','on_leave')") === 0) {
        $out['/faculty'] = 'no public faculty profiles';
    }
    try {
        $albums = db_all("SELECT g.slug, COUNT(gi.id) n FROM galleries g LEFT JOIN gallery_items gi ON gi.gallery_id = g.id WHERE g.status = 'published' GROUP BY g.id, g.slug");
    } catch (Throwable $e) {
        return $out;
    }
    $total = 0;
    foreach ($albums as $a) {
        $total += (int) $a['n'];
        if ((int) $a['n'] < 3) {
            $out['/gallery/' . $a['slug']] = 'album with fewer than 3 photos';
        }
    }
    if ($total < 3) {
        $out['/gallery'] = 'fewer than 3 photos in all albums';
    }
    return $out;
}

/** The sitemap.xml document for cms_sitemap_urls() (the website's sitemap.php can simply echo this). */
function cms_sitemap_xml(): string
{
    $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach (cms_sitemap_urls() as $u) {
        $x .= '  <url><loc>' . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc>'
            . ($u['lastmod'] ? '<lastmod>' . $u['lastmod'] . '</lastmod>' : '')
            . '<changefreq>' . htmlspecialchars((string) $u['changefreq'], ENT_XML1, 'UTF-8') . '</changefreq>'
            . '<priority>' . number_format((float) $u['priority'], 1, '.', '') . '</priority></url>' . "\n";
    }
    return $x . '</urlset>' . "\n";
}

/** Are /sitemap.xml and /robots.txt served by the website yet (tools/router.php + .htaccess map them to these files)? */
function cms_seo_files_served(): array
{
    return ['sitemap' => is_file(APP_ROOT . '/sitemap.php'), 'robots' => is_file(APP_ROOT . '/robots.php')];
}

/* =====================================================================================================================
 * Home page defaults (mockup content) — used by database/seed/05_cms_core.php and "Reset to default"
 * ===================================================================================================================*/

/** key => [title, subtitle, content, sort_order, is_enabled] */
function cms_default_sections(): array
{
    $img = fn (string $f) => 'assets/images/site/' . $f;
    $session = (function () {
        try {
            return (string) (db_value('SELECT name FROM academic_sessions WHERE is_current = 1 ORDER BY id DESC LIMIT 1') ?: '2026-27');
        } catch (Throwable $e) {
            return '2026-27';
        }
    })();
    $tour = trim((string) setting('campus_tour_video_url', ''));
    $tour = $tour !== '' && cms_valid_url($tour) ? $tour : '';
    $s = [
        'hero' => ['Shape Your Future.', 'Industry-focused programs, expert mentorship and placement assistance, from our campus in Sector 18, Noida.', [
            'layout' => 'slider', 'person_image' => $img('lp-hero-counsellor.webp'), 'theme' => 'royal', 'color1' => '', 'color2' => '', 'color3' => '', 'photo_size' => 100, 'photo_shift' => 0,
            'slides' => cms_default_hero_slides(), 'effect' => 'slide', 'seconds' => 7, 'decor' => 'full', 'photo_shape' => 'arch', 'photo_side' => 'right', 'button_style' => 'pill',
            'show_programs' => true, 'show_fees' => true, 'show_form' => true, 'form_style' => 'color', 'form_title' => '', 'form_subtitle' => '', 'form_button' => '',
            'eyebrow' => 'Shaping Future Leaders', 'highlight' => 'Build Your Legacy.', 'image' => $img('hero-campus-students.jpg'),
            'image_alt' => 'Smiling GIMT students', 'primary_cta' => ['label' => 'Apply for Admission', 'url' => '/apply'],
            'secondary_cta' => ['label' => 'Explore Programs', 'url' => '/programs'], 'badge' => 'Admissions Open for ' . $session,
            'tagline_words' => ['Learn', 'Grow', 'Innovate', 'Succeed'],
            'chips' => [['icon' => 'briefcase-business', 'label' => 'Industry Focused'], ['icon' => 'users', 'label' => 'Expert Faculty'],
                ['icon' => 'map-pin', 'label' => 'Sector 18, Noida'], ['icon' => 'trending-up', 'label' => 'Placement Assistance']],
            'video_url' => $tour, 'video_label' => 'Watch Our Campus Tour', 'use_banners' => true]],
        'stats' => ['GIMT at a Glance', null, ['variant' => 'details', 'anchor' => 'at-a-glance', 'items' => [
            ['value' => '10', 'prefix' => '', 'suffix' => '+', 'label' => 'Programs', 'icon' => 'graduation-cap', 'source' => 'programs'],
            ['value' => '6', 'prefix' => '', 'suffix' => '', 'label' => 'Departments', 'icon' => 'school', 'source' => 'departments'],
            ['value' => '10', 'prefix' => '', 'suffix' => '', 'label' => 'Specialisations', 'icon' => 'layers', 'source' => 'specialisations'],
            ['value' => '1000', 'prefix' => '', 'suffix' => '+', 'label' => 'Students', 'icon' => 'users', 'source' => 'students'],
            ['value' => '50', 'prefix' => '', 'suffix' => '+', 'label' => 'Faculty', 'icon' => 'user-check', 'source' => 'faculty'],
            ['value' => '95', 'prefix' => '', 'suffix' => '%', 'label' => 'Student Satisfaction', 'icon' => 'smile', 'source' => 'satisfaction']]]],
        'features' => ['Why students choose GIMT', null, ['items' => [
            ['icon' => 'award', 'title' => 'Academic Excellence', 'text' => 'Outcome-based curriculum reviewed every year with industry experts.'],
            ['icon' => 'briefcase-business', 'title' => 'Industry-Focused Curriculum', 'text' => 'Live projects, internships and certifications in every program.'],
            ['icon' => 'users', 'title' => 'Experienced Faculty', 'text' => 'PhD faculty and practitioners who mentor every student.'],
            ['icon' => 'building-2', 'title' => 'Modern Infrastructure', 'text' => 'Smart classrooms, advanced labs and a digital library.'],
            ['icon' => 'rocket', 'title' => 'Career Development', 'text' => 'Placement assistance with aptitude training, CV and interview preparation.'],
            ['icon' => 'heart', 'title' => 'Student-Centric Education', 'text' => 'Mentoring, counselling and support from day one.']]]],
        'programs' => ['Explore Our Academic Programs', 'Choose from industry-aligned undergraduate, postgraduate, diploma and certificate programs designed for the careers of tomorrow.', [
            'eyebrow' => 'Programs & Courses', 'anchor' => 'programs', 'categories' => ['all', 'ug', 'pg', 'management', 'technology', 'commerce', 'diploma', 'certificate'],
            'mode' => 'all', 'limit' => 6, 'program_ids' => [], 'view_all' => ['label' => 'View All Programs', 'url' => '/programs']]],
        'why' => ['Why Choose GIMT', 'Everything you need to learn, grow and launch a successful career — in one place.', [
            'eyebrow' => 'Why GIMT', 'image' => '', 'items' => [
                ['icon' => 'lightbulb', 'title' => 'Industry-Relevant Learning', 'text' => 'Curriculum co-designed with recruiters and updated every year.', 'tint' => 'lavender'],
                ['icon' => 'users', 'title' => 'Expert Faculty & Mentorship', 'text' => 'Learn from experienced academics and industry practitioners.', 'tint' => 'sky'],
                ['icon' => 'laptop', 'title' => 'Digital Learning Resources', 'text' => 'Digital library, e-journals and LMS access.', 'tint' => 'aqua'],
                ['icon' => 'target', 'title' => 'Career Preparation', 'text' => 'Aptitude, soft-skills and interview training from the first year.', 'tint' => 'cream'],
                ['icon' => 'microscope', 'title' => 'Practical Exposure', 'text' => 'Labs, live projects, industrial visits and internships.', 'tint' => 'sand'],
                ['icon' => 'shield-check', 'title' => 'Student Support', 'text' => 'Mentors, counsellors and a responsive student helpdesk.', 'tint' => 'lavender'],
                ['icon' => 'cpu', 'title' => 'Innovation & Technology', 'text' => 'Incubation support, hackathons and research projects.', 'tint' => 'sky'],
                ['icon' => 'trophy', 'title' => 'Holistic Development', 'text' => 'Clubs, cultural fests and community service.', 'tint' => 'aqua']]]],
        'academic_excellence' => ['Academic Excellence Rooted in Real-World Learning', 'Industry-oriented UG, PG, diploma and certificate programs in management, technology, commerce and computer applications — in Sector 18, Noida.', [
            'eyebrow' => 'About GIMT',
            'text' => "Global Institute of Management & Technology (GIMT) is committed to high-quality, industry-oriented education with a strong focus on innovation, research and holistic development.\n\nOur programs combine rigorous academics with live projects, internships and mentoring, so every student graduates confident, employable and ready to lead.",
            'bullets' => ['Industry-integrated curriculum', 'Experienced and qualified faculty', 'Placement assistance and career guidance'],
            'cta' => ['label' => 'Discover GIMT', 'url' => '/about'], 'image' => $img('campus-main.jpg'), 'image_alt' => 'The GIMT building',
            'video_url' => $tour, 'video_label' => 'Virtual Campus Tour',
            'cards' => [['icon' => 'eye', 'title' => 'Our Vision', 'text' => 'To be a globally recognised institution for excellence in education and innovation, creating leaders who make a positive impact on society.'],
                ['icon' => 'target', 'title' => 'Our Mission', 'text' => 'To empower students with knowledge, skills and values through industry-relevant education, research and holistic development.']]]],
        'admission_process' => ['The Admission Journey', 'Five simple steps from choosing a program to joining your first class.', [
            'eyebrow' => 'Admissions ' . $session, 'cta' => ['label' => 'Start Your Application', 'url' => '/apply'], 'image' => $img('students-laptop.jpg'),
            'image_alt' => 'Students completing the online application on a laptop', 'steps' => [
                ['icon' => 'search', 'title' => 'Explore Programs', 'text' => 'Compare programs, eligibility and fees to find the right fit.'],
                ['icon' => 'file-text', 'title' => 'Submit Application', 'text' => 'Fill the online application form in about ten minutes.'],
                ['icon' => 'upload', 'title' => 'Upload Documents', 'text' => 'Upload your photo, mark sheets and ID proof securely.'],
                ['icon' => 'badge-check', 'title' => 'Verification & Approval', 'text' => 'Our admissions team verifies documents and confirms eligibility.'],
                ['icon' => 'wallet', 'title' => 'Enrollment & Fee Payment', 'text' => 'Pay the admission fee online and receive your confirmation.']]]],
        'campus_life' => ['Life at GIMT', 'Learning goes far beyond the classroom.', [
            'eyebrow' => 'Explore', 'anchor' => 'campus-life', 'cards' => [
                ['title' => 'Campus Life', 'text' => 'Clubs, fests and a safe, welcoming campus that feels like home.', 'image' => $img('students-atrium.jpg'), 'url' => '/campus', 'link_label' => 'Explore Campus'],
                ['title' => 'Placements', 'text' => 'Placement assistance: career guidance, CV and interview preparation, and help applying to recruiters.', 'image' => $img('placement-student.jpg'), 'url' => '/placement', 'link_label' => 'Placement Assistance'],
                ['title' => 'News & Events', 'text' => 'Seminars, hackathons, convocations and achievements from campus.', 'image' => $img('news-campus.jpg'), 'url' => '/blog', 'link_label' => 'Latest Updates']]]],
        'zones' => ['Six Zones, One National Plan', 'Choose a zone to see its offices on the map.', [
            'eyebrow' => 'Our Zones', 'anchor' => 'zones', 'view_all' => ['label' => 'See the full zone plan', 'url' => '/office-network']]],
        'placements' => ['Placement Assistance', 'Career guidance, CV and interview preparation, and help applying to recruiters — for every student. No job guarantee.', [
            'eyebrow' => 'Careers', 'cta' => ['label' => 'View Placement Details', 'url' => '/placement'],
            'text' => 'The GIMT Training & Placement Cell offers placement assistance — career guidance, aptitude training, CV and interview preparation, and help applying to recruiters for internships and jobs. Placement is not guaranteed.',
            'image' => $img('placement-student.jpg'), 'image_alt' => 'A GIMT student preparing for an interview', 'stats' => [
                ['value' => '', 'prefix' => '', 'suffix' => '%', 'label' => 'Placement rate', 'icon' => 'trending-up', 'source' => 'placement_rate'],
                ['value' => '', 'prefix' => '₹', 'suffix' => ' LPA', 'label' => 'Highest package', 'icon' => 'trophy', 'source' => 'highest_package'],
                ['value' => '', 'prefix' => '₹', 'suffix' => ' LPA', 'label' => 'Average package', 'icon' => 'chart-column', 'source' => 'average_package'],
                ['value' => '', 'prefix' => '', 'suffix' => '+', 'label' => 'Recruiters', 'icon' => 'handshake', 'source' => 'recruiters']],
            'show_top_offers' => true, 'offers_limit' => 6]],
        'recruiters' => ['Our Recruiters', 'Companies that trust GIMT talent.', [
            'eyebrow' => 'Top Recruiters', 'source' => 'companies', 'limit' => 24, 'rows' => '2', 'items' => [], 'cta' => ['label' => 'Partner With Us', 'url' => '/contact?type=placement#message']]],
        'testimonials' => ['Student & Alumni Success Stories', 'Hear from the people who know GIMT best.', [
            'eyebrow' => 'Success Stories', 'types' => ['student', 'alumni'], 'limit' => 8, 'autoplay' => 7000, 'cta' => ['label' => 'Meet Our Alumni', 'url' => '/alumni']]],
        'events_news' => ['Events & News', 'What is happening on campus.', [
            'eyebrow' => 'Stay Updated', 'anchor' => 'news', 'show_events' => true, 'events_limit' => 3, 'show_news' => true, 'news_limit' => 3, 'show_notices' => true, 'notices_limit' => 5,
            'view_all_events' => ['label' => 'All Events', 'url' => '/events'], 'view_all_news' => ['label' => 'All News', 'url' => '/blog']]],
        'faqs' => ['Frequently Asked Questions', 'Quick answers about admissions, fees, scholarships and placement assistance.', [
            'eyebrow' => 'FAQs', 'categories' => [], 'home_only' => true, 'limit' => 8, 'columns' => '2', 'view_all' => ['label' => 'View All FAQs', 'url' => '/faq']]],
        'cta' => ['Ready to Build a Brighter Future?', 'Join GIMT and take the next step towards your academic and professional success. Our counsellors will help you choose the right program.', [
            'eyebrow' => 'Admissions Open ' . $session, 'theme' => 'light', 'primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
            'secondary' => ['label' => 'Download Brochure', 'url' => '/programs#brochure'], 'image' => $img('graduation.jpg'), 'show_enquiry_form' => true]],
    ];
    $out = [];
    $i = 0;
    foreach ($s as $key => [$title, $subtitle, $content]) {
        $out[$key] = ['title' => $title, 'subtitle' => $subtitle, 'content' => $content, 'sort_order' => ++$i, 'is_enabled' => $key === 'features' ? 0 : 1]; // "features" repeats "why": off by default
    }
    return $out;
}
