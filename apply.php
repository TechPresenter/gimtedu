<?php
/**
 * Online application (/apply) — one clean single-page form (sf_apply_classic_form(), multipart POST here, server-side
 * validation with inline errors). The multi-step React island ApplyWizard (frontend/site/islands/ApplyWizard.tsx →
 * /api/public/apply) is still available at /apply?wizard=1.
 *
 *   /apply?program=<slug|id>         preselect a program
 *   /apply?wizard=1                  step-by-step wizard instead of the single page
 *   /apply?ack=<application_no>&t=…  printable acknowledgement (token = HMAC, see pf_ack_token())
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_forms.php';

$programs = pf_programs();

/** Add the one-time form token (timing check + duplicate protection, see pf_form_token()) to the server-rendered form. */
function apply_with_token(string $html): string
{
    return (string) preg_replace('/(<input type="hidden" name="_csrf"[^>]*>)/', '$1<input type="hidden" name="_ft" value="' . e(pf_form_token()) . '">', $html, 1);
}
$initial = pf_find_program((string) ($_GET['program'] ?? ''));
$c = sf_contact();
$session = sf_session_name();

/* ---------------------------------------------------------------- acknowledgement view */
if (isset($_GET['ack'])) {
    // the number and token leave the page address after the first check: analytics tags record the address, and the next page gets it as referrer
    $ackRef = [(string) $_GET['ack'], (string) ($_GET['t'] ?? '')];
    if ($ackRef === ['view', '']) {
        $ackRef = $_SESSION['apply_ack'] ?? $ackRef;
    }
    $ack = pf_find_ack($ackRef[0], $ackRef[1]);
    if ($ack && isset($_GET['t'])) {
        $_SESSION['apply_ack'] = $ackRef;
        redirect(pf_site_url('apply') . '?ack=view' . (!empty($_GET['new']) ? '&new=1' : ''), 303);
    }
    if (!$ack) {
        http_response_code(404);
    }
    site_header([
        'title' => $ack ? 'Application Acknowledgement' : 'Acknowledgement Not Found',
        'description' => 'Acknowledgement of your online application to Global Institute of Management & Technology.',
        'robots' => 'noindex,nofollow', 'active' => 'admissions', 'loader' => false, 'cursor' => false, 'canonical' => absolute_url('apply'),
    ]);
    ?>
    <style>@media print { footer, .cta-band, .whatsapp-fab { display: none !important; } body { background: #fff !important; } main section { padding: 0 !important; } }</style>
    <?= section_open(['bg' => 'light', 'class' => 'print:bg-white']) ?>
      <?php if ($ack): ?>
        <?= sf_ack_view($ack, !empty($_GET['new'])) ?>
        <?php if (!empty($_GET['new'])): $tp = pf_find_program((string) $ack['program_id']); ?>
        <script<?= site_nonce_attr() ?>>(function(k){try{if(sessionStorage.getItem(k))return;sessionStorage.setItem(k,'1');}catch(e){}if(window.gimtTrack){gimtTrack('generate_lead',<?= js_json(['form' => 'application', 'program' => $ack['program_short'] . ' — ' . $ack['program_name']]) ?>);gimtTrack('submit_application',<?= js_json(['program' => $tp['slug'] ?? '', 'program_code' => $tp['code'] ?? '', 'level' => program_level_label($ack['program_level'])]) ?>);}})('gimt_applied_<?= (int) $ack['id'] ?>');</script>
        <?php endif; ?>
      <?php else: ?>
        <div class="apf-notice">
          <h1>We could not find that acknowledgement</h1>
          <p>Open the full link you saved when you applied. If you do not have it, contact the admission office with your application number.</p>
          <div class="mt-6 flex flex-wrap gap-3">
            <?= button_link('Contact Admissions', '/contact?type=admission#message', 'explore', ['icon' => '']) ?>
            <?= button_link('Back to Admissions', '/admissions', 'outline', ['icon' => '']) ?>
          </div>
        </div>
      <?php endif; ?>
    <?= section_close() ?>
    <?php
    site_footer(site_form_page_footer());
    return;
}

/* ---------------------------------------------------------------- no-JS form post */
$classicErrors = [];
$classicMessage = '';
$old = [];
if (is_post()) {
    $old = array_map(fn ($v) => is_string($v) ? $v : '', $_POST);
    if (pf_post_too_large()) {
        $classicMessage = 'Your documents are too large to upload together (maximum ' . human_filesize(pf_upload_limits()['total']) . ' in total). Please choose smaller files and submit again.';
    } elseif (!csrf_valid()) {
        $classicMessage = 'Your session expired before the form was submitted. Please attach your documents and submit again.';
    } else {
        try {
            // E.164 phones (+ "<field>_country"), one-time form token (a resubmitted form goes to the first acknowledgement)
            $in = pf_prepare_input($_POST);
            if (($replay = pf_token_replay($in)) && !empty($replay['data']['ack_url'])) {
                redirect($replay['data']['ack_url'] . '&new=1', 303);
            }
            pf_guard('apply', $in, 20, 3600);
            $res = pf_submit_application($in, $_FILES);
            pf_token_consume($in, $res);
            redirect($res['data']['ack_url'] . '&new=1', 303);
        } catch (PublicFormException $e) {
            $classicMessage = $e->getMessage();
            $classicErrors = $e->errors;
            if ($classicErrors && array_filter(array_keys($classicErrors), fn ($k) => str_starts_with($k, 'doc_')) === array_keys($classicErrors)) {
                $classicMessage .= ' Please attach your documents again.';
            } elseif ($classicErrors) {
                $classicMessage .= ' For security, documents must be attached again.';
            }
        }
    }
    $initial = $initial ?? pf_find_program(is_string($_POST['program_id'] ?? null) ? $_POST['program_id'] : '');
}
// one single-page form by default; the step-by-step ApplyWizard stays available at /apply?wizard=1
$classic = empty($_GET['wizard']) || is_post();
$open = sf_admissions_open();

$title = $initial ? 'Apply for ' . $initial['short_name'] . ' — Admissions ' . $session : 'Apply Online — Admissions ' . $session;
site_header([
    'title' => $title,
    'description' => 'Apply online to Global Institute of Management & Technology (GIMT), Noida for the ' . $session . ' session. Simple 7-step application, secure document upload, instant application number. Application (registration) fee ' . sa_application_fee() . '.',
    'active' => 'admissions', 'seo' => ['route', '/apply'], 'canonical' => absolute_url('apply'),
    // task page: logo, phone and form only (no menu, no "Apply Now" that would lead back here)
    'header' => 'minimal', 'announce' => false, 'admission_bar' => false, 'loader' => false, 'body_class' => 'apf-page',
    'schema' => [sf_breadcrumb_schema(['Home' => '', 'Admissions' => 'admissions', 'Apply Online' => 'apply'])],
]);

// form page: quiet header, the application is the only focus
site_form_page_hero(
    $initial ? 'Apply for ' . $initial['short_name'] . ', session ' . $session : 'Apply online for ' . $session,
    'Keep your photo, marksheets and ID proof ready to attach.',
    ['Admissions' => '/admissions', 'Apply Online'],
    [['clock', 'About 10 minutes'], ['wallet', 'Application fee ' . sa_application_fee()], ['shield-check', 'Secure document upload'], ['badge-check', 'Instant application number']]
);
?>

<?= section_open(['id' => 'application', 'bg' => 'light', 'label' => 'Online application form', 'class' => 'apf-section']) ?>
  <?php if (!$programs): ?>
    <div class="apf-notice">
      <h2>Programs will be announced soon</h2>
      <p>Online applications open as soon as programs for the <?= e($session) ?> session are published. Leave your details and a counsellor will call you.</p>
      <div class="mt-6"><?= button_link('Request a Call Back', '/admissions#enquiry', 'accent') ?></div>
    </div>
  <?php elseif (!$open): ?>
    <div class="apf-notice">
      <h2>Online applications are currently closed</h2>
      <p>Register your interest and our admission team will inform you as soon as applications open for the next intake.</p>
      <div class="mt-6 flex flex-wrap gap-3"><?= button_link('Register Your Interest', '/admissions#enquiry', 'accent') ?><?= button_link('Call ' . $c['phone'], sf_tel($c['phone']), 'outline', ['icon' => '', 'icon_left' => 'phone']) ?></div>
    </div>
  <?php elseif ($classic): ?>
    <div class="apf-layout">
      <div class="apf-side">
        <nav class="apf-nav" aria-label="Sections of the form" data-apf-nav>
          <p class="apf-now" data-apf-now></p>
          <div class="apf-bar" aria-hidden="true"><span data-apf-bar></span></div>
          <ol>
            <?php foreach (sf_apply_steps() as $i => $step): ?>
            <li><a href="#apply-step-<?= $i + 1 ?>" data-name="<?= e($step) ?>"><span class="apf-num" aria-hidden="true"><?= $i + 1 ?></span><?= icon('check', 'apf-tick h-4 w-4') ?><span><?= e($step) ?></span><span class="sr-only"></span></a></li>
            <?php endforeach; ?>
          </ol>
        </nav>
        <div class="apf-help">
          <h2>Need help with the form?</h2>
          <p><span class="apf-help-short">Need help? </span>Call <a href="<?= e(sf_tel($c['phone'])) ?>" class="link"><?= e($c['phone']) ?></a><?= $c['whatsapp_url'] ? ' or <a href="' . e($c['whatsapp_url']) . '" target="_blank" rel="noopener" class="link">chat on WhatsApp<span class="sr-only"> (opens WhatsApp)</span></a>' : '' ?>.</p>
        </div>
      </div>
      <div class="min-w-0"><?= apply_with_token(sf_apply_classic_form($programs, $initial, $old, $classicErrors, $classicMessage, true)) ?></div>
    </div>
    <?= sf_apply_script() ?>
  <?php else: ?>
    <?= island('ApplyWizard', sf_apply_props($programs, $initial) + ['security' => ['token' => pf_form_token(), 'captcha' => pf_captcha_public()]], sf_apply_skeleton(count($programs)) . apply_with_token(sf_apply_classic_form($programs, $initial)), ['eager' => true, 'class' => 'block']) ?>
  <?php endif; ?>
<?= section_close() ?>

<?php $applyFaqs = sf_faqs(['admissions', 'fees'], sf_admission_faq_defaults(), 8); ?>
<?= section_open(['id' => 'faq', 'bg' => 'white']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">Application questions</h2>
      <a href="<?= e(site_url('admissions#faq')) ?>" class="link-arrow mt-5">All admission questions<?= icon('arrow-right', 'h-4 w-4') ?></a>
    </div>
    <div class="min-w-0 lg:col-span-8"><?= faq_accordion(array_slice($applyFaqs, 0, 6), ['defaultOpen' => -1]) ?></div>
  </div>
<?= section_close() ?>

<?php site_footer(site_form_page_footer());
