<?php
/**
 * Purrge Uninstall Handler
 *
 * Triggered when the plugin is deleted via the WordPress Admin Plugins screen.
 * Removes all persistent options and clears scheduled cron hooks.
 *
 * @package Purrge
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

// 1. Delete plugin settings
delete_option('purrge_settings');

// 2. Clear any registered WP-Cron maintenance events
wp_clear_scheduled_hook('purrge_scheduled_sweep');
