<?php
/**
 * Public certificate verification.
 *   /verify-certificate                       search form
 *   /verify-certificate/{certificate_number}  result (pretty URL routed by .htaccess / tools/router.php -> ?no=)
 *   /verify-certificate?no=…                  form submit -> redirected to the pretty URL
 *   ?h=…                                      QR signature (first 12 hex of the HMAC) — checked when present
 * Shows only safe details (holder name, type, program, dates, status, security code). Rate limited per IP and logged in
 * certificate_verifications. JSON variant: GET /api/certificates/verify/{number}.
 */
require __DIR__ . '/includes/config.php';
require_once APP_ROOT . '/app/services/certificates.php';

$raw = trim((string) ($_GET['no'] ?? ''));
$sig = isset($_GET['h']) ? substr(preg_replace('/[^a-f0-9]/i', '', (string) $_GET['h']), 0, 12) : null;
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Form submissions (?no=) -> shareable pretty URL
if ($raw !== '' && preg_match('#/verify-certificate(\.php)?/?$#', $path)) {
    $clean = cert_normalise_no($raw);
    if ($clean !== '' && preg_match('/^[A-Z0-9\-]+$/', $clean)) {
        header('Location: ' . base_url('verify-certificate/' . rawurlencode($clean)), true, 302);
        exit;
    }
}

$result = $raw !== '' ? cert_verify($raw, $sig !== null && $sig !== '' ? 'qr' : 'web', $sig) : null;
if (!empty($result['marksheet_url'])) {
    // a marksheet number (GIMT-MS-…) typed here: the marksheet verification page checks it (and asks for its security code)
    header('Location: ' . $result['marksheet_url'], true, 302);
    exit;
}
$state = $result['state'] ?? null;
$cert = $result['certificate'] ?? null;
$number = $result['number'] ?? '';
if ($state === 'rate_limited') {
    http_response_code(429);
}
$institute = institute_name();
$email = setting('exam_email', setting('email', 'info@gimt.ac.in'));
$phone = setting('phone', '+91 9955446477');

site_header([
    'title' => $number !== '' ? 'Verify Certificate ' . $number : 'Verify a Certificate',
    'description' => 'Verify the authenticity of certificates issued by ' . $institute . ' — bonafide, transfer, character, course completion, internship, migration and provisional certificates.',
    'active' => 'verify-certificate',
    'robots' => $raw !== '' ? 'noindex,nofollow' : 'index,follow',
    'canonical' => absolute_url('verify-certificate'),
    'seo' => ['route', '/verify-certificate'], 'announce' => false, 'loader' => false,
]);
// form page: compact text-only header so the form / the result is on the first screen (QR scans on phones)
site_form_page_hero(
    'Certificate verification',
    $raw !== '' ? 'Result for ' . ($number !== '' ? $number : $raw) . '.'
        : 'Check that a certificate was issued by ' . $institute . '. Scan its QR code or enter the certificate number.',
    ['Verify Certificate']
);

/** One detail row of the result card. */
$detail = function (string $label, string $value, string $extra = ''): string {
    return '<div' . ($extra !== '' ? ' class="' . $extra . '"' : '') . '><dt>' . e($label) . '</dt><dd class="break-words">' . $value . '</dd></div>';
};
$fmt = fn (?string $d) => $d ? e(date('d M Y', strtotime($d))) : '—';
?>
<div class="verify-certificate-page">
  <section class="section-tight relative isolate bg-white" aria-label="Verify a certificate">
    <div class="container-site">
      <div class="grid gap-x-12 gap-y-10 lg:grid-cols-12">
        <div class="lg:col-span-7">
          <?php ob_start(); ?>
          <form method="get" action="<?= e(base_url('verify-certificate')) ?>" class="card p-5 sm:p-7" role="search" aria-label="Certificate number">
            <h2 class="cn-title">Verify a certificate</h2>
            <label for="cert-no" class="form-label mt-5">Certificate number</label>
            <div class="flex flex-col gap-3 sm:flex-row">
              <input id="cert-no" name="no" type="text" required maxlength="60" autocomplete="off" spellcheck="false" autocapitalize="characters" aria-describedby="cert-no-help"
                     value="<?= e($cert ? '' : ($number !== '' ? $number : $raw)) ?>" placeholder="e.g. GIMT-BON-<?= e(date('Y')) ?>-00012"
                     class="form-input flex-1 font-mono uppercase placeholder:normal-case" pattern="[A-Za-z0-9\-\/ ]{4,60}" title="Letters, digits and hyphens, e.g. GIMT-BON-<?= e(date('Y')) ?>-00012">
              <button type="submit" class="btn btn-accent sm:px-8">Verify</button>
            </div>
            <p id="cert-no-help" class="cn-note mt-3">The number is printed at the top left of the certificate, next to the QR code at the bottom, and in the e-mail sent to the student.</p>
          </form>
          <?php $formHtml = ob_get_clean(); ob_start(); ?>

          <?php if ($state !== null): ?>
          <div aria-live="polite">
            <?php if ($state === 'valid' || $state === 'expired'): ?>
              <?php $ok = $state === 'valid'; ?>
              <article class="card overflow-hidden <?= $ok ? '!border-emerald-200' : '!border-amber-200' ?>">
                <div class="flex flex-col gap-4 px-5 py-5 sm:flex-row sm:items-center sm:px-7 <?= $ok ? 'bg-emerald-50' : 'bg-amber-50' ?>">
                  <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full <?= $ok ? 'bg-emerald-600' : 'bg-amber-500' ?> text-white"><?= icon($ok ? 'badge-check' : 'clock', 'h-7 w-7') ?></span>
                  <div class="min-w-0">
                    <p class="text-[14px] font-semibold <?= $ok ? 'text-emerald-700' : 'text-amber-700' ?>"><?= $ok ? 'Verified · Genuine certificate' : 'Genuine · Validity ended' ?></p>
                    <h2 class="mt-0.5 font-display text-xl font-bold text-brand-900 sm:text-2xl"><?= $ok ? 'This certificate is valid' : 'This certificate has expired' ?></h2>
                    <p class="mt-1 text-[15px] leading-relaxed text-slate-600"><?= $ok
                        ? 'It was issued by ' . e($institute) . ' and matches our records.'
                        : 'It was issued by ' . e($institute) . ', but its validity period ended on ' . $fmt($cert['valid_until']) . '. Ask the holder for a fresh copy.' ?></p>
                  </div>
                </div>
                <?php if ($result['signature_ok'] === false): ?>
                  <div class="flex items-start gap-3 border-y border-amber-200 bg-amber-50/60 px-5 py-3 text-sm text-amber-800 sm:px-7"><?= icon('triangle-alert', 'mt-0.5 h-4 w-4 shrink-0') ?>
                    <p>The QR code signature does not match our records — the link may have been altered. Compare the security code below with the one printed on the certificate.</p></div>
                <?php elseif ($result['signature_ok'] === true): ?>
                  <div class="flex items-center gap-2 border-y border-emerald-100 px-5 py-2.5 text-[14px] font-medium text-emerald-700 sm:px-7"><?= icon('qr-code', 'h-4 w-4') ?>QR code signature verified.</div>
                <?php endif; ?>
                <dl class="facts cn-result p-5 sm:p-7">
                  <?= $detail('Certificate holder', e($cert['holder'])) ?>
                  <?= $detail('Certificate', e($cert['type_label'])) ?>
                  <?= $detail('Program', e($cert['program'] ?: '—')) ?>
                  <?= $detail('Certificate number', '<span class="font-mono">' . e($cert['certificate_no']) . '</span>') ?>
                  <?= $detail('Date of issue', $fmt($cert['issue_date'])) ?>
                  <?= $detail('Valid until', $cert['valid_until'] ? $fmt($cert['valid_until']) : 'No expiry') ?>
                  <?= $detail('Status', '<span class="badge ' . ($ok ? 'badge-green' : 'badge-amber') . '">' . ($ok ? 'Valid' : 'Expired') . '</span>') ?>
                  <?= $detail('Security code', '<span class="font-mono tracking-wider">' . e($cert['security_code']) . '</span><span class="mt-0.5 block text-[13.5px] font-normal text-slate-600">Must match the code printed at the bottom of the certificate.</span>') ?>
                </dl>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-warm-2 px-5 py-4 text-[13.5px] text-slate-600 sm:px-7">
                  <span>Checked on <?= e(date('d M Y, h:i A')) ?> IST</span>
                  <button type="button" onclick="window.print()" class="btn btn-secondary btn-sm"><?= icon('printer', 'h-4 w-4') ?>Print verification</button>
                </div>
              </article>
            <?php elseif ($state === 'revoked'): ?>
              <article class="card overflow-hidden !border-red-200">
                <div class="flex flex-col gap-4 bg-red-50 px-5 py-5 sm:flex-row sm:items-center sm:px-7">
                  <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-red-600 text-white"><?= icon('ban', 'h-7 w-7') ?></span>
                  <div class="min-w-0">
                    <p class="text-[14px] font-semibold text-red-700">Not valid</p>
                    <h2 class="mt-0.5 font-display text-xl font-bold text-brand-900 sm:text-2xl">This certificate has been revoked</h2>
                    <p class="mt-1 text-[15px] leading-relaxed text-slate-600">It was issued by <?= e($institute) ?> but withdrawn<?= $cert['revoked_at'] ? ' on ' . $fmt($cert['revoked_at']) : '' ?>. It must not be accepted as proof. A corrected certificate may have been issued under a new number.</p>
                  </div>
                </div>
                <dl class="facts cn-result p-5 sm:p-7">
                  <?= $detail('Certificate holder', e($cert['holder'])) ?>
                  <?= $detail('Certificate', e($cert['type_label'])) ?>
                  <?= $detail('Certificate number', '<span class="font-mono">' . e($cert['certificate_no']) . '</span>') ?>
                  <?= $detail('Status', '<span class="badge badge-red">Revoked</span>') ?>
                </dl>
              </article>
            <?php elseif ($state === 'rate_limited'): ?>
              <article class="card flex items-start gap-4 p-5 !border-amber-200 sm:p-7">
                <span class="inline-flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700"><?= icon('hourglass', 'h-6 w-6') ?></span>
                <div><h2 class="font-display text-lg font-bold text-brand-900">Too many lookups</h2>
                  <p class="mt-1 text-[15px] leading-relaxed text-slate-600">For security, verification requests from your network are limited. Please wait a few minutes and try again, or contact the examination office for bulk verification.</p></div>
              </article>
            <?php else: ?>
              <article class="card overflow-hidden">
                <div class="flex flex-col gap-4 px-5 py-6 sm:flex-row sm:items-center sm:px-7">
                  <span class="inline-flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-slate-100 text-slate-600"><?= icon('search-check', 'h-7 w-7') ?></span>
                  <div class="min-w-0">
                    <p class="text-[14px] font-semibold text-red-600">No match</p>
                    <h2 class="mt-0.5 font-display text-xl font-bold text-brand-900 sm:text-2xl">No certificate found</h2>
                    <p class="mt-1 text-[15px] leading-relaxed text-slate-600">We could not find a certificate numbered <span class="font-mono font-semibold text-slate-800"><?= e($number) ?></span> in the records of <?= e($institute) ?>.</p>
                  </div>
                </div>
                <ul class="space-y-2 border-t border-warm-2 px-5 py-4 text-[15px] text-slate-600 sm:px-7">
                  <li class="flex gap-2"><?= icon('check', 'mt-0.5 h-4 w-4 shrink-0 text-accent-600') ?><span>Check for typing mistakes — the number looks like <span class="whitespace-nowrap font-mono">GIMT-BON-<?= e(date('Y')) ?>-00012</span> (letter O vs digit 0, I vs 1).</span></li>
                  <li class="flex gap-2"><?= icon('check', 'mt-0.5 h-4 w-4 shrink-0 text-accent-600') ?>Scan the QR code on the certificate to open its verification page directly.</li>
                  <li class="flex gap-2"><?= icon('check', 'mt-0.5 h-4 w-4 shrink-0 text-accent-600') ?>Still no match? The document may not be genuine — contact us before accepting it.</li>
                </ul>
              </article>
            <?php endif; ?>
          </div>
          <?php endif; ?>
          <?php $resultHtml = ob_get_clean(); ?>
          <?php if ($state !== null): // result first (QR visitors on phones), then "verify another" ?>
            <?= $resultHtml ?>
            <div class="mt-6"><?= str_replace('>Verify a certificate<', $cert ? '>Verify another certificate<' : '>Try again<', $formHtml) ?></div>
          <?php else: ?>
            <?= $formHtml ?>
            <h2 class="cn-title mt-10">What the result means</h2>
            <dl class="cn-defs mt-4">
              <?php foreach ([
                  ['badge-check', 'text-emerald-600', 'Valid', 'Issued by the institute and in force. Compare the holder name and security code with the paper copy.'],
                  ['clock', 'text-amber-600', 'Expired', 'Genuine, but its validity period (for example of a bonafide certificate) has ended. Ask the holder for a fresh copy.'],
                  ['ban', 'text-red-600', 'Revoked', 'Withdrawn or replaced by the institute. Do not accept it. A corrected copy carries a new number.'],
                  ['circle-help', 'text-slate-500', 'Not found', 'No certificate with that number exists. Check for typing mistakes, then contact the examination office.'],
              ] as [$ic, $tone, $label, $text]): ?>
                <div><dt><?= icon($ic, 'h-5 w-5 shrink-0 ' . $tone) ?><?= e($label) ?></dt><dd><?= e($text) ?></dd></div>
              <?php endforeach; ?>
            </dl>
          <?php endif; ?>
        </div>

        <aside class="lg:col-span-5">
          <h2 class="cn-title">How it works</h2>
          <ol class="numlist cn-steps mt-4">
            <?php foreach ([
                ['Scan or type', 'Scan the QR code on the certificate, or type the certificate number.'],
                ['We check our records', 'The number is compared with the institute register of issued, revoked and expired certificates.'],
                ['Compare the details', 'Check the holder name, certificate type, dates and security code against the paper copy.'],
            ] as [$t, $d]): ?>
              <li><h3><?= e($t) ?></h3><p><?= e($d) ?></p></li>
            <?php endforeach; ?>
          </ol>
          <p class="cn-note mt-6">Lookups are logged for security. Only the holder’s name, certificate type, program and dates are shown, never contact details, marks or addresses.</p>
          <div class="cn-panel mt-8">
            <h2 class="font-display text-[17px] font-bold text-brand-900">Need a written confirmation?</h2>
            <p class="mt-1.5 text-[15px] leading-relaxed text-slate-600">For bulk or written requests, write to the examination office with the certificate number and the holder’s consent.</p>
            <ul class="cp-contact">
              <li><?= icon('mail', 'h-4 w-4') ?><a href="mailto:<?= e($email) ?>"><?= e($email) ?></a></li>
              <li><?= icon('phone', 'h-4 w-4') ?><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $phone)) ?>"><?= e($phone) ?></a></li>
            </ul>
          </div>
        </aside>
      </div>
    </div>
  </section>
</div>
<?php site_footer(site_form_page_footer());
