<?php
/**
 * Branded "page not found" page (HTTP 404, noindex,follow): search box (→ /search), pages that resemble the requested
 * path (CMS pages, programs, public routes — cp_404_suggestions()), popular destinations that exist, admissions CTA.
 * Rendered by tools/router.php / Apache (ErrorDocument 404) for unknown URLs and by page.php for unknown or unpublished
 * slugs; also safe to open directly.
 */
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/errors.php';
require_once __DIR__ . '/includes/partials/content.php';
require_once __DIR__ . '/app/services/seo.php';

// Redirect manager first (Website CMS → Redirects): an admin 301/302 rule redirects and exits, a 410 rule answers
// "Gone"; otherwise the lower-case / no-trailing-slash URL when it exists, and the 404 is logged for the 404 report.
$__gone = !in_array(seo_site_path(), ['/404', '/404.php'], true) && seo_redirect_maybe(true) === 410;
if (!headers_sent()) {
    http_response_code($__gone ? 410 : 404);
    header('X-Robots-Tag: noindex, follow');
}
$reqPath = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
$rel = '/' . trim(substr($reqPath, strlen(base_path())), '/');
$direct = in_array($rel, ['/404', '/404.php'], true);
// /Privacy-Policy → /privacy-policy (only when the lower-case URL really exists)
if (!$direct && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && $rel !== strtolower($rel) && preg_match('#^/[A-Za-z0-9/-]+$#', $rel) && cp_route_ok(strtolower($rel)) && !headers_sent()) {
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    redirect(base_url(ltrim(strtolower($rel), '/')) . ($qs !== '' ? '?' . $qs : ''), 301);
}
$suggestions = $direct ? [] : cp_404_suggestions($rel);
$known = array_map(fn ($s) => trim((string) $s['url'], '/'), $suggestions);
$popular = array_values(array_filter(cp_popular_links(), fn ($p) => !in_array(trim($p[1], '/'), $known, true))); // not twice on one page
$popular = array_slice($popular, 0, max(2, count($popular) - count($popular) % 2));                             // two full columns
$terms = $direct ? '' : trim(mb_substr((string) preg_replace('/[^a-z0-9]+/i', ' ', (string) preg_replace('/\.(php|html?|aspx?)$/i', '', basename($rel))), 0, 60));
$c = cp_contact();
$shownPath = mb_strlen($rel) > 70 ? mb_substr($rel, 0, 67) . '…' : $rel;

site_header([
    'title' => $__gone ? 'Page Removed' : 'Page Not Found', // 410 Gone (redirect manager rule) or 404
    'description' => 'The page you were looking for could not be found. Search the ' . institute_name() . ' website or explore programs, admissions and contact details.',
    'robots' => 'noindex,follow',
    'loader' => false,
]);
?>
<section class="form-hero" aria-labelledby="nf-title">
  <div class="container-site form-hero-inner">
    <nav aria-label="Breadcrumb"><ol class="page-hero-crumbs"><li><a href="<?= e(site_url('')) ?>" class="underline-grow">Home</a></li><li aria-hidden="true"><?= icon('chevron-right', 'h-3.5 w-3.5 opacity-60') ?></li><li class="font-medium" aria-current="page">Page not found</li></ol></nav>
    <h1 id="nf-title" class="form-hero-title"><?= $__gone ? 'This page has been removed' : 'We couldn’t find that page' ?></h1>
    <p class="form-hero-text"><?php if (!$direct): ?>There is no page at <span class="font-semibold text-brand-900 [overflow-wrap:anywhere]"><?= e($shownPath) ?></span>. <?php endif; ?>It may have moved, or the link may be mistyped. Search the website or choose a page below.</p>
    <form action="<?= e(site_url('search')) ?>" method="get" role="search" class="nws-search is-large">
      <label for="nf-q" class="sr-only">Search the website</label>
      <span class="nws-search-field"><?= icon('search', 'h-5 w-5') ?><input id="nf-q" name="q" type="search" value="<?= e($terms) ?>" placeholder="Programs, admissions, policies…" maxlength="100" class="form-input"></span>
      <button type="submit" class="btn btn-explore">Search</button>
    </form>
  </div>
</section>

<?= section_open(['padding' => 'tight']) ?>
  <?php if ($suggestions): ?>
    <h2 class="nws-side-title">Were you looking for</h2>
    <ul class="linklist nws-linkcols">
      <?php foreach ($suggestions as $s): ?>
        <li><a href="<?= e(site_url(ltrim($s['url'], '/'))) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($s['title']) ?></span><?php if ($s['type'] !== 'Page'): ?><span class="linklist-text"><?= e($s['type']) ?></span><?php endif; ?></span><?= icon('arrow-right') ?></a></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  <h2 class="nws-side-title<?= $suggestions ? ' mt-12' : '' ?>">Popular pages</h2>
  <ul class="linklist nws-linkcols">
    <?php foreach ($popular as [$label, $url, , $text]): ?>
      <li><a href="<?= e(site_url(ltrim($url, '/'))) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($label) ?></span><span class="linklist-text"><?= e($text) ?></span></span><?= icon('arrow-right') ?></a></li>
    <?php endforeach; ?>
  </ul>
  <p class="mt-8 text-[15px] leading-relaxed text-slate-600">Think this link should work? Write to
    <a class="font-semibold text-brand-900 underline underline-offset-4" href="mailto:<?= e($c['email']) ?>?subject=<?= rawurlencode('Broken link on the website') ?>&amp;body=<?= rawurlencode('The page ' . $rel . ' could not be found.') ?>"><?= e($c['email']) ?></a>
    or call <a class="whitespace-nowrap font-semibold text-brand-900 underline underline-offset-4" href="<?= e(cp_tel($c['phone'])) ?>"><?= e($c['phone']) ?></a>.</p>
<?= section_close() ?>
<?php
site_footer(['cta' => false]);
