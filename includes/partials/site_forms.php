<?php
/**
 * Page helpers for the admissions, online application and contact pages (unit site_forms):
 * admissions.php, apply.php, contact.php. Business logic lives in app/services/public_forms.php.
 *
 * Content is database-driven (programs, academic_sessions, scholarships, faqs, events, settings) with sensible
 * fallbacks so every page renders on an empty CMS.
 */
require_once APP_ROOT . '/app/services/public_forms.php';
require_once APP_ROOT . '/app/services/seo_schema.php'; // shared JSON-LD builders (FAQPage, BreadcrumbList)
require_once __DIR__ . '/site_academic.php'; // verified admission facts (sa_application_fee, sa_admission_steps, sa_scholarship_statement …)

/* ------------------------------------------------------------------ Session, dates, contact data */

function sf_session_name(): string
{
    return (string) (pf_admission_session()['name'] ?? (date('Y') . '-' . substr((string) (date('Y') + 1), 2)));
}

function sf_admissions_open(): bool
{
    $s = pf_admission_session();
    return (int) ($s['admissions_open'] ?? 1) === 1;
}

/** Date from a setting (Y-m-d) or null. */
function sf_setting_date(string $key): ?string
{
    $v = trim((string) setting($key, ''));
    return $v !== '' && strtotime($v) ? date('Y-m-d', strtotime($v)) : null;
}

/** Admission deadline (Y-m-d) set in Settings — the same source as site_admissions_deadline() — or null = rolling admissions. */
function sf_deadline_date(): ?string
{
    $ts = function_exists('site_admissions_deadline') ? site_admissions_deadline() : null;
    return $ts ? date('Y-m-d', $ts) : null;
}

/** Published selection process (entrance test / interview) — one wording for /admissions, /faq and generated answers. */
function sf_selection_text(): string
{
    return 'Applicants appear for the GIMT Aptitude Test and a personal interview, scheduled within 7 days of document verification. Valid CUET, JEE Main, CAT, MAT or CMAT scores can be submitted in place of the aptitude test.';
}

/** Four key facts under the /admissions hero: [label, value, note] — each fact is said once on the page. */
function sf_key_dates(): array
{
    $s = pf_admission_session();
    $start = $s['start_date'] ?? null;
    $end = $s['end_date'] ?? null;
    $last = sf_deadline_date();
    return [
        ['label' => 'Applications', 'value' => sf_admissions_open() ? 'Open now' : 'Closed', 'note' => $last ? 'Last date ' . format_date($last, 'd M Y') . ', subject to seats' : 'Rolling admissions, until seats are filled'],
        ['label' => 'Application fee', 'value' => sa_application_fee(), 'note' => 'Registration fee, with your application'],
        ['label' => 'Entrance & interview', 'value' => 'Within 7 days', 'note' => 'After document verification'],
        ['label' => 'Academic session', 'value' => $start ? date('M Y', strtotime($start)) . ' – ' . date('M Y', strtotime((string) $end)) : sf_session_name(), 'note' => 'Semester system'],
    ];
}

/**
 * Important-dates timeline: admission cycle milestones from the academic sessions + settings, plus upcoming
 * admission events from the events table. Each item: date (Y-m-d|null), when (display), title, text, icon, state.
 */
function sf_important_dates(): array
{
    $s = pf_admission_session();
    $today = date('Y-m-d');
    $items = [];
    if (!empty($s['start_date'])) {
        $open = sf_setting_date('admission_open_date') ?? date('Y-m-01', strtotime($s['start_date'] . ' -6 months'));
        $items[] = ['date' => $open, 'when' => sf_setting_date('admission_open_date') ? format_date($open, 'd M Y') : date('M Y', strtotime($open)), 'title' => 'Online applications open',
            'text' => 'Applications for the ' . $s['name'] . ' session opened for all UG, PG, diploma and certificate programs.', 'icon' => 'file-text'];
        $items[] = ['date' => $s['start_date'], 'when' => format_date($s['start_date'], 'd M Y'), 'title' => 'Session ' . $s['name'] . ' begins',
            'text' => 'Orientation week and induction for the first batch of the session.', 'icon' => 'graduation-cap'];
    }
    $items[] = ['date' => null, 'when' => (string) setting('counselling_schedule', 'Every Saturday · 10:00 AM'), 'title' => 'Counselling and merit rounds',
        'text' => 'Rolling merit lists and one-to-one counselling on campus and online for verified applicants.', 'icon' => 'users', 'state' => 'current'];
    $last = sf_deadline_date();
    $items[] = ['date' => $last, 'when' => $last ? format_date($last, 'd M Y') : 'Until seats are filled', 'title' => $last ? 'Last date to apply' : 'Rolling admissions',
        'text' => $last ? 'Seats are allotted in order of merit and completed applications.' : 'Applications are accepted until seats are filled.', 'icon' => 'calendar-clock', 'state' => $last ? null : 'current'];
    try {
        foreach (db_all("SELECT title, slug, excerpt, venue, start_datetime FROM events WHERE status = 'published' AND show_on_website = 1 AND category IN ('admission','webinar')
                         AND start_datetime >= ? ORDER BY start_datetime LIMIT 3", [date('Y-m-d 00:00:00')]) as $ev) {
            $items[] = ['date' => substr($ev['start_datetime'], 0, 10), 'when' => format_date($ev['start_datetime'], 'd M Y'), 'title' => $ev['title'],
                'text' => (string) ($ev['excerpt'] ?: $ev['venue']), 'icon' => 'calendar-days', 'url' => sf_page_exists('/events/' . $ev['slug']) ? '/events/' . $ev['slug'] : null];
        }
        $next = db_row("SELECT name, start_date FROM academic_sessions WHERE start_date > ? ORDER BY start_date LIMIT 1", [(string) ($s['start_date'] ?? $today)]);
        if ($next) {
            $nOpen = date('Y-m-01', strtotime($next['start_date'] . ' -6 months'));
            $items[] = ['date' => $nOpen, 'when' => date('M Y', strtotime($nOpen)) . ' (expected)', 'title' => 'Applications for ' . $next['name'] . ' open',
                'text' => 'Register your interest now to get early counselling and scholarship updates for the next session.', 'icon' => 'sparkles'];
        }
    } catch (Throwable $e) {
    }
    // undated (ongoing) items sort at today
    $key = fn ($it) => $it['date'] ?? (($it['state'] ?? null) === 'current' ? $today : $today . '~');
    usort($items, fn ($a, $b) => strcmp($key($a), $key($b)));
    foreach ($items as &$it) {
        $it['state'] = $it['state'] ?? ($it['date'] && $it['date'] < $today ? 'done' : 'upcoming');
    }
    unset($it);
    return $items;
}

/** Institute contact details from settings (with the brief's defaults). */
function sf_contact(): array
{
    $wa = preg_replace('/\D+/', '', (string) setting('whatsapp_number', ''));
    $lat = (string) setting('latitude', '');
    $lng = (string) setting('longitude', '');
    $address = (string) setting('address', 'Wave One, 36th Floor, L-2A, Pocket G, Sector 18, Noida, Uttar Pradesh - 201301');
    $query = rawurlencode(institute_name() . ', ' . $address);
    return [
        'phone' => (string) setting('phone', '+91 9955446477'),
        'phone_alt' => (string) setting('phone_alt', ''),
        'email' => (string) setting('email', 'info@gimt.ac.in'),
        'admission_email' => (string) setting('admission_email', 'admissions@gimt.ac.in'),
        'support_email' => (string) setting('support_email', 'support@gimt.ac.in'),
        'hours' => (string) setting('office_hours', 'Mon - Sat, 9:00 AM - 6:00 PM'),
        'address' => $address,
        'whatsapp' => $wa,
        'whatsapp_url' => $wa ? 'https://wa.me/' . $wa . '?text=' . rawurlencode('Hello GIMT, I would like to know more about admissions.') : '',
        'map_embed' => (string) setting('map_embed_url', ''),
        'map_url' => 'https://www.google.com/maps/search/?api=1&query=' . ($lat !== '' && $lng !== '' ? rawurlencode($lat . ',' . $lng) : $query),
        'directions_url' => 'https://www.google.com/maps/dir/?api=1&destination=' . ($lat !== '' && $lng !== '' ? rawurlencode($lat . ',' . $lng) : $query),
    ];
}

function sf_tel(string $phone): string
{
    return 'tel:' . preg_replace('/[^\d+]/', '', $phone);
}

/**
 * True when a site path resolves to a real page: a root PHP page (faq.php, campus.php …), a pretty URL whose handler
 * exists (programs/x → program.php, events/x → event.php …) or a published CMS page served by page.php
 * (privacy-policy, terms-and-conditions). Used so these pages never link to a page that does not exist (yet).
 */
function sf_page_exists(string $path): bool
{
    static $cache = [];
    $slug = trim((string) parse_url($path, PHP_URL_PATH), '/');
    if (array_key_exists($slug, $cache)) {
        return $cache[$slug];
    }
    if ($slug === '') {
        return $cache[$slug] = true;
    }
    $handlers = ['programs' => 'program', 'blog' => 'post', 'events' => 'event', 'notices' => 'notice', 'gallery' => 'gallery', 'page' => 'page'];
    if (preg_match('#^([a-z0-9\-]+)/[a-z0-9\-]+$#', $slug, $m)) {
        return $cache[$slug] = isset($handlers[$m[1]]) ? is_file(APP_ROOT . '/' . $handlers[$m[1]] . '.php') : false;
    }
    if (!preg_match('/^[a-z0-9\-]+$/', $slug)) {
        return $cache[$slug] = false;
    }
    if (is_file(APP_ROOT . '/' . $slug . '.php')) {
        return $cache[$slug] = true;
    }
    try {
        return $cache[$slug] = is_file(APP_ROOT . '/page.php') && (int) db_value("SELECT COUNT(*) FROM pages WHERE slug = ? AND status = 'published'", [$slug]) > 0;
    } catch (Throwable $e) {
        return $cache[$slug] = false;
    }
}

/** Site URL for $path when that page exists, else null. */
function sf_url_if(string $path): ?string
{
    return sf_page_exists($path) ? site_url(ltrim($path, '/')) : null;
}

/** Link to $path when the page exists, else the plain (escaped) text. */
function sf_link(string $path, string $text, string $class = 'link'): string
{
    $url = sf_url_if($path);
    return $url ? '<a class="' . e($class) . '" href="' . e($url) . '">' . e($text) . '</a>' : e($text);
}

/* ------------------------------------------------------------------ Programs, fees, scholarships, documents */

/** Programs grouped for tabs: ug | pg | other (diploma & certificate). */
function sf_program_groups(array $programs): array
{
    $groups = ['ug' => [], 'pg' => [], 'other' => []];
    foreach ($programs as $p) {
        $groups[$p['level'] === 'UG' ? 'ug' : (in_array($p['level'], ['PG', 'PhD'], true) ? 'pg' : 'other')][] = $p;
    }
    return $groups;
}

function sf_fee_text(array $p): string
{
    return (float) ($p['fee_per_year'] ?? 0) > 0 ? money($p['fee_per_year']) . ' ' . trim((string) ($p['fee_label'] ?: '/ Year')) : 'On request';
}

/**
 * Programs of one group: name, stream, duration, intake, tuition fee, apply link (phones: compact two-line rows, see
 * .adm-programs in refine-admissions.css). When every row has the same eligibility it is printed once above the table.
 */
function sf_eligibility_table(array $programs, string $caption = 'Programs, duration, intake and tuition fee'): string
{
    if (!$programs) {
        return '<p class="rounded-2xl border border-warm-2 bg-white p-6 text-slate-600">Programs for this level will be announced soon. '
            . '<a class="link" href="' . e(site_url('contact')) . '">Contact the admission office</a> for details.</p>';
    }
    $elig = fn (array $p): string => trim((string) ($p['eligibility'] ?? '')) ?: 'As per university norms.';
    $all = array_values(array_unique(array_map($elig, $programs)));
    $shared = count($all) === 1;
    $rows = '';
    foreach ($programs as $p) {
        $suffix = pf_program_suffix($p);
        $stream = trim((string) ($p['category'] ?? ''));
        $rows .= '<tr>'
            . '<td class="adm-p-name"><a href="' . e(site_url('programs/' . $p['slug'])) . '">' . e($p['name']) . ($suffix !== '' ? ' (' . e($suffix) . ')' : '') . '</a></td>'
            . '<td class="adm-p-stream">' . e($stream !== '' && strcasecmp($stream, program_level_label($p['level'])) !== 0 ? $stream : '—') . '</td>'
            . '<td class="adm-p-fact">' . e((string) ($p['duration_label'] ?: rtrim(rtrim((string) $p['duration_years'], '0'), '.') . ' Years')) . '</td>'
            . ($shared ? '' : '<td class="adm-p-elig">' . e($elig($p)) . '</td>')
            . '<td class="adm-p-fact">' . ($p['intake_capacity'] ? e((string) $p['intake_capacity']) . ' seats' : '—') . '</td>'
            . '<td class="adm-p-fact adm-p-fee">' . e(sf_fee_text($p)) . '</td>'
            . '<td class="adm-p-apply"><a href="' . e(site_url('apply?program=' . rawurlencode($p['slug']))) . '" class="link-arrow">Apply' . icon('arrow-right', 'h-4 w-4') . '<span class="sr-only"> for ' . e($p['name']) . '</span></a></td></tr>';
    }
    return ($shared ? '<p class="adm-elig"><strong>Eligibility:</strong> ' . e($all[0]) . '</p>' : '')
        . '<div class="table-wrap"><table class="dir-table adm-programs"><caption class="sr-only">' . e($caption) . '</caption>'
        . '<thead><tr><th scope="col">Program</th><th scope="col">Stream</th><th scope="col">Duration</th>' . ($shared ? '' : '<th scope="col">Eligibility</th>')
        . '<th scope="col">Intake</th><th scope="col">Tuition fee</th><th scope="col"><span class="sr-only">Apply</span></th></tr></thead>'
        . '<tbody>' . $rows . '</tbody></table></div>';
}

/** "1 to 6 months" for a list of certificate courses ('' when no duration is known). */
function sf_months_range(array $programs): string
{
    $m = array_filter(array_map(fn ($p) => preg_match('/(\d+)\s*month/i', (string) $p['duration_label'], $x) ? (int) $x[1] : (int) round((float) ($p['duration_years'] ?? 0) * 12), $programs));
    if (!$m) {
        return '';
    }
    return min($m) === max($m) ? min($m) . ' month' . (min($m) === 1 ? '' : 's') : min($m) . ' to ' . max($m) . ' months';
}

/** Certificate courses as one row per course group, linking to the filtered list on /certifications. */
function sf_certificate_groups(array $certificates): string
{
    $by = [];
    foreach ($certificates as $p) {
        $by[site_cert_group_key($p) ?: 'other'][] = $p;
    }
    $html = '';
    foreach (site_cert_groups() + ['other' => ['label' => 'More certificate courses', 'blurb' => '']] as $key => $g) {
        $list = $by[$key] ?? [];
        if ($list) {
            $html .= '<li><a href="' . e(site_url('certifications' . ($key !== 'other' ? '?group=' . rawurlencode($key) : '')) . '#courses') . '"><span class="min-w-0 flex-1"><span class="linklist-title">' . e($g['label']) . '</span>'
                . ($g['blurb'] !== '' ? '<span class="linklist-text">' . e($g['blurb']) . '</span>' : '') . '</span>'
                . '<span class="linklist-meta">' . count($list) . ' course' . (count($list) === 1 ? '' : 's') . '</span>' . icon('arrow-right') . '</a></li>';
        }
    }
    return $html !== '' ? '<ul class="linklist">' . $html . '</ul>' : '';
}

/** Fee overview, one row per level: programs, tuition fee range, admission fee (payable after approval). */
function sf_fee_overview(array $programs): array
{
    $meta = ['ug' => 'Undergraduate', 'pg' => 'Postgraduate', 'diploma' => 'Diploma', 'certificate' => 'Certificate courses'];
    $groups = array_fill_keys(array_keys($meta), []);
    foreach ($programs as $p) {
        $groups[$p['level'] === 'UG' ? 'ug' : (in_array($p['level'], ['PG', 'PhD'], true) ? 'pg' : ($p['level'] === 'Certificate' ? 'certificate' : 'diploma'))][] = $p;
    }
    $sessionId = !empty(pf_admission_session()['id']) ? (int) pf_admission_session()['id'] : null;
    $out = [];
    foreach (array_filter($groups) as $key => $list) {
        $fees = array_values(array_filter(array_map(fn ($p) => (float) $p['fee_per_year'], $list)));
        $cert = $key === 'certificate';
        $partial = count($fees) < count($list);   // some courses have no published fee: say so instead of hiding it
        $names = array_map(fn ($p) => $p['short_name'], $list);
        $out[] = [
            'key' => $key, 'title' => $meta[$key], 'count' => count($list),
            'programs' => $cert ? count($list) . ' courses' . (($r = sf_months_range($list)) !== '' ? ' of ' . $r : '') : implode(', ', array_slice($names, 0, 6)) . (count($names) > 6 ? ' +' . (count($names) - 6) . ' more' : ''),
            'range' => !$fees ? 'On request' : (min($fees) === max($fees) ? money(min($fees)) : money(min($fees)) . ' – ' . money(max($fees))),
            'unit' => !$fees ? '' : ($cert ? 'per course' . ($partial ? '; other courses on request' : '') : 'per year'),
            'admission_fee' => money(admission_default_fee((int) $list[0]['id'], $sessionId)),
        ];
    }
    return $out;
}

/** Scholarships: active rows from the fees module, else the institute's standard schemes. */
function sf_scholarships(): array
{
    $icons = ['merit' => 'trophy', 'sports' => 'medal', 'sibling' => 'users', 'staff_ward' => 'id-card', 'waiver' => 'hand-coins', 'discount' => 'percent', 'scholarship' => 'award'];
    try {
        $rows = db_all("SELECT name, type, value, category, criteria, max_amount FROM scholarships WHERE status = 'active' AND category <> 'staff_ward'
                        ORDER BY CASE WHEN type = 'percentage' THEN 0 ELSE 1 END, value DESC, name LIMIT 6");
    } catch (Throwable $e) {
        $rows = [];
    }
    if ($rows) {
        return array_map(fn ($r) => [
            'title' => $r['name'],
            'value' => $r['type'] === 'percentage' ? 'Up to ' . rtrim(rtrim(number_format((float) $r['value'], 2), '0'), '.') . '%' : money($r['value']),
            'text' => (string) ($r['criteria'] ?: 'Awarded as per the institute scholarship policy.') . ($r['max_amount'] ? ' Maximum ' . money($r['max_amount']) . '.' : ''),
            'icon' => $icons[$r['category']] ?? 'award',
        ], $rows);
    }
    // no invented schemes or percentages: without active rows the page shows a neutral note instead (admissions.php)
    return [];
}

/** Payment modes enabled in Settings > Payment, as labels. */
function sf_payment_modes(): array
{
    $labels = admission_payment_modes();
    $enabled = array_filter(array_map('trim', explode(',', (string) setting('enabled_payment_modes', 'upi,card,bank_transfer,online'))));
    return array_values(array_filter(array_map(fn ($m) => $labels[$m] ?? null, $enabled)));
}

/** Documents checklist: online upload (from the application rules) + originals at enrollment. */
function sf_documents(): array
{
    $online = [];
    foreach (pf_document_specs() as $key => $spec) {
        $optional = in_array('Certificate', $spec['optional_for'] ?? [], true);
        $online[] = ['label' => $spec['label'], 'note' => match ($spec['when']) {
            'always' => $optional ? 'Required, optional for certificate courses' : 'Required for all programs', 'pg' => 'Required for PG programs', 'category' => 'If claiming a reserved category', default => 'Optional',
        }, 'required' => $spec['when'] !== 'category'];
    }
    $originals = [
        ['label' => 'Original marksheets & pass certificates', 'note' => 'Class 10, Class 12 / Diploma and graduation (PG)'],
        ['label' => 'Transfer Certificate (TC)', 'note' => 'From the last institution attended'],
        ['label' => 'Migration Certificate', 'note' => 'If your board / university is different'],
        ['label' => 'Character Certificate', 'note' => 'Issued by the last institution'],
        ['label' => 'Category / Income Certificate', 'note' => 'For reservation or scholarship benefits'],
        ['label' => 'Gap Certificate (affidavit)', 'note' => 'Only if there is a gap after the qualifying exam'],
        ['label' => '4 passport-size photographs', 'note' => 'Same as the photo uploaded online'],
    ];
    return ['online' => $online, 'originals' => $originals, 'formats' => 'PDF, JPG or PNG up to ' . human_filesize(pf_upload_limits()['document']) . ' per file; photograph JPG, PNG or WebP up to ' . human_filesize(pf_upload_limits()['photo'])];
}

/* ------------------------------------------------------------------ FAQs & structured data */

/** FAQs from the CMS (given categories), else $defaults. Items: q, a, category. */
function sf_faqs(array $categories, array $defaults, int $limit = 8): array
{
    try {
        $in = implode(',', array_fill(0, count($categories), '?'));
        $rows = db_all("SELECT question, answer, category FROM faqs WHERE status = 'active' AND category IN ($in) ORDER BY FIELD(category, $in), sort_order, id LIMIT " . (int) $limit, array_merge($categories, $categories));
    } catch (Throwable $e) {
        $rows = [];
    }
    if (!$rows) {
        return array_slice($defaults, 0, $limit);
    }
    return array_map(fn ($r) => ['q' => $r['question'], 'a' => trim(html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", (string) $r['answer'])), ENT_QUOTES)), 'category' => label_from_key($r['category'])], $rows);
}

function sf_admission_faq_defaults(): array
{
    $c = sf_contact();
    $session = sf_session_name();
    return [
        ['q' => 'How do I apply for admission at GIMT?', 'a' => "Choose your program, fill the online application form (it takes about 10 minutes), upload your documents and submit. The application (registration) fee is " . sa_application_fee() . ". You receive an application number instantly and an acknowledgement on email.\n\nOur admission team verifies your documents within 3 working days and schedules your entrance test or interview.", 'category' => 'Admissions'],
        ['q' => 'What are the eligibility criteria for UG and PG programs?', 'a' => 'Undergraduate programs require 10+2 or equivalent from a recognised board with at least 50% aggregate marks (45% for reserved categories). Postgraduate programs require a recognised bachelor’s degree with at least 50% marks. Program-wise eligibility is listed on the Admissions page.', 'category' => 'Eligibility'],
        ['q' => 'Is there an entrance test?', 'a' => sf_selection_text(), 'category' => 'Admissions'],
        ['q' => 'Is there an application fee?', 'a' => 'Yes — the application (registration) fee is ' . sa_application_fee() . '. The admission fee (' . money(admission_default_fee(null, null)) . ' for most UG programs) is payable only after your application is approved and the offer letter is issued.', 'category' => 'Fees'],
        ['q' => 'Can I pay the fee in instalments?', 'a' => 'Yes. Tuition can be paid semester-wise or in instalments, and our admission team guides you on education-loan documents.' . (($m = sf_payment_modes()) ? ' Payment modes: ' . implode(', ', $m) . '.' : ''), 'category' => 'Fees'],
        ['q' => 'What scholarships are available?', 'a' => sa_scholarship_statement() . '. Mention your eligibility in the application and submit supporting documents at verification.', 'category' => 'Scholarships'],
        ['q' => 'I am awaiting my Class 12 / final-year results. Can I still apply?', 'a' => 'Yes. Apply with your latest marksheet or admit card. Your admission is provisional until you submit the final marksheet before the session ' . $session . ' cut-off date.', 'category' => 'Eligibility'],
        ['q' => 'How can I track my application?', 'a' => 'Your application number and acknowledgement are emailed to you. For status updates call ' . $c['phone'] . ' or email ' . $c['admission_email'] . ' with your application number.', 'category' => 'Admissions'],
    ];
}

function sf_contact_faq_defaults(): array
{
    $c = sf_contact();
    return [
        ['q' => 'What is the admission process at GIMT?', 'a' => 'Explore programs, submit the online application with the ' . sa_application_fee() . ' application (registration) fee, upload your documents, complete verification and the entrance test / interview, then confirm your seat by paying the admission fee. Each step is explained on the Admissions page.', 'category' => 'Admissions'],
        ['q' => 'Where is GIMT located?', 'a' => institute_name() . ' (GIMT) is at ' . $c['address'] . '.', 'category' => 'Campus'],
        ['q' => 'What are the eligibility criteria for UG and PG programs?', 'a' => 'UG programs require 10+2 or equivalent with at least 50% marks (45% for reserved categories). PG programs require a recognised bachelor’s degree with at least 50% marks.', 'category' => 'Admissions'],
        ['q' => 'Do you offer scholarships?', 'a' => 'Yes — ' . lcfirst(sa_scholarship_statement()) . '.', 'category' => 'Fees'],
        ['q' => 'Can I visit the campus before admission?', 'a' => 'Absolutely. Campus visits run ' . $c['hours'] . '. Choose "Campus Visit" in the message form above and our team will confirm a slot for you.', 'category' => 'Campus'],
        ['q' => 'How can I contact the admission office?', 'a' => 'Call ' . $c['phone'] . ', email ' . $c['admission_email'] . ' or send us a message using the form on this page — a counsellor will respond within one working day.', 'category' => 'Admissions'],
    ];
}

/** FAQPage JSON-LD for [{q, a}] — [] when there are no questions (seo_jsonld_html() skips empty blocks' callers). */
function sf_faq_schema(array $faqs): array
{
    return seo_ld_faq($faqs) ?? [];
}

/** BreadcrumbList JSON-LD: ['Home' => '', 'Admissions' => 'admissions', …]. */
function sf_breadcrumb_schema(array $crumbs): array
{
    return seo_ld_breadcrumb($crumbs);
}

/* ------------------------------------------------------------------ Small render helpers */

/** Result banner for a form posted without JavaScript (see pf_flash()). */
function sf_flash_notice(string $form): string
{
    $f = pf_take_flash($form);
    if (!$f) {
        return '';
    }
    $errors = $f['errors'] ? '<ul class="mt-2 list-disc space-y-0.5 pl-5 text-[13px] font-normal">' . implode('', array_map(fn ($m) => '<li>' . e($m) . '</li>', $f['errors'])) . '</ul>' : '';
    return '<div class="mb-5 rounded-2xl px-4 py-3 text-sm font-medium ' . ($f['ok'] ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-600/15' : 'bg-red-50 text-red-700 ring-1 ring-red-600/15') . '" role="' . ($f['ok'] ? 'status' : 'alert') . '">'
        . '<p class="flex items-start gap-2">' . icon($f['ok'] ? 'circle-check' : 'circle-alert', 'mt-0.5 h-4 w-4 shrink-0') . e($f['message']) . '</p>' . $errors . '</div>';
}

/** Program options for EnquiryForm selects (value = id). */
function sf_program_select_options(array $programs): array
{
    return site_program_select_options($programs);
}

/* ------------------------------------------------------------------ Online application (apply.php) */

/** Props for the ApplyWizard island. */
function sf_apply_props(array $programs, ?array $initial): array
{
    $courses = pf_program_courses();
    $opt = pf_application_options();
    $c = sf_contact();
    $sessionId = !empty(pf_admission_session()['id']) ? (int) pf_admission_session()['id'] : null;
    $pairs = fn (array $a) => array_map(fn ($k, $v) => ['value' => (string) $k, 'label' => (string) $v], array_keys($a), array_values($a));
    $docs = [];
    foreach (pf_document_specs() as $key => $spec) {
        $docs[] = ['key' => $key, 'label' => $spec['label'], 'hint' => $spec['hint'], 'when' => $spec['when'], 'optionalFor' => $spec['optional_for'] ?? [], 'image' => $spec['image'], 'max' => $spec['max']];
    }
    return [
        'endpoint' => base_url('api/public/apply'),
        'session' => sf_session_name(),
        'applicationFee' => function_exists('sa_application_fee') ? sa_application_fee() : '₹999', // display text only
        'programs' => array_map(fn ($p) => [
            'id' => (int) $p['id'], 'name' => $p['name'], 'short' => $p['short_name'], 'slug' => $p['slug'], 'code' => trim((string) ($p['code'] ?? '')) ?: null, 'level' => $p['level'], 'levelLabel' => program_level_label($p['level']),
            'category' => (string) $p['category'], 'duration' => (string) $p['duration_label'], 'fee' => sf_fee_text($p), 'eligibility' => (string) $p['eligibility'],
            'image' => site_image($p['image']), 'seats' => $p['intake_capacity'] ? (int) $p['intake_capacity'] : null, 'popular' => (bool) $p['is_popular'],
            'admissionFee' => money(admission_default_fee((int) $p['id'], $sessionId)), 'courses' => $courses[(int) $p['id']] ?? [],
        ], $programs),
        'initialProgram' => $initial ? (int) $initial['id'] : null,
        'options' => [
            'genders' => $pairs($opt['genders']), 'categories' => $pairs($opt['categories']), 'quotas' => $pairs($opt['quotas']),
            'bloodGroups' => $opt['blood_groups'], 'qualifications' => $pairs($opt['qualifications']), 'relations' => $opt['relations'], 'states' => $opt['states'],
        ],
        'documents' => $docs,
        'limits' => ['total' => pf_upload_limits()['total'], 'minYear' => 1980, 'maxYear' => (int) date('Y'), 'maxPassingYear' => (int) date('Y') + 1],
        'help' => ['phone' => $c['phone'], 'email' => $c['admission_email'], 'whatsapp' => $c['whatsapp_url'] ?: null, 'hours' => $c['hours']],
        'links' => ['admissions' => site_url('admissions'), 'programs' => site_url('programs'), 'privacy' => sf_url_if('/privacy-policy'), 'terms' => sf_url_if('/terms-and-conditions'),
            'classic' => site_url('apply?classic=1') . ($initial ? '&program=' . rawurlencode($initial['slug']) : ''), 'contact' => site_url('contact')],
    ];
}

/** Wizard-shaped skeleton shown (with JS) until the ApplyWizard island mounts — same footprint, no layout shift. */
function sf_apply_skeleton(int $programCount = 6): string
{
    $field = '<span class="block"><span class="skeleton mb-2 block h-3 w-24 rounded"></span><span class="skeleton block h-11 w-full rounded-xl"></span></span>';
    $steps = '';
    for ($i = 0; $i < 7; $i++) {
        $steps .= '<span class="flex flex-col items-center gap-2"><span class="skeleton block h-9 w-9 rounded-full"></span><span class="skeleton hidden h-2.5 w-14 rounded lg:block"></span></span>';
    }
    // one placeholder per program card (the wizard's first step lists every program) so the page does not jump on mount
    $cards = '';
    for ($i = 0; $i < max(2, $programCount); $i++) {
        $cards .= '<span class="skeleton block h-[100px] rounded-2xl"></span>';
    }
    $checks = '<span class="grid gap-3 sm:col-span-2 sm:grid-cols-2"><span class="skeleton block h-[66px] rounded-2xl"></span><span class="skeleton block h-[66px] rounded-2xl"></span></span>';
    return '<div class="hidden [.js_&]:block [.js.no-motion_&]:hidden [.js_[data-island-state=error]_&]:hidden" aria-hidden="true">'
        . '<div class="grid gap-6 lg:grid-cols-12">'
        . '<div class="rounded-3xl border border-slate-100 bg-white shadow-soft lg:col-span-8">'
        . '<div class="border-b border-slate-100 px-5 py-5 sm:px-8"><div class="flex justify-between gap-2">' . $steps . '</div></div>'
        . '<div class="space-y-6 px-5 py-6 sm:px-8 sm:py-8"><span class="skeleton block h-7 w-64 max-w-full rounded-lg"></span><span class="skeleton block h-4 w-80 max-w-full rounded"></span>'
        . '<span class="flex gap-2"><span class="skeleton block h-9 w-24 rounded-full"></span><span class="skeleton block h-9 w-28 rounded-full"></span><span class="skeleton block h-9 w-28 rounded-full"></span></span>'
        . '<span class="grid gap-3 sm:grid-cols-2">' . $cards . '</span>'
        . '<span class="grid gap-5 sm:grid-cols-2">' . $field . $field . '<span class="sm:col-span-2">' . $field . '</span>' . $checks . '</span></div>'
        . '<div class="flex justify-between border-t border-slate-100 px-5 py-4 sm:px-8"><span class="skeleton block h-11 w-28 rounded-xl"></span><span class="skeleton block h-11 w-36 rounded-xl"></span></div>'
        . '</div>'
        . '<div class="space-y-5 lg:col-span-4"><span class="skeleton block h-80 rounded-3xl"></span><span class="skeleton block h-56 rounded-3xl"></span></div>'
        . '</div><p class="sr-only" role="status">Loading the application form…</p></div>';
}

/**
 * Complete single-page application form that works without JavaScript (multipart POST to /apply).
 * Shown by default, and inside the ApplyWizard island when that fails. $old = previous input, $errors = field errors.
 * Optional fields sit in <details class="apf-more"> (opened when they hold a value or an error); sf_apply_script() adds
 * checks while typing, the step list and the "unsaved" warning. Server rules: pf_validate_application().
 */
function sf_apply_classic_form(array $programs, ?array $initial, array $old = [], array $errors = [], string $message = '', bool $standalone = false): string
{
    $opt = pf_application_options();
    $courses = pf_program_courses();
    $defaults = ['quota' => 'general', 'nationality' => 'Indian', 'country' => 'India'];
    $val = fn (string $k, string $d = '') => e((string) ($old[$k] ?? $d));
    $err = fn (string $k) => isset($errors[$k]) ? '<p class="form-error" id="cf-' . e($k) . '-err">' . e($errors[$k]) . '</p>' : '';
    $inv = fn (string $k) => isset($errors[$k]) ? ' is-invalid" aria-invalid="true" aria-describedby="cf-' . e($k) . '-err' : '';
    $label = fn (string $k, string $text, bool $req = false) => '<label for="cf-' . e($k) . '" class="form-label">' . e($text) . ($req ? '<span class="form-required"> *</span>' : '') . '</label>';
    // 'col' => [columns of 12 on phones, columns of 12 from 640 px]
    $open = fn (array $o) => '<div class="apf-f" style="--m:' . (int) ($o['col'][0] ?? 12) . ';--d:' . (int) ($o['col'][1] ?? 6) . '">';
    $input = function (string $k, string $text, array $o = []) use ($val, $err, $inv, $label, $open, $defaults) {
        $req = !empty($o['required']);
        return $open($o) . $label($k, $text, $req)
            . '<input id="cf-' . e($k) . '" name="' . e($k) . '" type="' . e($o['type'] ?? 'text') . '" class="form-input' . $inv($k) . '" value="' . $val($k, $defaults[$k] ?? '') . '" data-label="' . e($o['label'] ?? $text) . '"'
            . ($req ? ' required' : '') . (!empty($o['max']) ? ' maxlength="' . (int) $o['max'] . '"' : '') . (!empty($o['auto']) ? ' autocomplete="' . e($o['auto']) . '"' : '')
            . (isset($o['min_num']) ? ' min="' . e((string) $o['min_num']) . '"' : '') . (isset($o['max_num']) ? ' max="' . e((string) $o['max_num']) . '"' : '') . (!empty($o['step']) ? ' step="' . e($o['step']) . '"' : '')
            . (!empty($o['rule']) ? ' data-rule="' . e($o['rule']) . '"' : '')
            . (!empty($o['placeholder']) ? ' placeholder="' . e($o['placeholder']) . '"' : '') . (!empty($o['inputmode']) ? ' inputmode="' . e($o['inputmode']) . '"' : '') . '>' . $err($k) . '</div>';
    };
    // $o['level'][value] / $o['program'][group] = data attributes read by sf_apply_script()
    $select = function (string $k, string $text, array $options, array $o = []) use ($old, $err, $inv, $label, $open, $defaults) {
        $req = !empty($o['required']);
        $cur = (string) ($old[$k] ?? ($o['default'] ?? $defaults[$k] ?? ''));
        $option = fn ($v, $l) => '<option value="' . e((string) $v) . '"' . (isset($o['level'][$v]) ? ' data-level="' . e($o['level'][$v]) . '"' : '') . ((string) $v === $cur ? ' selected' : '') . '>' . e($l) . '</option>';
        $html = $open($o) . $label($k, $text, $req) . '<select id="cf-' . e($k) . '" name="' . e($k) . '" class="form-input' . $inv($k) . '" data-label="' . e($o['label'] ?? $text) . '"' . ($req ? ' required' : '') . '>'
            . '<option value="">' . e($o['placeholder'] ?? 'Select') . '</option>';
        foreach ($options as $v => $l) {
            if (is_array($l)) {
                $html .= '<optgroup label="' . e((string) $v) . '"' . (isset($o['program'][$v]) ? ' data-program="' . (int) $o['program'][$v] . '"' : '') . '>';
                foreach ($l as $vv => $ll) {
                    $html .= $option($vv, $ll);
                }
                $html .= '</optgroup>';
            } else {
                $html .= $option($v, $l);
            }
        }
        return $html . '</select>' . $err($k) . '</div>';
    };
    $n = 0;
    $fieldset = function (string $title, string $text, string $body) use (&$n) {
        $n++;
        return '<fieldset class="apf-step" id="apply-step-' . $n . '"><legend><span class="apf-num">' . $n . '</span>' . e($title) . '</legend>'
            . ($text !== '' ? '<p class="apf-text">' . e($text) . '</p>' : '') . '<div class="apf-grid">' . $body . '</div></fieldset>';
    };
    // optional fields: closed, unless one of them was filled in or has an error
    $more = function (string $summary, array $names, string $body) use ($old, $errors, $defaults) {
        $filled = array_filter($names, fn ($k) => isset($errors[$k]) || !in_array((string) ($old[$k] ?? ''), ['', $defaults[$k] ?? ''], true));
        return '<details class="apf-more"' . ($filled ? ' open' : '') . '><summary>' . icon('plus', 'h-4 w-4') . '<span>' . e($summary) . ' <span class="apf-opt">(optional)</span></span></summary><div class="apf-grid">' . $body . '</div></details>';
    };

    // programs grouped like every other program select (Undergraduate / Postgraduate / Diploma / Certificate — group)
    $byId = array_column($programs, null, 'id');
    $byLevel = [];
    foreach (site_program_select_options($programs) as $o) {
        $p = $byId[(int) $o['value']];
        $byLevel[$o['group']][$o['value']] = $p['name'] . (($fee = sf_fee_text($p)) !== '' ? ' — ' . $fee : '');
    }
    $levels = array_map(fn ($p) => (string) $p['level'], $byId);
    $courseOpts = [];
    $courseProgram = [];
    foreach ($programs as $p) {
        foreach ($courses[(int) $p['id']] ?? [] as $c) {
            $courseOpts[$p['short_name']][(string) $c['id']] = $c['name'];
            $courseProgram[$p['short_name']] = (int) $p['id'];
        }
    }
    $years = [];
    for ($y = (int) date('Y') + 1; $y >= 1980; $y--) {
        $years[(string) $y] = (string) $y;
    }
    $default = $initial ? (string) $initial['id'] : '';

    // hidden fields go last so the spacing starts at the first visible block (the error alert or fieldset 1)
    $hidden = csrf_field() . '<input type="text" name="website" tabindex="-1" autocomplete="off" class="hidden" aria-hidden="true">';
    // plain phone inputs are Indian numbers unless typed with +code (pf_prepare_input() turns them into E.164)
    foreach (['phone', 'whatsapp', 'father_phone', 'mother_phone', 'guardian_phone'] as $f) {
        $hidden .= '<input type="hidden" name="' . e($f) . '_country" value="IN">';
    }
    $html = '<form id="apply-form" method="post" action="' . e(site_url('apply')) . '#application" enctype="multipart/form-data" class="apf" data-max-total="' . (int) pf_upload_limits()['total'] . '" novalidate>';
    if ($message !== '') {
        $html .= '<div class="form-alert" role="alert">' . icon('circle-alert', 'h-4 w-4 shrink-0') . e($message) . '</div>';
    }
    $html .= '<p class="apf-req">Fields marked <span class="form-required">*</span> are required.</p>';
    $html .= $fieldset('Program', '',
        $select('program_id', 'Program', $byLevel, ['required' => true, 'col' => [12, 8], 'placeholder' => 'Select a program', 'default' => $default, 'level' => $levels])
        . $select('category', 'Category', $opt['categories'], ['required' => true, 'col' => [12, 4]])
        . $more('Specialisation, second preference, quota', ['course_id', 'second_program_id', 'quota'],
            $select('course_id', 'Specialisation', $courseOpts, ['placeholder' => 'No specialisation / decide later', 'program' => $courseProgram])
            . $select('second_program_id', 'Second preference', $byLevel, ['placeholder' => 'None'])
            . $select('quota', 'Admission quota', $opt['quotas'])));
    // (hostel / college-transport checkboxes removed — owner decision 2026-11-17: no hostel or transport is offered)
    $html .= $fieldset('Personal details', 'Enter your name exactly as on your Class 10 certificate.',
        $input('first_name', 'First name', ['required' => true, 'max' => 80, 'col' => [12, 4], 'auto' => 'given-name', 'rule' => 'name'])
        . $input('middle_name', 'Middle name', ['max' => 80, 'col' => [6, 4], 'auto' => 'additional-name', 'rule' => 'name'])
        . $input('last_name', 'Last name', ['max' => 80, 'col' => [6, 4], 'auto' => 'family-name', 'rule' => 'name'])
        . $input('dob', 'Date of birth', ['required' => true, 'type' => 'date', 'col' => [7, 6], 'auto' => 'bday', 'max_num' => date('Y-m-d', strtotime('-14 years')), 'rule' => 'dob'])
        . $select('gender', 'Gender', $opt['genders'], ['required' => true, 'col' => [5, 6]])
        . $more('Blood group, nationality, Aadhaar number', ['blood_group', 'nationality', 'aadhaar_no'],
            $select('blood_group', 'Blood group', array_combine($opt['blood_groups'], $opt['blood_groups']), ['col' => [6, 4]])
            . $input('nationality', 'Nationality', ['max' => 60, 'col' => [6, 4]])
            . $input('aadhaar_no', 'Aadhaar number', ['max' => 14, 'placeholder' => '12 digits', 'inputmode' => 'numeric', 'col' => [12, 4], 'rule' => 'aadhaar'])));
    $html .= $fieldset('Contact and address', 'We send your application number and updates here.',
        $input('phone', 'Mobile number', ['required' => true, 'type' => 'tel', 'auto' => 'tel', 'placeholder' => '+91 98765 43210', 'rule' => 'phone'])
        . $input('email', 'Email address', ['required' => true, 'type' => 'email', 'auto' => 'email', 'max' => 190])
        . $input('address', 'Address', ['required' => true, 'col' => [12, 12], 'max' => 255, 'auto' => 'street-address', 'placeholder' => 'House no., street, locality', 'rule' => 'address'])
        . $input('city', 'City', ['required' => true, 'col' => [6, 4], 'max' => 80, 'auto' => 'address-level2'])
        . $input('pincode', 'PIN code', ['required' => true, 'col' => [6, 4], 'max' => 12, 'auto' => 'postal-code', 'inputmode' => 'numeric', 'rule' => 'pincode'])
        . $select('state', 'State', array_combine($opt['states'], $opt['states']), ['required' => true, 'col' => [12, 4]])
        . $more('Another WhatsApp number, or an address outside India', ['whatsapp', 'country'],
            $input('whatsapp', 'WhatsApp number', ['type' => 'tel', 'rule' => 'phone'])
            . $input('country', 'Country', ['max' => 80])));
    $html .= $fieldset('Parents', '',
        $input('father_name', "Father's name", ['required' => true, 'max' => 150, 'rule' => 'name'])
        . $input('mother_name', "Mother's name", ['required' => true, 'max' => 150, 'rule' => 'name'])
        . $more("Parents' mobile, occupation, income", ['father_phone', 'father_occupation', 'mother_phone', 'mother_occupation', 'family_income'],
            $input('father_phone', "Father's mobile", ['type' => 'tel', 'col' => [6, 6], 'rule' => 'phone'])
            . $input('father_occupation', "Father's occupation", ['max' => 100, 'col' => [6, 6]])
            . $input('mother_phone', "Mother's mobile", ['type' => 'tel', 'col' => [6, 6], 'rule' => 'phone'])
            . $input('mother_occupation', "Mother's occupation", ['max' => 100, 'col' => [6, 6]])
            . $input('family_income', 'Annual family income (₹)', ['type' => 'number', 'min_num' => 0, 'step' => '1000', 'inputmode' => 'numeric', 'label' => 'Annual family income']))
        . $more('Local guardian', ['guardian_name', 'guardian_relation', 'guardian_phone'],
            $input('guardian_name', 'Guardian name', ['max' => 150, 'col' => [12, 4], 'rule' => 'name'])
            . $input('guardian_relation', 'Relation', ['max' => 40, 'col' => [6, 4]])
            . $input('guardian_phone', 'Guardian mobile', ['type' => 'tel', 'col' => [6, 4], 'rule' => 'phone'])));
    $html .= $fieldset('Academic history', 'Qualifying exam: Class 12 for UG, graduation for PG, optional for certificate courses.',
        $input('tenth_board', 'Class 10 board', ['required' => true, 'max' => 100, 'placeholder' => 'e.g. CBSE'])
        . $select('tenth_year', 'Passing year', array_slice($years, 1, null, true), ['required' => true, 'col' => [6, 3], 'label' => 'Class 10 passing year'])
        . $input('tenth_percentage', 'Marks %', ['required' => true, 'type' => 'number', 'step' => '0.01', 'min_num' => 0, 'max_num' => 100, 'col' => [6, 3], 'inputmode' => 'decimal', 'label' => 'Class 10 marks %'])
        . $select('previous_qualification', 'Qualifying exam', $opt['qualifications'], ['required' => true])
        . $input('previous_board', 'Board / University', ['required' => true, 'max' => 100, 'placeholder' => 'e.g. CBSE / CCS University'])
        . $select('passing_year', 'Passing year', $years, ['required' => true, 'col' => [6, 6]])
        . $input('previous_percentage', 'Marks % / CGPA %', ['required' => true, 'type' => 'number', 'step' => '0.01', 'min_num' => 0, 'max_num' => 100, 'col' => [6, 6], 'inputmode' => 'decimal'])
        . $more('School or college, entrance exam', ['previous_institution', 'entrance_exam'],
            $input('previous_institution', 'School / College', ['max' => 190])
            . $input('entrance_exam', 'Entrance exam', ['max' => 60, 'placeholder' => 'e.g. CUET 2026, CAT 2025'])));
    $docs = '';
    foreach (pf_document_specs() as $key => $spec) {
        $k = 'doc_' . $key;
        $req = $spec['when'] === 'always';
        $note = $spec['when'] === 'category' ? 'optional' : '';
        $docs .= '<div class="apf-file" data-doc="' . e($spec['when']) . '"><div><label for="cf-' . e($k) . '" class="form-label">' . e($spec['label']) . ($req ? '<span class="form-required"> *</span>' : '') . ($note !== '' ? ' <span class="apf-opt">(' . e($note) . ')</span>' : '') . '</label>'
            . '<p class="form-hint" id="cf-' . e($k) . '-hint">' . e($spec['hint']) . '</p></div>'
            . '<div><input id="cf-' . e($k) . '" name="' . e($k) . '" type="file" accept="' . ($spec['image'] ? 'image/jpeg,image/png,image/webp' : 'application/pdf,image/jpeg,image/png,image/webp') . '" class="form-input' . $inv($k) . '"'
            . (isset($errors[$k]) ? '' : ' aria-describedby="cf-' . e($k) . '-hint"') . ' data-label="' . e($spec['label']) . '" data-max="' . (int) $spec['max'] . '"' . (!empty($spec['optional_for']) ? ' data-optional-for="' . e(implode(',', $spec['optional_for'])) . '"' : '') . ($req ? ' required' : '') . '>' . $err($k) . '</div></div>';
    }
    $html .= $fieldset('Documents', 'Clear scans or phone photos are fine. Files are stored securely and used only for admission verification.',
        '<div class="apf-files">' . $docs . '<p class="form-error" id="cf-doc_other-err">' . e($errors['doc_other'] ?? '') . '</p></div>');
    $html .= $fieldset('Declaration and submit', '',
        '<div class="apf-f" style="--m:12;--d:12"><label class="apf-declare"><input id="cf-declaration" type="checkbox" name="declaration" value="1" class="form-check' . $inv('declaration') . '"' . (pf_truthy($old['declaration'] ?? '') ? ' checked' : '') . ' required>'
        . '<span>I declare that the information provided is true and correct. I understand that my admission is subject to verification of original documents and eligibility, and I agree to the '
        . str_replace('<a ', '<a target="_blank" rel="noopener" ', sf_link('/terms-and-conditions', 'Terms & Conditions') . ' and ' . sf_link('/privacy-policy', 'Privacy Policy')) . '.</span></label>' . $err('declaration') . '</div>'
        . '<div class="apf-f" style="--m:12;--d:12"><p class="apf-fee"><strong>Application (registration) fee: ' . e(sa_application_fee()) . '.</strong> The admission fee is payable only after your application is approved.</p></div>'
        . '<div class="apf-f" style="--m:12;--d:12"><p class="form-alert apf-summary" role="alert" hidden></p><button type="submit" class="btn btn-accent btn-lg w-full sm:w-auto">Submit Application' . icon('arrow-right', 'h-4 w-4') . '</button></div>');
    $html .= '<div class="hidden">' . $hidden . '</div></form>';

    $wrapCls = $standalone ? '' : 'hidden [.js_&]:hidden [.js.no-motion_&]:block [.js_[data-island-state=error]_&]:block [html:not(.js)_&]:block';
    return '<div class="' . $wrapCls . '"><div class="apf-card">' . $html . '</div></div>';
}

/** Section names of sf_apply_classic_form(), in order (step list beside the form). */
function sf_apply_steps(): array
{
    return ['Program', 'Personal details', 'Contact and address', 'Parents', 'Academic history', 'Documents', 'Declaration and submit'];
}

/**
 * Browser help for the standalone application form (apply.php): checks each field when the student leaves it and again
 * before sending (same rules and wording as pf_validate_application()), so a typo never costs the attached documents;
 * shows only the documents the chosen program needs, marks finished sections in the step list, warns before leaving with
 * unsaved input. The form works the same without it.
 */
function sf_apply_script(): string
{
    $js = <<<'JS'
(function () {
  var form = document.getElementById('apply-form');
  if (!form || !form.closest) return;
  var $ = function (name) { return document.getElementById('cf-' + name); };
  var val = function (name) { var el = $(name); return el ? el.value.trim() : ''; };
  var fields = [].slice.call(form.querySelectorAll('input[id], select[id]'));
  var steps = [].slice.call(form.querySelectorAll('.apf-step'));
  var nav = document.querySelector('[data-apf-nav]');
  var summary = form.querySelector('.apf-summary');
  var button = form.querySelector('button[type="submit"]');
  var dirty = !!form.querySelector('.form-alert[role="alert"]:not(.apf-summary)');
  var sending = false;
  var mb = function (n) { return (n / 1048576).toFixed(1).replace('.0', '') + ' MB'; };
  var level = function () { var o = $('program_id').selectedOptions[0]; return (o && o.dataset.level) || ''; };
  var india = function () { return /^(|in|india|bharat)$/i.test(val('country')); };
  var phoneOk = function (v) {
    var d = v.replace(/\D/g, '');
    if (/^\s*(\+|00)/.test(v) && !/^(00)?91/.test(d)) return d.length >= 7 && d.length <= 17;
    return d.replace(/^(00)?91(?=\d{10}$)/, '').replace(/^0(?=\d{10}$)/, '').length === 10;
  };

  /* ---- one message per field ('' = fine) */
  function check(el) {
    if (el.disabled) return '';
    var name = el.name, v = el.type === 'checkbox' ? (el.checked ? '1' : '') : el.value.trim();
    var label = el.dataset.label || 'This field';
    if (el.type === 'file') {
      var f = el.files[0];
      if (!f) return el.required ? 'Upload your ' + label + '.' : '';
      var image = el.accept.indexOf('pdf') < 0;
      if (!(image ? /\.(jpe?g|png|webp)$/i : /\.(pdf|jpe?g|png|webp)$/i).test(f.name)) return 'Upload a ' + (image ? '' : 'PDF, ') + 'JPG, PNG or WEBP file.';
      return f.size > +el.dataset.max ? 'This file is ' + mb(f.size) + '. Maximum ' + mb(+el.dataset.max) + '.' : '';
    }
    if (name === 'guardian_phone' && !v && val('guardian_name')) return "Enter the guardian's mobile number.";
    if (name === 'country' && india() && val('state') === 'Outside India') return 'Enter the country you live in (you chose "Outside India" as the state).';
    if (!v) {
      if (!el.required) return '';
      if ((name === 'state' || name === 'pincode') && !india()) return '';
      if (name === 'declaration') return 'Please accept the declaration to submit your application.';
      return name === 'program_id' ? 'Select the program you want to apply for.' : label + ' is required.';
    }
    if (el.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) return 'Enter a valid email address.';
    if (el.type === 'number' && (isNaN(+v) || (el.min !== '' && +v < +el.min) || (el.max !== '' && +v > +el.max))) return el.max !== '' ? 'Enter a number from ' + el.min + ' to ' + el.max + '.' : 'Enter a valid amount.';
    switch (el.dataset.rule) {
      case 'name': if (!/^\p{L}[\p{L}\p{M} .'\-]*$/u.test(v)) return label + ' may only contain letters, spaces, dots and hyphens.'; break;
      case 'phone': if (!phoneOk(v)) return 'Enter a valid 10-digit mobile number (or start with + and the country code).'; break;
      case 'pincode': if (india() && !/^[1-9]\d{5}$/.test(v.replace(/\s/g, ''))) return 'Enter a valid 6-digit PIN code.'; break;
      case 'aadhaar': if (!/^\d{12}$/.test(v.replace(/\s/g, ''))) return 'Enter a valid 12-digit Aadhaar number.'; break;
      case 'address': if (v.length < 5) return 'Enter your full address.'; break;
      case 'dob':
        var age = Math.floor((Date.now() - new Date(v).getTime()) / 31557600000);
        if (!(age >= 14 && age <= 65)) return 'Applicant age must be between 14 and 65 years.';
    }
    if (name === 'second_program_id' && v === val('program_id')) return 'Second preference must be a different program.';
    if (name === 'tenth_year' && val('dob') && +v - +val('dob').slice(0, 4) < 13) return 'Class 10 passing year does not match your date of birth.';
    if (name === 'passing_year' && val('tenth_year') && +v < +val('tenth_year') + 2) return 'The qualifying exam must be at least 2 years after Class 10.';
    if (name === 'previous_qualification' && level() === 'PG' && v !== 'Graduation' && v !== 'Post Graduation') return "Postgraduate programs require a bachelor's degree. Select Graduation.";
    return '';
  }
  function show(el, msg) {
    var box = el.closest('.apf-file > div:last-child, .apf-f'), id = el.id + '-err', p = document.getElementById(id), hint = document.getElementById(el.id + '-hint');
    if (!p && msg) { p = document.createElement('p'); p.id = id; p.className = 'form-error'; box.appendChild(p); }
    if (p) p.textContent = msg;
    el.classList.toggle('is-invalid', !!msg);
    if (msg) el.setAttribute('aria-invalid', 'true'); else el.removeAttribute('aria-invalid');
    if (msg || hint) el.setAttribute('aria-describedby', msg ? id : hint.id); else el.removeAttribute('aria-describedby');
  }
  function total() {
    var sum = 0;
    fields.forEach(function (el) { if (el.type === 'file' && !el.disabled && el.files[0]) sum += el.files[0].size; });
    var over = sum > +form.dataset.maxTotal;
    $('doc_other-err').textContent = over ? 'Your documents add up to ' + mb(sum) + '. Please keep the total under ' + mb(+form.dataset.maxTotal) + '.' : '';
    return over;
  }

  /* ---- fields that depend on the program level and the category */
  function need(el, on) {
    if (!el) return;
    el.required = on;
    var label = form.querySelector('label[for="' + el.id + '"]'), star = label.querySelector('.form-required');
    if (!star && on) { star = document.createElement('span'); star.className = 'form-required'; star.textContent = ' *'; label.appendChild(star); }
    if (star) star.hidden = !on;
    if (!on && !el.value && el.getAttribute('aria-invalid')) show(el, '');
  }
  function adapt() {
    var l = level(), program = val('program_id');
    ['previous_qualification', 'previous_board', 'passing_year', 'previous_percentage'].forEach(function (k) { need($(k), l !== 'Certificate'); });
    form.querySelectorAll('.apf-file').forEach(function (row) {
      var el = row.querySelector('input'), when = row.dataset.doc, on = when === 'always' || (when === 'pg' ? l === 'PG' : !/^(|General)$/.test(val('category')));
      row.hidden = !on;
      el.disabled = !on;
      if (when === 'pg') need(el, on);
      else if (el.dataset.optionalFor) need(el, el.dataset.optionalFor.split(',').indexOf(l) < 0);
    });
    var course = $('course_id');
    if (course) {
      course.querySelectorAll('optgroup').forEach(function (g) { g.hidden = g.disabled = !!program && g.dataset.program !== program; });
      var group = course.selectedOptions[0] && course.selectedOptions[0].closest('optgroup');
      if (group && group.disabled) course.value = '';
    }
    if (val('state') === 'Outside India') $('country').closest('details').open = true;
  }

  /* ---- step list: current section, finished sections */
  var links = nav ? [].slice.call(nav.querySelectorAll('a')) : [];
  function progress() {
    steps.forEach(function (step, i) {
      var done = fields.every(function (el) { return !step.contains(el) || !check(el); });
      if (links[i]) {
        links[i].classList.toggle('is-done', done);
        links[i].querySelector('.sr-only').textContent = done ? ' (complete)' : '';
      }
    });
  }
  var ticking = false;
  function where() {
    ticking = false;
    if (!nav) return;
    var now = 0, line = window.innerHeight * 0.4;
    steps.forEach(function (step, i) { if (step.getBoundingClientRect().top <= line) now = i; });
    links.forEach(function (a, i) { if (i === now) a.setAttribute('aria-current', 'step'); else a.removeAttribute('aria-current'); });
    nav.querySelector('[data-apf-now]').textContent = 'Step ' + (now + 1) + ' of ' + steps.length + ': ' + links[now].dataset.name;
    nav.querySelector('[data-apf-bar]').style.transform = 'scaleX(' + (now + 1) / steps.length + ')';
  }
  window.addEventListener('scroll', function () { if (!ticking) { ticking = true; requestAnimationFrame(where); } }, { passive: true });

  form.addEventListener('input', function (e) {
    dirty = true;
    if (e.target.getAttribute('aria-invalid')) show(e.target, check(e.target));
  });
  form.addEventListener('change', function (e) {
    var el = e.target;
    if (!el.id) return;
    dirty = true;
    adapt();
    if (el.type === 'file') total();
    if (el.type !== 'date') show(el, check(el));
    fields.forEach(function (f) { if (f !== el && f.getAttribute('aria-invalid')) show(f, check(f)); });
    progress();
  });
  form.addEventListener('focusout', function (e) {
    var el = e.target;
    if (el.id && /^(INPUT|SELECT)$/.test(el.tagName) && el.type !== 'file' && el.type !== 'checkbox' && el.value.trim()) show(el, check(el));
  });
  form.addEventListener('submit', function (e) {
    if (sending) { e.preventDefault(); return; }
    adapt();
    var bad = fields.filter(function (el) { var m = check(el); show(el, m); return m; });
    if (total()) bad.push($('doc_photo'));
    summary.hidden = !bad.length;
    if (bad.length) {
      e.preventDefault();
      summary.textContent = bad.length === 1 ? 'One field needs your attention. It is marked in red.' : bad.length + ' fields need your attention. They are marked in red.';
      bad.forEach(function (el) { var d = el.closest('details'); if (d) d.open = true; });
      bad[0].focus({ preventScroll: true });
      (bad[0].closest('.apf-f, .apf-file') || bad[0]).scrollIntoView({ block: 'center' });
      progress();
      return;
    }
    sending = true;
    button.setAttribute('aria-disabled', 'true');
    button.firstChild.textContent = 'Sending your application…';
    // the visitor may have stopped the upload: give the button back (a second copy of the same form is recognised on the server)
    setTimeout(function () { sending = false; button.removeAttribute('aria-disabled'); button.firstChild.textContent = 'Submit Application'; }, 90000);
  });
  window.addEventListener('beforeunload', function (e) { if (dirty && !sending) { e.preventDefault(); e.returnValue = ''; } });
  window.addEventListener('pageshow', function (e) {
    if (e.persisted && sending) { sending = false; button.removeAttribute('aria-disabled'); button.firstChild.textContent = 'Submit Application'; }
  });
  adapt();
  progress();
  where();
})();
JS;
    return '<script' . (function_exists('site_nonce_attr') ? site_nonce_attr() : '') . ">\n" . $js . "\n</script>";
}

/** Printable acknowledgement of a submitted application (apply.php?ack=…&t=…). */
function sf_ack_view(array $a, bool $isNew): string
{
    $c = sf_contact();
    $name = admission_full_name($a);
    $docTypes = admission_doc_types();
    $rows = [
        'Application No.' => $a['application_no'], 'Applicant' => $name, 'Program' => $a['program_name'] . ' (' . $a['program_short'] . ')',
        'Specialisation' => $a['course_name'] ?: '—', 'Academic Session' => $a['session_name'] ?: sf_session_name(), 'Category / Quota' => $a['category'] . ' · ' . (pf_application_options()['quotas'][$a['quota'] ?? 'general'] ?? 'General Merit'),
        'Mobile' => pf_mask_phone($a['phone']), 'Email' => pf_mask_email($a['email']), 'Submitted On' => format_datetime($a['created_at']),
        'Current Status' => admission_stage_label($a['stage']),
    ];
    $dl = '';
    foreach ($rows as $k => $v) {
        $dl .= '<div class="flex flex-col gap-0.5 border-b border-slate-100 py-3 sm:flex-row sm:gap-4"><dt class="w-44 shrink-0 text-sm text-slate-500">' . e($k) . '</dt><dd class="text-sm font-semibold text-slate-900' . ($k === 'Application No.' ? ' font-mono tracking-wide text-brand-900' : '') . '">' . e((string) $v) . '</dd></div>';
    }
    $docs = '';
    foreach ($a['documents'] as $d) {
        $badge = ['verified' => 'badge-green', 'rejected' => 'badge-red'][$d['status']] ?? 'badge-amber';
        $docs .= '<li class="flex items-center justify-between gap-3 py-2.5"><span class="flex min-w-0 items-center gap-2.5 text-sm text-slate-700">' . icon('file-check', 'h-4 w-4 shrink-0 text-accent-600') . '<span class="truncate">' . e($docTypes[$d['doc_type']] ?? label_from_key($d['doc_type'])) . '</span></span><span class="badge ' . $badge . '">' . e(ucfirst($d['status'])) . '</span></li>';
    }
    $steps = [
        ['Application fee ' . sa_application_fee(), 'If you have not paid it yet, call the admission office on ' . $c['phone'] . '.'],
        ['Document verification', 'Our admission team verifies your documents within 3 working days.'],
        ['Entrance test / interview', 'You will receive the schedule by email and SMS.'],
        ['Offer letter', 'Selected applicants receive an offer letter with the admission fee details.'],
        ['Admission fee and enrolment', 'Pay the admission fee to confirm your seat and receive your student ID.'],
    ];
    $next = '';
    foreach ($steps as $i => [$t, $d]) {
        $next .= '<li class="flex gap-3"><span class="apf-num" aria-hidden="true">' . ($i + 1) . '</span><span><span class="block text-[15px] font-semibold text-brand-900">' . e($t) . '</span><span class="block text-sm text-slate-600">' . e($d) . '</span></span></li>';
    }
    $html = '<div class="mx-auto max-w-4xl">';
    if ($isNew) {
        $html .= '<div class="no-print mb-6 flex items-start gap-3 rounded-[14px] bg-emerald-50 px-5 py-4 text-[15px] text-emerald-800 ring-1 ring-emerald-600/15" role="status">' . icon('circle-check', 'mt-0.5 h-5 w-5 shrink-0') . '<p><strong class="font-semibold">Application submitted successfully.</strong> Save or print this acknowledgement for your records.' . ($a['email'] ? ' A confirmation has also been emailed to you.' : '') . '</p></div>';
    }
    $html .= '<article class="overflow-hidden rounded-[14px] border border-slate-200 bg-white print:rounded-none print:border-0">'
        . '<header class="flex flex-col gap-4 bg-brand-900 px-6 py-6 text-white sm:flex-row sm:items-center sm:justify-between sm:px-8 print:bg-white print:text-brand-900">'
        . '<div class="flex items-center gap-4"><img src="' . e(logo_emblem_url()) . '" alt="" class="h-16 w-auto shrink-0" width="64" height="64">'
        . '<div><p class="font-display text-base font-bold leading-tight">' . e(institute_name()) . '</p><p class="mt-1 text-[13px] opacity-85">' . e($c['address']) . '</p></div></div>'
        . '<h1 class="shrink-0 font-display text-lg font-bold text-white sm:text-right print:text-brand-900">Application acknowledgement</h1></header>'
        . '<div class="grid gap-8 px-6 py-7 sm:px-8 md:grid-cols-[1fr_auto]">'
        . '<dl>' . $dl . '</dl>'
        . ($a['photo'] ? '<div class="order-first md:order-none"><img src="' . e(upload_url($a['photo'])) . '" alt="Applicant photograph" class="h-40 w-32 rounded-[10px] object-cover ring-1 ring-slate-200"></div>' : '')
        . '</div>'
        . '<div class="grid gap-8 border-t border-slate-100 px-6 py-7 sm:px-8 md:grid-cols-2">'
        . '<section><h2 class="font-display text-base font-bold text-brand-900">Documents received</h2>' . ($docs ? '<ul class="mt-2 divide-y divide-slate-100">' . $docs . '</ul>' : '<p class="mt-2 text-sm text-slate-500">No documents were uploaded with this application.</p>') . '</section>'
        . '<section><h2 class="font-display text-base font-bold text-brand-900">What happens next</h2><ol class="mt-3 space-y-3">' . $next . '</ol></section></div>'
        . '<footer class="flex flex-col gap-2 border-t border-slate-100 bg-slate-50 px-6 py-5 text-[13px] text-slate-600 sm:flex-row sm:items-center sm:justify-between sm:px-8">'
        . '<p>Quote your application number in all communication. Helpline <a class="font-semibold text-brand-900" href="' . e(sf_tel($c['phone'])) . '">' . e($c['phone']) . '</a> · <a class="font-semibold text-brand-900" href="mailto:' . e($c['admission_email']) . '">' . e($c['admission_email']) . '</a></p>'
        . '<p class="shrink-0 text-slate-500">Generated ' . e(format_datetime(date('Y-m-d H:i:s'))) . '</p></footer></article>';
    $html .= '<div class="no-print mt-6 flex flex-wrap items-center justify-center gap-3">'
        . '<button type="button" class="btn btn-accent" onclick="window.print()">' . icon('printer', 'h-4 w-4') . 'Print / Save as PDF</button>'
        . button_link('Back to Admissions', '/admissions', 'outline', ['icon' => ''])
        . '<a href="' . e(site_url('programs')) . '" class="link-arrow px-3">Explore Programs' . icon('arrow-right', 'h-4 w-4') . '</a></div>'
        . '<div class="no-print mx-auto mt-6 max-w-xl"><label class="form-label" for="ack-link">Link to open this page again later</label>'
        . '<input id="ack-link" type="text" class="form-input" readonly onclick="this.select()" value="' . e(absolute_url('apply') . '?ack=' . rawurlencode($a['application_no']) . '&t=' . pf_ack_token($a)) . '">'
        . '<p class="mt-2 text-sm text-slate-500">Copy and save it. Anyone with this link can see this acknowledgement, so keep it private.</p></div></div>';
    return $html;
}
