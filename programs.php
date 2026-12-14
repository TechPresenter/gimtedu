<?php
/**
 * Academic programs (/programs) — hero, "Find your program" (ProgramExplorer island: category chips + search + count over
 * the degree and diploma programs, ?category= deep links; Grid / List / Compact / Detailed view modes — view_mode_toggle(
 * 'programs'), remembered per visitor, SSR default view_mode_programs → view_mode_default, compact rows on phones),
 * counselling sidebar (EnquiryForm → /api/public/enquiry, WhatsApp, brochure), comparison table, certificate course
 * groups, why GIMT + placement assistance (recruiter logos when there are any), FAQs, CTA.
 *
 * /programs?brochure=1[&program=slug] renders the printable brochure (all programs, or one with its curriculum).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/certifications.php';

$all = sa_programs();

if (isset($_GET['brochure'])) {
    $slug = (string) ($_GET['program'] ?? '');
    $single = null;
    if ($slug !== '') {
        foreach ($all as $p) {
            if ($p['slug'] === $slug) {
                $single = $p;
            }
        }
        if (!$single) {
            http_response_code(404);
        }
    }
    sa_render_brochure($all, $single);
    exit;
}

$category = sa_category_key($_GET['category'] ?? null);
// certificate courses have their own page (/certifications): the old ?category=certificate links go there
if ($category === 'certificate' && site_cert_programs()) {
    header('Location: ' . site_url('certifications') . '#courses', true, 301);
    exit;
}
$certs = array_values(array_filter($all, fn ($p) => $p['level'] === 'Certificate'));
// the explorer lists degree + diploma programs and only the featured certificate courses
$programs = array_values(array_filter($all, fn ($p) => $p['level'] !== 'Certificate' || !empty($p['is_featured'])));
$counts = sa_counts();
$byLevel = ['UG' => [], 'PG' => [], 'Diploma' => []];
foreach ($all as $p) {
    if ($p['level'] !== 'Certificate') {
        $byLevel[$p['level'] === 'UG' ? 'UG' : (in_array($p['level'], ['PG', 'PhD'], true) ? 'PG' : 'Diploma')][] = $p;
    }
}
$degreeCount = count($all) - count($certs);
$fees = array_filter(array_map(fn ($p) => (float) $p['fee_per_year'], array_merge(...array_values($byLevel))));
$session = sa_session();
$recruiters = sa_recruiters(12);

// FAQs: CMS faqs (admissions / fees / academics) or answers generated from the programs table.
$faqs = sa_faqs(['admissions', 'fees', 'academics'], 6);
if (!$faqs) {
    $ugElig = $byLevel['UG'][0]['eligibility'] ?? '';
    $pgElig = $byLevel['PG'][0]['eligibility'] ?? '';
    $faqs = [
        ['q' => 'Which programs does GIMT offer?', 'a' => 'GIMT offers ' . $degreeCount . ' programs — ' . count($byLevel['UG']) . ' undergraduate, ' . count($byLevel['PG']) . ' postgraduate and ' . count($byLevel['Diploma']) . ' diploma — across management, technology, commerce, computer applications and data science'
            . ($certs ? ', plus ' . count($certs) . ' short certificate courses in management, computers, communication, AI and career skills (see ' . absolute_url('certifications') . ').' : '.')],
        ['q' => 'What is the eligibility for undergraduate programs?', 'a' => $ugElig ?: 'Candidates need 10+2 or equivalent from a recognised board. Program-specific requirements are listed on each program page.'],
        ['q' => 'What is the eligibility for postgraduate programs?', 'a' => $pgElig ?: 'A bachelor’s degree from a recognised university. Program-specific requirements are listed on each program page.'],
        ['q' => 'How much are the program fees?', 'a' => $fees ? 'Fees for the ' . ($session['name'] ?? 'current') . ' session range from ' . money(min($fees)) . ' to ' . money(max($fees)) . ' per year (certificate programs are charged per course). The application (registration) fee is ' . sa_application_fee() . '. ' . sa_scholarship_statement() . '.' : 'Fees are listed on each program page. ' . sa_scholarship_statement() . '.'],
        ['q' => 'How do I apply for admission?', 'a' => sa_how_to_apply() . "\n\nNeed guidance first? Request a free counselling call using the form on this page or call " . setting('phone', '+91 9955446477') . '.'],
        ['q' => 'Can I talk to a counsellor before choosing a program?', 'a' => 'Yes. Our admission counsellors help you compare programs, eligibility, fees and career outcomes. Submit the counselling form and we will call you within one working day.'],
    ];
}

$heroImg = 'assets/images/site/students-laptop.jpg';
site_header([
    'title' => 'Academic Programs — UG, PG, Diploma & Certificate Courses',
    'description' => 'Explore ' . $degreeCount . ' industry-focused programs at GIMT Noida — BBA, MBA, B.Tech, BCA, MCA, B.Com, M.Com and diploma' . ($certs ? ', plus ' . count($certs) . ' certificate courses' : ' and certificate courses') . ' with fees, eligibility and curriculum.',
    'active' => 'programs',
    'seo' => ['route', '/programs'],
    'image' => $heroImg,
    'preload' => [asset($heroImg)],
    // Course list (the programs the explorer shows, provider = the site organisation @id) + FAQPage of the FAQ section
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld([['Home', ''], ['Programs', null]]),
        sa_seo_schema_has('ItemList', 'route', null, '/programs') ? null : seo_ld_course_list($programs, 'Academic programs at ' . institute_name()),
        sa_seo_schema_has('FAQPage', 'route', null, '/programs') ? null : seo_ld_faq($faqs),
    ])),
]);

page_hero('Academic programs', 'Undergraduate, postgraduate, diploma and certificate programs in Noida', ['Programs'], $heroImg,
    'Compare duration, eligibility and fees, then apply online. ' . str_replace(' —', "\u{00A0}—", sa_admission_window()) . '.',
    array_values(array_filter([
        $byLevel['UG'] ? ['icon' => 'graduation-cap', 'label' => count($byLevel['UG']) . ' undergraduate'] : null,
        $byLevel['PG'] ? ['icon' => 'school', 'label' => count($byLevel['PG']) . ' postgraduate'] : null,
        $byLevel['Diploma'] ? ['icon' => 'file-text', 'label' => count($byLevel['Diploma']) . ' diploma'] : null,
        $certs ? ['icon' => 'badge-check', 'label' => count($certs) . ' certificate courses'] : null,
    ])),
    ['image_alt' => 'Students working together on a laptop', 'actions' => button_link('Find your program', '#find', 'explore', ['icon' => 'arrow-down']) . button_link('Compare fees', '#compare', 'outline')]);

$phone = (string) setting('phone', '+91 9955446477');
$viewToggle = view_mode_toggle('programs', ['grid', 'list', 'compact', 'detailed'], view_mode_default('programs')) . (function_exists('site_view_sync_script') ? site_view_sync_script('programs') : '');
?>

<!-- Find your program: explorer + counselling sidebar -->
<?= section_open(['id' => 'find', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Find your program', 'Filter by level or subject, or search by name.') ?>
  <div class="grid gap-x-10 gap-y-12 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_340px]">
    <div class="min-w-0">
      <?php if ($programs): ?>
        <div class="program-views pg-cards"<?= sa_view_scope_attrs('programs') ?>>
          <?= sa_view_scope_script('programs') ?>
          <?= sa_program_explorer($programs, ['initial' => $category, 'categories' => array_map(fn ($c) => $c['key'] === 'certificate' && $certs ? ['label' => 'All certificate courses', 'href' => site_url('certifications') . '#courses'] + $c : $c, sa_program_categories())], $viewToggle) ?>
        </div>
      <?php else: ?>
        <div class="empty-state rounded-2xl border border-dashed border-slate-200 bg-white">
          <span class="empty-state-icon"><?= icon('graduation-cap', 'h-6 w-6') ?></span>
          <p class="mt-3 font-semibold text-brand-900">Program details for the new session are being updated.</p>
          <p class="mt-1 text-[15px] text-slate-600">Request a call back and we will share the complete program list with you.</p>
        </div>
      <?php endif; ?>
      <?php if ($landings = sa_landing_pages()): ?>
        <nav class="pg-browse" aria-label="Programs by level and department">
          <p>Browse by level or department</p>
          <ul><?php foreach ($landings as $lp): ?><li><a href="<?= e(site_url('programs/' . $lp['slug'])) ?>"><?= e(str_replace(' Programs', ' programs', $lp['title'])) ?></a></li><?php endforeach; ?></ul>
        </nav>
      <?php endif; ?>
    </div>
    <aside aria-label="Admission counselling">
      <div class="space-y-6 lg:sticky lg:top-24"><?= sa_counselling_form(['source' => 'programs-page']) ?><?= sa_sidebar_cards() ?></div>
    </aside>
  </div>
<?= section_close() ?>

<!-- Compare -->
<?php if ($degreeCount): ?>
<?= section_open(['id' => 'compare', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Compare programs', 'Duration, eligibility, seats and tuition fee' . ($session ? ' for ' . $session['name'] : '') . '.') ?>
  <?= sa_compare_table(['Undergraduate' => $byLevel['UG'], 'Postgraduate' => $byLevel['PG'], 'Diploma' => $byLevel['Diploma']], 'Degree and diploma programs compared') ?>
  <p class="mt-4 max-w-4xl text-[14.5px] leading-relaxed text-slate-600">Examination fees are charged separately. Application (registration) fee <?= e(sa_application_fee()) ?>. <a href="<?= e(site_url('admissions') . '#fees') ?>" class="font-semibold text-brand-900 underline decoration-brand-200 underline-offset-4 hover:text-accent-700">Fees and scholarships</a></p>
<?= section_close() ?>
<?php endif; ?>

<?php if ($certs): ?>
<!-- Certificate courses: one row per group → /certifications -->
<?= section_open(['id' => 'certificates', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Short certificate courses</h2>
      <p class="section-lead"><?= count($certs) ?> practical courses of a few months each, with a GIMT certificate, for students, graduates and working professionals.</p>
      <div class="mt-6"><?= button_link('See all ' . count($certs) . ' courses', '/certifications', 'outline', ['icon' => 'arrow-right']) ?></div>
    </div>
    <div class="lg:col-span-7"><?= cert_group_list($certs) ?></div>
  </div>
<?= section_close() ?>
<?php endif; ?>

<!-- Why GIMT + placement assistance (recruiter logos only when there are recruiters) -->
<?= section_open(['id' => 'why', 'bg' => 'light']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Why study at GIMT?</h2>
      <ul class="pg-reasons mt-6">
        <?php foreach ([
            ['graduation-cap', 'Industry-aligned curriculum'], ['users', 'Expert faculty and mentorship'], ['presentation', 'Practical learning'], ['briefcase-business', 'Internship opportunities'],
            ['lightbulb', 'Holistic development'], ['map-pin', 'Classes in Sector 18, Noida'],
        ] as [$ic, $label]): ?><li><?= icon($ic, 'h-5 w-5') ?><?= e($label) ?></li><?php endforeach; ?>
      </ul>
    </div>
    <div class="grid gap-6 sm:grid-cols-2 lg:col-span-7">
      <div class="pg-panel" id="careers">
        <h3>Placement assistance</h3>
        <p>Career guidance, CV and interview preparation, and help applying to recruiters. It is support, not a job guarantee.</p>
        <?php if (is_file(__DIR__ . '/placement.php')): ?><a href="<?= e(site_url('placement')) ?>" class="link-arrow">How placement assistance works<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
      </div>
      <div class="pg-panel">
        <h3>Scholarships</h3>
        <p><?= e(sa_scholarship_statement()) ?>.</p>
        <a href="<?= e(site_url('admissions') . '#scholarships') ?>" class="link-arrow">Scholarship details<?= icon('arrow-right', 'h-4 w-4') ?></a>
      </div>
    </div>
  </div>
  <?php if ($recruiters): ?><div class="mt-12"><?= logo_marquee($recruiters, ['rows' => 1, 'ariaLabel' => 'Recruiter companies']) ?></div><?php endif; ?>
<?= section_close() ?>

<!-- FAQs -->
<?= section_open(['id' => 'faq']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">Questions about our programs</h2>
      <p class="section-lead">Not answered here? Our counsellors are a call away.</p>
      <div class="mt-6 flex flex-wrap gap-3">
        <a href="tel:<?= e(preg_replace('/\s+/', '', $phone)) ?>" class="btn btn-outline"><?= icon('phone', 'h-4 w-4') ?><?= e($phone) ?></a>
      </div>
      <p class="mt-4"><a href="#enquire" class="link-arrow">Or request a call back</a></p>
    </div>
    <div class="lg:col-span-8"><?= faq_accordion(sa_plain_faqs($faqs), ['mode' => 'single', 'defaultOpen' => -1]) ?></div>
  </div>
<?= section_close() ?>

<?php site_footer([
    'cta_title' => 'Start your academic journey at GIMT',
    'cta_text' => sa_admission_window() . '. Application fee ' . sa_application_fee() . '.',
    'cta_primary' => ['label' => 'Apply Now', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Download brochure', 'url' => '/' . sa_brochure_path(), 'icon' => 'download'],
]);
