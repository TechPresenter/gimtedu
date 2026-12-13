<?php
/**
 * All India Office Network (/office-network) — the PROPOSED national, corporate, zonal and state offices of GIMT Group of
 * Institutes (owner's list, December 2026): notice with the current Noida address, head & corporate offices, six zones
 * with coverage, state directory with a zone filter, CTA.
 * Every office here is a proposal: keep the "Proposed" labels and publish no address, phone number, opening date or
 * LocalBusiness / branch markup for one until the owner confirms that it has opened.
 * SEO title / description and the menu links: database/seed/05_cms_core.php + 65_office_network.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';

$group = trim((string) setting('footer_group_text', '')) ?: 'GIMT Group of Institutes';

// [icon, office, proposed location, primary role]
$corporate = [
    ['landmark', 'National Head Office', 'Noida, Uttar Pradesh', 'National administration, strategy, finance, HR and coordination.'],
    ['compass', 'East Zone Office', 'New Town, Kolkata, West Bengal', 'Eastern regional operations and state coordination.'],
    ['handshake', 'Corporate Support Office', 'Bengaluru, Karnataka', 'Corporate support and institutional coordination.'],
    ['cpu', 'Technology & Development Office', 'Hyderabad, Telangana', 'Technology, digital systems and development support.'],
];
// key => [zone, zonal headquarters, colour class, [state / UT => proposed office city]]
$zones = [
    'north' => ['North Zone', 'Noida, Uttar Pradesh', 'hue-ug', ['Uttar Pradesh' => 'Lucknow', 'Delhi' => 'New Delhi', 'Haryana' => 'Gurugram', 'Punjab' => 'Chandigarh',
        'Rajasthan' => 'Jaipur', 'Himachal Pradesh' => 'Shimla', 'Uttarakhand' => 'Dehradun', 'Jammu & Kashmir' => 'Jammu', 'Ladakh' => 'Leh']],
    'east' => ['East Zone', 'New Town, Kolkata, West Bengal', 'hue-com', ['West Bengal' => 'Kolkata', 'Bihar' => 'Patna', 'Jharkhand' => 'Ranchi', 'Odisha' => 'Bhubaneswar']],
    'west' => ['West Zone', 'Mumbai, Maharashtra', 'hue-cert', ['Maharashtra' => 'Mumbai', 'Gujarat' => 'Ahmedabad', 'Goa' => 'Panaji']],
    'south' => ['South Zone', 'Bengaluru, Karnataka', 'hue-pg', ['Karnataka' => 'Bengaluru', 'Tamil Nadu' => 'Chennai', 'Kerala' => 'Thiruvananthapuram', 'Telangana' => 'Hyderabad', 'Andhra Pradesh' => 'Vijayawada']],
    'north-east' => ['North East Zone', 'Guwahati, Assam', 'hue-diploma', ['Assam' => 'Guwahati', 'Meghalaya' => 'Shillong', 'Manipur' => 'Imphal', 'Mizoram' => 'Aizawl', 'Nagaland' => 'Kohima',
        'Tripura' => 'Agartala', 'Arunachal Pradesh' => 'Itanagar', 'Sikkim' => 'Gangtok']],
    'central' => ['Central Zone', 'Bhopal, Madhya Pradesh', 'hue-mgt', ['Madhya Pradesh' => 'Bhopal', 'Chhattisgarh' => 'Raipur']],
];
$stateCount = array_sum(array_map(fn ($z) => count($z[3]), $zones));
$sentence = fn (array $items): string => count($items) > 1 ? implode(', ', array_slice($items, 0, -1)) . ' and ' . end($items) : (string) end($items);
$proposed = '<span class="badge badge-orange shrink-0">Proposed</span>';

$description = "Explore GIMT Group of Institutes' proposed All India office network, including six zonal headquarters, state offices and regional expansion plans.";
$heroImage = 'assets/images/site/campus-building.jpg';

site_header([
    'title' => 'All India Office Network',
    'description' => $description,
    'active' => 'about',
    'seo' => ['route', '/office-network'],
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    'schema' => [
        sa_breadcrumb_ld([['Home', ''], ['About', 'about'], ['Office Network', null]]),
        ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'All India Office Network', 'description' => $description,
            'url' => absolute_url('office-network'), 'about' => seo_ld_org_ref()],
    ],
]);

page_hero('All India Office Network', 'National • Zonal • State • Regional • District', ['About' => '/about', 'Office Network'], $heroImage,
    'The proposed office network of ' . $group . ' across India: a national head office, corporate offices, six zonal headquarters and state offices.',
    [],
    ['eyebrow' => $group, 'eyebrow_icon' => 'building-2', 'image_alt' => 'GIMT campus building in Noida',
        'badge' => ['icon' => 'map-pin', 'text' => 'Proposed Office Network 2026–2027'],
        'actions' => button_link('View Zonal Offices', '#zones', 'explore') . button_link('State Office Directory', '#directory', 'outline', ['icon_left' => 'map-pin'])]);
?>

<!-- Status of the network + the address in use today -->
<?= section_open(['id' => 'status', 'padding' => 'tight', 'label' => 'Status of the office network']) ?>
  <div class="grid gap-8 rounded-2xl border border-slate-100 bg-white p-6 shadow-pop sm:p-8 lg:grid-cols-12 lg:items-center">
    <div class="lg:col-span-7">
      <p class="eyebrow mb-2">Proposed Network 2026–2027</p>
      <h2 class="font-display text-2xl font-extrabold text-brand-900">A Proposed Network Across India</h2>
      <p class="mt-3 text-[15.5px] leading-relaxed text-slate-600">Every office on this page is a proposed location. For admissions, campus visits and any other help, please contact GIMT at its current address:</p>
      <p class="mt-3 flex gap-3 text-[15.5px] font-semibold text-brand-900"><?= icon('map-pin', 'mt-0.5 h-5 w-5 shrink-0 text-accent-600') ?><span><?= e(setting('address', 'Wave One, 36th Floor, L-2A, Pocket G, Sector 18, Noida, Uttar Pradesh - 201301')) ?></span></p>
      <div class="mt-5"><?= button_link('Contact GIMT', '/contact', 'explore', ['size' => 'sm']) ?></div>
    </div>
    <dl class="grid grid-cols-3 gap-3 lg:col-span-5">
      <?php foreach ([[count($corporate), 'Head & corporate offices'], [count($zones), 'Zonal headquarters'], [$stateCount, 'States & UTs']] as [$value, $label]): ?>
        <div class="flex flex-col-reverse justify-end rounded-xl bg-brand-50 px-2 py-5 text-center sm:px-4">
          <dt class="mt-1 text-xs font-semibold leading-snug text-slate-600 sm:text-[13px]"><?= e($label) ?></dt>
          <dd class="font-display text-3xl font-extrabold text-brand-900 sm:text-4xl"><?= (int) $value ?></dd>
        </div>
      <?php endforeach; ?>
    </dl>
  </div>
<?= section_close() ?>

<!-- National head office & corporate offices -->
<?= section_open(['id' => 'head-offices', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('National Head Office & Corporate Offices', 'Four proposed offices for national administration, regional operations, corporate support and technology.', 'National Level') ?>
  <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-4" data-stagger="70">
    <?php foreach ($corporate as [$ic, $office, $location, $role]): ?>
      <article class="card card-hover flex h-full flex-col p-6">
        <div class="flex items-start justify-between gap-3">
          <span class="tint-navy inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-xl"><?= icon($ic, 'h-6 w-6') ?></span>
          <?= $proposed ?>
        </div>
        <h3 class="mt-5 font-display text-lg font-extrabold leading-snug text-brand-900"><?= e($office) ?></h3>
        <p class="mt-2 flex items-start gap-2 text-sm font-semibold text-accent-700"><?= icon('map-pin', 'mt-0.5 h-4 w-4 shrink-0') ?><span><span class="sr-only">Proposed location: </span><?= e($location) ?></span></p>
        <p class="mt-3 text-sm leading-relaxed text-slate-600"><?= e($role) ?></p>
      </article>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>

<!-- Six zones -->
<?= section_open(['id' => 'zones', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Six Zonal Offices & Coverage', 'Each zone has a proposed headquarters, a coverage area and its state office cities.', 'Zonal Level') ?>
  <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3" data-stagger="70">
    <?php $n = 0; foreach ($zones as [$zone, $hq, $hue, $states]): $n++; ?>
      <article class="<?= e($hue) ?> card card-hover relative flex h-full flex-col overflow-hidden p-6 pt-7">
        <span class="absolute inset-x-0 top-0 h-1.5 bg-[color:var(--hue)]" aria-hidden="true"></span>
        <div class="flex items-center gap-3">
          <span class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-[color:var(--tint)] font-display text-base font-extrabold text-[color:var(--ink)]" aria-hidden="true"><?= sprintf('%02d', $n) ?></span>
          <h3 class="min-w-0 flex-1 font-display text-xl font-extrabold text-brand-900"><?= e($zone) ?></h3>
          <?= $proposed ?>
        </div>
        <dl class="mt-5 space-y-4 text-sm leading-relaxed">
          <div>
            <dt class="text-xs font-semibold text-slate-500">Zonal headquarters</dt>
            <dd class="mt-1 flex items-start gap-2 text-[15px] font-bold text-brand-900"><?= icon('map-pin', 'mt-1 h-4 w-4 shrink-0 text-[color:var(--hue)]') ?><?= e($hq) ?></dd>
          </div>
          <div>
            <dt class="text-xs font-semibold text-slate-500">Coverage</dt>
            <dd class="mt-1 text-slate-700"><?= e($sentence(array_keys($states))) ?></dd>
          </div>
          <div>
            <dt class="text-xs font-semibold text-slate-500">State office cities</dt>
            <dd class="mt-2 flex flex-wrap gap-1.5"><?php foreach ($states as $city): ?><span class="hue-chip"><?= e($city) ?></span><?php endforeach; ?></dd>
          </div>
        </dl>
      </article>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>

<!-- State & regional directory -->
<?= section_open(['id' => 'directory', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-10">
    <div class="min-w-0 lg:col-span-4">
      <div class="lg:sticky lg:top-28">
        <p class="eyebrow mb-2">State Level</p>
        <h2 class="section-title">State &amp; Regional Office Directory</h2>
        <p class="section-lead">Proposed office city for each state and Union Territory in the network. Choose a zone to shorten the list.</p>
        <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Filter the directory by zone">
          <button type="button" class="chip chip-active !px-4 !py-2 !text-sm" data-filter="all" data-filter-group="offices" aria-pressed="true">All zones</button>
          <?php foreach ($zones as $key => [$zone]): ?>
            <button type="button" class="chip !px-4 !py-2 !text-sm" data-filter="<?= e($key) ?>" data-filter-group="offices" aria-pressed="false"><?= e(str_replace(' Zone', '', $zone)) ?></button>
          <?php endforeach; ?>
        </div>
        <p class="mt-4 text-sm text-slate-600" aria-live="polite">Showing <strong class="text-brand-900" data-filter-count="offices"><?= $stateCount ?></strong> of <?= $stateCount ?> proposed office cities</p>
      </div>
    </div>
    <div class="min-w-0 lg:col-span-8">
      <div class="overflow-x-auto rounded-2xl border border-slate-200 bg-white shadow-card">
        <table class="w-full text-left text-[13px] sm:text-[15px]">
          <caption class="sr-only">Proposed state and regional office cities by zone</caption>
          <thead class="bg-brand-900 text-white">
            <tr>
              <th scope="col" class="px-2 py-3.5 font-bold first:pl-3 sm:px-6 sm:first:pl-6">Zone</th>
              <th scope="col" class="px-2 py-3.5 font-bold first:pl-3 sm:px-6 sm:first:pl-6">State / UT</th>
              <th scope="col" class="px-2 py-3.5 font-bold first:pl-3 sm:px-6 sm:first:pl-6">Proposed office city</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($zones as $key => [$zone, , $hue, $states]): foreach ($states as $state => $city): ?>
              <tr data-filter-item="<?= e($key) ?>" data-filter-group="offices" class="transition-colors hover:bg-slate-50">
                <td class="<?= e($hue) ?> py-3 pl-3 pr-2 sm:px-6"><span class="hue-chip"><?= e(str_replace(' Zone', '', $zone)) ?></span></td>
                <th scope="row" class="px-2 py-3 font-semibold text-brand-900 sm:px-6"><?= e($state) ?></th>
                <td class="px-2 py-3 text-slate-700 sm:px-6"><?= e($city) ?></td>
              </tr>
            <?php endforeach; endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="mt-5 flex gap-3 text-sm leading-relaxed text-slate-600"><?= icon('info', 'mt-0.5 h-5 w-5 shrink-0 text-accent-600') ?><span>This directory lists proposed office cities. Union Territory coverage and district-level locations may be developed separately as the network expands.</span></p>
    </div>
  </div>
<?= section_close() ?>

<?php site_footer([
    'cta_title' => 'Questions About the Office Network?',
    'cta_text' => 'Call, email or visit us in Noida. Our team will be happy to help.',
    'cta_primary' => ['label' => 'Contact Us', 'url' => '/contact'],
    'cta_secondary' => ['label' => 'About GIMT', 'url' => '/about'],
]);
