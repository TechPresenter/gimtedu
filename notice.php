<?php
/**
 * Notice detail (/notices/{slug}) — one public notice: category, pinned / new / archived status, publication + expiry
 * dates, audience, sanitised rich description, attachment download (real upload URL, type, size), share links (copy
 * link, native share, WhatsApp, email), print, more notices below the text, upcoming events, breadcrumbs, NewsArticle +
 * BreadcrumbList JSON-LD. Expired notices stay reachable but are clearly marked "Archived" (noindex). Drafts, scheduled, internal (faculty / staff) and unknown notices → 404.php.
 * Each human visit adds one to notices.views (once per session; bots and previews are ignored).
 */
require_once __DIR__ . '/app/init.php';
require_once __DIR__ . '/includes/partials/notices_events.php';

$slug = strtolower(ne_get('slug'));
$now = ne_now();
$notice = null;
if (preg_match('/^[a-z0-9-]{1,190}$/', $slug)) {
    [$w, $a] = ne_notice_where(null, $now);
    $notice = ne_try(fn () => db_row('SELECT ' . ne_notice_columns() . ' ' . ne_notice_from() . " WHERE n.slug = ? AND $w LIMIT 1", array_merge([$now, $slug], $a)));
}
if (!$notice) {
    ne_not_found('notice');
}

require __DIR__ . '/includes/config.php';

/* ------------------------------------------------------------------ view counter (admin "Website views" KPI) */
$ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
if ($ua !== '' && !preg_match('/bot|crawl|spider|slurp|preview|headless|lighthouse|curl|wget|python|scrapy|httpclient|facebookexternalhit|whatsapp/i', $ua)) {
    $seen = (array) ($_SESSION['ne_viewed_notices'] ?? []);
    if (!in_array((int) $notice['id'], $seen, true)) {
        // updated_at = updated_at keeps the ON UPDATE timestamp (sitemap lastmod) untouched
        ne_try(fn () => db_exec('UPDATE notices SET views = views + 1, updated_at = updated_at WHERE id = ?', [(int) $notice['id']]));
        $_SESSION['ne_viewed_notices'] = array_slice(array_merge($seen, [(int) $notice['id']]), -100);
    }
}

/* ------------------------------------------------------------------ data */
$cat = ne_notice_category((string) $notice['category']);
$archived = !empty($notice['is_archived']);
$pinned = !$archived && !empty($notice['is_pinned']);
$pub = ne_notice_date($notice);
$pubTs = strtotime($pub) ?: time();
$expTs = !empty($notice['expiry_date']) ? strtotime((string) $notice['expiry_date']) : null;
$att = ne_attachment($notice['attachment'] ?? null, (string) $notice['title']);
$body = ne_rich($notice['description'] ?? '');
$excerpt = ne_excerpt($notice['description'] ?? '', 160);
$url = absolute_url('notices/' . $notice['slug']);
$related = ne_latest_notices(4, [(int) $notice['id']], (string) $notice['category']);
if (count($related) < 4) {
    $related = array_merge($related, ne_latest_notices(4 - count($related), array_merge([(int) $notice['id']], array_map(fn ($r) => (int) $r['id'], $related))));
}
$events = ne_upcoming_events(3);
$modified = !empty($notice['updated_at']) && strtotime((string) $notice['updated_at']) > $pubTs ? (string) $notice['updated_at'] : $pub;

/* ------------------------------------------------------------------ SEO */
$ogImage = 'assets/images/site/news-campus.jpg';
$article = array_filter([
    '@context' => 'https://schema.org', '@type' => 'NewsArticle',
    'headline' => mb_substr((string) $notice['title'], 0, 110),
    'description' => $excerpt ?: null,
    'datePublished' => ne_iso($pub), 'dateModified' => ne_iso($modified), 'expires' => $expTs ? date('c', $expTs) : null,
    'articleSection' => $cat['label'],
    'url' => $url, 'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
    'image' => [ne_abs_image($ogImage)],
    'author' => ne_org_ld(), 'publisher' => ne_org_ld(),
    'isAccessibleForFree' => true, 'inLanguage' => 'en-IN',
    'associatedMedia' => $att ? array_filter(['@type' => 'MediaObject', 'name' => $att['type'], 'contentUrl' => preg_match('#^https?://#', $att['url']) ? $att['url'] : absolute_url(ltrim(substr($att['url'], strlen(base_path())), '/')),
        'encodingFormat' => $att['ext'] === 'pdf' ? 'application/pdf' : null, 'contentSize' => $att['size']]) : null,
], fn ($v) => $v !== null && $v !== '');
ne_site_header([
    'title' => $notice['title'] . ($archived ? ' (Archived)' : ''),
    'description' => site_meta_description($excerpt !== '' ? $excerpt : $cat['label'] . ' notice from ' . institute_name() . ', published ' . date('d M Y', $pubTs) . '.'),
    'active' => 'notices',
    'seo' => ['notice', (int) $notice['id']],
    'canonical' => $url,
    'robots' => $archived ? 'noindex,follow' : 'index,follow',
    'og_type' => 'article',
    'image' => $ogImage,
    'schema' => [ne_breadcrumb_ld([['Home', ''], ['Notice Board', 'notices'], [$cat['label'], 'notices?category=' . rawurlencode((string) $notice['category'])], [(string) $notice['title'], null]]), $article],
], [
    ['rel' => 'alternate', 'type' => 'application/rss+xml', 'title' => setting('institute_short_name', 'GIMT') . ' Notices', 'href' => ne_abs_url('notices', ['feed' => 'rss'])],
]);

$facts = [['calendar-days', 'Published ' . date('d M Y', $pubTs)]];
if ($expTs) {
    $facts[] = [$archived ? 'history' : 'calendar-clock', ($archived ? 'Expired ' : 'Valid till ') . date('d M Y', $expTs)];
}
$facts[] = ['users', 'For ' . lcfirst(ne_audience_label($notice))];
site_form_page_hero((string) $notice['title'], '', ['Notice Board' => '/notices', $cat['label'] => 'notices?category=' . rawurlencode((string) $notice['category']), 'Notice'], $facts);
?>

<?= section_open(['bg' => 'white', 'padding' => 'tight']) ?>
  <div class="grid gap-10 lg:grid-cols-12 lg:gap-12">
    <div class="min-w-0 lg:col-span-8">
    <article aria-label="<?= e((string) $notice['title']) ?>">
      <?php if ($archived): ?>
        <p class="nws-note" role="note"><strong>Archived notice.</strong> This notice <?= $expTs ? 'expired on ' . e(date('d M Y', $expTs)) : 'is no longer current' ?> and is kept for reference only. See the <a href="<?= e(site_url('notices')) ?>">current notices</a>.</p>
      <?php elseif ($pinned): ?>
        <p class="nws-note" role="note"><strong>Important notice.</strong> Pinned to the top of the notice board<?= $expTs ? ' until ' . e(date('d M Y', $expTs)) : '' ?>.</p>
      <?php endif; ?>

      <?php if ($body !== ''): ?>
        <div class="prose-site nws-body"><?= $body ?></div>
      <?php else: ?>
        <p class="text-slate-600">The full text of this notice is available <?= $att ? 'in the attached document' : 'at the institute office' ?>.</p>
      <?php endif; ?>

      <?php if ($att): ?>
        <section class="mt-8" aria-labelledby="notice-att">
          <h2 id="notice-att" class="nws-side-title">Attachment</h2>
          <?= ne_attachment_card($att, (string) $notice['title']) ?>
        </section>
      <?php endif; ?>

      <div class="nws-foot no-print">
        <?= ne_share($url, (string) $notice['title'], 'Share this notice') ?>
        <button type="button" class="btn btn-secondary btn-sm hidden" data-ne-print><?= icon('printer', 'h-4 w-4') ?>Print</button>
      </div>
    </article>

    <?php if ($related): ?>
      <div class="no-print mt-12">
        <?= ne_side_card('More notices', 'megaphone', '<ul class="linklist">' . implode('', array_map('ne_notice_line', $related)) . '</ul>',
            '<a href="' . e(site_url('notices')) . '#board" class="link-arrow text-[15px]">All notices' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
      </div>
    <?php endif; ?>
    </div>

    <aside class="space-y-8 lg:col-span-4" aria-label="More information">
      <?= ne_help_card('Questions about this notice?') ?>
      <?php if ($events): ?>
        <?= ne_side_card('Upcoming events', 'calendar-days', '<ul class="linklist">' . implode('', array_map('ne_event_line', $events)) . '</ul>',
            '<a href="' . e(site_url('events')) . '" class="link-arrow text-[15px]">All events' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
      <?php endif; ?>
    </aside>
  </div>
<?= section_close() ?>

<?= ne_script() ?>
<?php
site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'See the programs and fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
