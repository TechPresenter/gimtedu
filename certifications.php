<?php
/**
 * Certificate courses (/certifications) — hero, course explorer (ProgramExplorer island: group chips + search + count,
 * ?group= / ?q= deep links, 8 courses first, ?all=1 = all) beside a counselling sidebar, how certification works, why
 * GIMT + certificate verification, FAQs, CTA. Courses = active website programs of level Certificate, grouped by
 * site_cert_groups() (programs.category).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/certifications.php';

$courses = site_cert_programs();
$groups = site_cert_groups();
$initial = (string) ($_GET['group'] ?? '');
$initial = isset($groups[$initial]) ? $initial : 'all';
$byGroup = cert_by_group($courses);
$n = count($courses);

// duration range in months ("1–6 months") from the duration labels / years
$months = array_filter(array_map(fn ($p) => preg_match('/(\d+)\s*month/i', (string) $p['duration_label'], $m) ? (int) $m[1] : (int) round((float) $p['duration_years'] * 12), $courses));
$range = $months ? (min($months) === max($months) ? min($months) . ' month' . (min($months) === 1 ? '' : 's') : min($months) . '–' . max($months) . ' months') : '';
$fees = array_filter(array_map(fn ($p) => (float) $p['fee_per_year'], $courses));
$verifyUrl = is_file(__DIR__ . '/verify-certificate.php') ? site_url('verify-certificate') : '';

$faqs = [
    ['q' => 'Who can join a certificate course at GIMT?', 'a' => 'Most courses are open to anyone who has passed Class 10 — school and college students, graduates and working professionals. A few courses ask for Class 12 or a degree; the exact eligibility is listed on each course page.'],
    ['q' => 'How long are the courses?', 'a' => ($range !== '' ? 'Courses run for ' . $range . '. ' : '') . 'Each course is divided into short modules and ends with a practical project or assessment. The duration and modules are listed on every course page.'],
    ['q' => 'What are the fees?', 'a' => $fees ? 'Published course fees range from ' . money(min($fees)) . ' to ' . money(max($fees)) . ' per course. For courses without a published fee, our counsellors share the current fee when you enquire.' : 'Our counsellors share the current course fee when you enquire. Request a call back using the form on this page.'],
    ['q' => 'Will I get a certificate?', 'a' => 'Yes. When you complete the modules and the final assessment you receive a GIMT course completion certificate with a unique certificate number and QR code' . ($verifyUrl !== '' ? ' that anyone — for example an employer — can check at ' . absolute_url('verify-certificate') : '') . '.'],
    ['q' => 'Can I take more than one course?', 'a' => 'Yes. Many learners combine courses, for example MS Office with Spoken English, or AI Tools with Advanced Excel. Our counsellors help you choose the right combination for your goals.'],
    ['q' => 'How do I enrol?', 'a' => 'Open the course you like and click Apply Now: fill the online form, upload your documents and pay the ' . sa_application_fee() . ' application (registration) fee. ' . sa_admission_window() . '. You can also request a free call back with the form on this page, or call ' . setting('phone', '+91 9955446477') . '.'],
];

$heroImg = 'assets/images/site/students-atrium.jpg';
site_header([
    'title' => site_fit_title(['Certificate Courses — Computer, Management, Soft Skills & AI', 'Certificate Courses at GIMT Noida', 'Certificate Courses']),
    'description' => site_meta_description('Explore ' . $n . ' short certificate courses at GIMT Noida in management & business, computers & technology, communication and soft skills, AI and career preparation' . ($range !== '' ? ' — ' . $range . ' each' : '') . ', with a QR-verifiable course completion certificate.'),
    'active' => 'programs',
    'seo' => ['route', '/certifications'],
    'image' => $heroImg,
    'preload' => [asset($heroImg)],
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld([['Home', ''], ['Programs', 'programs'], ['Certificate Courses', null]]),
        sa_seo_schema_has('ItemList', 'route', null, '/certifications') ? null : seo_ld_course_list($courses, 'Certificate courses at ' . institute_name()),
        sa_seo_schema_has('FAQPage', 'route', null, '/certifications') ? null : seo_ld_faq($faqs),
    ])),
]);

page_hero('Certificate courses', 'Practical skills for study, work and career', ['Programs' => '/programs', 'Certificate courses'], $heroImg,
    'Short courses in management, computers, communication, AI and career skills. Open to students, graduates and working professionals.',
    array_values(array_filter([
        ['icon' => 'badge-check', 'label' => $n . ' courses'],
        $range !== '' ? ['icon' => 'clock', 'label' => $range] : null,
        ['icon' => 'layers', 'label' => 'Final project'],
        ['icon' => 'qr-code', 'label' => 'Certificate with QR code'],
    ])),
    ['image_alt' => 'Students discussing their work around a laptop', 'actions' => button_link('Find your course', '#courses', 'explore', ['icon' => 'arrow-down']) . button_link('Talk to a counsellor', '#enquire', 'outline')]);
$phone = (string) setting('phone', '+91 9955446477');
?>

<!-- Course explorer + counselling sidebar -->
<?= section_open(['id' => 'courses', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-x-10 gap-y-12 lg:grid-cols-[minmax(0,1fr)_320px] xl:grid-cols-[minmax(0,1fr)_340px]">
    <div class="min-w-0">
      <?php if ($courses): ?>
        <?= section_heading('Find your course', 'Pick a group or search by skill.' . (count($fees) < $n ? ' For courses without a fee shown, ask our counsellors for the current fee.' : '')) ?>
        <div class="pg-cards"><?= cert_explorer($courses, $initial, isset($_GET['all']) ? 0 : 8) ?></div>
      <?php else: ?>
        <div class="empty-state rounded-2xl border border-dashed border-slate-200 bg-white">
          <span class="empty-state-icon"><?= icon('badge-check', 'h-6 w-6') ?></span>
          <p class="mt-3 font-semibold text-brand-900">Certificate courses for the new session are being updated.</p>
          <p class="mt-1 text-[15px] text-slate-600">Request a call back and we will share the complete list with you.</p>
        </div>
      <?php endif; ?>
    </div>
    <aside aria-label="Course counselling">
      <div class="space-y-6 lg:sticky lg:top-24">
        <?= sa_counselling_form(['source' => 'certifications-page', 'title' => 'Not sure which course?', 'select_label' => 'Course', 'select_placeholder' => 'Select a course', 'options' => site_program_select_options($courses)]) ?>
        <?= sa_sidebar_cards('your certificate courses') ?>
      </div>
    </aside>
  </div>
<?= section_close() ?>

<!-- How certification works -->
<?= section_open(['id' => 'how-it-works', 'bg' => 'light']) ?>
  <?= section_heading('How certification works', 'From choosing a course to a certificate that employers can verify.') ?>
  <?= progress_steps([
      ['title' => 'Choose a course', 'text' => 'Compare courses by group, duration and eligibility, or talk to a counsellor.', 'icon' => 'search'],
      ['title' => 'Enrol', 'text' => 'Apply online or at the campus. Our team confirms your start date.', 'icon' => 'clipboard-check'],
      ['title' => 'Learn and practise', 'text' => 'Module-wise sessions with practical exercises in every module.', 'icon' => 'presentation'],
      ['title' => 'Assessment', 'text' => 'A final project or test shows what you have learned.', 'icon' => 'file-check'],
      ['title' => 'Get certified', 'text' => 'Receive a GIMT certificate with a unique number and QR code.', 'icon' => 'award'],
  ]) ?>
<?= section_close() ?>

<!-- Why GIMT + verify a certificate -->
<?= section_open(['id' => 'why']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Why learn with GIMT?</h2>
      <p class="section-lead">Short courses, taught with the same care as our degree programs.</p>
    </div>
    <dl class="facts lg:col-span-7">
      <div><dt>Teachers</dt><dd>GIMT faculty and trainers, the institute’s own teachers</dd></div>
      <div><dt>Curriculum</dt><dd>Clear modules, each with practical work</dd></div>
      <div><dt>Career guidance</dt><dd>Help with your CV, interviews and next steps</dd></div>
      <div><dt>Certificate</dt><dd>Unique number and QR code on every certificate<?php if ($verifyUrl !== ''): ?>, so employers and institutions can check it online. <a href="<?= e($verifyUrl) ?>" class="link-arrow">Verify a certificate<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?></dd></div>
    </dl>
  </div>
<?= section_close() ?>

<!-- FAQs -->
<?= section_open(['id' => 'faq', 'bg' => 'light', 'class' => '!pb-0']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">Questions about certificate courses</h2>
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
    'cta_title' => 'Learn a new skill at GIMT',
    'cta_text' => 'Short certificate courses for students, graduates and working professionals.',
    'cta_primary' => ['label' => 'Apply Now', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore degree programs', 'url' => '/programs#find', 'icon' => 'graduation-cap'],
    'cta_image' => 'assets/images/site/facility-classroom.jpg',
]);
