<?php
/**
 * Website footer (Design v3.1, owner request 2026-12-13: layout of laxyamacademy.com in the colours of the GIMT logo, blue
 * #001878 + gold; styles in assets/css/src/refine-footer.css) with the CTA card above it — newsletter band with the
 * admission helpline, brand column (logo on a white card), four CMS menu columns (accordions on phones), contact column with
 * icon tiles, "All programs and specialisations" directory, legal links, copyright bar + credit + visitor counter. Also renders the contact
 * rail (call · WhatsApp · enquiry on the right page edge from 1024 px), the enquiry modal, the mobile admission bar,
 * back-to-top, the cookie consent banner + preferences (includes/partials/consent.php) and the site bundle scripts.
 * Rendered via site_footer($opts) — keys documented on site_footer() in includes/config.php.
 */
$opts = $GLOBALS['__site_footer'] ?? [];
$page = $GLOBALS['__site_page'] ?? [];
$name = institute_name();
$minimal = ($opts['footer'] ?? 'full') === 'minimal';
$showCta = ($opts['cta'] ?? true) !== false && !$minimal;
// links: CMS › Menus, else the built-in lists of cms_menu_fallback()
$footerMenu = function (string $location): array {
    if ($items = site_menu($location)) {
        return $items;
    }
    require_once APP_ROOT . '/app/services/cms.php';
    return site_menu_visible(cms_menu_fallback($location));
};
$legal = $footerMenu('legal');
// The six policies up to the Disclaimer (owner decision 2026-12-14); the other policies are linked from every policy page
// and from /policies. "Cookie settings" (changing one's consent) stands right after the Cookie Policy.
$cookieLink = function_exists('consent_settings_link') ? consent_settings_link() : '';
$copyright = str_replace('{year}', date('Y'), setting('copyright_text', '© {year} Global Institute of Management & Technology (GIMT). All Rights Reserved.'));
// group name first (Settings › Website › Footer › Group name before the copyright; owner request 2026-11-12)
$groupName = trim((string) setting('footer_group_text', 'GIMT Group of Institutes'));
$copyrightHtml = ($groupName !== '' ? '<strong class="font-semibold">' . e($groupName) . '</strong> | ' : '') . e($copyright);
$fPhone = (string) setting('phone', '+91 9955446477');
$fEmail = (string) setting('email', 'info@gimt.ac.in');
$active = $page['active'] ?? trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(base_path())), '/');
$wa = ($page['chat'] ?? true) !== false ? site_whatsapp_url() : null;
$mcta = $opts['mobile_cta'] ?? (setting('site_mobile_cta', '1') === '1' && !in_array($active, ['apply'], true));
$creditText = (string) setting('footer_credit_text', 'Design, Maintain And Developed By');
$creditName = (string) setting('footer_credit_name', 'Appsgain Technologies Private Limited');
$creditUrl = (string) setting('footer_credit_url', 'https://appsgain.in');
$creditHost = (string) (parse_url($creditUrl, PHP_URL_HOST) ?: $creditUrl);
$creditHtml = $creditName !== '' ? '<p class="footer-credit">' . e($creditText) . ' <a href="' . e($creditUrl) . '" target="_blank" rel="noopener" aria-label="' . e($creditName . ' (opens ' . $creditHost . ' in a new tab)') . '">' . e($creditName) . '</a></p>' : '';
$enquiryTab = ($opts['enquiry_tab'] ?? (setting('site_enquiry_tab', '1') === '1' && !in_array($active, ['apply', 'contact', 'admissions-open'], true) && ($page['header'] ?? '') !== 'minimal'));
// Enquiry popup (enquiry_modal()): rendered with the Enquire Now tab; on the homepage it also opens by itself once per
// visit (settings enquiry_popup_auto / enquiry_popup_delay — core/popup.ts); ?popup=1 opens it immediately on any page
// (previews / screenshots). Never auto-opens on /apply or /contact.
$popupPreview = ($_GET['popup'] ?? '') === '1';
$popupAuto = ($opts['popup_auto'] ?? ($active === 'home' && setting('enquiry_popup_auto', '1') === '1')) ? max(3, min(60, (int) setting('enquiry_popup_delay', '8'))) : 0;
$adminPreview = function_exists('site_admin_preview') && site_admin_preview(); // admin "Real website" frame: nothing opens by itself
if ($adminPreview) {
    $popupAuto = 0;
}
$renderModal = ($enquiryTab || $popupAuto > 0 || $popupPreview) && ($page['header'] ?? '') !== 'minimal' && !in_array($active, ['apply'], true);
$chatStyle = (string) ($opts['chat'] ?? setting('site_chat_style', 'tab'));
?>
</main>

<?php if ($showCta): ?>
<?= cta_band([
    'title' => $opts['cta_title'] ?? 'Ready to build a brighter future?',
    'highlight' => $opts['cta_highlight'] ?? false,
    // yellow-gold marker on the key phrase of the default title (pages may pass cta_gold for their own title)
    'gold' => $opts['cta_gold'] ?? (isset($opts['cta_title']) || isset($opts['cta_highlight']) ? false : 'brighter future'),
    'text' => $opts['cta_text'] ?? 'Join GIMT and take the next step towards your academic and professional success.',
    'primary' => $opts['cta_primary'] ?? ['label' => 'Apply for Admission', 'url' => '/apply'],
    'secondary' => $opts['cta_secondary'] ?? ['label' => 'Download Brochure', 'url' => '/programs?brochure=1', 'icon' => 'download'],
    'image' => $opts['cta_image'] ?? 'assets/images/site/graduation.jpg',
]) ?>
<?php endif; ?>

<?php if ($minimal): ?>
<footer class="footer-min" aria-label="Footer">
  <?php /* campaign pages: the minimal header shows the Light / Dark / System control only from md — phones get it here */
  $minTheme = function_exists('site_theme_toggle') ? site_theme_toggle(['variant' => 'header']) : ''; if ($minTheme !== ''): ?>
  <div class="container-site mb-4 flex items-center justify-center gap-3 md:hidden">
    <span class="text-[11px] font-bold uppercase tracking-[0.14em] text-slate-500" aria-hidden="true">Appearance</span><?= $minTheme ?>
  </div>
  <?php endif; ?>
  <div class="container-site footer-bottom !mt-0">
    <div class="footer-legal-copy"><p><?= $copyrightHtml ?></p><?= $creditHtml ?></div>
    <div class="footer-visitors"><?php if (is_file(__DIR__ . '/partials/visitor_counter.php')) { require_once __DIR__ . '/partials/visitor_counter.php'; echo visitor_counter(); } ?></div>
    <nav aria-label="Legal" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
      <a href="<?= e(site_url('contact')) ?>">Help Center</a>
      <?php foreach (array_slice($legal, 0, 2) as $l): ?><a href="<?= e(cms_link($l['url'])) ?>"><?= e($l['title']) ?></a><?php endforeach; ?>
      <?= $cookieLink ?>
    </nav>
  </div>
</footer>
<?php else:
    $cols = [
        'Institute' => $footerMenu('footer_quick'),
        'Programs' => $footerMenu('footer_academics'),
        'Admissions' => $footerMenu('footer_admissions'),
        'Student Corner' => $footerMenu('footer_support'),
    ];
    // level / department landing pages (/programs/undergraduate, /programs/{department}): the footer's level links and the
    // directory's department headings point to them (the old ?category= filter links are rewritten when a page exists)
    require_once __DIR__ . '/partials/site_academic.php';
    $landings = sa_landing_pages();
    $landingFor = ['ug' => 'undergraduate', 'undergraduate' => 'undergraduate', 'pg' => 'postgraduate', 'postgraduate' => 'postgraduate'];
    foreach ($cols['Programs'] as &$l) {
        if (preg_match('~^/?programs\?category=([a-z-]+)~', (string) ($l['url'] ?? ''), $m) && isset($landingFor[$m[1]], $landings[$landingFor[$m[1]]])) {
            $l['url'] = '/programs/' . $landingFor[$m[1]];
        }
    }
    unset($l);
    $deptUrl = [];
    foreach ($landings as $lp) {
        if ($lp['type'] === 'department' && !empty($lp['department']['name'])) {
            $deptUrl[$lp['department']['name']] = site_url('programs/' . $lp['slug']);
        }
    }
    $social = social_links();
    $dirPrograms = ($opts['directory'] ?? true) ? site_programs() : [];
    $courses = $dirPrograms ? site_program_courses() : [];
    $byDept = [];
    foreach ($dirPrograms as $p) {
        // certificate courses are listed by their group (Management & Business, Computer & Technology …) instead of one long department list
        $certGroup = site_cert_group_key($p);
        $byDept[$certGroup !== '' ? 'Certificate Courses — ' . site_cert_groups()[$certGroup]['label'] : ($p['department_name'] ?: program_level_label($p['level']))][] = $p;
    }
    ?>
<footer class="site-footer" aria-labelledby="footer-heading">
  <h2 id="footer-heading" class="sr-only">Footer</h2>
  <?php
  $hours = trim((string) setting('office_hours', ''));
  $address = trim((string) setting('address', 'Wave One, 36th Floor, L-2A, Pocket G, Sector 18, Noida, Uttar Pradesh - 201301'));
  $admitText = trim((string) setting('admissions_open_text', ''));
  $waLink = site_whatsapp_url();
  // no line break inside "L-2A" or between "6:00" and "PM"
  $keep = fn (string $s): string => e(preg_replace(['/(?<=\w)-(?=\w)/u', '/(\d) (AM|PM)\b/', '/ - (?=\d)/'], ["\u{2060}-\u{2060}", "$1\u{00A0}$2", "\u{00A0}-\u{2060}\u{00A0}\u{2060}"], $s) ?? $s);
  $path = fn (array $l): string => '/' . trim((string) ($l['url'] ?? ''), '/');
  ?>
  <div class="container-site">
    <section class="footer-alerts" aria-labelledby="footer-alerts-title">
      <div>
        <p class="footer-chip"><?= icon('bell', 'h-3.5 w-3.5') ?>Admission alerts</p>
        <h3 id="footer-alerts-title">Never miss an admission update</h3>
        <p>Get admission dates, notices and campus news in your inbox.</p>
      </div>
      <form class="footer-news" data-ajax-form<?= site_secure_form_attrs('newsletter') ?> action="<?= e(base_url('api/public/newsletter')) ?>" method="post" data-success="Thank you for subscribing! Please check your inbox to confirm.">
        <?= csrf_field() ?><?= site_secure_form_fields() ?>
        <input type="hidden" name="source" value="footer">
        <label for="newsletter-email" class="sr-only">Email address</label>
        <div class="newsletter-field">
          <?= icon('mail', 'h-5 w-5') ?>
          <input id="newsletter-email" name="email" type="email" required placeholder="Your email address" autocomplete="email">
          <button class="btn" type="submit"><?= icon('send', 'h-4 w-4') ?>Subscribe</button>
        </div>
        <p class="form-error" data-error-for="email"></p>
        <p class="form-message" data-form-message></p>
        <p class="footer-consent">By subscribing you agree to receive emails from GIMT. Unsubscribe anytime. <a href="<?= e(site_url('privacy-policy')) ?>">Privacy Policy</a></p>
      </form>
      <a href="<?= e(site_tel($fPhone)) ?>" class="footer-helpline">
        <span class="footer-helpline-icon"><?= icon('phone', 'h-5 w-5') ?></span>
        <span><small>Admission Helpline</small><strong><?= e($fPhone) ?></strong><?php if ($hours !== ''): ?><small><?= e($hours) ?></small><?php endif; ?></span>
      </a>
    </section>

    <div class="footer-top">
      <div class="footer-brand">
        <a href="<?= e(site_url('')) ?>" class="footer-logo" aria-label="<?= e($name) ?> - Home"><img src="<?= e(logo_url()) ?>" alt="GIMT logo" loading="lazy" width="169" height="60"></a>
        <p class="footer-tagline"><?= e(setting('tagline', 'Education • Innovation • Opportunity')) ?></p>
        <?php if ($admitText !== ''): ?><a href="<?= e(site_url('admissions-open')) ?>" class="footer-chip footer-chip-gold"><?= icon('graduation-cap', 'h-4 w-4') ?><?= e($admitText) ?></a><?php endif; ?>
        <p class="footer-about"><?= e(setting('footer_about', 'Undergraduate, postgraduate, diploma and certificate programs in management, technology and professional skills, taught in Noida.')) ?></p>
        <?php if ($social): ?>
          <p class="footer-follow">Follow us</p>
          <div class="footer-social">
            <?php foreach ($social as $ic => $url): ?>
              <a href="<?= e($url) ?>" target="_blank" rel="noopener noreferrer" class="topbar-social is-<?= e($ic) ?>" aria-label="<?= e(['facebook' => 'Facebook', 'instagram' => 'Instagram', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'x-twitter' => 'X (Twitter)'][$ic] ?? ucfirst($ic)) ?> (opens in a new tab)"><?= icon($ic, 'h-4 w-4') ?></a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
      <?php $accents = ['Institute' => ['sky', 'landmark'], 'Programs' => ['violet', 'graduation-cap'], 'Admissions' => ['orange', 'clipboard-check'], 'Student Corner' => ['green', 'users']];
      foreach ($cols as $heading => $links):
          [$accent, $hIcon] = $accents[$heading] ?? ['gold', 'circle-dot'];
          // the application link opens its column as a gold button, the link to all programs closes it as "All programs →"
          $first = array_filter($links, fn ($l) => $path($l) === '/apply');
          $last = array_filter($links, fn ($l) => $path($l) === '/programs');
          $rest = array_diff_key($links, $first, $last); ?>
        <details class="footer-col fa-<?= $accent ?>" open>
          <summary><h3 class="footer-heading"><span class="footer-hicon"><?= icon($hIcon, 'h-[18px] w-[18px]') ?></span><?= e($heading) ?></h3><?= icon('chevron-down', 'h-[18px] w-[18px]') ?></summary>
          <ul class="footer-links">
            <?php foreach ($first as $l): ?><li><a class="footer-pill" href="<?= e(cms_link($l['url'])) ?>"><span><?= icon('file-text', 'h-3.5 w-3.5') ?></span><?= e($l['title']) ?></a></li><?php endforeach; ?>
            <?php foreach ($rest as $l): ?><li><a href="<?= e(cms_link($l['url'] ?? '#')) ?>"><?= e($l['title']) ?></a></li><?php endforeach; ?>
            <?php foreach ($last as $l): ?><li><a class="footer-more" href="<?= e(cms_link($l['url'])) ?>"><?= e($l['title']) ?><?= icon('arrow-right', 'h-4 w-4') ?></a></li><?php endforeach; ?>
          </ul>
        </details>
      <?php endforeach; ?>
      <div class="footer-contact-col fa-pink">
        <h3 class="footer-heading"><span class="footer-hicon"><?= icon('phone', 'h-[18px] w-[18px]') ?></span>Contact Us</h3>
        <dl class="footer-contacts">
          <div><span class="footer-icon is-call"><?= icon('phone', 'h-[18px] w-[18px]') ?></span><div><dt>Call us</dt><dd><a href="<?= e(site_tel($fPhone)) ?>"><?= e($fPhone) ?></a></dd></div></div>
          <?php if ($waLink): ?><div><span class="footer-icon is-wa"><?= icon('whatsapp-brand', 'h-5 w-5') ?></span><div><dt>WhatsApp</dt><dd><a href="<?= e($waLink) ?>" target="_blank" rel="noopener">Chat with us<span class="sr-only"> on WhatsApp (opens in a new tab)</span></a></dd></div></div><?php endif; ?>
          <div><span class="footer-icon is-mail"><?= icon('mail', 'h-[18px] w-[18px]') ?></span><div><dt>Email</dt><dd><a href="mailto:<?= e($fEmail) ?>"><?= e($fEmail) ?></a></dd></div></div>
          <?php if ($address !== ''): ?><div><span class="footer-icon is-map"><?= icon('map-pin', 'h-[18px] w-[18px]') ?></span><div><dt>Visit us</dt><dd><?= $keep($address) ?> <a class="footer-directions" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?= e(rawurlencode($address)) ?>" target="_blank" rel="noopener">Get directions<?= icon('external-link', 'h-3.5 w-3.5') ?><span class="sr-only"> (opens Google Maps in a new tab)</span></a></dd></div></div><?php endif; ?>
          <?php if ($hours !== ''): ?><div><span class="footer-icon is-time"><?= icon('clock', 'h-[18px] w-[18px]') ?></span><div><dt>Office hours</dt><dd><?= $keep($hours) ?></dd></div></div><?php endif; ?>
        </dl>
      </div>
    </div>
    <?php /* link columns: always open from 768 px, accordions on phones (without JavaScript they stay open) */ ?>
    <script<?= site_nonce_attr() ?>>(function(){var q=window.matchMedia("(min-width:768px)"),d=document.querySelectorAll(".footer-col"),f=function(){for(var i=0;i<d.length;i++){d[i].open=q.matches;if(q.matches)d[i].firstElementChild.tabIndex=-1;else d[i].firstElementChild.removeAttribute("tabindex")}};f();q.addEventListener&&q.addEventListener("change",f)})()</script>

    <?php if ($byDept): ?>
    <div data-accordion="multi">
      <details class="footer-dir">
        <summary class="footer-dir-toggle">All programs and specialisations<?= icon('chevron-down', 'h-[18px] w-[18px]') ?></summary>
        <div class="footer-dir-groups">
          <?php foreach ($byDept as $dept => $list): ?>
            <div class="footer-dir-group">
              <h3><?= isset($deptUrl[$dept]) ? '<a href="' . e($deptUrl[$dept]) . '">' . e($dept) . '</a>' : e($dept) ?></h3>
              <ul class="footer-dir-links">
                <?php foreach ($list as $p): $url = site_url('programs/' . $p['slug']); ?>
                  <li><a href="<?= e($url) ?>"><?= e($p['name']) ?><?= ($sfx = program_title_suffix($p)) !== '' ? ' (' . e($sfx) . ')' : '' ?></a></li>
                  <?php foreach ($courses[(int) $p['id']] ?? [] as $c): ?><li><a href="<?= e($url) ?>#specializations"><?= e(str_replace(' - ', ' – ', $c['name'])) ?></a></li><?php endforeach; ?>
                <?php endforeach; ?>
              </ul>
            </div>
          <?php endforeach; ?>
        </div>
      </details>
    </div>
    <?php endif; ?>
  </div>
  <nav aria-label="Legal" class="footer-legal">
    <div class="container-site">
      <?php foreach ($legal as $l):
          $isCookie = rtrim((string) $l['url'], '/') === '/cookie-policy'; ?><a href="<?= e(cms_link($l['url'])) ?>"><?= e($l['title']) ?></a><?php if ($isCookie) { echo $cookieLink; $cookieLink = ''; } ?><?php endforeach; ?>
      <?= $cookieLink ?>
    </div>
  </nav>
  <div class="footer-base">
    <div class="container-site"><div class="footer-bottom">
      <div class="footer-legal-copy"><p><?= $copyrightHtml ?></p><?= $creditHtml ?></div>
      <div class="footer-visitors"><?php if (is_file(__DIR__ . '/partials/visitor_counter.php')) { require_once __DIR__ . '/partials/visitor_counter.php'; echo visitor_counter(); } ?></div>
    </div></div>
  </div>
</footer>
<?php endif; ?>

<?php if (($page['header'] ?? '') !== 'minimal' && (($wa && $chatStyle !== 'none') || $enquiryTab)): ?>
<div class="contact-rail no-print" role="group" aria-label="Contact GIMT">
  <a href="<?= e(site_tel($fPhone)) ?>" aria-label="Call admissions: <?= e($fPhone) ?>" title="<?= e($fPhone) ?>"><?= icon('phone', 'h-[19px] w-[19px]') ?></a>
  <?php if ($wa && $chatStyle !== 'none'): ?><a href="<?= e($wa) ?>" target="_blank" rel="noopener" class="is-wa" aria-label="Chat with us on WhatsApp (opens in a new tab)" title="WhatsApp"><?= icon('whatsapp-brand', 'h-[22px] w-[22px]') ?></a><?php endif; ?>
  <?php if ($enquiryTab): ?><?= enquiry_tab() ?><?php endif; ?>
</div>
<?php endif; ?>
<?php if ($renderModal): ?>
<?= enquiry_modal(['source' => ($popupAuto > 0 ? 'enquiry-popup-' : 'enquiry-tab-') . preg_replace('/[^a-z0-9-]+/', '-', strtolower((string) $active)), 'auto' => $popupAuto]) ?>
<?php endif; ?>
<?php /* CMS › Banners "Home popup" (homepage) / Announcements "Popup" (other pages): once per visit, core/popup.ts */ ?>
<?= function_exists('notice_modal') && (!$adminPreview || (function_exists('site_banner_preview') && (site_banner_preview()['placement'] ?? '') === 'popup')) ? notice_modal() : '' ?>
<?php if ($mcta): ?>
<?= mobile_cta_bar(is_array($mcta) ? $mcta : []) ?>
<?php endif; ?>
<?= back_to_top() ?>

<?= function_exists('consent_banner') ? consent_banner() : '' ?>
<?= site_assets_footer() ?>
<?php if (($opts['chatbot'] ?? true) !== false && is_file(__DIR__ . '/partials/chatbot.php')) { require_once __DIR__ . '/partials/chatbot.php'; if (function_exists('chatbot_widget')) { echo chatbot_widget(); } } ?>
<?= site_custom_code('body') ?>
</body>
</html>
