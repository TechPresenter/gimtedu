<?php
/**
 * Program detail (/programs/{slug}) — hero (course poster shown whole), key facts, overview (eligibility,
 * specialisations, department), highlights, semester-wise curriculum (Tabs island over the subjects table) or course
 * modules, fees (fee_structures of the current session or the program fee), careers, long-form details, department
 * faculty (public fields), questions (the data-driven answers + FAQs, also as FAQPage JSON-LD), sticky apply card,
 * call-back form (EnquiryForm with the program preselected), related programs, JSON-LD Course + BreadcrumbList.
 * Unknown slugs get a helpful 404 page.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/certifications.php';

$slug = strtolower((string) ($_GET['slug'] ?? ''));
$program = null;
if (preg_match('/^[a-z0-9-]{1,190}$/', $slug)) {
    $program = sa_try(fn () => db_row("SELECT p.*, d.name AS department_name, d.code AS department_code, d.description AS department_description, d.image AS department_image
        FROM programs p LEFT JOIN departments d ON d.id = p.department_id
        WHERE p.slug = ? AND p.status = 'active' AND p.show_on_website = 1", [$slug]));
}
$all = sa_programs();

/* ------------------------------------------------------------------ level / department landing pages */
// /programs/undergraduate, /programs/postgraduate and /programs/{department} (≥ 2 programs; see sa_landing_pages()).
// A real program slug always wins (sa_landing_pages() skips colliding slugs).
if (!$program && ($lp = sa_landing_pages()[$slug] ?? null)) {
    $list = $lp['programs'];
    $session = sa_session();
    $sName = $session['name'] ?? '';
    $f = sa_institute_facts();
    $isLevel = $lp['type'] === 'level';
    $label = $lp['label'];
    $h1 = $isLevel ? $label . ' programs in ' . $f['city'] . ($sName ? ' (' . $sName . ')' : '') : $label . ' programs at ' . $f['short'] . ' ' . $f['city'];
    $shorts = array_map(fn ($p) => ($p['short_name'] ?? '') ?: $p['name'], $list);
    $byYears = $list;
    usort($byYears, fn ($a, $b) => (float) $a['duration_years'] <=> (float) $b['duration_years']);
    [$minD, $maxD] = [sa_duration_text($byYears[0]), sa_duration_text($byYears[count($byYears) - 1])];
    $durText = $minD === $maxD ? $minD : ($minD !== '' && $maxD !== '' ? 'between ' . $minD . ' and ' . $maxD : '');
    if (preg_match('/^([\d.]+) (year|month)s?$/', $minD, $ma) && preg_match('/^([\d.]+) (year|month)s?$/', $maxD, $mb) && $ma[2] === $mb[2] && $ma[1] !== $mb[1]) {
        $durText = $ma[1] . ' to ' . $mb[1] . ' ' . $mb[2] . 's'; // "3 to 4 years"
    }
    $eligs = array_values(array_unique(array_filter(array_map(fn ($p) => sa_eligibility_short((string) $p['eligibility']), $list))));
    $yearFees = array_filter(array_map(fn ($p) => stripos((string) $p['fee_label'], 'year') !== false ? (float) $p['fee_per_year'] : 0.0, $list));
    $seats = array_sum(array_map(fn ($p) => (int) $p['intake_capacity'], $list));
    $levelWord = fn ($p) => strtolower(program_level_label((string) $p['level']));
    $mix = array_count_values(array_map($levelWord, $list));
    $mixText = sa_join(array_map(fn ($k, $n) => $n . ' ' . $k, array_keys($mix), $mix));
    $intro = $f['short'] . ' offers ' . count($list) . ' ' . ($isLevel ? strtolower($label) : '') . ' program' . (count($list) === 1 ? '' : 's') . ($isLevel ? '' : ' in ' . $label . ' (' . $mixText . ')')
        . ($sName ? ' for ' . $sName : '') . ' in ' . $f['city'] . ': ' . sa_join($shorts) . '.'
        . ($durText !== '' ? ' They run for ' . $durText . '.' : '')
        . ($eligs ? ' Eligibility: ' . sa_join($eligs, 'or') . ' (see each program).' : '')
        . ($yearFees ? ' Annual tuition ' . (min($yearFees) === max($yearFees) ? 'is ' . money(min($yearFees)) : 'ranges from ' . money(min($yearFees)) . ' to ' . money(max($yearFees))) . '.' : '');
    $intro = (string) preg_replace('/\s+/', ' ', $intro);

    // Quick answers (data only) → visible block + FAQPage
    $what = $isLevel ? strtolower($label) . ' programs' : $label . ' programs';
    $qa = [['q' => 'Which ' . $what . ' does ' . $f['short'] . ' ' . $f['city'] . ' offer?', 'a' => sa_join(array_map('sa_program_label', $list)) . ($sName ? ' — admissions for ' . $sName . '.' : '.')]];
    // programs that share a value are answered together ("3 years: BBA, BCA …; 4 years: B.Tech …")
    $grouped = function (callable $value) use ($list): array {
        $g = [];
        foreach ($list as $p) {
            if (($v = $value($p)) !== '') {
                $g[$v][] = ($p['short_name'] ?? '') ?: $p['name'];
            }
        }
        return $g;
    };
    $durG = $grouped(fn ($p) => sa_duration_text($p));
    $qa[] = ['q' => 'How long are the ' . $what . '?', 'a' => count($durG) === 1
        ? 'All of them run for ' . array_key_first($durG) . '.'
        : implode('; ', array_map(fn ($d, $names) => ucfirst($d) . ': ' . sa_join($names), array_keys($durG), $durG)) . '.'];
    $eligG = $grouped(fn ($p) => rtrim(trim((string) $p['eligibility']), '.'));
    if ($eligG) {
        $qa[] = ['q' => 'What is the eligibility for ' . $what . ' at ' . $f['short'] . '?', 'a' => count($eligG) === 1 && count(reset($eligG)) === count($list)
            ? 'For every program: ' . array_key_first($eligG) . '.'
            : implode(' ', array_map(fn ($el, $names) => sa_join($names) . ': ' . $el . '.', array_keys($eligG), $eligG))];
    }
    $feeRows = array_values(array_filter(array_map(fn ($p) => (float) $p['fee_per_year'] > 0 ? (($p['short_name'] ?? '') ?: $p['name']) . ' ' . sa_program_fee($p) : '', $list)));
    if ($feeRows) {
        $qa[] = ['q' => 'What are the fees for ' . $what . '?', 'a' => 'Tuition' . ($sName ? ' for ' . $sName : '') . ': ' . sa_join($feeRows) . '. The application (registration) fee is ' . sa_application_fee() . '.'];
    }
    if ($seats > 0) {
        $qa[] = ['q' => 'How many seats are available?', 'a' => sa_join(array_values(array_filter(array_map(fn ($p) => (int) $p['intake_capacity'] > 0 ? (($p['short_name'] ?? '') ?: $p['name']) . ' ' . (int) $p['intake_capacity'] : '', $list)))) . ' seats. ' . sa_admission_window() . '.'];
    }
    $qa[] = ['q' => 'How do I apply?', 'a' => sa_how_to_apply()];
    $qa[] = ['q' => 'Are scholarships available?', 'a' => sa_scholarship_statement() . '.'];
    if ($f['address'] !== '') {
        $qa[] = ['q' => 'Where are classes held?', 'a' => 'At ' . $f['name'] . ' (' . $f['short'] . '), ' . $f['address'] . '.'];
    }
    $qa = array_slice($qa, 0, 8);

    $path = 'programs/' . $lp['slug'];
    $image = $isLevel ? 'assets/images/site/students-laptop.jpg' : (trim((string) ($lp['department']['image'] ?? '')) ?: 'assets/images/site/students-lawn.jpg'); // not a course poster: it would be cropped
    $others = array_filter(sa_landing_pages(), fn ($o) => $o['slug'] !== $lp['slug']);
    site_header([
        'title' => site_fit_title($isLevel
            ? [$label . ' Programs in ' . $f['city'] . ($sName ? ' (' . $sName . ')' : '') . ' — ' . implode(', ', array_slice($shorts, 0, 3)), $label . ' Programs in ' . $f['city'] . ($sName ? ' (' . $sName . ')' : ''), $label . ' Programs in ' . $f['city']]
            : [$label . ' Programs in ' . $f['city'] . ' — ' . implode(' & ', array_slice($shorts, 0, 3)), $label . ' Programs in ' . $f['city'], $label . ' Programs'], 60),
        'description' => site_meta_description(count($list) . ' ' . ($isLevel ? strtolower($label) . ' ' : $label . ' ') . 'programs at ' . $f['short'] . ' ' . $f['city'] . ($sName ? ' for ' . $sName : '') . ': ' . implode(', ', $shorts) . '.'
            . ($durText !== '' ? ' ' . ucfirst($durText) . '.' : '') . ($yearFees ? ' Fees from ' . money(min($yearFees)) . '/yr.' : '') . ($eligs ? ' Eligibility: ' . $eligs[0] . '.' : '')),
        'active' => 'programs',
        'seo' => ['route', '/' . $path],
        'canonical' => absolute_url($path),
        'image' => site_image($image),
        'preload' => [site_image($image)],
        'schema' => array_values(array_filter([
            sa_breadcrumb_ld([['Home', ''], ['Programs', 'programs'], [$lp['title'], $path]]),
            seo_ld_course_list($list, $h1),
            seo_ld_faq($qa),
        ])),
    ]);
    page_hero($h1, $isLevel ? implode(' · ', array_slice($shorts, 0, 4)) . (count($shorts) > 4 ? ' and more' : '') : ($lp['department']['name'] ?? $label), ['Programs' => '/programs', str_replace(' Programs', ' programs', $lp['title'])], $image, $intro, array_filter([
        ['icon' => 'graduation-cap', 'label' => count($list) . ' program' . (count($list) === 1 ? '' : 's')],
        $durText !== '' ? ['icon' => 'clock', 'label' => ucfirst($durText)] : null,
        $seats ? ['icon' => 'users', 'label' => $seats . ' seats' . ($sName ? ' for ' . $sName : '')] : null,
    ]), ['image_alt' => $isLevel ? 'Students working together on a laptop' : 'Students studying together outdoors',
        'actions' => button_link('Apply Now', 'apply', 'apply') . button_link('Compare programs', '#compare', 'outline')]);
    $cols = count($list) % 3 === 0 || count($list) > 4 ? 'sm:grid-cols-2 lg:grid-cols-3' : 'sm:grid-cols-2';
    ?>
    <?= section_open(['id' => 'programs-list', 'class' => 'scroll-mt-20']) ?>
      <?= section_heading($isLevel ? 'All ' . strtolower($label) . ' programs' : 'Choose your program', $isLevel ? '' : trim((string) ($lp['department']['description'] ?? '')), '', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">All programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
      <div class="pg-cards grid gap-6 <?= $cols ?>">
        <?php foreach ($list as $p): ?><?= $p['level'] === 'Certificate' && function_exists('cert_card') ? cert_card($p) : sa_program_card($p) ?><?php endforeach; ?>
      </div>
    <?= section_close() ?>

    <?= section_open(['id' => 'compare', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
      <?= section_heading('Compare the programs', 'Duration, eligibility, seats and tuition fee' . ($sName ? ' for ' . $sName : '') . '.') ?>
      <?= sa_compare_table(['' => $list], $lp['title'] . ' compared') ?>
      <p class="mt-4 max-w-4xl text-[14.5px] leading-relaxed text-slate-600">Application (registration) fee <?= e(sa_application_fee()) ?>. <?= e(sa_scholarship_statement()) ?>.</p>
    <?= section_close() ?>

    <?= section_open(['id' => 'faqs', 'class' => 'scroll-mt-20']) ?>
      <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
        <div class="min-w-0 lg:col-span-8" id="quick-answers">
          <h2 class="section-title mb-6">Questions about <?= e($isLevel ? strtolower($label) . ' programs' : $label . ' programs') ?></h2>
          <?= faq_accordion(sa_plain_faqs($qa), ['mode' => 'single', 'defaultOpen' => -1]) ?>
          <?php if ($others): ?>
            <nav class="pg-browse" aria-label="More program groups">
              <p>More program groups</p>
              <ul>
                <?php foreach ($others as $o): ?><li><a href="<?= e(site_url('programs/' . $o['slug'])) ?>"><?= e(str_replace(' Programs', ' programs', $o['title'])) ?></a></li><?php endforeach; ?>
                <?php if (is_file(__DIR__ . '/certifications.php')): ?><li><a href="<?= e(site_url('certifications')) ?>">Certificate courses</a></li><?php endif; ?>
              </ul>
            </nav>
          <?php endif; ?>
        </div>
        <aside class="lg:col-span-4" aria-label="Get counselling">
          <?= sa_counselling_form(['source' => 'program-landing', 'subtitle' => 'Compare ' . ($isLevel ? strtolower($lp['title']) : $label . ' programs') . ' with an admission counsellor.', 'options' => site_program_select_options($list, true)]) ?>
        </aside>
      </div>
    <?= section_close() ?>
    <?php
    site_footer(['cta_title' => 'Find your ' . ($isLevel ? strtolower($label) : $label) . ' program', 'cta_text' => sa_admission_window() . '. Application fee ' . sa_application_fee() . '.',
        'cta_primary' => ['label' => 'Apply Now', 'url' => '/apply'], 'cta_secondary' => ['label' => 'Talk to a counsellor', 'url' => '/contact?type=program#message', 'icon' => 'phone']]);
    exit;
}

/* Short keys people type or print (/programs/mba, /programs/b-tech-cse): program code or slugified short name → 301 to
   the canonical slug URL (same resolution as the campaign landings /admissions-open/{key}). */
if (!$program && $slug !== '') {
    foreach ($all as $p) {
        if ($slug === strtolower((string) ($p['code'] ?? '')) || ($p['short_name'] ?? '') !== '' && $slug === slugify((string) $p['short_name'])) {
            header('Location: ' . site_url('programs/' . $p['slug']), true, 301);
            exit;
        }
    }
}

/* ------------------------------------------------------------------ 404 */
if (!$program) {
    http_response_code(404);
    // closest slug suggestion
    $best = null;
    $bestScore = 0;
    foreach ($all as $p) {
        similar_text($slug, $p['slug'], $pct);
        if ($pct > $bestScore) {
            [$best, $bestScore] = [$p, $pct];
        }
    }
    site_header(['title' => 'Program Not Found', 'description' => 'The program you are looking for could not be found. Explore all programs offered at GIMT, Noida.',
        'active' => 'programs', 'robots' => 'noindex,follow', 'canonical' => absolute_url('programs')]);
    page_hero('Program not found', 'Let’s find the right program for you', ['Programs' => '/programs', 'Not found'], 'assets/images/site/students-laptop.jpg',
        'The program you are looking for may have been renamed or is no longer offered. Browse our current programs or ask a counsellor for guidance.', [],
        ['actions' => button_link('Browse all programs', '/programs', 'explore') . button_link('Talk to a counsellor', '/contact?type=program#message', 'outline')]);
    ?>
    <?= section_open() ?>
      <?php if ($best && $bestScore >= 55): ?>
        <p class="pg-panel mb-10 text-[16px] text-slate-700">Were you looking for <a href="<?= e(site_url('programs/' . $best['slug'])) ?>" class="font-semibold text-brand-900 underline decoration-brand-200 underline-offset-4 hover:text-accent-700"><?= e($best['name']) ?></a>?</p>
      <?php endif; ?>
      <?= section_heading('Popular programs', 'Admissions are open for the ' . (sa_session()['name'] ?? 'current') . ' session.', '', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">All ' . count($all) . ' programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
      <?php if ($all): ?>
        <div class="pg-cards grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
          <?php foreach (array_slice($all, 0, 6) as $p): ?><?= sa_program_card($p) ?><?php endforeach; ?>
        </div>
      <?php else: ?>
        <div class="empty-state rounded-2xl border border-dashed border-slate-200 bg-white"><span class="empty-state-icon"><?= icon('graduation-cap', 'h-6 w-6') ?></span><p class="mt-3 font-semibold text-brand-900">Program details are being updated.</p><a href="<?= e(site_url('contact')) ?>" class="btn btn-secondary btn-sm mt-4">Contact admissions</a></div>
      <?php endif; ?>
    <?= section_close() ?>
    <?php
    site_footer(['cta_title' => 'Not sure which program fits you?', 'cta_text' => 'Our admission counsellors will help you compare programs, eligibility and careers.',
        'cta_primary' => ['label' => 'Talk to a counsellor', 'url' => '/contact?type=program#message'], 'cta_secondary' => ['label' => 'All programs', 'url' => '/programs', 'icon' => 'graduation-cap']]);
    exit;
}

/* ------------------------------------------------------------------ data */
$p = $program;
$id = (int) $p['id'];
$name = $p['name'];
$short = $p['short_name'] ?: $name;
$suffix = program_title_suffix($p);
$session = sa_session();
$curriculum = sa_curriculum($id);
// one credits figure everywhere (page, curriculum table, /programs cards, Course JSON-LD, FAQs): sa_program_credits()
$totalCredits = sa_program_credits($p, (float) array_sum(array_map(fn ($rows) => array_sum(array_column($rows, 'credits')), $curriculum)));
$p['total_credits'] = $totalCredits;
$courses = sa_try(fn () => db_all("SELECT name, description FROM courses WHERE program_id = ? AND status = 'active' ORDER BY name", [$id]), []);
$feeStructures = sa_fee_structures($p);
$faculty = $p['department_id'] ? sa_faculty(['department_id' => (int) $p['department_id'], 'limit' => 8]) : [];
$highlights = sa_lines($p['highlights']);
$careers = sa_lines($p['career_prospects']);
$recruiters = sa_recruiters(12);
$testimonials = sa_testimonials(4, $id);
$fee = sa_program_fee($p);
$years = max(0.5, (float) $p['duration_years']);
$image = site_image($p['image'] ?? null, 'assets/images/site/campus-building.jpg');
$applyPath = 'apply?program=' . rawurlencode($p['slug']);
$applyUrl = site_url($applyPath);
$level = program_level_label($p['level']);
$duration = $p['duration_label'] ?: rtrim(rtrim(number_format($years, 1), '0'), '.') . ' Years';
// certificate courses: modules instead of semesters/credits, their own listing page (/certifications), course wording
$isCert = $p['level'] === 'Certificate' && is_file(__DIR__ . '/certifications.php');
$certGroup = $isCert ? (site_cert_groups()[site_cert_group_key($p)] ?? null) : null;
$moduleCount = array_sum(array_map('count', $curriculum));
// certificate courses whose highlights say they also run online (e.g. BFSI & Soft Skills: "Online & offline classes") show both modes
$mode = $isCert ? (preg_match('/\bonline\b/i', (string) ($p['highlights'] ?? '')) ? 'Online and offline' : 'Classroom, on campus') : 'Full-time, on campus';

// short eligibility for the facts strip
$elig = trim((string) $p['eligibility']);
$eligShort = sa_eligibility_short($elig);
// modules of a certificate course, counted as on the cards and posters (the final project is one of them)
$certMods = $isCert && $curriculum ? array_merge(...array_values($curriculum)) : [];
$certProjects = count(array_filter($certMods, fn ($m) => ($m['type'] ?? '') === 'project'));
$certModText = $certMods ? count($certMods) . ' module' . (count($certMods) === 1 ? '' : 's') . ($certProjects ? ' with final project' : '') : '';

// related programs: same category / department first, then same level
$related = [];
foreach ([
    fn ($r) => $r['category'] === $p['category'],
    fn ($r) => (int) $r['department_id'] === (int) $p['department_id'],
    fn ($r) => $r['level'] === $p['level'],
    fn ($r) => true,
] as $test) {
    foreach ($all as $r) {
        if (count($related) >= 3) {
            break 2;
        }
        if ((int) $r['id'] !== $id && $test($r)) {
            $related[$r['id']] = $r;
        }
    }
}
$related = array_values($related);

// Quick answers (duration, eligibility, fee, seats, specialisations / subjects, how to apply, where) — built only from this
// program's row + the published admission facts; shown near the top and merged with the FAQs below into one FAQPage.
$feeTotal = null;
if ($feeStructures) {
    $feeTotal = sa_fee_summary($feeStructures)['total'] ?: null;
} elseif ((float) $p['fee_per_year'] > 0 && stripos((string) $p['fee_label'], 'year') !== false && $years >= 1) {
    $feeTotal = (float) $p['fee_per_year'] * max(1, (int) ceil($years));
}
$quick = sa_program_quick_answers($p, ['curriculum' => $curriculum, 'courses' => $courses, 'credits' => $totalCredits, 'fee_total' => $feeTotal]);

// FAQs: what the quick answers do not cover (no repeated question), then CMS admission FAQs
$faqs = [];
if ($fee === '' && $isCert) {
    $faqs[] = ['q' => 'What is the fee for ' . $short . '?', 'a' => 'Our counsellors share the current course fee when you enquire — request a call back using the form on this page. The application (registration) fee is ' . sa_application_fee() . '.'];
}
if ($careers && $isCert) {
    $faqs[] = ['q' => 'Where can I use the skills from ' . $short . '?', 'a' => 'The course is useful for ' . sa_join($careers) . '. ' . sa_placement_statement()];
} elseif ($careers) {
    $faqs[] = ['q' => 'What career options are available after ' . $short . '?', 'a' => 'Roles this program prepares you for: ' . sa_join($careers) . '. ' . sa_placement_statement()];
}
if (!$isCert) {
    $faqs[] = ['q' => 'Are scholarships available for ' . $short . '?', 'a' => sa_scholarship_statement() . '. Tuition can be paid semester-wise.'];
}
if ($isCert) {
    $faqs[] = ['q' => 'Will I get a certificate?', 'a' => 'Yes. When you complete the modules and the final assessment you receive a GIMT course completion certificate with a unique certificate number and QR code' . (is_file(__DIR__ . '/verify-certificate.php') ? ' that anyone can check at ' . absolute_url('verify-certificate') : '') . '.'];
}
$hours = trim((string) setting('office_hours', ''));
$faqs[] = ['q' => 'Can I talk to a counsellor about ' . $short . '?', 'a' => 'Yes. Request a free call back using the form on this page or call ' . setting('phone', '+91 9955446477') . ($hours !== '' ? ' (' . $hours . ')' : '') . '.'];
$quickQs = array_map(fn ($x) => mb_strtolower($x['q']), $quick);
foreach (sa_faqs(['admissions'], 3) as $f) {
    if (!in_array(mb_strtolower($f['q']), $quickQs, true)) {
        $faqs[] = $f;
    }
}

// JSON-LD: Course (offers / course instances only from the program row: fee, duration, mode) + FAQPage of the FAQs
// rendered below + BreadcrumbList. The provider is the site-wide organisation (@id), not a copy.
$courseLd = seo_ld_course($p, ['image' => $image]);
$city = trim((string) setting('city', 'Noida')) ?: 'Noida';
$label = $name . ($suffix !== '' ? ' (' . $suffix . ')' : '');
$feeShort = $fee !== '' ? 'Fee ' . money($p['fee_per_year']) . ' ' . trim((string) ($p['fee_label'] ?: '/ Year')) . '. ' : '';

site_header([
    // unique per program and within ~60 characters with the " | GIMT" suffix: the richest wording that fits
    // ("Fees" only when a fee is published — a title must not promise what the page does not show)
    'title' => site_fit_title(array_values(array_filter([
        $fee !== '' ? $label . ' in ' . $city . ' — Fees, Eligibility, Syllabus' : $label . ' in ' . $city . ' — Eligibility & Syllabus',
        $fee !== '' ? $label . ' in ' . $city . ' — Fees & Eligibility' : $label . ' in ' . $city . ' — Eligibility',
        $fee !== '' ? $label . ' in ' . $city . ' — Fees' : null,
        $label . ' in ' . $city,
        $name . ' in ' . $city,
        $label,
        $name,
    ])), 60),
    'description' => site_meta_description($name . ' at GIMT ' . $city . ': ' . $duration . ' ' . strtolower($level) . ($isCert ? ' course' : ' program') . '. '
        . $feeShort . ($eligShort !== '' ? 'Eligibility: ' . $eligShort . '. ' : '') . (string) $p['overview']),
    'active' => 'programs',
    'seo' => ['program', $id],
    'header_cta' => ['label' => setting('header_cta_text', 'Apply Now'), 'url' => '/' . $applyPath], // every Apply button of the page opens the form with this program
    'image' => $image,
    'image_alt' => $name . ' students at GIMT',
    'preload' => [$image],
    'og_type' => 'website',
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld($isCert ? [['Home', ''], ['Certificate Courses', 'certifications'], [$short, null]] : [['Home', ''], ['Programs', 'programs'], [$short, null]]),
        sa_seo_schema_has('Course', 'program', $id, null) ? null : $courseLd,
        sa_seo_schema_has('FAQPage', 'program', $id, null) ? null : seo_ld_faq(array_merge($quick, $faqs)),
    ])),
]);

$facts = array_values(array_filter([
    ['Duration', $duration . (!$isCert && (int) $p['total_semesters'] > 1 ? ', ' . (int) $p['total_semesters'] . ' semesters' : '')],
    $isCert ? ($certModText !== '' ? ['Course', ucfirst($certModText)] : null) : ['Level', $level],
    $isCert ? ['Certificate', 'GIMT, with QR code'] : ['Seats', $p['intake_capacity'] ? (int) $p['intake_capacity'] . ' a year' : 'Limited seats'],
    [$isCert ? 'Course fee' : 'Tuition fee', $fee !== '' ? $fee : 'On request'],
    ['Classes', $mode],
]));
// phones and tablets: the bottom bar holds the Apply button of this program, so the hero does not repeat it
$applyBar = setting('site_mobile_cta', '1') === '1';
// the course poster is a finished 16:9 graphic: shown whole, nothing on top of it (#program-hero in refine-programs.css)
page_hero($label, $isCert ? 'Certificate course' . ($certGroup ? ' · ' . $certGroup['label'] : '') : $level . ' program' . ($p['category'] && !in_array($p['category'], ['Diploma', 'Certificate'], true) ? ' in ' . lcfirst((string) $p['category']) : ''),
    $isCert ? ['Programs' => '/programs', 'Certificate courses' => '/certifications', $short] : ['Programs' => '/programs', $short],
    ($p['image'] ?? '') ?: 'assets/images/site/campus-building.jpg', (string) $p['overview'], [],
    ['id' => 'program-hero', 'image_alt' => $name . ' at GIMT', 'promo' => false] + ($suffix !== '' ? ['highlight' => '(' . $suffix . ')'] : []) + [
        'actions' => button_link('Apply Now', $applyPath, 'apply', $applyBar ? ['class' => 'hidden lg:inline-flex'] : [])
            . '<a href="' . e(sa_brochure_url($p)) . '" target="_blank" rel="noopener" class="btn btn-outline">' . icon('download', 'h-4 w-4') . 'Download brochure<span class="sr-only"> (opens in a new tab)</span></a>']);

// optional long-form details (calendar, timetable, assessment …) — admin rich text, cleaned like every CMS field
$details = trim((string) ($p['details_html'] ?? '')) !== '' ? sanitize_html((string) $p['details_html']) : '';
$nav = array_filter([
    'overview' => 'Overview',
    'curriculum' => $curriculum ? ($isCert ? 'Modules' : 'Curriculum') : null,
    'fees' => 'Fees',
    'careers' => $careers ? ($isCert ? 'Where it helps' : 'Careers') : null,
    'details' => $details !== '' ? 'Details' : null,
    'faculty' => $faculty ? 'Faculty' : null,
    'faqs' => 'Questions',
]);
$address = (string) preg_replace('/\s+-\s+(\d{6})$/', "\u{00A0}-\u{00A0}$1", sa_institute_facts()['address']); // the PIN code stays on the line of the state
$phone = (string) setting('phone', '+91 9955446477');
$wa = sa_whatsapp_url('Hello GIMT, I would like to know more about ' . $short . '.');
?>

<!-- Key facts -->
<div class="pg-facts">
  <div class="container-site">
    <dl style="--cols:<?= count($facts) ?>">
      <?php foreach ($facts as [$dt, $dd]): ?><div><dt><?= e($dt) ?></dt><dd><?= e($dd) ?></dd></div><?php endforeach; ?>
    </dl>
  </div>
</div>

<?= section_open(['id' => 'program', 'class' => 'pg-program']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="pg-main min-w-0 lg:col-span-8">
      <nav aria-label="On this page" class="pill-row scrollbar-none">
        <?php foreach ($nav as $anchor => $text): ?><a href="#<?= e($anchor) ?>" class="chip"><?= e($text) ?></a><?php endforeach; ?>
      </nav>

      <!-- Overview -->
      <section id="overview" aria-labelledby="overview-title">
        <h2 id="overview-title">About the <?= e($short) ?> <?= $isCert ? 'course' : 'program' ?></h2>
        <?php if (!$isCert): ?><p class="pg-lead">Classroom learning with projects and case studies<?= $totalCredits ? ', ' . e(sa_num($totalCredits)) . ' credits in all' : '' ?>.</p><?php endif; ?>
        <dl class="facts mt-6">
          <?php if ($elig !== ''): ?><div id="eligibility"><dt>Eligibility</dt><dd><?= e($elig) ?></dd></div><?php endif; ?>
          <?php if ($courses): ?><div id="specializations"><dt>Specialisations</dt><dd><?= e(implode(', ', array_map(fn ($c) => preg_replace('/^.*?\s[-–]\s/', '', (string) $c['name']), $courses))) ?></dd></div><?php endif; ?>
          <?php if (trim((string) ($p['department_name'] ?? '')) !== ''): ?><div><dt>Department</dt><dd><?= e($p['department_name']) ?><?php if (!$isCert && trim((string) ($p['department_description'] ?? '')) !== ''): ?><span class="pg-fact-text"><?= e($p['department_description']) ?></span><?php endif; ?></dd></div><?php endif; ?>
          <?php if ($address !== ''): ?><div><dt>Address</dt><dd><?= e($address) ?></dd></div><?php endif; ?>
        </dl>
        <?php if ($highlights): ?>
          <div id="highlights">
            <h3><?= $isCert ? 'What the course includes' : 'What the program includes' ?></h3>
            <?= check_list($highlights, 'pg-checks') ?>
          </div>
        <?php endif; ?>
      </section>

      <?php if ($curriculum): ?>
      <!-- Curriculum (certificate courses: a numbered module list, no semesters / credits) -->
      <section id="curriculum" aria-labelledby="curriculum-title">
        <div class="pg-head">
          <div>
            <h2 id="curriculum-title"><?= $isCert ? 'Course modules' : 'Curriculum and subjects' ?></h2>
            <p class="pg-lead"><?= $isCert ? e(ucfirst($certModText) . ', ' . $duration) : count($curriculum) . ' semester' . (count($curriculum) === 1 ? '' : 's') . ', ' . $moduleCount . ' subjects, ' . e(sa_num($totalCredits)) . ' credits' ?></p>
          </div>
          <a href="<?= e(sa_brochure_url($p)) ?>" target="_blank" rel="noopener" class="link-arrow"><?= icon('printer', 'h-4 w-4') ?>Printable syllabus<span class="sr-only"> (opens in a new tab)</span></a>
        </div>
        <?php if ($isCert): ?>
          <ol class="numlist is-two">
            <?php foreach ($certMods as $s):
                // module topics (subjects.description, "a; b; c"): up to 4 in one line, a longer list behind "N topics"
                $topics = array_values(array_filter(array_map('trim', preg_split('/;\s*/', rtrim(trim((string) ($s['description'] ?? '')), '.')) ?: [])));
                $topicText = implode(' · ', array_map('ucfirst', $topics)); ?>
              <li>
                <h3><?= e($s['name']) ?></h3>
                <?php if ($s['type'] === 'project'): ?><p>Final project or assessment</p><?php endif; ?>
                <?php if ($topics && count($topics) <= 4): ?><p><?= e($topicText) ?></p>
                <?php elseif ($topics): ?>
                  <details class="module-more">
                    <summary><span class="module-more-open"><?= count($topics) ?> topics</span><span class="module-more-close">Hide topics</span><?= icon('chevron-down', 'h-4 w-4') ?></summary>
                    <p><?= e($topicText) ?></p>
                  </details>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ol>
        <?php else:
            $panels = [];
            $tabs = [];
            foreach ($curriculum as $sem => $subjects) {
                $rows = '';
                foreach ($subjects as $s) {
                    $type = sa_subject_type($s);
                    $rows .= '<tr><th scope="row">' . e($s['name']) . '<span class="pg-narrow">' . e($s['code'] . ' · ' . $type) . '</span></th><td class="pg-wide whitespace-nowrap">' . e($s['code']) . '</td><td class="pg-wide">' . e($type) . '</td><td class="num text-right">' . e(sa_num((float) $s['credits'])) . '</td></tr>';
                }
                $panels[] = '<div class="table-wrap"><table class="dir-table pg-compare"><caption class="sr-only">Semester ' . (int) $sem . ' subjects</caption><thead><tr><th scope="col">Subject</th><th scope="col" class="pg-wide">Code</th><th scope="col" class="pg-wide">Type</th><th scope="col" class="text-right">Credits</th></tr></thead><tbody>' . $rows
                    . '</tbody><tfoot><tr><th scope="row">' . count($subjects) . ' subjects</th><td class="pg-wide"></td><td class="pg-wide"></td><td class="num text-right">' . e(sa_num((float) array_sum(array_column($subjects, 'credits')))) . '</td></tr></tfoot></table></div>';
                $tabs[] = ['key' => 'sem-' . (int) $sem, 'label' => (count($curriculum) > 4 ? 'Sem ' : 'Semester ') . (int) $sem];
            }
            echo count($panels) > 1 ? content_tabs($tabs, $panels, ['variant' => 'pills']) : $panels[0];
        endif; ?>
      </section>
      <?php endif; ?>

      <!-- Fees -->
      <section id="fees" aria-labelledby="fees-title">
        <h2 id="fees-title">Fees<?= $session ? ' ' . e($session['name']) : '' ?></h2>
        <?php if ($feeStructures): $fsum = sa_fee_summary($feeStructures); $maxInst = max(array_column($fsum['rows'], 'installments')); ?>
          <div class="table-wrap mt-5">
            <table class="dir-table pg-compare">
              <caption class="sr-only">Fee structure for <?= e($name) ?>, <?= e($session['name'] ?? '') ?></caption>
              <thead><tr><th scope="col">Term</th><th scope="col" class="pg-wide">Includes</th><th scope="col" class="text-right">Fee</th></tr></thead>
              <tbody>
                <?php foreach ($fsum['rows'] as $r): $items = implode(' · ', array_map(fn ($it) => $it['name'] . ' ' . money($it['amount']) . ($it['is_optional'] ? ' (optional)' : ''), $r['items'])); ?>
                  <tr>
                    <th scope="row"><?= e($r['label']) ?><?= $r['year'] !== '' && !str_starts_with($r['label'], 'Year') ? ', ' . e(lcfirst($r['year'])) : '' ?><span class="pg-narrow"><?= e($items) ?></span></th>
                    <td class="pg-wide"><?= e($items ?: '–') ?></td>
                    <td class="num whitespace-nowrap text-right"><?= e(money($r['total'])) ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot><tr><th scope="row">Total fee at <?= e($session['name'] ?? 'current') ?> rates</th><td class="pg-wide"></td><td class="num whitespace-nowrap text-right"><?= e(money($fsum['total'])) ?></td></tr></tfoot>
            </table>
          </div>
          <?php if (abs($fsum['first_year'] - $fsum['total']) >= 0.01): ?><p class="pg-note">First-year fee: <?= e(money($fsum['first_year'])) ?>.</p><?php endif; ?>
          <?php if ($maxInst > 1): ?><p class="pg-note">You can pay in up to <?= (int) $maxInst ?> instalments per term.</p><?php endif; ?>
        <?php elseif ((float) $p['fee_per_year'] > 0): $yearsN = max(1, (int) ceil($years)); $perCourse = stripos((string) $p['fee_label'], 'course') !== false || $years < 1; ?>
          <div class="table-wrap mt-5">
            <table class="dir-table pg-compare">
              <caption class="sr-only"><?= $isCert ? 'Course' : 'Tuition' ?> fee for <?= e($name) ?></caption>
              <thead><tr><th scope="col"><?= $perCourse ? 'Course' : 'Year' ?></th><?php if (!$perCourse): ?><th scope="col">Semesters</th><?php endif; ?><th scope="col" class="text-right"><?= $isCert ? 'Course fee' : 'Tuition fee' ?></th></tr></thead>
              <tbody>
                <?php if ($perCourse): ?>
                  <tr><th scope="row">Complete <?= $isCert ? 'course' : 'program' ?>, <?= e($duration) ?></th><td class="num whitespace-nowrap text-right"><?= e(money($p['fee_per_year'])) ?></td></tr>
                <?php else: for ($y = 1; $y <= $yearsN; $y++): $sems = array_filter([$y * 2 - 1, $y * 2], fn ($n) => $n <= (int) $p['total_semesters']); ?>
                  <tr><th scope="row">Year <?= $y ?></th><td class="whitespace-nowrap"><?= e(implode(' and ', $sems) ?: '–') ?></td><td class="num whitespace-nowrap text-right"><?= e(money($p['fee_per_year'])) ?></td></tr>
                <?php endfor; endif; ?>
              </tbody>
              <?php if (!$perCourse && $yearsN > 1): ?><tfoot><tr><th scope="row" colspan="2">Total tuition</th><td class="num whitespace-nowrap text-right"><?= e(money($p['fee_per_year'] * $yearsN)) ?></td></tr></tfoot><?php endif; ?>
            </table>
          </div>
        <?php else: ?>
          <p class="pg-lead">Our counsellors share the current fee when you <a href="#enquire" class="font-semibold text-brand-900 underline decoration-brand-200 underline-offset-4 hover:text-accent-700">request a call back</a>.</p>
        <?php endif; ?>
        <?= check_list(array_merge($isCert ? ['GIMT course completion certificate included'] : [sa_scholarship_statement(), 'Semester-wise payment and education-loan assistance'],
            ['Application (registration) fee ' . sa_application_fee(), 'Pay online by UPI, card or net banking']), 'pg-checks is-one') ?>
      </section>

      <?php if ($careers): ?>
        <!-- Careers -->
        <section id="careers" aria-labelledby="careers-title">
          <h2 id="careers-title"><?= $isCert ? 'Where these skills help' : 'Career opportunities' ?></h2>
          <p class="pg-lead"><?= $isCert ? 'Roles and goals this course prepares you for.' : 'Roles this program prepares you for.' ?></p>
          <ul class="pg-roles"><?php foreach ($careers as $c): ?><li><?= e($c) ?></li><?php endforeach; ?></ul>
          <?php if (is_file(__DIR__ . '/placement.php')): ?><p class="pg-note">GIMT gives placement assistance, not a job guarantee. <a href="<?= e(site_url('placement')) ?>" class="link-arrow">How it works<?= icon('arrow-right', 'h-4 w-4') ?></a></p><?php endif; ?>
          <?php if ($recruiters): ?>
            <h3>Recruiters</h3>
            <ul class="mt-4 flex flex-wrap gap-2">
              <?php foreach ($recruiters as $r): ?><li class="flex h-14 items-center justify-center rounded-xl border border-slate-200 bg-white px-4 py-2"><?php if (!empty($r['logo'])): ?><img src="<?= e($r['logo']) ?>" alt="<?= e($r['name']) ?>" title="<?= e($r['name']) ?>"<?= seo_ld_img_dims($r['logo']) ?> class="h-7 w-auto max-w-[8.5rem] object-contain" loading="lazy" decoding="async"><?php else: ?><span class="font-display text-sm font-extrabold tracking-tight text-slate-700"><?= e($r['name']) ?></span><?php endif; ?></li><?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($details !== ''): ?>
        <!-- Complete details (Academics › Programs › "Complete program details", rich text) -->
        <section id="details" aria-labelledby="details-title">
          <h2 id="details-title">Complete <?= $isCert ? 'course' : 'program' ?> details</h2>
          <?php
          // one closed panel per <h3> heading of the rich text; text before the first heading stays on top
          $intro = $details;
          $parts = [];
          if (preg_match_all('~<h3[^>]*>(.*?)</h3>(.*?)(?=<h3[\s>]|\z)~s', $details, $dm, PREG_SET_ORDER)) {
              $intro = trim(substr($details, 0, (int) strpos($details, $dm[0][0])));
              foreach ($dm as $m) {
                  $parts[] = [trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8')), trim($m[2])];
              }
          }
          ?>
          <?php if ($intro !== ''): ?><div class="prose-site program-details mt-5"><?= $intro ?></div><?php endif; ?>
          <?php if ($parts): ?>
            <div class="mt-5 space-y-3">
              <?php foreach ($parts as [$ptitle, $pbody]): ?>
                <details class="acc-item">
                  <summary><?= e($ptitle) ?></summary>
                  <div class="prose-site program-details px-5 pb-5"><?= $pbody ?></div>
                </details>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </section>
      <?php endif; ?>

      <?php if ($faculty): ?>
        <!-- Faculty -->
        <section id="faculty" aria-labelledby="faculty-title">
          <div class="pg-head">
            <div><h2 id="faculty-title">Faculty</h2><p class="pg-lead"><?= e($p['department_name'] ?? '') ?></p></div>
            <a href="<?= e(site_url('faculty?department=' . strtolower((string) $p['department_code'])) . '#directory') ?>" class="link-arrow">All department faculty<?= icon('arrow-right', 'h-4 w-4') ?></a>
          </div>
          <ul class="grid gap-x-8 gap-y-5 sm:grid-cols-2">
            <?php foreach ($faculty as $f): $fn = sa_person_name($f); ?>
              <li class="flex items-center gap-4">
                <?= sa_avatar($f['photo'], $fn, (int) $f['id'], 'h-16 w-16 text-lg') ?>
                <div class="min-w-0">
                  <p class="text-[16px] font-semibold leading-snug text-brand-900"><?= e($fn) ?></p>
                  <p class="text-[14.5px] text-slate-600"><?= e($f['designation']) ?><?= $f['qualification'] ? ', ' . e(str_limit($f['qualification'], 60)) : '' ?></p>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>

      <!-- Questions (the same items as the FAQPage JSON-LD) -->
      <section id="faqs" aria-labelledby="faqs-title">
        <span id="quick-answers" class="pg-anchor"></span>
        <h2 id="faqs-title" class="mb-6">Questions about <?= e($short) ?></h2>
        <?= faq_accordion(sa_plain_faqs(array_merge($quick, $faqs)), ['mode' => 'single', 'defaultOpen' => -1]) ?>
      </section>
    </div>

    <!-- Apply card: follows the page on wide screens (phones have the hero buttons and the bottom bar). Its button is indigo:
         the orange Apply button of the header or the hero is always in the same view -->
    <aside class="hidden lg:col-span-4 lg:block" aria-label="Apply for <?= e($short) ?>">
      <div class="pg-apply lg:sticky lg:top-24">
        <p class="pg-apply-title"><?= e($short) ?></p>
        <?php if ($fee !== ''): ?><p class="pg-apply-fee"><?= e(money($p['fee_per_year'])) ?> <span><?= e(trim((string) ($p['fee_label'] ?: '/ Year'))) ?></span></p><?php endif; ?>
        <p class="pg-apply-text"><?= e(sa_admission_window()) ?>.</p>
        <div class="mt-5 grid gap-3">
          <?= button_link('Apply Now', $applyPath, 'explore', ['class' => 'w-full']) ?>
          <?= button_link('Request a call back', '#enquire', 'outline', ['class' => 'w-full', 'icon' => '']) ?>
        </div>
        <?php if ($wa): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="pg-apply-link"><?= icon('whatsapp-brand', 'h-5 w-5') ?>Chat on WhatsApp<span class="sr-only"> about <?= e($short) ?> (opens in a new tab)</span></a><?php endif; ?>
      </div>
    </aside>
  </div>
<?= section_close() ?>

<?php if ($testimonials): ?>
<?= section_open(['bg' => 'surface', 'label' => 'Student stories']) ?>
  <?= section_heading('What our ' . $short . ' students say') ?>
  <?= testimonial_slider($testimonials, ['ariaLabel' => $short . ' student stories', 'perView' => ['base' => 1.1, 'sm' => 2, 'lg' => 3, 'xl' => 3]]) ?>
<?= section_close() ?>
<?php endif; ?>

<!-- Call-back form -->
<?= section_open(['bg' => 'light', 'label' => 'Request a call back']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Talk to a counsellor about <?= e($short) ?></h2>
      <p class="section-lead">Ask about eligibility, fees<?= $isCert ? ' or the next start date' : ', scholarships or your application' ?>. The call is free.</p>
      <ul class="linklist mt-6">
        <li><a href="tel:<?= e(preg_replace('/\s+/', '', $phone)) ?>"><?= icon('phone', 'pg-link-icon') ?><span><span class="linklist-title"><?= e($phone) ?></span><?php if ($hours !== ''): ?><span class="linklist-text"><?= e($hours) ?></span><?php endif; ?></span></a></li>
        <?php if ($wa): ?><li><a href="<?= e($wa) ?>" target="_blank" rel="noopener"><?= icon('whatsapp-brand', 'pg-link-icon is-wa') ?><span class="linklist-title">Chat on WhatsApp</span><span class="sr-only">(opens in a new tab)</span></a></li><?php endif; ?>
      </ul>
    </div>
    <div class="lg:col-span-7"><?= sa_counselling_form(['program_id' => $id, 'source' => 'program-page', 'title' => 'Request a call back', 'title_tag' => 'h3', 'wide' => true]) ?></div>
  </div>
<?= section_close() ?>

<?php if ($related): ?>
<?= section_open(['id' => 'related']) ?>
  <?= $isCert
      ? section_heading('Related courses', '', '', 'left', '<a href="' . e(site_url('certifications')) . '" class="link-arrow">All certificate courses' . icon('arrow-right', 'h-4 w-4') . '</a>')
      : section_heading('Related programs', '', '', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">All programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="pg-cards grid gap-6 sm:grid-cols-2 lg:grid-cols-3"><?php foreach ($related as $r): ?><?= $r['level'] === 'Certificate' ? cert_card($r) : sa_program_card($r) ?><?php endforeach; ?></div>
<?= section_close() ?>
<?php endif; ?>

<?php site_footer([
    'cta_title' => $isCert ? 'Start the ' . $short . ' course' : 'Study ' . $short . ' at GIMT',
    'cta_text' => $isCert ? 'Learn practical skills in ' . strtolower($duration) . ' and earn a GIMT course completion certificate.' : 'Admissions ' . ($session['name'] ?? '') . ': ' . lcfirst(sa_admission_window()) . '. Application fee ' . sa_application_fee() . '.',
    'cta_primary' => ['label' => 'Apply for ' . $short, 'url' => $applyPath],
    'cta_secondary' => ['label' => 'Download brochure', 'url' => sa_brochure_path($p), 'icon' => 'download'],
    'mobile_cta' => $applyBar ? ['apply' => ['label' => 'Apply Now', 'url' => $applyPath]] : false,
] + ($isCert ? ['cta_image' => 'assets/images/site/facility-classroom.jpg'] : []));
