<?php
/**
 * Contact (/contact) — compact header, "Send us a message" (EnquiryForm island → /api/public/contact) beside the contact
 * details (phone, e-mail, office hours, address, WhatsApp), the map below, then FAQs. On phones the details come first.
 * No CTA band or floating widgets (site_form_page_footer()).
 * ?type=<admission|program|scholarship|campus_visit|placement|student_support|general> preselects the enquiry type.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_forms.php';

$c = sf_contact();
$types = pf_contact_types();
$type = (string) ($_GET['type'] ?? '');
$type = isset($types[$type]) && empty($types[$type]['hidden']) ? $type : '';
$faqs = sf_faqs(['general', 'admissions', 'campus'], sf_contact_faq_defaults(), 6);
$city = (string) setting('city', 'Noida');
$name = institute_name();

site_header([
    'title' => 'Contact Us — Admissions, Campus Visits & Support',
    'description' => site_meta_description('Contact ' . $name . ' (' . setting('institute_short_name', 'GIMT') . '), ' . $city . '. Call ' . $c['phone'] . ', email ' . $c['email'] . ', visit our ' . $city . ' campus or send us a message — we reply within one working day.'),
    'active' => 'contact', 'seo' => ['route', '/contact'], 'announce' => false, 'loader' => false,
    // ContactPage about the site organisation (@id — its address, logo and profiles come from the header's entity);
    // the contact points listed on this page are added to that same entity
    'schema' => array_values(array_filter([
        sf_breadcrumb_schema(['Home' => '', 'Contact Us' => 'contact']),
        ['@context' => 'https://schema.org', '@type' => 'ContactPage', 'name' => 'Contact ' . $name, 'url' => absolute_url('contact'),
         'mainEntity' => seo_ld_org_ref() + ['contactPoint' => array_values(array_filter([
             seo_ld_clean(['@type' => 'ContactPoint', 'contactType' => 'admissions', 'telephone' => $c['phone'], 'email' => $c['admission_email'], 'areaServed' => 'IN']),
             $c['support_email'] !== '' ? ['@type' => 'ContactPoint', 'contactType' => 'customer support', 'email' => $c['support_email'], 'areaServed' => 'IN'] : null,
         ]))]],
        sf_faq_schema($faqs),
    ])),
]);

site_form_page_hero('Contact us', 'Questions about admissions, programs, campus visits or student support.', ['Contact']);

// contact details: [label, value, href]
$details = array_values(array_filter([
    ['Phone', $c['phone'], sf_tel($c['phone'])],
    ['Email', $c['email'], 'mailto:' . $c['email']],
    $c['admission_email'] !== $c['email'] ? ['Admissions', $c['admission_email'], 'mailto:' . $c['admission_email']] : null,
    $c['support_email'] !== $c['email'] ? ['Support', $c['support_email'], 'mailto:' . $c['support_email']] : null,
    ['Hours', $c['hours'], null],
]));
// without a zoom level the Google embed shows the whole district instead of the building
$map = preg_match('#^https://(www\.)?google\.[a-z.]+/maps#', $c['map_embed']) ? $c['map_embed'] : '';
if (str_contains($map, 'output=embed')) {
    // exact coordinates (Settings: latitude, longitude) give one pin instead of every search result near the address
    [$lat, $lng] = [setting('latitude'), setting('longitude')];
    $map = is_numeric($lat) && is_numeric($lng) ? 'https://www.google.com/maps?q=' . rawurlencode($lat . ',' . $lng) . '&output=embed' : $map;
    $map .= preg_match('/[?&]z=/', $map) ? '' : '&z=16';
}
$address = (string) preg_replace('/ - (\d{6})$/', "\u{00A0}-\u{00A0}$1", $c['address']); // the PIN code does not start a line
?>

<!-- Message form + contact details, then the map -->
<?= section_open(['id' => 'message', 'bg' => 'light', 'class' => 'cn-sec cn-contact']) ?>
  <div class="grid gap-x-12 gap-y-8 lg:grid-cols-12">
    <div class="order-2 lg:order-1 lg:col-span-7">
      <?= enquiry_form([
          'endpoint' => base_url('api/public/contact'), 'theme' => 'light', 'title' => 'Send us a message', 'titleTag' => 'h2', 'subtitle' => 'We reply within one working day.',
          'submitLabel' => 'Send Message', 'successTitle' => 'Message sent!', 'successMessage' => 'Thank you for reaching out. Our team will get back to you within one working day.',
          'consent' => 'I agree to the Terms & Conditions and Privacy Policy, and allow GIMT to contact me about my enquiry.',
          'hidden' => ['source' => 'contact-page'],
          'fields' => [
              ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'col' => 'half', 'minLength' => 2, 'maxLength' => 150, 'autocomplete' => 'name'],
              ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'email'],
              ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'col' => 'half', 'autocomplete' => 'tel'],
              home_state_field(['col' => 'half']),
              ['name' => 'enquiry_type', 'label' => 'Enquiry Type', 'type' => 'select', 'required' => true, 'options' => pf_contact_type_options(), 'placeholder' => 'Select enquiry type', 'value' => $type],
              ['name' => 'message', 'label' => 'Your Message', 'type' => 'textarea', 'required' => true, 'rows' => 4, 'minLength' => 10, 'maxLength' => 2000],
          ],
      ]) ?>
      <p class="cn-note mt-3"><?php $legal = array_filter([sf_page_exists('/terms-and-conditions') ? sf_link('/terms-and-conditions', 'Terms & Conditions', 'cn-link') : '', sf_page_exists('/privacy-policy') ? sf_link('/privacy-policy', 'Privacy Policy', 'cn-link') : '']); ?>Your details are used to respond to your enquiry.<?= $legal ? ' Read our ' . implode(' and ', $legal) . '.' : '' ?></p>
    </div>
    <div class="order-1 lg:order-2 lg:col-span-5" id="locations">
      <h2 class="cn-title">Call, write or visit</h2>
      <dl class="facts cu-rows is-narrow cn-text mt-4">
        <?php foreach ($details as [$label, $value, $href]): ?>
          <div><dt><?= e($label) ?></dt><dd><?php if ($href): ?><a href="<?= e($href) ?>" class="cn-value"><?= e($value) ?></a><?php else: ?><?= e($value) ?><?php endif; ?></dd></div>
        <?php endforeach; ?>
        <div><dt>Address</dt><dd><?= e($name) ?><span class="mt-0.5 block font-normal text-slate-600"><?= e($address) ?></span></dd></div>
      </dl>
      <div class="cn-actions mt-5">
        <a href="<?= e(sf_tel($c['phone'])) ?>" class="btn btn-outline lg:hidden"><?= icon('phone', 'h-4 w-4') ?>Call</a>
        <?php if ($c['whatsapp_url']): ?><a href="<?= e($c['whatsapp_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline"><?= icon('whatsapp-brand', 'h-4 w-4 text-whatsapp') ?>WhatsApp<span class="sr-only"> (opens in a new tab)</span></a><?php endif; ?>
        <a href="<?= e($c['directions_url']) ?>" target="_blank" rel="noopener" class="btn btn-outline"><?= icon('map-pin', 'h-4 w-4') ?>Directions<span class="sr-only"> (opens Google Maps)</span></a>
      </div>
    </div>
  </div>
  <div class="cn-map mt-8 lg:mt-10">
    <p class="cn-map-text"><strong><?= e($name) ?></strong><?= e($address) ?><a href="<?= e($c['map_url']) ?>" target="_blank" rel="noopener" class="link-arrow">Open in Google Maps<?= icon('arrow-right', 'h-4 w-4') ?></a></p>
    <?php if ($map !== ''): ?><iframe src="<?= e($map) ?>" title="Map showing the location of <?= e($name) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe><?php endif; ?>
  </div>
<?= section_close() ?>

<!-- FAQs -->
<?php if ($faqs): ?>
<?= section_open(['id' => 'faq', 'class' => 'cn-sec']) ?>
  <?php $faqUrl = sf_url_if('/faq'); ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">Common questions</h2>
      <p class="section-lead">About admission, scholarships and visiting the campus.</p>
      <p class="mt-4"><a href="<?= e($faqUrl ?: site_url('admissions#faq')) ?>" class="link-arrow"><?= $faqUrl ? 'View all questions' : 'Admission questions' ?><?= icon('arrow-right', 'h-4 w-4') ?></a></p>
    </div>
    <div class="lg:col-span-8"><?= faq_accordion($faqs, ['columns' => 1, 'defaultOpen' => -1]) ?></div>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?php site_footer(site_form_page_footer());
