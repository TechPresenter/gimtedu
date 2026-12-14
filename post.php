<?php
/**
 * News / blog article (/blog/{slug} — the router passes ?slug=). Header (breadcrumbs with category, title, excerpt, one
 * line with author, date, reading time, reads), cover image, rich content (sanitised, styled typography, heading anchors),
 * table of contents for long posts, topics, share row (WhatsApp, email; copy link + native share with JS), author (people
 * only), previous / next article, sticky sidebar (contents, admissions card), related articles and the admission CTA band.
 * The newsletter signup is in the footer.
 * Visibility: published posts whose publish time has passed (and due scheduled posts); drafts, future posts and unknown
 * slugs are 404 for visitors. Signed-in staff with blog.view see a noindex preview of drafts.
 * SEO: seo_settings entity "post" (title/description/robots/OG via the header), og:type article + article:* meta,
 * canonical /blog/{slug}, BlogPosting + BreadcrumbList JSON-LD. Views are counted once per session.
 * Helpers: includes/partials/news_gallery.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/news_gallery.php';
require_once APP_ROOT . '/app/services/seo_schema.php'; // seo_ld_org_ref(): author / publisher = the site organisation @id

$slug = strtolower(trim((string) (is_string($_GET['slug'] ?? null) ? $_GET['slug'] : '')));
$post = $slug !== '' ? ng_post_by_slug($slug) : null;
$preview = false;
if (!$post && $slug !== '' && ($post = ng_post_preview($slug))) {
    $preview = true;
}
if (!$post) {
    ng_not_found('post');
}

/* ------------------------------------------------------------------ data */
$id = (int) $post['id'];
[$body, $toc, $words] = ng_article_html($post['content'] ?? '');
$mins = ng_reading_minutes((int) $post['words']); // same estimate as the listing cards
$author = ng_author($post);
[$typeLabel, $typeIcon] = ng_type_meta($post['type'] ?? null);
$tags = ng_tags($post['tags'] ?? '');
$url = absolute_url('blog/' . $post['slug']);
$imgPath = trim((string) ($post['thumbnail'] ?? '')) ?: 'assets/images/site/news-campus.jpg';
$img = site_image($imgPath);
$imgAlt = ng_media_alt($post['thumbnail'] ?? null) ?? $post['title'];
$imgSize = ng_image_size($imgPath);
$lowRes = $imgSize && $imgSize[0] < 640; // the cover frame is up to 795 px wide
$imgDisplayH = $lowRes ? (int) round($imgSize[1] * 1.5) : 0; // upscale at most 1.5×
$excerpt = ng_excerpt($post, 300);
$pubTs = strtotime((string) $post['pub_date']) ?: time();
$modTs = max($pubTs, strtotime((string) $post['mod_date']) ?: $pubTs);
$updated = $modTs - $pubTs > 86400;
$older = ng_adjacent($post, 'older');
$newer = ng_adjacent($post, 'newer');
$related = ng_related($post, 3);
$showToc = count($toc) >= 3 || (count($toc) >= 2 && $words >= 700);
$catUrl = !empty($post['category_slug']) ? ng_blog_url(['category' => $post['category_slug']]) : null;
$authorPosts = 0;
if (!$author['org'] && !empty($post['author_id'])) {
    [$vw, $va] = ng_visible_where();
    $authorPosts = (int) ng_try(fn () => db_value("SELECT COUNT(*) FROM blog_posts p WHERE p.author_id = ? AND $vw", array_merge([(int) $post['author_id']], $va)), 0);
}
if (!$preview) {
    ng_count_view($id);
}

/* ------------------------------------------------------------------ SEO */
$crumbLd = [['Home', ''], ['News & Blog', 'blog']];
if ($catUrl) {
    $crumbLd[] = [$post['category_name'], 'blog?category=' . rawurlencode($post['category_slug'])];
}
$crumbLd[] = [$post['title'], null];
$schema = [ng_breadcrumb_ld($crumbLd, $url)];
if (!ng_seo_schema_has(['BlogPosting'], 'post', $id)) {
    $schema[] = array_filter([
        '@context' => 'https://schema.org', '@type' => 'BlogPosting', '@id' => $url . '#article', 'url' => $url,
        'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
        'headline' => mb_substr((string) $post['title'], 0, 110), 'description' => $excerpt, 'image' => [ng_abs($imgPath)],
        'datePublished' => date('c', $pubTs), 'dateModified' => date('c', $modTs),
        'author' => $author['org'] ? seo_ld_org_ref()
                                   : array_filter(['@type' => 'Person', 'name' => $author['name'], 'jobTitle' => $author['role'] ?: null, 'worksFor' => seo_ld_org_ref()]),
        'publisher' => seo_ld_org_ref(), // the site organisation entity (name, url, logo) printed in the header
        'articleSection' => $post['category_name'] ?: null, 'keywords' => $tags ? implode(', ', $tags) : null,
        'wordCount' => $words ?: null, 'inLanguage' => 'en-IN',
    ], fn ($v) => $v !== null && $v !== '');
}
$head = '<meta property="article:published_time" content="' . e(date('c', $pubTs)) . '">'
    . '<meta property="article:modified_time" content="' . e(date('c', $modTs)) . '">'
    . (!empty($post['category_name']) ? '<meta property="article:section" content="' . e($post['category_name']) . '">' : '');
foreach ($tags as $t) {
    $head .= '<meta property="article:tag" content="' . e($t) . '">';
}
site_header([
    'title' => $post['title'],
    'description' => $excerpt !== '' ? $excerpt : 'News and stories from Global Institute of Management & Technology (GIMT), Noida.',
    'active' => 'blog',
    'seo' => $preview ? null : ['post', $id],
    'canonical' => $url,
    'robots' => $preview ? 'noindex,nofollow' : 'index,follow',
    'og_type' => 'article',
    'image' => $imgPath,
    'preload' => [$img],
    'schema' => $schema,
    'image_alt' => $imgAlt,           // og:image:alt + twitter:image:alt
    'head' => [$head],                // article:published_time / modified_time / section / tag
]);

$metaDate = '<time datetime="' . e(date('c', $pubTs)) . '">' . e(date('d M Y', $pubTs)) . '</time>';
?>

<?php if ($preview): ?>
  <div class="bg-[#FFF4B3] text-brand-900" role="status">
    <div class="container-site flex flex-wrap items-center gap-2 py-2.5 text-sm font-semibold"><?= icon('eye', 'h-4 w-4') ?>Preview — this <?= e($post['status'] ?? 'draft') ?> post is visible only to signed-in staff and is not indexed.</div>
  </div>
<?php endif; ?>

<article aria-labelledby="article-title">
  <header class="form-hero">
    <div class="container-site form-hero-inner">
      <nav aria-label="Breadcrumb">
        <ol class="page-hero-crumbs">
          <li><a href="<?= e(site_url('')) ?>" class="underline-grow">Home</a></li>
          <li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5 opacity-60') ?></li>
          <li><a href="<?= e(site_url('blog')) ?>" class="underline-grow">News &amp; Blog</a></li>
          <?php if ($catUrl): ?>
            <li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5 opacity-60') ?></li>
            <li><a href="<?= e($catUrl) ?>" class="underline-grow"><?= e($post['category_name']) ?></a></li>
          <?php endif; ?>
          <li class="sr-only" aria-current="page"><?= e($post['title']) ?></li>
        </ol>
      </nav>
      <h1 id="article-title" class="form-hero-title nws-article-title"><?= e($post['title']) ?></h1>
      <?php if ($excerpt !== ''): ?><p class="form-hero-text nws-article-lead"><?= e($excerpt) ?></p><?php endif; ?>
      <p class="nws-meta mt-5">
        <?php if (($post['type'] ?? '') === 'press'): ?><span><?= e($typeLabel) ?></span><?php endif; ?>
        <span>By <strong class="font-semibold text-brand-900"><?= e($author['name']) ?></strong><?= !$author['org'] && $author['role'] !== '' ? ', ' . e($author['role']) : '' ?></span>
        <span><span class="sr-only">Published </span><?= $metaDate ?></span>
        <?php if ($updated): ?><span>Updated <time datetime="<?= e(date('c', $modTs)) ?>"><?= e(date('d M Y', $modTs)) ?></time></span><?php endif; ?>
        <span><?= $mins ?> min read</span>
        <?php if ((int) $post['views'] > 0): ?><span><?= e(number_format((int) $post['views'])) ?> reads</span><?php endif; ?>
      </p>
    </div>
  </header>

  <div class="container-site py-10 sm:py-12 lg:py-14">
    <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
      <div class="min-w-0 lg:col-span-8">
        <figure class="nws-cover<?= $lowRes ? ' is-small' : '' ?>"<?= $lowRes ? ' style="--ng-h:' . (int) $imgDisplayH . 'px"' : '' ?>>
          <img src="<?= e($img) ?>" alt="<?= e($imgAlt) ?>" width="<?= (int) ($imgSize[0] ?? 1200) ?>" height="<?= (int) ($imgSize[1] ?? 675) ?>" fetchpriority="high" decoding="async">
        </figure>

        <?php if ($showToc): ?>
          <details class="nws-details mt-8 lg:hidden" data-animate>
            <summary>On this page<?= icon('chevron-down', 'h-5 w-5') ?></summary>
            <nav aria-label="Table of contents"><?= ng_toc($toc, 'toc-mobile') ?></nav>
          </details>
        <?php endif; ?>

        <?php if ($body !== ''): ?>
          <div class="prose-site nws-body mt-8 [&_h2]:scroll-mt-28 [&_h3]:scroll-mt-28 [&_iframe]:aspect-video [&_iframe]:h-auto [&_iframe]:w-full [&_img]:h-auto [&_img]:max-w-full [&_table]:block [&_table]:overflow-x-auto sm:[&_table]:table">
            <?= $body ?>
          </div>
        <?php else: ?>
          <p class="mt-8 text-slate-600"><?= e($excerpt !== '' ? $excerpt : 'The full story will be published here shortly.') ?></p>
        <?php endif; ?>

        <?php if ($tags): ?>
          <div class="mt-8 flex flex-wrap items-center gap-2">
            <span class="mr-1 text-[15px] font-semibold text-brand-900">Topics</span>
            <?php foreach ($tags as $t): ?><a href="<?= e(ng_blog_url(['tag' => mb_strtolower($t)])) ?>" class="nws-tag"><?= e($t) ?></a><?php endforeach; ?>
          </div>
        <?php endif; ?>

        <div class="nws-foot"><?= ng_share_buttons($url, $post['title']) ?></div>

        <?php if (!$author['org']): // the byline already names the institute ?>
        <section class="nws-author" aria-labelledby="author-name">
          <?= ng_avatar($author['avatar'], $author['name'], 'h-14 w-14 text-lg') ?>
          <div class="min-w-0">
            <h2 id="author-name" class="font-display text-[17px] font-bold text-brand-900"><?= e($author['name']) ?></h2>
            <p class="text-[15px] text-slate-600"><?= e(trim(($author['role'] !== '' ? $author['role'] . ', ' : '') . setting('institute_short_name', 'GIMT'))) ?><?= $authorPosts > 1 ? '. ' . (int) $authorPosts . ' articles on GIMT News &amp; Blog.' : '' ?></p>
          </div>
        </section>
        <?php endif; ?>

        <?php if ($older || $newer): ?>
          <nav class="nws-adjacent" aria-label="More articles">
            <?php foreach ([['Previous article', $older], ['Next article', $newer]] as [$label, $adj]): if (!$adj) continue; ?>
              <a href="<?= e(ng_post_url($adj['slug'])) ?>"><span><?= $label ?></span><strong><?= ne_title((string) $adj['title']) ?></strong></a>
            <?php endforeach; ?>
          </nav>
        <?php endif; ?>
      </div>

      <aside class="lg:col-span-4" aria-label="Article tools">
        <div class="space-y-8 lg:sticky lg:top-28">
          <?php if ($showToc): ?>
            <nav class="hidden lg:block" aria-label="Table of contents">
              <h2 class="nws-side-title">On this page</h2>
              <?= ng_toc($toc, 'toc-desktop') ?>
            </nav>
          <?php endif; ?>
          <?= ng_admission_card() ?>
        </div>
      </aside>
    </div>
  </div>
</article>

<?php if ($related): ?>
<?= section_open(['id' => 'related', 'bg' => 'light', 'padding' => 'tight', 'class' => 'nws-before-cta']) ?>
  <?= section_heading('Related articles', '', '', 'left',
      '<a href="' . e($catUrl ?: site_url('blog')) . '" class="link-arrow text-[15px]">' . e($catUrl ? 'More in ' . $post['category_name'] : 'All articles') . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="nws-cards<?= count($related) < 3 ? ' is-even' : '' ?>">
    <?php foreach ($related as $r): ?><?= ng_post_card($r, ['show_extra' => false]) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?= ng_share_script() ?>
<?php site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'See the programs and fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
