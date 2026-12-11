<?php
/**
 * Admin Controller for Purrge
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

class Purrge_Admin {

    /**
     * Parent instance
     *
     * @var Purrge
     */
    protected $plugin;

    /**
     * Admin page hook suffix
     *
     * @var string
     */
    protected $hook_suffix = '';

    /**
     * Constructor
     *
     * @param Purrge $plugin
     */
    public function __construct(Purrge $plugin) {
        $this->plugin = $plugin;

        add_action('admin_menu', array($this, 'register_admin_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('admin_bar_menu', array($this, 'register_admin_bar_node'), 100);

        // AJAX handlers for Clutter Purrging
        add_action('wp_ajax_purrge_scan', array($this, 'ajax_scan'));
        add_action('wp_ajax_purrge_clean_item', array($this, 'ajax_clean_item'));
        add_action('wp_ajax_purrge_clean_all', array($this, 'ajax_clean_all'));
        add_action('wp_ajax_purrge_save_settings', array($this, 'ajax_save_settings'));

        // AJAX handlers for Database Tables Manager
        add_action('wp_ajax_purrge_get_tables', array($this, 'ajax_get_tables'));
        add_action('wp_ajax_purrge_optimize_single_table', array($this, 'ajax_optimize_single_table'));
        add_action('wp_ajax_purrge_truncate_table', array($this, 'ajax_truncate_table'));
        add_action('wp_ajax_purrge_drop_table', array($this, 'ajax_drop_table'));

        // AJAX handlers for Granular Revisions Manager
        add_action('wp_ajax_purrge_get_revisions_tree', array($this, 'ajax_get_revisions_tree'));
        add_action('wp_ajax_purrge_delete_specific_revisions', array($this, 'ajax_delete_specific_revisions'));
    }

    /**
     * Register top-level admin menu page
     */
    public function register_admin_menu() {
        $this->hook_suffix = add_menu_page(
            __('Purrge Database & Transients', 'purrge'),
            __('Purrge', 'purrge'),
            'manage_options',
            'purrge',
            array($this, 'render_admin_page'),
            'dashicons-pets',
            76
        );
    }

    /**
     * Register Admin Bar shortcut
     *
     * @param WP_Admin_Bar $admin_bar
     */
    public function register_admin_bar_node($admin_bar) {
        if (!current_user_can('manage_options')) {
            return;
        }

        $settings = Purrge_Scheduler::get_settings();
        if (empty($settings['admin_bar_node'])) {
            return;
        }

        $admin_bar->add_node(array(
            'id'    => 'purrge-admin-bar',
            'title' => '<span class="ab-icon dashicons dashicons-pets" style="top:2px;"></span> ' . __('Purrge', 'purrge'),
            'href'  => admin_url('admin.php?page=purrge'),
            'meta'  => array(
                'title' => __('Purrge Database Cleanup', 'purrge'),
            ),
        ));
    }

    /**
     * Enqueue CSS & JS
     *
     * @param string $hook
     */
    public function enqueue_assets($hook) {
        if ($hook !== $this->hook_suffix) {
            return;
        }

        $css_ver = file_exists(PURRGE_DIR . 'assets/css/purrge-admin.css') ? filemtime(PURRGE_DIR . 'assets/css/purrge-admin.css') : PURRGE_VERSION;
        $js_ver  = file_exists(PURRGE_DIR . 'assets/js/purrge-admin.js') ? filemtime(PURRGE_DIR . 'assets/js/purrge-admin.js') : PURRGE_VERSION;

        wp_enqueue_style(
            'purrge-admin-css',
            PURRGE_URL . 'assets/css/purrge-admin.css',
            array(),
            $css_ver
        );

        wp_enqueue_script(
            'purrge-admin-js',
            PURRGE_URL . 'assets/js/purrge-admin.js',
            array('jquery'),
            $js_ver,
            true
        );

        $settings = Purrge_Scheduler::get_settings();

        wp_localize_script('purrge-admin-js', 'purrgeData', array(
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('purrge_nonce'),
            'settings'  => $settings,
            'i18n'      => array(
                'scanning'           => __('Sniffing out database bloat...', 'purrge'),
                'cleaning'           => __('Scooping and cleaning...', 'purrge'),
                'optimizing'         => __('Optimizing database tables...', 'purrge'),
                'deepCleanConfirm'   => __('Are you sure you want to run a Deep Purrge on all detected clutter items? (Trashed items & auto-drafts will be permanently removed).', 'purrge'),
                'singleCleanConfirm' => __('Permanently purge these items?', 'purrge'),
                'allCleanTitle'      => __('Purr-fect!', 'purrge'),
                'allCleanMsg'        => __('Your database is clean and purring happily.', 'purrge'),
                'errorOccurred'      => __('An unexpected error occurred.', 'purrge'),
                'settingsSaved'      => __('Settings saved successfully!', 'purrge'),
                'truncateConfirm'    => __('Are you sure you want to EMPTY all records in table "{table}"? The table structure will stay, but all data rows will be deleted.', 'purrge'),
                'dropConfirm'        => __('CAUTION: Are you sure you want to permanently DROP and DELETE table "{table}"? This CANNOT be undone!', 'purrge'),
                'tableOptimized'     => __('Table optimized successfully!', 'purrge'),
                'loadingTables'      => __('Loading database tables...', 'purrge'),
                'loadingRevisions'   => __('Fetching post revisions...', 'purrge'),
                'deleteRevsConfirm'  => __('Are you sure you want to permanently delete the {count} selected revisions? (Published posts will remain safe).', 'purrge'),
                'selectRevisions'    => __('Please select at least one revision to delete.', 'purrge'),
            ),
        ));
    }

    /**
     * AJAX handler: Scan database
     */
    public function ajax_scan() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $settings = Purrge_Scheduler::get_settings();
        $scan_results = $this->plugin->scanner->scan(array(
            'keep_revisions' => $settings['keep_revisions'],
        ));

        wp_send_json_success($scan_results);
    }

    /**
     * AJAX handler: Clean single item
     */
    public function ajax_clean_item() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $target = isset($_POST['target']) ? sanitize_key(wp_unslash($_POST['target'])) : '';
        if (empty($target)) {
            wp_send_json_error(array('message' => __('Missing target.', 'purrge')));
        }

        $settings = Purrge_Scheduler::get_settings();
        $clean_result = $this->plugin->cleaner->clean_item($target, array(
            'keep_revisions' => $settings['keep_revisions'],
        ));

        $fresh_scan = $this->plugin->scanner->scan(array(
            'keep_revisions' => $settings['keep_revisions'],
        ));

        wp_send_json_success(array(
            'target'      => $target,
            'result'      => $clean_result,
            'fresh_scan'  => $fresh_scan,
        ));
    }

    /**
     * AJAX handler: Clean all / selected items
     */
    public function ajax_clean_all() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $settings = Purrge_Scheduler::get_settings();
        $targets = isset($_POST['targets']) && is_array($_POST['targets'])
            ? array_map('sanitize_key', wp_unslash($_POST['targets']))
            : array(
                'expired_transients',
                'post_revisions',
                'auto_drafts',
                'trashed_posts',
                'spam_comments',
                'trashed_comments',
                'pingbacks_trackbacks',
                'orphaned_postmeta',
                'orphaned_termmeta',
                'orphaned_commentmeta',
                'orphaned_relationships',
                'table_overhead',
            );

        $results = array();
        $total_cleaned = 0;

        foreach ($targets as $target) {
            $res = $this->plugin->cleaner->clean_item($target, array(
                'keep_revisions' => $settings['keep_revisions'],
            ));
            $results[$target] = $res;
            $total_cleaned += $res['count'];
        }

        $fresh_scan = $this->plugin->scanner->scan(array(
            'keep_revisions' => $settings['keep_revisions'],
        ));

        wp_send_json_success(array(
            'total_cleaned' => $total_cleaned,
            'details'       => $results,
            'fresh_scan'    => $fresh_scan,
        ));
    }

    /**
     * AJAX handler: Get all database tables detail
     */
    public function ajax_get_tables() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $tables_data = $this->plugin->scanner->get_tables_detail();
        wp_send_json_success($tables_data);
    }

    /**
     * AJAX handler: Optimize single table
     */
    public function ajax_optimize_single_table() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $table = isset($_POST['table']) ? sanitize_text_field(wp_unslash($_POST['table'])) : '';
        if (empty($table)) {
            wp_send_json_error(array('message' => __('No table specified.', 'purrge')));
        }

        $res = $this->plugin->cleaner->optimize_single_table($table);
        $fresh_tables = $this->plugin->scanner->get_tables_detail();

        if ($res['success']) {
            wp_send_json_success(array(
                'message'      => $res['message'],
                'tables_data'  => $fresh_tables,
            ));
        } else {
            wp_send_json_error(array('message' => $res['message']));
        }
    }

    /**
     * AJAX handler: Truncate single table
     */
    public function ajax_truncate_table() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $table = isset($_POST['table']) ? sanitize_text_field(wp_unslash($_POST['table'])) : '';
        if (empty($table)) {
            wp_send_json_error(array('message' => __('No table specified.', 'purrge')));
        }

        $res = $this->plugin->cleaner->truncate_table($table);
        $fresh_tables = $this->plugin->scanner->get_tables_detail();

        if ($res['success']) {
            wp_send_json_success(array(
                'message'      => $res['message'],
                'tables_data'  => $fresh_tables,
            ));
        } else {
            wp_send_json_error(array('message' => $res['message']));
        }
    }

    /**
     * AJAX handler: Drop single table
     */
    public function ajax_drop_table() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $table = isset($_POST['table']) ? sanitize_text_field(wp_unslash($_POST['table'])) : '';
        if (empty($table)) {
            wp_send_json_error(array('message' => __('No table specified.', 'purrge')));
        }

        $res = $this->plugin->cleaner->drop_table($table);
        $fresh_tables = $this->plugin->scanner->get_tables_detail();

        if ($res['success']) {
            wp_send_json_success(array(
                'message'      => $res['message'],
                'tables_data'  => $fresh_tables,
            ));
        } else {
            wp_send_json_error(array('message' => $res['message']));
        }
    }

    /**
     * AJAX handler: Get posts with their revisions tree
     */
    public function ajax_get_revisions_tree() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $posts = $this->plugin->scanner->get_posts_with_revisions();
        wp_send_json_success(array('posts' => $posts));
    }

    /**
     * AJAX handler: Delete specific revisions
     */
    public function ajax_delete_specific_revisions() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $revision_ids = isset($_POST['revision_ids']) && is_array($_POST['revision_ids'])
            ? array_map('absint', wp_unslash($_POST['revision_ids']))
            : array();
        if (empty($revision_ids)) {
            wp_send_json_error(array('message' => __('No revisions selected.', 'purrge')));
        }

        $deleted = $this->plugin->cleaner->delete_specific_revisions($revision_ids);
        $settings = Purrge_Scheduler::get_settings();
        $fresh_scan = $this->plugin->scanner->scan(array(
            'keep_revisions' => $settings['keep_revisions'],
        ));
        $fresh_posts = $this->plugin->scanner->get_posts_with_revisions();

        wp_send_json_success(array(
            'deleted'     => $deleted,
            /* translators: %d: Number of deleted post revisions */
            'message'     => sprintf(_n('Purrged %d selected revision.', 'Purrged %d selected revisions.', $deleted, 'purrge'), $deleted),
            'fresh_scan'  => $fresh_scan,
            'fresh_posts' => $fresh_posts,
        ));
    }

    /**
     * AJAX handler: Save settings
     */
    public function ajax_save_settings() {
        check_ajax_referer('purrge_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Permission denied.', 'purrge')));
        }

        $keep_revisions = isset($_POST['keep_revisions']) ? max(0, absint($_POST['keep_revisions'])) : 3;
        $auto_schedule  = isset($_POST['auto_schedule']) ? sanitize_text_field(wp_unslash($_POST['auto_schedule'])) : 'disabled';
        $admin_bar_node = !empty($_POST['admin_bar_node']);

        $auto_targets = array();
        if (!empty($_POST['auto_targets']) && is_array($_POST['auto_targets'])) {
            $auto_targets = array_map('sanitize_key', wp_unslash($_POST['auto_targets']));
        }

        $new_settings = array(
            'keep_revisions' => $keep_revisions,
            'auto_schedule'  => $auto_schedule,
            'auto_targets'   => $auto_targets,
            'admin_bar_node' => $admin_bar_node,
        );

        Purrge_Scheduler::update_settings($new_settings);

        wp_send_json_success(array(
            'message'  => __('Settings saved successfully!', 'purrge'),
            'settings' => Purrge_Scheduler::get_settings(),
        ));
    }

    /**
     * Render Purrge admin dashboard
     */
    public function render_admin_page() {
        $settings = Purrge_Scheduler::get_settings();
        ?>
        <div class="wrap purrge-wrap">
            <!-- Header Section -->
            <header class="purrge-header">
                <div class="purrge-brand">
                    <div class="purrge-logo-container">
                        <svg class="purrge-logo-svg" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <linearGradient id="purrgeLogoBg" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#4F46E5"/>
                                    <stop offset="100%" stop-color="#312E81"/>
                                </linearGradient>
                                <clipPath id="purrgeRightHalf">
                                    <rect x="32" y="0" width="32" height="64"/>
                                </clipPath>
                            </defs>
                            <rect width="64" height="64" fill="url(#purrgeLogoBg)"/>
                            <!-- Base white/lavender cat head + stacked database rings -->
                            <g fill="#EEF2FF">
                                <path d="M20.5 14L27.2 20.2Q32 19 36.8 20.2L43.5 14V29.5Q32 39 20.5 29.5V14Z"/>
                                <path d="M20.5 32Q32 41.5 43.5 32V37Q32 46.5 20.5 37V32Z"/>
                                <path d="M20.5 39.2Q32 48.7 43.5 39.2V44.2Q32 53.7 20.5 44.2V39.2Z"/>
                            </g>
                            <!-- Two-tone vertical shading on right half -->
                            <g fill="#C7D2FE" clip-path="url(#purrgeRightHalf)">
                                <path d="M20.5 14L27.2 20.2Q32 19 36.8 20.2L43.5 14V29.5Q32 39 20.5 29.5V14Z"/>
                                <path d="M20.5 32Q32 41.5 43.5 32V37Q32 46.5 20.5 37V32Z"/>
                                <path d="M20.5 39.2Q32 48.7 43.5 39.2V44.2Q32 53.7 20.5 44.2V39.2Z"/>
                            </g>
                            <!-- Inner ears -->
                            <path d="M22.2 17.5L26 21L22.2 23.2V17.5Z" fill="#C7D2FE"/>
                            <path d="M41.8 17.5L38 21L41.8 23.2V17.5Z" fill="#A5B4FC"/>
                            <!-- Happy purring eyes -->
                            <path d="M25.4 26.8C26 24.6 29 24.6 29.6 26.8" stroke="#312E81" stroke-width="1.85" stroke-linecap="round"/>
                            <path d="M34.4 26.8C35 24.6 38 24.6 38.6 26.8" stroke="#312E81" stroke-width="1.85" stroke-linecap="round"/>
                            <!-- Nose -->
                            <path d="M30.5 29.3Q32 28.9 33.5 29.3Q32.5 31.3 32 31.3Q31.5 31.3 30.5 29.3Z" fill="#A5B4FC"/>
                            <!-- Whiskers -->
                            <path d="M21.8 28.6L16.5 27.6M21.4 30.4L16.1 30.4M22 32.2L16.8 33.2" stroke="#C7D2FE" stroke-width="1.4" stroke-linecap="round"/>
                            <path d="M42.2 28.6L47.5 27.6M42.6 30.4L47.9 30.4M42 32.2L47.2 33.2" stroke="#A5B4FC" stroke-width="1.4" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <div>
                        <div class="purrge-title-row">
                            <h1 class="purrge-title">Purrge</h1>
                            <span class="purrge-version-badge">v<?php echo esc_html(PURRGE_VERSION); ?></span>
                            <span class="purrge-status-pill purrge-status-idle" id="purrge-overall-status">
                                <span class="purrge-status-dot"></span>
                                <span class="purrge-status-text"><?php esc_html_e('Checking database...', 'purrge'); ?></span>
                            </span>
                        </div>
                        <p class="purrge-tagline"><?php esc_html_e('Database hygiene, clutter purger & table manager for WordPress.', 'purrge'); ?></p>
                    </div>
                </div>

                <div class="purrge-header-actions">
                    <button type="button" class="purrge-btn purrge-btn-secondary" id="purrge-scan-btn">
                        <svg class="purrge-btn-icon" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M4 2a1 1 0 011 1v2.101a7.002 7.002 0 0111.601 2.566 1 1 0 11-1.885.666A5.002 5.002 0 005.999 7H9a1 1 0 010 2H4a1 1 0 01-1-1V3a1 1 0 011-1zm.008 9.057a1 1 0 011.276.61A5.002 5.002 0 0014.001 13H11a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0v-2.101a7.002 7.002 0 01-11.601-2.566 1 1 0 01.61-1.276z" clip-rule="evenodd"/>
                        </svg>
                        <?php esc_html_e('Rescan', 'purrge'); ?>
                    </button>
                    <button type="button" class="purrge-btn purrge-btn-primary" id="purrge-deep-clean-btn">
                        <svg class="purrge-icon" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M11.3 1.046A1 1 0 0112 2v5h4a1 1 0 01.82 1.573l-7 10A1 1 0 018 18v-5H4a1 1 0 01-.82-1.573l7-10a1 1 0 011.12-.38z" clip-rule="evenodd"/>
                        </svg>
                        <?php esc_html_e('Deep Purrge All', 'purrge'); ?>
                    </button>
                </div>
            </header>

            <!-- Navigation Tabs -->
            <nav class="purrge-tabs-nav">
                <button type="button" class="purrge-tab-btn purrge-tab-active" data-tab="purrger">
                    <svg class="purrge-icon" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M5 2a1 1 0 011 1v1h1a1 1 0 010 2H6v1a1 1 0 01-2 0V6H3a1 1 0 010-2h1V3a1 1 0 011-1zm0 10a1 1 0 011 1v1h1a1 1 0 110 2H6v1a1 1 0 11-2 0v-1H3a1 1 0 110-2h1v-1a1 1 0 011-1zM12 2a1 1 0 01.967.744L14.146 7.2 17.5 9.134a1 1 0 010 1.732l-3.354 1.935-1.18 4.455a1 1 0 01-1.933 0L9.854 12.8 6.5 10.866a1 1 0 010-1.732l3.354-1.935 1.18-4.455A1 1 0 0112 2z" clip-rule="evenodd"/>
                    </svg>
                    <?php esc_html_e('Clutter Purrger', 'purrge'); ?>
                </button>
                <button type="button" class="purrge-tab-btn" data-tab="tables">
                    <svg class="purrge-icon" viewBox="0 0 20 20" fill="currentColor">
                        <path d="M3 12v3c0 1.657 3.134 3 7 3s7-1.343 7-3v-3c0 1.657-3.134 3-7 3s-7-1.343-7-3z"/>
                        <path d="M3 7v3c0 1.657 3.134 3 7 3s7-1.343 7-3V7c0 1.657-3.134 3-7 3S3 8.657 3 7z"/>
                        <path d="M17 5c0 1.657-3.134 3-7 3S3 6.657 3 5s3.134-3 7-3 7 1.343 7 3z"/>
                    </svg>
                    <?php esc_html_e('Database Tables', 'purrge'); ?>
                    <span class="purrge-tab-badge" id="purrge-tab-tables-badge">-</span>
                </button>
                <button type="button" class="purrge-tab-btn" data-tab="revisions">
                    <svg class="purrge-icon" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm1-12a1 1 0 10-2 0v4a1 1 0 00.293.707l2.828 2.829a1 1 0 101.415-1.415L11 9.586V6z" clip-rule="evenodd"/>
                    </svg>
                    <?php esc_html_e('Manage Revisions', 'purrge'); ?>
                    <span class="purrge-tab-badge" id="purrge-tab-revisions-badge">-</span>
                </button>
                <button type="button" class="purrge-tab-btn" data-tab="settings">
                    <svg class="purrge-icon" viewBox="0 0 20 20" fill="currentColor">
                        <path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/>
                    </svg>
                    <?php esc_html_e('Settings', 'purrge'); ?>
                </button>
            </nav>

            <!-- Metrics Overview Bar (Visible across dashboard) -->
            <div class="purrge-metrics-grid">
                <div class="purrge-metric-card">
                    <div class="purrge-metric-icon-box purrge-bg-indigo">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <ellipse cx="12" cy="5" rx="9" ry="3"/>
                            <path d="M21 12c0 1.66-4 3-9 3s-9-1.34-9-3"/>
                            <path d="M3 5v14c0 1.66 4 3 9 3s9-1.34 9-3V5"/>
                        </svg>
                    </div>
                    <div>
                        <span class="purrge-metric-label"><?php esc_html_e('Total Database Size', 'purrge'); ?></span>
                        <h3 class="purrge-metric-value" id="purrge-stat-db-size">-</h3>
                        <span class="purrge-metric-sub" id="purrge-stat-tables-count"><?php esc_html_e('Scanning tables...', 'purrge'); ?></span>
                    </div>
                </div>

                <div class="purrge-metric-card">
                    <div class="purrge-metric-icon-box purrge-bg-amber">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/>
                        </svg>
                    </div>
                    <div>
                        <span class="purrge-metric-label"><?php esc_html_e('Clutter Items', 'purrge'); ?></span>
                        <h3 class="purrge-metric-value" id="purrge-stat-clutter-count">-</h3>
                        <span class="purrge-metric-sub" id="purrge-stat-clutter-sub"><?php esc_html_e('Transients, drafts & spam', 'purrge'); ?></span>
                    </div>
                </div>

                <div class="purrge-metric-card">
                    <div class="purrge-metric-icon-box purrge-bg-emerald">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="22" y1="12" x2="2" y2="12"/>
                            <path d="M5.45 5.11L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.45-6.89A2 2 0 0 0 16.76 4H7.24a2 2 0 0 0-1.79 1.11z"/>
                            <line x1="6" y1="16" x2="6.01" y2="16"/>
                            <line x1="10" y1="16" x2="10.01" y2="16"/>
                        </svg>
                    </div>
                    <div>
                        <span class="purrge-metric-label"><?php esc_html_e('Reclaimable Overhead', 'purrge'); ?></span>
                        <h3 class="purrge-metric-value" id="purrge-stat-overhead">-</h3>
                        <span class="purrge-metric-sub" id="purrge-stat-frag-count"><?php esc_html_e('Unallocated table space', 'purrge'); ?></span>
                    </div>
                </div>

                <div class="purrge-metric-card">
                    <div class="purrge-metric-icon-box purrge-bg-purple">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="12" cy="12" r="10"/>
                            <polyline points="12 6 12 12 16 14"/>
                        </svg>
                    </div>
                    <div>
                        <span class="purrge-metric-label"><?php esc_html_e('Automated Sweep', 'purrge'); ?></span>
                        <h3 class="purrge-metric-value" id="purrge-stat-auto-schedule" style="font-size: 1.25rem;">
                            <?php echo esc_html(ucfirst($settings['auto_schedule'])); ?>
                        </h3>
                        <span class="purrge-metric-sub">
                            <?php
                            if (!empty($settings['last_sweep_time'])) {
                                printf(
                                    /* translators: %s: Human-readable time diff */
                                    esc_html__('Last run %s ago', 'purrge'),
                                    esc_html(human_time_diff($settings['last_sweep_time']))
                                );
                            } else {
                                esc_html_e('No automated runs yet', 'purrge');
                            }
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Tab 1: Clutter Purrger Pane -->
            <div class="purrge-tab-pane purrge-tab-pane-active" id="purrge-pane-purrger">
                <div class="purrge-layout">
                    <!-- Left: Cleanup Cards -->
                    <div class="purrge-main-column" id="purrge-categories-container">
                        <div class="purrge-loading-placeholder">
                            <div class="purrge-spinner"></div>
                            <p><?php esc_html_e('Scanning WordPress database tables...', 'purrge'); ?></p>
                        </div>
                    </div>

                    <!-- Right: Safety Tip Sidebar -->
                    <div class="purrge-sidebar">
                        <div class="purrge-card purrge-card-tip">
                            <div class="purrge-card-header">
                                <h3 class="purrge-card-title">
                                    <svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor" style="color:var(--purrge-primary);"><path fill-rule="evenodd" d="M10 1.944A11.954 11.954 0 012.166 5C2.056 5.649 2 6.319 2 7c0 5.225 3.34 9.67 8 11.317C14.66 16.67 18 12.225 18 7c0-.682-.057-1.35-.166-2.001A11.954 11.954 0 0110 1.944zM11 14a1 1 0 11-2 0 1 1 0 012 0zm0-7a1 1 0 10-2 0v3a1 1 0 102 0V7z" clip-rule="evenodd"/></svg>
                                    <?php esc_html_e('Clean & Safe Purrging', 'purrge'); ?>
                                </h3>
                            </div>
                            <div class="purrge-card-body">
                                <p class="purrge-tip-text">
                                    <?php esc_html_e('Purrge utilizes multi-tier sanitization and child-first cascading deletions to ensure metadata relationships stay integral.', 'purrge'); ?>
                                </p>
                                <p class="purrge-tip-text">
                                    <?php esc_html_e('Check out the "Database Tables" tab to inspect individual table sizes, rows, and optimize or drop orphaned plugin tables.', 'purrge'); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 2: Database Tables Manager Pane -->
            <div class="purrge-tab-pane" id="purrge-pane-tables">
                <div class="purrge-card">
                    <div class="purrge-table-toolbar">
                        <div class="purrge-table-search-box">
                            <svg class="purrge-search-icon" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd"/>
                            </svg>
                            <input type="text" id="purrge-table-search" class="purrge-input" placeholder="<?php esc_attr_e('Filter tables by name or plugin...', 'purrge'); ?>">
                        </div>

                        <div class="purrge-table-filter-pills">
                            <button type="button" class="purrge-pill purrge-pill-active" data-filter="all"><?php esc_html_e('All', 'purrge'); ?> (<span id="purrge-count-all">0</span>)</button>
                            <button type="button" class="purrge-pill" data-filter="core"><?php esc_html_e('Core WP', 'purrge'); ?> (<span id="purrge-count-core">0</span>)</button>
                            <button type="button" class="purrge-pill" data-filter="plugin"><?php esc_html_e('Plugins', 'purrge'); ?> (<span id="purrge-count-plugin">0</span>)</button>
                            <button type="button" class="purrge-pill" data-filter="orphan"><?php esc_html_e('Orphan / Custom', 'purrge'); ?> (<span id="purrge-count-orphan">0</span>)</button>
                            <button type="button" class="purrge-pill" data-filter="overhead"><?php esc_html_e('Has Overhead', 'purrge'); ?> (<span id="purrge-count-overhead">0</span>)</button>
                        </div>

                        <button type="button" class="purrge-btn purrge-btn-secondary" id="purrge-refresh-tables-btn">
                            <svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4 2a1 1 0 011 1v2.101a7.002 7.002 0 0111.601 2.566 1 1 0 11-1.885.666A5.002 5.002 0 005.999 7H9a1 1 0 010 2H4a1 1 0 01-1-1V3a1 1 0 011-1zm.008 9.057a1 1 0 011.276.61A5.002 5.002 0 0014.001 13H11a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0v-2.101a7.002 7.002 0 01-11.601-2.566 1 1 0 01.61-1.276z" clip-rule="evenodd"/></svg>
                            <?php esc_html_e('Refresh Tables', 'purrge'); ?>
                        </button>
                    </div>

                    <div class="purrge-table-wrapper">
                        <table class="purrge-data-table" id="purrge-db-tables-table">
                            <thead>
                                <tr>
                                    <th><?php esc_html_e('Table Name', 'purrge'); ?></th>
                                    <th><?php esc_html_e('Source', 'purrge'); ?></th>
                                    <th><?php esc_html_e('Records (Rows)', 'purrge'); ?></th>
                                    <th><?php esc_html_e('Data Size', 'purrge'); ?></th>
                                    <th><?php esc_html_e('Index Size', 'purrge'); ?></th>
                                    <th><?php esc_html_e('Overhead', 'purrge'); ?></th>
                                    <th style="text-align: right;"><?php esc_html_e('Actions', 'purrge'); ?></th>
                                </tr>
                            </thead>
                            <tbody id="purrge-tables-tbody">
                                <tr>
                                    <td colspan="7" style="text-align:center; padding: 40px;">
                                        <div class="purrge-spinner" style="margin-bottom:8px;"></div>
                                        <span><?php esc_html_e('Loading tables data...', 'purrge'); ?></span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Tab 3: Manage Revisions Pane -->
            <div class="purrge-tab-pane" id="purrge-pane-revisions">
                <div class="purrge-card">
                    <div class="purrge-table-toolbar">
                        <div class="purrge-table-search-box">
                            <svg class="purrge-search-icon" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M8 4a4 4 0 100 8 4 4 0 000-8zM2 8a6 6 0 1110.89 3.476l4.817 4.817a1 1 0 01-1.414 1.414l-4.816-4.816A6 6 0 012 8z" clip-rule="evenodd"/>
                            </svg>
                            <input type="text" id="purrge-rev-search" class="purrge-input" placeholder="<?php esc_attr_e('Filter posts by title or type...', 'purrge'); ?>">
                        </div>

                        <div class="purrge-rev-quick-actions">
                            <span class="purrge-quick-label"><?php esc_html_e('Quick Rules:', 'purrge'); ?></span>
                            <button type="button" class="purrge-pill" id="purrge-sel-older-1"><?php esc_html_e('Keep 1, Select Older', 'purrge'); ?></button>
                            <button type="button" class="purrge-pill" id="purrge-sel-older-3"><?php esc_html_e('Keep 3, Select Older', 'purrge'); ?></button>
                            <button type="button" class="purrge-pill" id="purrge-sel-all"><?php esc_html_e('Select All', 'purrge'); ?></button>
                            <button type="button" class="purrge-pill" id="purrge-desel-all"><?php esc_html_e('Clear Selection', 'purrge'); ?></button>
                        </div>

                        <button type="button" class="purrge-btn purrge-btn-secondary" id="purrge-refresh-revisions-btn">
                            <svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M4 2a1 1 0 011 1v2.101a7.002 7.002 0 0111.601 2.566 1 1 0 11-1.885.666A5.002 5.002 0 005.999 7H9a1 1 0 010 2H4a1 1 0 01-1-1V3a1 1 0 011-1zm.008 9.057a1 1 0 011.276.61A5.002 5.002 0 0014.001 13H11a1 1 0 110-2h5a1 1 0 011 1v5a1 1 0 11-2 0v-2.101a7.002 7.002 0 01-11.601-2.566 1 1 0 01.61-1.276z" clip-rule="evenodd"/></svg>
                            <?php esc_html_e('Refresh Revisions', 'purrge'); ?>
                        </button>
                    </div>

                    <div class="purrge-card-body" style="padding: 20px 24px;">
                        <div id="purrge-revisions-list-container">
                            <div class="purrge-loading-placeholder" style="padding: 40px;">
                                <div class="purrge-spinner"></div>
                                <p><?php esc_html_e('Loading posts and revisions...', 'purrge'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="purrge-modal-footer" style="border-radius: 0 0 var(--purrge-radius) var(--purrge-radius);">
                        <div class="purrge-rev-selected-info">
                            <span id="purrge-selected-revs-count">0</span> <?php esc_html_e('revisions selected', 'purrge'); ?>
                        </div>
                        <div class="purrge-modal-footer-actions">
                            <button type="button" class="purrge-btn purrge-btn-primary" id="purrge-delete-selected-revs-btn" disabled style="background:#dc2626; border-color:#dc2626;">
                                <svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M9 2a1 1 0 00-.894.553L7.382 4H4a1 1 0 000 2v10a2 2 0 002 2h8a2 2 0 002-2V6a1 1 0 100-2h-3.382l-.724-1.447A1 1 0 0011 2H9zM7 8a1 1 0 012 0v6a1 1 0 11-2 0V8zm5-1a1 1 0 00-1 1v6a1 1 0 102 0V8a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                <?php esc_html_e('Delete Selected Revisions', 'purrge'); ?>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab 4: Settings Pane -->
            <div class="purrge-tab-pane" id="purrge-pane-settings">
                <div class="purrge-card" style="max-width: 680px; margin: 0 auto;">
                    <div class="purrge-card-header">
                        <h3 class="purrge-card-title">
                            <svg class="purrge-icon-sm" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M11.49 3.17c-.38-1.56-2.6-1.56-2.98 0a1.532 1.532 0 01-2.286.948c-1.372-.836-2.942.734-2.106 2.106.54.886.061 2.042-.947 2.287-1.561.379-1.561 2.6 0 2.978a1.532 1.532 0 01.947 2.287c-.836 1.372.734 2.942 2.106 2.106a1.532 1.532 0 012.287.947c.379 1.561 2.6 1.561 2.978 0a1.533 1.533 0 012.287-.947c1.372.836 2.942-.734 2.106-2.106a1.533 1.533 0 01.947-2.287c1.561-.379 1.561-2.6 0-2.978a1.532 1.532 0 01-.947-2.287c.836-1.372-.734-2.942-2.106-2.106a1.532 1.532 0 01-2.287-.947zM10 13a3 3 0 100-6 3 3 0 000 6z" clip-rule="evenodd"/>
                            </svg>
                            <?php esc_html_e('Purrge Configuration & Automation', 'purrge'); ?>
                        </h3>
                    </div>
                    <div class="purrge-card-body">
                        <form id="purrge-settings-form">
                            <div class="purrge-form-group">
                                <label class="purrge-label" for="purrge-keep-revisions">
                                    <?php esc_html_e('Revisions to Keep Per Post', 'purrge'); ?>
                                </label>
                                <p class="purrge-field-desc"><?php esc_html_e('Preserves recent post revisions while safely purging older history.', 'purrge'); ?></p>
                                <input type="number" min="0" max="50" class="purrge-input" id="purrge-keep-revisions" name="keep_revisions" value="<?php echo esc_attr($settings['keep_revisions']); ?>">
                            </div>

                            <div class="purrge-form-group">
                                <label class="purrge-label" for="purrge-auto-schedule">
                                    <?php esc_html_e('Automated Background Sweep', 'purrge'); ?>
                                </label>
                                <p class="purrge-field-desc"><?php esc_html_e('Runs quiet background sweeps via WP-Cron.', 'purrge'); ?></p>
                                <select class="purrge-select" id="purrge-auto-schedule" name="auto_schedule">
                                    <option value="disabled" <?php selected($settings['auto_schedule'], 'disabled'); ?>><?php esc_html_e('Disabled (Manual Only)', 'purrge'); ?></option>
                                    <option value="daily" <?php selected($settings['auto_schedule'], 'daily'); ?>><?php esc_html_e('Every Day', 'purrge'); ?></option>
                                    <option value="weekly" <?php selected($settings['auto_schedule'], 'weekly'); ?>><?php esc_html_e('Every Week (Recommended)', 'purrge'); ?></option>
                                    <option value="monthly" <?php selected($settings['auto_schedule'], 'monthly'); ?>><?php esc_html_e('Every Month', 'purrge'); ?></option>
                                </select>
                            </div>

                            <div class="purrge-form-group">
                                <label class="purrge-label"><?php esc_html_e('Auto-Purge Targets', 'purrge'); ?></label>
                                <?php
                                $auto_options = array(
                                    'expired_transients' => __('Expired Transients', 'purrge'),
                                    'auto_drafts'        => __('Auto-Drafts', 'purrge'),
                                    'spam_comments'      => __('Spam Comments', 'purrge'),
                                    'orphaned_postmeta'  => __('Orphaned Post Meta', 'purrge'),
                                    'table_overhead'     => __('Table Overhead Optimization', 'purrge'),
                                );
                                foreach ($auto_options as $key => $label) :
                                    $checked = in_array($key, (array) $settings['auto_targets'], true);
                                ?>
                                    <label class="purrge-checkbox-label">
                                        <input type="checkbox" name="auto_targets[]" value="<?php echo esc_attr($key); ?>" <?php checked($checked); ?>>
                                        <span><?php echo esc_html($label); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>

                            <div class="purrge-form-group">
                                <label class="purrge-checkbox-label">
                                    <input type="checkbox" name="admin_bar_node" value="1" <?php checked(!empty($settings['admin_bar_node'])); ?>>
                                    <span><?php esc_html_e('Show shortcut in Admin Bar', 'purrge'); ?></span>
                                </label>
                            </div>

                            <button type="submit" class="purrge-btn purrge-btn-save" id="purrge-save-settings-btn">
                                <?php esc_html_e('Save Configuration', 'purrge'); ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Live Progress / Toast Banner -->
            <div id="purrge-toast" class="purrge-toast">
                <span class="purrge-toast-icon"></span>
                <span class="purrge-toast-msg"></span>
            </div>
        </div>
        <?php
    }
}
