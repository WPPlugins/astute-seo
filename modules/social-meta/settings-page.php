<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly
}

if (!function_exists('astseo_social_meta_render_settings')) {
    function astseo_social_meta_render_settings() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'astute-seo' ) );
        }

        // Handle form submission
        $social_nonce = isset($_POST['astute_social_media_settings_nonce']) ? sanitize_text_field(wp_unslash($_POST['astute_social_media_settings_nonce'])) : '';
        if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'POST' && $social_nonce && wp_verify_nonce($social_nonce, 'astute_social_media_settings_action')) {
            $options = [];
            
            // Twitter settings
            $options['twitter_card'] = isset($_POST['twitter_card']) ? 1 : 0;
            $options['twitter_title'] = isset($_POST['twitter_title']) ? 1 : 0;
            $options['twitter_description'] = isset($_POST['twitter_description']) ? 1 : 0;
            $options['twitter_image'] = isset($_POST['twitter_image']) ? 1 : 0;
            
            // Facebook/Open Graph settings
            $options['og_title'] = isset($_POST['og_title']) ? 1 : 0;
            $options['og_description'] = isset($_POST['og_description']) ? 1 : 0;
            $options['og_image'] = isset($_POST['og_image']) ? 1 : 0;
            $options['og_type'] = isset($_POST['og_type']) ? 1 : 0;
            $options['og_url'] = isset($_POST['og_url']) ? 1 : 0;
            
            // Defer to other plugin
            $options['defer_to_other_plugin'] = isset($_POST['defer_to_other_plugin']) ? 1 : 0;
            
            update_option('astute_social_media_options', $options);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Social media settings saved successfully.', 'astute-seo') . '</p></div>';
        }
        
        $options = astseo_social_meta_options(); // Unsaved tags show as on, as they are printed.
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__('Social Media Settings', 'astute-seo'); ?></h1>
            
            <div class="card" style="max-width: 800px;">
                <h2><?php echo esc_html__('Social Meta Tags Configuration', 'astute-seo'); ?></h2>
                <p><?php echo esc_html__('Configure which social media meta tags to output on your posts and pages. These tags help social media platforms display your content properly when shared.', 'astute-seo'); ?></p>
            </div>
            
            <form method="post" action="">
                <?php wp_nonce_field('astute_social_media_settings_action', 'astute_social_media_settings_nonce'); ?>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Defer to Other Plugin', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="defer_to_other_plugin" value="1" <?php checked(isset($options['defer_to_other_plugin']) && $options['defer_to_other_plugin']); ?> />
                                <?php echo esc_html__('Disable all social meta tags (let another plugin handle them)', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Check this if you want to use another social media plugin instead.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <h2><?php echo esc_html__('Twitter/X Meta Tags', 'astute-seo'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('Twitter Card', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="twitter_card" value="1" <?php checked(isset($options['twitter_card']) && $options['twitter_card']); ?> />
                                <?php echo esc_html__('Enable Twitter Card meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Adds twitter:card meta tag for better Twitter sharing.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Twitter Title', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="twitter_title" value="1" <?php checked(isset($options['twitter_title']) && $options['twitter_title']); ?> />
                                <?php echo esc_html__('Enable Twitter title meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the post title for Twitter sharing.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Twitter Description', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="twitter_description" value="1" <?php checked(isset($options['twitter_description']) && $options['twitter_description']); ?> />
                                <?php echo esc_html__('Enable Twitter description meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the post excerpt for Twitter sharing.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('Twitter Image', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="twitter_image" value="1" <?php checked(isset($options['twitter_image']) && $options['twitter_image']); ?> />
                                <?php echo esc_html__('Enable Twitter image meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the featured image for Twitter sharing.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <h2><?php echo esc_html__('Facebook/Open Graph Meta Tags', 'astute-seo'); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php echo esc_html__('OG Title', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="og_title" value="1" <?php checked(isset($options['og_title']) && $options['og_title']); ?> />
                                <?php echo esc_html__('Enable Open Graph title meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the post title for Facebook and other Open Graph platforms.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('OG Description', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="og_description" value="1" <?php checked(isset($options['og_description']) && $options['og_description']); ?> />
                                <?php echo esc_html__('Enable Open Graph description meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the post excerpt for Facebook and other Open Graph platforms.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('OG Image', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="og_image" value="1" <?php checked(isset($options['og_image']) && $options['og_image']); ?> />
                                <?php echo esc_html__('Enable Open Graph image meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the featured image for Facebook and other Open Graph platforms.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('OG Type', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="og_type" value="1" <?php checked(isset($options['og_type']) && $options['og_type']); ?> />
                                <?php echo esc_html__('Enable Open Graph type meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Sets the content type as "article" for posts.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php echo esc_html__('OG URL', 'astute-seo'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="og_url" value="1" <?php checked(isset($options['og_url']) && $options['og_url']); ?> />
                                <?php echo esc_html__('Enable Open Graph URL meta tag', 'astute-seo'); ?>
                            </label>
                            <p class="description"><?php echo esc_html__('Uses the post URL for Facebook and other Open Graph platforms.', 'astute-seo'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <?php submit_button(esc_html__('Save Settings', 'astute-seo')); ?>
            </form>
            
            <div class="card" style="max-width: 800px; margin-top: 20px;">
                <h3><?php echo esc_html__('Preview', 'astute-seo'); ?></h3>
                <p><?php echo esc_html__('To test your social media meta tags:', 'astute-seo'); ?></p>
                <ol>
                    <li><?php echo esc_html__('Visit any post or page on your site', 'astute-seo'); ?></li>
                    <li><?php echo esc_html__('View the page source (Ctrl+U or Cmd+U)', 'astute-seo'); ?></li>
                    <li><?php echo esc_html__('Look for meta tags starting with "twitter:" or "og:"', 'astute-seo'); ?></li>
                    <li><?php echo esc_html__('Use Facebook Debugger or Twitter Card Validator to test', 'astute-seo'); ?></li>
                </ol>
            </div>
        </div>
        
        <?php wp_enqueue_style( 'astseo-social-settings', plugin_dir_url( ASTSEO_FILE ) . 'assets/admin/social-settings.css', array(), ASTSEO_VERSION ); ?>
        <?php
    }
}
