<?php
/**
 * Event detail (/events/{slug}) — hero (the event's own photo when it is large enough), one details card (date, time, venue
 * with map link, organiser + contact, deadline, seats from live registrations, category, calendar), description, registration:
 * EnquiryForm island → POST /api/public/event-registration (event_id, name, email, phone, organization) shown only
 * while registration is really open (registration_enabled, deadline not passed, seats left, event not over/cancelled);
 * otherwise a clear status card (fully booked / closed / external link / cancelled / ended). Add to calendar: .ics
 * download (?ics=1, RFC 5545) + Google Calendar link. Share links, related upcoming events, photos of past events
 * from a linked gallery, BreadcrumbList + Event JSON-LD (status, attendance mode, location, organiser, capacity,
 * offers price 0 when online registration is enabled — website registration takes no payment).
 * Drafts / hidden / unknown events → 404.php.
 */
require_once __DIR__ . '/app/init.php';
require_once __DIR__ . '/includes/partials/notices_events.php';

$slug = strtolower(ne_get('slug'));
$now = ne_now();
$event = null;
if (preg_match('/^[a-z0-9-]{1,190}$/', $slug)) {
    [$w, $a] = ne_event_where(null, $now);
    $event = ne_try(fn () => db_row('SELECT ' . ne_event_columns() . " FROM events e WHERE e.slug = ? AND $w LIMIT 1", array_merge([$slug], $a)));
}
if (!$event) {
    ne_not_found('event');
}

require __DIR__ . '/includes/config.php';

/* ------------------------------------------------------------------ .ics download */
if (ne_get('ics') === '1') {
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-z0-9-]/', '', (string) $event['slug']) . '.ics"');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: no-cache');
    echo ne_event_ics($event);
    exit;
}

/* ------------------------------------------------------------------ data */
$st = ne_event_state($event);
$when = ne_event_when($event);
$cat = ne_event_category((string) $event['category']);
$venue = trim((string) $event['venue']);
$online = ne_event_online($venue);
$map = ne_event_map($venue);
$imagePath = (string) (($event['image'] ?? '') ?: 'assets/images/site/news-campus.jpg');
$body = ne_rich($event['description'] ?? '');
$excerpt = ne_excerpt(($event['excerpt'] ?? '') ?: ($event['description'] ?? ''), 220);
$url = absolute_url('events/' . $event['slug']);
$icsUrl = ne_event_url($event) . '?ics=1';
$gallery = $st['phase'] === 'past' ? ne_event_gallery($event) : null;
$related = ne_upcoming_events(3, [(int) $event['id']], (string) $event['category']);
if (count($related) < 3) {
    $related = array_merge($related, ne_upcoming_events(3 - count($related), array_merge([(int) $event['id']], array_map(fn ($r) => (int) $r['id'], $related))));
}
// same-category events first in the query, but shown in date order ("coming up next")
usort($related, fn ($a, $b) => strcmp((string) $a['start_datetime'], (string) $b['start_datetime']) ?: ((int) $a['id'] <=> (int) $b['id']));
$organizer = trim((string) $event['organizer']);
$contactEmail = filter_var((string) ($event['contact_email'] ?? ''), FILTER_VALIDATE_EMAIL) ? (string) $event['contact_email'] : '';
$officeEmail = (string) setting('email', 'info@gimt.ac.in');
$active = in_array($st['phase'], ['upcoming', 'ongoing'], true);

/* ------------------------------------------------------------------ SEO */
$org = ne_org_ld();
$address = ['@type' => 'PostalAddress', 'streetAddress' => (string) setting('address', ''), 'addressLocality' => (string) setting('city', 'Noida'),
    'addressRegion' => (string) setting('state', 'Uttar Pradesh'), 'postalCode' => (string) setting('pincode', '201301'), 'addressCountry' => 'IN'];
$offCampus = $map && !str_starts_with($map['label'], 'Directions');
$eventLd = array_filter([
    '@context' => 'https://schema.org', '@type' => 'Event',
    'name' => (string) $event['title'],
    'description' => $excerpt ?: null,
    'startDate' => ne_iso($event['start_datetime']),
    'endDate' => ne_iso($event['end_datetime'] ?: null),
    'eventStatus' => $st['phase'] === 'cancelled' ? 'https://schema.org/EventCancelled' : 'https://schema.org/EventScheduled',
    'eventAttendanceMode' => $online ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
    'location' => $online ? ['@type' => 'VirtualLocation', 'url' => $url]
        : ['@type' => 'Place', 'name' => $venue !== '' ? $venue : institute_name(), 'address' => $offCampus ? ['@type' => 'PostalAddress', 'streetAddress' => $venue, 'addressCountry' => 'IN'] : $address],
    'image' => [ne_abs_image($imagePath)],
    'organizer' => $organizer !== '' && stripos($organizer, institute_name()) === false
        ? ['@type' => 'Organization', 'name' => $organizer . ', ' . setting('institute_short_name', 'GIMT'), 'url' => absolute_url('')] + ($contactEmail ? ['email' => $contactEmail] : [])
        : $org,
    'maximumAttendeeCapacity' => $st['cap'],
    'remainingAttendeeCapacity' => $st['cap'] && $active ? $st['left'] : null,
    // free website registration: price "0" must survive the filter (a plain array_filter() drops the string "0")
    'offers' => !empty($event['registration_enabled']) && $st['phase'] !== 'cancelled' ? array_filter(['@type' => 'Offer', 'price' => '0', 'priceCurrency' => 'INR',
        'availability' => $st['reg'] === 'open' ? 'https://schema.org/InStock' : ($st['reg'] === 'full' ? 'https://schema.org/SoldOut' : 'https://schema.org/Discontinued'),
        'url' => $url . '#register', 'validFrom' => ne_iso((string) $event['created_at']), 'validThrough' => $st['deadline'] ? date('c', $st['deadline']) : null], fn ($v) => $v !== null && $v !== '') : null,
    'url' => $url,
    'inLanguage' => 'en-IN',
], fn ($v) => $v !== null && $v !== '');
site_header([
    'title' => site_fit_title([$event['title'] . ' · ' . $when['date'], (string) $event['title']]),
    'description' => site_meta_description($excerpt !== '' ? $when['date'] . ($venue !== '' ? ', ' . $venue : '') . ' — ' . $excerpt : $cat['label'] . ' event at ' . institute_name() . ' on ' . $when['date'] . ($venue !== '' ? ', ' . $venue : '') . '.'),
    'active' => 'events',
    'seo' => ['event', (int) $event['id']],
    'canonical' => $url,
    'image' => $imagePath,
    'preload' => !empty($event['image']) && ne_image_is_large($imagePath) ? [site_image($imagePath)] : [],
    'schema' => [ne_breadcrumb_ld(array_values(array_filter([['Home', ''], ['Events', 'events'], $st['phase'] === 'past' ? ['Past Events', 'events?tab=past'] : null, [(string) $event['title'], null]]))), $eventLd],
]);

/* ------------------------------------------------------------------ hero */
$hasPhoto = trim((string) ($event['image'] ?? '')) !== '' && ne_image_is_large($imagePath); // the event's own photo, big enough for the frame
$facts = [['icon' => 'calendar-days', 'label' => $when['date']], ['icon' => 'clock', 'label' => $when['time']]];
if ($venue !== '') {
    $facts[] = ['icon' => $online ? 'video' : 'map-pin', 'label' => str_limit($venue, 48)];
}
$actions = '';
if ($st['reg'] === 'open') {
    $actions .= button_link('Register Now', '#register', 'apply');
} elseif ($st['reg'] === 'external') {
    $actions .= button_link('Register Now', $st['external'], 'apply', ['target' => '_blank', 'icon' => 'external-link']);
} elseif ($gallery) {
    $actions .= button_link('View Photos', '#photos', 'explore', ['icon' => '']);
}
$crumbs = $st['phase'] === 'past' ? ['Events' => '/events', 'Past Events' => '/events?tab=past', str_limit((string) $event['title'], 40)] : ['Events' => '/events', str_limit((string) $event['title'], 40)];
page_hero((string) $event['title'], '', $crumbs, $hasPhoto ? $imagePath : '', $excerpt, $facts, [
    'eyebrow' => $cat['label'] . ($st['phase'] === 'ongoing' ? ' · Happening now' : ($st['phase'] === 'past' ? ' · Past event' : '')),
    'status' => $st['phase'] === 'cancelled' ? 'Cancelled' : '',
    'highlight' => false, 'image_alt' => (string) $event['title'], 'actions' => $actions,
]);

/* one note for events that do not follow the normal course */
$note = null;
if ($st['phase'] === 'cancelled') {
    $note = ['This event has been cancelled.', 'Registered participants are informed by the organiser' . ($contactEmail ? '. For questions write to ' . $contactEmail : '') . '.'];
} elseif ($st['phase'] === 'ongoing') {
    $note = ['This event is happening now.', $venue !== '' && !$online ? 'Join us at ' . $venue . '.' : ''];
}
$multi = $when['days'] > 1;
$officeHelp = '<a href="mailto:' . e($contactEmail ?: $officeEmail) . '?subject=' . rawurlencode('Event: ' . $event['title']) . '">' . e($contactEmail ?: $officeEmail) . '</a>';
?>

<?= section_open(['bg' => 'white', 'padding' => 'tight']) ?>
  <div class="nws-event">
    <!-- phones: details, registration, then the description; desktop: description on the left, details and form on the right -->
    <aside class="nws-event-side" aria-label="Event information and registration">
      <section class="card p-5 sm:p-6" aria-labelledby="ev-facts">
        <h2 id="ev-facts" class="font-display text-xl font-bold text-brand-900">Event details</h2>
        <dl class="facts nws-facts mt-4">
          <?php if ($multi): ?>
            <div><dt>Starts</dt><dd><time datetime="<?= e(ne_iso($event['start_datetime']) ?? '') ?>"><?= e(date('D, d M Y', $st['start'])) ?>, <span class="whitespace-nowrap"><?= e(date('g:i A', $st['start'])) ?></span></time></dd></div>
            <div><dt>Ends</dt><dd><time datetime="<?= e(ne_iso($event['end_datetime']) ?? '') ?>"><?= e(date('D, d M Y', $st['end'])) ?>, <span class="whitespace-nowrap"><?= e(date('g:i A', $st['end'])) ?></span></time></dd></div>
          <?php else: ?>
            <div><dt>Date</dt><dd><time datetime="<?= e(ne_iso($event['start_datetime']) ?? '') ?>"><?= e($when['date']) ?></time></dd></div>
            <div><dt>Time</dt><dd><?= e($when['time']) ?></dd></div>
          <?php endif; ?>
          <?php if ($venue !== ''): ?>
            <div><dt><?= $online ? 'Where' : 'Venue' ?></dt><dd><?= e($venue) ?>
              <?php if ($online): ?><span class="nws-sub">Joining details are shared with registered participants.</span>
              <?php elseif ($map): ?><a href="<?= e($map['url']) ?>" target="_blank" rel="noopener" class="nws-sub"><?= $offCampus ? 'View on the map' : 'Get directions' ?><span class="sr-only"> (opens Google Maps)</span></a><?php endif; ?></dd></div>
          <?php endif; ?>
          <?php if ($organizer !== '' || $contactEmail): ?>
            <div><dt>Organiser</dt><dd><?= e($organizer !== '' ? $organizer : institute_name()) ?><?php if ($contactEmail): ?><a href="mailto:<?= e($contactEmail) ?>" class="nws-sub [overflow-wrap:anywhere]"><?= e($contactEmail) ?></a><?php endif; ?></dd></div>
          <?php endif; ?>
          <?php if ($st['deadline'] && $active && in_array($st['reg'], ['open', 'external', 'closed', 'full'], true)): ?>
            <div><dt>Register by</dt><dd><?= e(date('d M Y, g:i A', $st['deadline'])) ?></dd></div>
          <?php endif; ?>
          <?php if ($st['cap'] && $active && !empty($event['registration_enabled'])): ?>
            <div><dt>Seats</dt><dd><?= $st['left'] > 0 ? number_format($st['left']) . ' of ' . number_format($st['cap']) . ' left' : 'All ' . number_format($st['cap']) . ' taken' ?></dd></div>
          <?php endif; ?>
          <div><dt>Category</dt><dd><a href="<?= e(ne_query_url('events', ['category' => $event['category']])) ?>#listing"><?= e($cat['label']) ?></a></dd></div>
          <?php if ($active): ?>
            <div><dt>Add to calendar</dt><dd class="nws-cal"><a href="<?= e(ne_gcal_url($event)) ?>" target="_blank" rel="noopener">Google<span class="sr-only"> Calendar (opens in a new tab)</span></a><a href="<?= e($icsUrl) ?>" download>Apple / Outlook<span class="sr-only"> (.ics file)</span></a></dd></div>
          <?php endif; ?>
        </dl>
      </section>

      <section id="register" class="scroll-mt-28" aria-labelledby="ev-register">
        <?php if ($st['reg'] === 'open'):
            $sub = [];
            if ($st['cap']) {
                $sub[] = $st['left'] . ' seat' . ($st['left'] === 1 ? '' : 's') . ' left';
            }
            if ($st['deadline']) {
                $sub[] = 'closes ' . date('d M, g:i A', $st['deadline']);
            }
            ?>
          <h2 id="ev-register" class="sr-only">Register for <?= e((string) $event['title']) ?></h2>
          <div>
            <?= enquiry_form([
                'endpoint' => base_url('api/public/event-registration'), 'theme' => 'light',
                'title' => 'Register for this event',
                'subtitle' => $sub ? ucfirst(implode(', ', $sub)) . '.' : 'Fill in your details to reserve your place.',
                'submitLabel' => 'Register Now', 'successTitle' => 'You’re registered!',
                'successMessage' => 'You are registered for ' . $event['title'] . '. See you on ' . $when['date'] . '!',
                'hidden' => ['event_id' => (string) (int) $event['id']],
                'fields' => [
                    ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'minLength' => 2, 'maxLength' => 150, 'autocomplete' => 'name', 'placeholder' => 'Your full name'],
                    ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'required' => true, 'maxLength' => 190, 'autocomplete' => 'email', 'placeholder' => 'you@example.com', 'help' => 'One registration per email address.'],
                    ['name' => 'phone', 'label' => 'Mobile Number', 'type' => 'tel', 'maxLength' => 20, 'autocomplete' => 'tel', 'placeholder' => '10-digit mobile', 'pattern' => '^\+?[0-9][0-9 \-]{8,18}[0-9]$', 'patternMessage' => 'Enter a valid 10-digit mobile number.'],
                    ['name' => 'organization', 'label' => 'College / Organisation', 'maxLength' => 190, 'autocomplete' => 'organization', 'placeholder' => 'Optional'],
                ],
            ]) ?>
            <p class="mt-3 text-[13px] leading-relaxed text-slate-600">Your details are used for this event registration, as described in our <a href="<?= e(site_url('privacy-policy')) ?>" class="font-semibold text-brand-900 underline underline-offset-2">Privacy Policy</a>.</p>
          </div>
        <?php else:
            $card = [
                'full' => ['This event is fully booked', 'All ' . number_format((int) $st['cap']) . ' seats have been taken. To ask about a waiting list, write to the organiser:'],
                'closed' => ['Registration is closed', ($st['deadline'] ? 'Registration closed on ' . date('d M Y, g:i A', $st['deadline']) . '.' : 'Registration for this event is no longer open.') . ' For questions, write to the organiser:'],
                'external' => ['Register on the organiser’s page', 'Registration for this event is handled by the organiser.'],
                'none' => ['No online registration', 'To take part, write to the organiser:'],
                'ended' => ['This event has ended', 'Look at the upcoming events to join the next one.'],
                'cancelled' => ['Questions about this event?', 'Write to the organiser:'],
            ][$st['reg']];
            ?>
          <div class="nws-panel">
            <h2 id="ev-register" class="nws-panel-title"><?= e($card[0]) ?></h2>
            <p class="nws-panel-text"><?= e($card[1]) ?><?= in_array($st['reg'], ['full', 'closed', 'none', 'cancelled'], true) ? ' ' . $officeHelp : '' ?></p>
            <div class="nws-actions">
              <?php if ($st['reg'] === 'external'): ?>
                <?= button_link('Open the Organiser’s Page', $st['external'], 'explore', ['target' => '_blank', 'icon' => 'external-link']) ?>
              <?php endif; ?>
              <a href="<?= e(site_url('events')) ?>#listing" class="btn btn-brochure">Upcoming Events</a>
            </div>
          </div>
        <?php endif; ?>
      </section>
    </aside>

    <div class="nws-event-main">
      <?php if ($note): ?><p class="nws-note" role="note"><strong><?= e($note[0]) ?></strong><?= $note[1] !== '' ? ' ' . e($note[1]) : '' ?></p><?php endif; ?>
      <section aria-labelledby="ev-about">
        <h2 id="ev-about" class="section-title">About this event</h2>
        <?php if ($body !== ''): ?>
          <div class="prose-site nws-body mt-4"><?= $body ?></div>
        <?php else: ?>
          <p class="mt-4 text-slate-600"><?= e($excerpt !== '' ? $excerpt : 'Details of this event will be shared by the organiser.') ?></p>
        <?php endif; ?>
      </section>

      <?php if ($gallery): ?>
        <section id="photos" class="mt-10 scroll-mt-28" aria-labelledby="ev-photos">
          <div class="mb-5 flex flex-wrap items-baseline justify-between gap-3">
            <h2 id="ev-photos" class="font-display text-2xl font-extrabold text-brand-900">Photos</h2>
            <?php if (ne_route_exists('gallery')): ?><a href="<?= e(site_url('gallery/' . $gallery['slug'])) ?>" class="link-arrow text-[15px]">Open the album<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?>
          </div>
          <div class="nws-photos"><?= gallery_grid($gallery['items'], ['columns' => 3, 'ariaLabel' => 'Photos from ' . $event['title']]) ?></div>
        </section>
      <?php endif; ?>

      <div class="nws-foot"><?= ne_share($url, (string) $event['title'] . ' — ' . $when['date'], 'Share this event') ?></div>
    </div>
  </div>
<?= section_close() ?>

<?php if ($related): ?>
<?= section_open(['bg' => 'light', 'padding' => 'tight', 'label' => 'More upcoming events', 'class' => 'nws-before-cta']) ?>
  <?= section_heading($st['phase'] === 'past' ? 'Upcoming events' : 'More upcoming events', '', '', 'left',
      '<a href="' . e(site_url('events')) . '#listing" class="link-arrow text-[15px]">All events' . icon('arrow-right', 'h-4 w-4') . '</a>') ?>
  <div class="nws-cards<?= count($related) < 3 ? ' is-even' : '' ?>">
    <?php foreach ($related as $r): ?><?= ne_event_card($r) ?><?php endforeach; ?>
  </div>
<?= section_close() ?>
<?php endif; ?>

<?= ne_script() ?>
<?php
site_footer([
    'cta_title' => 'Planning to join GIMT?',
    'cta_text' => 'See the programs and fees, then fill the online application form.',
    'cta_primary' => ['label' => 'Apply for Admission', 'url' => '/apply'],
    'cta_secondary' => ['label' => 'Explore Programs', 'url' => '/programs', 'icon' => 'graduation-cap'],
]);
