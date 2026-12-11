<?php
/**
 * Plugin Name:       Purrge
 * Plugin URI:        https://wordpress.org/plugins/purrge/
 * Description:       A fast, lightweight database maintenance & cleanup utility. Purges expired transients, orphaned metadata, old revisions, and spam to make your database purr.
 * Version:           1.0.2
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            PawLogic
 * Author URI:        https://profiles.wordpress.org/eldhose/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       purrge
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

define('PURRGE_VERSION', '1.0.2');
define('PURRGE_FILE', __FILE__);
define('PURRGE_DIR', plugin_dir_path(__FILE__));
define('PURRGE_URL', plugin_dir_url(__FILE__));
define('PURRGE_BASENAME', plugin_basename(__FILE__));

// Require main plugin class
require_once PURRGE_DIR . 'includes/class-purrge.php';

/**
 * Activation hook
 */
register_activation_hook(__FILE__, function() {
    require_once PURRGE_DIR . 'includes/class-purrge-scheduler.php';
    Purrge_Scheduler::on_activate();
});

/**
 * Deactivation hook
 */
register_deactivation_hook(__FILE__, function() {
    require_once PURRGE_DIR . 'includes/class-purrge-scheduler.php';
    Purrge_Scheduler::on_deactivate();
});

/**
 * Initialize Purrge
 */
function purrge() {
    return Purrge::get_instance();
}

add_action('plugins_loaded', 'purrge');
