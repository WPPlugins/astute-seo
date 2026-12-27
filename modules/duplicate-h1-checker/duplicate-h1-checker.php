<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// === Activation & DB Setup ===
// Removed activation and deactivation hooks. Table creation and cron scheduling will be handled centrally.

// === Cron Job Handler ===
add_action('astute_duplicate_h1_cron', 'astseo_run_duplicate_h1_scan');

function astseo_clear_duplicate_h1_cache() {
    global $wpdb;
    $table = $wpdb->prefix . 'astute_duplicate_h1s';
    
    // Clear all cache entries related to duplicate H1s
    wp_cache_delete('astute_duplicate_h1s_duplicates', 'astute_seo_toolkit');

    // Bump version to invalidate all item caches without querying
    $version = (int) wp_cache_get('astute_duplicate_h1s_version', 'astute_seo_toolkit');
    wp_cache_set('astute_duplicate_h1s_version', $version + 1, 'astute_seo_toolkit', 0);
}

/**
 * Run duplicate H1 scan
 * 
 * Note: Direct database queries are used here for performance reasons.
 * The custom table structure and complex grouping operations require direct SQL.
 * We've implemented caching to mitigate performance concerns and cache invalidation
 * to ensure data consistency.
 */
function astseo_run_duplicate_h1_scan() {
    global $wpdb;
    $table = $wpdb->prefix . 'astute_duplicate_h1s';
    $batch_size = 50;
    $offset = (int) get_option('astute_duplicate_h1_offset', 0);
    $total = (int) get_option('astute_duplicate_h1_total', 0);

    if ($offset === 0) {
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- TRUNCATE on custom table; $table is safe from $wpdb->prefix
        $wpdb->query("TRUNCATE TABLE `{$table}`");
        
        // Count all published posts from all public post types (same as heading analyzer)
        $post_types = get_post_types(['public' => true], 'names');
        $total = 0;
        foreach ($post_types as $post_type) {
            $count = wp_count_posts($post_type);
            $total += (int) $count->publish;
        }
        update_option('astute_duplicate_h1_total', $total);
    }

    // Get all public post types (same as heading analyzer)
    $post_types = get_post_types(['public' => true], 'names');
    
    $posts = get_posts([
        'post_type'   => $post_types,
        'post_status' => 'publish',
        'numberposts' => $batch_size,
        'offset'      => $offset,
        'fields'      => 'all'
    ]);

    foreach ($posts as $post) {
        preg_match_all('/<h1[^>]*>(.*?)<\/h1>/i', $post->post_content, $matches);
        foreach ($matches[1] as $h1) {
            $text = trim(wp_strip_all_tags($h1));
            if (!empty($text)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom table, no caching applicable
                $wpdb->insert($table, [
                    'h1_text' => $text,
                    'type' => 'post',
                    'ref_id' => $post->ID,
                    'title' => $post->post_title,
                    'url' => get_permalink($post->ID),
                    'edit_url' => get_edit_post_link($post->ID),
                ]);
                
                // Clear cache when new data is inserted
                astseo_clear_duplicate_h1_cache();
            }
        }
    }

    if ($offset === 0) {
        $taxonomies = get_taxonomies([], 'names');
        foreach ($taxonomies as $taxonomy) {
            $terms = get_terms(['taxonomy' => $taxonomy, 'hide_empty' => false]);
            foreach ($terms as $term) {
                preg_match_all('/<h1[^>]*>(.*?)<\/h1>/i', $term->description, $matches);
                foreach ($matches[1] as $h1) {
                    $text = trim(wp_strip_all_tags($h1));
                    if (!empty($text)) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom table, no caching applicable
                        $wpdb->insert($table, [
                            'h1_text' => $text,
                            'type' => 'term',
                            'ref_id' => $term->term_id,
                            'taxonomy' => $taxonomy,
                            'title' => $term->name,
                            'url' => get_term_link($term),
                            'edit_url' => get_edit_term_link($term->term_id, $taxonomy),
                        ]);
                        
                        // Clear cache when new data is inserted
                        astseo_clear_duplicate_h1_cache();
                    }
                }
            }
        }
    }

    if (count($posts) < $batch_size) {
        // Cleanup non-duplicate H1s
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $table is safe from $wpdb->prefix; subquery uses no user input
        $wpdb->query("DELETE FROM `{$table}` WHERE h1_text IN (
            SELECT h1_text FROM (
                SELECT h1_text FROM `{$table}` GROUP BY h1_text HAVING COUNT(*) = 1
            ) AS singles
        )");
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        update_option('astute_duplicate_h1_offset', 0);
        
        // Clear cache after cleanup
        astseo_clear_duplicate_h1_cache();
    } else {
        update_option('astute_duplicate_h1_offset', $offset + $batch_size);
    }

    update_option('astute_duplicate_h1_last_run', current_time('mysql'));
}

/**
 * Render duplicate H1s admin page
 * 
 * Note: Direct database queries are used for complex grouping operations
 * on the custom table. We've implemented caching to improve performance
 * and cache invalidation to ensure data freshness.
 */
function astseo_render_duplicate_h1s_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
    }

    global $wpdb;
    $table = $wpdb->prefix . 'astute_duplicate_h1s';
    $offset = (int) get_option('astute_duplicate_h1_offset', 0);
    
    // Count all published posts from all public post types (same as heading analyzer)
    $post_types = get_post_types(['public' => true], 'names');
    $total = 0;
    foreach ($post_types as $post_type) {
        $count = wp_count_posts($post_type);
        $total += (int) $count->publish;
    }
    
    $last_run = get_option('astute_duplicate_h1_last_run', 'Never');
    
    // Calculate progress the same way as heading analyzer
    $scanned = ($offset === 0 && $total > 0) ? $total : $offset;
    $progress = ($total > 0) ? round(($scanned / $total) * 100) : 0;

    // Start HTML output
    echo '<div class="wrap">';
    echo '<h1>' . esc_html__('Duplicate H1 Tags', 'astute-seo') . '</h1>';
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status param set by wp_redirect after admin_post handler; no data is modified
    if (isset($_GET['scan']) && $_GET['scan'] === 'running') {
        echo '<div class="notice notice-info"><p>Scan in progress... please wait. This page will refresh until the scan is complete.</p></div>';
        echo '<meta http-equiv="refresh" content="20;url=' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=astute_manual_duplicate_h1_scan'), 'astute_manual_duplicate_h1_scan')) . '">';
    }
    
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status param set by wp_redirect after admin_post handler; no data is modified
    if (isset($_GET['scan']) && $_GET['scan'] === 'done') {
        echo '<div class="notice notice-success"><p>Scan completed successfully!</p></div>';
    }

    // Format Last Scan
    if ($last_run && $last_run !== 'Never') {
        $last_run_timestamp = strtotime($last_run);
        $last_run_display = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            $last_run_timestamp
        );
    } else {
        $last_run_display = __('Never', 'astute-seo');
    }

    // Next Scheduled Run
    $next_run = wp_next_scheduled('astute_duplicate_h1_cron');
    if ($next_run) {
        $next_run_local = gmdate('Y-m-d H:i:s', $next_run);
        $next_run_display = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            strtotime($next_run_local)
        );
        
        $tz_string = get_option('timezone_string');
        $gmt_offset = get_option('gmt_offset');
        $tz_display = $tz_string ? $tz_string : 'UTC ' . ($gmt_offset >= 0 ? '+' : '') . $gmt_offset;
        $next_run_display .= ' (' . esc_html($tz_display) . ')';
    } else {
        $next_run_display = __('Not scheduled', 'astute-seo');
    }

    echo '<p><strong>' . esc_html__('Last Scan:', 'astute-seo') . '</strong> ' . esc_html($last_run_display) . '</p>';
    echo '<p><strong>' . esc_html__('Next Scheduled Run:', 'astute-seo') . '</strong> ' . esc_html($next_run_display) . '</p>';

    // Display post types being scanned (same as heading analyzer)
    $post_types = get_post_types(['public' => true], 'names');
    $post_type_labels = [];
    foreach ($post_types as $post_type) {
        $post_type_obj = get_post_type_object($post_type);
        if ($post_type_obj) {
            $count = wp_count_posts($post_type);
            if ($count->publish > 0) {
                $post_type_labels[] = $post_type_obj->label . ' (' . $count->publish . ')';
            }
        }
    }
    
    echo "<p><strong>" . esc_html__('Scanning Post Types:', 'astute-seo') . "</strong> " . esc_html(implode(', ', $post_type_labels)) . "</p>";
    echo "<p><strong>" . esc_html__('Progress:', 'astute-seo') . "</strong> " . esc_html($scanned) . " / " . esc_html($total) . " " . esc_html__('posts', 'astute-seo') . " (" . esc_html($progress) . "%)</p>";
    echo '<p><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=astute_manual_duplicate_h1_scan'), 'astute_manual_duplicate_h1_scan')) . '" class="button button-primary">' . esc_html__('Run Scan Now', 'astute-seo') . '</a></p>';

    if ($offset > 0) {
        echo '<p>' . esc_html__('Scan in progress... refresh later for results.', 'astute-seo') . '</p>';
        echo '</div>';
        return;
    }

    // Check cache first
    $version = (int) wp_cache_get('astute_duplicate_h1s_version', 'astute_seo_toolkit');
    $duplicates = wp_cache_get('astute_duplicate_h1s_duplicates', 'astute_seo_toolkit');
    
    if ($duplicates === false) {
        $duplicates_sql = "
            SELECT h1_text, COUNT(*) as count
            FROM {$table}
            GROUP BY h1_text
            HAVING count > 1
            ORDER BY count DESC
        ";
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery -- query inside cache-miss block; $table is safe from $wpdb->prefix
        $duplicates = $wpdb->get_results($duplicates_sql);
        
        // Cache for 1 hour
        wp_cache_set('astute_duplicate_h1s_duplicates', $duplicates, 'astute_seo_toolkit', HOUR_IN_SECONDS);
    }

    if (empty($duplicates)) {
        echo '<p>' . esc_html__('No duplicate H1 tags found.', 'astute-seo') . '</p>';
    } else {
        echo '<h2>' . esc_html__('Found Duplicate H1 Tags', 'astute-seo') . '</h2>';
        
        foreach ($duplicates as $row) {
            echo '<h3 style="margin-top:30px; color: #dc3232;">' . esc_html__('H1:', 'astute-seo') . ' "' . esc_html($row->h1_text) . '" (' . intval($row->count) . ' ' . esc_html__('uses', 'astute-seo') . ')</h3>';
            
            // Check cache for individual items
            $cache_key = 'astute_duplicate_h1s_items_' . md5($row->h1_text) . '_' . $version;
            $items = wp_cache_get($cache_key, 'astute_seo_toolkit');
            
            if ($items === false) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- query inside cache-miss block; $table is safe from $wpdb->prefix
                $items = $wpdb->get_results($wpdb->prepare(
                    "SELECT * FROM `{$table}` WHERE h1_text = %s ORDER BY type, title",
                    $row->h1_text
                ));
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                
                // Cache for 30 minutes
                wp_cache_set($cache_key, $items, 'astute_seo_toolkit', 30 * MINUTE_IN_SECONDS);
            }

            echo '<table class="widefat fixed striped" style="margin-bottom: 20px;">';
            echo '<thead><tr><th>' . esc_html__('Title', 'astute-seo') . '</th><th>' . esc_html__('Type', 'astute-seo') . '</th><th>' . esc_html__('Actions', 'astute-seo') . '</th></tr></thead>';
            echo '<tbody>';
            
            foreach ($items as $item) {
                $type_label = ($item->type === 'post') ? __('Post', 'astute-seo') : __('Term', 'astute-seo');
                if ($item->type === 'term' && !empty($item->taxonomy)) {
                    $taxonomy_obj = get_taxonomy($item->taxonomy);
                    $type_label = $taxonomy_obj ? $taxonomy_obj->label : $item->taxonomy;
                }
                
                echo '<tr>';
                echo '<td><a href="' . esc_url($item->url) . '" target="_blank">' . esc_html($item->title) . '</a></td>';
                echo '<td>' . esc_html($type_label) . '</td>';
                echo '<td><a href="' . esc_url($item->edit_url) . '" target="_blank" class="button button-small">' . esc_html__('Edit', 'astute-seo') . '</a></td>';
                echo '</tr>';
            }
            
            echo '</tbody></table>';
        }
    }

    echo '</div>'; // Close wrap div
}

// Manual scan action handler
add_action('admin_post_astute_manual_duplicate_h1_scan', function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions.', 'astute-seo'));
    }
    check_admin_referer('astute_manual_duplicate_h1_scan');
    astseo_run_duplicate_h1_scan(); // process one batch

    $offset = (int) get_option('astute_duplicate_h1_offset', 0);
    
    // Count all published posts from all public post types (same as heading analyzer)
    $post_types = get_post_types(['public' => true], 'names');
    $total = 0;
    foreach ($post_types as $post_type) {
        $count = wp_count_posts($post_type);
        $total += (int) $count->publish;
    }

    if ($offset > 0) {
        // More posts left → keep scanning
        wp_redirect(admin_url('admin.php?page=astute-duplicate-h1s&scan=running'));
    } else {
        // Finished
        wp_redirect(admin_url('admin.php?page=astute-duplicate-h1s&scan=done'));
    }
    exit;
});
