<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// === Activation and Deactivation ===
// Removed activation and deactivation hooks. Setup and cleanup will be handled centrally.

// === Cron Scheduling and Logic ===
add_action('astute_heading_scan_cron', 'astseo_heading_scan_posts');

// Register custom cron schedules
add_filter('cron_schedules', function ($schedules) {
    $schedules['every5minutes'] = [
        'interval' => 300, // 5 * 60
        'display'  => __('Every 5 Minutes', 'astute-seo')
    ];
    $schedules['every15minutes'] = [
        'interval' => 900, // 15 * 60
        'display'  => __('Every 15 Minutes', 'astute-seo')
    ];
    $schedules['every30minutes'] = [
        'interval' => 1800,
        'display'  => __('Every 30 Minutes', 'astute-seo')
    ];
    $schedules['weekly'] = [
        'interval' => 604800,
        'display'  => __('Once Weekly', 'astute-seo')
    ];
    return $schedules;
});


function astseo_heading_scan_posts() {
    global $wpdb;
    $limit = (int) get_option('astute_heading_batch_size', 50);
    $offset = (int) get_option('astute_heading_scan_offset', 0);
    $cache_group = 'astute_heading_issues';
    $cache_key_all = 'astute_heading_issues_all';

    // Get all public post types
    $post_types = get_post_types(['public' => true], 'names');
    
    $posts = get_posts([
        'post_type'      => $post_types,
        'post_status'    => 'publish',
        'numberposts'    => $limit,
        'offset'         => $offset,
        'fields'         => 'ids',
        'orderby'        => 'ID',
        'order'          => 'ASC',
    ]);

    if ($offset === 0) {
        $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}astute_heading_issues"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table reset required for scan; runs infrequently
        wp_cache_delete($cache_key_all, $cache_group);
    }

    $issues_inserted = false;

    foreach ($posts as $post_id) {
        $content = get_post_field('post_content', $post_id);
        $issues = [];

        preg_match_all('/<h1\b[^>]*>(.*?)<\/h1>/i', $content, $h1_matches);
        if (count($h1_matches[0]) > 1) {
            $issues[] = 'Multiple H1 tags';
        }

        preg_match_all('/<h([1-6])\b[^>]*>/', $content, $matches);
        $prev = 0;
        foreach ($matches[1] as $level) {
            $level = (int) $level;
            if ($prev > 0 && $level > $prev + 1) {
                $issues[] = "Heading jump from H$prev to H$level";
                break;
            }
            $prev = $level;
        }

        foreach ($issues as $issue) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- write to custom table, no caching applicable
            $wpdb->insert($wpdb->prefix . 'astute_heading_issues', [
                'post_id' => $post_id,
                'issue'   => $issue,
            ]);
            $issues_inserted = true;
        }
    }

    if ($issues_inserted) {
        wp_cache_delete($cache_key_all, $cache_group);
    }

    update_option('astute_heading_last_run', current_time('mysql'));

    if (count($posts) < $limit) {
        update_option('astute_heading_scan_offset', 0);
    } else {
        update_option('astute_heading_scan_offset', $offset + $limit);
    }
}

function astseo_reschedule_heading_cron() {
    wp_clear_scheduled_hook('astute_heading_scan_cron');

    $interval = get_option('astute_heading_scan_interval', 'hourly');
    $schedules = wp_get_schedules();

    if (!isset($schedules[$interval])) {
        $interval = 'hourly'; // fallback
    }

    // Schedule starting from *next* interval, not "now"
    $start = time() + $schedules[$interval]['interval'];

    wp_schedule_event($start, $interval, 'astute_heading_scan_cron');
}

function astseo_heading_issues_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
    }

    global $wpdb;
    $table = $wpdb->prefix . 'astute_heading_issues';
    $cache_group = 'astute_heading_issues';
    $cache_key_all = 'astute_heading_issues_all';
    $results = wp_cache_get($cache_key_all, $cache_group);
    if ($results === false) {
        $results_sql = "SELECT * FROM {$table} ORDER BY found_at DESC";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reading from custom module table; cached for performance and uses static table name
        $results = $wpdb->get_results($results_sql);
        wp_cache_set($cache_key_all, $results, $cache_group, MINUTE_IN_SECONDS);
    }

    $offset   = (int) get_option('astute_heading_scan_offset', 0);
    
    // Count all published posts from all public post types
    $post_types = get_post_types(['public' => true], 'names');
    $total = 0;
    foreach ($post_types as $post_type) {
        $count = wp_count_posts($post_type);
        $total += (int) $count->publish;
    }
    
    $last_run = get_option('astute_heading_last_run', 'Never');

    $scanned  = ($offset === 0 && $total > 0) ? $total : $offset;
    $progress = ($total > 0) ? round(($scanned / $total) * 100) : 0;

    // Start HTML output
    echo '<div class="wrap">';
    echo '<h1>' . esc_html__('Heading Issues', 'astute-seo') . '</h1>';

    $scan_status = isset($_GET['scan']) ? sanitize_text_field(wp_unslash($_GET['scan'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status param set by wp_redirect after admin_post handler

    if ($scan_status === 'running') {
        echo '<div class="notice notice-info"><p>Scan in progress... please wait. This page will refresh until the scan is complete.</p></div>';
        echo '<meta http-equiv="refresh" content="20;url=' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=astute_manual_heading_scan'), 'astute_manual_heading_scan')) . '">';
    }
    
    if ($scan_status === 'done') {
        echo '<div class="notice notice-success"><p>Scan completed successfully!</p></div>';
    }
    // Format Last Scan
    if ($last_run && $last_run !== 'Never') {
        $last_run_timestamp = strtotime($last_run); // stored in WP local time
        $last_run_display = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            $last_run_timestamp
        );
    } else {
        $last_run_display = __('Never', 'astute-seo');
    }

    // Next Scheduled Run (GMT → local handled by date_i18n)
    $next_run = wp_next_scheduled('astute_heading_scan_cron');

    // Format Last Run
    if (!empty($last_run) && $last_run !== 'Never') {
        $last_run_timestamp = strtotime($last_run);
        $last_run_display   = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            $last_run_timestamp
        );
    } else {
        $last_run_display = __('Never', 'astute-seo');
    }

    // Format Next Run
    if ($next_run) {
        // Convert GMT timestamp to local timestamp
        $next_run_local   = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_run ) );
        $next_run_display = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            strtotime($next_run_local)
        );

        $tz_string  = get_option('timezone_string');
        $gmt_offset = get_option('gmt_offset');
        $tz_display = $tz_string ? $tz_string : 'UTC ' . ($gmt_offset >= 0 ? '+' : '') . $gmt_offset;

        $last_run_display .= ' (' . esc_html($tz_display) . ')';
        $next_run_display .= ' (' . esc_html($tz_display) . ')';
    } else {
        $next_run_display = __('Not scheduled', 'astute-seo');
    }

    // Output
    echo '<p><strong>' . esc_html__('Last Scan:', 'astute-seo') . '</strong> ' . esc_html($last_run_display) . '</p>';
    echo '<p><strong>' . esc_html__('Next Scheduled Run:', 'astute-seo') . '</strong> ' . esc_html($next_run_display) . '</p>';

    // Display post types being scanned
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
    
    echo '<p><strong>' . esc_html__('Scanning Post Types:', 'astute-seo') . '</strong> ' . implode(', ', array_map('esc_html', $post_type_labels)) . '</p>';
    echo '<p><strong>' . esc_html__('Progress:', 'astute-seo') . '</strong> ' . esc_html($scanned) . ' / ' . esc_html($total) . ' ' . esc_html__('posts', 'astute-seo') . ' (' . esc_html($progress) . '%)</p>';
    echo '<p><a href="' . esc_url(wp_nonce_url(admin_url('admin-post.php?action=astute_manual_heading_scan'), 'astute_manual_heading_scan')) . '" class="button button-primary">' . esc_html__('Run Scan Now', 'astute-seo') . '</a></p>';

    if (empty($results)) {
        echo '<p>' . esc_html__('No heading issues found in the last scan.', 'astute-seo') . '</p>';
    } else {
        echo '<h2>' . esc_html__('Found Issues', 'astute-seo') . '</h2>';
        echo '<table class="widefat fixed striped"><thead><tr><th>' . esc_html__('Post', 'astute-seo') . '</th><th>' . esc_html__('Type', 'astute-seo') . '</th><th>' . esc_html__('Issue', 'astute-seo') . '</th><th>' . esc_html__('Time Found', 'astute-seo') . '</th></tr></thead><tbody>';
        foreach ($results as $row) {
            $title = get_the_title($row->post_id);
            $link  = get_permalink($row->post_id);
            $post_type = get_post_type($row->post_id);
            $post_type_obj = get_post_type_object($post_type);
            $post_type_label = $post_type_obj ? $post_type_obj->label : $post_type;
            
            echo '<tr><td><a href="' . esc_url($link) . '" target="_blank">' . esc_html($title) . '</a></td>';
            echo '<td>' . esc_html($post_type_label) . '</td>';
            echo '<td>' . esc_html($row->issue) . '</td>';
            echo '<td>' . esc_html($row->found_at) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
    
    echo '</div>'; // Close wrap div
}

add_action('admin_post_astute_manual_heading_scan', function () {
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions.', 'astute-seo'));
    }
    check_admin_referer('astute_manual_heading_scan');
    astseo_heading_scan_posts(); // process one batch

    $offset = (int) get_option('astute_heading_scan_offset', 0);
    
    // Count all published posts from all public post types
    $post_types = get_post_types(['public' => true], 'names');
    $total = 0;
    foreach ($post_types as $post_type) {
        $count = wp_count_posts($post_type);
        $total += (int) $count->publish;
    }

    if ($offset > 0) {
        // More posts left → keep scanning
        wp_redirect(admin_url('admin.php?page=astute-heading-issues&scan=running'));
    } else {
        // Finished
        wp_redirect(admin_url('admin.php?page=astute-heading-issues&scan=done'));
    }
    exit;
});


function astseo_heading_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
    }

    if (isset($_POST['submit'])) {
        check_admin_referer('astute_heading_settings');
        $batch_size = isset($_POST['batch_size']) ? intval(wp_unslash($_POST['batch_size'])) : 50;
        $scan_interval = isset($_POST['scan_interval']) ? sanitize_text_field(wp_unslash($_POST['scan_interval'])) : 'hourly';
        update_option('astute_heading_batch_size', $batch_size);
        update_option('astute_heading_scan_interval', $scan_interval);
        astseo_reschedule_heading_cron();
        echo '<div class="updated"><p>' . esc_html__('Settings saved and cron rescheduled.', 'astute-seo') . '</p></div>';
    }

    $batch    = get_option('astute_heading_batch_size', 50);
    $interval = get_option('astute_heading_scan_interval', 'hourly');
    $next_run = wp_next_scheduled('astute_heading_scan_cron');

    echo '<div class="wrap"><h1>' . esc_html__('Heading Analyzer Settings', 'astute-seo') . '</h1>';
    echo '<form method="post">';
    wp_nonce_field('astute_heading_settings');

    echo '<table class="form-table">';

    // Batch size
    echo '<tr><th scope="row">' . esc_html__('Batch Size', 'astute-seo') . '</th><td>';
    echo '<input type="number" name="batch_size" value="' . esc_attr($batch) . '" min="1" max="500" />';
    echo '<p class="description">' . esc_html__('Number of posts scanned per cron run', 'astute-seo') . '</p>';
    echo '</td></tr>';

    // Interval
    echo '<tr><th scope="row">' . esc_html__('Scan Interval', 'astute-seo') . '</th><td><select name="scan_interval">';
    $available_intervals = [
        'every5minutes'   => __('Every 5 Minutes', 'astute-seo'),
        'every15minutes'  => __('Every 15 Minutes', 'astute-seo'),
        'every30minutes'  => __('Every 30 Minutes', 'astute-seo'),
        'hourly'          => __('Hourly', 'astute-seo'),
        'twicedaily'      => __('Twice Daily', 'astute-seo'),
        'daily'           => __('Daily', 'astute-seo'),
        'weekly'          => __('Weekly', 'astute-seo'),
    ];
    foreach ($available_intervals as $val => $label) {
        echo '<option value="' . esc_attr($val) . '"' . selected($interval, $val, false) . '>' . esc_html($label) . '</option>';
    }
    echo '</select><p class="description">' . esc_html__('How often the scan should run', 'astute-seo') . '</p></td></tr>';

    echo '</table>'; // ✅ close table before button

    // Save button
    submit_button(esc_html__('Save Settings', 'astute-seo'));

    echo '</form>';

    if ($next_run) {
        // Convert GMT timestamp to local timestamp
        $next_run_local = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $next_run ) );

        $tz_string  = get_option('timezone_string');
        $gmt_offset = get_option('gmt_offset');
        $tz_display = $tz_string ? $tz_string : 'UTC ' . ($gmt_offset >= 0 ? '+' : '') . $gmt_offset;

        echo '<div style="margin-top:15px;"><strong>' . esc_html__('Next Scheduled Run:', 'astute-seo') . '</strong> ' .
            esc_html( date_i18n( get_option('date_format') . ' ' . get_option('time_format'), strtotime($next_run_local) ) ) .
            ' <em>(' . esc_html($tz_display) . ')</em></div>';
    } else {
        echo '<div style="margin-top:15px;"><strong>' . esc_html__('Next Scheduled Run:', 'astute-seo') . '</strong> ' .
            esc_html__('Not scheduled', 'astute-seo') . '</div>';
    }



        echo '</div>'; // wrap
}
