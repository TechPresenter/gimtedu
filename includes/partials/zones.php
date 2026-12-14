<?php
/**
 * The zone-wise office network of GIMT Group of Institutes (owner's plan sheet of December 2026), shared by the
 * Zones page (/office-network) and the homepage section "zones": six zones with their zonal office, states and office
 * cities, and the map of India with a panel per zone and an arrow line from each panel to its zonal office.
 * Open offices with a full address = zones_open_offices() (Noida Sector 62 and Kolkata New Town, confirmed by the owner on
 * 2026-12-14). Every other office is a proposal: keep the "Proposed" wording and publish no address, phone number, opening
 * date or LocalBusiness / branch markup for one until the owner confirms that it has opened.
 * Map: india_map.php + assets/images/india-states.svg (DataMeet, CC BY 4.0 — keep the credit line).
 * Behaviour: assets/js/zones.js (arrow lines, zone highlight, panels that open on phones); without JavaScript everything
 * is visible. Styles: the "Zones" part of the v3.1 layer (assets/css/src/refine*.css).
 */

/**
 * key => side (column beside the map), zone name, map colour (= --zf in the styles), zonal office [city, state], states => office city, and the path of the
 * arrow line on the map ("x,y" points in map units; y "*" = the height where the line leaves the panel: at its heading
 * when 'from' is head, else at its middle).
 */
function zones_list(): array
{
    return [
        'north' => ['side' => 'left', 'name' => 'North Zone', 'fill' => '#8B6CF0', 'hq' => ['Noida', 'Uttar Pradesh'], 'via' => '-8,* 40,186 150,186', 'states' => [
            'Uttar Pradesh' => 'Lucknow', 'Delhi' => 'New Delhi', 'Haryana' => 'Gurugram', 'Punjab' => 'Chandigarh', 'Rajasthan' => 'Jaipur',
            'Uttarakhand' => 'Dehradun', 'Himachal Pradesh' => 'Shimla', 'Jammu & Kashmir' => 'Jammu', 'Ladakh' => 'Leh']],
        'central' => ['side' => 'left', 'name' => 'Central Zone', 'fill' => '#FFB92E', 'hq' => ['Bhopal', 'Madhya Pradesh'], 'from' => 'head', 'via' => '-16,* 40,380', 'states' => [
            'Madhya Pradesh' => 'Bhopal', 'Chhattisgarh' => 'Raipur']],
        'west' => ['side' => 'left', 'name' => 'West Zone', 'fill' => '#FF7A45', 'hq' => ['Mumbai', 'Maharashtra'], 'from' => 'head', 'via' => '56,*', 'states' => [
            'Maharashtra' => 'Mumbai', 'Gujarat' => 'Ahmedabad', 'Goa' => 'Panaji']],
        'north-east' => ['side' => 'right', 'name' => 'North-East Zone', 'fill' => '#2FC27A', 'hq' => ['Guwahati', 'Assam'], 'via' => '556,*', 'states' => [
            'Assam' => 'Guwahati', 'Meghalaya' => 'Shillong', 'Manipur' => 'Imphal', 'Mizoram' => 'Aizawl', 'Nagaland' => 'Kohima',
            'Arunachal Pradesh' => 'Itanagar', 'Tripura' => 'Agartala', 'Sikkim' => 'Gangtok']],
        'east' => ['side' => 'right', 'name' => 'East Zone', 'fill' => '#3D9BFF', 'hq' => ['Patna', 'Bihar'], 'via' => '520,*', 'states' => [
            'Bihar' => 'Patna', 'Jharkhand' => 'Ranchi', 'West Bengal' => 'Kolkata', 'Odisha' => 'Bhubaneswar']],
        'south' => ['side' => 'right', 'name' => 'South Zone', 'fill' => '#FF5C9A', 'hq' => ['Bengaluru', 'Karnataka'], 'from' => 'head', 'via' => '300,*', 'states' => [
            'Karnataka' => 'Bengaluru', 'Tamil Nadu' => 'Chennai', 'Telangana' => 'Hyderabad', 'Andhra Pradesh' => 'Vijayawada', 'Kerala' => 'Kochi']],
    ];
}

/** Offices that are open: city => zone, name and full address. Add one here only after the owner has confirmed it. */
function zones_open_offices(): array
{
    return [
        'Noida' => ['zone' => 'north', 'name' => 'Noida office', 'lines' => ['Level 3, The Iconic Corenthum', 'Block A, Industrial Area, Sector 62', 'Noida, Uttar Pradesh – 201309'],
            'map' => 'The Iconic Corenthum, Sector 62, Noida 201309'],
        'Kolkata' => ['zone' => 'east', 'name' => 'Kolkata office', 'lines' => ['International Financial Hub (IFH)', 'Plot No. IIF/04, Action Area II', 'New Town, Kolkata – 700156', 'West Bengal, India'],
            'map' => 'International Financial Hub, Action Area II, New Town, Kolkata 700156'],
    ];
}

/** Address block of an open office with a link to Google Maps; $short = one running text that is the link itself (map panels). */
function zones_address(array $office, bool $short = false): string
{
    $link = '" href="' . e('https://www.google.com/maps/search/?api=1&query=' . rawurlencode($office['map'])) . '" target="_blank" rel="noopener">';
    $hint = '<span class="sr-only"> (directions to the ' . e($office['name']) . ', opens in a new tab)</span></a>';
    if ($short) {
        return '<address class="zn-address"><a class="zn-address-link' . $link . e(implode(', ', $office['lines'])) . $hint . '</address>';
    }
    return '<address class="zn-address">' . implode('<br>', array_map('e', $office['lines'])) . '</address><a class="zn-directions' . $link . icon('map-pin', 'h-4 w-4') . 'Directions' . $hint;
}

/** Number of state and Union Territory offices in the plan. */
function zones_office_count(): int
{
    return array_sum(array_map(fn ($z) => count($z['states']), zones_list()));
}

/** Panel of one zone beside the map. */
function zones_panel(string $key, array $z): string
{
    $cities = array_values($z['states']);
    $states = array_keys($z['states']);
    $covers = count($states) > 1 ? implode(', ', array_slice($states, 0, -1)) . ' and ' . end($states) : (string) end($states);
    $open = '';
    foreach (zones_open_offices() as $office) {
        $open .= $office['zone'] === $key ? '<div class="zn-open"><dt>' . e(str_replace(' office', '', $office['name']) === $z['hq'][0] ? 'Zonal office, ' . $z['hq'][0] : $office['name']) . ' <span class="zn-open-tag">Open</span></dt><dd>' . zones_address($office, true) . '</dd></div>' : '';
    }
    return '<article class="zn-panel zn-' . e($key) . '" data-zone="' . e($key) . '" data-zone-panel data-via="' . e($z['via']) . '" data-from="' . e($z['from'] ?? 'middle') . '">'
        . '<h3><button type="button" class="zn-panel-head" data-zone-select="' . e($key) . '" aria-controls="zone-' . e($key) . '"><span class="zn-pin">' . icon('map-pin', 'h-4 w-4') . '</span>'
        . '<span class="min-w-0 flex-1">' . e($z['name']) . '</span><span class="zn-panel-count">' . count($cities) . ' offices</span>' . icon('chevron-down', 'zn-panel-caret h-4 w-4') . '</button></h3>'
        . '<dl class="zn-panel-body" id="zone-' . e($key) . '">' . $open
        . (isset(zones_open_offices()[$z['hq'][0]]) ? '' : '<div><dt>Zonal office</dt><dd class="is-strong">' . e(implode(', ', $z['hq'])) . '</dd></div>')
        . '<div><dt>Covers</dt><dd>' . e($covers) . '</dd></div>'
        . '<div><dt>Regional offices</dt><dd>' . e(implode(' · ', $cities)) . '</dd></div></dl></article>';
}

/** Map of India with one panel per zone, the zone switch, the credit line and the "proposed" note. Once per page. */
function zones_map(): string
{
    $zones = zones_list();
    $map = require __DIR__ . '/india_map.php';
    // where the name of a city stands next to its point: [anchor, dx, dy]; default = to the right of the point
    $labels = [
        'Noida' => ['start', 12, 9], 'New Delhi' => ['start', 10, -7], 'Gurugram' => ['end', -9, 9], 'Chandigarh' => ['end', -8, 5], 'Shimla' => ['start', 7, -6],
        'Jaipur' => ['end', -8, 5], 'Jammu' => ['end', -8, 5], 'Lucknow' => ['start', 8, 0], 'Ahmedabad' => ['middle', 0, -11], 'Mumbai' => ['end', -13, 5],
        'Panaji' => ['start', 9, 5], 'Bengaluru' => ['end', -13, 5], 'Kochi' => ['end', -9, 5], 'Patna' => ['middle', 0, -16], 'Ranchi' => ['end', -8, 5],
        'Kolkata' => ['start', 8, 8], 'Guwahati' => ['end', -13, 6], 'Shillong' => ['end', -6, 17], 'Itanagar' => ['start', 6, -8], 'Agartala' => ['end', -7, 12],
        'Gangtok' => ['middle', 0, -10], 'Bhubaneswar' => ['middle', 4, 19], 'Bhopal' => ['start', 13, 5],
    ];
    $stateZone = ['Chandigarh' => 'north']; // drawn on the map, not a state of its own in the plan
    foreach ($zones as $key => $z) {
        foreach (array_keys($z['states']) as $s) {
            $stateZone[$s] = $key;
        }
    }
    $file = asset($map['file']);
    $shape = fn (string $state, string $title): string => '<use href="' . e($file . '#' . $map['states'][$state]) . '"><title>' . e($title) . '</title></use>';
    $side = fn (string $which): string => '<div class="zn-side is-' . $which . '">'
        . implode('', array_map(fn ($k) => $zones[$k]['side'] === $which ? zones_panel($k, $zones[$k]) : '', array_keys($zones))) . '</div>';

    $w = (int) $map['width'];
    $h = '<div class="zn" data-zones data-map-width="' . $w . '">' . $side('left') . '<div class="zn-centre">'
        . '<svg class="zn-map" data-zone-map viewBox="0 0 ' . $w . ' ' . (int) $map['height'] . '" role="img" aria-labelledby="zn-map-title zn-map-desc">'
        . '<title id="zn-map-title">Map of India coloured by the six GIMT zones</title>'
        . '<desc id="zn-map-desc">' . e(implode('. ', array_map(fn ($z) => $z['name'] . ': zonal office ' . $z['hq'][0] . ', ' . count($z['states']) . ' offices', $zones))) . '.</desc>'
        . '<g class="zn-other" fill="#DDD9D3">';
    foreach (array_keys($map['states']) as $name) {
        $h .= isset($stateZone[$name]) ? '' : $shape($name, $name);
    }
    $h .= '</g>';
    foreach ($zones as $key => $z) {
        $h .= '<g class="zn-area zn-' . e($key) . '" data-zone="' . e($key) . '" fill="' . e($z['fill']) . '">';
        foreach ($stateZone as $state => $zoneKey) {
            if ($zoneKey === $key && isset($map['states'][$state])) {
                $h .= $shape($state, ($state === 'Jammu & Kashmir' ? 'Jammu & Kashmir and Ladakh' : $state) . ' – ' . $z['name']);
            }
        }
        $h .= '</g>';
    }
    foreach ($zones as $key => $z) {
        $hq = $z['hq'][0];
        foreach (array_unique(array_merge(array_values($z['states']), [$hq])) as $city) {
            [$x, $y] = $map['cities'][$city];
            [$anchor, $dx, $dy] = $labels[$city] ?? ['start', 8, 5];
            $isHq = $city === $hq;
            $isOpen = isset(zones_open_offices()[$city]);
            $h .= '<g class="zn-city zn-' . e($key) . ($isHq ? ' is-hq' : '') . '" data-zone="' . e($key) . '"' . ($isHq ? ' data-hq="' . $x . ',' . $y . '"' : '') . ' data-city="' . e($city) . '">'
                . ($isHq ? '<circle class="zn-pulse" cx="' . $x . '" cy="' . $y . '" r="7.5"/>' : '')
                . ($isOpen ? '<circle class="zn-open-ring" cx="' . $x . '" cy="' . $y . '" r="' . ($isHq ? 10.5 : 7.5) . '"/>' : '')
                . '<circle cx="' . $x . '" cy="' . $y . '" r="' . ($isHq ? 7.5 : 4) . '"/>'
                . '<text x="' . round($x + $dx, 1) . '" y="' . round($y + $dy, 1) . '" text-anchor="' . $anchor . '">' . e($city) . '</text></g>';
        }
    }
    $h .= '</svg><div class="zn-legend" role="group" aria-label="Show a zone on the map">'
        . '<button type="button" data-zone-select="" aria-pressed="true">All zones <span>' . zones_office_count() . '</span></button>';
    foreach ($zones as $key => $z) {
        $h .= '<button type="button" class="zn-' . e($key) . '" data-zone-select="' . e($key) . '" aria-pressed="false"><i aria-hidden="true"></i>' . e(str_replace(' Zone', '', $z['name'])) . ' <span>' . count($z['states']) . '</span></button>';
    }
    $h .= '</div><p class="zn-credit"><span class="zn-key"><i class="is-hq" aria-hidden="true"></i>Zonal office</span><span class="zn-key"><i aria-hidden="true"></i>State or UT office</span><span class="zn-key"><i class="is-open" aria-hidden="true"></i>Open now</span> '
        . '<span>Map data: <a href="https://github.com/datameet/maps" target="_blank" rel="noopener">DataMeet</a>, <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">CC BY 4.0</a>, simplified</span>'
        . '<button type="button" class="zn-motion" data-zone-motion hidden>' . icon('pause', 'is-pause') . icon('play', 'is-play') . '<span>Pause animation</span></button></p></div>'
        . $side('right') . '<svg class="zn-lines" data-zone-lines aria-hidden="true" focusable="false"></svg></div>';
    $address = (string) setting('address', 'Wave One, 36th Floor, L-2A, Pocket G, Sector 18, Noida, Uttar Pradesh - 201301');
    return $h . '<div class="zn-note">' . icon('info', 'h-5 w-5 shrink-0')
        . '<p><strong>Our ' . e(implode(' and ', array_keys(zones_open_offices()))) . ' offices are open. Every other office on this map is proposed.</strong> For admissions and campus visits, please come to our campus: ' . e($address) . '.</p>'
        . button_link('Contact GIMT', '/contact', 'outline', ['size' => 'sm']) . '</div>';
}

/** Script of the map (and of the office directory on /office-network). */
function zones_script(): string
{
    return '<script src="' . e(asset('assets/js/zones.js')) . '" defer' . site_nonce_attr() . '></script>';
}
