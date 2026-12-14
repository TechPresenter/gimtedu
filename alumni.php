<?php
/**
 * Alumni Network (/alumni) — the "Join the alumni network" registration form (EnquiryForm island → POST
 * /api/public/alumni-register → unverified alumni profile + alumni coordinator notification), mentorship and give-back
 * information (no payments online). Sections that depend on records are shown only when there are some: network numbers
 * and where alumni work (verified profiles, aggregates), success stories, alumni events, job openings (approved, open).
 *
 * Data: alumni, alumni_success_stories, alumni_events, alumni_jobs, alumni_mentorships, alumni_donations (counts only),
 * CMS route page "alumni" (subtitle, excerpt, banner). Helpers: includes/partials/public_career.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/public_career.php';
require_once APP_ROOT . '/app/services/alumni.php';
require_once APP_ROOT . '/app/services/seo_schema.php'; // seo_ld_org_ref(): organizer = the site organisation @id

$cms = pc_cms_page('alumni');
$stats = pc_alumni_stats();
$foot = pc_alumni_footprint();
$stories = pc_success_stories(9, false);
$events = pc_alumni_events(6);
$past = pc_alumni_past_events(3);
$jobs = pc_alumni_jobs(24);
$mentoring = pc_mentorship();
$giving = pc_giving();
$programOptions = pc_alumni_program_options();
[$minYear, $maxYear] = pc_alumni_year_range();
$officeEmail = (string) (setting('alumni_email', '') ?: setting('email', ''));
$heroImage = ($cms['banner_image'] ?? '') ?: 'assets/images/site/graduation.jpg';
$heroText = ($cms['excerpt'] ?? '') ?: 'Our alumni network connects GIMT graduates across industries for mentoring, jobs, events and giving back.';
$eventTypes = alumni_event_types();
$eventModes = alumni_event_modes();
$jobTypes = alumni_job_types();

// JSON-LD: breadcrumbs + upcoming alumni events.
$schema = [pc_breadcrumb_ld([['Home', ''], ['Alumni', 'alumni']])];
foreach ($events as $ev) {
    $online = $ev['mode'] === 'online';
    $place = ['@type' => 'Place', 'name' => (string) ($ev['venue'] ?: institute_name()), 'address' => ['@type' => 'PostalAddress', 'addressLocality' => setting('city', 'Noida'), 'addressCountry' => 'IN']];
    $virtual = ['@type' => 'VirtualLocation', 'url' => !empty($ev['registration_link']) && preg_match('#^https?://#', (string) $ev['registration_link']) ? (string) $ev['registration_link'] : absolute_url('alumni')];
    $schema[] = array_filter([
        '@context' => 'https://schema.org', '@type' => 'Event', 'name' => (string) $ev['title'],
        'startDate' => date('c', strtotime((string) $ev['event_date'])), 'endDate' => $ev['end_date'] ? date('c', strtotime((string) $ev['end_date'])) : null,
        'eventStatus' => 'https://schema.org/EventScheduled',
        'eventAttendanceMode' => 'https://schema.org/' . ($online ? 'OnlineEventAttendanceMode' : ($ev['mode'] === 'hybrid' ? 'MixedEventAttendanceMode' : 'OfflineEventAttendanceMode')),
        'location' => $online ? $virtual : ($ev['mode'] === 'hybrid' ? [$place, $virtual] : $place),
        'description' => $ev['description'] ? pc_plain((string) $ev['description'], 300) : null,
        'image' => pc_image_ok($ev['image']) && !preg_match('#^https?://#i', (string) $ev['image']) ? absolute_url(ltrim((string) $ev['image'], '/')) : null,
        'organizer' => seo_ld_org_ref(),
    ], fn ($v) => $v !== null);
}

site_header([
    'title' => 'Alumni Network — Stories, Events, Jobs & Mentoring',
    'description' => 'The GIMT alumni network: success stories, alumni events and reunions, job openings shared by alumni, the mentorship program, ways to give back, and how to join the network.',
    'active' => 'alumni',
    'seo' => ['route', '/alumni'],
    'canonical' => absolute_url('alumni'),
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    'schema' => $schema,
]);

page_hero('GIMT Alumni Network', ($cms['subtitle'] ?? '') ?: 'Once a GIMTian, Always a GIMTian', ['Alumni'], $heroImage, $heroText, [], [
    'highlight' => 'Alumni', 'image_alt' => 'GIMT graduates celebrating at convocation',
    'actions' => button_link('Join the Network', '#join', 'apply') . ($events ? button_link('Alumni Events', '#events', 'brochure') : ''),
]);

// sections alternate, whichever of them have data
$n = $stats['total'] || $stories || $events || $past || $jobs['items'] ? 0 : 1;
$bg = function () use (&$n): string {
    return $n++ % 2 ? 'light' : 'white';
};
?>

<?= pc_page_nav(array_filter([
    'network' => $stats['total'] ? 'The network' : null,
    'stories' => $stories ? 'Success stories' : null,
    'events' => $events || $past ? 'Events' : null,
    'jobs' => $jobs['items'] ? 'Job openings' : null,
    'join' => 'Join the network',
    'mentorship' => 'Mentorship',
    'give-back' => 'Give back',
])) ?>

<?php if ($stats['total']): ?>
<!-- Network in numbers + where alumni work -->
<?= section_open(['id' => 'network', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('The network in numbers', 'Counted from alumni profiles verified by the alumni office.', '') ?>
  <?php
  $tiles = [pc_stat($stats['total'], 'Verified alumni', ['note' => $stats['batches'] ? $stats['batches'] . ' graduating batch' . ($stats['batches'] === 1 ? '' : 'es') : ''])];
  foreach (['companies' => ['Company', 'Companies', 'Where alumni work'], 'cities' => ['City', 'Cities', 'Where alumni live'], 'countries' => ['Country', 'Countries', ''], 'mentors' => ['Alumni mentor', 'Alumni mentors', 'For current students']] as $key => [$one, $many, $note]) {
      if ($stats[$key]) {
          $tiles[] = pc_stat($stats[$key], $stats[$key] === 1 ? $one : $many, ['note' => $note]);
      }
  }
  ?>
  <?= pc_stats($tiles) ?>
  <?php $lists = array_filter(['Employers' => $foot['companies'], 'Industries' => $foot['industries'], 'Cities' => $foot['cities'], 'Countries' => count($foot['countries']) > 1 ? $foot['countries'] : []]); ?>
  <?php if ($lists): ?>
    <div id="footprint" class="cn-sec cn-footprint mt-12">
      <?php foreach ($lists as $label => $rows): ?>
        <div><h3 class="cn-title"><?= e($label) ?></h3>
          <ul class="cn-counts mt-3"><?php foreach (array_slice($rows, 0, 6) as $row): ?><li><span><?= e($row['label']) ?></span><span><?= (int) $row['n'] ?><span class="sr-only"> alumni</span></span></li><?php endforeach; ?></ul></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
<?= section_close() ?>
<?php endif; ?>

<?php if ($stories): ?>
<!-- Success stories -->
<?= section_open(['id' => 'stories', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Alumni success stories', 'GIMT graduates in their own words, published by the alumni office.', '') ?>
  <ul class="cn-stories<?= [1 => ' is-one', 2 => '', 4 => ''][count($stories)] ?? ' is-three' ?>">
    <?php foreach ($stories as $s): ?><?= pc_story_card($s) ?><?php endforeach; ?>
  </ul>
<?= section_close() ?>
<?php endif; ?>

<?php if ($events || $past): ?>
<!-- Alumni events -->
<?= section_open(['id' => 'events', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Alumni events', $events ? 'Reunions, chapter meets, webinars and mentoring sessions.' : 'No event is scheduled right now. Members of the network receive an invitation.', '') ?>
  <?php if ($events): ?>
    <ul class="cn-rows is-wide">
      <?php foreach ($events as $ev): ?>
        <?php
        $ts = strtotime((string) $ev['event_date']);
        $link = !empty($ev['registration_link']) && preg_match('#^https?://#i', (string) $ev['registration_link']) ? (string) $ev['registration_link'] : '';
        $facts = array_filter([$eventTypes[$ev['type']] ?? label_from_key((string) $ev['type']), $eventModes[$ev['mode']] ?? label_from_key((string) $ev['mode']), (string) $ev['venue'],
            !empty($ev['organiser']) ? 'Organised by ' . $ev['organiser'] : '', !empty($ev['capacity']) ? (int) $ev['capacity'] . ' guests' : '']);
        ?>
        <li><time datetime="<?= e(date('c', $ts)) ?>"><?= e(date('d M Y', $ts)) ?><span><?= e(date('D, g:i A', $ts)) ?></span></time>
          <div><h3><?= e($ev['title']) ?></h3><p class="cn-rows-meta"><?= e(implode(' · ', $facts)) ?></p>
            <?php if (($text = pc_plain($ev['description'], 220)) !== ''): ?><p><?= e($text) ?></p><?php endif; ?></div>
          <?php if ($link !== ''): ?><a href="<?= e($link) ?>" target="_blank" rel="noopener nofollow" class="link-arrow">Register<span class="sr-only"> for <?= e($ev['title']) ?> (opens in a new tab)</span><?= icon('external-link', 'h-4 w-4') ?></a>
          <?php else: ?><a href="#join" class="link-arrow">Join for an invite<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if ($past): ?>
    <h3 class="cn-title<?= $events ? ' mt-10' : '' ?>">Recent gatherings</h3>
    <ul class="cn-rows is-wide mt-4">
      <?php foreach ($past as $p): $pts = strtotime((string) $p['event_date']); ?>
        <li><time datetime="<?= e(date('Y-m-d', $pts)) ?>"><?= e(date('d M Y', $pts)) ?></time>
          <div><h4><?= e($p['title']) ?></h4><p class="cn-rows-meta"><?= e($eventTypes[$p['type']] ?? label_from_key((string) $p['type'])) ?><?= (int) $p['attendees_count'] ? ' · ' . (int) $p['attendees_count'] . ' attended' : '' ?></p></div></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
<?= section_close() ?>
<?php endif; ?>

<?php if ($jobs['items']): ?>
<!-- Job openings -->
<?= section_open(['id' => 'jobs', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Job openings', $jobs['total'] . ' open role' . ($jobs['total'] === 1 ? '' : 's') . ' shared by alumni and partner companies, reviewed by the alumni office.', '', 'left',
      '<a href="' . e(site_url('placement')) . '#hire" class="link-arrow">Share an opening' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?php $firstJobs = array_slice($jobs['items'], 0, 6); $moreJobs = array_slice($jobs['items'], 6); ?>
  <ul class="cn-jobs">
    <?php foreach ($firstJobs as $j): ?><?= pc_job_card($j, $jobTypes) ?><?php endforeach; ?>
  </ul>
  <?php if ($moreJobs): ?>
    <details class="cn-more">
      <summary class="btn btn-outline"><span>Show <?= count($moreJobs) ?> more</span><span>Show fewer</span></summary>
      <ul class="cn-jobs"><?php foreach ($moreJobs as $j): ?><?= pc_job_card($j, $jobTypes) ?><?php endforeach; ?></ul>
    </details>
  <?php endif; ?>
  <?php if ($jobs['total'] > count($jobs['items'])): ?>
    <p class="cn-note mt-5">Showing the <?= count($jobs['items']) ?> most recent roles. <a href="<?= e(site_url('contact?type=placement')) ?>#message" class="cn-link">Ask the placement cell</a> for the full list.</p>
  <?php endif; ?>
<?= section_close() ?>
<?php endif; ?>

<!-- Join the alumni network -->
<?= section_open(['id' => 'join', 'bg' => $bg(), 'class' => 'cn-sec cn-join']) ?>
  <div class="grid items-start gap-x-12 gap-y-8 lg:grid-cols-12">
    <div class="lg:sticky lg:top-28 lg:col-span-5">
      <h2 class="section-title">Join the network</h2>
      <p class="section-lead">Graduated from GIMT? Register once. The alumni office verifies your details and adds you to the network.</p>
      <h3 class="mt-7 text-[17px] font-bold text-brand-900">What members receive</h3>
      <ul class="cu-names cn-names mt-3">
        <?php foreach ([
            ['calendar-days', 'Invitations to reunions, chapter meets and webinars'],
            ['briefcase-business', 'Job openings shared by fellow alumni'],
            ['handshake', 'Mentor students or find a mentor yourself'],
            ['newspaper', 'News from campus and your department'],
        ] as [$ic, $t]): ?><li><?= icon($ic) ?><span><?= e($t) ?></span></li><?php endforeach; ?>
      </ul>
      <p class="cn-note mt-5">Your details are used by the alumni office only and are never shown publicly without your consent.</p>
    </div>
    <div class="lg:col-span-7">
      <?php
      $years = [];
      for ($y = $maxYear; $y >= $minYear; $y--) {
          $years[] = ['value' => (string) $y, 'label' => (string) $y];
      }
      $statusOptions = [];
      foreach (alumni_employment_statuses() as $k => $label) {
          $statusOptions[] = ['value' => $k, 'label' => $label];
      }
      ?>
      <?= enquiry_form([
          'endpoint' => base_url('api/public/alumni-register'), 'theme' => 'light', 'id' => 'join-form',
          'title' => 'Alumni registration', 'subtitle' => 'Takes about two minutes. Fields marked * are required.',
          'submitLabel' => 'Join the Alumni Network', 'successTitle' => 'Welcome back!',
          'successMessage' => 'Your alumni registration has been received. The alumni office will verify your details and get in touch.',
          'hidden' => ['source' => 'alumni_page'],
          'consent' => 'I confirm these details are correct and agree to be contacted by the GIMT alumni office.',
          // about you first, then studies and work (divider: .cn-join in refine-connect.css)
          'fields' => [
              ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'col' => 'half', 'maxLength' => 150, 'autocomplete' => 'name'],
              ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'email'],
              ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'autocomplete' => 'tel', 'country' => 'IN', 'help' => 'Choose your country code if you live outside India.'],
              ['name' => 'country', 'label' => 'Country', 'type' => 'country', 'col' => 'half', 'value' => 'India'],
              ['name' => 'city', 'label' => 'City', 'required' => true, 'col' => 'half', 'maxLength' => 80, 'autocomplete' => 'address-level2'],
              ['name' => 'program_id', 'label' => 'Program', 'type' => 'select', 'required' => true, 'options' => $programOptions, 'placeholder' => 'Select your program'],
              ['name' => 'batch_year', 'label' => 'Batch (passing-out year)', 'type' => 'select', 'required' => true, 'col' => 'half', 'options' => $years, 'placeholder' => 'Select year'],
              ['name' => 'employment_status', 'label' => 'Current status', 'type' => 'select', 'required' => true, 'col' => 'half', 'options' => $statusOptions, 'value' => 'employed', 'placeholder' => 'Select status'],
              ['name' => 'company', 'label' => 'Company / Organisation', 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'organization', 'help' => 'Required if employed or running a business.'],
              ['name' => 'designation', 'label' => 'Designation', 'col' => 'half', 'maxLength' => 150, 'autocomplete' => 'organization-title', 'help' => 'Required if employed.'],
              ['name' => 'linkedin_url', 'label' => 'LinkedIn profile (optional)', 'maxLength' => 255, 'placeholder' => 'https://linkedin.com/in/your-name',
               'pattern' => '^https://([a-z]{2,3}\\.)?linkedin\\.com/(in|pub)/.+', 'patternMessage' => 'Enter your LinkedIn profile link, e.g. https://www.linkedin.com/in/your-name'],
              ['name' => 'mentor', 'label' => 'I would like to mentor current GIMT students', 'type' => 'checkbox'],
          ],
      ]) ?>
    </div>
  </div>
<?= section_close() ?>

<!-- Mentorship -->
<?= section_open(['id' => 'mentorship', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?php
  $mTiles = [];
  foreach (['Alumni mentors' => $stats['mentors'], 'Active pairings' => $mentoring['active'], 'Mentorships completed' => $mentoring['completed'], 'Sessions held' => $mentoring['sessions']] as $label => $value) {
      if ($value) {
          $mTiles[] = pc_stat($value, $label);
      }
  }
  ?>
  <?= section_heading('Mentor a student', 'Alumni mentors help current students with career guidance, interview preparation and industry insight.', '', 'left',
      '<a href="#join" class="link-arrow">Become a mentor' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?= pc_stats($mTiles, 'mb-10') ?>
  <ol class="numlist is-three">
    <?php foreach ([
        ['Volunteer as a mentor', 'Tick “I would like to mentor current GIMT students” when you join the network, or tell the alumni office.'],
        ['Get paired with a student', 'The alumni office matches you by program, industry and focus area.'],
        ['Meet on your schedule', 'Online or on campus, at a time that suits you both.'],
    ] as [$t, $txt]): ?><li><h3><?= e($t) ?></h3><p><?= e($txt) ?></p></li><?php endforeach; ?>
  </ol>
  <?php if ($mentoring['areas']): ?><p class="cn-note mt-8"><strong class="text-brand-900">Focus areas so far:</strong> <?= e(implode(', ', $mentoring['areas'])) ?></p><?php endif; ?>
<?= section_close() ?>

<!-- Give back -->
<?= section_open(['id' => 'give-back', 'bg' => $bg(), 'class' => 'cn-sec']) ?>
  <?= section_heading('Give back to GIMT', 'Alumni can support scholarships, learning resources and campus initiatives. The alumni office handles contributions directly; no online payment is taken on this website.', '') ?>
  <div class="grid gap-x-12 gap-y-10 lg:grid-cols-12">
    <div class="lg:col-span-5">
      <?php
      $causeIcons = ['Scholarship Fund' => 'graduation-cap', 'Infrastructure Development' => 'building-2', 'Library & Learning Resources' => 'library', 'Research & Innovation' => 'microscope', 'Sports & Wellness' => 'dumbbell', 'Incubation & Startups' => 'rocket', 'Alumni Endowment' => 'landmark', 'General Development Fund' => 'hand-coins'];
      $causes = $giving['causes'] ?: array_map(fn ($label) => ['label' => $label, 'donors' => 0], array_slice(alumni_donation_purposes(), 0, 6));
      ?>
      <h3 class="cn-title">What you can support</h3>
      <ul class="cu-names cn-names mt-4">
        <?php foreach ($causes as $cause): ?>
          <li><?= icon($causeIcons[$cause['label']] ?? 'heart') ?><span><?= e($cause['label']) ?></span><?php if ((int) $cause['donors']): ?><span class="cn-names-meta"><?= (int) $cause['donors'] ?> donor<?= (int) $cause['donors'] === 1 ? '' : 's' ?></span><?php endif; ?></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($giving['campaigns']): ?><p class="cn-note mt-5"><strong class="text-brand-900">Recent campaigns:</strong> <?= e(implode(', ', $giving['campaigns'])) ?></p><?php endif; ?>
    </div>
    <div class="lg:col-span-7">
      <h3 class="cn-title">How to contribute</h3>
      <ol class="numlist cn-steps mt-4">
        <li><h4>Write to the alumni office</h4><p>Tell us the cause you would like to support.</p></li>
        <li><h4>Receive the payment details</h4><p>The office sends you the official payment details of the institute directly.</p></li>
        <li><h4>Get your receipt</h4><p>You receive a numbered donation receipt once your contribution is received.</p></li>
      </ol>
      <p class="mt-5"><?php if ($officeEmail !== ''): ?><a href="mailto:<?= e($officeEmail) ?>?subject=<?= rawurlencode('Alumni contribution enquiry') ?>" class="btn btn-outline"><?= icon('mail', 'h-4 w-4') ?>Email the Alumni Office</a><?php else: ?><?= button_link('Contact the Alumni Office', '/contact?type=general#message', 'brochure') ?><?php endif; ?></p>
      <?php if ($giving['donors']): ?><p class="cn-note mt-4"><?= (int) $giving['donors'] ?> alumni <?= (int) $giving['donors'] === 1 ? 'has' : 'have' ?> made <?= (int) $giving['contributions'] ?> contribution<?= (int) $giving['contributions'] === 1 ? '' : 's' ?> so far.</p><?php endif; ?>
    </div>
  </div>
<?= section_close() ?>

<!-- Related -->
<?= section_open(['id' => 'explore', 'bg' => $bg(), 'padding' => 'tight', 'label' => 'Related pages']) ?>
  <ul class="linklist cn-links3">
    <?php foreach ([
        ['Placements', 'The placement process and how to hire from GIMT', '/placement'],
        ['Campus events', 'Fests, seminars, workshops and convocations', '/events'],
        ['News and stories', 'From GIMT classrooms, labs and campus life', '/blog'],
    ] as [$label, $text, $href]): ?><li><a href="<?= e(cms_link($href)) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($label) ?></span><span class="linklist-text"><?= e($text) ?></span></span><?= icon('arrow-right') ?></a></li><?php endforeach; ?>
  </ul>
<?= section_close() ?>

<?php site_footer(['cta' => false]);
