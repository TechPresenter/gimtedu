<?php
/**
 * Hostel (/hostel) — status of the hostel, interest registration and advice for students who need a room now.
 * Status comes from Settings › Website › Hostel page (hostel_page(), app/services/hostel_life.php):
 *   planned (default)  the hostel is a PROPOSAL (owner, December 2026): keep the "Proposed" labels, offer no booking and show no
 *                      location, fee, facility, photo or date that is not typed in Settings;
 *   open               shows the active hostels of the Hostel module;
 *   hidden             404, no menu link.
 * SEO title / description and the menu link: database/seed/05_cms_core.php + 66_hostel_page.php.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/partials/site_academic.php';
require_once APP_ROOT . '/app/services/public_forms.php';
require_once APP_ROOT . '/app/services/hostel_life.php';

$page = hostel_page();
if ($page['status'] === 'hidden') {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}
$hostels = $page['status'] === 'open' ? sa_try(fn () => hostel_public_list(), []) : [];
$open = (bool) $hostels; // "open" without any hostel in the module would be an empty promise: the page then stays "Proposed"
$proposed = '<span class="badge badge-orange shrink-0">Proposed</span>';
$opts = fn (array $list): array => array_map(fn ($v, $l) => ['value' => (string) $v, 'label' => $l], array_keys($list), array_values($list));

$facts = array_filter([
    ['bed-double', 'Status', $open ? 'Open' : 'Planned, not open yet'],
    ['calendar-check', 'Room booking', $open ? 'Through the hostel office' : 'Not started'],
    $page['location'] !== '' || !$open ? ['map-pin', 'Location', $page['location'] ?: 'To be announced'] : null,
    $page['opening'] !== '' || !$open ? ['calendar-days', 'Opening', $page['opening'] ?: 'To be announced'] : null,
    $page['fees'] !== '' || !$open ? ['wallet', 'Fees', $page['fees'] ?: 'To be announced'] : null,
]);
$steps = $open ? [
    ['title' => 'Send Your Request', 'text' => 'Tell us which hostel, room and food you prefer.', 'icon' => 'file-text'],
    ['title' => 'Talk to the Hostel Office', 'text' => 'The office calls you and tells you which rooms are free.', 'icon' => 'phone'],
    ['title' => 'Get Your Room', 'text' => 'A room is yours only after the office allots it and confirms it in writing.', 'icon' => 'key-round'],
] : [
    ['title' => 'Register', 'text' => 'Fill in the short form. It is free and you can withdraw at any time.', 'icon' => 'file-text'],
    ['title' => 'We Plan', 'text' => 'Your answers show how many students need a room, and what kind of room.', 'icon' => 'users'],
    ['title' => 'You Get the News', 'text' => 'When the location, fees and opening date are confirmed, we contact you by phone or email.', 'icon' => 'megaphone'],
];
$faqs = $open ? [
    ['q' => 'How do I get a hostel room?', 'a' => 'Send the form on this page. The hostel office calls you, tells you which rooms are free and explains the next steps.'],
    ['q' => 'Does the form book a room?', 'a' => 'No. A room is booked only after the hostel office allots it and confirms it in writing.'],
    ['q' => 'Do I have to pay anything to send the form?', 'a' => 'No. The form is free. Pay hostel fees only after the office has allotted a room, and always ask for a receipt.'],
] : [
    ['q' => 'Is the GIMT hostel open?', 'a' => 'No. The hostel is a proposal. It is not open and no room can be booked today.'],
    ['q' => 'Does registering book a room for me?', 'a' => 'No. Registering only tells us that you are interested. It does not book or promise a room.'],
    ['q' => 'Do I have to pay to register?', 'a' => 'No. Registration is free. GIMT does not take any hostel deposit or booking amount at present.'],
    ['q' => 'When will the hostel open, and where?', 'a' => $page['location'] === '' && $page['opening'] === '' ? 'The location and the opening date are not final. They will be published on this page when they are confirmed.'
        : ($page['location'] !== '' ? 'Planned location: ' . $page['location'] . '.' : 'The location is not final.') . ' ' . ($page['opening'] !== '' ? 'Planned opening: ' . $page['opening'] . '.' : 'The opening date is not final.')],
    ['q' => 'Will there be separate hostels for girls and boys?', 'a' => 'This is not decided yet. Choose what you need in the form, so that we can plan for it.'],
    ['q' => 'I need a room now. What can I do?', 'a' => 'Please arrange your own stay for now, for example a PG or a rented room. The checklist on this page tells you what to look at before you pay.'],
    ['q' => 'Can I remove my name later?', 'a' => 'Yes. Call or write to GIMT at any time and ask us to delete your registration.'],
];

$description = $open ? 'Hostel accommodation for GIMT students in Noida: rooms, fees, facilities and how to ask for a room.'
    : 'A hostel for GIMT students is proposed. See the current status, register your interest free of charge and check what to look at before you rent a PG or room in Noida.';
$heroImage = 'assets/images/site/hero-campus-students.jpg';
// the SEO row seeded for the planned hostel ("... (Proposed) ...") no longer fits once the hostel is open: use the texts of this page
$seoRow = $open ? seo_lookup('route', null, '/hostel') : null;
$staleSeo = $seoRow && stripos(($seoRow['meta_title'] ?? '') . ' ' . ($seoRow['meta_description'] ?? ''), 'proposed') !== false;

site_header([
    'title' => $open ? 'Hostel' : 'Hostel (Proposed)',
    'description' => $description,
    'active' => 'campus',
    'seo' => $staleSeo ? null : ['route', '/hostel'],
    'image' => $heroImage,
    'preload' => [site_image($heroImage)],
    'schema' => array_values(array_filter([
        sa_breadcrumb_ld([['Home', ''], ['Campus Life', 'campus'], ['Hostel', null]]),
        ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => $open ? 'GIMT Hostel' : 'GIMT Hostel (Proposed)', 'description' => $description, 'url' => absolute_url('hostel'), 'about' => seo_ld_org_ref()],
        seo_ld_faq($faqs),
    ])),
]);

page_hero('GIMT Hostel', $open ? 'A place to stay while you study' : 'Planned for our students', ['Campus Life' => '/campus', 'Hostel'], $heroImage,
    $open ? 'See the hostels, rooms, fees and facilities, then ask the hostel office for a room.'
        : 'GIMT plans a hostel for its students. It is not open yet and rooms cannot be booked. Register your interest, and we will contact you when the details are confirmed.',
    [],
    ['eyebrow' => 'Campus Life', 'eyebrow_icon' => 'bed-double', 'image_alt' => 'GIMT students',
        'badge' => ['icon' => $open ? 'circle-check' : 'info', 'text' => $open ? 'Open for Students' : 'Proposed Hostel'],
        'actions' => ($page['register'] ? button_link($open ? 'Ask for a Room' : 'Register Your Interest', '#register', 'apply') : '')
            . ($open ? button_link('See the Hostels', '#hostels', 'outline') : button_link('I Need a Room Now', '#checklist', 'outline'))]);
?>

<!-- Where the hostel stands today -->
<?= section_open(['id' => 'status', 'padding' => 'tight', 'label' => 'Status of the hostel']) ?>
  <div class="rounded-2xl border border-slate-100 bg-white p-6 shadow-pop sm:p-8">
    <div class="flex flex-wrap items-center gap-3">
      <h2 class="font-display text-2xl font-extrabold text-brand-900">Where We Are Today</h2>
      <?= $open ? '' : $proposed ?>
    </div>
    <?php if ($page['update'] !== ''): ?>
      <p class="mt-4 flex gap-3 rounded-xl bg-brand-50 p-4 text-[15px] leading-relaxed text-brand-900"><?= icon('megaphone', 'mt-0.5 h-5 w-5 shrink-0 text-accent-600') ?><span><?= nl2br(e($page['update'])) ?></span></p>
    <?php endif; ?>
    <dl class="mt-6 grid gap-x-8 gap-y-6 sm:grid-cols-2 lg:grid-cols-<?= count($facts) >= 5 ? '5' : '3' ?>">
      <?php foreach ($facts as [$ic, $label, $value]): ?>
        <div class="flex gap-3 lg:block">
          <span class="tint-navy inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"><?= icon($ic, 'h-5 w-5') ?></span>
          <div class="min-w-0 lg:mt-3">
            <dt class="text-[13px] font-semibold text-slate-600"><?= e($label) ?></dt>
            <dd class="mt-0.5 text-[15px] font-bold leading-snug text-brand-900"><?= e($value) ?></dd>
          </div>
        </div>
      <?php endforeach; ?>
    </dl>
    <?php if ($page['facilities']): ?>
      <h3 class="mt-8 font-display text-lg font-extrabold text-brand-900"><?= $open ? 'Facilities' : 'Planned Facilities' ?></h3>
      <?= check_list($page['facilities'], 'mt-4 grid gap-x-8 sm:grid-cols-2 lg:grid-cols-3') ?>
    <?php endif; ?>
  </div>
<?= section_close() ?>

<?php if ($hostels): ?>
<!-- Hostels of the Hostel module -->
<?= section_open(['id' => 'hostels', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Our Hostels', 'Rooms, yearly fees and facilities of each hostel.', 'Accommodation') ?>
  <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3" data-stagger="70">
    <?php foreach ($hostels as $h): ?>
      <article class="card card-hover flex h-full flex-col overflow-hidden">
        <?php if ($h['image']): ?><img src="<?= e(site_image($h['image'])) ?>" alt="<?= e($h['name']) ?>" class="aspect-[16/9] w-full object-cover" loading="lazy" decoding="async"><?php endif; ?>
        <div class="flex flex-1 flex-col p-6">
          <div class="flex items-start justify-between gap-3">
            <h3 class="font-display text-xl font-extrabold text-brand-900"><?= e($h['name']) ?></h3>
            <span class="badge badge-blue shrink-0"><?= e($h['type_label']) ?></span>
          </div>
          <?php if (trim((string) $h['description']) !== ''): ?><p class="mt-2 text-sm leading-relaxed text-slate-600"><?= e(str_limit(strip_tags((string) $h['description']), 220)) ?></p><?php endif; ?>
          <dl class="mt-4 space-y-2 text-sm">
            <?php foreach (array_filter(['Rooms' => implode(', ', $h['rooms']), 'Hostel fee' => $h['annual_fee'] > 0 ? money($h['annual_fee']) . ' per year' : '', 'Mess' => $h['mess_fee'] > 0 ? money($h['mess_fee']) . ' per year' : '',
                'Address' => (string) $h['address'], 'Visiting hours' => (string) $h['visiting_hours']]) as $label => $value): ?>
              <div class="flex gap-3"><dt class="w-28 shrink-0 text-slate-600"><?= e($label) ?></dt><dd class="min-w-0 font-semibold text-brand-900"><?= e($value) ?></dd></div>
            <?php endforeach; ?>
          </dl>
          <?php if ($h['amenities']): ?><?= check_list($h['amenities'], 'mt-5 grid gap-x-4 sm:grid-cols-2') ?><?php endif; ?>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<!-- Interest form -->
<?= section_open(['id' => 'register', 'bg' => $open ? null : 'light', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-10 lg:grid-cols-12">
    <div class="lg:col-span-5">
      <?= section_heading($open ? 'Ask for a Room' : 'Register Your Interest', $open ? 'Tell the hostel office what you need. This form is a request, not a booking.' : 'Tell us what kind of room you need. This is not a booking and it costs nothing.', 'For Students & Applicants', 'left') ?>
      <?= progress_steps($steps, ['orientation' => 'vertical']) ?>
    </div>
    <div class="lg:col-span-7">
      <?php if ($page['register']): ?>
        <?= enquiry_form([
            'endpoint' => base_url('api/public/hostel-interest'), 'theme' => 'light', 'id' => 'hostel-form',
            'title' => $open ? 'Hostel Room Request' : 'Hostel Interest Form', 'subtitle' => 'Takes about one minute. Fields marked * are required.',
            'submitLabel' => $open ? 'Send Request' : 'Register My Interest', 'successTitle' => $open ? 'Request received' : 'You are on the list',
            'successMessage' => 'Thank you. We have your details and will contact you about the hostel.',
            'hidden' => ['source' => 'hostel-page'],
            'consent' => 'I agree that GIMT may contact me about the hostel by phone, SMS, email or WhatsApp. I understand that this is not a booking.',
            'fields' => [
                ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'col' => 'half', 'minLength' => 2, 'maxLength' => 150, 'autocomplete' => 'name'],
                ['name' => 'phone', 'label' => 'Phone Number', 'type' => 'tel', 'required' => true, 'col' => 'half', 'autocomplete' => 'tel'],
                ['name' => 'email', 'label' => 'Email Address (optional)', 'type' => 'email', 'col' => 'half', 'maxLength' => 190, 'autocomplete' => 'email'],
                ['name' => 'student_status', 'label' => 'Your Status', 'type' => 'select', 'required' => true, 'col' => 'half', 'options' => $opts(hostel_interest_student_statuses()), 'placeholder' => 'Select one'],
                ['name' => 'hostel_type', 'label' => 'Hostel You Need', 'type' => 'select', 'required' => true, 'col' => 'half', 'options' => $opts(hostel_interest_types()), 'placeholder' => 'Select one'],
                ['name' => 'move_in', 'label' => 'Needed From', 'type' => 'select', 'required' => true, 'col' => 'half', 'options' => $opts(hostel_interest_move_in()), 'placeholder' => 'Select one'],
                ['name' => 'room_type', 'label' => 'Room', 'type' => 'select', 'col' => 'half', 'options' => $opts(hostel_interest_room_types()), 'value' => 'any'],
                ['name' => 'food_preference', 'label' => 'Food', 'type' => 'select', 'col' => 'half', 'options' => $opts(hostel_interest_food()), 'value' => 'any'],
                ['name' => 'program_id', 'label' => 'Program (optional)', 'type' => 'select', 'options' => pf_program_options(), 'placeholder' => 'Not decided yet'],
                ['name' => 'city', 'label' => 'Home City (optional)', 'col' => 'half', 'maxLength' => 80, 'autocomplete' => 'address-level2'],
                ['name' => 'state', 'label' => 'Home State (optional)', 'type' => 'state', 'col' => 'half'],
                ['name' => 'message', 'label' => 'Anything Else? (optional)', 'type' => 'textarea', 'rows' => 3, 'maxLength' => 1000, 'placeholder' => 'For example: a medical need, or the month you want to move in'],
            ]]) ?>
      <?php else: ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-8">
          <h3 class="font-display text-xl font-extrabold text-brand-900">Registration is closed at the moment</h3>
          <p class="mt-3 text-[15.5px] leading-relaxed text-slate-600">Please contact us if you have a question about the hostel.</p>
          <div class="mt-5"><?= button_link('Contact GIMT', '/contact', 'explore') ?></div>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?= section_close() ?>

<?php if (!$open): ?>
<!-- General advice for renting a room now -->
<?= section_open(['id' => 'checklist', 'class' => 'scroll-mt-20']) ?>
  <?= section_heading('Need a Room Now?', 'Until the hostel opens, students arrange their own stay. Check these six things before you pay for a PG or a rented room.', 'Before You Rent') ?>
  <div class="grid gap-5 sm:grid-cols-2 xl:grid-cols-3" data-stagger="60">
    <?php foreach ([
        ['eye', 'See the Room Yourself', 'Visit in daylight with a parent or friend. Check water, power, ventilation and the washroom. Do not pay for a room you have seen only in photos.'],
        ['file-text', 'Get It in Writing', 'Ask for a rent agreement with the rent, deposit, notice period and what is included: food, electricity, Wi-Fi, cleaning.'],
        ['wallet', 'Keep Payment Proof', 'Pay by bank transfer or UPI and take a receipt. Ask when and how the deposit is returned.'],
        ['shield-check', 'Look at Safety', 'Check door locks, the fire exit, lighting in the lane and who can enter the building. Ask about the entry timings.'],
        ['bus', 'Try the Journey', 'Travel from the room to GIMT in Sector 18, Noida once at class time, so you know how long it takes and what it costs.'],
        ['user-check', 'Complete the Verification', 'Give the owner your ID for tenant verification with the police. Share the address and the owner\'s phone number with your family.'],
    ] as [$ic, $title, $text]): ?>
      <?= feature_tile($ic, $title, $text) ?>
    <?php endforeach; ?>
  </div>
  <p class="mt-6 flex gap-3 text-sm leading-relaxed text-slate-600"><?= icon('info', 'mt-0.5 h-5 w-5 shrink-0 text-accent-600') ?><span>This is general advice. GIMT does not list or recommend any PG, broker or rented room on this page.</span></p>
<?= section_close() ?>
<?php endif; ?>

<!-- Questions -->
<?= section_open(['id' => 'faq', 'bg' => 'light', 'class' => 'scroll-mt-20']) ?>
  <div class="grid gap-8 lg:grid-cols-12">
    <div class="lg:col-span-4">
      <?= section_heading('Hostel Questions', 'Short answers about the hostel and the registration.', 'FAQs', 'left') ?>
      <?= button_link('Ask Us Something Else', '/contact', 'outline', ['size' => 'sm']) ?>
    </div>
    <div class="lg:col-span-8"><?= faq_accordion($faqs, ['mode' => 'single', 'defaultOpen' => 0]) ?></div>
  </div>
<?= section_close() ?>

<?php site_footer([
    'cta_title' => 'Planning to Study at GIMT?',
    'cta_text' => 'See the programs and apply online. Our admission team can answer your questions.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs'],
]);
