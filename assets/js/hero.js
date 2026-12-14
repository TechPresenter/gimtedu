/*
 * Homepage hero slider (includes/partials/hero_slider.php): changes the text, the person photo and the colours together.
 * The running bar of the active dot is the clock (CSS animation, --secs): when it ends, the next slide comes. It stands still
 * while the slider is off screen, the tab is hidden or the pointer is over the text, and stops for good once a visitor uses the
 * enquiry form or presses pause. No autoplay with reduced motion or in automated browsers.
 */
(function () {
  'use strict';
  var root = document.querySelector('[data-hx]');
  if (!root) return;
  var all = function (sel) { return Array.prototype.slice.call(root.querySelectorAll(sel)); };
  var slides = all('[data-hx-slide]'), persons = all('[data-hx-person]'), dots = all('[data-hx-dot]');
  var controls = root.querySelector('[data-hx-controls]'), pause = root.querySelector('[data-hx-pause]');
  var box = root.querySelector('[data-hx-slides]'), copy = root.querySelector('.hx-copy'), figure = root.querySelector('[data-hx-figure]');
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.webdriver === true || document.documentElement.getAttribute('data-motion') === 'off';
  var secs = root.style.getPropertyValue('--secs'), now = 0, visible = true;

  var load = function (i) {
    var img = persons[i] && persons[i].querySelector('img[data-src]');
    if (!img) return;
    if (img.hasAttribute('data-srcset')) { img.sizes = img.getAttribute('data-sizes'); img.srcset = img.getAttribute('data-srcset'); }
    img.src = img.getAttribute('data-src');
    img.removeAttribute('data-src');
  };
  var show = function (n) {
    n = (n + slides.length) % slides.length;
    if (n === now) return;
    load(n);
    slides.forEach(function (s, i) { s.classList.toggle('is-active', i === n); s.inert = i !== n; });
    persons.forEach(function (p, i) { p.classList.toggle('is-leaving', i === now); p.classList.toggle('is-active', i === n); });
    dots.forEach(function (d, i) { if (i === n) d.setAttribute('aria-current', 'true'); else d.removeAttribute('aria-current'); });
    root.style.cssText = slides[n].getAttribute('data-hx-vars') + '--secs:' + secs;
    now = n;
    load((n + 1) % slides.length);
  };
  var setPaused = function (on) {
    root.classList.toggle('is-paused', on);
    box.setAttribute('aria-live', on ? 'polite' : 'off');
    if (pause) pause.setAttribute('aria-label', on ? 'Play the slides' : 'Pause the slides');
  };
  var live = function () { root.classList.toggle('is-live', !still && visible && !document.hidden); };

  if (slides.length > 1) {
    controls.hidden = false;
    root.querySelector('[data-hx-prev]').addEventListener('click', function () { show(now - 1); });
    root.querySelector('[data-hx-next]').addEventListener('click', function () { show(now + 1); });
    dots.forEach(function (d, i) { d.addEventListener('click', function () { show(i); }); });
    controls.addEventListener('keydown', function (e) {
      var step = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (!step) return;
      e.preventDefault();
      show(now + step);
      if (document.activeElement && document.activeElement.hasAttribute('data-hx-dot')) dots[now].focus();
    });
    if (pause) {
      pause.hidden = still;
      pause.addEventListener('click', function () { setPaused(!root.classList.contains('is-paused')); });
      root.addEventListener('animationend', function (e) { if (e.animationName === 'hx-fill') show(now + 1); });
    }
    setPaused(still || !pause);
    var hold = function (on) { return function () { root.classList.toggle('is-held', on); }; };
    copy.addEventListener('pointerover', function (e) { if (e.pointerType === 'mouse') hold(true)(); });
    copy.addEventListener('pointerout', function (e) { if (!copy.contains(e.relatedTarget)) hold(false)(); });
    copy.addEventListener('focusin', function (e) { if (e.target.matches(':focus-visible')) hold(true)(); });
    copy.addEventListener('focusout', hold(false));
    var form = root.querySelector('[data-hx-form]');
    if (form) form.addEventListener('focusin', function () { setPaused(true); });
    // swipe on the text or the photo
    var x = 0, y = 0;
    [copy, figure].forEach(function (el) {
      el.addEventListener('touchstart', function (e) { x = e.changedTouches[0].clientX; y = e.changedTouches[0].clientY; }, { passive: true });
      el.addEventListener('touchend', function (e) {
        var dx = e.changedTouches[0].clientX - x, dy = e.changedTouches[0].clientY - y;
        if (Math.abs(dx) > 45 && Math.abs(dx) > Math.abs(dy) * 1.5) show(now + (dx < 0 ? 1 : -1));
      }, { passive: true });
    });
    // the neighbouring photos load after the page itself
    var rest = function () { setTimeout(function () { load(1); load(slides.length - 1); }, 600); };
    if (document.readyState === 'complete') rest(); else window.addEventListener('load', rest);
  }
  if (still) return;
  root.classList.add('is-ready');
  if ('IntersectionObserver' in window) {
    new IntersectionObserver(function (en) { visible = en[en.length - 1].isIntersecting; live(); }, { threshold: 0.15 }).observe(root);
  }
  document.addEventListener('visibilitychange', live);
  live();
  // the shape, rings and labels follow the pointer a little
  if (window.matchMedia('(hover: hover) and (pointer: fine)').matches) {
    var queued = false;
    root.addEventListener('pointermove', function (e) {
      if (queued) return;
      queued = true;
      requestAnimationFrame(function () {
        queued = false;
        var r = root.getBoundingClientRect();
        figure.style.setProperty('--mx', ((e.clientX - r.left) / r.width - 0.5).toFixed(3));
        figure.style.setProperty('--my', ((e.clientY - r.top) / r.height - 0.5).toFixed(3));
      });
    });
  }
})();
