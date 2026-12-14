<?php
/**
 * Footer visitor counter: "Unique Visitors" + "Total Visits" (+ visitors today), and the page-view beacon.
 * Rendered by includes/footer.php via: require_once __DIR__ . '/partials/visitor_counter.php'; echo visitor_counter();
 * Data: app/services/visitors.php (cached 60 s). Hidden entirely when the setting visitor_counter_enabled is off.
 */
require_once __DIR__ . '/../../app/services/visitors.php';

function visitor_counter(array $o = []): string
{
    if (setting('visitor_counter_enabled', '1') !== '1') {
        return '';
    }
    $t = visitors_totals();
    $stat = fn (int $value, string $label): string => '<li><span class="num" data-count="' . $value . '">' . e(number_format($value)) . '</span> ' . e($label) . '</li>';
    $html = '<div class="visitor-counter no-print" aria-label="Website visitors"><ul>'
        . $stat($t['unique'], 'unique visitors') . $stat($t['visits'], 'total visits');
    if (($o['today'] ?? true) && $t['today'] > 0) {
        $html .= '<li><span class="num">' . e(number_format($t['today'])) . '</span> today</li>';
    }
    $html .= '</ul></div>';
    $html .= '<script src="' . e(asset('assets/js/visit.js')) . '" data-endpoint="' . e(base_url('api/visit')) . '" defer' . (function_exists('site_nonce_attr') ? site_nonce_attr() : '') . '></script>';
    return $html;
}
