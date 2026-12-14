<?php
/**
 * FAQs (/faq) — every active FAQ (faqs table, CMS → FAQs) grouped by category: a search box, the list of topics and one
 * column of closed questions. Works without JavaScript (GET ?q= / ?category= filter server-side, native <details>); with JavaScript the
 * search filters as you type and #faq-{id} deep links (used by /search) open their answer. FAQPage JSON-LD on the
 * unfiltered page; filtered views are noindex,follow with the canonical /faq. "Still have questions?" enquiry form
 * (EnquiryForm island → /api/public/enquiry, source "faq").
 * While the admin FAQ table has no published entries the page renders generated questions built only from verified data
 * (sa_generated_faq_sections()), regrouped here by what a visitor asks first.
 */
require __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/errors.php';
require_once __DIR__ . '/includes/partials/content.php';

$all = cp_faq_rows(null, 300);
$cats = cms_faq_categories();
$q = cp_query('q', 100);
$cat = cp_query('category', 40);
$cat = isset($cats[$cat]) ? $cat : '';
$words = cp_search_words($q);
$filtered = $q !== '' || $cat !== '';
$c = cp_contact();

$generated = $all ? [] : sa_generated_faq_sections();

/** Answer as HTML: paragraphs (CMS), numbered steps as a list, addresses of our own pages as links. */
$answer = function (string $a) use ($all, $words): string {
    if ($all) {
        $html = '';
        foreach (preg_split('/\n{2,}/', $a) as $para) {
            $html .= trim($para) === '' ? '' : '<p>' . nl2br(cp_highlight(trim($para), $words)) . '</p>';
        }
        return $html;
    }
    if (preg_match('/^1\. /', $a) && preg_match('/^(.*\.) (Apply at \S+)$/su', $a, $m)) {
        $steps = preg_split('/\s+(?=\d\. )/u', $m[1]);
        return '<ol>' . implode('', array_map(fn ($t) => '<li>' . preg_replace('/^([^—]{3,60}) — /u', '<strong>$1:</strong> ', sa_linkify(e(preg_replace('/^\d\. /', '', $t)))) . '</li>', $steps)) . '</ol><p>' . sa_linkify(e($m[2])) . '</p>';
    }
    return '<p>' . sa_linkify(e($a)) . '</p>';
};
// topics: key => [label, items]; an item is [id, q (HTML), a (HTML), hay (search text)]
$topics = [];
if ($all) {
    foreach ($all as $f) {
        $topics[$f['category_key']]['label'] = $f['category'];
        $topics[$f['category_key']]['items'][] = ['id' => 'faq-' . (int) $f['id'], 'q' => cp_highlight($f['q'], $words), 'a' => $answer($f['a']), 'hay' => $f['q'] . ' ' . $f['a'] . ' ' . $f['category']];
    }
} else {
    $topics = ['admissions' => ['label' => 'Admissions'], 'programs' => ['label' => 'Programs and placement'], 'fees' => ['label' => 'Fees and eligibility by program'], 'about' => ['label' => 'About GIMT']];
    $n = 0;
    foreach ($generated as $key => $g) {
        foreach ($g['items'] as $f) {
            $html = cp_highlight($f['q'], $words);
            $to = ['certificates' => 'programs', 'placement' => 'programs'][$key] ?? $key;
            // "What are the duration, eligibility and fee of BBA?": the topic title says it once, the row shows the program
            if (preg_match('/^(What are the duration, eligibility and fee of )(.+)(\?)$/u', $f['q'], $m)) {
                $to = 'fees';
                $full = strstr($f['a'], ':', true) ?: '';
                $full = trim(str_replace('(' . $m[2] . ')', '', $full));
                $plain = fn (string $v) => preg_replace('/[^a-z]+/', '', strtolower(str_ireplace(['Honours', ' in '], ['Hons', ' '], $v)));
                $full = $plain($full) === $plain($m[2]) ? '' : $full; // "B.Com (Hons)" / "B.Com (Honours)"
                $html = '<span><span class="sr-only">' . e($m[1]) . '</span>' . cp_highlight($m[2], $words) . '<span class="sr-only">' . $m[3] . '</span>'
                    . ($full !== '' && mb_strlen($full) < 70 ? '<span class="cn-acc-sub">' . e($full) . '</span>' : '') . '</span>';
            }
            $topics[$to]['label'] ??= $g['label'];
            $topics[$to]['items'][] = ['id' => 'q-' . $key . '-' . ++$n, 'q' => $html, 'a' => $answer($f['a']), 'hay' => $f['q'] . ' ' . $f['a'] . ' ' . $topics[$to]['label']];
        }
    }
    $topics = array_filter($topics, fn ($t) => !empty($t['items']));
    if (isset($topics['about'])) { // the note about other listings with the same name comes last
        usort($topics['about']['items'], fn ($a, $b) => str_contains($a['q'], 'listings') <=> str_contains($b['q'], 'listings'));
    }
}
$total = array_sum(array_map(fn ($t) => count($t['items']), $topics));
// server-side filter (?q= and, for CMS questions, ?category=); the script below does the same while typing
$groups = [];
foreach ($topics as $key => $t) {
    $hits = $cat !== '' && $key !== $cat ? [] : array_values(array_filter($t['items'], function ($f) use ($words) {
        $hay = mb_strtolower($f['hay']);
        return !array_filter($words, fn ($w) => !str_contains($hay, $w));
    }));
    if ($hits) {
        $groups[$key] = ['label' => $t['label'], 'items' => $hits];
    }
}
$found = array_sum(array_map(fn ($g) => count($g['items']), $groups));
$url = function (array $params): string {
    $params = array_filter($params, fn ($v) => $v !== '' && $v !== null);
    return site_url('faq') . ($params ? '?' . http_build_query($params) : '') . '#faq-list';
};
if ($filtered) {
    header('X-Robots-Tag: noindex, follow');
}
$schema = [sa_breadcrumb_ld([['Home', ''], ['FAQs', 'faq']])];
if (!$filtered && $all && !sa_seo_schema_has('FAQPage', 'route', null, '/faq')) {
    $schema[] = cp_faq_schema($all);
} elseif (!$filtered && $generated && !sa_seo_schema_has('FAQPage', 'route', null, '/faq') && ($genLd = seo_ld_faq(array_merge(...array_values(array_column($generated, 'items')))))) {
    $schema[] = $genLd;
}

site_header([
    'title' => $filtered ? 'FAQs' . ($q !== '' ? ': “' . $q . '”' : ' — ' . $cats[$cat]) : 'Frequently Asked Questions',
    'description' => 'Answers to common questions about ' . setting('institute_short_name', 'GIMT') . ' ' . setting('city', 'Noida') . ': programs, eligibility, fees, the ' . sa_application_fee() . ' application fee, rolling admissions, scholarships and placement assistance.',
    'active' => 'faq',
    'seo' => $filtered ? null : ['route', '/faq'],
    'canonical' => absolute_url('faq'),
    'robots' => $filtered ? 'noindex,follow' : null,
    'schema' => $schema,
]);

site_form_page_hero('Frequently asked questions', 'Admissions, programs, eligibility, fees, scholarships and placement assistance.', ['FAQs']);
$allUrl = site_url('faq');
?>

<?= section_open(['id' => 'faq-list', 'class' => 'cn-sec cn-faq']) ?>
  <?php if (!$topics): ?>
    <div class="max-w-2xl">
      <h2 class="section-title">Our FAQs are being updated</h2>
      <p class="section-lead">Ask your question below or call <?= e($c['phone']) ?>.</p>
    </div>
  <?php else: ?>
  <div class="grid gap-x-12 gap-y-6 lg:grid-cols-12">
    <aside class="min-w-0 lg:col-span-4">
      <div class="lg:sticky lg:top-28">
        <form action="<?= e($allUrl) ?>#faq-list" method="get" role="search" class="cn-search" data-faq-form>
          <label for="faq-q" class="form-label">Search the questions</label>
          <div class="cn-search-row">
            <?= icon('search', 'h-5 w-5') ?>
            <input id="faq-q" name="q" type="search" value="<?= e($q) ?>" maxlength="100" placeholder="e.g. fees" class="form-input" autocomplete="off" data-faq-search>
            <button type="submit" class="btn btn-explore">Search</button>
          </div>
          <?php if ($cat !== ''): ?><input type="hidden" name="category" value="<?= e($cat) ?>"><?php endif; ?>
        </form>
        <nav class="cn-topics mt-5 lg:mt-7" aria-label="FAQ topics">
          <p class="cn-topics-title">Topics</p>
          <ul class="scrollbar-none">
            <?php foreach ($topics as $key => $t): ?>
              <li><a href="<?= e(($filtered ? $allUrl : '') . '#cat-' . $key) ?>"<?= $cat === $key ? ' aria-current="true"' : '' ?>><span><?= e($t['label']) ?></span><span class="cn-topics-count"><?= count($t['items']) ?></span></a></li>
            <?php endforeach; ?>
          </ul>
        </nav>
      </div>
    </aside>

    <div class="min-w-0 lg:col-span-8">
      <p class="cn-note <?= $filtered ? 'mb-5' : 'sr-only' ?>" aria-live="polite" data-faq-count>
        <?php if ($filtered): ?>
          <?= $found ?> <?= $found === 1 ? 'answer' : 'answers' ?><?= $q !== '' ? ' for “<strong class="text-brand-900">' . e($q) . '</strong>”' : '' ?><?= $cat !== '' ? ' in ' . e($cats[$cat]) : '' ?>.
          <a href="<?= e($url([])) ?>" class="cn-link">Show all questions</a>
        <?php else: ?>
          <?= $total ?> questions in <?= count($topics) ?> topics
        <?php endif; ?>
      </p>

      <div class="faq space-y-10" data-faq-groups>
        <?php foreach ($groups as $key => $g): ?>
          <section id="cat-<?= e($key) ?>" aria-labelledby="cat-<?= e($key) ?>-title" data-faq-group>
            <h2 id="cat-<?= e($key) ?>-title" class="cn-title mb-4"><?= e($g['label']) ?></h2>
            <div class="cn-acc" data-accordion="multi">
              <?php foreach ($g['items'] as $f): ?>
                <details id="<?= e($f['id']) ?>" class="acc-item" data-faq-item>
                  <summary><span><?= $f['q'] ?></span></summary>
                  <div class="cn-answer"><?= $f['a'] ?></div>
                </details>
              <?php endforeach; ?>
            </div>
          </section>
        <?php endforeach; ?>
      </div>

      <div class="<?= $groups ? 'hidden' : '' ?> cn-panel" data-faq-empty role="status">
        <h2 class="cn-title">No question matches your search</h2>
        <p class="mt-1.5 text-[15px] leading-relaxed text-slate-600">Try a shorter word such as “fees”, or ask us below. We reply within one working day.</p>
        <p class="mt-4 flex flex-wrap gap-x-6 gap-y-2"><a href="<?= e($url([])) ?>" class="link-arrow" data-faq-reset>Show all questions<?= icon('arrow-right', 'h-4 w-4') ?></a><?php if ($q !== '' && cp_route_ok('/search')): ?><a href="<?= e(site_url('search?q=' . rawurlencode($q))) ?>" class="link-arrow">Search the whole website<?= icon('arrow-right', 'h-4 w-4') ?></a><?php endif; ?></p>
      </div>

      <?php $links = array_filter([
          ['Admission process', 'Steps, documents and dates', '/admissions#process'], ['Fees and scholarships', 'Tuition by level, when to pay', '/admissions#fees'],
          ['All programs', 'Degrees, diploma and certificate courses', '/programs'], ['Campus and facilities', 'Classrooms, computer lab, library', '/campus#facilities'],
          ['Policies and disclosures', 'Refund, privacy, anti-ragging', '/policies'], ['Apply online', 'Fill the application form', '/apply'],
      ], fn ($l) => cp_url_ok($l[2])); ?>
      <?php if ($links && !$filtered): ?>
        <h2 class="cn-title mt-12">Helpful links</h2>
        <ul class="linklist cp-linkcols mt-4">
          <?php foreach ($links as [$label, $text, $href]): ?><li><a href="<?= e(cms_link($href)) ?>"><span class="min-w-0 flex-1"><span class="linklist-title"><?= e($label) ?></span><span class="linklist-text"><?= e($text) ?></span></span><?= icon('arrow-right') ?></a></li><?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
<?= section_close() ?>

<?= section_open(['id' => 'ask', 'bg' => 'light', 'class' => 'cn-sec']) ?>
  <div class="grid gap-x-12 gap-y-8 lg:grid-cols-12">
    <div class="lg:col-span-5">
      <h2 class="section-title">Ask our admission team</h2>
      <p class="section-lead">Send your question and a counsellor will call or email you within one working day.</p>
      <dl class="facts cu-rows is-narrow cn-text mt-6">
        <div><dt>Phone</dt><dd><a href="<?= e(cp_tel($c['phone'])) ?>" class="cn-value"><?= e($c['phone']) ?></a></dd></div>
        <?php if ($c['whatsapp_url'] !== ''): ?><div><dt>WhatsApp</dt><dd><a href="<?= e($c['whatsapp_url']) ?>" target="_blank" rel="noopener" class="cn-value">Chat with us<span class="sr-only"> on WhatsApp (opens in a new tab)</span></a></dd></div><?php endif; ?>
        <div><dt>Email</dt><dd><a href="mailto:<?= e($c['admission_email']) ?>" class="cn-value"><?= e($c['admission_email']) ?></a></dd></div>
        <div><dt>Hours</dt><dd><?= e($c['hours']) ?></dd></div>
      </dl>
    </div>
    <div class="lg:col-span-7">
      <?= enquiry_form(['endpoint' => base_url('api/public/enquiry'), 'theme' => 'light', 'captureUtm' => true,
          'title' => 'Ask a question', 'subtitle' => 'Free guidance from our admission team.', 'submitLabel' => 'Send My Question',
          'successMessage' => 'Thank you! Our admission team will get back to you within one working day.',
          'hidden' => ['source' => 'faq', 'form' => 'faq-question'],
          'consent' => 'I agree to be contacted by GIMT about my question by phone, SMS, email or WhatsApp.',
          'fields' => [
              ['name' => 'name', 'label' => 'Full Name', 'required' => true, 'maxLength' => 150, 'col' => 'half', 'autocomplete' => 'name'],
              ['name' => 'phone', 'label' => 'Mobile Number', 'type' => 'tel', 'required' => true, 'prefix' => '+91', 'pattern' => '^[6-9][0-9]{9}$', 'patternMessage' => 'Enter a valid 10-digit mobile number.', 'maxLength' => 10, 'col' => 'half', 'autocomplete' => 'tel-national'],
              ['name' => 'email', 'label' => 'Email Address', 'type' => 'email', 'col' => 'half', 'autocomplete' => 'email'],
              home_state_field(['col' => 'half']),
              ['name' => 'message', 'label' => 'Your Question', 'type' => 'textarea', 'required' => true, 'rows' => 4, 'maxLength' => 2000, 'value' => $q],
          ]]) ?>
    </div>
  </div>
<?= section_close() ?>

<script<?= site_nonce_attr() ?>>
(function () {
  var input = document.querySelector('[data-faq-search]');
  var groups = [].slice.call(document.querySelectorAll('[data-faq-group]'));
  var empty = document.querySelector('[data-faq-empty]');
  var count = document.querySelector('[data-faq-count]');
  // Deep link (#faq-12 from the site search): open the answer and bring it into view.
  function openHash() {
    var id = decodeURIComponent((location.hash || '').slice(1));
    if (!/^(faq-\d+|q-[a-z]+-\d+)$/.test(id)) return;
    var el = document.getElementById(id);
    if (el && el.tagName === 'DETAILS') { el.open = true; el.scrollIntoView({ block: 'start' }); }
  }
  openHash();
  window.addEventListener('hashchange', openHash);
  if (!input || !groups.length) return;
  var original = count ? count.innerHTML : '';
  var filtered = !!count && !count.classList.contains('sr-only');
  var reset = document.querySelector('[data-faq-reset]');
  // every question is already on the page: clear the search instead of reloading
  if (reset && !filtered) reset.addEventListener('click', function (e) {
    e.preventDefault();
    input.value = '';
    input.dispatchEvent(new Event('input'));
    input.focus();
  });
  input.addEventListener('input', function () {
    var words = input.value.toLowerCase().split(/\s+/).filter(function (w) { return w.length > 1; });
    var shown = 0;
    groups.forEach(function (g) {
      var n = 0;
      var topic = ' ' + g.querySelector('h2').textContent.toLowerCase(); // "fees" also finds the program rows of the fees topic
      [].forEach.call(g.querySelectorAll('[data-faq-item]'), function (d) {
        var text = d.textContent.toLowerCase() + topic;
        var ok = words.every(function (w) { return text.indexOf(w) !== -1; });
        d.hidden = !ok;
        if (ok) n++;
      });
      g.hidden = n === 0;
      shown += n;
    });
    if (empty) empty.classList.toggle('hidden', shown > 0);
    if (count) count.classList.toggle('sr-only', !shown || (!words.length && !filtered));
    if (count) count.classList.toggle('mb-5', !!words.length || filtered);
    if (count) count.innerHTML = words.length ? shown + (shown === 1 ? ' answer matches' : ' answers match') + ' your search' : original;
  });
})();
</script>
<?php site_footer(['cta' => false]);
