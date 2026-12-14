<?php
/**
 * Events (/events) — campus events from the communication module's `events` table (show_on_website = 1; drafts never).
 *
 *  - Tabs: Upcoming (default — not yet ended, soonest first; cancelled ones stay listed with a "Cancelled" badge) and
 *    Past (?tab=past — ended or completed, newest first).
 *  - Filters (server-side, deep-linkable, no JS needed): ?category= (pills with live counts), ?month=YYYY-MM (months
 *    that have events in the tab), ?q= (title, summary, venue, organiser), ?page=N (9 per page). Filters are shown from
 *    7 events on, view modes from 4; while no event exists at all the page shows one message and related pages.
 *  - Cards: photo + date tile, category, date · time, venue, registration status from the real data (open / only N
 *    seats left / fully booked / closed / cancelled / happening now), seats bar in the detailed view.
 *  - Grid / List / Compact / Detailed view modes (grid by default), links to the academic calendar, notice board, campus
 *    life and gallery.
 *  - SEO: unique titles, canonical (tab + page only), noindex for filtered / empty pages, BreadcrumbList + ItemList.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/notices_events.php';

$now = ne_now();
$perPage = 9;

/* ------------------------------------------------------------------ input */
// ne_get(): scalar values only (?q[]=x etc. are ignored instead of raising "Array to string conversion")
$tab = ne_get('tab') === 'past' ? 'past' : 'upcoming';
$q = mb_substr(trim((string) preg_replace('/\s+/u', ' ', ne_get('q'))), 0, 80);
$words = array_slice(array_values(array_filter(explode(' ', $q), fn ($w) => mb_strlen($w) >= 2)), 0, 6);
$month = preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', ne_get('month')) ? ne_get('month') : '';
$categoryIn = strtolower(ne_get('category'));
$page = max(1, (int) ne_get('page'));
$catMeta = ne_event_category_meta();
$category = isset($catMeta[$categoryIn]) ? $categoryIn : '';

/* ------------------------------------------------------------------ query building */
$searchSql = '';
$searchArgs = [];
foreach ($words as $w) {
    $like = '%' . addcslashes($w, '%_\\') . '%';
    $searchSql .= ' AND (e.title LIKE ? OR e.excerpt LIKE ? OR e.venue LIKE ? OR e.organizer LIKE ?)';
    array_push($searchArgs, $like, $like, $like, $like);
}
$monthSql = '';
$monthArgs = [];
if ($month !== '') {
    $monthSql = ' AND e.start_datetime >= ? AND e.start_datetime <= ?';
    $monthArgs = [$month . '-01 00:00:00', date('Y-m-t 23:59:59', strtotime($month . '-01'))];
}
$catSql = $category !== '' ? ' AND e.category = ?' : '';
$catArgs = $category !== '' ? [$category] : [];

[$tabWhere, $tabArgs] = ne_event_where($tab, $now);
$catCounts = ne_try(fn () => db_pairs("SELECT e.category, COUNT(*) FROM events e WHERE $tabWhere $searchSql $monthSql GROUP BY e.category", array_merge($tabArgs, $searchArgs, $monthArgs)), []);
$months = ne_try(fn () => db_pairs("SELECT DATE_FORMAT(e.start_datetime, '%Y-%m') AS ym, COUNT(*) FROM events e WHERE $tabWhere $searchSql $catSql GROUP BY ym ORDER BY ym " . ($tab === 'past' ? 'DESC' : 'ASC'),
    array_merge($tabArgs, $searchArgs, $catArgs)), []);
$tabTotals = [];
foreach (['upcoming', 'past'] as $t) {
    [$w, $a] = ne_event_where($t, $now);
    $tabTotals[$t] = (int) ne_try(fn () => db_value("SELECT COUNT(*) FROM events e WHERE $w $searchSql $monthSql $catSql", array_merge($a, $searchArgs, $monthArgs, $catArgs)), 0);
}
$total = $tabTotals[$tab];
$pg = paginate($total, $page, $perPage);
$outOfRange = $page > $pg['pages'] && $total > 0;
if ($outOfRange) {
    // ?page beyond the last page → the last real page (keeps every filter)
    redirect(ne_query_url('events', array_filter(['tab' => $tab === 'past' ? 'past' : null, 'category' => $category ?: null, 'month' => $month ?: null, 'q' => $q !== '' ? $q : null, 'page' => $pg['pages']])), 302);
}
$events = $total ? ne_try(fn () => db_all('SELECT ' . ne_event_columns() . " FROM events e WHERE $tabWhere $searchSql $monthSql $catSql
    ORDER BY e.start_datetime " . ($tab === 'past' ? 'DESC' : 'ASC') . ', e.id LIMIT ' . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
    array_merge($tabArgs, $searchArgs, $monthArgs, $catArgs)), []) : [];

/* ------------------------------------------------------------------ page data */
[$uw, $ua] = ne_event_where('upcoming', $now);
$upcomingAll = (int) ne_try(fn () => db_value("SELECT COUNT(*) FROM events e WHERE $uw AND e.status = 'published'", $ua), 0);
$sess = ne_try(fn () => current_session(), []) ?: [];
$filtered = $words !== [] || $month !== '' || $category !== '';
$catInfo = $category !== '' ? ne_event_category($category) : null;

$state = ['tab' => $tab === 'past' ? 'past' : null, 'category' => $category ?: null, 'month' => $month ?: null, 'q' => $q !== '' ? $q : null];
$urlWith = fn (array $over = []) => ne_query_url('events', array_merge($state, $over));
$pageUrl = fn (int $p) => $urlWith(['page' => $p]) . '#listing';

/* ------------------------------------------------------------------ SEO */
$title = ($catInfo ? $catInfo['label'] . ' Events' : ($tab === 'past' ? 'Past Events & Activities' : 'Events & Activities — Seminars, Fests & Workshops')) . ($catInfo && $tab === 'past' ? ' — Past' : '') . ($pg['page'] > 1 ? ' — Page ' . $pg['page'] : '');
$descr = $tab === 'past'
    ? site_meta_description('Past events at ' . institute_name() . ' — seminars, workshops, webinars, fests and celebrations held this session.')
    : site_meta_description('Upcoming events at ' . setting('institute_short_name', 'GIMT') . ', ' . setting('city', 'Noida') . ': seminars, workshops, webinars, fests and placement drives, with dates, venues and online registration.');
$canonical = ne_abs_url('events', ['tab' => $tab === 'past' ? 'past' : null, 'page' => $outOfRange ? null : $pg['page']]);
site_header([
    'title' => $title,
    'description' => $descr,
    'active' => 'events',
    'seo' => !$filtered && $tab === 'upcoming' && $pg['page'] === 1 ? ['route', '/events'] : null,
    'canonical' => $canonical,
    'robots' => $filtered || $outOfRange || $total === 0 ? 'noindex,follow' : 'index,follow',
    'image' => 'assets/images/site/news-campus.jpg',
    'schema' => [
        ne_breadcrumb_ld($tab === 'past' ? [['Home', ''], ['Events', 'events'], ['Past Events', null]] : [['Home', ''], ['Events', null]]),
        ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $title, 'numberOfItems' => $total,
         'itemListElement' => array_map(fn ($e, $i) => ['@type' => 'ListItem', 'position' => $pg['offset'] + $i + 1, 'url' => absolute_url('events/' . $e['slug']), 'name' => (string) $e['title']], $events, array_keys($events))],
    ],
    // rel prev/next in <head> (empty hrefs are skipped by the header)
    'head' => [
        ['rel' => 'prev', 'href' => !$outOfRange && $pg['page'] > 1 ? ne_abs_url('events', array_merge($state, ['page' => $pg['page'] - 1])) : null],
        ['rel' => 'next', 'href' => !$outOfRange && $pg['page'] < $pg['pages'] ? ne_abs_url('events', array_merge($state, ['page' => $pg['page'] + 1])) : null],
    ],
]);

$sessLabel = $sess['name'] ?? '';
$nothing = $total === 0 && !$filtered && $upcomingAll === 0 && $tabTotals[$tab === 'past' ? 'upcoming' : 'past'] === 0; // no event at all
$showFilters = $filtered || $total > 6;                                                                              // short lists need no filters
$showTabs = $tab === 'past' || $tabTotals['past'] > 0;                                                                // no tab that opens an empty list
site_form_page_hero(
    $tab === 'past' ? 'Past Events' : 'Events & Activities',
    $tab === 'past' ? 'Events held at GIMT, newest first.' : 'Seminars, workshops and other activities at GIMT.',
    $tab === 'past' ? ['Events' => '/events', 'Past Events'] : ['Events']
);
$related = [
    ['Academic Calendar', '/academics#calendar', 'Holidays, examinations and key dates' . ($sessLabel !== '' ? ' of the ' . $sessLabel . ' session' : '')],
    ['Notice Board', '/notices', 'Circulars, examination schedules and holiday notices'],
    ['Campus Life', '/campus', 'Classrooms, library, clubs and activities'],
    ['Photo Gallery', '/gallery', 'Photos from campus'],
];
?>

<?php if ($nothing): ?>
<?= section_open(['id' => 'listing', 'bg' => 'white']) ?>
  <?= ne_empty_page('calendar-days', 'No events announced yet', 'New events will be listed here with the date, venue and registration details.',
      button_link('Academic Calendar', '/academics#calendar', 'explore') . button_link('Contact the Office', '/contact', 'brochure', ['icon' => '']), array_slice($related, 1)) ?>
<?= section_close() ?>
<?php else: ?>

<?= section_open(['id' => 'listing', 'bg' => 'white', 'padding' => 'tight', 'class' => 'scroll-mt-24']) ?>
  <?php if ($showTabs || $showFilters): ?>
  <div class="nws-toolbar mb-6">
    <?php if ($showTabs): ?>
    <nav class="view-toggle nws-tabs" aria-label="Upcoming or past events">
      <?php foreach (['upcoming' => 'Upcoming', 'past' => 'Past events'] as $t => $label): $on = $tab === $t; ?>
        <a href="<?= e(ne_query_url('events', array_merge($state, ['tab' => $t === 'past' ? 'past' : null, 'month' => null])) . '#listing') ?>" class="view-toggle-btn<?= $on ? ' is-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($label) ?> (<?= $tabTotals[$t] ?>)</a>
      <?php endforeach; ?>
    </nav>
    <?php endif; ?>
    <?php if ($showFilters): ?>
    <form method="get" action="<?= e(site_url('events')) ?>#listing" role="search" aria-label="Search events" class="nws-filters">
      <div class="nws-filter-main">
        <label for="ev-q" class="form-label">Search events</label>
        <span class="nws-search-field"><?= icon('search', 'h-5 w-5') ?><input id="ev-q" type="search" name="q" value="<?= e($q) ?>" maxlength="80" class="form-input" placeholder="Event, venue or organiser" autocomplete="off"></span>
      </div>
      <div class="nws-filter-month">
        <label for="ev-month" class="form-label">Month</label>
        <select id="ev-month" name="month" class="form-input">
          <option value="">All months</option>
          <?php foreach ($months as $ym => $n): ?>
            <option value="<?= e((string) $ym) ?>"<?= $ym === $month ? ' selected' : '' ?>><?= e(date('F Y', strtotime($ym . '-01'))) ?> (<?= (int) $n ?>)</option>
          <?php endforeach; ?>
          <?php if ($month !== '' && !isset($months[$month])): ?><option value="<?= e($month) ?>" selected><?= e(date('F Y', strtotime($month . '-01'))) ?> (0)</option><?php endif; ?>
        </select>
      </div>
      <?php if ($tab === 'past'): ?><input type="hidden" name="tab" value="past"><?php endif; ?>
      <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
      <button type="submit" class="btn btn-explore">Search</button>
    </form>
    <?php endif; ?>
  </div>
  <?php endif; ?>

  <?php if ($showFilters && (count($catCounts) > 1 || $category !== '')): ?>
  <nav class="pill-row scrollbar-none mb-6" aria-label="Filter events by category">
    <a href="<?= e(ne_query_url('events', array_merge($state, ['category' => null])) . '#listing') ?>" class="chip<?= $category === '' ? ' chip-active' : '' ?>"<?= $category === '' ? ' aria-current="page"' : '' ?>>All<span class="chip-count<?= $category === '' ? ' is-active' : '' ?>"><?= array_sum(array_map('intval', $catCounts)) ?></span></a>
    <?php foreach ($catMeta as $key => [$label]): if (!isset($catCounts[$key]) && $category !== $key) continue; $on = $category === $key; ?>
      <a href="<?= e(ne_query_url('events', array_merge($state, ['category' => $key])) . '#listing') ?>" class="chip<?= $on ? ' chip-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($label) ?><span class="chip-count<?= $on ? ' is-active' : '' ?>"><?= (int) ($catCounts[$key] ?? 0) ?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php endif; ?>

  <?php
  $remove = [];
  if ($q !== '') {
      $remove[] = ['Search: “' . $q . '”', $urlWith(['q' => null, 'page' => null])];
  }
  if ($month !== '') {
      $remove[] = [date('F Y', strtotime($month . '-01')), $urlWith(['month' => null, 'page' => null])];
  }
  if ($catInfo) {
      $remove[] = [$catInfo['label'], $urlWith(['category' => null, 'page' => null])];
  }
  if ($total && ($filtered || $total > 3)): ?>
  <div class="nws-results is-first mb-6" aria-live="polite">
    <p><?= $pg['pages'] > 1 ? $pg['from'] . '–' . $pg['to'] . ' of ' : '' ?><?= $total ?> <?= $tab === 'past' ? 'past' : 'upcoming' ?> event<?= $total === 1 ? '' : 's' ?></p>
    <?php foreach ($remove as [$label, $href]): ?>
      <a href="<?= e($href) ?>#listing" class="nws-tag"><?= e($label) ?><?= icon('x', 'h-4 w-4') ?><span class="sr-only"> — remove filter</span></a>
    <?php endforeach; ?>
    <?php if (count($remove) > 1): ?><a href="<?= e(ne_query_url('events', ['tab' => $tab === 'past' ? 'past' : null])) ?>#listing" class="nws-clear">Clear all</a><?php endif; ?>
    <?php if ($total > 3): ?><div class="nws-toggle"><?= view_mode_toggle('events', ['grid', 'list', 'compact', 'detailed'], view_mode_default('events', 'grid')) ?><?= function_exists('site_view_sync_script') ? site_view_sync_script('events') : '' ?></div><?php endif; ?>
  </div>
  <?php endif; ?>

  <div>
    <?php if ($events): ?>
      <?= view_mode_open('events', ['class' => 'nws-host group/vm' . (count($events) === 1 ? ' is-one' : (in_array(count($events), [2, 4], true) ? ' is-even' : '')), 'default' => view_mode_default('events', 'grid')]) ?>
        <?php foreach ($events as $e): ?><?= ne_event_card($e, ['heading' => 'h2']) ?><?php endforeach; ?>
      <?= view_mode_close() ?>
      <?= ne_pagination($pg, $pageUrl, 'Event pages') ?>
    <?php else:
        $other = $tab === 'past' ? 'upcoming' : 'past';
        $acts = '';
        if ($filtered) {
            $acts .= button_link('Clear filters', ne_query_url('events', ['tab' => $tab === 'past' ? 'past' : null]) . '#listing', 'explore', ['icon' => '']);
        }
        if ($tabTotals[$other] > 0) {
            $acts .= button_link('See ' . $tabTotals[$other] . ' ' . ($other === 'past' ? 'past' : 'upcoming') . ' event' . ($tabTotals[$other] === 1 ? '' : 's'), ne_query_url('events', array_merge($state, ['tab' => $other === 'past' ? 'past' : null, 'month' => null])) . '#listing', 'brochure', ['icon' => '']);
        }
        echo ne_empty('calendar-days', $filtered ? 'No events match your filters' : ($tab === 'past' ? 'No past events yet' : 'No upcoming events right now'),
            $filtered ? 'Try another category, month or keyword.' : ($tab === 'past' ? 'Events are listed here after they have taken place.' : 'New events are announced here and on the notice board.'), $acts);
    endif; ?>
  </div>
<?= section_close() ?>

<?= section_open(['bg' => 'light', 'padding' => 'tight', 'label' => 'Related pages', 'class' => 'nws-before-cta']) ?>
  <h2 class="nws-side-title">Related pages</h2>
  <?= ne_linklist($related, 'nws-linkcols') ?>
<?= section_close() ?>
<?php endif; ?>

<?php
site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'See the programs and fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
