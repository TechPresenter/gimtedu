<?php
/**
 * Site search (/search?q=…&type=…&page=…) — programs, CMS pages (incl. policies), news, events, notices, faculty
 * (public fields only), FAQs and galleries; a type is searched only when its public page exists (cp_search_types()).
 * All results: grouped, top hits per type with counts and "View all" links; one type: paginated list (10 per page).
 * Every word must match (AND); title matches rank first; matches are highlighted. Empty state with suggestions.
 * Always noindex,follow (canonical /search). The header search overlay submits here.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/errors.php';
require_once __DIR__ . '/includes/partials/content.php';

$types = cp_search_types();
$q = trim((string) preg_replace('/\s+/u', ' ', cp_query('q', 100)));
$type = cp_query('type', 20) ?: 'all';
$type = isset($types[$type]) ? $type : 'all';
$pageNo = max(1, (int) cp_query('page', 6));
$words = cp_search_words($q);
$perPage = 10;
$perGroup = 4;

$counts = [];
$groups = [];
$pg = null;
if ($words) {
    foreach (array_keys($types) as $t) {
        if ($type === 'all') {
            $res = cp_search_type($t, $words, $perGroup);
            $counts[$t] = $res['total'];
            if ($res['rows']) {
                $groups[$t] = $res['rows'];
            }
        } elseif ($t !== $type) {
            $counts[$t] = cp_search_type($t, $words, 0)['total'];
        }
    }
    if ($type !== 'all') {
        $total = cp_search_type($type, $words, 0)['total'];
        $pg = paginate($total, $pageNo, $perPage);
        $res = $total ? cp_search_type($type, $words, $perPage, $pg['offset']) : ['rows' => []];
        $counts[$type] = $total;
        if ($res['rows']) {
            $groups[$type] = $res['rows'];
        }
    }
}
$total = array_sum($counts);
$link = function (array $params): string {
    $params = array_filter($params, fn ($v) => $v !== '' && $v !== null && $v !== 'all' && $v !== 1);
    return site_url('search') . ($params ? '?' . http_build_query($params) : '');
};
header('X-Robots-Tag: noindex, follow');
$c = cp_contact();

// Suggestions for an empty result: program names that resemble the query + popular topics.
$didYouMean = [];
if ($words && !$total) {
    foreach (site_programs() as $p) {
        foreach ([(string) $p['name'], (string) ($p['short_name'] ?? '')] as $cand) {
            if ($cand === '') {
                continue;
            }
            similar_text(mb_strtolower($q), mb_strtolower($cand), $pct);
            $lev = levenshtein(mb_strtolower(mb_substr($q, 0, 60)), mb_strtolower(mb_substr($cand, 0, 60)));
            if ($pct >= 55 || ($lev <= 2 && mb_strlen($q) >= 3)) {
                $didYouMean[$cand] = $pct;
            }
        }
    }
    arsort($didYouMean);
    $didYouMean = array_slice(array_keys($didYouMean), 0, 4);
}
$topics = array_values(array_unique(array_merge(
    array_slice(array_values(array_filter(array_map(fn ($p) => (string) ($p['short_name'] ?? ''), site_programs()))), 0, 5),
    ['Admissions', 'Fees', 'Scholarship', 'Courses', 'Placement', 'Eligibility']
)));

/** Popular pages as a link list. */
$popularList = fn (int $n): string => '<ul class="linklist">' . implode('', array_map(fn ($l) => '<li><a href="' . e(site_url(ltrim($l[1], '/'))) . '"><span class="min-w-0 flex-1"><span class="linklist-title">' . e($l[0])
    . '</span><span class="linklist-text">' . e($l[3]) . '</span></span>' . icon('arrow-right') . '</a></li>', array_slice(cp_popular_links(), 0, $n))) . '</ul>';
site_header([
    'title' => $q !== '' ? 'Search: ' . $q : 'Search',
    'description' => 'Search programs, admissions information, policies, faculty, FAQs and news on the ' . institute_name() . ' website.',
    'active' => 'search',
    'robots' => 'noindex,follow',
    'canonical' => absolute_url('search'),
    'loader' => false,
]);

$form = '<form action="' . e(site_url('search')) . '" method="get" role="search" class="nws-search is-large">'
    . '<label for="search-q" class="sr-only">Search the website</label>'
    . '<span class="nws-search-field">' . icon('search', 'h-5 w-5')
    . '<input id="search-q" name="q" type="search" value="' . e($q) . '" maxlength="100" placeholder="Programs, admissions, policies…" class="form-input"' . ($q === '' ? ' autofocus' : '') . '>'
    . '<button type="button" class="voice-btn" data-voice-input="#search-q" data-voice-submit aria-label="Search by voice" title="Search by voice" hidden>' . icon('mic', 'h-5 w-5') . '</button></span>'
    . ($type !== 'all' ? '<input type="hidden" name="type" value="' . e($type) . '">' : '')
    . '<button type="submit" class="btn btn-explore">Search</button></form>';
$hitTypes = array_filter($counts);
$showTypes = count($hitTypes) > 1 || $type !== 'all'; // one type of result needs no filter and no group heading
// "/programs/mba" → "Programs"; the page's own place on the website instead of a raw address
$place = function (string $url): string {
    $path = trim((string) parse_url($url, PHP_URL_PATH), '/');
    $base = trim(base_path(), '/');
    $path = $base !== '' && str_starts_with($path, $base . '/') ? substr($path, strlen($base) + 1) : $path;
    $parent = str_contains($path, '/') ? explode('/', $path)[0] : '';
    return ['programs' => 'Programs', 'blog' => 'News & Blog', 'events' => 'Events', 'notices' => 'Notice Board', 'gallery' => 'Photo Gallery', 'page' => ''][$parent] ?? '';
};
?>
<section class="form-hero">
  <div class="container-site form-hero-inner">
    <nav aria-label="Breadcrumb"><ol class="page-hero-crumbs"><li><a href="<?= e(site_url('')) ?>" class="underline-grow">Home</a></li><li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5 opacity-60') ?></li><li class="font-medium" aria-current="page">Search</li></ol></nav>
    <h1 class="form-hero-title">Search</h1>
    <?= $form ?>
    <p class="nws-found" role="status"><?php if ($words): ?><?= $total ? number_format($total) : 'No' ?> result<?= $total === 1 ? '' : 's' ?> for “<?= e($q) ?>”<?php elseif ($q !== ''): ?>Please type at least two letters to search.<?php else: ?>Find programs, admission details, policies, FAQs and more.<?php endif; ?></p>
  </div>
</section>

<?= section_open(['id' => 'results', 'padding' => 'tight']) ?>
  <?php if ($total && $showTypes): ?>
    <nav class="pill-row scrollbar-none mb-8" aria-label="Filter results by type">
      <a href="<?= e($link(['q' => $q])) ?>" class="chip<?= $type === 'all' ? ' chip-active' : '' ?>"<?= $type === 'all' ? ' aria-current="page"' : '' ?>>All<span class="chip-count<?= $type === 'all' ? ' is-active' : '' ?>"><?= number_format($total) ?></span></a>
      <?php foreach ($types as $t => $meta): if (empty($counts[$t]) && $t !== $type) continue; ?>
        <a href="<?= e($link(['q' => $q, 'type' => $t])) ?>" class="chip<?= $type === $t ? ' chip-active' : '' ?>"<?= $type === $t ? ' aria-current="page"' : '' ?>><?= e($meta['label']) ?><span class="chip-count<?= $type === $t ? ' is-active' : '' ?>"><?= number_format((int) ($counts[$t] ?? 0)) ?></span></a>
      <?php endforeach; ?>
    </nav>
  <?php endif; ?>
  <?php if ($groups): ?>
    <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
      <div class="min-w-0 space-y-10 lg:col-span-8">
        <?php foreach ($groups as $t => $rows): ?>
          <section aria-labelledby="res-<?= e($t) ?>">
            <div class="<?= $showTypes && $type === 'all' ? 'mb-4 flex items-baseline justify-between gap-4' : 'sr-only' ?>">
              <h2 id="res-<?= e($t) ?>" class="font-display text-2xl font-extrabold text-brand-900"><?= e($types[$t]['label']) ?></h2>
              <?php if ($type === 'all' && $counts[$t] > count($rows)): ?>
                <a href="<?= e($link(['q' => $q, 'type' => $t])) ?>" class="link-arrow shrink-0 text-[15px]">View all <?= number_format((int) $counts[$t]) ?><span class="sr-only"> <?= e(strtolower($types[$t]['label'])) ?> results</span><?= icon('arrow-right', 'h-4 w-4') ?></a>
              <?php endif; ?>
            </div>
            <ol class="nws-hits"<?= $type !== 'all' && $pg ? ' start="' . (int) $pg['from'] . '"' : '' ?>>
              <?php foreach ($rows as $r): $where = implode(' · ', array_unique(array_filter([$showTypes && $type === 'all' ? '' : $place((string) $r['url']), $r['meta'] === 'Page' ? '' : (string) $r['meta']]))); ?>
                <li>
                  <h3><a href="<?= e($r['url']) ?>" class="stretched-link"><?= cp_highlight($r['title'], $words) ?></a></h3>
                  <?php if ($where !== ''): ?><p class="nws-hit-place"><?= e($where) ?></p><?php endif; ?>
                  <?php if ($r['snippet'] !== ''): ?><p class="nws-hit-text"><?= cp_highlight($r['snippet'], $words) ?></p><?php endif; ?>
                </li>
              <?php endforeach; ?>
            </ol>
          </section>
        <?php endforeach; ?>
        <?php if ($pg && $pg['pages'] > 1): ?>
          <div><?= cp_pagination($pg, fn ($n) => $link(['q' => $q, 'type' => $type, 'page' => $n]), 'Search results pages') ?>
          <p class="mt-3 text-center text-[14px] text-slate-600">Showing <?= (int) $pg['from'] ?>–<?= (int) $pg['to'] ?> of <?= number_format((int) $pg['total']) ?></p></div>
        <?php endif; ?>
      </div>
      <aside class="lg:col-span-4" aria-label="More help">
        <div class="space-y-6 lg:sticky lg:top-28">
          <?= cp_help_card($c) ?>
          <?php if (cp_route_ok('/faq')): ?><a href="<?= e(site_url('faq?q=' . rawurlencode($q))) ?>#faq-list" class="link-arrow text-[15px]">Search the FAQs for “<?= e(str_limit($q, 30)) ?>”<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
        </div>
      </aside>
    </div>
  <?php else: ?>
    <div class="nws-start">
      <div>
        <?php if ($words && $total): /* the chosen type has no result, other types do */ ?>
          <h2 class="nws-side-title">No results in <?= e($types[$type]['label']) ?></h2>
          <p class="text-slate-600"><a href="<?= e($link(['q' => $q])) ?>" class="font-semibold text-brand-900 underline underline-offset-4">See all <?= number_format($total) ?> result<?= $total === 1 ? '' : 's' ?></a> or choose another type above.</p>
        <?php elseif ($words): ?>
          <h2 class="nws-side-title">Try another search</h2>
          <p class="text-slate-600">Check the spelling, or use fewer or more general words.</p>
        <?php endif; ?>
        <?php if ($didYouMean): ?>
          <h2 class="nws-side-title mt-8">Did you mean</h2>
          <div class="flex flex-wrap gap-2"><?php foreach ($didYouMean as $s): ?><a href="<?= e($link(['q' => $s])) ?>" class="chip"><?= e($s) ?></a><?php endforeach; ?></div>
        <?php endif; ?>
        <h2 class="nws-side-title<?= $words ? ' mt-8' : '' ?>">Popular searches</h2>
        <div class="flex flex-wrap gap-2"><?php foreach (array_diff($topics, $didYouMean) as $t): ?><a href="<?= e($link(['q' => $t])) ?>" class="chip"><?= e($t) ?></a><?php endforeach; ?></div>
        <?php if ($words): ?><p class="mt-8 text-slate-600">Not finding it? <a href="<?= e(site_url('contact')) ?>#message" class="font-semibold text-brand-900 underline underline-offset-4" data-modal-open="#enquiry-modal">Request a call back</a> or call <a href="<?= e(cp_tel($c['phone'])) ?>" class="whitespace-nowrap font-semibold text-brand-900 underline underline-offset-4"><?= e($c['phone']) ?></a>.</p><?php endif; ?>
      </div>
      <div>
        <h2 class="nws-side-title">Popular pages</h2>
        <?= $popularList(6) ?>
      </div>
    </div>
  <?php endif; ?>
<?= section_close() ?>
<?php site_footer(['cta' => false]);
