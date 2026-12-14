import clsx from 'clsx';
import { ArrowRight, Search, X } from 'lucide-react';
import { useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { useDebounced, useStaticMode } from '../lib/hooks';
import { Icon } from '../lib/Icon';
import type { IslandBaseProps, LinkProp, SlotItem } from '../lib/types';

export interface ProgramExplorerProps extends IslandBaseProps {
  /**
   * Filter categories; `key` is matched against each card's data-category tokens ('all' shows everything). A category
   * with `href` is a plain link to another page (e.g. Certificate → /certifications) instead of a filter.
   */
  categories: { key: string; label: string; icon?: string; href?: string }[];
  /** Show the search box (matches data-search + card text). Default true. */
  search?: boolean;
  searchPlaceholder?: string;
  emptyText?: string;
  /** Initially selected category key (default the first). */
  initial?: string;
  /** Keep the selected category in the URL query string (?{syncParam}=mba), e.g. 'category'. */
  syncParam?: string;
  /** Start with the search term from the URL (?{searchParam}=mba, e.g. 'q') and keep it there while the visitor types. */
  searchParam?: string;
  /** 'pills' (homepage) or 'tiles' (programs page: icon tiles). */
  layout?: 'pills' | 'tiles';
  /** Grid column classes for the cards. */
  gridClass?: string;
  /** Grid classes of the category tiles (layout 'tiles'); default by the number of categories (TILE_GRID). */
  tileClass?: string;
  /** Noun for the live count and the empty-state button, e.g. {one: 'course', many: 'courses'}. Default program(s). */
  itemLabel?: { one: string; many: string };
  viewAll?: LinkProp;
  /**
   * Listing pages (/programs, /certifications): search, a visible result count and the `tools` slot (view switch) share
   * one row under the category chips.
   */
  bar?: boolean;
  /** Show only the first N cards until "Show all" is pressed (a category or a search always shows every match). */
  pageSize?: number;
}

/** Tile rows that never squeeze: one row only where there is room for every tile (literal classes for Tailwind). */
export const TILE_GRID: Record<number, string> = {
  1: 'grid grid-cols-2 gap-3', 2: 'grid grid-cols-2 gap-3', 3: 'grid grid-cols-3 gap-3', 4: 'grid grid-cols-2 gap-3 sm:grid-cols-4',
  5: 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5', 6: 'grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6',
  7: 'grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-7', 8: 'grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-8',
};
const tileGrid = (n: number) => TILE_GRID[n] ?? 'grid grid-cols-2 gap-3 sm:grid-cols-4';

const norm = (s: string) => s.toLowerCase().normalize('NFKD').replace(/[^\w\s]/g, ' ');

/** Puts server-rendered nodes (a slot) back into the page; inline scripts have already run and are left out. */
function SlotNodes({ items, className }: { items: SlotItem[]; className: string }) {
  const ref = useRef<HTMLDivElement>(null);
  useLayoutEffect(() => {
    items.forEach(({ node }) => node && node.tagName !== 'SCRIPT' && ref.current?.appendChild(node));
  }, [items]);
  return <div ref={ref} className={className} />;
}

/**
 * Program explorer: category pills/tiles + search over server-rendered program cards (`data-slot="items"`, each
 * child with data-category="ug management" and optional data-search="keywords"). A changed filter fades the new list in.
 */
export default function ProgramExplorer({
  categories,
  search = true,
  searchPlaceholder = 'Search programs…',
  emptyText = 'No programs match your selection.',
  initial,
  syncParam,
  searchParam,
  layout = 'pills',
  gridClass = 'sm:grid-cols-2 lg:grid-cols-3',
  tileClass,
  itemLabel = { one: 'program', many: 'programs' },
  viewAll,
  bar = false,
  pageSize = 0,
  slots,
  fallbackState,
}: ProgramExplorerProps) {
  // The server-rendered cards are MOVED into the grid (s.node) instead of being re-parsed from their HTML: mounting
  // creates no new card DOM (no image re-decode, no second enhance pass) — the main cost of this island before.
  const cards = useMemo(
    () =>
      (slots?.items ?? []).map((s, i) => {
        const node = s.node;
        if (node) {
          node.classList.remove('hidden', 'filter-in'); // vanilla [data-filter] state of the fallback
          node.removeAttribute('data-off');
        }
        const text = norm(node ? node.textContent || '' : s.html.replace(/<[^>]+>/g, ' '));
        return { key: s.data.key || String(i), html: s.html, node, cats: (s.data.category || '').toLowerCase().split(/\s+/).filter(Boolean), text: `${norm(s.data.search || '')} ${text}` };
      }),
    [slots],
  );
  const fromUrl = syncParam ? new URLSearchParams(window.location.search).get(syncParam) : null;
  const usable = (key?: string | null) => !!key && categories.some((c) => c.key === key && !c.href);
  const [cat, setCat] = useState(() =>
    usable(fromUrl) ? (fromUrl as string) : usable(fallbackState?.filter) ? (fallbackState!.filter as string) : initial || categories[0]?.key || 'all',
  );
  const [query, setQuery] = useState(() =>
    ((searchParam ? new URLSearchParams(window.location.search).get(searchParam) : null) || fallbackState?.query || '').slice(0, 100),
  );
  const searchRef = useRef<HTMLInputElement>(null);
  // the visitor was typing in the fallback's search field when the island took over: keep the focus there
  useEffect(() => {
    if (fallbackState?.searchFocused) searchRef.current?.focus({ preventScroll: true });
  }, [fallbackState]);
  const q = useDebounced(norm(query).trim(), 160);
  // keep the search term in the URL (shareable, survives reload / back) — replaceState, no history entries
  const qRaw = useDebounced(query.trim(), 400);
  useEffect(() => {
    if (!searchParam) return;
    const url = new URL(window.location.href);
    if ((url.searchParams.get(searchParam) ?? '') === qRaw) return;
    if (qRaw) url.searchParams.set(searchParam, qRaw);
    else url.searchParams.delete(searchParam);
    window.history.replaceState(window.history.state, '', url);
  }, [qRaw, searchParam]);
  const isStatic = useStaticMode();

  const counts = useMemo(() => {
    const m: Record<string, number> = {};
    categories.forEach((c) => (m[c.key] = c.key === 'all' ? cards.length : cards.filter((card) => card.cats.includes(c.key.toLowerCase())).length));
    return m;
  }, [categories, cards]);

  const visible = cards.filter((c) => (cat === 'all' || c.cats.includes(cat.toLowerCase())) && (!q || q.split(/\s+/).every((w) => c.text.includes(w))));

  // long lists start with the first `pageSize` cards; the others stay in the page (hidden) so their links can be found
  const [expanded, setExpanded] = useState(false);
  const limited = pageSize > 0 && !expanded && cat === 'all' && !q && visible.length > pageSize;
  const gridRef = useRef<HTMLDivElement>(null);
  const showAll = () => {
    setExpanded(true);
    // keyboard and screen-reader users continue at the first new card
    window.setTimeout(() => gridRef.current?.children[pageSize]?.querySelector<HTMLElement>('a:not([tabindex="-1"])')?.focus({ preventScroll: true }), 0);
  };

  const firstRender = useRef(true);
  useLayoutEffect(() => {
    // first render: the moved cards are already enhanced (runtime/mount.tsx enhances the island once after mounting)
    if (firstRender.current) {
      firstRender.current = false;
      return;
    }
    const grid = gridRef.current;
    if (!grid || isStatic) return;
    grid.animate([{ opacity: 0.35 }, { opacity: 1 }], { duration: 200, easing: 'ease-out' });
    const runtime = window.__gimtSite;
    if (runtime && runtime !== 'fallback') runtime.enhance(grid);
  }, [cat, q, expanded, isStatic]);

  const select = (key: string) => {
    if (key === cat) return;
    setCat(key);
    if (syncParam) {
      const url = new URL(window.location.href);
      if (key === (categories[0]?.key ?? 'all')) url.searchParams.delete(syncParam);
      else url.searchParams.set(syncParam, key);
      window.history.replaceState(null, '', url);
    }
  };

  return (
    <div className="program-explorer">
      <div className={clsx(bar ? 'pg-filter' : 'mb-8 flex flex-col gap-4', !bar && layout === 'pills' && 'lg:flex-row lg:items-center lg:justify-between')}>
        <div className={clsx(layout === 'tiles' ? tileClass || tileGrid(categories.length) : 'pill-row scrollbar-none')} role="toolbar" aria-label={`Filter ${itemLabel.many} by category`}>
          {categories.map((c) => {
            const active = c.key === cat;
            if (c.href) {
              return layout === 'tiles' ? (
                <a key={c.key} href={c.href} className="filter-tile">
                  {c.icon && (
                    <span className="filter-tile-icon">
                      <Icon name={c.icon} className="h-5 w-5" />
                    </span>
                  )}
                  <span className="text-sm font-semibold">{c.label}</span>
                </a>
              ) : (
                <a key={c.key} href={c.href} className="chip">
                  {c.label}
                  <ArrowRight className="h-4 w-4" aria-hidden="true" />
                </a>
              );
            }
            return layout === 'tiles' ? (
              <button key={c.key} type="button" onClick={() => select(c.key)} aria-pressed={active} className={clsx('filter-tile', active && 'is-active')}>
                {c.icon && (
                  <span className="filter-tile-icon">
                    <Icon name={c.icon} className="h-5 w-5" />
                  </span>
                )}
                <span className="text-sm font-semibold">{c.label}</span>
              </button>
            ) : (
              <button key={c.key} type="button" onClick={() => select(c.key)} aria-pressed={active} className={clsx('chip', active && 'chip-active')} aria-label={`${c.label} (${counts[c.key] ?? 0})`}>
                {c.label}
              </button>
            );
          })}
        </div>
        {(search || viewAll) && (
          <div className={bar ? 'pg-tools' : 'flex items-center gap-3'}>
            {search && (
              <label className="search-field">
                <Search className="h-4 w-4 shrink-0 text-slate-400" aria-hidden="true" />
                <span className="sr-only">Search {itemLabel.many}</span>
                <input
                  ref={searchRef}
                  type="search"
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                  placeholder={searchPlaceholder}
                  className="min-w-0 flex-1 border-0 bg-transparent p-0 text-sm text-slate-900 placeholder:text-slate-400 focus:outline-none focus:ring-0"
                />
                {query && (
                  <button type="button" onClick={() => setQuery('')} className="rounded-full p-0.5 text-slate-400 hover:text-slate-700" aria-label="Clear search">
                    <X className="h-4 w-4" aria-hidden="true" />
                  </button>
                )}
              </label>
            )}
            {viewAll && (
              <a href={viewAll.url} className="btn btn-outline btn-sm hidden shrink-0 sm:inline-flex">
                {viewAll.label}
                <ArrowRight className="h-4 w-4" aria-hidden="true" />
              </a>
            )}
            {bar && (
              <p className="pg-count" aria-live="polite">
                <strong>{visible.length}</strong> {visible.length === 1 ? itemLabel.one : itemLabel.many}
              </p>
            )}
            {bar && slots?.tools && <SlotNodes items={slots.tools} className="pg-view" />}
          </div>
        )}
      </div>

      {!bar && (
        <p className="sr-only" aria-live="polite">
          {visible.length} {visible.length === 1 ? itemLabel.one : itemLabel.many} shown
        </p>
      )}
      <div ref={gridRef} className={clsx('grid gap-6', gridClass)}>
        {visible.map((c, i) =>
          c.node ? (
            <div
              key={c.key}
              data-card-key={c.key}
              hidden={limited && i >= pageSize}
              className="h-full [&>*]:h-full"
              ref={(el) => {
                if (el && c.node && c.node.parentElement !== el) el.appendChild(c.node);
              }}
            />
          ) : (
            <div key={c.key} data-card-key={c.key} hidden={limited && i >= pageSize} className="h-full [&>*]:h-full" dangerouslySetInnerHTML={{ __html: c.html }} />
          ),
        )}
      </div>
      {limited && (
        <div className="pg-more">
          <button type="button" className="btn btn-outline" onClick={showAll}>
            Show all {visible.length} {itemLabel.many}
          </button>
        </div>
      )}
      {!visible.length && (
        <div className="empty-state rounded-2xl border border-dashed border-slate-200 bg-slate-50/60">
          <span className="empty-state-icon">
            <Search className="h-6 w-6" aria-hidden="true" />
          </span>
          <p className="mt-3 font-semibold text-brand-900">{emptyText}</p>
          <button
            type="button"
            className="btn btn-secondary btn-sm mt-4"
            onClick={() => {
              setQuery('');
              select(categories[0]?.key ?? 'all');
            }}
          >
            Show all {itemLabel.many}
          </button>
        </div>
      )}
    </div>
  );
}
