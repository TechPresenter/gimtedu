<?php
/**
 * Placements (/placement) — the placement record of a season (placement %, students placed, highest / average / median
 * CTC, hiring companies) with a season selector (?season=2025-26), results by department and salary band, recent offers
 * (first name + initial · program · company · CTC), recruiters, training sessions, the placement process, success
 * stories and the "Hire from GIMT" recruiter enquiry.
 *
 * Data: placement_offers / placement_drives / placement_applications (via placement_dashboard(), cached — see
 * includes/partials/public_career.php), companies (is_recruiter), placement_trainings (+ participants),
 * alumni_success_stories + testimonials, CMS route page "placement" (subtitle, excerpt, banner). Nothing is invented:
 * a section without data is left out; one line under the process says that figures are published once recorded.
 * Recruiter enquiries post to /api/public/contact as enquiry_type=placement (Admin › Contact Messages, "Placement").
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/public_career.php';

$cms = pc_cms_page('placement');
$seasons = pc_placement_seasons();
$default = pc_default_season($seasons);
$season = $default;
$requested = trim((string) ($_GET['season'] ?? ''));
foreach ($seasons as $s) {
    if ($requested !== '' && $s['name'] === $requested) {
        $season = $s;
    }
}
$filtered = $season && $default && $season['id'] !== $default['id'];
$stats = $season ? pc_placement_stats($season) : [];
$offers = $season ? pc_recent_offers($season, 8) : [];
$recruiters = pc_recruiters(30);
$training = pc_training_overview();
$stories = pc_success_stories(6);
$seasonName = $season['name'] ?? '';
[$heroImage] = pc_hero_images(($cms['banner_image'] ?? '') ?: 'assets/images/site/placement-student.jpg', 'assets/images/site/students-laptop.jpg');
require_once __DIR__ . '/includes/partials/site_academic.php';
// placement ASSISTANCE wording (owner decision 2026-11-17) unless the CMS page has its own excerpt
$heroText = ($cms['excerpt'] ?? '') ?: sa_placement_statement();
$seasonUrl = fn (array $s) => site_url('placement' . ($default && $s['id'] === $default['id'] ? '' : '?season=' . rawurlencode($s['name']))) . '#record';

$hasRecord = $stats && $stats['offers'] > 0;
$hasTraining = $training['completed'] || $training['upcoming'] || $training['recent'];
$header = [
    'title' => !empty($stats['offers']) ? 'Placements ' . ($seasonName !== '' ? $seasonName . ' ' : '') . '— Statistics, Recruiters & Training' : 'Placement Assistance — Career Guidance, CV & Interview Prep',
    // the description promises only what the page shows: the record when offers exist, else the assistance on offer
    'description' => !empty($stats['offers'])
        ? 'GIMT placement record' . ($seasonName !== '' ? ' for ' . $seasonName : '') . ': placement rate, highest, average and median packages, department-wise results, recruiters, training and mock tests, and how to hire from GIMT.'
        : 'Placement assistance at GIMT Noida: career guidance, CV and interview preparation, and help applying to recruiters. Support, not a job guarantee. Recruiters can hire from GIMT.',
    'active' => 'placement',
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    'schema' => [pc_breadcrumb_ld([['Home', ''], ['Placements', 'placement']])],
];
if ($filtered) {
    // A non-default season is a filtered view: own title, not indexed, links followed.
    $header += ['robots' => 'noindex,follow', 'canonical' => absolute_url('placement?season=' . rawurlencode($seasonName))];
} else {
    $header += ['seo' => ['route', '/placement'], 'canonical' => absolute_url('placement')];
}
site_header($header);

page_hero('Placements at GIMT', ($cms['subtitle'] ?? '') ?: 'Building Careers, Not Just Résumés', ['Placements'], $heroImage, $heroText, [], [
    'eyebrow' => 'Training & Placement Cell', 'highlight' => 'Placements', 'image_alt' => 'GIMT students preparing together for placement season',
    'actions' => button_link('Apply for Admission', '/apply', 'apply') . button_link('Hire from GIMT', '#hire', 'brochure'),
]);

// sections alternate white / warm, whichever of them have data
$n = 0;
$bg = function () use (&$n): string {
    return $n++ % 2 ? 'light' : 'white';
};
?>

<?= pc_page_nav(array_filter([
    'record' => $hasRecord ? 'Placement record' : null,
    'offers' => $offers ? 'Recent offers' : null,
    'recruiters' => $recruiters['items'] ? 'Recruiters' : null,
    'training' => $hasTraining ? 'Training' : null,
    'process' => 'Placement process',
    'stories' => $stories ? 'Success stories' : null,
    'hire' => 'Hire from GIMT',
])) ?>

<?php if ($hasRecord): ?>
<!-- Placement record of the selected season: figures, departments, salary bands -->
<?= section_open(['id' => 'record', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?php
  $seasonNav = '';
  if (count($seasons) > 1) {
      $seasonNav = '<nav aria-label="Placement season"><ul class="flex flex-wrap gap-2">';
      foreach ($seasons as $s) {
          $on = $s['id'] === $season['id'];
          $seasonNav .= '<li><a href="' . e($seasonUrl($s)) . '" class="chip' . ($on ? ' chip-active' : '') . '"' . ($on ? ' aria-current="true"' : '') . '>' . e($s['name']) . ($s['completed'] ? '' : ' (in progress)') . '</a></li>';
      }
      $seasonNav .= '</ul></nav>';
  }
  ?>
  <?= section_heading('Placement record ' . $seasonName, $season['completed']
      ? 'Offers made between ' . format_date($season['start_date'], 'M Y') . ' and ' . format_date($season['end_date'], 'M Y') . ', from the records of the placement cell.'
      : 'Season in progress, updated as new offers are recorded.', '', 'left', $seasonNav) ?>
  <?php
  $tiles = [];
  if ($stats['percent'] !== null) {
      $tiles[] = pc_stat($stats['percent'], 'Placement rate', ['suffix' => '%', 'decimals' => fmod($stats['percent'], 1.0) ? 1 : 0, 'note' => $stats['placed'] . ' of ' . $stats['eligible'] . ' eligible students']);
  }
  $tiles[] = pc_stat($stats['placed'], 'Students placed', ['note' => $stats['offers'] . ' offer' . ($stats['offers'] === 1 ? '' : 's') . ' in total']);
  if ($stats['hiring']) {
      $tiles[] = pc_stat($stats['hiring'], 'Hiring companies', ['note' => $stats['visited'] ? $stats['visited'] . ' companies held drives' : '']);
  }
  foreach (['highest' => ['Highest package', 'Annual CTC'], 'average' => ['Average package', 'Across all offers'], 'median' => ['Median package', 'Half of the offers at or above']] as $key => [$label, $note]) {
      if ($stats[$key] !== null) {
          $tiles[] = pc_stat($stats[$key], $label, ['prefix' => '₹', 'unit' => 'LPA', 'note' => $note]);
      }
  }
  ?>
  <?= pc_stats($tiles) ?>

  <div id="analytics" class="cn-sec mt-12 grid gap-x-12 gap-y-10 lg:grid-cols-12">
    <?php if ($stats['departments']): ?>
    <div class="min-w-0 lg:col-span-8">
      <h3 class="cn-title">Results by department</h3>
      <div class="table-wrap mt-4">
        <table class="dir-table cn-compact">
          <thead><tr><th scope="col">Department</th><th scope="col">Placed</th><th scope="col">Rate</th><th scope="col">Average</th><th scope="col">Highest</th></tr></thead>
          <tbody>
            <?php foreach ($stats['departments'] as $d): ?>
              <tr><td data-label="Department"><?= e($d['name']) ?></td><td data-label="Placed"><?= (int) $d['placed'] ?> of <?= (int) $d['eligible'] ?></td><td data-label="Rate"><?= e(pc_num($d['percent'], 1)) ?>%</td>
                <td data-label="Average"><?= $d['average'] !== null ? e(pc_lpa($d['average'])) : '—' ?></td><td data-label="Highest"><?= $d['highest'] !== null ? e(pc_lpa($d['highest'])) : '—' ?></td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
    <?php if ($stats['distribution']): $maxBand = max(1, ...array_map(fn ($b) => $b['count'], $stats['distribution'])); ?>
    <div class="<?= $stats['departments'] ? 'lg:col-span-4' : 'lg:col-span-8' ?>">
      <h3 class="cn-title">Offers by package (LPA)</h3>
      <ul class="cn-bars mt-4">
        <?php foreach ($stats['distribution'] as $b): ?>
          <li><span><?= e($b['label']) ?></span><span class="cn-bar" aria-hidden="true"><span style="width:<?= e((string) round($b['count'] / $maxBand * 100, 2)) ?>%"></span></span><span class="cn-bar-value"><?= (int) $b['count'] ?><span class="sr-only"> offers</span></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
  <p class="cn-note mt-8 max-w-4xl"><?php if ($stats['percent'] !== null): ?>Placement rate: students with at least one valid offer (offered, accepted or joined), divided by students eligible for at least one campus drive of the season. <?php endif; ?>Packages are annual CTC in lakh rupees per annum (LPA).</p>
<?= section_close() ?>
<?php endif; ?>

<?php if ($offers): ?>
<!-- Recent offers -->
<?= section_open(['id' => 'offers', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Recent offers', 'Students are shown by first name and last initial only.', '') ?>
  <div class="table-wrap">
    <table class="dir-table cn-compact cn-offers">
      <thead><tr><th scope="col">Student</th><th scope="col">Program</th><th scope="col">Company</th><th scope="col">Package</th></tr></thead>
      <tbody>
        <?php foreach ($offers as $o): ?>
          <tr><td><?= e($o['who']) ?></td><td<?= $o['program'] === '' ? ' class="cn-none"' : '' ?>><?= e($o['program'] ?: '—') ?></td><td><?= e($o['company']) ?></td><td><?= e(pc_lpa($o['ctc'])) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php if ($recruiters['items']): ?>
<!-- Recruiters -->
<?= section_open(['id' => 'recruiters', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Recruiters', $recruiters['total'] . ($recruiters['total'] === 1 ? ' company recruits' : ' companies recruit') . ' from GIMT' . ($recruiters['all_time_hiring'] ? '; ' . $recruiters['all_time_hiring'] . ' of them ' . ($recruiters['all_time_hiring'] === 1 ? 'has' : 'have') . ' made offers to our students' : '') . '.', '') ?>
  <?php // columns on desktop: the first of 5, 4, 6 and 3 that fills every row, else 5
  $cn = count($recruiters['items']);
  $cCols = current(array_filter([5, 4, 6, 3], fn ($k) => $cn % $k === 0)) ?: ($cn < 5 ? 4 : 5); ?>
  <ul class="cn-companies" style="--cols:<?= $cCols ?>">
    <?php foreach ($recruiters['items'] as $c): ?><?= pc_company_tile($c) ?><?php endforeach; ?>
  </ul>
  <p class="cn-note mt-5">Company names and logos are trademarks of their respective owners and are shown to identify organisations that recruit GIMT students.</p>
<?= section_close() ?>
<?php endif; ?>

<?php if ($hasTraining): ?>
<!-- Training + mock tests -->
<?= section_open(['id' => 'training', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?php
  $tKinds = array_unique(array_merge(array_keys($training['by_type']), array_column($training['upcoming'], 'type'), array_column($training['recent'], 'type')));
  $tLabels = array_values(array_map(fn ($m) => $m[3], array_intersect_key(pc_training_types(), array_flip($tKinds))));
  $tLead = $tLabels ? ucfirst(count($tLabels) > 1 ? implode(', ', array_slice($tLabels, 0, -1)) . ' and ' . end($tLabels) : $tLabels[0]) . ' through the year.' : '';
  $tTiles = [];
  if ($training['completed']) {
      $tTiles[] = pc_stat($training['completed'], 'Sessions completed', ['note' => 'This academic year']);
  }
  if ($training['hours'] > 0) {
      $tTiles[] = pc_stat(round($training['hours']), 'Hours of training', ['note' => 'Completed sessions']);
  }
  if ($training['students']) {
      $tTiles[] = pc_stat($training['students'], 'Students trained', ['note' => $training['attendances'] . ' attendances']);
  }
  if ($mocks = ($training['by_type']['mock_test'] ?? 0) + ($training['by_type']['mock_interview'] ?? 0)) {
      $tTiles[] = pc_stat($mocks, 'Mock tests and interviews', ['note' => 'Completed this year']);
  }
  $tLists = array_filter(['Coming up' => $training['upcoming'], 'Recently completed' => $training['recent']]);
  ?>
  <?= section_heading('Training and mock tests', $tLead, '') ?>
  <?= pc_stats($tTiles) ?>
  <?php if ($tLists): ?>
    <div class="<?= $tTiles ? 'mt-10 ' : '' ?>grid gap-x-12 gap-y-10 lg:grid-cols-2">
      <?php foreach ($tLists as $label => $rows): ?>
        <div class="<?= count($tLists) === 1 ? 'lg:col-span-2' : '' ?>"><h3 class="cn-title"><?= e($label) ?></h3>
          <ul class="cn-rows mt-4"><?php foreach ($rows as $t): ?><?= pc_training_card($t) ?><?php endforeach; ?></ul></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?= section_close() ?>
<?php endif; ?>

<!-- Placement process -->
<?= section_open(['id' => 'process', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('How campus placement works', 'The Training & Placement Cell supports students at every step, from the first training session to the joining date.', '') ?>
  <ol class="numlist is-three">
    <?php foreach ([
        ['Pre-placement training', 'Aptitude, communication and domain sessions, mock tests and mock interviews.'],
        ['Registration and eligibility', 'Students register for drives. Eligibility is checked by program, batch, CGPA and backlogs.'],
        ['Shortlisting', 'Recruiters shortlist registered students for their selection rounds.'],
        ['Selection rounds', 'Aptitude tests, technical or case rounds and HR interviews, as set by each recruiter.'],
        ['Offer and acceptance', 'Offer letters are issued through the placement cell. Students accept or decline.'],
        ['Joining and alumni connect', 'Placed students join their recruiter and stay connected through the alumni network.'],
    ] as [$t, $d]): ?><li><h3><?= e($t) ?></h3><p><?= e($d) ?></p></li><?php endforeach; ?>
  </ol>
  <?php if (!$hasRecord): ?><p class="cn-note mt-8">Placement figures are published on this page once offers are recorded.</p><?php endif; ?>
<?= section_close() ?>

<?php if ($stories): ?>
<!-- Success stories -->
<?= section_open(['id' => 'stories', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Success stories', 'Graduates and students about their training and first jobs.', '', 'left',
      '<a href="' . e(site_url('alumni')) . '#stories" class="link-arrow">Meet our alumni' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <ul class="cn-stories<?= [1 => ' is-one', 2 => '', 4 => ''][count($stories)] ?? ' is-three' ?>">
    <?php foreach ($stories as $s): ?><?= pc_story_card($s) ?><?php endforeach; ?>
  </ul>
<?= section_close() ?>
<?php endif; ?>

<!-- Hire from GIMT (recruiter enquiry) -->
<?php
$levels = sa_level_counts();
$degrees = array_sum(array_map(fn ($k) => (int) ($levels[$k] ?? 0), ['UG', 'PG', 'Diploma']));
$phone = (string) setting('phone', '');
$mail = (string) setting('email', '');
?>
<?= section_open(['id' => 'hire', 'bg' => 'ink', 'class' => 'cn-sec']) ?>
  <div class="grid items-start gap-x-12 gap-y-10 lg:grid-cols-12">
    <div class="lg:col-span-5">
      <p class="eyebrow mb-3">For recruiters</p>
      <h2 class="section-title !text-white">Hire from GIMT</h2>
      <p class="section-lead !text-white/80">Hire interns and graduates<?= $degrees ? ' from our ' . $degrees . ' degree and diploma programs' : '' ?> with the Training &amp; Placement Cell.</p>
      <ul class="cn-hire mt-6">
        <?php foreach ([
            ['building-2', 'Campus, virtual or pool drives', 'We coordinate venue, registrations and schedules.'],
            ['list-checks', 'Targeted shortlists', 'Filter candidates by program, batch, CGPA and backlogs.'],
            ['briefcase-business', 'Internships and full-time roles', 'Internships, internships with PPO and full-time jobs.'],
            ['handshake', 'One point of contact', 'From the job description to offers and joining.'],
        ] as [$ic, $t, $txt]): ?>
          <li><?= icon($ic) ?><div><h3><?= e($t) ?></h3><p><?= e($txt) ?></p></div></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($phone !== '' || $mail !== ''): ?>
        <p class="cn-hire-contact">
          <?php if ($phone !== ''): ?><a href="<?= e(site_tel($phone)) ?>"><?= icon('phone', 'h-4 w-4') ?><?= e($phone) ?></a><?php endif; ?>
          <?php if ($mail !== ''): ?><a href="mailto:<?= e($mail) ?>"><?= icon('mail', 'h-4 w-4') ?><?= e($mail) ?></a><?php endif; ?>
        </p>
      <?php endif; ?>
    </div>
    <div class="lg:col-span-7">
      <?= enquiry_form([
          'endpoint' => base_url('api/public/contact'), 'theme' => 'light', 'id' => 'message',
          'title' => 'Recruiter enquiry', 'subtitle' => 'Tell us whom you want to hire. The placement cell will contact you.',
          'submitLabel' => 'Send Hiring Enquiry', 'successTitle' => 'Thank you!',
          'successMessage' => 'Your enquiry has reached the GIMT Training & Placement Cell. We will get back to you shortly.',
          'hidden' => ['enquiry_type' => 'placement', 'source' => 'recruiter', 'form' => 'recruiter'],
          'consent' => 'I agree to be contacted by the GIMT Training & Placement Cell about this enquiry.',
          'consentError' => 'Please tick the box to agree to be contacted.',
          'fields' => [
              ['name' => 'name', 'label' => 'Your Name', 'required' => true, 'col' => 'half', 'maxLength' => 150, 'autocomplete' => 'name'],
              ['name' => 'subject', 'label' => 'Company / Organisation', 'required' => true, 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'organization'],
              ['name' => 'email', 'label' => 'Work Email', 'type' => 'email', 'required' => true, 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'email'],
              ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'col' => 'half', 'maxLength' => 20, 'autocomplete' => 'tel'],
              home_state_field(['label' => 'State']), // of the company: the same field as on the other contact forms
              ['name' => 'message', 'label' => 'Hiring requirement', 'type' => 'textarea', 'required' => true, 'minLength' => 10, 'maxLength' => 2000, 'rows' => 4,
               'placeholder' => 'Roles, number of positions, location, internship or full-time, preferred timeline'],
          ],
      ]) ?>
    </div>
  </div>
<?= section_close() ?>

<!-- Related -->
<?= section_open(['id' => 'explore', 'padding' => 'tight', 'label' => 'Related pages']) ?>
  <ul class="linklist cn-links3">
    <?php foreach ([
        ['Alumni network', 'Join the network, mentor a student or share a job opening', '/alumni'],
        ['All programs', 'Degree, diploma and certificate programs with fees and eligibility', '/programs'],
        ['Ask the placement cell', 'Questions about internships, drives or training', '/contact?type=placement#message'],
    ] as [$label, $text, $href]): ?><li><a href="<?= e(cms_link($href)) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($label) ?></span><span class="linklist-text"><?= e($text) ?></span></span><?= icon('arrow-right') ?></a></li><?php endforeach; ?>
  </ul>
<?= section_close() ?>

<?php site_footer([
    'cta_title' => 'Start your career journey at GIMT',
    'cta_text' => 'Apply online, or compare programs, eligibility and fees first.',
    'cta_highlight' => 'Career',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Courses', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
