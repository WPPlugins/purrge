<?php
/**
 * Database Cleaner Engine for Purrge
 *
 * @package Purrge
 */

defined('ABSPATH') || exit;

class Purrge_Cleaner {

    /**
     * Clean a specific item target
     *
     * @param string $target Target identifier
     * @param array  $options Configuration options
     * @return array Result array with success, count, message
     */
    public function clean_item($target, $options = array()) {
        $method_map = array(
            'expired_transients'      => 'clean_expired_transients',
            'all_transients'          => 'clean_all_transients',
            'post_revisions'          => 'clean_post_revisions',
            'auto_drafts'             => 'clean_auto_drafts',
            'trashed_posts'           => 'clean_trashed_posts',
            'spam_comments'           => 'clean_spam_comments',
            'trashed_comments'        => 'clean_trashed_comments',
            'pingbacks_trackbacks'    => 'clean_pingbacks_trackbacks',
            'orphaned_postmeta'       => 'clean_orphaned_postmeta',
            'orphaned_termmeta'       => 'clean_orphaned_termmeta',
            'orphaned_commentmeta'    => 'clean_orphaned_commentmeta',
            'orphaned_relationships'  => 'clean_orphaned_relationships',
            'table_overhead'          => 'optimize_tables',
        );

        if (!isset($method_map[$target]) || !method_exists($this, $method_map[$target])) {
            return array(
                'success' => false,
                'count'   => 0,
                'message' => __('Invalid cleanup target specified.', 'purrge'),
            );
        }

        $method = $method_map[$target];
        $count = $this->$method($options);

        return array(
            'success' => true,
            'count'   => $count,
            'message' => $this->get_clean_message($target, $count),
        );
    }

    /**
     * Clean expired transients and their timeout pairs
     *
     * @return int Count of cleaned options
     */
    public function clean_expired_transients() {
        global $wpdb;

        $time = time();
        // Fetch expired timeout keys
        $timeouts = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE (option_name LIKE %s OR option_name LIKE %s) AND option_value < %d",
                $wpdb->esc_like('_transient_timeout_') . '%',
                $wpdb->esc_like('_site_transient_timeout_') . '%',
                $time
            )
        );

        if (empty($timeouts)) {
            return 0;
        }

        $keys_to_delete = array();
        foreach ($timeouts as $timeout_key) {
            $keys_to_delete[] = $timeout_key;
            if (0 === strpos($timeout_key, '_transient_timeout_')) {
                $keys_to_delete[] = '_transient_' . substr($timeout_key, 19);
            } elseif (0 === strpos($timeout_key, '_site_transient_timeout_')) {
                $keys_to_delete[] = '_site_transient_' . substr($timeout_key, 24);
            }
        }

        $deleted_count = 0;
        // Chunk deletes in batches of 200
        $chunks = array_chunk($keys_to_delete, 200);
        foreach ($chunks as $chunk) {
            $placeholders = implode(', ', array_fill(0, count($chunk), '%s'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name IN ($placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
        }

        wp_cache_flush();
        return $deleted_count;
    }

    /**
     * Clean all transients
     *
     * @return int
     */
    public function clean_all_transients() {
        global $wpdb;
        $deleted = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_%' OR option_name LIKE '\_site\_transient\_%'");
        wp_cache_flush();
        return (false !== $deleted) ? $deleted : 0;
    }

    /**
     * Clean post revisions keeping $keep_revisions recent per post
     *
     * @param array $options
     * @return int Number of revisions removed
     */
    public function clean_post_revisions($options = array()) {
        global $wpdb;

        $keep = isset($options['keep_revisions']) ? max(0, intval($options['keep_revisions'])) : 3;

        $revisions_to_delete = array();

        if ($keep <= 0) {
            $ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision'");
            $revisions_to_delete = $ids;
        } else {
            // Find parents with excess revisions
            $parents = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT post_parent, COUNT(*) as cnt FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent > 0 GROUP BY post_parent HAVING cnt > %d",
                    $keep
                )
            );

            if (!empty($parents)) {
                foreach ($parents as $parent) {
                    $excess_count = $parent->cnt - $keep;
                    if ($excess_count > 0) {
                        // Grab the oldest revisions for this post
                        $excess_ids = $wpdb->get_col(
                            $wpdb->prepare(
                                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND post_parent = %d ORDER BY ID ASC LIMIT %d",
                                $parent->post_parent,
                                $excess_count
                            )
                        );
                        if (!empty($excess_ids)) {
                            $revisions_to_delete = array_merge($revisions_to_delete, $excess_ids);
                        }
                    }
                }
            }

            // Also find revisions with missing/zero parent
            $orphaned_ids = $wpdb->get_col(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'revision' AND (post_parent = 0 OR post_parent NOT IN (SELECT ID FROM {$wpdb->posts} WHERE post_type != 'revision'))"
            );
            if (!empty($orphaned_ids)) {
                $revisions_to_delete = array_merge($revisions_to_delete, $orphaned_ids);
            }
        }

        if (empty($revisions_to_delete)) {
            return 0;
        }

        $revisions_to_delete = array_unique(array_map('intval', $revisions_to_delete));
        $deleted_count = 0;

        $chunks = array_chunk($revisions_to_delete, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->posts} WHERE ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
        }

        clean_post_cache($revisions_to_delete);
        return $deleted_count;
    }

    /**
     * Delete specific revisions by their IDs
     * Ensures only items of post_type = 'revision' can ever be deleted.
     *
     * @param array $revision_ids Array of revision IDs to purge
     * @return int Number of revisions deleted
     */
    public function delete_specific_revisions($revision_ids) {
        global $wpdb;

        if (empty($revision_ids) || !is_array($revision_ids)) {
            return 0;
        }

        $clean_ids = array_unique(array_filter(array_map('intval', $revision_ids)));
        if (empty($clean_ids)) {
            return 0;
        }

        // Security assertion: strictly ensure all IDs are post_type = 'revision'
        $placeholders = implode(', ', array_fill(0, count($clean_ids), '%d'));
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        $verified_ids = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE ID IN ($placeholders) AND post_type = 'revision'", $clean_ids));

        if (empty($verified_ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($verified_ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->posts} WHERE ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $rev_id) {
                clean_post_cache((int) $rev_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean auto-drafts
     *
     * @return int
     */
    public function clean_auto_drafts() {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'auto-draft'");

        if (empty($ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->posts} WHERE ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $p_id) {
                clean_post_cache((int) $p_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean trashed posts
     *
     * @return int
     */
    public function clean_trashed_posts() {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_status = 'trash'");

        if (empty($ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE post_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->comments} WHERE comment_post_ID IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->term_relationships} WHERE object_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->posts} WHERE ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $p_id) {
                clean_post_cache((int) $p_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean spam comments
     *
     * @return int
     */
    public function clean_spam_comments() {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'spam'");

        if (empty($ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->comments} WHERE comment_ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $c_id) {
                clean_comment_cache((int) $c_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean trashed comments
     *
     * @return int
     */
    public function clean_trashed_comments() {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_approved = 'trash'");

        if (empty($ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->comments} WHERE comment_ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $c_id) {
                clean_comment_cache((int) $c_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean pingbacks and trackbacks
     *
     * @return int
     */
    public function clean_pingbacks_trackbacks() {
        global $wpdb;
        $ids = $wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments} WHERE comment_type IN ('pingback', 'trackback')");

        if (empty($ids)) {
            return 0;
        }

        $deleted_count = 0;
        $chunks = array_chunk($ids, 200);
        foreach ($chunks as $chunk) {
            $chunk_placeholders = implode(', ', array_fill(0, count($chunk), '%d'));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->commentmeta} WHERE comment_id IN ($chunk_placeholders)", $chunk));
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $res = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->comments} WHERE comment_ID IN ($chunk_placeholders)", $chunk));
            if (false !== $res) {
                $deleted_count += $res;
            }
            foreach ($chunk as $c_id) {
                clean_comment_cache((int) $c_id);
            }
        }

        return $deleted_count;
    }

    /**
     * Clean orphaned postmeta
     *
     * @return int
     */
    public function clean_orphaned_postmeta() {
        global $wpdb;
        $res = $wpdb->query("DELETE pm FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL");
        return (false !== $res) ? $res : 0;
    }

    /**
     * Clean orphaned termmeta
     *
     * @return int
     */
    public function clean_orphaned_termmeta() {
        global $wpdb;
        $res = $wpdb->query("DELETE tm FROM {$wpdb->termmeta} tm LEFT JOIN {$wpdb->terms} t ON t.term_id = tm.term_id WHERE t.term_id IS NULL");
        return (false !== $res) ? $res : 0;
    }

    /**
     * Clean orphaned commentmeta
     *
     * @return int
     */
    public function clean_orphaned_commentmeta() {
        global $wpdb;
        $res = $wpdb->query("DELETE cm FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL");
        return (false !== $res) ? $res : 0;
    }

    /**
     * Clean orphaned term relationships
     *
     * @return int
     */
    public function clean_orphaned_relationships() {
        global $wpdb;
        $res = $wpdb->query("DELETE tr FROM {$wpdb->term_relationships} tr LEFT JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE p.ID IS NULL");
        return (false !== $res) ? $res : 0;
    }

    /**
     * Optimize a single database table
     *
     * @param string $table_name
     * @return array
     */
    public function optimize_single_table($table_name) {
        global $wpdb;

        $table_name = preg_replace('/[^a-zA-Z0-9_]/', '', $table_name);
        $exists     = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));

        if (!$exists) {
            return array(
                'success' => false,
                /* translators: %s: Database table name */
                'message' => sprintf(__('Table "%s" does not exist.', 'purrge'), esc_html($table_name)),
            );
        }

        $safe_table = esc_sql($table_name);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $res = $wpdb->query("OPTIMIZE TABLE `$safe_table`");

        return array(
            'success' => (false !== $res),
            /* translators: %s: Database table name */
            'message' => sprintf(__('Table "%s" optimized and defragmented successfully!', 'purrge'), esc_html($table_name)),
        );
    }

    /**
     * Truncate (empty all rows) from a table
     * Core tables are strictly blocked from truncation.
     *
     * @param string $table_name
     * @return array
     */
    public function truncate_table($table_name) {
        global $wpdb;

        $table_name = preg_replace('/[^a-zA-Z0-9_]/', '', $table_name);
        $exists     = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));

        if (!$exists) {
            return array(
                'success' => false,
                /* translators: %s: Database table name */
                'message' => sprintf(__('Table "%s" does not exist.', 'purrge'), esc_html($table_name)),
            );
        }

        if (Purrge_Scanner::is_core_table($table_name)) {
            return array(
                'success' => false,
                /* translators: %s: Database table name */
                'message' => sprintf(__('Protected action: Core WordPress table "%s" cannot be truncated!', 'purrge'), esc_html($table_name)),
            );
        }

        $safe_table = esc_sql($table_name);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $res = $wpdb->query("TRUNCATE TABLE `$safe_table`");

        return array(
            'success' => (false !== $res),
            /* translators: %s: Database table name */
            'message' => sprintf(__('All rows in table "%s" have been emptied.', 'purrge'), esc_html($table_name)),
        );
    }

    /**
     * Drop (permanently delete) a table
     * Core tables are strictly blocked from dropping.
     *
     * @param string $table_name
     * @return array
     */
    public function drop_table($table_name) {
        global $wpdb;

        $table_name = preg_replace('/[^a-zA-Z0-9_]/', '', $table_name);
        $exists     = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));

        if (!$exists) {
            return array(
                'success' => false,
                /* translators: %s: Database table name */
                'message' => sprintf(__('Table "%s" does not exist.', 'purrge'), esc_html($table_name)),
            );
        }

        if (Purrge_Scanner::is_core_table($table_name)) {
            return array(
                'success' => false,
                /* translators: %s: Database table name */
                'message' => sprintf(__('Protected action: Core WordPress table "%s" cannot be dropped!', 'purrge'), esc_html($table_name)),
            );
        }

        $safe_table = esc_sql($table_name);
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $res = $wpdb->query("DROP TABLE `$safe_table`");

        return array(
            'success' => (false !== $res),
            /* translators: %s: Database table name */
            'message' => sprintf(__('Table "%s" was permanently dropped from the database.', 'purrge'), esc_html($table_name)),
        );
    }

    /**
     * Optimize database tables with overhead
     *
     * @return int Number of tables optimized
     */
    public function optimize_tables() {
        global $wpdb;

        $tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A);
        $optimized_count = 0;

        if (!empty($tables)) {
            foreach ($tables as $table) {
                $name = $table['Name'];
                // Only touch current WP prefix tables with overhead
                if (0 === strpos($name, $wpdb->prefix) && (float) $table['Data_free'] > 0) {
                    $clean_name = esc_sql($name);
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $wpdb->query("OPTIMIZE TABLE `$clean_name`");
                    $optimized_count++;
                }
            }
        }

        return $optimized_count;
    }

    /**
     * Get user-friendly cleanup success message
     *
     * @param string $target Target name
     * @param int    $count Number of items removed
     * @return string
     */
    private function get_clean_message($target, $count) {
        if ($count <= 0) {
            return __('Everything was already clean! No items needed removal.', 'purrge');
        }

        switch ($target) {
            case 'expired_transients':
                /* translators: %d: Number of expired transient rows */
                return sprintf(_n('Purrged %d expired transient row.', 'Purrged %d expired transient rows.', $count, 'purrge'), $count);
            case 'all_transients':
                /* translators: %d: Number of transient rows */
                return sprintf(_n('Flushed %d transient row.', 'Flushed %d transient rows.', $count, 'purrge'), $count);
            case 'post_revisions':
                /* translators: %d: Number of old post revisions */
                return sprintf(_n('Purrged %d old post revision.', 'Purrged %d old post revisions.', $count, 'purrge'), $count);
            case 'auto_drafts':
                /* translators: %d: Number of auto-drafts */
                return sprintf(_n('Removed %d auto-draft.', 'Removed %d auto-drafts.', $count, 'purrge'), $count);
            case 'trashed_posts':
                /* translators: %d: Number of trashed posts */
                return sprintf(_n('Emptied %d trashed post.', 'Emptied %d trashed posts.', $count, 'purrge'), $count);
            case 'spam_comments':
                /* translators: %d: Number of spam comments */
                return sprintf(_n('Purrged %d spam comment.', 'Purrged %d spam comments.', $count, 'purrge'), $count);
            case 'trashed_comments':
                /* translators: %d: Number of trashed comments */
                return sprintf(_n('Emptied %d trashed comment.', 'Emptied %d trashed comments.', $count, 'purrge'), $count);
            case 'pingbacks_trackbacks':
                /* translators: %d: Number of pingbacks/trackbacks */
                return sprintf(_n('Removed %d pingback/trackback.', 'Removed %d pingbacks/trackbacks.', $count, 'purrge'), $count);
            case 'orphaned_postmeta':
                /* translators: %d: Number of orphaned post meta rows */
                return sprintf(_n('Cleaned %d orphaned post meta row.', 'Cleaned %d orphaned post meta rows.', $count, 'purrge'), $count);
            case 'orphaned_termmeta':
                /* translators: %d: Number of orphaned term meta rows */
                return sprintf(_n('Cleaned %d orphaned term meta row.', 'Cleaned %d orphaned term meta rows.', $count, 'purrge'), $count);
            case 'orphaned_commentmeta':
                /* translators: %d: Number of orphaned comment meta rows */
                return sprintf(_n('Cleaned %d orphaned comment meta row.', 'Cleaned %d orphaned comment meta rows.', $count, 'purrge'), $count);
            case 'orphaned_relationships':
                /* translators: %d: Number of orphaned relationship rows */
                return sprintf(_n('Cleaned %d orphaned relationship row.', 'Cleaned %d orphaned relationship rows.', $count, 'purrge'), $count);
            case 'table_overhead':
                /* translators: %d: Number of database tables */
                return sprintf(_n('Optimized %d database table overhead.', 'Optimized %d database tables and defragmented overhead.', $count, 'purrge'), $count);
            default:
                /* translators: %d: Number of clutter items */
                return sprintf(__('Purrged %d clutter items successfully.', 'purrge'), $count);
        }
    }
}
