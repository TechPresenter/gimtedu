<?php
/**
 * Campaign landing pages for ad traffic (Design v3 + the Online Manipal ad-landing structure):
 *   /admissions-open           general landing (all programs, each linking to its own landing page)
 *   /admissions-open/{key}     program landing — {key} = program slug | lower(code) | slugify(short_name)
 *                              (e.g. /admissions-open/mba, /admissions-open/master-of-business-administration,
 *                              /admissions-open/btcse, /admissions-open/b-tech-cse); unknown keys → friendly 404.
 * One data-driven template: every fact comes from the DB (programs, departments, courses, subjects, fee_structures,
 * scholarships, admissions, placement_offers, companies, testimonials / alumni_success_stories / alumni, faqs) or
 * settings (admissions_deadline, landing_*, approvals_list / affiliation, phone, whatsapp_number) — nothing invented;
 * sections without data are hidden. Lead forms POST to /api/public/enquiry with source=landing_{code} + UTM/gclid.
 * SEO: unique title/description, canonical to itself, robots noindex,follow unless setting landing_indexable = 1,
 * Course + FAQPage JSON-LD. Not linked from the site navigation (ads only).
 * Page styles: assets/css/src/refine-admissions.css (.lpx-*).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php'; // verified admission facts (owner decisions 2026-11-17)
require_once __DIR__ . '/includes/partials/site_forms.php'; // sf_key_dates()

$programs = site_programs();
$key = strtolower(trim((string) ($_GET['program'] ?? ''), " /\t\n"));
$program = null;
if ($key !== '') {
    foreach ($programs as $p) {
        if ($key === strtolower((string) $p['slug']) || $key === strtolower((string) $p['code']) || $key === slugify((string) $p['short_name'])) {
            $program = $p;
            break;
        }
    }
}
$phone = (string) setting('phone', '+91 9955446477');
$robots = setting('landing_indexable', '0') === '1' ? 'index,follow' : 'noindex,follow';
$landingUrl = fn (?array $p = null) => site_url('admissions-open' . ($p ? '/' . $p['slug'] : ''));
$session = null;
try {
    $session = db_row('SELECT id, name, start_date FROM academic_sessions WHERE admissions_open = 1 ORDER BY is_current DESC, start_date DESC LIMIT 1')
        ?: db_row('SELECT id, name, start_date FROM academic_sessions WHERE is_current = 1 LIMIT 1');
} catch (Throwable $e) {
}
$sessionName = (string) ($session['name'] ?? '2026-27');

/* ------------------------------------------------------------------ unknown program key → friendly not-found */
if ($key !== '' && !$program) {
    http_response_code(404);
    site_header(['title' => 'Program not found', 'robots' => 'noindex,follow', 'header' => 'minimal', 'header_cta' => ['label' => 'Apply Now', 'url' => '/apply'], 'announce' => false, 'loader' => false]);
    ?>
    <section class="lp-hero">
      <div class="container-site py-14 sm:py-20">
        <p class="hero-eyebrow">Admissions <?= e($sessionName) ?></p>
        <h1 class="lp-hero-title max-w-3xl">We could not find that program page</h1>
        <p class="lpx-lead">The link may be old. Choose your program below to see its eligibility, fees and scholarships.</p>
        <div class="mt-7 flex flex-wrap gap-3"><?= button_link('All admission details', $landingUrl(), 'outline-light') ?></div>
      </div>
    </section>
    <?= section_open() ?>
      <?= section_heading('All programs') ?>
      <ul class="linklist lpx-related">
        <?php foreach ($programs as $p): ?>
          <li><a href="<?= e($landingUrl($p)) ?>"><span class="linklist-title min-w-0 flex-1"><?= e($p['name']) ?></span><span class="linklist-meta"><?= e((string) $p['duration_label']) ?></span></a></li>
        <?php endforeach; ?>
      </ul>
    <?= section_close() ?>
    <?php
    site_footer(['footer' => 'minimal', 'cta' => false, 'enquiry_tab' => false, 'mobile_cta' => ['call' => $phone, 'apply' => ['label' => 'Apply Now', 'url' => '/apply']]]);
    return;
}

/* ------------------------------------------------------------------ facts (DB / settings only) */
$deadline = site_admissions_deadline();
$maxSch = site_max_scholarship();
$approvals = site_approvals();
$waText = 'Hello GIMT, I would like to know more about admission' . ($program ? ' to ' . $program['name'] : 's') . ' (' . $sessionName . ').';
$source = 'landing_' . ($program ? strtolower(preg_replace('/[^a-z0-9]+/i', '_', (string) $program['code'])) : 'admissions_open');
$scholarships = [];
try {
    $scholarships = db_all("SELECT name, type, value, category, criteria, max_amount FROM scholarships WHERE status = 'active' AND category IN ('merit','sports','scholarship','waiver')
                            ORDER BY (type = 'percentage') DESC, value DESC LIMIT 4");
} catch (Throwable $e) {
}
$schLabel = fn (array $s) => $s['type'] === 'percentage' ? rtrim(rtrim(number_format((float) $s['value'], 2), '0'), '.') . '% of tuition' : money($s['value']) . ' per year';
// seats filled (real): confirmed / converted admissions this session vs intake
$seats = null;
if ($program) {
    if (setting('landing_show_seats', '0') === '1' && $session && (int) $program['intake_capacity'] > 0) {
        try {
            $filled = (int) db_value("SELECT COUNT(*) FROM admissions WHERE academic_session_id = ? AND program_id = ? AND (stage = 'confirmed' OR student_id IS NOT NULL)", [(int) $session['id'], (int) $program['id']]);
            $seats = (int) max(0, min(100, round($filled * 100 / (int) $program['intake_capacity'])));
        } catch (Throwable $e) {
            $seats = null;
        }
    }
} else {
    $seats = site_seats_filled();
}
// placements (real offers from placement records)
$placeWhere = $program ? ' AND s.program_id = ' . (int) $program['id'] : '';
$placement = null;
$recruiters = [];
$roles = [];
try {
    $placement = db_row("SELECT COUNT(*) offers, COUNT(DISTINCT o.company_id) companies, MAX(o.package_lpa) highest, AVG(o.package_lpa) average
                         FROM placement_offers o JOIN students s ON s.id = o.student_id WHERE o.status <> 'declined'" . $placeWhere);
    if ($placement && (int) $placement['offers'] > 0) {
        // real logos first (companies.logo), wordmark fallback when NULL
        $recruiters = db_all("SELECT c.name, c.industry, c.logo, COUNT(*) n FROM placement_offers o JOIN students s ON s.id = o.student_id JOIN companies c ON c.id = o.company_id
                              WHERE o.status <> 'declined'" . $placeWhere . ' GROUP BY c.id, c.name, c.industry, c.logo ORDER BY (c.logo IS NULL OR c.logo = \'\'), n DESC, c.name LIMIT 14');
        $roles = db_column("SELECT o.job_role FROM placement_offers o JOIN students s ON s.id = o.student_id WHERE o.status <> 'declined'" . $placeWhere . ' GROUP BY o.job_role ORDER BY COUNT(*) DESC LIMIT 8');
    } else {
        $placement = null;
    }
} catch (Throwable $e) {
    $placement = null;
}
// stories: testimonials → published success stories → alumni profiles marked for the website (program first, then general)
$stories = [];
$storyRows = function (?int $pid) {
    $out = [];
    try {
        foreach (db_all("SELECT t.name, t.designation, t.company, t.photo, t.content, p.short_name FROM testimonials t LEFT JOIN programs p ON p.id = t.program_id
                         WHERE t.status = 'active'" . ($pid ? ' AND t.program_id = ' . $pid : '') . ' ORDER BY t.sort_order, t.id DESC LIMIT 8') as $t) {
            $out[] = ['name' => $t['name'], 'quote' => $t['content'], 'photo' => $t['photo'] ? site_image($t['photo']) : null, 'meta' => implode(' • ', array_filter([$t['short_name'], $t['company']]))];
        }
        if (!$out) {
            foreach (db_all("SELECT a.name, a.batch_year, a.photo, a.company, s.excerpt, s.story, s.image, p.short_name FROM alumni_success_stories s JOIN alumni a ON a.id = s.alumni_id
                             LEFT JOIN programs p ON p.id = a.program_id WHERE s.status = 'published' AND s.show_on_website = 1" . ($pid ? ' AND a.program_id = ' . $pid : '') . ' ORDER BY s.is_featured DESC, s.sort_order LIMIT 8') as $t) {
                $out[] = ['name' => $t['name'], 'quote' => $t['excerpt'] ?: str_limit(strip_tags((string) $t['story']), 260), 'photo' => ($t['image'] ?: $t['photo']) ? site_image($t['image'] ?: $t['photo']) : null, 'meta' => implode(' • ', array_filter([$t['short_name'], $t['batch_year'] ? 'Batch of ' . $t['batch_year'] : null]))];
            }
        }
        if (!$out) {
            foreach (db_all("SELECT a.name, a.batch_year, a.photo, a.company, a.designation, a.bio, p.short_name FROM alumni a LEFT JOIN programs p ON p.id = a.program_id
                             WHERE a.status = 'active' AND a.show_on_website = 1 AND a.bio IS NOT NULL AND a.bio <> ''" . ($pid ? ' AND a.program_id = ' . $pid : '') . ' ORDER BY a.batch_year DESC LIMIT 8') as $t) {
                $out[] = ['name' => $t['name'], 'quote' => str_limit((string) $t['bio'], 240), 'quoteMarks' => false, 'photo' => $t['photo'] ? site_image($t['photo']) : null,
                    'meta' => implode(' • ', array_filter([$t['short_name'], $t['batch_year'] ? 'Batch of ' . $t['batch_year'] : null, $t['designation'] && $t['company'] ? $t['designation'] . ', ' . $t['company'] : null]))];
            }
        }
    } catch (Throwable $e) {
    }
    return $out;
};
$stories = $storyRows($program ? (int) $program['id'] : null) ?: ($program ? $storyRows(null) : []);
// program-only facts
$courses = $program ? (site_program_courses()[(int) $program['id']] ?? []) : [];
$curriculum = [];
$feeRows = [];
if ($program) {
    try {
        foreach (db_all("SELECT semester_no, name, code, type, is_elective, credits FROM subjects WHERE program_id = ? AND status = 'active' ORDER BY semester_no, is_elective, code, name", [(int) $program['id']]) as $sub) {
            $curriculum[(int) $sub['semester_no']][] = $sub;
        }
        if ($session) {
            $feeRows = db_all("SELECT name, semester_no, year_no, total_amount, installments_allowed FROM fee_structures WHERE program_id = ? AND academic_session_id = ? AND status = 'active' ORDER BY semester_no, year_no, id", [(int) $program['id'], (int) $session['id']]);
        }
    } catch (Throwable $e) {
    }
}
$faqs = [];
try {
    $faqs = db_all("SELECT question, answer, category FROM faqs WHERE status = 'active' AND category IN ('admissions','fees') ORDER BY show_on_home DESC, sort_order, id LIMIT 6");
} catch (Throwable $e) {
}

/* ------------------------------------------------------------------ copy */
$name = institute_name();
if ($program) {
    // unique per program, ~60 characters with the " | GIMT" suffix (no repeated "Certificate in MS Office (MS Office)")
    $isCertLp = $program['level'] === 'Certificate';
    $lpSuffix = program_title_suffix($program);
    $lpShort = trim((string) $program['short_name']);
    $title = site_fit_title(array_filter([
        $program['name'] . ($lpSuffix !== '' ? ' (' . $lpSuffix . ')' : '') . ' Admissions ' . $sessionName,
        $program['name'] . ' Admissions ' . $sessionName,
        $lpShort !== '' && $lpShort !== $program['name'] ? $lpShort . ($isCertLp ? ' Course' : '') . ' Admissions ' . $sessionName : null,
        $program['name'] . ' Admissions',
        $program['name'],
    ]), 60);
    $feeUnit = stripos((string) $program['fee_label'], 'course') !== false ? ' per course' : (stripos((string) $program['fee_label'], 'year') !== false ? ' per year' : '');
    $desc = site_meta_description('Apply for ' . $program['name'] . ' at ' . setting('institute_short_name', 'GIMT') . ' ' . setting('city', 'Noida') . ' — ' . $program['duration_label'] . ' ' . strtolower(program_level_label($program['level'])) . ($isCertLp ? ' course' : ' program')
        . ((float) $program['fee_per_year'] > 0 ? ', fee ' . money($program['fee_per_year']) . $feeUnit : '') . '. Eligibility, scholarships and free career counselling.');
    $heroTitle = '';
    $heroPill = $program['name'] . ($lpSuffix !== '' ? ' (' . $lpSuffix . ')' : '') . ' at GIMT';
} else {
    $title = site_fit_title(['Admissions Open ' . $sessionName . ' — UG, PG, Diploma & Certificate Programs', 'Admissions Open ' . $sessionName . ': UG, PG, Diploma & Certificates', 'Admissions ' . $sessionName . ': UG, PG, Diploma & Certificates', 'Admissions Open ' . $sessionName], 60);
    $desc = site_meta_description('Admissions open at ' . $name . ' for ' . $sessionName . '. Explore UG, PG, diploma and certificate programs, scholarships and fees, and book a free career counselling session.');
    $heroTitle = (string) setting('landing_hero_title', 'Industry-Ready UG & PG Programs at');
    $heroPill = (string) setting('landing_hero_pill', $name);
}
$schText = (string) setting('landing_scholarship_text', '') ?: ($maxSch ? 'Merit scholarships up to ' . $maxSch . '% of tuition' : '');
$stripItems = (string) setting('landing_strip_text', '');
if ($stripItems === '') {
    $stripItems = implode(' | ', array_filter([
        ($program ? $program['short_name'] . ' admissions open for ' : 'Admissions open for ') . $sessionName,
        $deadline ? 'Last date to apply: ' . date('d M Y', $deadline) : sa_admission_window(),
        $schText ?: null,
        'Free career counselling: ' . $phone,
    ]));
}
$brochure = $program ? (!empty($program['brochure']) ? site_image($program['brochure']) : site_url('programs?brochure=1&program=' . rawurlencode($program['slug']))) : site_url('programs?brochure=1');
// Tall arch frame: use the program's own photo only when it is tall enough (program card photos are wide banners and
// would be upscaled), else a portrait-friendly campus photo varied per program.
$heroImg = 'assets/images/site/students-laptop.jpg';
if ($program) {
    $pool = ['students-laptop.jpg', 'students-atrium.jpg', 'hero-campus-students.jpg'];
    $heroImg = 'assets/images/site/' . $pool[(int) $program['id'] % count($pool)];
    $own = ltrim((string) ($program['image'] ?? ''), '/');
    if ($own !== '' && !preg_match('~^https?://~i', $own) && is_file(APP_ROOT . '/' . $own) && ((@getimagesize(APP_ROOT . '/' . $own))[1] ?? 0) >= 480) {
        $heroImg = $own;
    }
}
$heroImgUrl = site_image($heroImg);
// Hero photo beside the form (xl+): the admission counsellor (client photo, 2026-10-26) unless Settings › Website ›
// Campaign landing pages › Hero photo has an upload. The campus / program photo above stays the share (OG) image.
$heroPhoto = trim((string) setting('landing_hero_image', ''));
$heroPhotoFile = $heroPhoto === '' || str_contains($heroPhoto, '..') ? '' : APP_ROOT . '/' . ltrim(str_starts_with($heroPhoto, 'assets/') ? $heroPhoto : 'assets/uploads/' . ltrim($heroPhoto, '/'), '/');
$heroPhotoSize = $heroPhotoFile !== '' && is_file($heroPhotoFile) ? @getimagesize($heroPhotoFile) : false;
$heroPhotoUrl = site_image($heroPhotoSize ? $heroPhoto : 'assets/images/site/lp-hero-counsellor.webp');
$heroPhotoSize = $heroPhotoSize ?: [720, 1080];
// Counsellor photo of the closing section: Settings › Website › Campaign landing pages › Counsellor photo when uploaded,
// else the built-in one. The upload of November 2026 has lettering drawn into its right half ("Anytime Query Help", but
// the office is open Mon–Sat 9–6): that file is cropped to the person. Another upload is shown normally.
$counsellorLettered = str_contains((string) setting('landing_counsellor_image', ''), '96223b02656e0cae077c7dbd5bf3a9f5');
$counsellorPhoto = trim((string) setting('landing_counsellor_image', ''));
$counsellorFile = $counsellorPhoto === '' || str_contains($counsellorPhoto, '..') ? '' : APP_ROOT . '/' . ltrim(str_starts_with($counsellorPhoto, 'assets/') ? $counsellorPhoto : 'assets/uploads/' . ltrim($counsellorPhoto, '/'), '/');
$counsellorSize = $counsellorFile !== '' && is_file($counsellorFile) ? @getimagesize($counsellorFile) : false;
[$counsellorUrl, $counsellorW, $counsellorH] = $counsellorSize && $counsellorSize[0] > 0 && $counsellorSize[1] > 0
    ? [site_image($counsellorPhoto), (int) $counsellorSize[0], (int) $counsellorSize[1]]
    : [site_image('assets/images/site/lp-counsellor.webp'), 880, 804];
$programOptions = site_program_select_options($programs);
$leadFields = function (string $variant) use ($programOptions, $program) {
    $half = $variant === 'light' ? 'half' : 'full'; // light = the wide form at the end of the page
    return [
        ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'maxLength' => 150, 'autocomplete' => 'name', 'col' => 'full', 'placeholder' => ''],
        ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'autocomplete' => 'email', 'col' => $half, 'placeholder' => 'name@example.com'],
        ['name' => 'phone', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'prefix' => '+91', 'pattern' => '^[6-9][0-9]{9}$', 'patternMessage' => 'Enter a valid 10-digit mobile number.', 'maxLength' => 10, 'autocomplete' => 'tel-national', 'col' => $half, 'placeholder' => '10-digit mobile number'],
        home_state_field(['col' => 'half', 'placeholder' => 'Select state']),
        ['name' => 'program_id', 'label' => 'Program', 'type' => 'select', 'required' => true, 'options' => $programOptions, 'placeholder' => 'Select one', 'value' => $program ? (string) $program['id'] : '', 'col' => 'half'],
    ];
};
$consent = 'I authorise GIMT and its admission team to contact me about admissions by phone, SMS, email or WhatsApp. This consent overrides any DND/NDNC registration.';
$strip = '';
if ($cd = countdown($deadline, ['label' => 'Application closes in'])) {
    $strip .= '<span class="inline-flex items-center gap-2">' . icon('calendar-clock', 'h-5 w-5 shrink-0') . $cd . '</span>';
}
if ($seats !== null) {
    $strip .= '<span class="inline-flex items-baseline gap-1.5"><b class="enquiry-strip-big">' . $seats . '%</b><span class="font-semibold">of ' . ($program ? e($program['short_name']) . ' ' : '') . 'seats filled</span></span>';
}
$leadForm = fn (string $theme, string $form, ?string $footer = null, ?string $id = null) => enquiry_form([
    'endpoint' => base_url('api/public/enquiry'), 'theme' => $theme, 'compact' => $theme === 'lead', 'showLabels' => true, 'captureUtm' => true, 'id' => $id,
    'title' => $theme === 'lead' ? (string) setting('landing_form_title', 'Talk to an Admission Expert') : '', 'titleTag' => 'h2', // h1 → h2 heading order
    'titleHighlight' => (string) setting('landing_form_highlight', 'Admission Expert'),
    'subtitle' => $theme === 'lead' ? (string) setting('landing_form_subtitle', 'Get a Free Career Counselling Session') : '',
    'submitLabel' => 'Get a Call Back', 'consent' => $consent, 'footer' => $footer,
    'hidden' => ['source' => $source, 'form' => $form],
    'successTitle' => 'Thank you!', 'successMessage' => 'Our admission counsellor will call you within one working day.',
    'fields' => $leadFields($theme),
]);

/* ------------------------------------------------------------------ what the sections show */
$isCertLp = $program && $program['level'] === 'Certificate';
$degrees = array_values(array_filter($programs, fn ($p) => in_array($p['level'], ['UG', 'PG', 'PhD'], true)));
$hasFee = $program && ((float) $program['fee_per_year'] > 0 || $feeRows);
$prospects = $program ? array_slice(array_values(array_filter(array_map('trim', preg_split('/[,;\n]+/', strip_tags((string) ($program['career_prospects'] ?? '')))))), 0, 10) : [];
$waUrl = site_whatsapp_url($waText);
if ($program) {
    $eligFull = trim(strip_tags((string) $program['eligibility']));
    $eligShort = sa_eligibility_short($eligFull) ?: 'Ask our counsellor';
    $eligNote = strcasecmp($eligShort, rtrim($eligFull, '.')) !== 0 ? $eligFull : '';
    // no marks rule: the first sentence is the fact and the rest is the note, so nothing is cut or said twice
    $eligParts = preg_split('/\.\s+|\s+—\s+/u', $eligFull, 2);
    if ($eligFull !== '' && !str_contains($eligFull, '%') && mb_strlen($eligParts[0]) <= 64) {
        $eligShort = rtrim($eligParts[0], '.');
        $eligNote = ucfirst($eligParts[1] ?? '');
    }
    // same wording as the program page: certificate courses are not "full-time"
    $mode = !$isCertLp ? 'full-time and on campus' : (preg_match('/\bonline\b/i', (string) ($program['highlights'] ?? '')) ? 'online and offline' : 'taught on campus');
    $window = str_replace(' — ', ', ', sa_admission_window());
    $appFeeText = 'The application (registration) fee is ' . sa_application_fee() . '.';
    $facts = [
        ['Duration', (string) $program['duration_label'], !$isCertLp && (int) $program['total_semesters'] > 0 ? (int) $program['total_semesters'] . ' semesters' : ''],
        ['Eligibility', $eligShort, $eligNote],
        ['Tuition fee', (float) $program['fee_per_year'] > 0 ? money($program['fee_per_year']) . ' ' . ($program['fee_label'] ?: '/ year') : 'On request', $isCertLp ? '' : 'Semester-wise or in instalments'],
        (int) $program['intake_capacity'] > 0 ? ['Intake', (int) $program['intake_capacity'] . ' seats', $window] : ['Applications', sf_admissions_open() ? 'Open now' : 'Closed', $window],
    ];
    // programs of the same level (certificates: same course group)
    $related = array_slice(array_values(array_filter($programs, fn ($p) => (int) $p['id'] !== (int) $program['id'] && $p['level'] === $program['level'] && site_cert_group_key($p) === site_cert_group_key($program))), 0, 6);
} else {
    $facts = [['Programs', (string) count($programs), 'UG, PG, diploma and certificate']];
    foreach (sf_key_dates() as $d) {
        if ($d['label'] !== 'Entrance & interview') {
            $facts[] = [$d['label'], $d['value'], $d['note']];
        }
    }
    $related = [];
}
// light and white sections take turns, whatever is shown (the facts under the hero are white)
$bg = function () use (&$lastBg): string {
    return $lastBg = ($lastBg ?? 'white') === 'white' ? 'light' : 'white';
};

/* ------------------------------------------------------------------ FAQ + JSON-LD */
$faqItems = [];
if ($program) {
    $pn = $program['short_name'];
    $faqItems[] = ['q' => 'What is the duration of the ' . $pn . ' program at GIMT?', 'a' => $program['name'] . ' is a ' . $program['duration_label'] . ' ' . strtolower(program_level_label($program['level'])) . ' program' . ((int) $program['total_semesters'] > 0 ? ' divided into ' . (int) $program['total_semesters'] . ' semesters' : '') . '.'];
    if (!empty($program['eligibility'])) {
        $faqItems[] = ['q' => 'What is the eligibility for ' . $pn . '?', 'a' => strip_tags((string) $program['eligibility'])];
    }
    if ((float) $program['fee_per_year'] > 0 || $feeRows) {
        $feeA = (float) $program['fee_per_year'] > 0 ? 'The tuition fee is ' . money($program['fee_per_year']) . ' ' . ($program['fee_label'] ?: 'per year') . '.' : '';
        if ($feeRows) {
            $feeA .= ' Fee structure for ' . $sessionName . ': ' . implode('; ', array_map(fn ($r) => $r['name'] . ' — ' . money($r['total_amount']), array_slice($feeRows, 0, 8))) . '.';
        }
        $faqItems[] = ['q' => 'What is the fee for ' . $pn . ' in ' . $sessionName . '?', 'a' => trim($feeA)];
    }
    if ($scholarships) {
        $faqItems[] = ['q' => 'Are scholarships available for ' . $pn . '?', 'a' => 'Yes. Eligible students can apply for: ' . implode('; ', array_map(fn ($s) => $s['name'] . ' (' . $schLabel($s) . ')', $scholarships)) . '. Criteria are verified at the time of admission.'];
    } else {
        $faqItems[] = ['q' => 'Are scholarships available for ' . $pn . '?', 'a' => sa_scholarship_statement() . '.'];
    }
    if ((int) $program['intake_capacity'] > 0) {
        $faqItems[] = ['q' => 'How many seats are available in ' . $pn . '?', 'a' => 'The intake is ' . (int) $program['intake_capacity'] . ' seats per year. ' . sa_admission_window() . '.'];
    }
    $faqItems[] = ['q' => 'How do I apply for ' . $pn . '?', 'a' => sa_how_to_apply($program)];
    if ($placement) {
        $faqItems[] = ['q' => 'What about placements for ' . $pn . ' students?', 'a' => 'Our placement records show ' . (int) $placement['offers'] . ' offers from ' . (int) $placement['companies'] . ' recruiters for ' . $pn . ' students, with a highest package of ' . rtrim(rtrim(number_format((float) $placement['highest'], 1), '0'), '.') . ' LPA. The training & placement cell prepares students from the first year.'];
    }
}
foreach ($faqs as $f) {
    $faqItems[] = ['q' => $f['question'], 'a' => strip_tags((string) $f['answer'])];
}
// FAQPage of the FAQs shown + the program's Course (the same entity, @id and URL as its /programs/{slug} page;
// provider = the site organisation @id; offers / instances only from the program row)
require_once APP_ROOT . '/app/services/seo_schema.php';
$schema = array_values(array_filter([
    seo_ld_faq($faqItems),
    $program ? seo_ld_course($program, ['description' => (string) ($program['overview'] ?: $desc)]) : null,
]));

site_header([
    'title' => $title, 'description' => $desc, 'robots' => $robots, 'active' => 'admissions-open',
    'canonical' => absolute_url('admissions-open' . ($program ? '/' . $program['slug'] : '')),
    'image' => $heroImgUrl, 'schema' => $schema, 'header' => 'minimal', 'header_cta' => ['label' => 'Get a Call Back', 'url' => '#lead'],
    'announce' => $stripItems, 'loader' => false, 'body_class' => 'lpx-page',
    'preload' => [['href' => $heroPhotoUrl, 'media' => '(min-width: 1024px)']],
]);
?>

<!-- 1. Hero: copy · counsellor photo · lead form (phones: copy, form, photo) -->
<section class="lp-hero" aria-labelledby="lp-title">
  <div class="container-site lpx-hero">
    <div class="lpx-hero-copy">
      <p class="hero-eyebrow"><?= e(setting('admissions_open_text', 'Admissions Open for ' . $sessionName)) ?></p>
      <?php if ($program): ?>
        <h1 id="lp-title" class="lp-hero-title"><?= e($heroPill) ?></h1>
        <p class="lpx-lead"><?= e(program_level_label($program['level']) . ($isCertLp ? ' course' : ' program')) ?>, <?= e($mode) ?><?= setting('city', 'Noida') !== '' ? ' in ' . e((string) setting('city', 'Noida')) : '' ?>.</p>
      <?php else: ?>
        <h1 id="lp-title" class="lp-hero-title"><?= e($heroTitle) ?> <span class="pill-phrase"><?= e($heroPill) ?></span></h1>
        <p class="lpx-lead">See fees and eligibility, and talk to an admission counsellor for free.</p>
      <?php endif; ?>
      <?php if ($schText !== ''): /* the real "up to N%" figure (scholarships data / landing_scholarship_text) */ ?><p class="lp-scholarship"><?= preg_match('/up to\s+\d+(?:\.\d+)?\s*%/i', $schText, $schM) ? gold_text($schText, $schM[0], ['variant' => 'soft']) : e($schText) ?> <a href="#scholarships">(Know more)</a></p><?php endif; ?>
      <?php if ($program && $courses): ?>
        <p class="lpx-lead"><strong>Specialisations:</strong> <?= e(implode(', ', array_map(fn ($c) => trim((string) preg_replace('/^.*?\s-\s/', '', $c['name'])), $courses))) ?></p>
      <?php endif; ?>
      <div class="mt-7 flex flex-wrap gap-3">
        <?= button_link('Download Brochure', $brochure, 'outline-light', ['icon' => '', 'icon_left' => 'download', 'target' => '_blank']) ?>
        <?= $program ? button_link('Program details', '/programs/' . $program['slug'], 'outline-light') : button_link('See all programs', '#programs', 'outline-light', ['icon' => '']) ?>
      </div>
      <?php if (!$program && $degrees): ?>
        <ul class="lpx-hero-programs" aria-label="Degree programs">
          <?php foreach (array_slice($degrees, 0, 9) as $p): ?><li><a href="<?= e($landingUrl($p)) ?>"><?= e($p['short_name']) ?></a></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
      <?php if ($approvals): ?><div class="mt-8 max-w-xl"><?= approvals_card($approvals) ?></div><?php endif; ?>
    </div>
    <div class="lpx-hero-form" id="lead"><?= $leadForm('lead', 'landing-hero', $strip !== '' ? $strip : null) ?></div>
    <div class="lpx-hero-photo lp-photo"><img src="<?= e($heroPhotoUrl) ?>" alt="GIMT admission counsellor" fetchpriority="high" decoding="async" width="<?= (int) $heroPhotoSize[0] ?>" height="<?= (int) $heroPhotoSize[1] ?>"></div>
  </div>
</section>

<!-- 2. Key facts -->
<section class="bg-white py-8 sm:py-10" aria-label="Key facts">
  <div class="container-site">
    <dl class="facts is-grid" style="--cols:4">
      <?php foreach ($facts as [$label, $value, $note]): ?>
        <div><dt><?= e($label) ?></dt><dd><?= e($value) ?><?= $note !== '' ? '<span class="adm-fact-note">' . e($note) . '</span>' : '' ?></dd></div>
      <?php endforeach; ?>
    </dl>
  </div>
</section>

<?php if ($approvals): ?>
<!-- 3. Recognitions & approvals -->
<?= section_open(['id' => 'approvals', 'bg' => $bg()]) ?>
  <?= section_heading('Recognitions and approvals', 'Verified approvals and affiliations of our programs.') ?>
  <?= carousel(array_map(fn ($a) => approval_card($a), $approvals), ['ariaLabel' => 'Approvals and affiliations', 'perView' => ['base' => 1.3, 'sm' => 2.2, 'lg' => 4], 'gap' => 20]) ?>
<?= section_close() ?>
<?php endif; ?>

<?php if ($program): ?>
<?php if ($curriculum): ?>
<!-- 4a. Curriculum -->
<?= section_open(['id' => 'curriculum', 'bg' => $bg()]) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">What you will learn</h2>
      <p class="section-lead"><?= $isCertLp ? 'Modules of the course.' : 'Subjects of each semester, ' . e($sessionName) . ' scheme.' ?></p>
    </div>
    <div class="space-y-3 lg:col-span-8" data-accordion="single">
      <?php foreach ($curriculum as $sem => $subs): $credits = rtrim(rtrim(number_format(array_sum(array_map(fn ($s) => (float) $s['credits'], $subs)), 1), '0'), '.'); ?>
        <details class="acc-item"<?= count($curriculum) === 1 ? ' open' : '' ?>>
          <summary><?= count($curriculum) === 1 && $isCertLp ? 'Modules' : 'Semester ' . (int) $sem ?> <span class="lpx-sem"><?= count($subs) ?> <?= $isCertLp ? 'modules' : 'subjects' ?><?= (float) $credits > 0 ? ', ' . e($credits) . ' credits' : '' ?></span></summary>
          <ul class="lpx-subjects">
            <?php foreach ($subs as $sub): ?>
              <li><span class="font-medium text-brand-900"><?= e($sub['name']) ?></span><span class="block text-[13px] text-slate-500"><?= e($sub['code']) ?> · <?= e(ucfirst((string) $sub['type'])) ?><?= $sub['is_elective'] ? ' · Elective' : '' ?></span></li>
            <?php endforeach; ?>
          </ul>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
<?= section_close() ?>
<?php endif; ?>
<?php else: ?>
<!-- 4b. Programs: every name links to its own admission page -->
<?= section_open(['id' => 'programs', 'bg' => $bg()]) ?>
  <?= section_heading('Choose your program', 'Each program has its own page with eligibility, fees and curriculum.') ?>
  <?php
  $card = function (array $p) use ($landingUrl): string {
      $img = site_image($p['image'] ?? null);
      $fee = (float) $p['fee_per_year'] > 0 ? money($p['fee_per_year']) . ' ' . ($p['fee_label'] ?: '/ Year') : '';
      return '<a href="' . e($landingUrl($p)) . '" class="lpx-card"><img src="' . e($img) . '"' . site_img_attrs($img, 'auto, (min-width: 1280px) 400px, (min-width: 640px) 50vw, 120px') . ' alt="" loading="lazy" decoding="async" width="640" height="360">'
          . '<span class="lpx-card-body"><span class="lpx-card-title">' . e($p['name']) . '</span>'
          . '<span class="lpx-card-meta">' . e(implode(' · ', array_filter([$p['duration_label'], $fee]))) . '</span>'
          . '<span class="link-arrow lpx-card-link">Admission details' . icon('arrow-right', 'h-4 w-4') . '</span></span></a>';
  };
  $listOf = fn (array $list): string => '<ul class="linklist">' . implode('', array_map(fn ($p) => '<li><a href="' . e($landingUrl($p)) . '"><span class="linklist-title min-w-0 flex-1">' . e($p['name']) . '</span><span class="linklist-meta">' . e((string) $p['duration_label']) . '</span></a></li>', $list)) . '</ul>';
  $tabs = [];
  $panels = [];
  foreach (['ug' => ['Undergraduate', ['UG']], 'pg' => ['Postgraduate', ['PG', 'PhD']]] as $gk => [$label, $levels]) {
      if ($list = array_values(array_filter($programs, fn ($p) => in_array($p['level'], $levels, true)))) {
          $tabs[] = ['key' => $gk, 'label' => $label . ' (' . count($list) . ')'];
          $panels[] = '<div class="lpx-cards">' . implode('', array_map($card, $list)) . '</div>';
      }
  }
  $short = ['diploma' => array_values(array_filter($programs, fn ($p) => $p['level'] === 'Diploma'))];
  foreach (site_cert_programs() as $p) {
      $short[site_cert_group_key($p) ?: 'other'][] = $p;
  }
  $html = '';
  foreach (['diploma' => ['label' => 'Diploma']] + site_cert_groups() + ['other' => ['label' => 'More certificate courses']] as $gk => $g) {
      if (!empty($short[$gk])) {
          $html .= '<div><h3 class="lpx-group">' . e($g['label']) . '</h3>' . $listOf($short[$gk]) . '</div>';
      }
  }
  if ($html !== '') {
      $tabs[] = ['key' => 'short', 'label' => 'Diploma and certificate (' . array_sum(array_map('count', $short)) . ')'];
      $panels[] = '<div class="lpx-groups">' . $html . '</div>';
  }
  echo content_tabs($tabs, $panels);
  ?>
<?= section_close() ?>
<?php endif; ?>

<!-- 5. Fees + scholarships -->
<?= section_open(['id' => 'scholarships', 'bg' => $bg()]) ?>
  <?= section_heading($program ? 'Fees and scholarships' : 'Scholarships and fee payment', $program ? 'For the ' . $sessionName . ' session.' : '') ?>
  <div class="grid gap-5 lg:grid-cols-2">
    <?php if (!$hasFee && $isCertLp): /* a short course has no semesters */ ?>
      <div class="lpx-panel"><h3>Course fee</h3><p>Ask our counsellor for the fee of this course. <?= e($appFeeText) ?></p></div>
    <?php elseif ($hasFee): ?>
      <div class="lpx-panel">
        <h3>Tuition fee</h3>
        <?php if ((float) $program['fee_per_year'] > 0): ?><p class="lpx-fee"><?= e(money($program['fee_per_year'])) ?> <span><?= e($program['fee_label'] ?: '/ year') ?></span></p><?php endif; ?>
        <?php if ($feeRows): ?>
          <dl class="lpx-fee-rows">
            <?php foreach (array_slice($feeRows, 0, 8) as $r): ?>
              <div><dt><?= e(preg_replace('/\s*' . preg_quote($sessionName, '/') . '$/', '', $r['name'])) ?><?= (int) $r['installments_allowed'] > 1 ? ' <span class="adm-fact-note">' . (int) $r['installments_allowed'] . ' instalments</span>' : '' ?></dt><dd><?= e(money($r['total_amount'])) ?></dd></div>
            <?php endforeach; ?>
          </dl>
        <?php endif; ?>
        <p class="mt-4"><?= $isCertLp ? '' : e(rtrim((string) setting('landing_financing_text', 'Pay your tuition semester-wise as per the approved fee structure.'), '. ')) . '. ' ?><?= e($appFeeText) ?></p>
      </div>
    <?php endif; ?>
    <div class="lpx-panel">
      <h3>Scholarships</h3>
      <?php if ($scholarships): ?>
        <dl class="lpx-fee-rows">
          <?php foreach (array_slice($scholarships, 0, 4) as $s): ?>
            <div><dt><?= e($s['name']) ?><span class="adm-fact-note"><?= e(str_limit(strip_tags((string) $s['criteria']), 120)) ?></span></dt><dd><?= e($schLabel($s)) ?><?= $s['max_amount'] ? '<span class="adm-fact-note">up to ' . e(money($s['max_amount'])) . '</span>' : '' ?></dd></div>
          <?php endforeach; ?>
        </dl>
      <?php else: ?>
        <p><?= e(sa_scholarship_statement()) ?>. Ask our counsellor which one fits you.</p>
      <?php endif; ?>
    </div>
    <?php if (!$hasFee && !$isCertLp): ?>
      <div class="lpx-panel"><h3><?= e(setting('landing_financing_title', 'Semester-wise fee payment')) ?></h3><p><?= e(setting('landing_financing_text', 'Pay your tuition semester-wise as per the approved fee structure.')) ?></p></div>
    <?php endif; ?>
  </div>
  <div class="mt-8 flex flex-wrap items-center gap-3">
    <?= button_link('Apply for Admission', '/apply' . ($program ? '?program=' . rawurlencode($program['slug']) : ''), 'apply', ['size' => 'lg']) ?>
    <button type="button" class="btn btn-outline btn-lg" data-modal-open="#lead-modal"><?= icon('phone', 'h-4 w-4') ?>Get a Call Back</button>
  </div>
<?= section_close() ?>

<?php if ($placement || $prospects): ?>
<!-- 6. Careers -->
<?= section_open(['id' => 'careers', 'bg' => 'ink']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title"><?= e($program ? 'Careers after ' . $program['short_name'] : 'Placement assistance') ?></h2>
      <p class="section-lead"><?= e($placement ? 'Figures from our placement records (offers made to GIMT students; declined offers excluded).' : sa_placement_statement()) ?></p>
    </div>
    <?php if ($roles || $prospects): ?>
      <div class="lg:col-span-7">
        <h3 class="font-display text-lg font-bold text-white">Typical roles</h3>
        <ul class="lpx-roles"><?php foreach ($roles ?: $prospects as $r): ?><li><?= e($r) ?></li><?php endforeach; ?></ul>
      </div>
    <?php endif; ?>
  </div>
  <?php if ($placement): ?>
    <div class="mt-12"><?= stat_counter(array_values(array_filter([
        ['value' => (int) $placement['offers'], 'label' => 'Offers on record'],
        ['value' => (int) $placement['companies'], 'label' => 'Recruiting companies'],
        $placement['highest'] ? ['value' => round((float) $placement['highest'], 1), 'decimals' => 1, 'suffix' => ' LPA', 'label' => 'Highest package'] : null,
        $placement['average'] ? ['value' => round((float) $placement['average'], 1), 'decimals' => 1, 'suffix' => ' LPA', 'label' => 'Average package'] : null,
    ])), ['variant' => 'divided', 'theme' => 'dark', 'gridClass' => 'grid-cols-2 lg:grid-cols-4']) ?></div>
  <?php endif; ?>
  <?php if ($recruiters): ?>
    <div class="mt-12 min-w-0"><?= logo_marquee(array_map(fn ($c) => ['name' => $c['name'], 'industry' => $c['industry'], 'logo' => !empty($c['logo']) ? site_image($c['logo']) : null], $recruiters), ['label' => 'Recruiters on record', 'rows' => 1, 'ariaLabel' => 'Recruiters']) ?></div>
  <?php endif; ?>
<?= section_close() ?>
<?php endif; ?>

<!-- 7. The GIMT advantage -->
<?= section_open(['id' => 'advantage', 'bg' => $bg()]) ?>
  <?= section_heading('Why study at GIMT') ?>
  <?php
  $adv = json_decode((string) setting('landing_advantages', ''), true);
  if (!is_array($adv) || !$adv) {
      $adv = [
          ['icon' => 'briefcase-business', 'title' => 'Industry-aligned curriculum', 'text' => 'Programs designed with practical projects, case studies and industry interaction.'],
          ['icon' => 'users', 'title' => 'Experienced faculty and mentors', 'text' => 'Learn from qualified faculty who guide you through academics and career choices.'],
          ['icon' => 'handshake', 'title' => 'Placement assistance', 'text' => 'Career guidance, CV and interview preparation, and help applying to recruiters.'],
          ['icon' => 'map-pin', 'title' => 'Located in ' . setting('city', 'Noida'), 'text' => trim((string) setting('address', '')) ?: 'Classes in ' . setting('city', 'Noida') . '.'],
      ];
  }
  ?>
  <ul class="lpx-adv">
    <?php foreach ($adv as $a): ?>
      <li><span class="lpx-adv-icon"><?= icon((string) ($a['icon'] ?? 'circle-check'), 'h-6 w-6') ?></span><div><h3><?= e((string) ($a['title'] ?? '')) ?></h3><p><?= e((string) ($a['text'] ?? '')) ?></p></div></li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>

<?php if ($stories): ?>
<!-- 8. Stories -->
<?= section_open(['id' => 'stories', 'bg' => $bg()]) ?>
  <?= section_heading('Student and alumni stories') ?>
  <?= testimonial_slider($stories, ['ariaLabel' => 'Student and alumni stories']) ?>
<?= section_close() ?>
<?php endif; ?>

<?php if ($faqItems):
    // the JSON-LD answer keeps the full address; on the page itself a raw URL is only noise
    $faqShown = array_map(fn ($f) => ['a' => preg_replace('~^Apply online at https?://\S+:(?= )~', 'Apply online on this website:', $f['a'])] + $f, $faqItems);
?>
<!-- 9. FAQ -->
<?= section_open(['id' => 'faq', 'bg' => $bg()]) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4"><h2 class="section-title">Common questions</h2><p class="section-lead">Still not sure? Call us on <a class="link whitespace-nowrap" href="<?= e(site_tel($phone)) ?>"><?= e($phone) ?></a>.</p></div>
    <div class="min-w-0 lg:col-span-8"><?= faq_accordion($faqShown, ['defaultOpen' => -1]) ?></div>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php if ($related): ?>
<!-- 10. Other programs of the same level / certificate group -->
<?= section_open(['bg' => $bg()]) ?>
  <?= section_heading($isCertLp ? 'Related courses' : 'Other ' . strtolower(program_level_label($program['level'])) . ' programs', '', '', 'left', count($related) % 2 ? '' : '<a href="' . e($landingUrl() . '#programs') . '" class="link-arrow">See all programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <ul class="linklist lpx-related">
    <?php foreach ($related as $p): ?>
      <li><a href="<?= e($landingUrl($p)) ?>"><span class="linklist-title min-w-0 flex-1"><?= e($p['name']) ?></span><span class="linklist-meta"><?= e((string) $p['duration_label']) ?></span><?= icon('arrow-right') ?></a></li>
    <?php endforeach; ?>
    <?php if (count($related) % 2): /* completes the last row of the two columns */ ?><li><a href="<?= e($landingUrl() . '#programs') ?>"><span class="linklist-title min-w-0 flex-1">See all programs</span><?= icon('arrow-right') ?></a></li><?php endif; ?>
  </ul>
<?= section_close() ?>
<?php endif; ?>

<!-- 11. Contact + the form again -->
<?= section_open(['bg' => $bg(), 'id' => 'contact']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Talk to our admission team</h2>
      <p class="section-lead">Leave your details and a counsellor calls you within one working day. Or contact us directly.</p>
      <div class="lpx-contact">
        <div class="lpx-contact-photo<?= $counsellorLettered ? ' is-lettered' : '' ?>"><img src="<?= e($counsellorUrl) ?>" alt="GIMT admission counsellor" loading="lazy" decoding="async" width="<?= $counsellorW ?>" height="<?= $counsellorH ?>"></div>
        <ul>
          <li><span>Phone</span><a href="<?= e(site_tel($phone)) ?>"><?= e($phone) ?></a></li>
          <?php if ($waUrl): ?><li><span>WhatsApp</span><a href="<?= e($waUrl) ?>" target="_blank" rel="noopener">Chat with a counsellor</a></li><?php endif; ?>
          <li><span>Office hours</span><strong><?= e((string) setting('office_hours', 'Mon - Sat, 9:00 AM - 6:00 PM')) ?></strong></li>
        </ul>
      </div>
    </div>
    <div class="lg:col-span-7"><?= $leadForm('light', 'landing-footer') ?></div>
  </div>
<?= section_close() ?>

<?= enquiry_modal(['id' => 'lead-modal', 'source' => $source, 'program' => $program ? (string) $program['id'] : '', 'consent' => $consent, 'submit' => 'Get a Call Back', 'subtitle' => 'Share your details. Our admission counsellor will call you within one working day.']) ?>

<?php site_footer(['footer' => 'minimal', 'cta' => false, 'enquiry_tab' => false, 'mobile_cta' => ['call' => $phone, 'apply' => ['label' => 'Get a Call Back', 'url' => '#lead']]]); ?>
