/*
 * Zone map (/office-network and the homepage): arrow lines from the zone panels to their zonal offices on the map, highlight of one zone
 * (panel, map area, legend button), panels that open and close on phones, and the office directory (search + zone).
 * The page is complete without this file: all panels open, all rows visible, no lines.
 */
(function () {
  'use strict';
  var $$ = function (sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); };

  /* ------------------------------------------------------------------ map + panels */
  var root = document.querySelector('[data-zones]');
  if (root) {
    var map = root.querySelector('[data-zone-map]');
    var lines = root.querySelector('[data-zone-lines]');
    var panels = $$('[data-zone-panel]', root);
    var buttons = $$('[data-zone-select]', root);
    var wide = window.matchMedia('(min-width: 1280px)');   // panels beside the map: arrow lines
    var phone = window.matchMedia('(max-width: 639.98px)'); // panels open and close
    var mapWidth = Number(root.getAttribute('data-map-width')) || 640;
    var selected = '';
    // entrance and running lights: never with reduced motion, in automated browsers or on pages without motion
    var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.webdriver === true
      || document.documentElement.getAttribute('data-motion') === 'off' || !('IntersectionObserver' in window);
    root.classList.add('is-ready');
    if (!still) root.classList.add('is-anim');

    var paint = function (zone) {
      root.classList.toggle('has-zone', zone !== '');
      $$('[data-zone]', root).forEach(function (el) { el.classList.toggle('is-on', zone !== '' && el.getAttribute('data-zone') === zone); });
    };
    var sync = function () {
      paint(selected);
      buttons.forEach(function (b) {
        var key = b.getAttribute('data-zone-select');
        var on = key === selected;
        if (b.closest('[data-zone-panel]') && phone.matches) { b.setAttribute('aria-expanded', on ? 'true' : 'false'); b.removeAttribute('aria-pressed'); }
        else { b.setAttribute('aria-pressed', on ? 'true' : 'false'); b.removeAttribute('aria-expanded'); }
      });
    };
    var select = function (zone) { selected = zone === selected ? '' : zone; sync(); };

    buttons.forEach(function (b) { b.addEventListener('click', function () { select(b.getAttribute('data-zone-select')); }); });
    $$('.zn-area, .zn-city', map).forEach(function (el) { el.addEventListener('click', function () { select(el.getAttribute('data-zone')); }); });
    if (window.matchMedia('(hover: hover)').matches) {
      $$('[data-zone]', root).forEach(function (el) {
        el.addEventListener('mouseenter', function () { if (!phone.matches) paint(el.getAttribute('data-zone')); });
        el.addEventListener('mouseleave', function () { if (!phone.matches) paint(selected); });
      });
    }

    var NS = 'http://www.w3.org/2000/svg';
    var add = function (parent, name, attrs) {
      var el = document.createElementNS(NS, name);
      Object.keys(attrs).forEach(function (k) { el.setAttribute(k, attrs[k]); });
      parent.appendChild(el);
      return el;
    };
    var draw = function () {
      while (lines.firstChild) lines.removeChild(lines.firstChild);
      if (!wide.matches) return;
      var box = root.getBoundingClientRect();
      var m = map.getBoundingClientRect();
      var scale = m.width / mapWidth;
      var left = m.left - box.left, top = m.top - box.top;
      lines.setAttribute('viewBox', '0 0 ' + box.width + ' ' + box.height);
      panels.forEach(function (panel) {
        var zone = panel.getAttribute('data-zone');
        var pin = map.querySelector('[data-hq][data-zone="' + zone + '"]');
        if (!pin) return;
        var p = panel.getBoundingClientRect();
        var fromLeft = p.left < m.left;
        var head = panel.getAttribute('data-from') === 'head' ? panel.querySelector('h3').getBoundingClientRect() : p;
        var y0 = head.top - box.top + head.height / 2;
        var pts = [[(fromLeft ? p.right : p.left) - box.left, y0]];
        (panel.getAttribute('data-via') || '').split(' ').filter(Boolean).forEach(function (pair) {
          var xy = pair.split(',');
          pts.push([left + Number(xy[0]) * scale, xy[1] === '*' ? y0 : top + Number(xy[1]) * scale]);
        });
        var hq = pin.getAttribute('data-hq').split(',');
        var end = [left + Number(hq[0]) * scale, top + Number(hq[1]) * scale];
        var last = pts[pts.length - 1];
        var dx = end[0] - last[0], dy = end[1] - last[1], len = Math.sqrt(dx * dx + dy * dy) || 1;
        var ux = dx / len, uy = dy / len;
        var gap = 7.5 * scale + 3;                                   // the arrow stops at the edge of the pin
        var tip = [end[0] - ux * gap, end[1] - uy * gap];
        var neck = [tip[0] - ux * 9, tip[1] - uy * 9];
        pts.push(neck);
        // the line's own length = 1, so the styles can draw it (stroke-dashoffset) whatever its size
        var d = pts.map(function (q, i) { return (i ? 'L' : 'M') + q[0].toFixed(1) + ' ' + q[1].toFixed(1); }).join('');
        var g = add(lines, 'g', { 'class': 'zn-line zn-' + zone, 'data-zone': zone });
        add(g, 'path', { d: d, pathLength: 1, 'class': 'zn-line-halo' });
        add(g, 'path', { d: d, pathLength: 1, 'class': 'zn-line-path' });
        add(g, 'path', { d: d, pathLength: 1, 'class': 'zn-line-flow' });
        add(g, 'circle', { cx: pts[0][0], cy: pts[0][1], r: 4 });
        add(g, 'path', { 'class': 'zn-line-tip', d: 'M' + tip[0] + ' ' + tip[1] + 'L' + (neck[0] - uy * 5.5) + ' ' + (neck[1] + ux * 5.5) + 'L' + (neck[0] + uy * 5.5) + ' ' + (neck[1] - ux * 5.5) + 'Z' });
      });
      paint(selected);
    };
    var frame = 0;
    var redraw = function () { cancelAnimationFrame(frame); frame = requestAnimationFrame(function () { draw(); sync(); }); };
    if ('ResizeObserver' in window) new ResizeObserver(redraw).observe(root); else window.addEventListener('resize', redraw);
    if (document.fonts && document.fonts.ready) document.fonts.ready.then(redraw);
    draw();
    sync();

    /* ---------------------------------------------------------------- motion */
    if (!still) {
      var button = root.querySelector('[data-zone-motion]');
      var paused = false, visible = false, entered = false, arrived = false;
      var live = function () { root.classList.toggle('is-live', arrived && visible && !paused); };
      var enter = function () {
        if (entered) return;
        entered = true;
        root.classList.add('is-in');
        // after the last line has arrived the normal (hover) transitions take over
        setTimeout(function () { arrived = true; root.classList.remove('is-anim', 'is-in'); live(); }, 2900);
      };
      new IntersectionObserver(function (entries) {
        visible = entries[entries.length - 1].isIntersecting;
        if (visible) enter();
        live();
      }, { threshold: 0.2 }).observe(map);
      button.hidden = false;
      button.addEventListener('click', function () {
        paused = !paused;
        button.classList.toggle('is-paused', paused);
        button.lastElementChild.textContent = paused ? 'Play animation' : 'Pause animation';
        live();
      });
    }
  }

  /* ------------------------------------------------------------------ directory */
  var dir = document.querySelector('[data-directory]');
  if (!dir) return;
  var tools = dir.querySelector('[data-directory-tools]');
  var search = dir.querySelector('[data-directory-search]');
  var zoneSelect = dir.querySelector('[data-directory-zone]');
  var count = dir.querySelector('[data-directory-count]');
  var empty = dir.querySelector('[data-directory-empty]');
  var more = dir.querySelector('[data-directory-more]');
  var table = dir.querySelector('.table-wrap');
  var rows = $$('[data-directory-row]', dir).map(function (tr) { return { el: tr, zone: tr.getAttribute('data-directory-row'), text: tr.textContent.toLowerCase() }; });
  var FIRST = 10;
  var all = false;
  var apply = function () {
    var q = search.value.trim().toLowerCase(), zone = zoneSelect.value, filtered = q !== '' || zone !== '', shown = 0, hits = 0;
    rows.forEach(function (r) {
      var hit = (!zone || r.zone === zone) && (!q || r.text.indexOf(q) !== -1);
      if (hit) hits += 1;
      var visible = hit && (filtered || all || shown < FIRST);
      if (visible) shown += 1;
      r.el.hidden = !visible;
    });
    count.textContent = filtered ? hits + (hits === 1 ? ' office found' : ' offices found') : (shown < rows.length ? 'Showing ' + shown + ' of ' + rows.length + ' proposed offices' : rows.length + ' proposed offices');
    empty.hidden = hits > 0;
    table.hidden = hits === 0;
    more.hidden = filtered || all;
  };
  tools.hidden = false;
  search.addEventListener('input', apply);
  zoneSelect.addEventListener('change', apply);
  dir.querySelector('[data-directory-reset]').addEventListener('click', function () { search.value = ''; zoneSelect.value = ''; all = true; apply(); search.focus(); });
  more.querySelector('button').addEventListener('click', function () {
    all = true; apply();
    var next = rows[FIRST] && rows[FIRST].el.querySelector('th');
    if (next) { next.setAttribute('tabindex', '-1'); next.focus({ preventScroll: true }); }
  });
  apply();
})();
