<?php
/**
 * Faculty directory (/faculty) — public profiles of faculty members (show_on_website = 1): department filter pills,
 * search, progressive "load more", Grid / List / Compact / Detailed view modes (view_mode_toggle('faculty'),
 * remembered per visitor; SSR default from setting view_mode_faculty → view_mode_default), profile modal with a short bio. Only public-safe fields are rendered (name,
 * designation, department, qualification, specialization, experience, bio, research interests, publications, photo,
 * LinkedIn) — never salary, phone, personal email, bank details or address.
 * Deep links: ?department=cse&q=analytics (also the no-JS fallback via a GET form).
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';
require_once APP_ROOT . '/app/services/cms.php'; // cms_thin_listing_paths()

$faculty = sa_faculty();
$counts = sa_counts();
$depts = [];
foreach ($faculty as $f) {
    if ($f['department_code']) {
        $code = strtolower($f['department_code']);
        $depts[$code] ??= ['code' => $code, 'name' => $f['department_name'], 'n' => 0];
        $depts[$code]['n']++;
    }
}
uasort($depts, fn ($a, $b) => strcmp($a['name'], $b['name']));
$dept = strtolower(trim((string) ($_GET['department'] ?? '')));
$dept = isset($depts[$dept]) ? $dept : 'all';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$words = array_values(array_filter(preg_split('/\s+/', mb_strtolower($q))));
$perPage = 12;

$short = fn (string $name) => trim(preg_replace('/^(Department of|School of)\s+/i', '', $name));
$searchText = fn (array $f) => mb_strtolower(implode(' ', [sa_person_name($f), $f['designation'], $f['department_name'], $f['qualification'], $f['specialization'], $f['research_interests']]));
$matches = function (array $f) use ($dept, $words, $searchText): bool {
    if ($dept !== 'all' && strtolower((string) $f['department_code']) !== $dept) {
        return false;
    }
    $t = $searchText($f);
    foreach ($words as $w) {
        if (!str_contains($t, $w)) {
            return false;
        }
    }
    return true;
};
$matching = count(array_filter($faculty, $matches));
$avgExp = (int) round($counts['experience']);

$heroImg = 'assets/images/site/students-atrium.jpg';
site_header([
    'title' => 'Our Faculty — Professors & Mentors',
    'description' => 'Meet the ' . ($faculty ? count($faculty) . ' ' : '') . 'faculty members of GIMT Noida — professors, heads of department and mentors across management, technology, commerce, computer applications and sciences.',
    'active' => 'faculty',
    'seo' => ['route', '/faculty'],
    // thin while no profile is public: noindex,follow (same rule that keeps it out of the sitemap)
    'robots' => isset(cms_thin_listing_paths()['/faculty']) ? 'noindex,follow' : null,
    'image' => $heroImg,
    'preload' => [asset($heroImg)],
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld([['Home', ''], ['Academics', 'academics'], ['Faculty', null]]) /* the menu lists Faculty under Academics */,
        !$faculty || sa_seo_schema_has('ItemList', 'route', null, '/faculty') ? null : (function () use ($faculty) {
            // Person entries only from the faculty records listed in the directory (public fields: name, designation,
            // specialisation, bio, uploaded photo, LinkedIn); worksFor = the site organisation @id
            $items = [];
            foreach (array_slice($faculty, 0, 60) as $f) {
                $person = seo_ld_person(['name' => sa_person_name($f), 'role' => (string) $f['designation'], 'bio' => (string) ($f['bio'] ?? ''),
                    'image' => !empty($f['photo']) ? site_image($f['photo']) : '', 'knowsAbout' => (string) ($f['specialization'] ?? ''),
                    'sameAs' => [(string) ($f['linkedin_url'] ?? '')]]);
                if ($person) {
                    $items[] = ['@type' => 'ListItem', 'position' => count($items) + 1, 'item' => $person];
                }
            }
            return $items ? ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Faculty of ' . institute_name(), 'numberOfItems' => count($items), 'itemListElement' => $items] : null;
        })(),
    ])),
]);

// figures and the descriptive line only once profiles are published: nothing is claimed about people who are not listed
page_hero('Our Faculty', $faculty ? 'Mentors Who Inspire Excellence' : '', ['Academics' => '/academics', 'Faculty'], $heroImg,
    $faculty ? 'The teachers and mentors of GIMT’s departments: their subjects, qualifications and research.'
        : 'Faculty profiles are being updated and will be listed here by department. Until then, see what each department teaches.',
    $faculty ? array_values(array_filter([
        ['icon' => 'users', 'label' => count($faculty) . ' faculty member' . (count($faculty) === 1 ? '' : 's')],
        $counts['phd'] > 0 ? ['icon' => 'graduation-cap', 'label' => $counts['phd'] . ' PhD holder' . ($counts['phd'] === 1 ? '' : 's')] : null,
        $avgExp > 0 ? ['icon' => 'briefcase', 'label' => $avgExp . ' years’ average experience'] : null,
        $counts['publications'] > 0 ? ['icon' => 'book-open', 'label' => sa_round_label($counts['publications']) . ' publications'] : null,
    ])) : [],
    ['image_alt' => 'Students talking around a table in a bright atrium']);
?>

<?php if ($faculty): ?>
<?= section_open(['id' => 'directory']) ?>
  <?= section_heading('Faculty directory', 'Filter by department or search by name, subject or research area. Select a profile to read more.') ?>

    <div class="mb-8 flex flex-col gap-4 xl:flex-row xl:items-center xl:justify-between">
      <nav class="pill-row scrollbar-none" aria-label="Filter faculty by department">
        <a href="<?= e(site_url('faculty') . ($q !== '' ? '?q=' . rawurlencode($q) : '') . '#directory') ?>" class="chip<?= $dept === 'all' ? ' chip-active' : '' ?>" data-fac-dept="all"<?= $dept === 'all' ? ' aria-current="true"' : '' ?>><?= icon('layout-grid', 'h-4 w-4') ?>All<span class="chip-count<?= $dept === 'all' ? ' is-active' : '' ?>"><?= count($faculty) ?></span></a>
        <?php foreach ($depts as $d): $on = $dept === $d['code']; ?>
          <a href="<?= e(site_url('faculty?department=' . $d['code']) . ($q !== '' ? '&q=' . rawurlencode($q) : '') . '#directory') ?>" class="chip<?= $on ? ' chip-active' : '' ?>" data-fac-dept="<?= e($d['code']) ?>" title="<?= e($d['name']) ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($short($d['name'])) ?><span class="chip-count<?= $on ? ' is-active' : '' ?>"><?= (int) $d['n'] ?></span></a>
        <?php endforeach; ?>
      </nav>
      <form action="<?= e(site_url('faculty')) ?>#directory" method="get" role="search" class="flex shrink-0 items-center gap-2" data-fac-form>
        <?php if ($dept !== 'all'): ?><input type="hidden" name="department" value="<?= e($dept) ?>" data-fac-dept-input><?php endif; ?>
        <label class="search-field">
          <?= icon('search', 'h-4 w-4 shrink-0 text-slate-400') ?>
          <span class="sr-only">Search faculty</span>
          <input type="search" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Name, subject or research" class="min-w-0 flex-1 border-0 bg-transparent p-0 text-base text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0" data-fac-search autocomplete="off">
        </label>
        <button type="submit" class="btn btn-primary btn-sm [.js_&]:hidden">Search</button>
      </form>
    </div>

    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
      <p class="text-[15px] text-slate-600" aria-live="polite" data-fac-status>Showing <strong class="text-brand-900" data-fac-count><?= $matching ?></strong> of <?= count($faculty) ?> faculty members</p>
      <div class="hidden [.js_&]:block"><?= view_mode_toggle('faculty', ['grid', 'list', 'compact', 'detailed'], view_mode_default('faculty')) ?><?= function_exists('site_view_sync_script') ? site_view_sync_script('faculty') : '' ?></div>
    </div>

    <ul class="faculty-views grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4" data-fac-grid<?= sa_view_scope_attrs('faculty') ?>>
      <?= sa_view_scope_script('faculty') ?>
      <?php $shown = 0; foreach ($faculty as $f): $ok = $matches($f); if ($ok) { $shown++; } ?>
        <li class="<?= !$ok ? 'hidden' : ($shown > $perPage ? '[.js_&]:hidden' : '') ?>" data-fac-item data-dept="<?= e(strtolower((string) $f['department_code'])) ?>" data-search="<?= e($searchText($f)) ?>">
          <?= sa_faculty_card($f, ['modal' => true, 'extra' => true]) ?>
        </li>
      <?php endforeach; ?>
    </ul>

    <div class="<?= $matching ? 'hidden' : '' ?> empty-state mt-2 rounded-2xl border border-dashed border-slate-200 bg-white" data-fac-empty>
      <span class="empty-state-icon"><?= icon('search', 'h-6 w-6') ?></span>
      <p class="mt-3 font-semibold text-brand-900">No faculty members match your search.</p>
      <p class="mt-1 text-[15px] text-slate-600">Try another name or subject, or browse all departments.</p>
      <a href="<?= e(site_url('faculty')) ?>#directory" class="btn btn-secondary btn-sm mt-4" data-fac-reset>Show all faculty</a>
    </div>

    <div class="mt-10 text-center">
      <button type="button" class="btn btn-outline hidden" data-fac-more><?= icon('plus', 'h-4 w-4') ?><span data-fac-more-label>Load more faculty</span></button>
    </div>
    <div class="mt-10 flex flex-wrap gap-x-8 gap-y-3 border-t border-warm-2 pt-6">
      <a href="<?= e(site_url('academics')) ?>#departments" class="link-arrow">Explore departments<?= icon('arrow-right', 'h-4 w-4') ?></a>
      <a href="<?= e(site_url('research')) ?>" class="link-arrow">Research at GIMT<?= icon('arrow-right', 'h-4 w-4') ?></a>
    </div>
<?= section_close() ?>
<?php else: $fc = sa_institute_facts(); // no public profile yet: the departments + how to reach them ?>
<?= section_open(['id' => 'directory']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-7">
      <h2 class="section-title">Departments</h2>
      <ul class="linklist mt-6">
        <?php foreach (array_filter(sa_departments(), fn ($d) => !empty($d['programs'])) as $d): ?>
          <li><a href="<?= e(($d['url'] ?? '') ?: site_url('academics') . '#departments') ?>"><span class="min-w-0 flex-1 items-center justify-between gap-4 sm:flex"><span class="linklist-title"><?= e($d['name']) ?></span><span class="linklist-meta block"><?= e(sa_department_offer($d)) ?></span></span><?= icon('arrow-right') ?></a></li>
        <?php endforeach; ?>
      </ul>
      <a href="<?= e(site_url('research')) ?>" class="link-arrow mt-6">Research at GIMT<?= icon('arrow-right', 'h-4 w-4') ?></a>
    </div>
    <aside class="lg:col-span-5" aria-labelledby="fac-contact">
      <div class="inst-panel">
        <h2 id="fac-contact" class="font-display text-xl font-bold text-brand-900">Speak to a department</h2>
        <p class="mt-2 text-slate-600">Call or write to the institute office. We will connect you with the right department.</p>
        <dl class="facts inst-facts is-narrow mt-5">
          <?php if ($fc['phone'] !== ''): ?><div><dt>Phone</dt><dd><a href="<?= e(site_tel($fc['phone'])) ?>"><?= e($fc['phone']) ?></a></dd></div><?php endif; ?>
          <?php if ($fc['email'] !== ''): ?><div><dt>E-mail</dt><dd><a href="mailto:<?= e($fc['email']) ?>"><?= e($fc['email']) ?></a></dd></div><?php endif; ?>
          <?php if ($fc['hours'] !== ''): ?><div><dt>Office hours</dt><dd><?= e($fc['hours']) ?></dd></div><?php endif; ?>
        </dl>
        <div class="mt-6"><?= button_link('Contact Us', '/contact', 'explore') ?></div>
      </div>
    </aside>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php if ($faculty): ?>
<!-- Profile modal (vanilla data-modal; body filled from the card's <template>) -->
<div id="faculty-profile" class="modal hidden" role="dialog" aria-modal="true" aria-labelledby="faculty-profile-title" data-modal>
  <div class="modal-scrim" data-modal-close></div>
  <div class="modal-card !max-w-2xl sm:!p-8">
    <button type="button" class="absolute right-3 top-3 inline-flex h-11 w-11 items-center justify-center rounded-xl text-slate-600 transition-colors hover:bg-slate-100 hover:text-brand-900" data-modal-close aria-label="Close profile"><?= icon('x', 'h-4 w-4') ?></button>
    <div id="faculty-profile-body"><h2 id="faculty-profile-title" class="sr-only">Faculty profile</h2></div>
  </div>
</div>

<script<?= site_nonce_attr() ?>>
/* Faculty directory: department pills + search + load more + profile modal content (progressive enhancement). */
(function () {
  var grid = document.querySelector('[data-fac-grid]');
  if (!grid) return;
  var items = Array.prototype.slice.call(grid.querySelectorAll('[data-fac-item]'));
  var pills = Array.prototype.slice.call(document.querySelectorAll('[data-fac-dept]'));
  var input = document.querySelector('[data-fac-search]');
  var form = document.querySelector('[data-fac-form]');
  var more = document.querySelector('[data-fac-more]');
  var moreLabel = document.querySelector('[data-fac-more-label]');
  var countEl = document.querySelector('[data-fac-count]');
  var empty = document.querySelector('[data-fac-empty]');
  var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.webdriver;
  var PAGE = <?= (int) $perPage ?>;
  var state = { dept: <?= js_json($dept) ?>, q: input ? input.value : '', limit: PAGE };
  var timer;

  function words(s) { return s.toLowerCase().split(/\s+/).filter(Boolean); }
  function apply(animate) {
    var w = words(state.q), shown = 0, total = 0;
    items.forEach(function (el) {
      el.classList.remove('[.js_&]:hidden');
      var ok = (state.dept === 'all' || el.getAttribute('data-dept') === state.dept) &&
        w.every(function (x) { return el.getAttribute('data-search').indexOf(x) !== -1; });
      if (ok) total++;
      var visible = ok && total <= state.limit;
      var wasHidden = el.classList.contains('hidden');
      el.classList.toggle('hidden', !visible);
      if (visible && wasHidden && animate && !reduce) {
        el.style.setProperty('--filter-delay', Math.min(shown, 8) * 45 + 'ms');
        el.classList.remove('filter-in'); void el.offsetWidth; el.classList.add('filter-in');
      }
      if (visible) shown++;
    });
    if (countEl) countEl.textContent = String(total);
    if (empty) empty.classList.toggle('hidden', total > 0);
    if (more) {
      var left = total - shown;
      more.classList.toggle('hidden', left <= 0);
      if (moreLabel) moreLabel.textContent = 'Load more faculty (' + left + ' more)';
    }
  }
  function syncUrl() {
    try {
      var url = new URL(window.location.href);
      if (state.dept === 'all') url.searchParams.delete('department'); else url.searchParams.set('department', state.dept);
      if (state.q.trim() === '') url.searchParams.delete('q'); else url.searchParams.set('q', state.q.trim());
      window.history.replaceState(null, '', url);
    } catch (e) {}
  }
  pills.forEach(function (p) {
    p.addEventListener('click', function (e) {
      e.preventDefault();
      state.dept = p.getAttribute('data-fac-dept');
      state.limit = PAGE;
      pills.forEach(function (o) {
        var on = o === p;
        o.classList.toggle('chip-active', on);
        var c = o.querySelector('.chip-count'); if (c) c.classList.toggle('is-active', on);
        if (on) o.setAttribute('aria-current', 'true'); else o.removeAttribute('aria-current');
      });
      apply(true); syncUrl();
    });
  });
  if (input) {
    input.addEventListener('input', function () {
      clearTimeout(timer);
      timer = setTimeout(function () { state.q = input.value; state.limit = PAGE; apply(true); syncUrl(); }, 160);
    });
  }
  if (form) form.addEventListener('submit', function (e) { e.preventDefault(); state.q = input ? input.value : ''; state.limit = PAGE; apply(true); syncUrl(); });
  if (more) more.addEventListener('click', function () { state.limit += PAGE; apply(true); });
  var reset = document.querySelector('[data-fac-reset]');
  if (reset) reset.addEventListener('click', function (e) {
    e.preventDefault();
    state.dept = 'all'; state.q = ''; state.limit = PAGE;
    if (input) input.value = '';
    pills.forEach(function (o) { var on = o.getAttribute('data-fac-dept') === 'all'; o.classList.toggle('chip-active', on); var c = o.querySelector('.chip-count'); if (c) c.classList.toggle('is-active', on); if (on) o.setAttribute('aria-current', 'true'); else o.removeAttribute('aria-current'); });
    apply(true); syncUrl();
  });
  // profile modal: copy the card's <template> into the dialog before the vanilla modal opens it
  var body = document.getElementById('faculty-profile-body');
  grid.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('[data-faculty-open]') : null;
    if (!btn || !body) return;
    var tpl = document.getElementById('faculty-tpl-' + btn.getAttribute('data-faculty-open'));
    if (tpl) { body.innerHTML = ''; body.appendChild(tpl.content.cloneNode(true)); }
  }, true);
  apply(false);
})();
</script>
<?php endif; ?>

<?php site_footer([
    'cta_title' => 'Ready to choose a program?',
    'cta_text' => 'Compare the programs and their fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
