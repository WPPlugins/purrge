<?php
/**
 * Automated Maintenance Scheduler for Purrge
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

class Purrge_Scheduler {

    const CRON_HOOK   = 'purrge_scheduled_sweep';
    const OPTION_NAME = 'purrge_settings';

    /**
     * Constructor
     */
    public function __construct() {
        add_action(self::CRON_HOOK, array($this, 'run_scheduled_sweep'));
        add_filter('cron_schedules', array($this, 'add_custom_cron_intervals'));
    }

    /**
     * Add custom cron schedules (e.g. weekly, monthly)
     *
     * @param array $schedules
     * @return array
     */
    public function add_custom_cron_intervals($schedules) {
        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = array(
                'interval' => 7 * DAY_IN_SECONDS,
                'display'  => __('Once Weekly', 'purrge'),
            );
        }
        if (!isset($schedules['monthly'])) {
            $schedules['monthly'] = array(
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => __('Once Monthly', 'purrge'),
            );
        }
        return $schedules;
    }

    /**
     * Get plugin settings
     *
     * @return array
     */
    public static function get_settings() {
        $defaults = array(
            'keep_revisions'    => 3,
            'auto_schedule'     => 'disabled', // 'disabled', 'daily', 'weekly', 'monthly'
            'auto_targets'      => array('expired_transients', 'auto_drafts', 'spam_comments', 'orphaned_postmeta', 'table_overhead'),
            'admin_bar_node'    => true,
            'last_sweep_time'   => 0,
            'last_sweep_result' => array(),
        );

        $saved = get_option(self::OPTION_NAME, array());
        return wp_parse_args($saved, $defaults);
    }

    /**
     * Update settings and re-sync cron schedule
     *
     * @param array $new_settings
     * @return bool
     */
    public static function update_settings($new_settings) {
        $current = self::get_settings();
        $updated = array_merge($current, $new_settings);

        update_option(self::OPTION_NAME, $updated);
        self::resync_schedule($updated['auto_schedule']);

        return true;
    }

    /**
     * Resync WP-Cron schedule
     *
     * @param string $frequency
     */
    public static function resync_schedule($frequency) {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);

        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }

        if ('disabled' !== $frequency && !empty($frequency)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, $frequency, self::CRON_HOOK);
        }
    }

    /**
     * Execute scheduled background cleanup
     */
    public function run_scheduled_sweep() {
        $settings = self::get_settings();

        if (empty($settings['auto_schedule']) || 'disabled' === $settings['auto_schedule']) {
            return;
        }

        $targets = !empty($settings['auto_targets']) ? (array) $settings['auto_targets'] : array();
        if (empty($targets)) {
            return;
        }

        $cleaner = new Purrge_Cleaner();
        $results = array();
        $total_cleaned = 0;

        foreach ($targets as $target) {
            $res = $cleaner->clean_item($target, array(
                'keep_revisions' => $settings['keep_revisions'],
            ));
            $results[$target] = $res;
            $total_cleaned += $res['count'];
        }

        $settings['last_sweep_time']   = time();
        $settings['last_sweep_result'] = array(
            'total_items' => $total_cleaned,
            'timestamp'   => current_time('mysql'),
            'details'     => $results,
        );

        update_option(self::OPTION_NAME, $settings);
    }

    /**
     * Triggered on plugin activation
     */
    public static function on_activate() {
        $settings = self::get_settings();
        self::resync_schedule($settings['auto_schedule']);
    }

    /**
     * Triggered on plugin deactivation
     */
    public static function on_deactivate() {
        $timestamp = wp_next_scheduled(self::CRON_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::CRON_HOOK);
        }
    }
}
