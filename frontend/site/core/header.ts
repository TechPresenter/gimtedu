import { $, rafThrottle, staticMode } from './dom';

/**
 * Scroll-driven chrome:
 *  - #site-header: `.is-scrolled` (hairline shadow) after 8px, `.is-hidden` when scrolling down past
 *    the fold (re-appears on scroll up). Never hides while a menu is open or focus is inside the header.
 *  - [data-read-progress]: top reading-progress bar (scaleX).
 *  - [data-back-to-top]: appears after 600px; its SVG ring (.btt-ring, pathLength=100) shows scroll progress.
 */
export function initHeader(): void {
  const header = $('#site-header');
  const progress = $('[data-read-progress]');
  const bar = progress ? $('[data-read-progress-bar]', progress) ?? (progress.firstElementChild as HTMLElement | null) : null;
  const toTop = $('[data-back-to-top]');
  const ring = toTop ? $<SVGCircleElement>('.btt-ring', toTop) : null;

  let lastY = -1; // read in the first update() (window.scrollY forces a layout)
  let downDistance = 0;
  let upDistance = 0;

  const update = () => {
    const y = Math.max(0, window.scrollY);
    if (lastY < 0) lastY = y;
    const max = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    const pct = Math.min(1, y / max);

    if (header) {
      header.classList.toggle('is-scrolled', y > 8);
      const delta = y - lastY;
      if (delta > 0) {
        downDistance += delta;
        upDistance = 0;
      } else if (delta < 0) {
        upDistance -= delta;
        downDistance = 0;
      }
      const busy =
        header.querySelector('[data-open]') !== null ||
        header.querySelector(':focus-visible') !== null ||
        document.documentElement.classList.contains('scroll-locked');
      // data-autohide: "off" = always visible, "mobile" = hide on scroll down below lg only (Design v2), default = always
      const mode = header.dataset.autohide;
      const canHide = mode !== 'off' && (mode !== 'mobile' || window.innerWidth < 1024);
      if (y < 320 || busy || upDistance > 8 || !canHide) header.classList.remove('is-hidden');
      else if (downDistance > 24) header.classList.add('is-hidden');
    }
    if (bar) {
      bar.style.transform = `scaleX(${pct})`;
      progress?.classList.toggle('is-active', y > 40 && max > window.innerHeight * 0.75);
    }
    if (toTop) {
      const show = y > 600;
      toTop.classList.toggle('is-visible', show);
      toTop.setAttribute('aria-hidden', show ? 'false' : 'true');
      toTop.tabIndex = show ? 0 : -1;
      if (ring) ring.style.strokeDashoffset = String(100 - pct * 100);
    }
    lastY = y;
  };

  const onScroll = rafThrottle(update);
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll, { passive: true });
  // first state in the next frame: reading scrollHeight here would force a full-page layout inside start-up
  requestAnimationFrame(update);

  toTop?.addEventListener('click', () => {
    window.scrollTo({ top: 0, behavior: staticMode() ? 'auto' : 'smooth' });
    // move focus to the top of the document for keyboard users
    const skip = $<HTMLElement>('#main');
    if (skip) {
      skip.setAttribute('tabindex', '-1');
      skip.focus({ preventScroll: true });
    }
  });

  // Utility bar notices: rotate [data-ticker] > [data-ticker-item] every 7 s (fade), with a pause button
  const ticker = $('[data-ticker]');
  if (!ticker) return;
  const items = Array.from(ticker.querySelectorAll<HTMLElement>('[data-ticker-item]'));
  const toggle = $<HTMLButtonElement>('[data-ticker-toggle]');
  if (items.length < 2 || staticMode()) {
    toggle?.remove();
    return;
  }
  // from 1024 px the admission line is a badge on the left, so the ticker shows the other notices only
  const wide = window.matchMedia('(min-width: 1024px)');
  const current = () => (wide.matches ? items.filter((el) => !el.classList.contains('topbar-narrow')) : items);
  ticker.classList.add('is-running');
  const show = (el?: HTMLElement) => items.forEach((x) => x.classList.toggle('is-active', x === el));
  show(current()[0]);
  wide.addEventListener?.('change', () => { i = 0; show(current()[0]); });
  let i = 0;
  let hover = false;
  let paused = false;
  ticker.addEventListener('pointerenter', () => (hover = true));
  ticker.addEventListener('pointerleave', () => (hover = false));
  ticker.addEventListener('focusin', () => (hover = true));
  ticker.addEventListener('focusout', () => (hover = false));
  toggle?.addEventListener('click', () => {
    paused = !paused;
    toggle.setAttribute('aria-pressed', paused ? 'true' : 'false');
    toggle.setAttribute('aria-label', paused ? 'Play the notices' : 'Pause the notices');
    toggle.classList.toggle('is-paused', paused);
  });
  window.setInterval(() => {
    if (hover || paused || document.hidden) return;
    const list = current();
    if (list.length < 2) return;
    i = (i + 1) % list.length;
    show(list[i]);
  }, 7000);
}
