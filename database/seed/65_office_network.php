<?php
/**
 * 65 — All India Office Network page (/office-network, office-network.php): its SEO record and its menu links
 * (header "About" dropdown after Vision & Mission, footer "Institute" column before Contact Us).
 * Idempotent and safe on a live database: adds only what is missing, so later admin edits of the SEO record or the menus
 * are kept. Fresh installs already get the same data from 05_cms_core.php and cms_menu_fallback().
 *
 *   php tools/seed.php 65_office_network
 */
return function (array $opts): void {
    $url = '/office-network';
    $added = [];

    db_transaction(function () use ($url, &$added) {
        if (!db_value("SELECT COUNT(*) FROM seo_settings WHERE entity_type = 'route' AND route = ?", [$url])) {
            $description = "Explore GIMT Group of Institutes' proposed All India office network, including six zonal headquarters, state offices and regional expansion plans.";
            db_insert('seo_settings', ['entity_type' => 'route', 'entity_id' => null, 'route' => $url,
                'meta_title' => 'GIMT All India Offices – National & Zonal Office Network', 'meta_description' => $description,
                'meta_keywords' => 'GIMT office network, GIMT zonal offices, GIMT state offices, GIMT Group of Institutes',
                'og_title' => 'All India Office Network | GIMT Group of Institutes', 'og_description' => $description, 'og_image' => 'assets/images/og/gimt-share.jpg',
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
            array_splice($ids, $pos, 0, [(int) db_insert('menu_items', $row + ['menu_id' => $menuId, 'parent_id' => $parentId, 'title' => 'Office Network', 'url' => $url, 'sort_order' => $pos + 1, 'status' => 'active'])]);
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
                $ok = $about && $link($menuId, $about, ['icon' => 'network', 'description' => 'Proposed offices across India'], '/vision-mission', '/contact');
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
