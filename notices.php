<?php
/**
 * Notice Board (/notices) — dynamic notice board from the communication module's `notices` table.
 *
 *  - Only website-visible notices for public audiences (everyone / students / parents / alumni / department / course /
 *    semester — never internal faculty or staff notices), publish date reached; drafts and scheduled notices never show.
 *  - Current notices by default (published, not expired) — pinned first, then newest. "Archive" (?archived=1) lists
 *    expired / archived notices, newest expiry first.
 *  - Filters (all server-side, deep-linkable, work without JS): ?category=examination (pills with live counts),
 *    ?q= keyword search (title + text), ?from=YYYY-MM-DD&to=YYYY-MM-DD (publication date), ?page=N (10 per page).
 *  - Grid / List / Compact / Detailed view modes (view_mode_toggle(), remembered per visitor; list by default).
 *  - Filters are shown from 7 notices on, view modes from 4; while no notice exists at all the page shows one message and
 *    related pages.
 *  - A filtered view with few or no results shows the newest notices below. Sidebar: upcoming events, contact card, academic
 *    calendar and the real RSS 2.0 feed (?feed=rss, honours ?category=).
 *  - SEO: unique titles per category / archive / page, canonical without search/date params, noindex for searches,
 *    date ranges, the archive and empty or out-of-range pages, BreadcrumbList + CollectionPage/ItemList JSON-LD.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/notices_events.php';

$now = ne_now();
$perPage = 10;
// list view by default (brief); an explicit per-listing setting (view_mode_notices) still wins over the global default
$viewDefault = in_array((string) setting('view_mode_notices', ''), ['grid', 'list', 'compact', 'detailed'], true) ? (string) setting('view_mode_notices') : 'list';

/* ------------------------------------------------------------------ input */
// ne_get(): scalar values only (?q[]=x etc. are ignored instead of raising "Array to string conversion")
$archived = ne_get('archived') === '1';
$isFeed = ne_get('feed') === 'rss';
$q = mb_substr(trim((string) preg_replace('/\s+/u', ' ', ne_get('q'))), 0, 80);
$words = array_slice(array_values(array_filter(explode(' ', $q), fn ($w) => mb_strlen($w) >= 2)), 0, 6);
$validDate = function ($v): string {
    $v = (string) $v;
    $d = preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? DateTime::createFromFormat('!Y-m-d', $v) : false;
    return $d && $d->format('Y-m-d') === $v ? $v : '';
};
$from = $validDate(ne_get('from'));
$to = $validDate(ne_get('to'));
if ($from !== '' && $to !== '' && $from > $to) {
    [$from, $to] = [$to, $from];
}
$categoryIn = strtolower(ne_get('category'));
$page = max(1, (int) ne_get('page'));

/* ------------------------------------------------------------------ query building */
$scopeWhere = function (string $scope) use ($now): array {
    return ne_notice_where($scope, $now);
};
$filterSql = '';
$filterArgs = [];
foreach ($words as $w) {
    $like = '%' . addcslashes($w, '%_\\') . '%';
    // the description holds rich text: search its visible text, not the markup
    $filterSql .= ' AND (n.title LIKE ? OR ' . ne_text_sql('n.description') . ' LIKE ?)';
    array_push($filterArgs, $like, $like);
}
if ($from !== '') {
    $filterSql .= ' AND COALESCE(n.publish_date, n.created_at) >= ?';
    $filterArgs[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $filterSql .= ' AND COALESCE(n.publish_date, n.created_at) <= ?';
    $filterArgs[] = $to . ' 23:59:59';
}

$scope = $archived ? 'archive' : 'current';
[$baseWhere, $baseArgs] = $scopeWhere($scope);
// category pills: live counts in this scope with the search / date filters applied
$catCounts = ne_try(fn () => db_pairs("SELECT n.category, COUNT(*) FROM notices n WHERE $baseWhere $filterSql GROUP BY n.category", array_merge($baseArgs, $filterArgs)), []);
$knownCats = array_keys(ne_notice_category_meta());
$category = preg_match('/^[a-z_-]{2,30}$/', $categoryIn) && (in_array($categoryIn, $knownCats, true) || isset($catCounts[$categoryIn])) ? $categoryIn : '';
$catSql = $category !== '' ? ' AND n.category = ?' : '';
$catArgs = $category !== '' ? [$category] : [];

// totals of both scopes (for the Current / Archive switch) with every filter applied
$scopeTotals = [];
foreach (['current', 'archive'] as $s) {
    [$w, $a] = $scopeWhere($s);
    $scopeTotals[$s] = (int) ne_try(fn () => db_value("SELECT COUNT(*) FROM notices n WHERE $w $filterSql $catSql", array_merge($a, $filterArgs, $catArgs)), 0);
}
$total = $scopeTotals[$scope];
$pg = paginate($total, $page, $perPage);
$outOfRange = $page > $pg['pages'] && $total > 0;
if ($outOfRange && !$isFeed) {
    // ?page beyond the last page → the last real page (keeps every filter)
    redirect(ne_query_url('notices', array_filter(['category' => $category ?: null, 'q' => $q !== '' ? $q : null, 'from' => $from ?: null, 'to' => $to ?: null, 'archived' => $archived ? '1' : null, 'page' => $pg['pages']])), 302);
}
$order = $archived ? 'COALESCE(n.expiry_date, n.publish_date, n.created_at) DESC, n.id DESC' : 'n.is_pinned DESC, COALESCE(n.publish_date, n.created_at) DESC, n.id DESC';
$notices = $total ? ne_try(fn () => db_all('SELECT ' . ne_notice_columns() . ' ' . ne_notice_from() . " WHERE $baseWhere $filterSql $catSql ORDER BY $order LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset'],
    array_merge([$now], $baseArgs, $filterArgs, $catArgs)), []) : [];

/* ------------------------------------------------------------------ RSS 2.0 feed (?feed=rss[&category=]) */
if ($isFeed) {
    $items = ne_latest_notices(30, [], $category !== '' ? $category : null);
    $catLabel = $category !== '' ? ne_notice_category($category)['label'] . ' ' : '';
    $x = fn ($s) => htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    $self = ne_abs_url('notices', ['feed' => 'rss', 'category' => $category ?: null]);
    header('Content-Type: application/rss+xml; charset=utf-8');
    header('X-Robots-Tag: noindex');
    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<rss version="2.0" xmlns:atom="http://www.w3.org/2005/Atom"><channel>';
    echo '<title>' . $x(setting('institute_short_name', 'GIMT') . ' ' . $catLabel . 'Notices') . '</title>';
    echo '<link>' . $x(ne_abs_url('notices', ['category' => $category ?: null])) . '</link>';
    echo '<description>' . $x('Latest ' . strtolower($catLabel) . 'notices and announcements from ' . institute_name() . '.') . '</description>';
    echo '<language>en-in</language><atom:link href="' . $x($self) . '" rel="self" type="application/rss+xml"/>';
    if ($items) {
        echo '<lastBuildDate>' . date(DATE_RSS, strtotime(ne_notice_date($items[0])) ?: time()) . '</lastBuildDate>';
    }
    foreach ($items as $n) {
        $link = absolute_url('notices/' . $n['slug']);
        $att = ne_attachment($n['attachment'] ?? null, (string) $n['title']);
        echo '<item><title>' . $x($n['title']) . '</title><link>' . $x($link) . '</link><guid isPermaLink="true">' . $x($link) . '</guid>'
            . '<pubDate>' . date(DATE_RSS, strtotime(ne_notice_date($n)) ?: time()) . '</pubDate>'
            . '<category>' . $x(ne_notice_category((string) $n['category'])['label']) . '</category>'
            . '<description>' . $x(ne_excerpt($n['description'] ?? '', 400)) . '</description>'
            . ($att && $att['bytes'] ? '<enclosure url="' . $x(preg_match('#^https?://#', $att['url']) ? $att['url'] : absolute_url(ltrim(substr($att['url'], strlen(base_path())), '/'))) . '" length="' . (int) $att['bytes'] . '" type="' . $x(['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$att['ext']] ?? 'application/octet-stream') . '"/>' : '')
            . '</item>';
    }
    echo '</channel></rss>';
    exit;
}

/* ------------------------------------------------------------------ page data */
[$cw, $ca] = $scopeWhere('current');
$lastUpdate = ne_try(fn () => db_value("SELECT MAX(COALESCE(n.publish_date, n.created_at)) FROM notices n WHERE $cw", $ca));
$events = ne_upcoming_events(3);
$catInfo = $category !== '' ? ne_notice_category($category) : null;
$filtered = $words !== [] || $from !== '' || $to !== '';
// a filtered or archive view with two results or fewer also shows the newest notices
$latest = count($notices) < 3 && ($filtered || $category !== '' || $archived || !$notices) ? ne_latest_notices(4, array_map(fn ($n) => (int) $n['id'], $notices)) : [];

// URL helpers (keep every active filter)
$state = ['category' => $category ?: null, 'q' => $q !== '' ? $q : null, 'from' => $from ?: null, 'to' => $to ?: null, 'archived' => $archived ? '1' : null];
$urlWith = fn (array $over = []) => ne_query_url('notices', array_merge($state, $over));
$pageUrl = fn (int $p) => $urlWith(['page' => $p]) . '#board';

/* ------------------------------------------------------------------ SEO */
$title = ($catInfo ? $catInfo['label'] . ' Notices' : ($archived ? 'Notice Archive' : 'Notice Board — Admissions, Exams & Holidays')) . ($catInfo && $archived ? ' — Archive' : '') . ($pg['page'] > 1 ? ' — Page ' . $pg['page'] : '');
$descr = $catInfo
    ? 'Latest ' . strtolower($catInfo['label']) . ' notices and announcements from ' . institute_name() . ' — publication dates, validity and downloadable circulars.'
    : ($archived ? 'Archive of expired notices and circulars from ' . institute_name() . ' — past admission, examination, holiday and event announcements.'
        : site_meta_description('Official notice board of ' . setting('institute_short_name', 'GIMT') . ', ' . setting('city', 'Noida') . ': admission notices, exam schedules, results, holidays, events, scholarships and deadlines with PDF circulars.'));
$noindex = $filtered || $archived || $outOfRange || ($total === 0);
$canonical = ne_abs_url('notices', ['category' => $category ?: null, 'archived' => $archived ? '1' : null, 'page' => $outOfRange ? null : $pg['page']]);
$schema = [
    ne_breadcrumb_ld(array_values(array_filter([['Home', ''], $catInfo || $archived ? ['Notice Board', 'notices'] : ['Notice Board', null],
        $catInfo ? [$catInfo['label'], null] : ($archived ? ['Archive', null] : null)]))),
    ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => $title, 'description' => $descr, 'url' => $canonical,
     'isPartOf' => ['@type' => 'WebSite', 'name' => institute_name(), 'url' => absolute_url('')],
     'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => $total, 'itemListElement' => array_map(fn ($n, $i) => ['@type' => 'ListItem', 'position' => $pg['offset'] + $i + 1,
         'url' => absolute_url('notices/' . $n['slug']), 'name' => (string) $n['title']], $notices, array_keys($notices))]],
];
site_header([
    'title' => $title,
    'description' => $descr,
    'active' => 'notices',
    'seo' => !$catInfo && !$archived && !$filtered && $pg['page'] === 1 ? ['route', '/notices'] : null,
    'canonical' => $canonical,
    'robots' => $noindex ? 'noindex,follow' : 'index,follow',
    'schema' => $schema,
    // <head> extras: rel prev/next of this listing + the RSS feed (empty hrefs are skipped by the header)
    'head' => [
        ['rel' => 'prev', 'href' => !$outOfRange && $pg['page'] > 1 ? ne_abs_url('notices', array_merge($state, ['page' => $pg['page'] - 1])) : null],
        ['rel' => 'next', 'href' => !$outOfRange && $pg['page'] < $pg['pages'] ? ne_abs_url('notices', array_merge($state, ['page' => $pg['page'] + 1])) : null],
        ['rel' => 'alternate', 'type' => 'application/rss+xml', 'title' => setting('institute_short_name', 'GIMT') . ($catInfo ? ' ' . $catInfo['label'] : '') . ' Notices',
         'href' => ne_abs_url('notices', ['feed' => 'rss', 'category' => $category ?: null])],
    ],
]);

$crumbs = $catInfo ? ['Notice Board' => '/notices', $catInfo['label']] : ($archived ? ['Notice Board' => '/notices', 'Archive'] : ['Notice Board']);
site_form_page_hero(
    $catInfo ? $catInfo['label'] . ' Notices' : ($archived ? 'Notice Archive' : 'Notice Board'),
    $archived ? 'Expired notices, kept here for reference.'
        : 'Official notices for students, parents and applicants: admissions, examinations, results, holidays and fees.',
    $crumbs,
    $lastUpdate && !$archived ? [['clock', 'Last updated ' . date('d M Y', strtotime((string) $lastUpdate))]] : []
);

$catOrder = array_values(array_unique(array_merge(array_values(array_filter($knownCats, fn ($k) => isset($catCounts[$k]))), array_keys($catCounts))));
if ($category !== '' && !in_array($category, $catOrder, true)) {
    $catOrder[] = $category;
}
$scopeTotal = array_sum(array_map('intval', $catCounts));
$anyFilter = $filtered || $category !== '';
$nothing = !$anyFilter && $scopeTotals['current'] === 0 && $scopeTotals['archive'] === 0; // no public notice at all
$showFilters = $anyFilter || $total > 6;                                                  // short lists need no filters
$rss = ne_query_url('notices', ['feed' => 'rss', 'category' => $category ?: null]);
?>

<?php if ($nothing): ?>
<?= section_open(['id' => 'board', 'bg' => 'white']) ?>
  <?= ne_empty_page('megaphone', 'No notices published yet', 'Official notices will be listed here as soon as they are published.',
      button_link('Academic Calendar', '/academics#calendar', 'explore') . button_link('Contact the Office', '/contact', 'brochure', ['icon' => '']), [
          ['Admissions', '/admissions', 'Process, eligibility, fees and important dates'],
          ['Events', '/events', 'Seminars, workshops and activities at GIMT'],
          ['FAQs', '/faq', 'Answers to common questions'],
          ['RSS feed', '/notices?feed=rss', 'Follow new notices in a feed reader'],
      ]) ?>
<?= section_close() ?>
<?php else: ?>

<?= section_open(['id' => 'board', 'bg' => 'white', 'padding' => 'tight', 'class' => 'scroll-mt-24']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="min-w-0 lg:col-span-8">
      <?php if ($showFilters): ?>
      <form method="get" action="<?= e(site_url('notices')) ?>#board" role="search" aria-label="Search notices" class="nws-filters is-wide">
        <div class="nws-filter-main">
          <label for="ne-q" class="form-label">Search notices</label>
          <span class="nws-search-field"><?= icon('search', 'h-5 w-5') ?><input id="ne-q" type="search" name="q" value="<?= e($q) ?>" maxlength="80" class="form-input" placeholder="For example: admit card" autocomplete="off"></span>
        </div>
        <div class="nws-filter-date">
          <label for="ne-from" class="form-label">From</label>
          <input id="ne-from" type="date" name="from" value="<?= e($from) ?>" max="<?= e(date('Y-m-d')) ?>" class="form-input">
        </div>
        <div class="nws-filter-date">
          <label for="ne-to" class="form-label">To</label>
          <input id="ne-to" type="date" name="to" value="<?= e($to) ?>" max="<?= e(date('Y-m-d')) ?>" class="form-input">
        </div>
        <?php if ($category !== ''): ?><input type="hidden" name="category" value="<?= e($category) ?>"><?php endif; ?>
        <?php if ($archived): ?><input type="hidden" name="archived" value="1"><?php endif; ?>
        <button type="submit" class="btn btn-explore">Search</button>
      </form>
      <?php endif; ?>

      <?php if ($showFilters && count($catOrder) > 1): ?>
      <nav class="pill-row scrollbar-none mt-6" aria-label="Filter notices by category">
        <a href="<?= e(ne_query_url('notices', array_merge($state, ['category' => null])) . '#board') ?>" class="chip<?= $category === '' ? ' chip-active' : '' ?>"<?= $category === '' ? ' aria-current="page"' : '' ?>>All<span class="chip-count<?= $category === '' ? ' is-active' : '' ?>"><?= $scopeTotal ?></span></a>
        <?php foreach ($catOrder as $key): $c = ne_notice_category($key); $on = $category === $key; ?>
          <a href="<?= e(ne_query_url('notices', array_merge($state, ['category' => $key])) . '#board') ?>" class="chip<?= $on ? ' chip-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($c['label']) ?><span class="chip-count<?= $on ? ' is-active' : '' ?>"><?= (int) ($catCounts[$key] ?? 0) ?></span></a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>

      <!-- Current / archive switch, number of results, active filters, view modes -->
      <div class="nws-results<?= $showFilters ? '' : ' is-first' ?>" aria-live="polite">
        <?php if ($scopeTotals['archive'] > 0 || $archived): ?>
        <nav class="view-toggle nws-tabs" aria-label="Current or archived notices">
          <a href="<?= e(ne_query_url('notices', array_merge($state, ['archived' => null])) . '#board') ?>" class="view-toggle-btn<?= !$archived ? ' is-active' : '' ?>"<?= !$archived ? ' aria-current="page"' : '' ?>>Current (<?= $scopeTotals['current'] ?>)</a>
          <a href="<?= e(ne_query_url('notices', array_merge($state, ['archived' => '1'])) . '#board') ?>" class="view-toggle-btn<?= $archived ? ' is-active' : '' ?>"<?= $archived ? ' aria-current="page"' : '' ?>>Archive (<?= $scopeTotals['archive'] ?>)</a>
        </nav>
        <?php elseif ($total): ?>
        <p><?= $pg['pages'] > 1 ? $pg['from'] . '–' . $pg['to'] . ' of ' : '' ?><?= $total ?> notice<?= $total === 1 ? '' : 's' ?></p>
        <?php endif; ?>
        <?php
        $remove = [];
        if ($q !== '') {
            $remove[] = ['Search: “' . $q . '”', $urlWith(['q' => null, 'page' => null])];
        }
        if ($from !== '') {
            $remove[] = ['From ' . date('d M Y', strtotime($from)), $urlWith(['from' => null, 'page' => null])];
        }
        if ($to !== '') {
            $remove[] = ['To ' . date('d M Y', strtotime($to)), $urlWith(['to' => null, 'page' => null])];
        }
        if ($catInfo) {
            $remove[] = [$catInfo['label'], $urlWith(['category' => null, 'page' => null])];
        }
        foreach ($remove as [$label, $href]): ?>
          <a href="<?= e($href) ?>#board" class="nws-tag"><?= e($label) ?><?= icon('x', 'h-4 w-4') ?><span class="sr-only"> — remove filter</span></a>
        <?php endforeach; ?>
        <?php if (count($remove) > 1): ?><a href="<?= e(ne_query_url('notices', ['archived' => $archived ? '1' : null])) ?>#board" class="nws-clear">Clear all</a><?php endif; ?>
        <?php if ($total > 3): ?><div class="nws-toggle"><?= view_mode_toggle('notices', ['grid', 'list', 'compact', 'detailed'], $viewDefault) ?><?= function_exists('site_view_sync_script') ? site_view_sync_script('notices') : '' ?></div><?php endif; ?>
      </div>

      <?php if ($notices): ?>
        <?= view_mode_open('notices', ['class' => 'nws-host nws-rows group/vm', 'default' => $viewDefault]) ?>
          <?php foreach ($notices as $n): ?><?= ne_notice_item($n, ['heading' => 'h2', 'highlight' => $words]) ?><?php endforeach; ?>
        <?= view_mode_close() ?>
        <?= ne_pagination($pg, $pageUrl, 'Notice board pages') ?>
      <?php else:
          $actions = '';
          if ($anyFilter) {
              $actions .= button_link('Clear filters', ne_query_url('notices', ['archived' => $archived ? '1' : null]) . '#board', 'explore', ['icon' => '']);
          }
          if (!$archived && $scopeTotals['archive'] > 0) {
              $actions .= button_link('View ' . $scopeTotals['archive'] . ' archived', ne_query_url('notices', array_merge($state, ['archived' => '1'])) . '#board', 'brochure', ['icon' => '']);
          } elseif ($archived && $scopeTotals['current'] > 0) {
              $actions .= button_link('View ' . $scopeTotals['current'] . ' current', ne_query_url('notices', array_merge($state, ['archived' => null])) . '#board', 'brochure', ['icon' => '']);
          }
          echo '<div class="mt-5">' . ne_empty('megaphone',
              $filtered ? 'No notices match your search' : ($catInfo ? 'No ' . ($archived ? 'archived ' : 'current ') . strtolower($catInfo['label']) . ' notices' : ($archived ? 'The archive is empty' : 'No current notices')),
              $filtered ? 'Try a different keyword or a wider date range.' : ($archived ? 'Expired notices will appear here.' : 'New notices are listed here as soon as they are published.'),
              $actions) . '</div>';
      endif; ?>
      <?php if ($latest): ?><div class="mt-10"><?= ne_side_card('Latest notices', 'bell-ring', '<ul class="linklist">' . implode('', array_map('ne_notice_line', $latest)) . '</ul>') ?></div><?php endif; ?>
    </div>

    <aside class="lg:col-span-4" aria-label="More information">
      <div class="space-y-8 lg:sticky lg:top-28">
        <?php
        if ($events) {
            echo ne_side_card('Upcoming events', 'calendar-days', '<ul class="linklist">' . implode('', array_map('ne_event_line', $events)) . '</ul>',
                '<a href="' . e(site_url('events')) . '" class="link-arrow text-[15px]">All events' . icon('arrow-right', 'h-4 w-4') . '</a>');
        }
        echo ne_help_card('Questions about a notice?', 'Call or write to the office during working hours.');
        ?>
        <p class="nws-aside-links"><a href="<?= e(site_url('academics')) ?>#calendar"><?= icon('calendar-range', 'h-4 w-4') ?>Academic calendar</a><a href="<?= e($rss) ?>"><?= icon('rss', 'h-4 w-4') ?>RSS feed<span class="sr-only"> of <?= $catInfo ? e(strtolower($catInfo['label'])) . ' ' : '' ?>notices</span></a></p>
      </div>
    </aside>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php
site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'See the programs and fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
