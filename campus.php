<?php
/**
 * Campus Life (/campus) — facilities (classrooms, computer lab, library with live counts), campus visit with map (or the
 * campus tour video when the campus_tour_video_url setting is set), photos from the CMS galleries, club names (from the
 * CMS page /campus-life, which has the details), events, testimonials (only when the CMS has active entries), CTA.
 * No hostel / transport / sports-ground / green-campus claims (owner decision 2026-11-17: the institute works from
 * Wave One, 36th Floor, Sector 18, Noida) and no outdoor campus photo beside the address.
 * Page styles: assets/css/src/refine-campus.css (.cu-*).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';

$counts = sa_counts();
$seats = sa_classroom_seats();
$library = sa_library_summary();
$events = sa_events(4);
$testimonials = sa_testimonials(8);
$tour = trim((string) setting('campus_tour_video_url', ''));
$address = trim((string) setting('address', '')) ?: 'Wave One, 36th Floor, L-2A, Pocket G, Sector 18, Noida, Uttar Pradesh - 201301';
$phone = (string) setting('phone', '+91 9955446477');
$map = (string) setting('map_embed_url', '');
$map = preg_match('#^https://(www\.)?google\.[a-z.]+/maps#', $map) ? $map : '';

// [photo, alt, title, text, live figures or '']
$facilities = [
    ['facility-classroom.jpg', 'Classroom with desks, whiteboards and a display screen', 'Classrooms', 'For lectures, discussions and presentations.',
        $counts['classrooms'] ? $counts['classrooms'] . ' classrooms' . ($seats ? ' · ' . number_format($seats) . ' seats' : '') : ''],
    ['facility-labs.jpg', 'Students working at computers in a lab', 'Computer lab', 'Workstations for practical sessions in computers, data and office tools.',
        $counts['labs'] ? $counts['labs'] . ' lab' . ($counts['labs'] === 1 ? '' : 's') : ''],
    ['facility-library.jpg', 'Students reading in a library with book shelves', 'Library', 'Text and reference books for study and coursework.',
        $library ? number_format($library['titles']) . ' titles · ' . number_format($library['copies']) . ' volumes' : ''],
];

// club names: one list for the website, kept in the CMS page "campus-life"
$clubs = [];
foreach (sa_page_blocks(sa_cms_page('campus-life'), ['cards']) as $b) {
    if (stripos((string) ($b['data']['heading'] ?? ''), 'club') !== false) {
        foreach ((array) ($b['data']['items'] ?? []) as $it) {
            if (trim((string) ($it['title'] ?? '')) !== '') {
                $clubs[] = [(string) ($it['icon'] ?? '') ?: 'users', trim((string) $it['title'])];
            }
        }
    }
}

// photos of the CMS galleries only (the bundled ones are already on this page); complete rows: 3, 5 or 9 tiles
$gallery = sa_gallery(9, false);
$tiles = count($gallery) >= 9 ? 9 : (count($gallery) >= 5 ? 5 : (count($gallery) >= 3 ? 3 : 0));
$gallery = array_slice($gallery, 0, $tiles);

$heroImg = 'assets/images/site/students-atrium.jpg';
site_header([
    'title' => 'Campus Life — Classrooms, Library & Student Clubs',
    'description' => 'Campus life at GIMT, Sector 18, Noida: classrooms, a computer lab and library, student clubs and events. Book a visit during office hours.',
    'active' => 'campus',
    'seo' => ['route', '/campus'],
    'image' => $heroImg,
    'preload' => [asset($heroImg)],
    'schema' => [sa_breadcrumb_ld([['Home', ''], ['Campus Life', null]])],
]);

page_hero('Campus Life', 'Learn. Live. Belong.', ['Campus Life'], $heroImg,
    'Classrooms, a computer lab, a library and student clubs at Wave One, Sector 18, Noida.',
    [],
    ['image_alt' => 'GIMT students between classes',
     'actions' => button_link('Book a Campus Visit', '/contact?type=campus_visit#message', 'explore')
         . ($tour !== '' ? '<a href="' . e($tour) . '" data-lightbox data-caption="GIMT Virtual Campus Tour" class="btn btn-outline">' . icon('circle-play', 'h-4 w-4') . 'Virtual Campus Tour</a>' : button_link('Photo Gallery', '/gallery', 'outline', ['icon' => 'images']))]);
?>

<!-- Facilities -->
<?= section_open(['id' => 'facilities', 'class' => 'cu-sec']) ?>
  <?= section_heading('Facilities', 'Where you learn at GIMT, Sector 18, Noida.', 'Our Campus', 'left', '<a href="' . e(site_url('academics#facilities')) . '" class="link-arrow">Labs and library details' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="grid gap-4 sm:gap-6 md:grid-cols-3">
    <?php foreach ($facilities as [$img, $alt, $title, $text, $fact]): ?>
      <article class="card cu-facility">
        <img src="<?= e(asset('assets/images/site/' . $img)) ?>" alt="<?= e($alt) ?>"<?= seo_ld_img_dims('assets/images/site/' . $img) ?> loading="lazy" decoding="async">
        <div class="cu-facility-body">
          <h3><?= e($title) ?></h3>
          <p><?= e($text) ?></p>
          <?php if ($fact !== ''): ?><p class="cu-fact"><?= e($fact) ?></p><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>

<!-- Campus visit (or tour video) -->
<?= section_open(['id' => 'tour', 'bg' => 'light', 'class' => 'cu-sec']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="<?= $tour !== '' || $map !== '' ? 'lg:col-span-5' : 'lg:col-span-8' ?>">
      <p class="eyebrow mb-3"><?= $tour !== '' ? 'Virtual Campus Tour' : 'Visit Us' ?></p>
      <h2 class="section-title"><?= $tour !== '' ? 'See GIMT before you arrive' : 'See the campus in person' ?></h2>
      <p class="section-lead"><?= $tour !== '' ? 'See our classrooms, computer lab and library in a short video, or visit us during office hours.' : 'Visit us to see the classrooms, computer lab and library and to meet the admissions team.' ?></p>
      <dl class="facts cu-rows is-narrow mt-6">
        <div><dt>Address</dt><dd><?= e($address) ?><a href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e(rawurlencode(institute_name() . ', ' . $address)) ?>" target="_blank" rel="noopener" class="link-arrow mt-1 flex">Get directions<?= icon('arrow-right', 'h-4 w-4') ?><span class="sr-only"> (opens Google Maps)</span></a></dd></div>
        <div><dt>Office hours</dt><dd><?= e(setting('office_hours', 'Mon - Sat, 9:00 AM - 6:00 PM')) ?></dd></div>
        <div><dt>Phone</dt><dd><a href="<?= e(site_tel($phone)) ?>" class="hover:text-accent-700"><?= e($phone) ?></a></dd></div>
      </dl>
      <div class="mt-7"><?= button_link('Book a Campus Visit', '/contact?type=campus_visit#message', 'explore') ?></div>
    </div>
    <?php if ($tour !== ''): ?>
      <div class="lg:col-span-7"><?= video_lightbox(['url' => $tour, 'title' => 'GIMT Virtual Campus Tour', 'label' => 'Virtual Campus Tour', 'sublabel' => 'Explore our facilities', 'poster' => asset('assets/images/site/facility-classroom.jpg')]) ?></div>
    <?php elseif ($map !== ''): ?>
      <div class="cu-map lg:col-span-7"><iframe src="<?= e($map) ?>" title="Map showing the location of <?= e(institute_name()) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe></div>
    <?php endif; ?>
  </div>
<?= section_close() ?>

<?php if ($gallery): ?>
<!-- Gallery -->
<?= section_open(['id' => 'gallery', 'class' => 'cu-sec']) ?>
  <?= section_heading('Life at GIMT', 'Select a photo to view it full screen.', 'Photo Gallery', 'left', '<a href="' . e(site_url('gallery')) . '" class="link-arrow">View the full gallery' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?= sa_gallery_grid($gallery, ['layout' => 'bento', 'columns' => $tiles === 3 ? 3 : 4, 'ariaLabel' => 'GIMT campus photo gallery']) ?>
<?= section_close() ?>
<?php endif; ?>

<!-- Clubs & societies: names only, the details are on /campus-life -->
<?= section_open(['id' => 'clubs', 'bg' => 'light', 'class' => 'cu-sec' . (!$events && !$testimonials ? ' cu-last' : '')]) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <p class="eyebrow mb-3">Beyond the Classroom</p>
      <h2 class="section-title">Clubs and societies</h2>
      <p class="section-lead">Groups for students with the same interest, who meet, practise and organise activities together.</p>
      <?php if (count($clubs) % 2 === 0): ?><p class="mt-5"><a href="<?= e(site_url('campus-life')) ?>" class="link-arrow">About the clubs<?= icon('arrow-right', 'h-4 w-4') ?></a></p><?php endif; ?>
    </div>
    <?php if ($clubs): ?>
      <ul class="cu-names lg:col-span-7">
        <?php foreach ($clubs as [$ic, $name]): ?><li><?= icon($ic, '') ?><?= e($name) ?></li><?php endforeach; ?>
        <?php if (count($clubs) % 2): // the link completes the last row ?><li><a href="<?= e(site_url('campus-life')) ?>" class="link-arrow">About the clubs<?= icon('arrow-right', 'h-4 w-4') ?></a></li><?php endif; ?>
      </ul>
    <?php endif; ?>
  </div>
  <?php if (!$events): ?>
    <p id="events" class="cu-line scroll-mt-4"><?= icon('calendar-days', '') ?><span>New events will be announced soon. <a href="<?= e(site_url('notices')) ?>" class="font-semibold text-accent-700 underline underline-offset-4">See the latest notices</a></span></p>
  <?php endif; ?>
<?= section_close() ?>

<?php if ($events): ?>
<!-- Events -->
<?= section_open(['id' => 'events', 'class' => 'cu-sec']) ?>
  <?= section_heading('Events and festivals', 'What is coming up at GIMT and what took place this session.', 'Events', 'left', '<a href="' . e(site_url('events')) . '" class="link-arrow">All events' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="grid gap-4 sm:grid-cols-2">
    <?php foreach ($events as $ev): ?><?= sa_event_card($ev) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php if ($testimonials): ?>
<!-- Testimonials (CMS) -->
<?= section_open(['id' => 'stories', 'bg' => 'ink']) ?>
  <?= section_heading('Life at GIMT, in their words', 'Students, alumni and parents about their time at GIMT.', 'Student Voices') ?>
  <?= testimonial_slider($testimonials, ['theme' => 'dark', 'ariaLabel' => 'Student testimonials']) ?>
<?= section_close() ?>
<?php endif; ?>

<?php site_footer([
    'cta_title' => 'Study at GIMT, Sector 18, Noida',
    'cta_text' => 'Apply online for the current session, or see the programs first.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
