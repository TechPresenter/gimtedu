<?php
/**
 * 65 — Our Zones page: All India zone-wise office network (/office-network, office-network.php): its SEO record and its menu links
 * (main bar, before About, since 2026-12-14, footer "Institute" column before Contact Us). A link that still sits inside the
 * About dropdown (the place until 2026-12-14) is moved up once.
 * Idempotent and safe on a live database: adds only what is missing, so later admin edits of the SEO record or the menus
 * are kept. Fresh installs already get the same data from 05_cms_core.php and cms_menu_fallback().
 *
 *   php tools/seed.php 65_office_network
 */
return function (array $opts): void {
    $url = '/office-network';
    $added = [];

    db_transaction(function () use ($url, &$added) {
        $description = "GIMT Group of Institutes' zone-wise network on a map of India: open offices in Sector 62, Noida and New Town, Kolkata, and proposed offices in 31 states and UTs.";
        // the text until 2026-12-14 said that every office is proposed; a text changed by an admin is kept
        $old = "See GIMT Group of Institutes' proposed zone-wise office network on a map of India: six zonal offices, 31 state and UT offices, structure and roadmap.";
        foreach (['meta_description', 'og_description'] as $col) {
            if (db_exec("UPDATE seo_settings SET $col = ? WHERE entity_type = 'route' AND route = ? AND $col = ?", [$description, $url, $old])) {
                $added[] = 'new ' . str_replace('_', ' ', $col);
            }
        }
        if (!db_value("SELECT COUNT(*) FROM seo_settings WHERE entity_type = 'route' AND route = ?", [$url])) {
            db_insert('seo_settings', ['entity_type' => 'route', 'entity_id' => null, 'route' => $url,
                'meta_title' => 'GIMT Zones: All India Zone-Wise Office Network', 'meta_description' => $description,
                'meta_keywords' => 'GIMT zones, GIMT zonal offices, GIMT office network, GIMT Group of Institutes',
                'og_title' => 'Our Zones | GIMT Group of Institutes', 'og_description' => $description, 'og_image' => 'assets/images/og/gimt-share.jpg',
                'robots' => 'index,follow', 'include_in_sitemap' => 1, 'sitemap_priority' => 0.6, 'sitemap_changefreq' => 'monthly', 'updated_at' => date('Y-m-d H:i:s')]);
            $added[] = 'SEO record';
        }

        // Add the link after $after (or before $before, or at the end) among the items of one parent.
        $link = function (int $menuId, ?int $parentId, array $row, ?string $after, ?string $before) use ($url): bool {
            if (db_value('SELECT COUNT(*) FROM menu_items WHERE menu_id = ? AND url = ?', [$menuId, $url])) {
                return false;
            }
            $items = $parentId === null
                ? db_all('SELECT id, url FROM menu_items WHERE menu_id = ? AND parent_id IS NULL ORDER BY sort_order, id', [$menuId])
                : db_all('SELECT id, url FROM menu_items WHERE menu_id = ? AND parent_id = ? ORDER BY sort_order, id', [$menuId, $parentId]);
            if (!$items) {
                return false; // empty menu: the website shows the built-in links, which already include this page
            }
            $pos = count($items);
            foreach ($items as $i => $it) {
                if ($after !== null && $it['url'] === $after) {
                    $pos = $i + 1;
                    break;
                }
                if ($before !== null && $it['url'] === $before) {
                    $pos = $i;
                    break;
                }
            }
            $ids = array_column($items, 'id');
            array_splice($ids, $pos, 0, [(int) db_insert('menu_items', $row + ['menu_id' => $menuId, 'parent_id' => $parentId, 'title' => 'Our Zones', 'url' => $url, 'sort_order' => $pos + 1, 'status' => 'active'])]);
            foreach ($ids as $i => $id) {
                db_update('menu_items', ['sort_order' => $i + 1], 'id = ?', [(int) $id]);
            }
            return true;
        };
        foreach (db_all("SELECT id, location FROM menus WHERE location IN ('header', 'mobile', 'footer_quick')") as $menu) {
            $menuId = (int) $menu['id'];
            if ($menu['location'] === 'footer_quick') {
                $ok = $link($menuId, null, [], null, '/contact');
            } else {
                $about = (int) db_value("SELECT id FROM menu_items WHERE menu_id = ? AND parent_id IS NULL AND url = '/about' ORDER BY id LIMIT 1", [$menuId]);
                $ok = false;
                if ($about) {
                    db_delete('menu_items', 'menu_id = ? AND parent_id = ? AND url = ?', [$menuId, $about, $url]);
                    $ok = $link($menuId, null, ['icon' => 'map'], null, '/about');
                }
            }
            if ($ok) {
                $added[] = $menu['location'] . ' menu link';
            }
        }
    });

    require_once APP_ROOT . '/app/services/seo.php';
    seo_sitemap_cache_clear();
    if (PHP_SAPI === 'cli') {
        fwrite(STDOUT, '    ' . ($added ? 'added: ' . implode(', ', $added) : 'nothing to add') . "\n");
    }
};
