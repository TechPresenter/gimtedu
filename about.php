<?php
/**
 * About GIMT (/about) — "GIMT at a glance" (definition + facts table), story + live figures, vision/mission/values, departments,
 * why GIMT (links to the page that shows each point), campus photo tiles (GalleryLightbox), approvals & affiliations, CTA.
 * Content: CMS page "about" (subtitle, banner, rich text) and "leadership" (people blocks) when published; settings
 * vision / mission / core_values / student_satisfaction; live counts from students, faculty, programs, departments.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';

$cms = sa_cms_page('about');
$counts = sa_counts();
$departments = sa_departments();
$heroImage = $cms['banner_image'] ?? null ?: 'assets/images/site/students-atrium.jpg';
$story = sa_page_html($cms);
$tour = trim((string) setting('campus_tour_video_url', ''));
// no founding year anywhere unless Settings has one (owner decision 2026-11-17: "Founded in 2008" was wrong)
$established = $counts['established'];
$satisfaction = $counts['satisfaction'];
$facts = sa_institute_facts();
$session = (string) (sa_session()['name'] ?? '');
// departments with their programs (links: department landing pages, /certifications or the single program)
$deptList = array_values(array_filter($departments, fn ($d) => !empty($d['programs'])));

$campusTiles = [
    // neutral facilities only (owner decision 2026-11-17: no hostels, sports grounds or green-campus claims)
    ['src' => asset('assets/images/site/facility-classroom.jpg'), 'alt' => 'Classroom with rows of desks, whiteboards and a display screen', 'caption' => 'Classrooms'],
    ['src' => asset('assets/images/site/facility-labs.jpg'), 'alt' => 'Students working in the computer lab', 'caption' => 'Computer Lab'],
    ['src' => asset('assets/images/site/facility-library.jpg'), 'alt' => 'Library with book stacks and reading tables', 'caption' => 'Library'],
];
// every point links to the page that shows it (title, text, url)
$why = [
    ['Industry-relevant curriculum', 'Practical learning through project work and lab courses', '/academics'],
    ['Faculty mentorship', 'Guidance and student support during the program', '/faculty'],
    ['Merit scholarships', 'Up to 50% of the tuition fee', '/admissions#fees'],
    ['Career guidance and placement assistance', 'CV and interview preparation, and help applying to recruiters', '/placement'],
];
// live figures (a figure of 0, e.g. no students recorded yet, is never shown): 3 in one row, or 4 as 2 x 2
$lc = sa_level_counts();
$figures = array_values(array_filter([
    $counts['students'] > 0 ? [sa_round_label($counts['students']), 'Students'] : null,
    $counts['faculty'] > 0 ? [sa_round_label($counts['faculty']), 'Faculty members'] : null,
    $satisfaction !== null ? [sa_num((float) $satisfaction) . '%', 'Student satisfaction'] : null,
    $lc['UG'] + $lc['PG'] + $lc['Diploma'] > 0 ? [$lc['UG'] + $lc['PG'] + $lc['Diploma'], 'Degree and diploma programs'] : null,
    $lc['Certificate'] > 0 ? [$lc['Certificate'], 'Certificate courses'] : null,
    $counts['departments'] > 0 ? [(int) $counts['departments'], 'Departments'] : null,
]));
$figures = array_slice($figures, 0, count($figures) >= 4 ? 4 : 3);

$heroText = $cms['excerpt'] ?? '' ?: 'Global Institute of Management & Technology (GIMT) is committed to providing high-quality, industry-oriented education with a focus on innovation, research and holistic development.';
site_header([
    'title' => 'About Us — Our Story, Vision & Mission',
    'description' => site_meta_description('About ' . institute_name() . ' (' . setting('institute_short_name', 'GIMT') . '), ' . setting('city', 'Noida') . ': ' . sa_offer_text() . '. Vision, mission, departments and why students choose GIMT.'),
    'active' => 'about',
    'seo' => ['route', '/about'],
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    // AboutPage about the site organisation (@id: name, founding year, address, logo and profiles live on that entity)
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld([['Home', ''], ['About Us', null]]),
        sa_seo_schema_has('AboutPage', 'route', null, '/about') ? null : ['@context' => 'https://schema.org', '@type' => 'AboutPage', 'name' => 'About ' . setting('institute_short_name', 'GIMT'),
            'url' => absolute_url('about'), 'mainEntity' => seo_ld_org_ref()],
    ])),
]);

page_hero('About GIMT', $cms['subtitle'] ?? '' ?: 'Empowering Minds. Shaping Futures.', ['About Us'], $heroImage, $heroText, [], [
    // the banner comes from the CMS page: the alt text names the institute and claims nothing about the building
    'image_alt' => !empty($cms['banner_image']) ? 'Global Institute of Management & Technology' : 'Students talking around a table in a bright atrium',
    'actions' => button_link('Explore Programs', '/programs', 'explore') . button_link('Contact Us', '/contact', 'outline'),
]);
?>

<!-- GIMT at a glance (definitional facts from Settings + active programs + the owner's admission decisions) -->
<?= section_open(['id' => 'at-a-glance']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <p class="eyebrow mb-3">The institute</p>
      <h2 class="section-title"><?= e($facts['short']) ?> at a glance</h2>
      <p class="section-lead"><?= e(sa_definition_text()) ?></p>
    </div>
    <dl class="facts inst-facts lg:col-span-7">
      <div><dt>Admissions<?= $session !== '' ? ' ' . e($session) : '' ?></dt><dd><?= e(sa_admission_window()) ?></dd></div>
      <div><dt>Application fee</dt><dd><?= e(sa_application_fee()) ?> (registration)</dd></div>
      <div><dt>Scholarships</dt><dd><?= e(sa_scholarship_statement()) ?></dd></div>
      <?php if ($facts['phone'] !== '' || $facts['email'] !== ''): ?>
      <div><dt>Admissions team</dt><dd>
        <?php if ($facts['phone'] !== ''): ?><a href="<?= e(site_tel($facts['phone'])) ?>"><?= e($facts['phone']) ?></a><?php endif; ?>
        <?php if ($facts['email'] !== ''): ?><a href="mailto:<?= e($facts['email']) ?>"><?= e($facts['email']) ?></a><?php endif; ?>
        <?php if ($facts['hours'] !== ''): ?><span><?= e($facts['hours']) ?></span><?php endif; ?>
      </dd></div>
      <?php endif; ?>
    </dl>
  </div>
<?= section_close() ?>

<!-- Our story + live figures -->
<?= section_open(['id' => 'story']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-7">
      <p class="eyebrow mb-3">Our story</p>
      <h2 class="section-title">A journey towards excellence</h2>
      <?php if ($story !== ''): ?>
        <div class="prose-site mt-4 max-w-none text-slate-600"><?= $story ?></div>
      <?php else: ?>
        <p class="section-lead">GIMT offers <?= e(sa_offer_text()) ?>. We combine academic rigour and practical learning to prepare our students for their careers.</p>
        <p class="mt-3 text-slate-600"><?= $counts['students'] ? e(number_format($counts['students'])) . ' students learn' : 'Students learn' ?> across <?= (int) $counts['programs'] ?> programs in <?= (int) $counts['departments'] ?> departments<?= $counts['faculty'] ? ', mentored by ' . (int) $counts['faculty'] . ' faculty members' . ($counts['phd'] ? ' — ' . (int) $counts['phd'] . ' of them doctorates' : '') : '' ?>.</p>
      <?php endif; ?>
      <?php if ($established): ?><p class="mt-4 font-semibold text-brand-900">Since <?= (int) $established ?></p><?php endif; ?>
    </div>
    <div class="lg:col-span-5">
      <img src="<?= e(asset('assets/images/site/students-laptop.jpg')) ?>" alt="Students working together on a laptop" loading="lazy" decoding="async"<?= seo_ld_img_dims('assets/images/site/students-laptop.jpg') ?> class="aspect-[4/3] w-full rounded-2xl object-cover">
      <?php if ($figures): ?>
      <dl class="inst-figures mt-6" style="--cols:<?= count($figures) === 4 ? 2 : count($figures) ?>">
        <?php foreach ($figures as [$value, $label]): ?><div><dt class="statline-label"><?= e($label) ?></dt><dd class="statline-value"><?= e((string) $value) ?></dd></div><?php endforeach; ?>
      </dl>
      <?php endif; ?>
    </div>
  </div>
<?= section_close() ?>

<!-- Vision / Mission / Values -->
<?= section_open(['id' => 'vision', 'bg' => 'light']) ?>
  <?= section_heading('Vision, mission and values', '', 'What we stand for', 'left', '<a href="' . e(site_url('vision-mission')) . '" class="link-arrow">Vision and mission in full' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="inst-columns">
    <?php foreach (sa_vision_mission() as $vm): ?>
      <article id="<?= e($vm['id'] === 'vision' ? 'our-vision' : $vm['id']) ?>">
        <h3><?= e($vm['title']) ?></h3>
        <p><?= e($vm['text']) ?></p>
      </article>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>

<?php if ($deptList): ?>
<!-- Departments (replaces the founding-year timeline — owner decision 2026-11-17) -->
<?= section_open(['id' => 'departments']) ?>
  <?= section_heading('Our departments', 'Choose a department to see its programs.', 'Academics', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">All programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <ul class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?php foreach ($deptList as $d):
        $names = array_map(fn ($p) => ($p['short_name'] ?? '') ?: $p['name'], $d['programs']);
        $text = sa_department_offer($d) . (count($names) > 4 ? ', for example ' . sa_join(array_slice($names, 0, 2)) : ': ' . sa_join($names)); ?>
      <li class="card card-hover group relative flex h-full gap-4 p-5">
        <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl tint-navy" aria-hidden="true"><?= icon(sa_department_icon($d), 'h-6 w-6') ?></span>
        <div class="min-w-0">
          <h3 class="font-display text-[17px] font-bold leading-snug text-brand-900"><?php if (!empty($d['url'])): ?><a href="<?= e($d['url']) ?>" class="stretched-link group-hover:text-accent-700"><?= e($d['name']) ?></a><?php else: ?><?= e($d['name']) ?><?php endif; ?></h3>
          <p class="mt-1 text-[14.5px] leading-relaxed text-slate-600"><?= e($text) ?></p>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>
<?php endif; ?>

<!-- Why GIMT -->
<?= section_open(['id' => 'why-gimt', 'bg' => 'light']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <?php // desktop only: on phones the campus photos follow right below ?>
    <div class="hidden lg:col-span-5 lg:block">
      <img src="<?= e(asset('assets/images/site/students-atrium.jpg')) ?>" alt="Students talking around a table in a bright atrium" loading="lazy" decoding="async"<?= seo_ld_img_dims('assets/images/site/students-atrium.jpg') ?> class="inst-fill w-full rounded-2xl object-cover">
    </div>
    <div class="lg:col-span-7">
      <p class="eyebrow mb-3">Why GIMT</p>
      <h2 class="section-title">Education that makes a difference</h2>
      <p class="section-lead">Academic knowledge and practical exposure together, with support for the step into your career.</p>
      <ul class="linklist inst-links mt-6">
        <?php foreach ($why as [$title, $text, $url]): ?>
          <li><a href="<?= e(cms_link($url)) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($title) ?></span><span class="linklist-text"><?= e($text) ?></span></span><?= icon('arrow-right') ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
<?= section_close() ?>

<!-- Our campus -->
<?= section_open(['id' => 'campus']) ?>
  <?php
  $campusLink = $tour !== ''
      ? '<a href="' . e($tour) . '" data-lightbox data-caption="GIMT Virtual Campus Tour" class="btn btn-explore">' . icon('circle-play', 'h-4 w-4') . 'Take a virtual tour</a>'
      : '<a href="' . e(site_url('campus')) . '" class="link-arrow">Explore our campus' . icon('arrow-right', 'h-4 w-4') . '</a>';
  $rooms = sa_join(array_filter([$counts['classrooms'] ? (int) $counts['classrooms'] . ' classrooms' : 'classrooms', $counts['labs'] ? (int) $counts['labs'] . ' labs' : 'a computer lab', 'a library']));
  ?>
  <?= section_heading('Where you will study', 'Classes are held at our centre in ' . setting('city', 'Noida') . ', with ' . $rooms . '.', 'Our campus', 'left', $campusLink) ?>
  <?= sa_gallery_grid($campusTiles, ['columns' => 3, 'ariaLabel' => 'GIMT campus facilities', 'class' => 'inst-tiles']) ?>
<?= section_close() ?>

<!-- Leadership: removed from the About page (owner request 2026-11-11); the leadership team is on /leadership -->

<!-- Approvals & affiliations (verified list from settings — the section is left out when none is entered) -->
<?php if ($approvals = sa_approvals()): ?>
<?= section_open(['id' => 'approvals', 'bg' => 'light']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <p class="eyebrow mb-3">Approvals &amp; affiliations</p>
      <h2 class="section-title">Recognised and trusted</h2>
      <p class="section-lead">GIMT’s programs are offered with the approvals and university affiliation listed here.</p>
      <?php if ($aff = trim((string) setting('affiliation', ''))): ?><p class="mt-4 font-semibold text-brand-900"><?= e($aff) ?></p><?php endif; ?>
    </div>
    <dl class="facts lg:col-span-7">
      <?php foreach ($approvals as $a): ?><div><dt><?= e($a['title']) ?></dt><dd><?= e($a['subtitle'] !== '' ? $a['subtitle'] : $a['title']) ?></dd></div><?php endforeach; ?>
    </dl>
  </div>
<?= section_close() ?>
<?php endif; ?>
<?php site_footer([
    'cta_title' => 'Ready to apply to GIMT?',
    'cta_text' => 'Compare the programs and their fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
