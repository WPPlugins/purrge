<?php
/**
 * Main Purrge class
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

class Purrge {

    /**
     * Singleton instance
     *
     * @var Purrge|null
     */
    private static $instance = null;

    /**
     * Scanner instance
     *
     * @var Purrge_Scanner
     */
    public $scanner;

    /**
     * Cleaner instance
     *
     * @var Purrge_Cleaner
     */
    public $cleaner;

    /**
     * Admin instance
     *
     * @var Purrge_Admin
     */
    public $admin;

    /**
     * Scheduler instance
     *
     * @var Purrge_Scheduler
     */
    public $scheduler;

    /**
     * Get singleton instance
     *
     * @return Purrge
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->load_dependencies();
        $this->init_hooks();
    }

    /**
     * Load required classes
     */
    private function load_dependencies() {
        require_once PURRGE_DIR . 'includes/class-purrge-scanner.php';
        require_once PURRGE_DIR . 'includes/class-purrge-cleaner.php';
        require_once PURRGE_DIR . 'includes/class-purrge-scheduler.php';

        $this->scanner   = new Purrge_Scanner();
        $this->cleaner   = new Purrge_Cleaner();
        $this->scheduler = new Purrge_Scheduler();

        if (is_admin() || (defined('DOING_AJAX') && DOING_AJAX) || (function_exists('wp_doing_ajax') && wp_doing_ajax())) {
            require_once PURRGE_DIR . 'includes/class-purrge-admin.php';
            $this->admin = new Purrge_Admin($this);
        }
    }

    /**
     * Initialize core hooks
     */
    private function init_hooks() {
        add_filter('plugin_action_links_' . PURRGE_BASENAME, array($this, 'add_action_links'));
    }

    /**
     * Add settings link to Plugins list
     *
     * @param array $links
     * @return array
     */
    public function add_action_links($links) {
        $action_link = sprintf(
            '<a href="%s" style="font-weight:600; color:#4f46e5;">%s</a>',
            admin_url('admin.php?page=purrge'),
            __('Purrge Dashboard', 'purrge')
        );
        array_unshift($links, $action_link);
        return $links;
    }
}
