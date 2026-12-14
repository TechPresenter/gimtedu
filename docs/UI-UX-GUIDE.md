# GIMT website — UI/UX guide (Design v3.1 "Refined")

The public website keeps its own identity: indigo `#414E90` + orange-red `#D03E16`, Nunito Sans headings, Inter text,
white and warm light sections, dark ink bands. Version 3.1 does not change that identity. It makes it calmer, clearer
and more consistent. Everything here applies to the public pages only (not the admin panel and not printed documents).

Code: `assets/css/src/refine.css` (the v3.1 layer, loaded after `style.css` by `tools/build-css.sh`), tokens in
`tailwind.config.cjs`, helpers in `includes/components.php` and `includes/config.php`.

## 1. Principles

1. **One message per section.** A heading, a short lead if needed, one kind of content, at most one action.
2. **Say it once.** If two sections of a page make the same point, merge them.
3. **Order by task.** What the visitor came for is first: programs, fees, dates, steps, contact.
4. **Honest content.** Planned things are labelled "Proposed". No numbers, claims, captions or photos that say more than
   we know. An empty list is hidden on landing pages and explained in one line on its own page.
5. **Quiet decoration.** No scribbles, stickers, blobs, glow, gradient text, glass, tilt or floating shapes.
   Exceptions the owner asked for (14 Dec 2026): the home hero slider (colour themes, rings, floating labels), the number
   cards under it and the zone map. Keep them to these three places; every movement has a pause button or plays once.

## 2. Colour

| Use | Colour | Class |
|---|---|---|
| Headings, links in the menu, secondary buttons | Indigo | `text-brand-900`, `bg-brand-900` |
| Apply / Register / Submit — nothing else is a filled orange button | Orange-red | `btn btn-accent`, `button_link(…, 'apply')` |
| Small accents: eyebrow, text links, one key word of a heading | Orange-red text | `text-accent-700`, `.hl` |
| Body text | Grey `#4A5568` | `text-slate-600` |
| Page backgrounds | White, `bg-warm-50`, `bg-warm` | alternate; never two dark bands in a row |
| Dark bands | Ink | `section-ink`, at most two per page plus the footer |
| Header bars | Logo blue `#001878` + gold | `refine-header.css` only (section 10) |
| Footer | Teal + six accent colours | `refine-footer.css` only (section 10) |
| Warning / proposed label | Amber tint | `.status-note` |
| WhatsApp | Green | WhatsApp only |

Colour never carries meaning alone (add text), and icon tiles use one neutral tint, not a rainbow (the footer is the one
exception, by the owner's decision).

## 3. Type

| Element | Size |
|---|---|
| Page title (h1) | 32 → 52 px, `page-hero-title` |
| Section title (h2) | 26 → 38 px, `section-title` (through `section_heading()`) |
| Card title (h3) | 17–20 px bold |
| Body | 16–17 px, line height 1.6–1.7, at most about 75 characters per line |
| Supporting text | 14–15 px |
| Smallest text allowed | 13 px (12.5 px inside small labels) |

Sentence case for headings. No all-caps except the small eyebrow. One h1 per page, then h2, then h3 — no gaps.

## 4. Space and shape

- Sections: 56 / 64 / 80 px top and bottom (phone / tablet / desktop). Use `section` or `section-tight`; do not invent
  other values. Two sections with the same background share one gap.
- Grid gaps: 16, 24 or 32 px. Cards in a row have the same height and aligned titles and buttons.
- No orphans: 4 items → 4 or 2 × 2, 6 items → 3 × 2, 5 items → a list or 5 columns.
- Corners: controls 10 px (`rounded-xl`), cards and photos 14 px (`rounded-2xl`), large panels 18 px (`rounded-3xl`).
  Full circles only for avatars and round markers. Buttons and filters are not pills.
- Borders (`border-warm-2`) separate things; shadows appear only on hover and on things that float (menu, dialog).
- Not everything is a card. Prefer rows with dividers, plain lists and tables for facts.

## 5. Components

- **Buttons:** one filled orange button per view. Others: indigo (`explore`), outline (`brochure`) or a text link
  (`link-arrow`). At least 44 px high. The label says what happens ("Apply for admission", "Download brochure").
  The same label always does the same thing.
- **Page hero:** breadcrumb, title, one line, short text, up to two buttons, one photo. Up to four short facts.
- **Facts:** `statline`, `facts` (label / value rows), `dir-table` (tables; `is-stack` turns rows into blocks on phones).
- **Steps and phases:** `progress_steps()` for a process, `htimeline` for phases. One colour for all steps.
- **Lists:** `linklist` (links with a short text), `numlist` (numbered only when the order matters), `check_list()`.
- **Forms:** a visible label above every field, `*` on required fields, 48 px inputs, 16 px text, error text under the
  field, a short note about what happens next. Ask only for what is needed.
- **Accordions:** one column, 16 px question, closed by default, the whole row is clickable.
- **Photos:** real and relevant; the caption describes the photo or is left out; alt text describes what is visible.
- **Chat, WhatsApp, call:** one contact rail on desktop, one bottom bar on phones.

## 6. Phones (360–430 px)

- The first screen shows the title and the main action; a form on a landing page starts within two screens.
- Long lists start short (6–8 items) with "Show all", or become compact rows.
- Three or more stacked panels become accordions.
- No sideways scrolling of the page. Filter chips scroll in one row.
- Touch targets at least 44 px; nothing important is hidden behind the bottom bar.

## 7. Motion

Colour changes and fades of 150–250 ms. No parallax, tilt, shine, pulsing buttons, automatic sliders or counting numbers.
Everything stands still with "reduce motion" switched on.

## 8. Accessibility

Text contrast at least 4.5 : 1 (3 : 1 for large text). Visible focus ring on every control. Menus, tabs, accordions and
dialogs work with the keyboard. Icons next to text are hidden from screen readers; icon-only buttons have a label.

## 9. Checklist before a page is ready

1. Would a visitor know in five seconds what this page is for and what to do next?
2. Is there only one main button in view? Is anything said twice?
3. Are edges aligned, rows complete and gaps on the scale?
4. Is every sentence true today? Are planned things marked "Proposed"?
5. 390 px: no sideways scroll, nothing cut, page not longer than needed.
6. Keyboard, focus ring, labels, alt text, one h1, no console errors.
7. Light and dark theme both readable.

## 10. Header and footer (owner decisions, 13 December 2026)

The two bars around the page are livelier than the content between them. These colours stay there; do not copy them into
page sections.

- **Header:** logo blue `#001878` and gold `#F2CB57`. Top bar with contact buttons, main bar with pill-shaped links, second
  bar with icon links. White text on the blue is at least 4.5:1. The bars are 88 rem wide from 1360 px so that all menu
  items fit; the campaign header uses the page column.
- **Footer:** teal background (`#05504D` → `#022527`). One accent per part: sky = Institute, violet = Programs, orange =
  Admissions, green = Student Corner, pink = Contact, gold = brand. Accent text only on the darker lower half or for icons.
- Social icons appear by themselves when a real profile address is saved in the settings (not just `https://facebook.com/`).
- The zone map is the third colourful place (owner decision, 14 December 2026): six bright zone colours and motion with a
  pause button. Keep other sections calm.
- No certificate, approval or ranking badge in either bar without a document that proves it.
