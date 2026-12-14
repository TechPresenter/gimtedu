<?php
/**
 * Photo gallery.
 *   /gallery              albums grid (cover, title, photo/video count, date, description), category filter (?category=,
 *                         noindex), server-side pagination (?page=, rel prev/next), latest stories. A single album is
 *                         shown with its photos directly.
 *   /gallery/{slug}       album view (the router passes ?slug=): title, GalleryLightbox island over the photos (arrows,
 *                         ←/→ keys, swipe, zoom, thumbnails, captions), videos (YouTube / Vimeo / MP4 in the lightbox),
 *                         share links, related albums. Unknown or unpublished album → 404.
 * Data: galleries (status = 'published', admin sort order), gallery_items + media (path, size, alt text, captions).
 * SEO: route /gallery (admin SEO record) on the listing, canonical URLs, CollectionPage / ImageGallery + BreadcrumbList
 * JSON-LD, lazy images with dimensions. Helpers: includes/partials/news_gallery.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/news_gallery.php'; // also loads notices_events.php: ne_empty(), ne_empty_page()
require_once APP_ROOT . '/app/services/cms.php'; // cms_thin_listing_paths()
require_once APP_ROOT . '/app/services/seo_schema.php'; // seo_ld_org_ref(): publisher = the site organisation @id

$slug = strtolower(trim((string) (is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '')));

/* ================================================================== album view */
if ($slug !== '') {
    $album = ng_album_by_slug($slug);
    if (!$album) {
        ng_not_found('album');
    }
    [$photos, $videos] = ng_album_items($album);
    $title = (string) $album['title'];
    $catLabel = !empty($album['category']) ? ng_album_category_label($album['category']) : '';
    $dateLabel = !empty($album['event_date']) ? date('d M Y', strtotime($album['event_date'])) : '';
    $cover = $album['cover'] !== '' ? $album['cover'] : ($photos[0]['path'] ?? 'assets/images/site/campus-building.jpg');
    $nP = count($photos);
    $nV = count($videos);
    $countLabel = $nP . ' photo' . ($nP === 1 ? '' : 's') . ($nV ? ' · ' . $nV . ' video' . ($nV === 1 ? '' : 's') : '');
    $desc = trim((string) $album['description']);
    $metaDesc = ($desc !== '' ? $desc . ' ' : '') . $countLabel . ' from ' . $title . ' at GIMT, ' . setting('city', 'Noida') . ($dateLabel ? ' (' . $dateLabel . ')' : '') . '.';
    $canonical = ng_gallery_abs($album['slug']);
    // related: same category first, then the admin order
    $others = ng_albums(null, 24, 0, [(int) $album['id']]);
    usort($others, fn ($a, $b) => [(string) $b['category'] === (string) $album['category'], (int) $a['sort_order'], (int) $a['id']] <=> [(string) $a['category'] === (string) $album['category'], (int) $b['sort_order'], (int) $b['id']]);
    $related = array_slice($others, 0, 3);

    $images = [];
    foreach (array_slice($photos, 0, 60) as $p) {
        $images[] = array_filter(['@type' => 'ImageObject', 'contentUrl' => ng_abs($p['path']), 'caption' => $p['caption'] !== '' ? $p['caption'] : $p['alt'],
            'width' => $p['width'], 'height' => $p['height']], fn ($v) => $v !== null && $v !== '');
    }
    $schema = [
        ng_breadcrumb_ld([['Home', ''], ['Gallery', 'gallery'], [$title, null]], $canonical),
        array_filter(['@context' => 'https://schema.org', '@type' => 'ImageGallery', 'name' => $title, 'description' => $metaDesc, 'url' => $canonical,
            'datePublished' => !empty($album['event_date']) ? $album['event_date'] : null, 'image' => $images ?: null,
            'isPartOf' => ['@type' => 'CollectionPage', 'name' => 'Photo Gallery', 'url' => ng_gallery_abs()],
            'publisher' => seo_ld_org_ref()], fn ($v) => $v !== null),
    ];
    site_header([
        'title' => $title . ' — Photo Gallery',
        'description' => str_limit($metaDesc, 300),
        'active' => 'gallery',
        'seo' => ['route', '/gallery/' . $album['slug']], // admin SEO record of this URL (Website → SEO → Routes), if any
        'canonical' => $canonical,
        'robots' => isset(cms_thin_listing_paths()['/gallery/' . $album['slug']]) ? 'noindex,follow' : null, // < 3 photos: thin
        'image' => $cover,
        'schema' => $schema,
    ]);
    $facts = [];
    if ($dateLabel) {
        $facts[] = ['calendar-days', $dateLabel];
    }
    if ($nP || $nV) {
        $facts[] = ['images', $countLabel];
    }
    site_form_page_hero($title, $desc, ['Gallery' => '/gallery', $title], $facts);
    [$layout, $cols, $layoutClass] = ng_photo_layout($photos);
    ?>

<section id="photos" class="section-tight scroll-mt-24 bg-white" aria-labelledby="photos-title">
  <div class="container-site">
    <h2 id="photos-title" class="sr-only"><?= $nP || !$nV ? 'Photos' : 'Videos' ?></h2>
    <?php if ($nP): ?>
      <?= ng_photo_grid($photos, ['columns' => $cols, 'layout' => $layout, 'class' => $layoutClass, 'ariaLabel' => $title . ' — photos']) ?>
    <?php elseif (!$nV): ?>
      <?= ne_empty('images', 'Photos are being added to this album', 'Please check back soon, or look at the other albums.', button_link('All Albums', '/gallery', 'explore', ['icon' => ''])) ?>
    <?php endif; ?>

    <?php if ($nV): ?>
      <div class="<?= $nP ? 'mt-12' : '' ?>">
        <?php if ($nP): ?><h2 class="mb-5 font-display text-2xl font-extrabold text-brand-900">Videos</h2><?php endif; ?>
        <?= ng_video_grid($videos, site_image($cover)) ?>
      </div>
    <?php endif; ?>

    <?php if ($nP || $nV): ?>
    <div class="nws-foot"><?= ng_share_buttons($canonical, $title . ' — GIMT Photo Gallery') ?><?php if (!$related): ?><a href="<?= e(ng_gallery_url()) ?>" class="link-arrow text-[15px]">Photo gallery<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?></div>
    <?php endif; ?>
  </div>
</section>

<?php if ($related): ?>
<?= section_open(['id' => 'more-albums', 'bg' => 'light', 'padding' => 'tight', 'class' => 'nws-before-cta']) ?>
  <?= section_heading('More albums', '', '', 'left', '<a href="' . e(ng_gallery_url()) . '" class="link-arrow text-[15px]">All albums' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="nws-cards<?= count($related) < 3 ? ' is-even' : '' ?>">
    <?php foreach ($related as $a): ?><?= ng_album_card($a) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?= ng_share_script() ?>
<?php site_footer([
        'cta_title' => 'Visit the campus',
        'cta_text' => 'Book a visit to see the classrooms, computer lab and library, or apply online now.',
        'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
        'cta_secondary' => ['label' => 'Book a Campus Visit', 'url' => '/contact?type=campus_visit#message', 'icon' => 'calendar-check'],
    ]);
    exit;
}

/* ================================================================== albums listing */
$categories = ng_album_categories();
$catKey = strtolower(trim((string) (is_string($_GET['category'] ?? null) ? $_GET['category'] : '')));
$category = null;
if ($catKey !== '') {
    foreach ($categories as $c) {
        if (strtolower($c['key']) === $catKey) {
            $category = $c;
        }
    }
    if (!$category) {
        ng_not_found('album');
    }
}
$rawPage = $_GET['page'] ?? '1';
$pageNo = is_string($rawPage) && ctype_digit($rawPage) ? max(1, (int) $rawPage) : 1;
$perPage = 12;
$total = ng_album_total($category['key'] ?? null);
$pg = paginate($total, $pageNo, $perPage);
if ($pageNo > $pg['pages']) {
    ng_not_found('album');
}
$albums = ng_albums($category['key'] ?? null, $perPage, $pg['offset']);
$totals = ng_gallery_totals();
$stories = ng_posts([], 3);
$isBase = !$category;

$params = ['category' => $category['key'] ?? null];
$pageUrl = fn (int $n) => ng_gallery_url(null, $params + ['page' => $n]);
$pageAbs = fn (int $n) => ng_gallery_abs(null, $params + ['page' => $n]);
$canonical = $pageAbs($pg['page']);
$titleText = 'Photo Gallery' . ($category ? ' — ' . $category['label'] : '') . ($pg['page'] > 1 ? ' — Page ' . $pg['page'] : '');
// events, fests and convocation are named only while an album of that category is published
$catKeys = array_column($categories, 'key');
$eventWords = array_values(array_intersect_key(['events' => 'events', 'cultural' => 'fests', 'sports' => 'sports', 'convocation' => 'convocation'], array_flip($catKeys)));
$description = 'Photos of classrooms, labs, the library and student activities at Global Institute of Management & Technology (GIMT), ' . setting('city', 'Noida') . ($eventWords ? ', with ' . implode(', ', $eventWords) : '')
    . ($category ? ' (' . $category['label'] . ')' : '') . '.' . ($pg['page'] > 1 ? ' Page ' . $pg['page'] . ' of ' . $pg['pages'] . '.' : '');
$schema = [ng_breadcrumb_ld($category ? [['Home', ''], ['Gallery', 'gallery'], [$category['label'], null]] : [['Home', ''], ['Gallery', null]], $canonical)];
if ($isBase && $albums) {
    $schema[] = ['@context' => 'https://schema.org', '@type' => 'CollectionPage', 'name' => 'Photo Gallery', 'description' => $description, 'url' => $canonical,
        'mainEntity' => ['@type' => 'ItemList', 'numberOfItems' => count($albums), 'itemListElement' => array_map(fn ($a, $i) => array_filter(['@type' => 'ListItem', 'position' => $pg['offset'] + $i + 1,
            'url' => ng_gallery_abs($a['slug']), 'name' => $a['title'], 'image' => $a['cover'] !== '' ? ng_abs($a['cover']) : null]), $albums, array_keys($albums))]];
}
$heroCover = $albums[0]['cover'] ?? '';
ng_site_header([
    'title' => $titleText,
    'description' => $description,
    'active' => 'gallery',
    'seo' => $isBase && $pg['page'] === 1 ? ['route', '/gallery'] : null,
    'canonical' => $canonical,
    // category views are filtered duplicates; the hub is thin while fewer than 3 photos are published (as in the sitemap)
    'robots' => $category || isset(cms_thin_listing_paths()['/gallery']) ? 'noindex,follow' : 'index,follow',
    'image' => $heroCover !== '' ? $heroCover : 'assets/images/site/students-atrium.jpg',
    'schema' => $schema,
], ng_rel_links($pg, $pageAbs));

$single = $total === 1 && $albums && !$category ? $albums[0] : null; // one album: its photos are shown here directly
[$photos] = $single ? ng_album_items($single) : [[]];
site_form_page_hero(
    'Photo Gallery',
    $category ? $category['label'] . ' albums from GIMT.' : 'Photos of classrooms, labs, the library and student activities at GIMT.',
    $category ? ['Gallery' => '/gallery', $category['label']] : ['Gallery']
);
?>

<section id="albums" class="section-tight scroll-mt-24 bg-white" aria-labelledby="albums-title">
  <div class="container-site">
    <?php if ($single && $photos): [$layout, $cols, $layoutClass] = ng_photo_layout(array_slice($photos, 0, 12)); ?>
      <div class="nws-toolbar is-end">
        <h2 id="albums-title" class="section-title"><?= e($single['title']) ?></h2>
        <a href="<?= e(ng_gallery_url((string) $single['slug'])) ?>" class="link-arrow text-[15px]">Open the album<?= icon('arrow-right', 'h-4 w-4') ?></a>
      </div>
      <?php if (trim((string) $single['description']) !== ''): ?><p class="mt-2 max-w-2xl text-slate-600"><?= e($single['description']) ?></p><?php endif; ?>
      <div class="mt-6"><?= ng_photo_grid(array_slice($photos, 0, 12), ['columns' => $cols, 'layout' => $layout, 'class' => $layoutClass, 'ariaLabel' => $single['title'] . ' — photos']) ?></div>
    <?php elseif ($albums): ?>
      <h2 id="albums-title" class="section-title"><?= $category ? e($category['label']) . ' albums' : 'Albums' ?></h2>
      <?php if (count($categories) > 1): ?>
        <nav class="pill-row scrollbar-none mt-6" aria-label="Album categories">
          <a href="<?= e(ng_gallery_url()) ?>#albums" class="chip<?= !$category ? ' chip-active' : '' ?>"<?= !$category ? ' aria-current="page"' : '' ?>>All<span class="chip-count<?= !$category ? ' is-active' : '' ?>"><?= (int) $totals['albums'] ?></span></a>
          <?php foreach ($categories as $c): $on = ($category['key'] ?? '') === $c['key']; ?>
            <a href="<?= e(ng_gallery_url(null, ['category' => $c['key']])) ?>#albums" class="chip<?= $on ? ' chip-active' : '' ?>"<?= $on ? ' aria-current="page"' : '' ?>><?= e($c['label']) ?><span class="chip-count<?= $on ? ' is-active' : '' ?>"><?= (int) $c['count'] ?></span></a>
          <?php endforeach; ?>
        </nav>
      <?php endif; ?>
      <div class="nws-cards mt-6<?= count($albums) === 1 ? ' is-one' : (in_array(count($albums), [2, 4], true) ? ' is-even' : '') ?>">
        <?php foreach ($albums as $a): ?><?= ng_album_card($a) ?><?php endforeach; ?>
      </div>
      <?= ng_pagination($pg, $pageUrl, 'Gallery pagination', 'albums') ?>
    <?php else: ?>
      <h2 id="albums-title" class="sr-only">Albums</h2>
      <?= ne_empty_page('images', 'No photo albums published yet', 'Photos from campus will be added here.',
          button_link('See the Campus', '/campus', 'explore') . button_link('Book a Campus Visit', '/contact?type=campus_visit#message', 'brochure', ['icon' => '']), [
              ['News & Blog', '/blog', 'News and articles from GIMT'],
              ['Events', '/events', 'Seminars, workshops and activities at GIMT'],
              ['Academics', '/academics', 'Departments and academic calendar'],
          ]) ?>
    <?php endif; ?>
  </div>
</section>

<?php if ($stories): ?>
<?= section_open(['id' => 'stories', 'bg' => 'light', 'padding' => 'tight', 'class' => 'nws-before-cta']) ?>
  <?= section_heading('News from campus', '', '', 'left', '<a href="' . e(site_url('blog')) . '" class="link-arrow text-[15px]">All articles' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="nws-cards<?= count($stories) < 3 ? ' is-even' : '' ?>">
    <?php foreach ($stories as $p): ?><?= ng_post_card($p, ['show_extra' => false]) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php site_footer([
    'cta_title' => 'Visit the campus',
    'cta_text' => 'Book a visit to see the classrooms, computer lab and library, or apply online now.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Book a Campus Visit', 'url' => '/contact?type=campus_visit#message', 'icon' => 'calendar-check'],
]);
