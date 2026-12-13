<?php
/**
 * 66 — Hostel page (/hostel, hostel.php): its SEO record, its link in the "Campus Life" menu and the acknowledgement email of
 * the interest form. The hostel is a proposal (owner, December 2026), so every text here says "Proposed".
 * Needs schema 58_hostel_life.sql. Idempotent and safe on a live database: adds only what is missing, so later admin edits are
 * kept. Fresh installs get the SEO record and the menu link from 05_cms_core.php and cms_menu_fallback().
 *
 *   php tools/seed.php 66_hostel_page
 */
return function (array $opts): void {
    $url = '/hostel';
    $added = [];

    db_transaction(function () use ($url, &$added) {
        if (!db_value("SELECT COUNT(*) FROM seo_settings WHERE entity_type = 'route' AND route = ?", [$url])) {
            $description = 'A hostel for GIMT students is proposed. See the current status, register your interest free of charge and check what to look at before you rent a room in Noida.';
            db_insert('seo_settings', ['entity_type' => 'route', 'entity_id' => null, 'route' => $url,
                'meta_title' => 'GIMT Hostel (Proposed) – Register Your Interest', 'meta_description' => $description,
                'meta_keywords' => 'GIMT hostel, GIMT Noida hostel, student accommodation Sector 18 Noida',
                'og_title' => 'GIMT Hostel (Proposed)', 'og_description' => $description, 'og_image' => 'assets/images/og/gimt-share.jpg',
                'robots' => 'index,follow', 'include_in_sitemap' => 1, 'sitemap_priority' => 0.6, 'sitemap_changefreq' => 'monthly', 'updated_at' => date('Y-m-d H:i:s')]);
            $added[] = 'SEO record';
        }

        if (!db_value("SELECT COUNT(*) FROM email_templates WHERE code = 'hostel_interest_received'")) {
            db_insert('email_templates', ['code' => 'hostel_interest_received', 'name' => 'Hostel interest registered', 'channel' => 'email', 'subject' => 'We have your hostel registration ({{reference}})',
                'body_html' => '<p>Dear {{name}},</p><p>Thank you for telling us that you are interested in the GIMT hostel. Your reference is <strong>{{reference}}</strong>.</p>'
                    . '<p>{{status_text}} This registration is not a booking, and you do not have to pay anything for it.</p>'
                    . '<p>We will contact you when there is confirmed news. You can see the current status at <a href="{{link}}">{{link}}</a>. To withdraw your registration, reply to this email.</p>',
                'variables' => 'name,reference,status_text,link', 'status' => 'active']);
            $added[] = 'email template';
        }

        // "Campus Life" dropdown: after "Student Life & Clubs"
        foreach (db_all("SELECT id, location FROM menus WHERE location IN ('header', 'mobile')") as $menu) {
            $menuId = (int) $menu['id'];
            if (db_value('SELECT COUNT(*) FROM menu_items WHERE menu_id = ? AND url = ?', [$menuId, $url])) {
                continue;
            }
            $parent = (int) db_value("SELECT id FROM menu_items WHERE menu_id = ? AND parent_id IS NULL AND url = '/campus' ORDER BY id LIMIT 1", [$menuId]);
            $items = $parent ? db_all('SELECT id, url FROM menu_items WHERE menu_id = ? AND parent_id = ? ORDER BY sort_order, id', [$menuId, $parent]) : [];
            if (!$items) {
                continue; // empty menu: the website shows the built-in links, which already include this page
            }
            $pos = count($items);
            foreach ($items as $i => $it) {
                if ($it['url'] === '/campus-life') {
                    $pos = $i + 1;
                    break;
                }
            }
            $ids = array_column($items, 'id');
            array_splice($ids, $pos, 0, [(int) db_insert('menu_items', ['menu_id' => $menuId, 'parent_id' => $parent, 'title' => 'Hostel (Proposed)', 'url' => $url, 'icon' => 'bed-double',
                'description' => 'Plans and interest registration', 'sort_order' => $pos + 1, 'status' => 'active'])]);
            foreach ($ids as $i => $id) {
                db_update('menu_items', ['sort_order' => $i + 1], 'id = ?', [(int) $id]);
            }
            $added[] = $menu['location'] . ' menu link';
        }
    });

    require_once APP_ROOT . '/app/services/seo.php';
    seo_sitemap_cache_clear();
    if (PHP_SAPI === 'cli') {
        fwrite(STDOUT, '    ' . ($added ? 'added: ' . implode(', ', $added) : 'nothing to add') . "\n");
    }
};
