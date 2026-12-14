<?php
/**
 * Admissions (/admissions) — key facts, how to apply (ProgressSteps island), programs & eligibility (Tabs island), fees +
 * scholarships, documents, important dates, FAQs (Accordion island) and the counselling enquiry form (EnquiryForm
 * island → /api/public/enquiry). Page styles: assets/css/src/refine-admissions.css (.adm-*).
 * Anchors used by menus: #process #eligibility #fees #scholarships #documents #dates #faq #enquiry
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_forms.php';

$programs = pf_programs();
$groups = sf_program_groups($programs);
$session = sf_session_name();
$c = sf_contact();
$faqs = sf_faqs(['admissions', 'fees'], sf_admission_faq_defaults(), 8);
$keyDates = sf_key_dates();
$dates = sf_important_dates();
$feeRows = sf_fee_overview($programs);
$scholarships = sf_scholarships();
$docs = sf_documents();
$modes = sf_payment_modes();
$openText = (string) setting('admissions_open_text', 'Admissions Open for ' . $session);
$heroImage = 'assets/images/site/students-atrium.jpg';

site_header([
    'title' => 'Admissions ' . $session . ' — Eligibility, Fees & How to Apply',
    'description' => 'Admissions open for ' . $session . ' at Global Institute of Management & Technology (GIMT), Noida. Check eligibility, fees, scholarships, documents required and important dates, then apply online or talk to a counsellor.',
    'active' => 'admissions', 'seo' => ['route', '/admissions'],
    'preload' => [asset($heroImage)],
    'schema' => [sf_breadcrumb_schema(['Home' => '', 'Admissions' => 'admissions']), sf_faq_schema($faqs)],
]);

page_hero(
    'Admissions ' . $session,
    'Your journey to GIMT starts here',
    ['Admissions'],
    $heroImage,
    'UG, PG, diploma and certificate programs in Noida, with merit scholarships and placement assistance. The online application takes about 10 minutes.',
    [],
    ['image_alt' => 'Students working together on a laptop', 'gold' => $session,
     'actions' => button_link('Apply Online', '/apply', 'accent', ['size' => 'lg']) . button_link('Talk to a Counsellor', '#enquiry', 'outline', ['size' => 'lg', 'icon' => '', 'icon_left' => 'phone'])]
);
?>

<!-- Key facts + quick jump -->
<section class="adm-facts bg-white" aria-labelledby="admissions-open-title">
  <div class="container-site">
    <h2 id="admissions-open-title" class="sr-only"><?= e($openText) ?></h2>
    <dl class="facts is-grid" style="--cols:4">
      <?php foreach ($keyDates as $d): ?>
        <div><dt><?= e($d['label']) ?></dt><dd><?= e($d['value']) ?><span class="adm-fact-note"><?= e($d['note']) ?></span></dd></div>
      <?php endforeach; ?>
    </dl>
    <nav class="mt-8" aria-label="On this page">
      <ul class="pill-row scrollbar-none justify-start">
        <?php foreach (['process' => 'How to apply', 'eligibility' => 'Eligibility', 'fees' => 'Fees', 'scholarships' => 'Scholarships', 'documents' => 'Documents', 'dates' => 'Dates', 'faq' => 'Questions', 'enquiry' => 'Counselling'] as $id => $label): ?>
          <li class="shrink-0"><a href="#<?= $id ?>" class="chip"><?= e($label) ?></a></li>
        <?php endforeach; ?>
      </ul>
    </nav>
  </div>
</section>

<!-- Admission process -->
<?= section_open(['id' => 'process']) ?>
  <?= section_heading('How to apply', 'Five steps from choosing a program to your student ID.') ?>
  <?= progress_steps(sa_admission_steps()) ?>
<?= section_close() ?>

<!-- Programs & eligibility -->
<?= section_open(['id' => 'eligibility', 'bg' => 'light']) ?>
  <?= section_heading('Programs and eligibility', 'Duration, intake and tuition fee of every program in the ' . $session . ' session.', '', 'left', '<a href="' . e(site_url('programs')) . '" class="link-arrow">Compare all programs' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?php
  $certificates = array_values(array_filter($groups['other'] ?? [], fn ($p) => $p['level'] === 'Certificate'));
  $groups['other'] = array_values(array_filter($groups['other'] ?? [], fn ($p) => $p['level'] !== 'Certificate'));
  $tabMeta = ['ug' => 'Undergraduate', 'pg' => 'Postgraduate', 'other' => 'Diploma'];
  $relaxation = '<p class="adm-note">SC / ST / OBC (non-creamy layer) candidates get a 5% relaxation in minimum marks, as per government norms.</p>';
  $tabs = [];
  $panels = [];
  foreach ($groups as $key => $list) {
      if ($list) {
          $tabs[] = ['key' => $key, 'label' => $tabMeta[$key] . ' (' . count($list) . ')'];
          // the relaxation only concerns programs with minimum marks
          $panels[] = sf_eligibility_table($list) . (array_filter($list, fn ($p) => str_contains((string) $p['eligibility'], '%')) ? $relaxation : '');
      }
  }
  if ($certificates) {
      $tabs[] = ['key' => 'certificate', 'label' => 'Certificate (' . count($certificates) . ')'];
      $panels[] = '<p class="adm-elig">Short courses' . (($months = sf_months_range($certificates)) !== '' ? ' of ' . e($months) : '') . '. Choose a course group to see each course with its duration, modules and fee.</p>'
          . '<div class="adm-groups">' . sf_certificate_groups($certificates) . '</div>';
  }
  ?>
  <?php if ($tabs): ?>
    <?= content_tabs($tabs, $panels, ['variant' => 'pills']) ?>
  <?php else: ?>
    <div class="rounded-2xl border border-warm-2 bg-white p-8">
      <h3 class="font-display text-lg font-bold text-brand-900">Programs for <?= e($session) ?> will be announced soon</h3>
      <p class="mt-1 text-slate-600">Leave your number below and our counsellors will share the details as soon as they are published.</p>
      <div class="mt-5"><?= button_link('Register interest', '#enquiry', 'outline') ?></div>
    </div>
  <?php endif; ?>
<?= section_close() ?>

<!-- Fees & scholarships -->
<?= section_open(['id' => 'fees']) ?>
  <?= section_heading('Fees', 'Tuition fee by level, and when each fee is due.', '', 'left', '<a href="' . e(site_url('contact?type=scholarship#message')) . '" class="link-arrow">Ask for the detailed fee structure' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <?php if ($feeRows): ?>
    <div class="table-wrap">
      <table class="dir-table is-stack adm-fees">
        <caption class="sr-only">Tuition fee and admission fee by program level</caption>
        <thead><tr><th scope="col">Level</th><th scope="col">Programs</th><th scope="col">Tuition fee</th><th scope="col">Admission fee</th></tr></thead>
        <tbody>
          <?php foreach ($feeRows as $f): ?>
            <tr>
              <td data-label="Level"><?= e($f['title']) ?></td>
              <td data-label="Programs"><?= e($f['programs']) ?></td>
              <td data-label="Tuition fee"><span><strong><?= e($f['range']) ?></strong><?= $f['unit'] !== '' ? ' ' . e($f['unit']) : '' ?></span></td>
              <td data-label="Admission fee"><strong><?= e($f['admission_fee']) ?></strong></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <h3 class="adm-sub">When you pay</h3>
  <ol class="numlist is-three">
    <li><h3>Application fee: <?= e(sa_application_fee()) ?></h3><p>The application (registration) fee, paid with your application.</p></li>
    <li><h3>Admission fee</h3><p>Payable only after your application is approved.</p></li>
    <li><h3>Tuition fee</h3><p>Semester-wise or in instalments.</p></li>
  </ol>
  <dl class="facts mt-8">
    <?php if ($modes): ?><div><dt>Payment modes</dt><dd><?= e(implode(', ', $modes)) ?></dd></div><?php endif; ?>
    <div><dt>Education loan</dt><dd>Our admission team guides you on the loan documents</dd></div>
  </dl>

  <div id="scholarships" class="adm-scholarships">
    <h2 class="section-title">Scholarships</h2>
    <div>
    <?php if (!$scholarships): ?>
      <p class="adm-statement"><?= e(sa_scholarship_statement()) ?>.</p>
    <?php else: ?>
      <dl class="facts">
        <?php foreach ($scholarships as $s): ?>
          <div><dt><?= e($s['value']) ?></dt><dd><?= e($s['title']) ?><span class="adm-fact-note"><?= e($s['text']) ?></span></dd></div>
        <?php endforeach; ?>
      </dl>
    <?php endif; ?>
      <p class="mt-4"><a href="<?= e(site_url('contact?type=scholarship#message')) ?>" class="link-arrow">Ask which scholarship fits you<?= icon('arrow-right', 'h-4 w-4') ?></a></p>
    </div>
  </div>
<?= section_close() ?>

<!-- Documents -->
<?= section_open(['id' => 'documents', 'bg' => 'light']) ?>
  <?= section_heading('Documents you need', 'Clear scans or phone photos are fine for the online form. Bring the originals when you enrol.') ?>
  <div class="grid gap-5 lg:grid-cols-2">
    <?php foreach ([
        ['Upload with the online form', $docs['online'], 'Accepted files: ' . $docs['formats'] . '.'],
        ['Bring when you enrol', $docs['originals'], 'Originals are checked and returned on the same day. Keep one self-attested photocopy of each.'],
    ] as [$title, $list, $note]): ?>
      <section class="adm-docs">
        <h3><?= e($title) ?></h3>
        <ul>
          <?php foreach ($list as $d): ?><li><span><?= e($d['label']) ?></span><span><?= e($d['note']) ?></span></li><?php endforeach; ?>
        </ul>
        <p><?= e($note) ?></p>
      </section>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>

<!-- Important dates -->
<?= section_open(['id' => 'dates']) ?>
  <?= section_heading('Important dates', 'The ' . $session . ' admission cycle. Dates are confirmed to every applicant by email.') ?>
  <ol class="htimeline adm-dates" style="--cols:<?= max(1, count($dates)) ?>">
    <?php foreach ($dates as $d): ?>
      <li class="is-<?= e($d['state']) ?>">
        <p class="htimeline-step"><?= e($d['when']) ?></p>
        <p class="adm-state"><?= ['done' => 'Completed', 'current' => 'Ongoing', 'upcoming' => 'Upcoming'][$d['state']] ?? '' ?></p>
        <h3 class="htimeline-title"><?= !empty($d['url']) ? '<a class="hover:underline" href="' . e(cms_link($d['url'])) . '">' . e($d['title']) . '</a>' : e($d['title']) ?></h3>
        <?php if ($d['text'] !== ''): ?><p class="htimeline-text"><?= e($d['text']) ?></p><?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ol>
  <p class="adm-note">Campus visits: <?= e($c['hours']) ?>.</p>
<?= section_close() ?>

<!-- FAQs -->
<?= section_open(['id' => 'faq', 'bg' => 'light']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-4">
      <h2 class="section-title">Common questions</h2>
      <p class="section-lead">About eligibility, the form, fees and scholarships.</p>
      <p class="mt-4"><?= ($faqUrl = sf_url_if('/faq')) ? '<a href="' . e($faqUrl) . '" class="link-arrow">View all questions' . icon('arrow-right', 'h-4 w-4') . '</a>' : '<a href="' . e(site_url('contact?type=admission#message')) . '" class="link-arrow">Ask a question' . icon('arrow-right', 'h-4 w-4') . '</a>' ?></p>
    </div>
    <div class="min-w-0 lg:col-span-8"><?= faq_accordion($faqs, ['defaultOpen' => -1]) ?></div>
  </div>
<?= section_close() ?>

<!-- Counselling enquiry -->
<?= section_open(['id' => 'enquiry']) ?>
  <div class="grid gap-8 lg:grid-cols-12 lg:gap-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Talk to an admission counsellor</h2>
      <p class="section-lead">Not sure which program is right for you? A counsellor calls you within one working day about eligibility, fees and scholarships.</p>
      <dl class="facts mt-7">
        <div><dt>Admission helpline</dt><dd><a class="hover:underline" href="<?= e(sf_tel($c['phone'])) ?>"><?= e($c['phone']) ?></a></dd></div>
        <?php if ($c['whatsapp_url']): ?><div><dt>WhatsApp</dt><dd><a class="hover:underline" href="<?= e($c['whatsapp_url']) ?>" target="_blank" rel="noopener">Chat with a counsellor</a></dd></div><?php endif; ?>
        <div><dt>Email</dt><dd><a class="break-words hover:underline" href="mailto:<?= e($c['admission_email']) ?>"><?= e($c['admission_email']) ?></a></dd></div>
        <div><dt>Office hours</dt><dd><?= e($c['hours']) ?></dd></div>
      </dl>
    </div>
    <div class="lg:col-span-7">
      <?= enquiry_form([
          'endpoint' => base_url('api/public/enquiry'), 'theme' => 'light',
          'title' => 'Request a call back', 'subtitle' => 'Free guidance from our admission team.', 'submitLabel' => 'Request a Call Back',
          'successTitle' => 'Request received!', 'successMessage' => 'Thank you! Our admission counsellor will call you within one working day.',
          'hidden' => ['source' => 'admissions-page', 'form' => 'counselling'],
          'fields' => [
              ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'col' => 'half', 'maxLength' => 150, 'minLength' => 2, 'autocomplete' => 'name'],
              ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'col' => 'half', 'autocomplete' => 'tel', 'country' => 'IN'],
              ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'autocomplete' => 'email', 'maxLength' => 190],
              ['name' => 'city', 'label' => 'City', 'col' => 'half', 'maxLength' => 80, 'autocomplete' => 'address-level2'],
              ['name' => 'state', 'label' => 'State', 'type' => 'state', 'col' => 'half', 'placeholder' => 'Select your state'],
              ['name' => 'program_id', 'label' => 'Program of Interest', 'type' => 'select', 'options' => sf_program_select_options($programs), 'placeholder' => 'Select a program (optional)'],
              ['name' => 'message', 'label' => 'Your Question', 'type' => 'textarea', 'rows' => 3, 'maxLength' => 2000, 'placeholder' => 'e.g. I scored 82% in Class 12. Am I eligible for a scholarship?'],
          ],
      ]) ?>
    </div>
  </div>
<?= section_close() ?>

<?php site_footer([
    'cta_title' => 'Ready to apply?',
    'cta_text' => 'Fill the online form now, or look at the programs once more.',
    'cta_primary' => ['label' => 'Apply Online', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
