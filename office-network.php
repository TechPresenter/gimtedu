<?php
/**
 * Our Zones (/office-network) — the All India zone-wise office network (two offices open, the rest proposed) of GIMT Group of Institutes, after the
 * owner's plan sheet of December 2026: a map of India coloured by six zones with a panel per zone and an arrow line from
 * each panel to its zonal office, then head office and reporting structure, corporate offices, activities and centre
 * types, the five-phase roadmap and a searchable directory of the 31 state and UT offices.
 * Open offices = zones_open_offices(). Every other office is a proposal: publish no address, phone number, opening date or
 * LocalBusiness / branch markup for one until the owner confirms that it has opened.
 * Zones, offices and the map: includes/partials/zones.php (shared with the homepage). Behaviour: assets/js/zones.js (arrow
 * lines, zone highlight, directory search); without JavaScript everything is visible.
 * SEO title / description and the menu links: database/seed/05_cms_core.php + 65_office_network.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';
require_once __DIR__ . '/includes/partials/zones.php';

$group = trim((string) setting('footer_group_text', '')) ?: 'GIMT Group of Institutes';
$zones = zones_list();
$stateCount = zones_office_count();
$open = zones_open_offices();
$openTag = '<span class="zn-open-tag">Open</span>';

$departments = ['Chairman / MD Office', 'National Operations', 'HR & Talent Management', 'Academic & Training', 'Marketing & Admissions', 'Placement & Recruitment',
    'Finance & Accounts', 'IT & Digital Management', 'Compliance & Quality'];
// [level, who, what]; the zonal level lists the six zones
$structure = [
    ['Chairman / Managing Director', 'National leadership, Noida'],
    ['National Management Team', 'Operations, HR, Academic, Finance, IT'],
    ['Zonal Directors', 'zones'],
    ['Regional Managers', 'Regional office management'],
    ['District Managers', 'District-level operations'],
    ['Branch Manager / Centre Head', 'Training, admission and placement'],
];
$corporate = [
    ['landmark', 'National Head Office', 'Sector 62, Noida, Uttar Pradesh', 'National administration, strategy, finance, HR and coordination.'],
    ['compass', 'Corporate Office, East', 'New Town, Kolkata, West Bengal', 'Eastern regional operations and state coordination.'],
    ['handshake', 'Corporate Support Office', 'Bengaluru, Karnataka', 'Corporate support and institutional coordination.'],
    ['cpu', 'Technology & Development Office', 'Hyderabad, Telangana', 'Technology, digital systems and development support.'],
];
$activities = ['Academic education support', 'BFSI training and banking skills', 'Soft skills and spoken English', 'Government exam preparation', 'Computer and IT training',
    'AI and digital skills training', 'Vocational skill development', 'Corporate training', 'Recruitment and placement services', 'Online education and digital learning'];
$centres = [
    ['graduation-cap', 'GIMT Institute & Training Centre'], ['wrench', 'Skill Development Centre'], ['landmark', 'BFSI Training Centre'],
    ['file-text', 'Government Exam Preparation Centre'], ['monitor', 'Computer & IT Training Centre'], ['briefcase', 'Placement & Career Centre'],
];
$phases = [
    ['6 Zonal Offices', 'Operational setup'], ['25 Regional Offices', 'State coverage'], ['State & District Offices', 'A wider network'],
    ['District-wise Training Centres', 'Multi-branch presence'], ['All India Digital Education Network', 'Online and offline'],
];

$heroImage = 'assets/images/site/campus-building.jpg';
$description = "GIMT Group of Institutes' zone-wise network on a map of India: open offices in Sector 62, Noida and New Town, Kolkata, and proposed offices in 31 states and UTs.";

site_header([
    'title' => 'Our Zones',
    'description' => $description,
    'active' => 'office-network',
    'seo' => ['route', '/office-network'],
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    'schema' => [
        sa_breadcrumb_ld([['Home', ''], ['About', 'about'], ['Our Zones', null]]),
        ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'All India Zone-Wise Office Network', 'description' => $description,
            'url' => absolute_url('office-network'), 'about' => seo_ld_org_ref()],
    ],
]);

page_hero("All India Zone-\u{2060}Wise Office Network", 'Education | Skill Development | Training | Placement', ['About' => '/about', 'Our Zones'], $heroImage, // \u{2060}: no line break after the hyphen
    'The office and branch network plan of ' . $group . ' for 2026–2027: one national head office, six zonal offices and an office city for every state and Union Territory in the plan.',
    [['icon' => 'building-2', 'label' => 'Open now in ' . implode(' and ', array_keys($open))], ['icon' => 'compass', 'label' => count($zones) . ' zones'], ['icon' => 'map-pin', 'label' => $stateCount . ' state and UT offices proposed']],
    ['eyebrow' => 'Our Zones', 'highlight' => false, 'promo' => false, 'image_alt' => 'GIMT campus building in Noida']);
?>

<!-- Open offices with their full address -->
<?= section_open(['id' => 'open-offices', 'bg' => 'light', 'class' => 'scroll-mt-20', 'label' => 'Offices that are open']) ?>
  <?= section_heading('Our Open Offices', 'Two offices are open today. The other offices in the plan are proposed.') ?>
  <ul class="zn-cards">
    <?php foreach ($open as $city => $o): ?>
      <li class="zn-<?= e($o['zone']) ?>">
        <span class="zn-pin"><?= icon('map-pin', 'h-5 w-5') ?></span>
        <div class="min-w-0">
          <h3><?= e($o['name']) ?> <?= $openTag ?></h3>
          <p class="zn-cards-zone"><?= e($zones[$o['zone']]['name']) ?></p>
          <?= zones_address($o) ?>
        </div>
      </li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>

<!-- Map of India with one panel per zone -->
<?= section_open(['id' => 'zones', 'class' => 'zn-section scroll-mt-20', 'label' => 'Six zones on the map of India']) ?>
  <?= section_heading('Six Zones, One National Plan', 'Choose a zone to see its offices on the map.') ?>
  <?= zones_map() ?>
<?= section_close() ?>

<!-- National head office + reporting structure -->
<?= section_open(['id' => 'structure', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-12 lg:grid-cols-12 lg:gap-16">
    <div class="lg:col-span-5">
      <p class="eyebrow mb-3">National Head Office</p>
      <h2 class="section-title">Noida, Uttar Pradesh</h2>
      <p class="section-lead">National management and administration for the whole network.</p>
      <div class="mt-4"><?= zones_address($open['Noida']) ?></div>
      <h3 class="mt-8 font-display text-lg font-bold text-brand-900">Departments planned at the head office</h3>
      <ul class="zn-depts"><?php foreach ($departments as $d): ?><li><?= e($d) ?></li><?php endforeach; ?></ul>
    </div>
    <div class="lg:col-span-7">
      <h2 class="font-display text-2xl font-bold text-brand-900">Organisational structure</h2>
      <p class="mt-2 text-[16px] text-slate-600">Six levels, from national leadership to the branch.</p>
      <ol class="zn-org">
        <?php foreach ($structure as $i => [$who, $what]): ?>
          <li>
            <div class="zn-org-box<?= $i === 0 ? ' is-top' : '' ?>">
              <strong><?= e($who) ?></strong>
              <?php if ($what === 'zones'): ?>
                <ul class="zn-org-zones"><?php foreach ($zones as $key => $z): ?><li class="zn-<?= e($key) ?>"><i aria-hidden="true"></i><?= e(str_replace(' Zone', '', $z['name'])) ?></li><?php endforeach; ?></ul>
              <?php else: ?><span><?= e($what) ?></span><?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ol>
    </div>
  </div>
<?= section_close() ?>

<!-- Head + corporate offices -->
<?= section_open(['id' => 'head-offices', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Head and Corporate Offices', 'Noida and Kolkata are open. Bengaluru and Hyderabad are proposed.') ?>
  <ul class="zn-offices">
    <?php foreach ($corporate as [$ic, $office, $location, $role]): ?>
      <li>
        <span class="zn-icon"><?= icon($ic, 'h-5 w-5') ?></span>
        <h3><?= e($office) ?> <?= preg_match('/Noida|Kolkata/', $location) ? $openTag : '<span class="zn-plan-tag">Proposed</span>' ?></h3>
        <p class="zn-place"><?= e($location) ?></p>
        <p><?= e($role) ?></p>
      </li>
    <?php endforeach; ?>
  </ul>
<?= section_close() ?>

<!-- Activities + centre types -->
<?= section_open(['id' => 'activities', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-12 lg:grid-cols-12 lg:gap-16">
    <div class="lg:col-span-7">
      <h2 class="section-title">Key Business Activities</h2>
      <p class="section-lead">What the network is planned to offer across its offices and centres.</p>
      <ul class="zn-list is-two mt-8"><?php foreach ($activities as $a): ?><li><?= icon('check', 'h-[18px] w-[18px]') ?><?= e($a) ?></li><?php endforeach; ?></ul>
    </div>
    <div class="lg:col-span-5">
      <h2 class="section-title">Branch and Training Centres</h2>
      <p class="section-lead">Six types of centre are planned.</p>
      <ul class="zn-list mt-8"><?php foreach ($centres as [$ic, $c]): ?><li><?= icon($ic, 'h-[18px] w-[18px]') ?><?= e($c) ?></li><?php endforeach; ?></ul>
    </div>
  </div>
<?= section_close() ?>

<!-- Roadmap -->
<?= section_open(['id' => 'roadmap', 'bg' => 'ink', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('National Expansion Roadmap', 'Five phases, from zonal offices to an all India digital network.') ?>
  <ol class="htimeline" style="--cols:5">
    <?php foreach ($phases as $i => [$phase, $text]): ?>
      <li><p class="htimeline-step">Phase <?= $i + 1 ?></p><h3 class="htimeline-title"><?= e($phase) ?></h3><p class="htimeline-text"><?= e($text) ?></p></li>
    <?php endforeach; ?>
  </ol>
<?= section_close() ?>

<!-- Directory -->
<?= section_open(['id' => 'directory', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-16">
    <div class="min-w-0 lg:col-span-4">
      <h2 class="section-title">State and UT Office Directory</h2>
      <p class="section-lead">The office city for each state and Union Territory in the plan. Offices without the “Open” label are proposed.</p>
    </div>
    <div class="min-w-0 lg:col-span-8" data-directory>
      <div class="zn-find" data-directory-tools hidden>
        <label class="finder-search"><span class="sr-only">Search a state or city</span><?= icon('search') ?><input type="search" data-directory-search placeholder="Search a state or city" autocomplete="off"></label>
        <label class="finder-field"><span class="sr-only">Zone</span><select data-directory-zone><option value="">All zones</option><?php foreach ($zones as $key => $z): ?><option value="<?= e($key) ?>"><?= e($z['name']) ?></option><?php endforeach; ?></select></label>
      </div>
      <p class="zn-count" aria-live="polite" data-directory-count><?= $stateCount ?> offices</p>
      <div class="table-wrap">
        <table class="dir-table">
          <caption class="sr-only">State and Union Territory offices by zone</caption>
          <thead><tr><th scope="col">State / UT</th><th scope="col">Office city</th><th scope="col">Zone</th></tr></thead>
          <tbody>
            <?php foreach ($zones as $key => $z): foreach ($z['states'] as $state => $city): ?>
              <tr data-directory-row="<?= e($key) ?>">
                <th scope="row"><?= e($state) ?></th>
                <td><?= e($city) ?><?= isset($open[$city]) ? ' ' . $openTag : '' ?><?= $city === $z['hq'][0] ? ' <span class="zn-hq-tag">Zonal office</span>' : '' ?></td>
                <td><span class="zn-tag zn-<?= e($key) ?>"><i aria-hidden="true"></i><?= e(str_replace(' Zone', '', $z['name'])) ?></span></td>
              </tr>
            <?php endforeach; endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="zn-empty" data-directory-empty hidden>No office matches your search. <button type="button" class="link-arrow" data-directory-reset>Show all offices</button></p>
      <div class="mt-5" data-directory-more hidden><button type="button" class="btn btn-outline">Show all <?= $stateCount ?> offices</button></div>
      <p class="mt-5 text-[14px] leading-relaxed text-slate-600">The open Noida office is the zonal office for North Zone. Coverage of other Union Territories and district offices may be planned later.</p>
    </div>
  </div>
<?= section_close() ?>
<?= zones_script() ?>

<?php site_footer([
    'cta_title' => 'Questions About the Office Network?',
    'cta_text' => 'Call, email or visit us in Noida. Our team will be happy to help.',
    'cta_primary' => ['label' => 'Contact Us', 'url' => '/contact'],
    'cta_secondary' => ['label' => 'About GIMT', 'url' => '/about'],
]);
