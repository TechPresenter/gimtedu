<?php
/**
 * News & Blog listing (/blog) — featured stories (page 1 of the unfiltered listing), category pills (blog_categories),
 * tag filter (?tag=), search (?q=), latest / most-read sort (?sort=popular), view modes (Grid / List / Compact /
 * Detailed, remembered per visitor), server-side pagination (?page=, rel prev/next) and popular topics. While no article
 * is published the page shows one message with the newsletter signup (POST /api/public/newsletter) and related pages.
 * Category pages: /blog?category={slug} (unknown slug → 404).
 * SEO: /blog page 1 uses the admin SEO record of route /blog; category pages + their pagination are indexable with a
 * self-referencing canonical; tag / search / sorted views are noindex,follow. CollectionPage + BreadcrumbList JSON-LD.
 * Helpers: includes/partials/news_gallery.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/news_gallery.php'; // also loads notices_events.php: ne_empty(), ne_empty_page()
require_once APP_ROOT . '/app/services/cms.php'; // cms_thin_listing_paths()

/* ------------------------------------------------------------------ request */
$categories = ng_categories();
$catSlug = strtolower(trim((string) (is_string($_GET['category'] ?? null) ? $_GET['category'] : '')));
$category = null;
if ($catSlug !== '') {
    foreach ($categories as $c) {
        if ($c['slug'] === $catSlug) {
            $category = $c;
        }
    }
    if (!$category) {
        ng_not_found('category');
    }
}
$tag = ng_clean_tag($_GET['tag'] ?? '');
$q = ng_clean_query($_GET['q'] ?? '');
$sort = ($_GET['sort'] ?? '') === 'popular' ? 'popular' : 'latest';
$rawPage = $_GET['page'] ?? '1';
$pageNo = is_string($rawPage) && ctype_digit($rawPage) ? max(1, (int) $rawPage) : 1;
$filtered = $tag !== '' || $q !== '' || $sort !== 'latest';
$isBase = !$category && !$filtered;
$params = ['category' => $category['slug'] ?? null, 'tag' => $tag, 'q' => $q, 'sort' => $sort];

/* ------------------------------------------------------------------ data */
$totals = ng_blog_totals();
// featured stories lead the unfiltered listing (page 1); they are excluded from its pages so nothing repeats
$featured = $isBase && $totals['posts'] > 6 ? ng_featured(4) : [];
$filters = ['category_id' => $category['id'] ?? null, 'tag' => $tag, 'q' => $q, 'exclude' => array_map(fn ($p) => (int) $p['id'], $featured)];
$total = ng_count_posts($filters);
$perPage = 9; // three rows of three in the grid view
$pg = paginate($total, $pageNo, $perPage);
if ($pageNo > $pg['pages']) {
    ng_not_found('page');
}
$posts = ng_posts($filters, $perPage, $pg['offset'], $sort);
if ($pg['page'] > 1) {
    $featured = [];
}
$lead = array_shift($featured);
$topics = ng_popular_tags(14);

/* ------------------------------------------------------------------ SEO */
$pageUrl = fn (int $n) => ng_blog_url($params + ['page' => $n]);
$pageAbs = fn (int $n) => ng_blog_abs($params + ['page' => $n]);
$catName = $category['name'] ?? '';
$h1 = $category ? $catName : 'News & Blog';
$titleParts = [$category ? $catName . ' — News & Articles' : 'News & Blog'];
if ($tag !== '') {
    $titleParts[] = 'Tagged “' . $tag . '”';
}
if ($q !== '') {
    $titleParts[] = 'Search “' . $q . '”';
}
if ($sort === 'popular') {
    $titleParts[] = 'Most Read';
}
if ($pg['page'] > 1) {
    $titleParts[] = 'Page ' . $pg['page'];
}
$catDesc = rtrim(trim((string) ($category['description'] ?? '')), '.');
$description = $category
    // short admin descriptions ("Seminars, expert talks …") get the institute context search snippets need
    ? ($catDesc !== '' ? $catDesc . '. ' . (mb_strlen($catDesc) < 110 ? 'Latest ' . $catName . ' news and articles from GIMT, ' . setting('city', 'Noida') . '.' : '') : 'Latest ' . $catName . ' news, stories and articles from Global Institute of Management & Technology (GIMT), Noida.')
    : 'News, achievements, campus stories, events and articles from the students and faculty of Global Institute of Management & Technology (GIMT), Noida.';
$description = trim($description);
if ($pg['page'] > 1) {
    // keep the page number inside the ~158 characters a result snippet shows
    $suffixPg = ' Page ' . $pg['page'] . ' of ' . $pg['pages'] . '.';
    $description = site_meta_description($description, 158 - mb_strlen($suffixPg)) . $suffixPg;
} else {
    $description = site_meta_description($description);
}
$canonical = $pageAbs($pg['page']);
$crumbs = $category ? ['News & Blog' => '/blog', $catName] : ($filtered ? ['News & Blog' => '/blog', $q !== '' ? 'Search results' : ($tag !== '' ? '#' . $tag : 'Most read')] : ['News & Blog']);
$crumbLd = [['Home', ''], ['News & Blog', $category || $filtered ? 'blog' : null]];
if ($category) {
    $crumbLd[] = [$catName, null];
} elseif ($filtered) {
    $crumbLd[] = [$q !== '' ? 'Search results' : ($tag !== '' ? '#' . $tag : 'Most read'), null];
}
$schema = [ng_breadcrumb_ld($crumbLd, $canonical)];
$listed = array_merge($lead ? [$lead] : [], $featured, $posts);
if (!$filtered && $listed) {
    $schema[] = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => implode(' — ', $titleParts), 'description' => $description, 'url' => $canonical,
        'isPartOf' => ['@type' => 'WebSite', 'name' => institute_name(), 'url' => absolute_url('')],
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($listed), 'itemListElement' => array_map(fn ($p, $i) => ['@type' => 'ListItem', 'position' => $pg['offset'] + $i + 1,
            'url' => absolute_url('blog/' . $p['slug']), 'name' => $p['title']], $listed, array_keys($listed))]];
}
$heroImage = $lead['thumbnail'] ?? ($posts[0]['thumbnail'] ?? null);
site_header([
    'title' => implode(' — ', $titleParts),
    'description' => $description,
    'active' => 'blog',
    'seo' => $isBase && $pg['page'] === 1 ? ['route', '/blog'] : null,
    'canonical' => $canonical,
    // empty category pages are thin; so is /blog itself while no post is published (same rule as the sitemap)
    'robots' => $filtered || ($category && $total === 0) || (!$category && isset(cms_thin_listing_paths()['/blog'])) ? 'noindex,follow' : 'index,follow',
    'image' => $heroImage ?: 'assets/images/site/news-campus.jpg',
    'preload' => $lead ? [site_image($lead['thumbnail'] ?? null, 'assets/images/site/news-campus.jpg')] : [],
    'schema' => $schema,
    'head' => [ng_rel_links($pg, $pageAbs)], // rel prev/next of the paginated listing
]);

$nothing = !$filtered && !$category && !$totals['posts']; // no published article at all
$latest = $category ? ng_blog_totals((int) $category['id'])['latest'] : $totals['latest'];
site_form_page_hero(
    $h1,
    $category ? ($catDesc !== '' ? $catDesc . '.' : $catName . ' news and articles from GIMT.') : 'Admission updates, student achievements, events and articles from GIMT.',
    $crumbs,
    $latest ? [['clock', 'Last updated ' . date('d M Y', strtotime($latest))]] : []
);
?>

<?php if ($nothing): ?>
<?= section_open(['id' => 'latest', 'bg' => 'white']) ?>
  <?= ne_empty_page('newspaper', 'No articles published yet', 'News and stories from GIMT will be listed here. Leave your email address to get them by email.', '', [
      ['Notice Board', '/notices', 'Official notices and circulars'],
      ['Events', '/events', 'Seminars, workshops and activities at GIMT'],
      ['Photo Gallery', '/gallery', 'Photos from campus'],
      ['Programs', '/programs', 'UG, PG, diploma and certificate programs'],
  ], ng_newsletter_form('blog-sidebar')) ?>
<?= section_close() ?>
<?php else: ?>

<?php if ($lead): ?>
<!-- Featured stories -->
<section class="section-tight bg-white" aria-labelledby="featured-title">
  <div class="container-site">
    <h2 id="featured-title" class="section-title">Top stories</h2>
    <div class="nws-top<?= $featured ? '' : ' is-single' ?>">
      <?= ng_featured_card($lead) ?>
      <?php if ($featured): ?><ul class="nws-picks"><?php foreach ($featured as $f): ?><?= ng_post_row($f) ?><?php endforeach; ?></ul><?php endif; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Listing -->
<section id="latest" class="section-tight <?= $lead ? 'section-light nws-before-cta' : 'bg-white' ?> scroll-mt-24" aria-labelledby="latest-title">
  <div class="container-site">
    <div class="nws-toolbar is-end">
      <h2 id="latest-title" class="section-title"><?php if ($q !== ''): ?>Results for “<?= e($q) ?>”<?php elseif ($tag !== ''): ?>Articles about <?= e($tag) ?><?php elseif ($sort === 'popular'): ?>Most read articles<?php else: ?>Latest articles<?php endif; ?></h2>
      <?php if ($filtered || $totals['posts'] > 6): ?><?= ng_search_form($q, $category['slug'] ?? null) ?><?php endif; ?>
    </div>

    <?php $usedCats = array_values(array_filter($categories, fn ($c) => (int) $c['posts'] > 0 || ($category['id'] ?? 0) === $c['id']));
    if (count($usedCats) > 1): ?>
      <nav class="pill-row scrollbar-none mt-6" aria-label="News categories">
        <a href="<?= e(ng_blog_url(['sort' => $sort])) ?>#latest" class="chip<?= !$category ? ' chip-active' : '' ?>"<?= !$category ? ' aria-current="page"' : '' ?>>All<span class="chip-count<?= !$category ? ' is-active' : '' ?>"><?= (int) $totals['posts'] ?></span></a>
        <?php foreach ($usedCats as $c): $on = ($category['id'] ?? 0) === $c['id']; ?>
          <a href="<?= e(ng_blog_url(['category' => $c['slug'], 'sort' => $sort])) ?>#latest" class="chip<?= $on ? ' chip-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($c['name']) ?><span class="chip-count<?= $on ? ' is-active' : '' ?>"><?= (int) $c['posts'] ?></span></a>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>

    <?php if ($total && ($filtered || $total > 3)): ?>
    <div class="nws-results">
      <p><?= number_format($total) . ($lead ? ' more' : '') . ' article' . ($total === 1 ? '' : 's') ?></p>
      <?php if ($q !== ''): ?><a href="<?= e(ng_blog_url(['category' => $params['category'], 'tag' => $tag, 'sort' => $sort])) ?>#latest" class="nws-tag">“<?= e(str_limit($q, 40)) ?>”<?= icon('x', 'h-4 w-4') ?><span class="sr-only">Remove search filter</span></a><?php endif; ?>
      <?php if ($tag !== ''): ?><a href="<?= e(ng_blog_url(['category' => $params['category'], 'q' => $q, 'sort' => $sort])) ?>#latest" class="nws-tag"><?= e($tag) ?><?= icon('x', 'h-4 w-4') ?><span class="sr-only">Remove topic filter</span></a><?php endif; ?>
      <?php if ($tag !== '' && $q !== ''): ?><a href="<?= e(ng_blog_url(['category' => $params['category']])) ?>#latest" class="nws-clear">Clear all</a><?php endif; ?>
      <?php if ($total > 3): ?>
      <div class="nws-sort">
        <div class="view-toggle" role="group" aria-label="Sort articles">
          <a href="<?= e(ng_blog_url(['sort' => 'latest'] + $params)) ?>#latest" class="view-toggle-btn<?= $sort === 'latest' ? ' is-active' : '' ?>"<?= $sort === 'latest' ? ' aria-current="true"' : '' ?>>Latest</a>
          <a href="<?= e(ng_blog_url(['sort' => 'popular'] + $params)) ?>#latest" class="view-toggle-btn<?= $sort === 'popular' ? ' is-active' : '' ?>"<?= $sort === 'popular' ? ' aria-current="true"' : '' ?>>Most read</a>
        </div>
      </div>
      <div class="nws-toggle !ml-0"><?= view_mode_toggle('news') ?><?= function_exists('site_view_sync_script') ? site_view_sync_script('news') : '' ?></div>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <div class="mt-6">
      <?php if ($posts): ?>
        <?= view_mode_open('news', ['class' => 'nws-host' . (count($posts) === 1 ? ' is-one' : (in_array(count($posts), [2, 4], true) ? ' is-even' : ''))]) ?>
          <?php foreach ($posts as $p): ?><?= ng_post_card($p) ?><?php endforeach; ?>
        <?= view_mode_close() ?>
        <?= ng_pagination($pg, $pageUrl, 'News pagination', 'articles') ?>
      <?php elseif ($filtered || $category): ?>
        <?= ne_empty('search-check', $filtered ? 'No matching articles' : 'No ' . $catName . ' articles yet',
            $filtered ? 'Try a different keyword or check the spelling.' : 'New stories in this category will appear here once they are published.',
            button_link('View All Articles', ng_blog_url() . '#latest', 'explore', ['icon' => ''])
            . ($category && ($tag !== '' || $q !== '') ? button_link('All ' . $catName . ' articles', ng_blog_url(['category' => $category['slug']]) . '#latest', 'brochure', ['icon' => '']) : '')) ?>
      <?php else: ?>
        <p class="text-slate-600">The stories above are our latest. New articles appear here as they are published.</p>
      <?php endif; ?>
    </div>

    <?php if (count($topics) > 2): ?>
    <div class="nws-topics">
      <h2 class="nws-side-title">Popular topics</h2>
      <ul class="flex flex-wrap gap-2">
        <?php foreach ($topics as $t): $on = $tag === $t['key']; ?>
          <li><a href="<?= e(ng_blog_url(['tag' => $t['key']])) ?>#latest" class="nws-tag<?= $on ? ' is-active' : '' ?>"<?= $on ? ' aria-current="true"' : '' ?>><?= e($t['tag']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>

<?php site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'Join a campus where students learn, build projects and compete, with placement assistance. Admissions are open for UG, PG and diploma programs.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
