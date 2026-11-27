<?php
/**
 * Database Scanner Engine for Purrge
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

class Purrge_Scanner {

    /**
     * Run a comprehensive scan of the database
     *
     * @param array $options Scanner configuration options
     * @return array Scan results
     */
    public function scan($options = array()) {
        global $wpdb;

        $keep_revisions = isset($options['keep_revisions']) ? max(0, intval($options['keep_revisions'])) : 3;

        $db_stats = $this->get_database_stats();

        $categories = array(
            'transients' => array(
                'title'       => __('Transients & Caching', 'purrge'),
                'icon'        => 'flash',
                'description' => __('Temporary cached data that has expired or accumulated in your options table.', 'purrge'),
                'items'       => array(
                    'expired_transients' => array(
                        'name'        => __('Expired Transients', 'purrge'),
                        'description' => __('Transients whose timeout timestamp has passed.', 'purrge'),
                        'count'       => $this->count_expired_transients(),
                        'safe'        => true,
                    ),
                    'all_transients' => array(
                        'name'        => __('All Transients', 'purrge'),
                        'description' => __('All temporary cached transients (will automatically regenerate when needed).', 'purrge'),
                        'count'       => $this->count_all_transients(),
                        'safe'        => true,
                    ),
                ),
            ),
            'content' => array(
                'title'       => __('Posts, Revisions & Drafts', 'purrge'),
                'icon'        => 'document',
                'description' => __('Historic revisions, abandoned drafts, and trashed content taking up space.', 'purrge'),
                'items'       => array(
                    'post_revisions' => array(
                        'name'        => __('Old Post Revisions', 'purrge'),
                        /* translators: %d: Maximum number of revisions kept per post */
                        'description' => sprintf(__('Historic post versions (keeps the latest %d per post).', 'purrge'), $keep_revisions),
                        'count'       => $this->count_revisions_to_clean($keep_revisions),
                        'total_revisions' => $this->count_total_revisions(),
                        'safe'        => true,
                    ),
                    'auto_drafts' => array(
                        'name'        => __('Auto-Drafts', 'purrge'),
                        'description' => __('Automatic temporary drafts created by WordPress editor that were never saved.', 'purrge'),
                        'count'       => $this->count_auto_drafts(),
                        'safe'        => true,
                    ),
                    'trashed_posts' => array(
                        'name'        => __('Trashed Posts & Pages', 'purrge'),
                        'description' => __('Content lingering in the trash.', 'purrge'),
                        'count'       => $this->count_trashed_posts(),
                        'safe'        => false,
                    ),
                ),
            ),
            'comments' => array(
                'title'       => __('Comments & Pingbacks', 'purrge'),
                'icon'        => 'chat',
                'description' => __('Spam, trashed comments, and outdated pingbacks/trackbacks.', 'purrge'),
                'items'       => array(
                    'spam_comments' => array(
                        'name'        => __('Spam Comments', 'purrge'),
                        'description' => __('Comments flagged as spam by Akismet or site moderators.', 'purrge'),
                        'count'       => $this->count_spam_comments(),
                        'safe'        => true,
                    ),
                    'trashed_comments' => array(
                        'name'        => __('Trashed Comments', 'purrge'),
                        'description' => __('Comments moved to the trash bin.', 'purrge'),
                        'count'       => $this->count_trashed_comments(),
                        'safe'        => false,
                    ),
                    'pingbacks_trackbacks' => array(
                        'name'        => __('Pingbacks & Trackbacks', 'purrge'),
                        'description' => __('Legacy link notifications sent between blogs.', 'purrge'),
                        'count'       => $this->count_pingbacks_trackbacks(),
                        'safe'        => true,
                    ),
                ),
            ),
            'orphaned' => array(
                'title'       => __('Orphaned Metadata', 'purrge'),
                'icon'        => 'puzzle',
                'description' => __('Dangling metadata entries left behind by deleted posts, terms, or uninstalled plugins.', 'purrge'),
                'items'       => array(
                    'orphaned_postmeta' => array(
                        'name'        => __('Orphaned Post Meta', 'purrge'),
                        'description' => __('Custom fields referencing posts that no longer exist.', 'purrge'),
                        'count'       => $this->count_orphaned_postmeta(),
                        'safe'        => true,
                    ),
                    'orphaned_termmeta' => array(
                        'name'        => __('Orphaned Term Meta', 'purrge'),
                        'description' => __('Metadata for taxonomy terms/categories that have been removed.', 'purrge'),
                        'count'       => $this->count_orphaned_termmeta(),
                        'safe'        => true,
                    ),
                    'orphaned_commentmeta' => array(
                        'name'        => __('Orphaned Comment Meta', 'purrge'),
                        'description' => __('Metadata attached to comments that no longer exist.', 'purrge'),
                        'count'       => $this->count_orphaned_commentmeta(),
                        'safe'        => true,
                    ),
                    'orphaned_relationships' => array(
                        'name'        => __('Orphaned Term Relationships', 'purrge'),
                        'description' => __('Relationships pointing to deleted posts or products.', 'purrge'),
                        'count'       => $this->count_orphaned_relationships(),
                        'safe'        => true,
                    ),
                ),
            ),
            'tables' => array(
                'title'       => __('Database Tables Overhead', 'purrge'),
                'icon'        => 'database',
                'description' => __('Defragment table space and reclaim allocated overhead storage.', 'purrge'),
                'items'       => array(
                    'table_overhead' => array(
                        'name'        => __('Fragmented Tables', 'purrge'),
                        /* translators: %s: Formatted size of reclaimable storage */
                        'description' => sprintf(__('Tables with unused free storage (%s reclaimable).', 'purrge'), size_format($db_stats['total_overhead'])),
                        'count'       => count($db_stats['fragmented_tables']),
                        'overhead'    => $db_stats['total_overhead'],
                        'safe'        => true,
                    ),
                ),
            ),
        );

        $total_clutter_items = 0;
        foreach ($categories as $cat_key => $cat_data) {
            foreach ($cat_data['items'] as $item_key => $item) {
                // Avoid double counting all_transients if expired_transients is already counted
                if ('all_transients' === $item_key) {
                    continue;
                }
                $total_clutter_items += $item['count'];
            }
        }

        return array(
            'db_stats'            => $db_stats,
            'categories'          => $categories,
            'total_clutter_items' => $total_clutter_items,
            'total_overhead'      => $db_stats['total_overhead'],
            'total_overhead_fmt'  => size_format($db_stats['total_overhead']),
            'scanned_at'          => current_time('mysql'),
        );
    }

    /**
     * Get database size, table count, and free space overhead
     *
     * @return array
     */
    public function get_database_stats() {
        global $wpdb;

        $tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);

        $total_size        = 0;
        $total_overhead    = 0;
        $wp_table_count    = 0;
        $fragmented_tables = array();

        if (!empty($tables)) {
            foreach ($tables as $table) {
                $name = $table['Name'];
                // Check if belongs to this WordPress installation prefix
                $is_wp = (0 === strpos($name, $wpdb->prefix));
                if ($is_wp) {
                    $wp_table_count++;
                }

                $data_length   = (float) $table['Data_length'];
                $index_length  = (float) $table['Index_length'];
                $data_free     = (float) $table['Data_free'];
                $table_size    = $data_length + $index_length;

                $total_size     += $table_size;
                $total_overhead += $data_free;

                if ($data_free > 0 && $is_wp) {
                    $fragmented_tables[] = array(
                        'name'      => $name,
                        'size'      => $table_size,
                        'size_fmt'  => size_format($table_size),
                        'overhead'  => $data_free,
                        'overhead_fmt' => size_format($data_free),
                        'engine'    => $table['Engine'] ?? 'InnoDB',
                    );
                }
            }
        }

        return array(
            'total_size'        => $total_size,
            'total_size_fmt'    => size_format($total_size),
            'total_overhead'    => $total_overhead,
            'total_overhead_fmt'=> size_format($total_overhead),
            'table_count'       => count($tables),
            'wp_table_count'    => $wp_table_count,
            'fragmented_tables' => $fragmented_tables,
        );
    }

    /**
     * Count expired transients
     *
     * @return int
     */
    public function count_expired_transients() {
        global $wpdb;
        $time = time();
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d",
                $wpdb->esc_like('_transient_timeout_') . '%',
                $wpdb->esc_like('_site_transient_timeout_') . '%',
                $time
            )
        );
    }

    /**
     * Count all transients
     *
     * @return int
     */
    public function count_all_transients() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%' OR option_name LIKE '\_site\_transient\_%'");
    }

    /**
     * Count total post revisions
     *
     * @return int
     */
    public function count_total_revisions() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'");
    }

    /**
     * Count revisions that can be cleaned keeping $keep_revisions per parent post
     *
     * @param int $keep_revisions
     * @return int
     */
    public function count_revisions_to_clean($keep_revisions = 3) {
        global $wpdb;

        if ($keep_revisions <= 0) {
            return $this->count_total_revisions();
        }

        // Query posts that have more than $keep_revisions
        $parents = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT post_parent, COUNT(*) as cnt FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent > 0 GROUP BY post_parent HAVING cnt > %d",
                $keep_revisions
            )
        );
        $to_clean = 0;

        if (!empty($parents)) {
            foreach ($parents as $parent) {
                $to_clean += ($parent->cnt - $keep_revisions);
            }
        }

        // Add revisions with missing parent (post_parent = 0 or parent not found)
        $orphaned_rev = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision' AND (post_parent = 0 OR post_parent NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_type != 'revision'))"
        );

        return $to_clean + $orphaned_rev;
    }

    /**
     * Get posts with their revisions grouped hierarchically
     *
     * @return array
     */
    public function get_posts_with_revisions() {
        global $wpdb;

        $parents = $wpdb->get_results(
            "SELECT p.ID as parent_id, p.post_title, p.post_type, p.post_status, p.post_modified, COUNT(r.ID) as revision_count
            FROM {$wpdb->posts} r
            INNER JOIN {$wpdb->posts} p ON p.ID = r.post_parent
            WHERE r.post_type = 'revision'
            GROUP BY p.ID, p.post_title, p.post_type, p.post_status, p.post_modified
            ORDER BY revision_count DESC, p.post_modified DESC",
            ARRAY_A
        );
        $results = array();

        if (!empty($parents)) {
            foreach ($parents as $parent) {
                $pid = (int) $parent['parent_id'];
                $revisions = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT ID, post_title, post_date, post_modified, post_author FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY ID DESC",
                        $pid
                    ),
                    ARRAY_A
                );

                $formatted_revs = array();
                if (!empty($revisions)) {
                    foreach ($revisions as $index => $rev) {
                        $author_id = (int) $rev['post_author'];
                        $author_name = $author_id ? get_the_author_meta('display_name', $author_id) : __('Unknown', 'purrge');
                        $timestamp   = strtotime($rev['post_date']);

                        $formatted_revs[] = array(
                            'id'         => (int) $rev['ID'],
                            'is_latest'  => ($index === 0),
                            'date'       => $rev['post_date'],
                            'date_fmt'   => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $timestamp),
                            'time_ago'   => human_time_diff($timestamp),
                            'author'     => !empty($author_name) ? $author_name : __('Unknown', 'purrge'),
                        );
                    }
                }

                $results[] = array(
                    'parent_id'      => $pid,
                    /* translators: %d: Post ID */
                    'parent_title'   => !empty($parent['post_title']) ? $parent['post_title'] : sprintf(__('(Untitled #%d)', 'purrge'), $pid),
                    'post_type'      => $parent['post_type'],
                    'post_status'    => $parent['post_status'],
                    'revision_count' => (int) $parent['revision_count'],
                    'edit_url'       => get_edit_post_link($pid, 'raw'),
                    'revisions'      => $formatted_revs,
                );
            }
        }

        return $results;
    }

    /**
     * Count auto drafts
     *
     * @return int
     */
    public function count_auto_drafts() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");
    }

    /**
     * Count trashed posts
     *
     * @return int
     */
    public function count_trashed_posts() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'trash'");
    }

    /**
     * Count spam comments
     *
     * @return int
     */
    public function count_spam_comments() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'spam'");
    }

    /**
     * Count trashed comments
     *
     * @return int
     */
    public function count_trashed_comments() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved = 'trash'");
    }

    /**
     * Count pingbacks and trackbacks
     *
     * @return int
     */
    public function count_pingbacks_trackbacks() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_type IN ('pingback', 'trackback')");
    }

    /**
     * Count orphaned post meta
     *
     * @return int
     */
    public function count_orphaned_postmeta() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL");
    }

    /**
     * Count orphaned term meta
     *
     * @return int
     */
    public function count_orphaned_termmeta() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL");
    }

    /**
     * Count orphaned comment meta
     *
     * @return int
     */
    public function count_orphaned_commentmeta() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
    }

    /**
     * Get list of core WordPress table names
     *
     * @return array
     */
    public static function get_core_tables() {
        global $wpdb;
        return array(
            $wpdb->prefix . 'commentmeta',
            $wpdb->prefix . 'comments',
            $wpdb->prefix . 'links',
            $wpdb->prefix . 'options',
            $wpdb->prefix . 'postmeta',
            $wpdb->prefix . 'posts',
            $wpdb->prefix . 'termmeta',
            $wpdb->prefix . 'terms',
            $wpdb->prefix . 'term_relationships',
            $wpdb->prefix . 'term_taxonomy',
            $wpdb->prefix . 'usermeta',
            $wpdb->prefix . 'users',
            $wpdb->prefix . 'blogs',
            $wpdb->prefix . 'blogmeta',
            $wpdb->prefix . 'site',
            $wpdb->prefix . 'sitemeta',
            $wpdb->prefix . 'signups',
            $wpdb->prefix . 'registration_log',
        );
    }

    /**
     * Check if a table is a core WordPress table
     *
     * @param string $table_name
     * @return bool
     */
    public static function is_core_table($table_name) {
        return in_array($table_name, self::get_core_tables(), true);
    }

    /**
     * Detect the origin or plugin that owns a table
     *
     * @param string $table_name
     * @return array
     */
    public function detect_table_source($table_name) {
        global $wpdb;
        $prefix = $wpdb->prefix;
        $clean = (0 === strpos($table_name, $prefix)) ? substr($table_name, strlen($prefix)) : $table_name;

        if (self::is_core_table($table_name)) {
            return array(
                'type'   => 'core',
                'name'   => 'WordPress Core',
                'badge'  => 'core',
                'active' => true,
            );
        }

        // WooCommerce
        if (0 === strpos($clean, 'wc_') || 0 === strpos($clean, 'woocommerce_')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'WooCommerce',
                'badge'  => 'plugin',
                'active' => class_exists('WooCommerce'),
            );
        }

        // Action Scheduler
        if (0 === strpos($clean, 'actionscheduler_')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'Action Scheduler',
                'badge'  => 'plugin',
                'active' => class_exists('ActionScheduler'),
            );
        }

        // Elementor
        if (0 === strpos($clean, 'e_') || 0 === strpos($clean, 'elementor_')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'Elementor',
                'badge'  => 'plugin',
                'active' => did_action('elementor/loaded') || defined('ELEMENTOR_VERSION'),
            );
        }

        // Eventward
        if (0 === strpos($clean, 'eventward_')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'Eventward',
                'badge'  => 'plugin',
                'active' => defined('EVENTWARD_VERSION'),
            );
        }

        // Yoast SEO
        if (0 === strpos($clean, 'yoast_')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'Yoast SEO',
                'badge'  => 'plugin',
                'active' => defined('WPSEO_VERSION'),
            );
        }

        // Wordfence
        if (0 === strpos($clean, 'wf')) {
            return array(
                'type'   => 'plugin',
                'name'   => 'Wordfence',
                'badge'  => 'plugin',
                'active' => class_exists('wordfence'),
            );
        }

        return array(
            'type'   => 'orphan',
            'name'   => __('Custom / Inactive Plugin', 'purrge'),
            'badge'  => 'orphan',
            'active' => false,
        );
    }

    /**
     * Get comprehensive details for all database tables
     *
     * @return array
     */
    public function get_tables_detail() {
        global $wpdb;

        $raw_tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
        $tables     = array();

        $total_data     = 0;
        $total_index    = 0;
        $total_overhead = 0;
        $total_rows     = 0;

        if (!empty($raw_tables)) {
            foreach ($raw_tables as $t) {
                $name       = $t['Name'];
                $is_wp      = (0 === strpos($name, $wpdb->prefix));
                $source     = $this->detect_table_source($name);
                $data_len   = (float) $t['Data_length'];
                $index_len  = (float) $t['Index_length'];
                $free_len   = (float) $t['Data_free'];
                $total_size = $data_len + $index_len;
                $rows       = (int) $t['Rows'];

                if ($is_wp) {
                    $total_data     += $data_len;
                    $total_index    += $index_len;
                    $total_overhead += $free_len;
                    $total_rows     += $rows;
                }

                $tables[] = array(
                    'name'           => $name,
                    'engine'         => $t['Engine'] ?? 'InnoDB',
                    'rows'           => $rows,
                    'rows_fmt'       => number_format_i18n($rows),
                    'data_size'      => $data_len,
                    'data_size_fmt'  => size_format($data_len),
                    'index_size'     => $index_len,
                    'index_size_fmt' => size_format($index_len),
                    'total_size'     => $total_size,
                    'total_size_fmt' => size_format($total_size),
                    'overhead'       => $free_len,
                    'overhead_fmt'   => ($free_len > 0) ? size_format($free_len) : '0 B',
                    'source'         => $source,
                    'is_core'        => self::is_core_table($name),
                    'is_wp_prefix'   => $is_wp,
                );
            }
        }

        return array(
            'tables'             => $tables,
            'count'              => count($tables),
            'total_rows'         => $total_rows,
            'total_rows_fmt'     => number_format_i18n($total_rows),
            'total_size'         => $total_data + $total_index,
            'total_size_fmt'     => size_format($total_data + $total_index),
            'total_overhead'     => $total_overhead,
            'total_overhead_fmt' => size_format($total_overhead),
        );
    }

    /**
     * Count orphaned term relationships
     *
     * @return int
     */
    public function count_orphaned_relationships() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL");
    }
}
