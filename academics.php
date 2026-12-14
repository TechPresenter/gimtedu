<?php
/**
 * Academics (/academics) — live numbers (#overview), department directory with programs (#departments), teaching methods
 * (#methodology), assessment pattern + grade scale (#assessment, settings + subjects), academic calendar (#calendar) from
 * academic_sessions / holidays / exams / events, link to the research page (#research), faculty highlights (#faculty),
 * library & labs (#facilities, library + classrooms tables), academic outcomes (#outcomes, when recorded), CTA.
 * Only text that can be checked: head of department, faculty, publication and library figures appear when records exist.
 * Page styles: assets/css/src/refine-campus.css (.cu-*).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';

$counts = sa_counts();
$departments = sa_departments();
$session = sa_session();
$calendar = sa_calendar($session);
$today = date('Y-m-d');
$attendance = sa_attendance_rate();
$library = sa_library_summary();
$spaces = sa_learning_spaces();
$seats = sa_classroom_seats();
$research = sa_research_areas(14);
$grades = sa_grade_scale();
$topFaculty = sa_faculty(['order' => 'publications', 'limit' => 4]);
$levels = sa_level_counts();

// assessment pattern: most common internal/external split + academic settings
$split = sa_try(fn () => db_row("SELECT max_internal, max_external FROM subjects WHERE status = 'active' AND type = 'theory' GROUP BY max_internal, max_external ORDER BY COUNT(*) DESC LIMIT 1")) ?: ['max_internal' => 30, 'max_external' => 70];
$int = (int) $split['max_internal'];
$ext = (int) $split['max_external'];
$projects = (int) sa_try(fn () => db_value("SELECT COUNT(*) FROM subjects WHERE status = 'active' AND type = 'project'"), 0);
$practicals = (int) sa_try(fn () => db_value("SELECT COUNT(*) FROM subjects WHERE status = 'active' AND type IN ('lab','practical')"), 0);
$grading = ['cgpa_10' => '10-point CGPA', 'cgpa_4' => '4-point GPA', 'percentage' => 'Percentage'][setting('grading_system', 'cgpa_10')] ?? '10-point CGPA';

// calendar panels
$upcoming = array_values(array_filter($calendar, fn ($e) => ($e['end'] ?: $e['date']) >= $today));
$oddEnd = $session ? date('Y', strtotime($session['start_date'])) . '-12-31' : null;
$odd = $session ? array_values(array_filter($calendar, fn ($e) => $e['date'] <= $oddEnd)) : [];
$even = $session ? array_values(array_filter($calendar, fn ($e) => $e['date'] > $oddEnd)) : [];
$sessionRange = $session ? date('M Y', strtotime($session['start_date'])) . ' – ' . date('M Y', strtotime($session['end_date'])) : '';

$heroImg = 'assets/images/site/hero-campus-students.jpg';
site_header([
    'title' => 'Academics — Departments, Calendar & Research',
    'description' => 'Academic excellence at GIMT Noida: ' . count($departments) . ' departments, ' . $counts['programs'] . ' programs, ' . ($counts['faculty'] ? $counts['faculty'] . ' faculty members, ' : '') . 'outcome-based teaching, the ' . ($session['name'] ?? '') . ' academic calendar, research and modern labs.',
    'active' => 'academics',
    'seo' => ['route', '/academics'],
    'image' => $heroImg,
    'preload' => [asset($heroImg)],
    'schema' => [sa_breadcrumb_ld([['Home', ''], ['Academics', null]])],
]);

page_hero('Academic Excellence', 'Rigorous Learning. Real-World Impact.', ['Academics'], $heroImg,
    'Degree, diploma and certificate programs in management, technology, computer applications, commerce and sciences, taught through classes, projects and lab work.',
    [],
    ['image_alt' => 'GIMT students with books and a laptop', 'actions' => button_link('Explore Programs', '/programs', 'explore')
        . ($calendar ? button_link('Academic Calendar', '#calendar', 'outline', ['icon' => 'calendar-days']) : button_link('How We Assess', '#assessment', 'outline'))]);
?>

<!-- On this page + numbers -->
<?= section_open(['id' => 'overview', 'padding' => 'tight']) ?>
  <nav aria-label="On this page" class="pill-row scrollbar-none mb-10">
    <?php foreach (array_filter(['departments' => 'Departments', 'methodology' => 'How we teach', 'assessment' => 'Assessment', 'calendar' => 'Calendar', 'research' => 'Research', 'faculty' => $topFaculty ? 'Faculty' : '', 'facilities' => 'Library and labs']) as $anchor => $label): ?><a href="#<?= e($anchor) ?>" class="chip"><?= e($label) ?></a><?php endforeach; ?>
  </nav>
  <?= section_heading('Where learning meets outcomes', 'Degree and diploma programs follow a semester system with ' . $grading . ' grading and continuous internal assessment. Certificate courses are short and practical.', 'Academics at GIMT') ?>
  <?php // always the program mix; the faculty figure takes one place as soon as there are faculty profiles
  $degrees = $levels['UG'] + $levels['PG'];
  $stats = array_values(array_filter(array_merge([[count($departments), 'departments']],
      $counts['faculty'] ? [[$degrees + $levels['Diploma'], 'degree and diploma programs']] : [[$degrees, 'degree programs'], [$levels['Diploma'], 'diploma program' . ($levels['Diploma'] === 1 ? '' : 's')]],
      [[$levels['Certificate'], 'certificate courses'], [$counts['faculty'], 'faculty members']]), fn ($s) => $s[0] > 0)); ?>
  <ul class="statline" style="--cols:<?= count($stats) ?>">
    <?php foreach ($stats as [$value, $label]): ?>
      <li><p class="statline-value"><?= number_format((int) $value) ?></p><p class="statline-label"><?= e($label) ?></p></li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>

<!-- Departments: a directory (one row per department) -->
<?= section_open(['id' => 'departments', 'bg' => 'light', 'class' => 'cu-sec']) ?>
  <?= section_heading('Departments and their programs', 'Select a program to see its subjects, duration and eligibility.', 'Schools & Departments', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">Compare all programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?php if ($departments): ?>
    <ul class="cu-depts">
      <?php foreach ($departments as $d):
          $hn = !empty($d['hod_id']) ? sa_person_name($d, 'hod_') : '';
          $total = count($d['programs']);
          $shown = $total > 5 ? array_slice($d['programs'], 0, 4) : $d['programs']; ?>
        <li id="dept-<?= e(strtolower($d['code'])) ?>" class="cu-dept scroll-mt-4">
          <div class="cu-dept-info">
            <span class="cu-dept-icon"><?= icon(sa_department_icon($d), 'h-5 w-5') ?></span>
            <div class="min-w-0">
              <h3><?php if (!empty($d['url'])): ?><a href="<?= e($d['url']) ?>" class="transition-colors hover:text-accent-700"><?= e($d['name']) ?></a><?php else: ?><?= e($d['name']) ?><?php endif; ?></h3>
              <?php if ($d['description']): ?><p><?= e($d['description']) ?></p><?php endif; ?>
              <?php if ($hn !== ''): ?><p class="font-semibold">Head of Department: <?= e($hn) ?></p><?php endif; ?>
              <?php if ($d['faculty_count']): ?><a href="<?= e(site_url('faculty?department=' . strtolower($d['code'])) . '#directory') ?>" class="link-arrow mt-2"><?= (int) $d['faculty_count'] ?> faculty member<?= (int) $d['faculty_count'] === 1 ? '' : 's' ?><span class="sr-only"> of <?= e($d['name']) ?></span><?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
            </div>
          </div>
          <?php if ($shown): ?>
            <ul class="linklist cu-dept-programs">
              <?php foreach ($shown as $p): ?>
                <li><a href="<?= e(site_url('programs/' . $p['slug'])) ?>"><span class="linklist-title min-w-0 flex-1"><?= e($p['name']) ?></span><span class="linklist-meta"><?= e(preg_replace('/\s*\(.*$/', '', sa_duration_text($p))) ?></span><?= icon('arrow-right', '') ?></a></li>
              <?php endforeach; ?>
              <?php if ($total > count($shown)): ?>
                <li><a href="<?= e($d['url'] ?: site_url('programs')) ?>" class="cu-dept-all"><span class="linklist-title min-w-0 flex-1">View all <?= $total ?> <?= strtoupper((string) $d['code']) === 'PSD' ? 'certificate courses' : 'programs' ?></span><?= icon('arrow-right', '') ?></a></li>
              <?php endif; ?>
            </ul>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php else: ?>
    <p class="text-slate-600">Department information is being updated. <a href="<?= e(site_url('programs')) ?>" class="link-arrow">Browse programs<?= icon('arrow-right', 'h-4 w-4') ?></a></p>
  <?php endif; ?>
<?= section_close() ?>

<!-- Teaching methods -->
<?= section_open(['id' => 'methodology', 'class' => 'cu-sec']) ?>
  <?= section_heading('How we teach', 'Class teaching, practice and regular feedback through the semester.', 'Teaching Methodology') ?>
  <ul class="cu-points is-three">
    <?php foreach ([
        ['presentation', 'Case-based learning', 'Business and technology cases are analysed and discussed in class.'],
        ['cpu', 'Project and lab work', ($projects ? $projects . ' project courses and ' . $practicals . ' lab or practical courses are part of the curriculum.' : 'Project and lab courses are part of the curriculum.')],
        ['laptop', 'Blended learning', 'Classroom teaching is supported by quizzes and digital study material.'],
        ['briefcase-business', 'Industry exposure', 'Guest lectures, industrial visits, internships and live projects.'],
        ['target', 'Continuous assessment', 'Quizzes, assignments, presentations and mid-term exams keep learning on track.'],
        ['users', 'Mentoring and counselling', 'Faculty guidance on studies, career planning and wellbeing.'],
    ] as [$ic, $title, $text]): ?>
      <li><?= icon($ic, '') ?><div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div></li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>

<!-- Assessment pattern + grade scale -->
<?= section_open(['id' => 'assessment', 'bg' => 'light', 'class' => 'cu-sec']) ?>
  <div class="grid gap-x-16 gap-y-10 lg:grid-cols-2">
    <div>
      <?= section_heading('Assessment and evaluation', 'How theory subjects are evaluated in each semester.', 'Exams & Grades') ?>
      <dl class="facts cu-rows">
        <?php foreach ([
            ['Internal assessment', $int . ' marks'],
            ['End-semester exam', $ext . ' marks'],
            ['Passing marks', (int) setting('passing_percentage', 40) . '% per subject'],
            ['Attendance', 'At least ' . (int) setting('min_attendance_percent', 75) . '% to sit exams'],
            ['Grading', $grading],
        ] as [$label, $value]): ?>
          <div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div>
        <?php endforeach; ?>
      </dl>
    </div>
    <?php if ($grades): $num = fn ($v) => rtrim(rtrim((string) $v, '0'), '.'); ?>
      <div class="table-wrap cu-grades">
        <table class="dir-table">
          <caption class="sr-only">Grade scale: grade, marks and grade points</caption>
          <thead><tr><th scope="col">Grade</th><th scope="col">Marks</th><th scope="col">Grade points</th><th scope="col" class="hidden sm:table-cell">Meaning</th></tr></thead>
          <tbody>
            <?php foreach ($grades as $g): $min = (float) $g['min_percent']; ?>
              <tr>
                <td><?= e($g['grade']) ?></td>
                <td><?= $g['is_pass'] ? ($min <= 0 ? 'Up to ' . e($num(ceil((float) $g['max_percent']))) . '%' : e($num($g['min_percent'])) . '–' . (int) floor((float) $g['max_percent']) . '%') : 'Below ' . (int) ceil((float) $g['max_percent']) . '%' ?></td>
                <td><?= e($num($g['grade_point']) ?: '0') ?></td>
                <td class="hidden sm:table-cell"><?= e((string) $g['description']) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
<?= section_close() ?>

<!-- Academic calendar -->
<?= section_open(['id' => 'calendar', 'class' => 'cu-sec']) ?>
  <?php if ($calendar): ?>
    <?= section_heading('Academic calendar ' . ($session['name'] ?? ''), 'Session ' . $sessionRange . ': holidays, examinations, vacations and events. Odd semester: July–December. Even semester: January–June.', 'Plan Your Year') ?>
    <?= content_tabs(
        [['key' => 'upcoming', 'label' => 'Upcoming', 'icon' => 'calendar-check'], ['key' => 'odd', 'label' => 'Odd Semester', 'icon' => 'calendar-days'], ['key' => 'even', 'label' => 'Even Semester', 'icon' => 'calendar-days']],
        [sa_calendar_list(array_slice($upcoming, 0, 12), 'No upcoming entries this session.'), sa_calendar_list($odd), sa_calendar_list($even)],
        ['variant' => 'pills']
    ) ?>
  <?php else: ?>
    <?= section_heading('Academic calendar ' . ($session['name'] ?? ''), '', 'Plan Your Year', 'left', '<a href="' . e(site_url('notices')) . '" class="link-arrow">See the latest notices' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
    <dl class="facts is-grid cu-strip" style="--cols:3">
      <div><dt>Odd semester</dt><dd>July to December</dd></div>
      <div><dt>Even semester</dt><dd>January to June</dd></div>
      <div><dt>Holidays, exams and events</dt><dd>Dates will be published here</dd></div>
    </dl>
  <?php endif; ?>
<?= section_close() ?>

<!-- Research: short, the research page has the details -->
<?= section_open(['id' => 'research', 'bg' => 'ink', 'class' => 'cu-sec']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:items-end">
    <div class="lg:col-span-8">
      <p class="eyebrow mb-3">Research &amp; Innovation</p>
      <h2 class="section-title">Learn by working on real questions</h2>
      <p class="section-lead">Student projects and research topics in analytics, artificial intelligence, finance and organisational behaviour. See the focus areas and how to get involved.</p>
    </div>
    <div class="lg:col-span-4 lg:justify-self-end"><?= button_link('Explore Research', '/research', 'white') ?></div>
  </div>
  <?php // faculty-derived figures and topics; left out until faculty profiles exist
  $researchStats = array_values(array_filter([
      [$counts['publications'], 'publications'],
      [$counts['phd'], 'faculty members with a PhD'],
      [count($research), 'research areas'],
  ], fn ($s) => $s[0] > 0)); ?>
  <?php if ($researchStats): ?>
    <ul class="statline mt-10" style="--cols:<?= count($researchStats) ?>">
      <?php foreach ($researchStats as [$value, $label]): ?><li><p class="statline-value"><?= number_format((int) $value) ?></p><p class="statline-label"><?= e($label) ?></p></li><?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <?php if ($research): ?>
    <h3 class="mt-10 text-[17px] font-bold text-white">Faculty research focus</h3>
    <p class="mt-2 max-w-3xl leading-relaxed text-white/80"><?= e(implode(', ', array_keys($research))) ?></p>
  <?php endif; ?>
<?= section_close() ?>

<!-- Faculty highlights -->
<?php if ($topFaculty): ?>
<?= section_open(['id' => 'faculty', 'class' => 'cu-sec']) ?>
  <?= section_heading('Meet the faculty', $counts['phd'] . ' of our ' . $counts['faculty'] . ' faculty members hold doctorates, with an average of ' . (int) round($counts['experience']) . ' years of teaching, research and industry experience.', 'Faculty', 'left', button_link('Meet All Faculty', '/faculty', 'outline', ['size' => 'sm', 'icon' => 'arrow-right'])) ?>
  <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
    <?php foreach ($topFaculty as $f): ?><?= sa_faculty_card($f) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<!-- Library & labs -->
<?= section_open(['id' => 'facilities', 'class' => 'cu-sec']) ?>
  <?= section_heading('Library, labs and classrooms', 'Where you read, practise and attend classes.', 'Learning Resources') ?>
  <div class="grid gap-6 lg:grid-cols-2">
    <article class="card flex flex-col overflow-hidden">
      <img src="<?= e(asset('assets/images/site/facility-library.jpg')) ?>" alt="Students reading in a library with book shelves"<?= seo_ld_img_dims('assets/images/site/facility-library.jpg') ?> loading="lazy" decoding="async" class="aspect-[16/9] w-full object-cover sm:aspect-[5/2]">
      <div class="p-6">
        <h3 class="font-display text-xl font-bold text-brand-900">Library</h3>
        <p class="mt-2 text-[15px] leading-relaxed text-slate-600">Books and reading space for students and faculty.</p>
        <?php if ($library): ?>
          <dl class="facts is-grid mt-4" style="--cols:3">
            <?php foreach (array_filter(['Titles' => (int) $library['titles'], 'Volumes' => (int) $library['copies'], 'Journals and magazines' => (int) $library['journals']]) as $label => $value): ?><div><dt><?= e($label) ?></dt><dd><?= number_format($value) ?></dd></div><?php endforeach; ?>
          </dl>
          <?php if ($library['top_categories']): ?><p class="mt-4 text-[15px] leading-relaxed text-slate-600"><?= (int) $library['categories'] ?> subject collections, including <?= e(sa_join($library['top_categories'])) ?>.</p><?php endif; ?>
          <?= $library['student_books'] ? check_list(['Students borrow up to ' . $library['student_books'] . ' books at a time for ' . $library['student_days'] . ' days'], 'mt-4') : '' ?>
        <?php else: ?>
          <?= check_list(['Text, reference and competitive-exam books', 'Journals and magazines', 'E-resources for study'], 'mt-4') ?>
        <?php endif; ?>
      </div>
    </article>
    <article class="card flex flex-col overflow-hidden">
      <img src="<?= e(asset('assets/images/site/facility-labs.jpg')) ?>" alt="Students working at computers in a lab"<?= seo_ld_img_dims('assets/images/site/facility-labs.jpg') ?> loading="lazy" decoding="async" class="aspect-[16/9] w-full object-cover sm:aspect-[5/2]">
      <div class="p-6">
        <h3 class="font-display text-xl font-bold text-brand-900">Computer lab and classrooms</h3>
        <p class="mt-2 text-[15px] leading-relaxed text-slate-600"><?= $counts['classrooms'] ? (int) $counts['classrooms'] . ' classrooms' . ($seats ? ' with ' . number_format($seats) . ' seats' : '') . ', and rooms for practical work.' : 'Rooms for lectures, discussions and practical work.' ?></p>
        <?php if ($spaces): ?>
          <dl class="facts mt-4">
            <?php foreach ($spaces as $sp): ?>
              <div><dt><?= e($sp['name']) ?></dt><dd><?= (int) $sp['capacity'] ?> seats<?php if ($sp['building'] || $sp['facilities']): ?><span class="block text-[14px] font-normal text-slate-600"><?= e(implode(' · ', array_filter([$sp['building'], $sp['facilities']]))) ?></span><?php endif; ?></dd></div>
            <?php endforeach; ?>
          </dl>
        <?php else: ?>
          <?= check_list(['Classrooms for lectures and presentations', 'Computers for practical sessions', 'Programming, data and office tools'], 'mt-4') ?>
        <?php endif; ?>
      </div>
    </article>
  </div>
<?= section_close() ?>

<!-- Outcomes -->
<?php // the number of faculty members with a doctorate is in the faculty section
$outcomes = array_values(array_filter([
    $attendance !== null ? [rtrim(rtrim(number_format($attendance, 1), '0'), '.') . '%', 'average attendance, session ' . ($session['name'] ?? '') . ' so far'] : null,
    $counts['satisfaction'] !== null ? [rtrim(rtrim(number_format($counts['satisfaction'], 1), '0'), '.') . '%', 'student satisfaction, annual student feedback survey'] : null,
])); ?>
<?php if ($outcomes): ?>
<?= section_open(['id' => 'outcomes']) ?>
  <?= section_heading('Academic outcomes', 'Numbers we track every session to keep the quality of learning high.', 'Measured Every Semester') ?>
  <ul class="statline" style="--cols:3">
    <?php foreach ($outcomes as [$value, $label]): ?><li><p class="statline-value"><?= e($value) ?></p><p class="statline-label"><?= e($label) ?></p></li><?php endforeach; ?>
  </ul>
<?= section_close() ?>
<?php endif; ?>

<?php site_footer([
    'cta_title' => 'Begin your studies at GIMT',
    'cta_text' => 'Choose from ' . $counts['programs'] . ' degree, diploma and certificate programs.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
