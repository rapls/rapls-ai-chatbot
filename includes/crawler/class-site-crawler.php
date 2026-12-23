<?php
/**
 * Site crawler class
 */

if (!defined('ABSPATH')) {
    exit;
}

class RAPLSAICH_Site_Crawler {

    /**
     * Transient key for crawl lock (prevent overlapping runs).
     */
    const LOCK_KEY = 'raplsaich_crawl_lock';

    /**
     * Lock timeout in seconds (1 hour).
     */
    const LOCK_TIMEOUT = 3600;

    /**
     * Option key for incremental crawl progress.
     */
    const PROGRESS_KEY = 'raplsaich_crawl_progress';

    /**
     * Content extractor
     */
    private RAPLSAICH_Content_Extractor $extractor;

    /**
     * Content chunker
     */
    private RAPLSAICH_Content_Chunker $chunker;

    /**
     * Constructor
     */
    public function __construct() {
        $this->extractor = new RAPLSAICH_Content_Extractor();
        $this->chunker = new RAPLSAICH_Content_Chunker();
    }

    /**
     * Crawl content incrementally (N posts per cron run).
     * Uses a transient lock to prevent overlapping runs.
     */
    public function crawl_all(): array {
        $settings = get_option('raplsaich_settings', []);

        if (empty($settings['crawler_enabled'])) {
            return ['skipped' => 'Crawler disabled'];
        }

        // Prevent overlapping runs
        if (get_transient(self::LOCK_KEY)) {
            return ['skipped' => 'Crawl already in progress'];
        }
        set_transient(self::LOCK_KEY, time(), self::LOCK_TIMEOUT);

        try {
            $results = $this->run_incremental_crawl($settings);
            // Record that a crawl ran now, even when this run only processed one
            // batch and the full sweep is not finished. The full-cycle marker
            // (raplsaich_last_crawl) is written separately by finish_crawl_cycle();
            // this per-run stamp is what "Last crawl" in System Health reads, so
            // the status reflects each run instead of staying "Never run yet"
            // until an entire multi-run sweep completes.
            update_option('raplsaich_last_crawl_run', current_time('mysql'), false);
            return $results;
        } finally {
            delete_transient(self::LOCK_KEY);
        }
    }

    /**
     * Manual crawl: process ALL content regardless of crawler_enabled.
     * Resets incremental progress and processes every post type in one go.
     */
    public function crawl_all_manual(): array {
        // Prevent overlapping runs
        if (get_transient(self::LOCK_KEY)) {
            return ['skipped' => 'Crawl already in progress'];
        }
        set_transient(self::LOCK_KEY, time(), self::LOCK_TIMEOUT);

        // Signal to content extractor that we are in crawl context (avoid shortcode side effects)
        if (!defined('RAPLSAICH_CRAWLING')) {
            define('RAPLSAICH_CRAWLING', true);
        }

        try {
            // Reset incremental progress so we start fresh
            delete_option(self::PROGRESS_KEY);

            $settings = get_option('raplsaich_settings', []);
            $post_types = $settings['crawler_post_types'] ?? ['post', 'page'];
            $chunk_size = $settings['crawler_chunk_size'] ?? 1000;
            $exclude_ids = array_map('absint', $settings['crawler_exclude_ids'] ?? []);

            if (in_array('all', $post_types, true)) {
                $post_types = get_post_types(['public' => true], 'names');
                unset($post_types['attachment']);
            }
            $post_types = array_values($post_types);

            $this->chunker->set_chunk_size($chunk_size);

            $results = [
                'indexed' => 0,
                'updated' => 0,
                'skipped' => 0,
                'errors'  => 0,
            ];

            foreach ($post_types as $current_type) {
                $offset = 0;
                $batch_size = 100;

                while (true) {
                    $query_args = [
                        'post_type'      => $current_type,
                        'post_status'    => 'publish',
                        'posts_per_page' => $batch_size,
                        'offset'         => $offset,
                        'fields'         => 'ids',
                        'orderby'        => 'ID',
                        'order'          => 'ASC',
                    ];
                    if (!empty($exclude_ids)) {
                        // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- exclude_ids is a small bounded set of already-indexed posts
                        $query_args['post__not_in'] = $exclude_ids;
                    }
                    $post_ids = get_posts($query_args);

                    if (empty($post_ids)) {
                        break;
                    }

                    foreach ($post_ids as $post_id) {
                        $post = get_post($post_id);
                        if (!$post) {
                            continue;
                        }
                        try {
                            $result = $this->index_post($post);
                            $results[$result]++;
                        } catch (Exception $e) {
                            $results['errors']++;
                        }
                    }

                    if (count($post_ids) < $batch_size) {
                        break;
                    }
                    $offset += $batch_size;
                }
            }

            $this->finish_crawl_cycle($results);

            return $results;
        } finally {
            delete_transient(self::LOCK_KEY);
        }
    }

    /**
     * Run one incremental batch.
     */
    private function run_incremental_crawl(array $settings): array {
        if (!defined('RAPLSAICH_CRAWLING')) {
            define('RAPLSAICH_CRAWLING', true);
        }
        $post_types = $settings['crawler_post_types'] ?? ['post', 'page'];
        $chunk_size = $settings['crawler_chunk_size'] ?? 1000;
        $batch_size = 100;
        $exclude_ids = array_map('absint', $settings['crawler_exclude_ids'] ?? []);

        // If "all" is specified, get all public post types
        if (in_array('all', $post_types, true)) {
            $post_types = get_post_types(['public' => true], 'names');
            unset($post_types['attachment']);
        }
        $post_types = array_values($post_types);

        $this->chunker->set_chunk_size($chunk_size);

        // Resume from saved progress (or start fresh)
        $progress = get_option(self::PROGRESS_KEY, null);
        $type_index = 0;
        $offset     = 0;

        if (is_array($progress)) {
            $type_index = (int) ($progress['type_index'] ?? 0);
            $offset     = (int) ($progress['offset'] ?? 0);
        }

        $results = [
            'indexed' => 0,
            'updated' => 0,
            'skipped' => 0,
            'errors'  => 0,
        ];

        // Already past the last post type — full cycle done
        if ($type_index >= count($post_types)) {
            $this->finish_crawl_cycle($results);
            return $results;
        }

        $current_type = $post_types[$type_index];

        $query_args = [
            'post_type'      => $current_type,
            'post_status'    => 'publish',
            'posts_per_page' => $batch_size,
            'offset'         => $offset,
            'fields'         => 'ids',
            'orderby'        => 'ID',
            'order'          => 'ASC',
        ];
        if (!empty($exclude_ids)) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- exclude_ids is a small bounded set of already-indexed posts
            $query_args['post__not_in'] = $exclude_ids;
        }
        $post_ids = get_posts($query_args);

        foreach ($post_ids as $post_id) {
            $post = get_post($post_id);
            if (!$post) {
                continue;
            }
            try {
                $result = $this->index_post($post);
                $results[$result]++;
            } catch (Exception $e) {
                $results['errors']++;
            }
        }

        // Advance progress
        if (count($post_ids) < $batch_size) {
            // Finished this post type — move to next
            $type_index++;
            $offset = 0;
        } else {
            $offset += $batch_size;
        }

        if ($type_index >= count($post_types)) {
            // All post types done — cycle complete
            $this->finish_crawl_cycle($results);
        } else {
            // Save progress for next cron run
            update_option(self::PROGRESS_KEY, [
                'type_index' => $type_index,
                'offset'     => $offset,
            ], false);
        }

        return $results;
    }

    /**
     * Mark a full crawl cycle as finished.
     */
    private function finish_crawl_cycle(array $results): void {
        // Posts unpublished or given a password without a save reaching
        // on_save_post() (a direct database change, an import).
        RAPLSAICH_Content_Index::delete_non_public();

        delete_option(self::PROGRESS_KEY);
        $now = current_time('mysql');
        update_option('raplsaich_last_crawl', $now);
        update_option('raplsaich_last_crawl_run', $now, false);
        update_option('raplsaich_last_crawl_results', $results);

        /**
         * Fires after a crawl cycle completes.
         *
         * @param array $results Crawl results with indexed/updated/skipped/errors counts.
         */
        do_action('raplsaich_after_crawl', $results);
    }

    /**
     * Whether a post may be learned: anyone can read it without a password.
     */
    private function is_public_post(WP_Post $post): bool {
        return $post->post_status === 'publish' && (string) $post->post_password === '';
    }

    /**
     * Index single post
     */
    public function index_post(WP_Post $post): string {
        // Only what every visitor can read. Remove what was learned before.
        if (!$this->is_public_post($post)) {
            RAPLSAICH_Content_Index::delete_by_post_id($post->ID);
            return 'skipped';
        }

        // Skip attachments
        if ($post->post_type === 'attachment') {
            return 'skipped';
        }

        // Extract content
        $content = $this->extractor->extract($post);

        if (empty(trim($content))) {
            return 'skipped';
        }

        // Calculate content hash
        $content_hash = hash('sha256', $content);

        // Skip if no changes (differential crawl)
        $settings = get_option('raplsaich_settings', []);
        $diff_crawl = raplsaich_get_ext_settings($settings)['diff_crawl_enabled'] ?? true;
        if ($diff_crawl && RAPLSAICH_Content_Index::hash_exists($post->ID, $content_hash)) {
            return 'skipped';
        }

        // Check if existing index exists
        $existing = RAPLSAICH_Content_Index::get_by_post_id($post->ID);
        $is_update = !empty($existing);

        // Delete existing index
        RAPLSAICH_Content_Index::delete_by_post_id($post->ID);

        // Split into chunks
        $chunk_size = $settings['crawler_chunk_size'] ?? 1000;
        $this->chunker->set_chunk_size($chunk_size);
        $chunks = $this->chunker->split($content);

        // Index each chunk and collect IDs
        global $wpdb;
        $chunk_ids = [];
        foreach ($chunks as $index => $chunk) {
            $insert_result = RAPLSAICH_Content_Index::create([
                'post_id'      => $post->ID,
                'post_type'    => $post->post_type,
                'title'        => $post->post_title,
                'content'      => $chunk,
                'content_hash' => $content_hash,
                'chunk_index'  => $index,
                'url'          => get_permalink($post->ID),
            ]);
            if ($insert_result && $wpdb->insert_id > 0) {
                $chunk_ids[] = $wpdb->insert_id;
            } else {
                raplsaich_rate_limited_log('crawler_insert_fail', 'RAPLSAICH Crawler: Failed to insert chunk ' . $index . ' for post ' . $post->ID);
            }
        }

        // Generate embeddings if configured
        $this->maybe_generate_embeddings($chunks, $chunk_ids);

        return $is_update ? 'updated' : 'indexed';
    }

    /**
     * Generate embeddings for newly indexed chunks (non-fatal on failure)
     *
     * @param string[] $chunks    Chunk texts
     * @param int[]    $chunk_ids Corresponding DB row IDs
     */
    private function maybe_generate_embeddings(array $chunks, array $chunk_ids): void {
        $settings = get_option('raplsaich_settings', []);
        if (empty($settings['embedding_enabled'])) {
            return;
        }

        $generator = new RAPLSAICH_Embedding_Generator($settings);
        if (!$generator->is_configured()) {
            return;
        }

        try {
            $embeddings = $generator->generate_batch($chunks);
            $missed     = false;
            foreach ($embeddings as $i => $emb) {
                if ($emb && isset($chunk_ids[$i]) && $chunk_ids[$i] > 0) {
                    RAPLSAICH_Content_Index::update_embedding(
                        $chunk_ids[$i],
                        RAPLSAICH_Vector_Search::pack_embedding($emb),
                        $generator->get_model()
                    );
                } elseif (!empty($chunk_ids[$i])) {
                    $missed = true;
                }
            }
            // Chunks that did not embed now (usually the provider's rate limit
            // during a large crawl) are filled in by the background job.
            if ($missed || count($embeddings) < count($chunk_ids)) {
                RAPLSAICH_Embedding_Generator::schedule_pending(
                    in_array('rate_limit', $generator->get_last_errors(), true)
                        ? RAPLSAICH_Embedding_Generator::PENDING_RATE_LIMIT_DELAY
                        : RAPLSAICH_Embedding_Generator::PENDING_INTERVAL
                );
            }
        } catch (Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH embedding generation error: ' . $e->getMessage());
            }
        }
    }

    /**
     * Hook on post save
     */
    public function on_save_post(int $post_id, WP_Post $post): void {
        // Ignore autosave and revisions
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        if (wp_is_post_revision($post_id)) {
            return;
        }

        // A post that is no longer public leaves the index whatever the
        // settings below say: it may have been learned before Site Learning
        // was turned off or before its type was removed from the targets.
        if (!$this->is_public_post($post)) {
            RAPLSAICH_Content_Index::delete_by_post_id($post_id);
            return;
        }

        // Check settings
        $settings = get_option('raplsaich_settings', []);
        if (empty($settings['crawler_enabled'])) {
            return;
        }

        // Check if target post type
        $post_types = $settings['crawler_post_types'] ?? ['post', 'page'];
        if (in_array('all', $post_types, true)) {
            $post_types = get_post_types(['public' => true], 'names');
            unset($post_types['attachment']);
            $post_types = array_values($post_types);
        }
        if (!in_array($post->post_type, $post_types, true)) {
            return;
        }

        // Respect exclude IDs setting
        $exclude_ids = array_map('absint', $settings['crawler_exclude_ids'] ?? []);
        if (in_array($post_id, $exclude_ids, true)) {
            return;
        }

        $this->index_post($post);
    }

    /**
     * Hook on post delete
     */
    public function on_delete_post(int $post_id): void {
        RAPLSAICH_Content_Index::delete_by_post_id($post_id);
    }

    /**
     * Get crawl status
     */
    public function get_status(): array {
        $settings = get_option('raplsaich_settings', []);
        $last_crawl = get_option('raplsaich_last_crawl', '');
        $last_crawl_run = get_option('raplsaich_last_crawl_run', '');
        $last_results = get_option('raplsaich_last_crawl_results', []);

        return [
            'enabled'        => !empty($settings['crawler_enabled']),
            'post_types'     => $settings['crawler_post_types'] ?? ['post', 'page'],
            'interval'       => $settings['crawler_interval'] ?? 'daily',
            'indexed_count'  => RAPLSAICH_Content_Index::get_count(),
            'last_crawl'     => $last_crawl,      // last completed full sweep
            'last_crawl_run' => $last_crawl_run,  // most recent run (any batch)
            'last_results'   => $last_results,
        ];
    }
}
