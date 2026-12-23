<?php
/**
 * Search engine class
 */

if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from raplsaich_require_table() cannot use placeholders

class RAPLSAICH_Search_Engine {

    /**
     * Cached schema info to avoid repeated schema queries per request
     */
    private static array $schema_cache = [];

    /**
     * Cached FULLTEXT index availability (per table, per request)
     */
    private static array $fulltext_cache = [];

    /**
     * Per-request cache of keyword weights, keyed by table + keyword.
     */
    private static array $weight_cache = [];

    /**
     * Bot-specific knowledge category filter (empty = all categories)
     * @var string[]
     */
    private array $knowledge_categories = [];

    /**
     * Whether to include site crawl index in search results
     */
    private bool $use_site_crawl = true;

    /**
     * Whether to include knowledge base in search results
     */
    private bool $use_knowledge = true;

    /**
     * Set bot-specific search filters.
     *
     * @param string[] $categories     Knowledge categories to include (empty = all).
     * @param bool     $use_crawl      Whether to search the site crawl index.
     * @param bool     $use_knowledge  Whether to search the knowledge base.
     */
    public function set_bot_filters(array $categories = [], bool $use_crawl = true, bool $use_knowledge = true): void {
        $this->knowledge_categories = array_filter(array_map('trim', $categories));
        $this->use_site_crawl = $use_crawl;
        $this->use_knowledge = $use_knowledge;
    }

    /**
     * Table name
     */
    private function get_table_name(): string {
        return trim(raplsaich_validated_table('raplsaich_index'), '`');
    }

    /**
     * Knowledge table name — whitelist-validated.
     */
    private function get_knowledge_table(): string {
        return trim(raplsaich_validated_table('raplsaich_knowledge'), '`');
    }

    /**
     * Get knowledge table schema info (cached per request)
     *
     * @return array{exists: bool, has_priority: bool, has_is_active: bool}
     */
    private function get_knowledge_schema(): array {
        $table = $this->get_knowledge_table();
        if (isset(self::$schema_cache[$table])) {
            return self::$schema_cache[$table];
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $table_exists = (bool) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

        // If knowledge schema migration has completed, columns are guaranteed to exist
        $schema_version = (int) get_option('raplsaich_knowledge_schema_version', 0);
        $has_priority  = $table_exists && $schema_version >= 2;
        $has_is_active = $table_exists && $schema_version >= 2;
        $has_status    = $table_exists && $schema_version >= 2;
        // Document-chunk grouping arrived in schema version 3 (1.19.0).
        $has_group     = $table_exists && $schema_version >= 3;

        // Fallback: check columns directly if migration hasn't run yet.
        // $table is whitelist-validated via get_knowledge_table() → raplsaich_validated_table().
        // Column names ('priority', 'is_active', 'status') are hardcoded literals — no external input.
        if ($table_exists && $schema_version < 2) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $has_priority = !empty($wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'priority'"));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $has_is_active = !empty($wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'is_active'"));

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $has_status = !empty($wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'status'"));
        }
        if ($table_exists && !$has_group) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $has_group = !empty($wpdb->get_results("SHOW COLUMNS FROM `{$table}` LIKE 'group_id'"));
        }

        self::$schema_cache[$table] = [
            'exists'        => $table_exists,
            'has_priority'  => $has_priority,
            'has_is_active' => $has_is_active,
            'has_status'    => $has_status,
            'has_group'     => $has_group,
        ];

        return self::$schema_cache[$table];
    }

    /**
     * Search related content (hybrid: keyword + vector)
     */
    public function search(string $query, int $limit = 3): array {
        $results = [];
        // Every answer uses at least five sources (see $cap below), so each
        // search fetches enough candidates to fill them. Fetching only
        // $limit (3 by default) left two slots that only the always-included
        // knowledge could fill.
        $fetch = max($limit, 5);

        // Knowledge base search — skip when bot disables knowledge
        $priority_knowledge = [];
        if ($this->use_knowledge) {
            // Always get knowledge (regardless of keywords)
            $knowledge_limit = max($limit * 2, 5);
            $priority_knowledge = $this->get_high_priority_knowledge($knowledge_limit);
            // Priority knowledge is not keyword-matched
            foreach ($priority_knowledge as &$pk) {
                $pk['keyword_matched'] = false;
            }
            unset($pk);
            $results = array_merge($results, $priority_knowledge);

            // Search knowledge base by keywords (additional match)
            $knowledge_results = $this->search_knowledge($query, $fetch);
            foreach ($knowledge_results as $kr) {
                $kr['keyword_matched'] = true;
                $exists = false;
                foreach ($results as &$r) {
                    if ($r['type'] === 'knowledge' && $r['title'] === $kr['title']) {
                        $r['score'] = max($r['score'], $kr['score']);
                        $r['keyword_matched'] = true;
                        $exists = true;
                        break;
                    }
                }
                unset($r);
                if (!$exists) {
                    $results[] = $kr;
                }
            }
        }

        // Search from index (keyword) — skip for greetings/chitchat or when bot disables site crawl
        $index_results = [];
        if ($this->use_site_crawl && !$this->is_greeting($query)) {
            $index_results = $this->search_index($query, $fetch);
            foreach ($index_results as &$ir) {
                $ir['keyword_matched'] = true;
            }
            unset($ir);
        }
        $results = array_merge($results, $index_results);

        // Vector search (if embedding is configured)
        $vector_results = $this->vector_search($query, $fetch);

        $slot_mode = self::knowledge_slot_mode();

        // Merge keyword + vector results
        if (!empty($vector_results)) {
            $results = $this->merge_hybrid_results($results, $vector_results, $limit, $slot_mode);
        }

        // Sort by score and return top results
        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);

        $cap = max($limit, 5);
        if ($slot_mode === 'legacy') {
            // Previous behavior: one ranked list. The always-included
            // knowledge carries much larger scores than site pages, so it
            // usually fills the slots first.
            $final_results = $this->take_results($results, $cap);
        } else {
            // Items that matched the question (by keyword, or by a vector
            // score at or above the grounding threshold, see
            // merge_hybrid_results) versus knowledge that is included on
            // every question regardless of what was asked.
            $matched         = [];
            $always_included = [];
            $other           = [];
            $rel_weights     = $this->relevance_weights($query);
            foreach ($results as $r) {
                if (!empty($r['keyword_matched'])) {
                    $r['_relevance'] = $this->relevance($r, $rel_weights);
                    $matched[] = $r;
                } elseif (($r['type'] ?? '') === 'knowledge') {
                    $always_included[] = $r;
                } else {
                    $other[] = $r; // weak vector-only hits
                }
            }

            // Order the matches by how much of the question they cover, not
            // by score: knowledge scores carry a large priority bonus, so a
            // high-priority entry that shares one word with the question
            // (often the organisation name) used to outrank the page that
            // answers it. The score only breaks ties.
            usort($matched, function ($a, $b) {
                $d = ($b['_relevance'] ?? 0) <=> ($a['_relevance'] ?? 0);
                return $d !== 0 ? $d : (($b['score'] ?? 0) <=> ($a['score'] ?? 0));
            });
            foreach ($matched as &$m) {
                unset($m['_relevance']);
            }
            unset($m);

            if ($slot_mode === 'add') {
                // B: the matched items get all the slots, and the
                // always-included knowledge is added on top of them.
                $first = $this->take_results($matched, $cap);
                $final_results = array_merge(
                    $first,
                    $this->take_results($always_included, max($limit * 2, 5), $first)
                );
            } else {
                // A (default): the matched items come first, at least
                // three of them when there are that many; the slots left
                // are filled with the always-included knowledge, highest
                // priority first, and then with any further matches.
                $take_matched = min(count($matched), max(3, $cap - count($always_included)));
                $first        = $this->take_results($matched, $take_matched);
                $rest         = array_merge($always_included, $matched, $other);
                $final_results = array_merge(
                    $first,
                    $this->take_results($rest, $cap - count($first), $first)
                );
            }
        }

        // Force add knowledge if not included in results
        $has_knowledge = false;
        foreach ($final_results as $r) {
            if ($r['type'] === 'knowledge') {
                $has_knowledge = true;
                break;
            }
        }

        if (!$has_knowledge && !empty($priority_knowledge)) {
            array_unshift($final_results, $priority_knowledge[0]);
        }

        return $final_results;
    }

    /**
     * Keyword weights used to compare matches from different sources. Taken
     * from the learned pages when there are enough of them (a larger sample
     * of the site's wording), otherwise from the knowledge base.
     *
     * @return array<string,float>
     */
    private function relevance_weights(string $query): array {
        $keywords = $this->extract_keywords($query);
        if (empty($keywords)) {
            return [];
        }
        global $wpdb;
        $tables = [];
        if ($this->use_site_crawl) {
            $tables[] = $this->get_table_name();
        }
        if ($this->use_knowledge && $this->get_knowledge_schema()['exists']) {
            $tables[] = $this->get_knowledge_table();
        }
        foreach ($tables as $table) {
            if ($table === '') {
                continue;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
            if ($rows >= 4) {
                return $this->keyword_stats($table, $keywords)['weights'];
            }
        }
        return array_fill_keys($keywords, 1.0);
    }

    /**
     * Share of the question (0–1, by keyword weight) that an item contains,
     * or its vector similarity when that is higher.
     *
     * @param array               $item    Search result.
     * @param array<string,float> $weights From relevance_weights().
     */
    private function relevance(array $item, array $weights): float {
        $coverage = 0.0;
        $total    = array_sum($weights);
        if ($total > 0) {
            $text = raplsaich_mb_strtolower(($item['title'] ?? '') . ' ' . ($item['content'] ?? ''));
            foreach ($weights as $keyword => $w) {
                if (raplsaich_mb_strpos($text, raplsaich_mb_strtolower((string) $keyword)) !== false) {
                    $coverage += $w;
                }
            }
            $coverage /= $total;
        }
        return max($coverage, (float) ($item['vector_score'] ?? 0));
    }

    /**
     * How the always-included knowledge shares the result slots with items
     * that matched the question.
     *
     * - matched_first (default): matched items first, knowledge in the slots left.
     * - add: matched items fill the slots, knowledge is added on top.
     * - legacy: one ranked list, as before 1.24.2.
     */
    public static function knowledge_slot_mode(): string {
        $settings = get_option('raplsaich_settings', []);
        $mode = is_array($settings) ? ($settings['knowledge_slot_mode'] ?? 'matched_first') : 'matched_first';
        return in_array($mode, ['matched_first', 'add', 'legacy'], true) ? $mode : 'matched_first';
    }

    /**
     * Take up to $count items in order, allowing at most two chunks of the
     * same knowledge document (counting those already in $already), so one
     * large split file cannot crowd out other sources. Chunks of a document
     * share a base title with a " (k/N)" suffix.
     */
    private function take_results(array $items, int $count, array $already = []): array {
        if ($count <= 0) {
            return [];
        }
        $per_document = [];
        $taken_keys   = [];
        foreach ($already as $r) {
            $taken_keys[($r['type'] ?? '') . ':' . ($r['title'] ?? '')] = true;
            if (($r['type'] ?? '') === 'knowledge' && class_exists('RAPLSAICH_Knowledge')) {
                $doc_key = RAPLSAICH_Knowledge::strip_chunk_suffix((string) ($r['title'] ?? ''));
                $per_document[$doc_key] = ($per_document[$doc_key] ?? 0) + 1;
            }
        }
        $out = [];
        foreach ($items as $r) {
            $key = ($r['type'] ?? '') . ':' . ($r['title'] ?? '');
            if (isset($taken_keys[$key])) {
                continue;
            }
            if (($r['type'] ?? '') === 'knowledge' && class_exists('RAPLSAICH_Knowledge')) {
                $doc_key = RAPLSAICH_Knowledge::strip_chunk_suffix((string) ($r['title'] ?? ''));
                $seen    = $per_document[$doc_key] ?? 0;
                if ($seen >= 2) {
                    continue;
                }
                $per_document[$doc_key] = $seen + 1;
            }
            $taken_keys[$key] = true;
            $out[] = $r;
            if (count($out) >= $count) {
                break;
            }
        }
        return $out;
    }

    /**
     * Perform vector similarity search if embeddings are enabled
     *
     * @param string $query User query
     * @param int    $limit Max results
     * @return array Vector search results (empty if not configured)
     */
    private function vector_search(string $query, int $limit): array {
        $settings = get_option('raplsaich_settings', []);
        if (empty($settings['embedding_enabled'])) {
            return [];
        }

        $embedding_generator = new RAPLSAICH_Embedding_Generator($settings);
        if (!$embedding_generator->is_configured()) {
            return [];
        }

        $query_embedding = $embedding_generator->generate($query);
        if (!$query_embedding) {
            return [];
        }

        $vector_search = new RAPLSAICH_Vector_Search();
        $vector_index = $this->use_site_crawl ? $vector_search->search_index($query_embedding, $limit * 3) : [];
        $vector_knowledge = $this->use_knowledge ? $vector_search->search_knowledge($query_embedding, $limit) : [];

        // Filter vector knowledge by category if bot filter is set
        if (!empty($vector_knowledge) && !empty($this->knowledge_categories)) {
            $allowed = $this->knowledge_categories;
            $vector_knowledge = array_filter($vector_knowledge, function($item) use ($allowed) {
                return in_array($item['category'] ?? '', $allowed, true);
            });
        }

        return array_merge($vector_index, array_values($vector_knowledge));
    }

    /**
     * Merge keyword search results with vector search results by rank
     * (Reciprocal Rank Fusion).
     *
     * Each list contributes 1 / (60 + rank) for the items it found, so an
     * item found by both lists ranks highest, and the best keyword hit ranks
     * level with the best vector hit. Raw scores are not mixed: cosine
     * similarities from embedding models sit close together (0.6–0.8 for
     * anything loosely related), and with the former weighted sum
     * (0.4 * keyword + 0.6 * vector) a page that matched the exact words of
     * the question (a person's name, a product code) but was not among the
     * vector hits capped out at 0.4 and was pushed out by loosely similar
     * pages once most of the index had embeddings.
     *
     * The fused value is normalised to 0–1 and scaled by the best keyword
     * score, so the result stays in the same range as before, and the
     * knowledge priority bonus is unchanged.
     *
     * @param array $keyword_results Keyword search results (with 'score')
     * @param array $vector_results  Vector search results (with 'vector_score')
     * @param int   $limit           Max results
     * @return array Merged results with hybrid scores
     */
    private function merge_hybrid_results(array $keyword_results, array $vector_results, int $limit, string $slot_mode = 'matched_first'): array {
        // Normalize keyword scores to 0-1 range
        $max_keyword = 0;
        foreach ($keyword_results as $r) {
            if ($r['score'] > $max_keyword) {
                $max_keyword = $r['score'];
            }
        }

        // Build lookup: key = "type:title" for matching
        $merged = [];

        foreach ($keyword_results as $r) {
            $key = $r['type'] . ':' . $r['title'];
            $norm_score = $max_keyword > 0 ? $r['score'] / $max_keyword : 0;
            $merged[$key] = $r;
            $merged[$key]['_keyword_norm'] = $norm_score;
            $merged[$key]['_vector_score'] = 0.0;
        }

        // A page found only by vector search is often the very page the answer
        // is grounded on, but that keyword search missed. Reference cards and the
        // sources list only show items flagged keyword_matched, so before this a
        // vector-only page could never appear as a card even though the answer
        // came from it — an unrelated keyword hit was shown instead. Flag such a
        // hit as matched when its vector score clears the same bar used for
        // grounding (grounding_min_score), so the card reflects the real source.
        // We only touch vector-only hits here; keyword hits already carry the
        // flag, and priority knowledge is intentionally left keyword_matched=false.
        $vs_settings = get_option('raplsaich_settings', []);
        $vector_card_min = (float) apply_filters(
            'raplsaich_reference_card_vector_min_score',
            (float) ($vs_settings['grounding_min_score'] ?? 0.2)
        );

        foreach ($vector_results as $vr) {
            $key = $vr['type'] . ':' . $vr['title'];
            $vs = $vr['vector_score'] ?? 0.0;

            if (isset($merged[$key])) {
                // Both keyword + vector: hybrid score. keyword_matched is already
                // set by the keyword pass; leave it as-is.
                $merged[$key]['_vector_score'] = $vs;
            } else {
                // Vector only
                $merged[$key] = $vr;
                $merged[$key]['_keyword_norm'] = 0.0;
                $merged[$key]['_vector_score'] = $vs;
                if (empty($merged[$key]['keyword_matched'])) {
                    $merged[$key]['keyword_matched'] = ($vs >= $vector_card_min);
                }
            }
        }

        // Ranks in each list (1 = best). Items absent from a list get no
        // contribution from it.
        $rrf_k = 60;
        $keyword_rank = [];
        $kw_sorted = $keyword_results;
        usort($kw_sorted, fn($a, $b) => ($b['score'] ?? 0) <=> ($a['score'] ?? 0));
        // Only items that actually matched the words of the question are
        // ranked; knowledge included on every question is not a keyword hit.
        $rank = 0;
        foreach ($kw_sorted as $r) {
            if (empty($r['keyword_matched'])) {
                continue;
            }
            $key = $r['type'] . ':' . $r['title'];
            if (!isset($keyword_rank[$key])) {
                $keyword_rank[$key] = ++$rank;
            }
        }
        $vector_rank = [];
        $vec_sorted = $vector_results;
        usort($vec_sorted, fn($a, $b) => ($b['vector_score'] ?? 0) <=> ($a['vector_score'] ?? 0));
        foreach ($vec_sorted as $i => $r) {
            $key = $r['type'] . ':' . $r['title'];
            if (!isset($vector_rank[$key])) {
                $vector_rank[$key] = $i + 1;
            }
        }
        $rrf_max = 2 / ($rrf_k + 1);
        $scale   = max($max_keyword, 1);

        // Calculate final scores
        foreach ($merged as $key => &$item) {
            $kw = $item['_keyword_norm'] ?? 0.0;
            $vs = $item['_vector_score'] ?? 0.0;

            // Preserve existing priority bonus for knowledge items
            $priority_bonus = 0;
            if ($item['type'] === 'knowledge') {
                $priority = (int) ($item['priority'] ?? 0);
                $priority_bonus = $priority * 20;
                // Keep high base score for priority knowledge
                if ($priority > 0 && $kw > 0) {
                    $priority_bonus += 100;
                }
            }

            if ($slot_mode === 'legacy') {
                // Previous weighted sum, kept for the "previous behavior" option.
                $item['score'] = (((0.4 * $kw) + (0.6 * $vs)) * $max_keyword) + $priority_bonus;
                unset($item['_keyword_norm'], $item['_vector_score']);
                continue;
            }

            $rrf = 0.0;
            if ($kw > 0 && isset($keyword_rank[$key])) {
                $rrf += 1 / ($rrf_k + $keyword_rank[$key]);
            }
            if ($vs > 0 && isset($vector_rank[$key])) {
                $rrf += 1 / ($rrf_k + $vector_rank[$key]);
            }
            // Within the same fused rank, prefer the item that matched the
            // words of the question, then the closer vector match.
            $tiebreak = (0.001 * $kw) + (0.0001 * $vs);
            $item['score'] = (($rrf / $rrf_max) + $tiebreak) * $scale + $priority_bonus;
            if ($vs > 0) {
                // Grounding and reference cards read the raw similarity.
                $item['vector_score'] = $vs;
            }

            unset($item['_keyword_norm'], $item['_vector_score']);
        }
        unset($item);

        return array_values($merged);
    }

    /**
     * Search knowledge/FAQ only (no site index)
     * Used when message limit is reached to provide FAQ-based answers
     */
    public function search_knowledge_only(string $query, int $limit = 5): array {
        if (!$this->use_knowledge) {
            return [];
        }

        $results = [];

        // Get high priority knowledge
        $priority_knowledge = $this->get_high_priority_knowledge($limit);
        $results = array_merge($results, $priority_knowledge);

        // Search knowledge base by keywords
        $knowledge_results = $this->search_knowledge($query, $limit);
        foreach ($knowledge_results as $kr) {
            $exists = false;
            foreach ($results as &$r) {
                if ($r['type'] === 'knowledge' && $r['title'] === $kr['title']) {
                    $r['score'] = max($r['score'], $kr['score']);
                    $exists = true;
                    break;
                }
            }
            unset($r);
            if (!$exists) {
                $results[] = $kr;
            }
        }

        // Sort by score and filter low-quality matches
        usort($results, fn($a, $b) => $b['score'] <=> $a['score']);
        $results = array_filter($results, fn($r) => $r['score'] >= 15);

        return array_slice(array_values($results), 0, $limit);
    }

    /**
     * Get high priority knowledge (always referenced regardless of keywords)
     * Prioritize knowledge with priority > 0, otherwise get latest knowledge
     */
    private function get_high_priority_knowledge(int $limit): array {
        global $wpdb;
        $table = $this->get_knowledge_table();
        $schema = $this->get_knowledge_schema();

        if (!$schema['exists']) {
            return [];
        }

        $has_priority  = $schema['has_priority'];
        $has_is_active = $schema['has_is_active'];
        $has_status    = $schema['has_status'];

        $where_parts = [];
        if ($has_is_active) {
            $where_parts[] = 'is_active = 1';
        }
        if ($has_status) {
            $where_parts[] = "status = 'published'";
        }
        // Bot-specific category filter
        if (!empty($this->knowledge_categories)) {
            $placeholders = implode(',', array_fill(0, count($this->knowledge_categories), '%s'));
            $where_parts[] = $wpdb->prepare("category IN ({$placeholders})", ...$this->knowledge_categories); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        // The always-included set references documents, not chunks: inject only
        // one representative row per chunked document so a large split file
        // cannot fill this quota with arbitrary chunks and crowd out the
        // keyword/vector-matched chunk. The specific chunk is added by search().
        if (!empty($schema['has_group'])) {
            $where_parts[] = '(group_id IS NULL OR chunk_index = 0)';
        }
        $where_clause = !empty($where_parts) ? 'WHERE ' . implode(' AND ', $where_parts) : '';
        $priority_column = $has_priority ? 'priority' : '0 as priority';
        $order_by = $has_priority ? 'ORDER BY priority DESC, created_at DESC' : 'ORDER BY created_at DESC';

        // Get high priority knowledge (including priority 0 = all active knowledge)
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and column names are safe internal values
        $sql = $wpdb->prepare(
            "SELECT id, title, content, category, {$priority_column}
             FROM {$table}
             {$where_clause}
             {$order_by}
             LIMIT %d",
            $limit
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($sql, ARRAY_A);

        if (empty($results)) {
            return [];
        }

        return array_map(function($item) {
            $priority = (int) ($item['priority'] ?? 0);
            $priority_boost = $priority * 20;
            // Priority 0 also has base score 50 (lower than keyword match, but always referenced)
            $base_score = $priority > 0 ? 100 : 50;
            return [
                'type'      => 'knowledge',
                'source_id' => (int) ($item['id'] ?? 0),
                'title'     => $item['title'],
                'content'   => $item['content'],
                'category'  => $item['category'] ?? '',
                'priority'  => $priority,
                'url'       => null,
                'score'     => $base_score + $priority_boost,
            ];
        }, $results);
    }

    /**
     * Search index
     */
    private function search_index(string $query, int $limit): array {
        global $wpdb;
        $table = $this->get_table_name();

        // Extract keywords
        $keywords = $this->extract_keywords($query);

        if (empty($keywords)) {
            return [];
        }

        // Leave out words found on most pages (see keyword_stats). Before,
        // a word such as the site name matched FULLTEXT on its own, so the
        // search returned arbitrary pages and never reached the LIKE search.
        $search = $this->keyword_stats($table, $keywords)['search'];

        // FULLTEXT splits words at spaces, so it cannot match Japanese,
        // Chinese or Thai words; use the LIKE search for those.
        $has_unspaced = (bool) preg_match('/[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]/u', implode(' ', $search));
        if (!$has_unspaced) {
            $fulltext_results = $this->fulltext_search($table, implode(' ', $search), $limit);
            if (!empty($fulltext_results)) {
                return $fulltext_results;
            }
        }

        // Fallback: LIKE search
        return $this->like_search($table, $keywords, $limit);
    }

    /**
     * Check if FULLTEXT index exists on the index table
     */
    private function has_fulltext_index(string $table): bool {
        if (isset(self::$fulltext_cache[$table])) {
            return self::$fulltext_cache[$table];
        }

        global $wpdb;

        // $table is whitelist-validated via get_table_name()/get_knowledge_table() → raplsaich_validated_table().
        // 'FULLTEXT' is a hardcoded literal — no external input in this query.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $indexes = $wpdb->get_results("SHOW INDEX FROM {$table} WHERE Index_type = 'FULLTEXT'", ARRAY_A);
        self::$fulltext_cache[$table] = !empty($indexes);

        return self::$fulltext_cache[$table];
    }

    /**
     * FULLTEXT search
     */
    private function fulltext_search(string $table, string $query, int $limit): array {
        // $query: space-separated keywords from search_index().
        global $wpdb;

        // Skip FULLTEXT if index doesn't exist (e.g. MariaDB version mismatch, InnoDB limitations)
        if (!$this->has_fulltext_index($table)) {
            return [];
        }

        $search_query = $query;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe internal value
        $sql = $wpdb->prepare(
            "SELECT post_id, post_type, title, content, url,
                    MATCH(title, content) AGAINST(%s IN NATURAL LANGUAGE MODE) as score
             FROM {$table}
             WHERE MATCH(title, content) AGAINST(%s IN NATURAL LANGUAGE MODE)
             ORDER BY score DESC
             LIMIT %d",
            $search_query,
            $search_query,
            $limit * 2  // Get more considering duplicates
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($sql, ARRAY_A);

        // If FULLTEXT query caused a DB error, disable for this request and fall back to LIKE
        if ($results === null && !empty($wpdb->last_error)) {
            self::$fulltext_cache[$table] = false;
            return [];
        }

        // Answers may only use posts that are public right now.
        $results = RAPLSAICH_Content_Index::filter_public($results ?: []);

        // Group by post_id (combine multiple chunks of same post)
        $grouped = $this->group_by_post($results);

        return array_map(function($item) {
            return [
                'type'      => 'index',
                'post_id'   => (int) ($item['post_id'] ?? 0),
                'post_type' => $item['post_type'] ?? '',
                'title'     => $item['title'],
                'content'   => $item['content'],
                'url'       => $item['url'],
                'score'     => (float) $item['score'],
            ];
        }, array_slice($grouped, 0, $limit));
    }

    /**
     * LIKE search (fallback)
     */
    private function like_search(string $table, array $keywords, int $limit): array {
        global $wpdb;

        // Words that appear on most pages (the site or organisation name,
        // "months", "coming"…) match nearly everything. Weight each keyword
        // by how rare it is, leave the common ones out of the WHERE clause,
        // and rank in SQL so the LIMIT keeps the best rows instead of the
        // first rows that happen to contain any keyword.
        $stats   = $this->keyword_stats($table, $keywords);
        $weights = $stats['weights'];
        $search  = $stats['search'];
        if (empty($search)) {
            return [];
        }

        $where_clauses = [];
        $where_params  = [];
        $rank_parts    = [];
        $rank_params   = [];
        foreach ($search as $keyword) {
            $like_param = '%' . $wpdb->esc_like($keyword) . '%';
            $where_clauses[] = "(title LIKE %s OR content LIKE %s)";
            $where_params[]  = $like_param;
            $where_params[]  = $like_param;
        }
        foreach ($weights as $keyword => $w) {
            $like_param    = '%' . $wpdb->esc_like((string) $keyword) . '%';
            $rank_parts[]  = '(CASE WHEN title LIKE %s THEN %f ELSE 0 END) + (CASE WHEN content LIKE %s THEN %f ELSE 0 END)';
            $rank_params[] = $like_param;
            $rank_params[] = 3 * $w;
            $rank_params[] = $like_param;
            $rank_params[] = $w;
        }

        $where  = implode(' OR ', $where_clauses);
        $rank   = implode(' + ', $rank_parts);
        $params = array_merge($rank_params, $where_params, [$limit * 3]);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and WHERE clauses are safe internal values
        $sql = $wpdb->prepare(
            "SELECT post_id, post_type, title, content, url, ({$rank}) as score
             FROM {$table}
             WHERE {$where}
             ORDER BY score DESC
             LIMIT %d",
            ...$params
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($sql, ARRAY_A);
        $results = RAPLSAICH_Content_Index::filter_public($results ?: []);
        if (empty($results)) {
            return [];
        }
        $grouped = $this->group_by_post($results);

        // Calculate score by weighted keyword matches
        foreach ($grouped as &$item) {
            $item['score'] = $this->calculate_keyword_score($item, array_keys($weights), $weights);
        }
        unset($item);

        usort($grouped, fn($a, $b) => $b['score'] <=> $a['score']);

        return array_map(function($item) {
            return [
                'type'      => 'index',
                'post_id'   => (int) ($item['post_id'] ?? 0),
                'post_type' => $item['post_type'] ?? '',
                'title'     => $item['title'],
                'content'   => $item['content'],
                'url'       => $item['url'],
                'score'     => $item['score'],
            ];
        }, array_slice($grouped, 0, $limit));
    }

    /**
     * Weight each keyword by how rare it is in $table (BM25-style inverse
     * document frequency), scaled so the rarest keyword weighs 1. A word
     * found in every row weighs almost nothing; a word found in a few rows
     * keeps its full weight, as before.
     *
     * Also returns the keywords worth searching for: all of them, minus the
     * ones found in more than half of the rows when a rarer keyword remains.
     *
     * @param string   $table       Validated table name.
     * @param string[] $keywords    Keywords.
     * @param string   $extra_where Extra SQL condition ending in "AND", already prepared.
     * @return array{weights: array<string,float>, search: string[]}
     */
    private function keyword_stats(string $table, array $keywords, string $extra_where = ''): array {
        global $wpdb;

        $keywords = array_values(array_unique(array_filter(
            array_map('strval', $keywords),
            fn($k) => raplsaich_mb_strlen($k) >= 2
        )));
        $plain = ['weights' => array_fill_keys($keywords, 1.0), 'search' => $keywords];
        if (count($keywords) < 2) {
            return $plain;
        }

        $cache_key = md5($table . '|' . $extra_where . '|' . implode("\n", $keywords));
        if (isset(self::$weight_cache[$cache_key])) {
            return self::$weight_cache[$cache_key];
        }

        $sums   = [];
        $params = [];
        foreach ($keywords as $i => $keyword) {
            $like_param = '%' . $wpdb->esc_like($keyword) . '%';
            $sums[]   = "SUM(CASE WHEN title LIKE %s OR content LIKE %s THEN 1 ELSE 0 END) AS df{$i}";
            $params[] = $like_param;
            $params[] = $like_param;
        }
        $where = $extra_where !== '' ? 'WHERE ' . preg_replace('/\s*AND\s*$/', '', $extra_where) : '';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and SQL parts are safe internal values
        $sql = $wpdb->prepare('SELECT COUNT(*) AS n, ' . implode(', ', $sums) . " FROM {$table} {$where}", ...$params);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $row = $wpdb->get_row($sql, ARRAY_A);

        $n = is_array($row) ? (int) ($row['n'] ?? 0) : 0;
        if ($n <= 0) {
            return self::$weight_cache[$cache_key] = $plain;
        }

        $idf  = [];
        $rare = [];
        foreach ($keywords as $i => $keyword) {
            $df = min($n, max(0, (int) ($row['df' . $i] ?? 0)));
            $idf[$keyword] = log(1 + ($n - $df + 0.5) / ($df + 0.5));
            if ($df * 2 <= $n) {
                $rare[] = $keyword;
            }
        }
        $max = max($idf);
        if ($max <= 0) {
            return self::$weight_cache[$cache_key] = $plain;
        }

        $weights = [];
        foreach ($idf as $keyword => $v) {
            // The floor keeps a common word from counting for nothing.
            $weights[$keyword] = max(0.02, $v / $max);
        }

        return self::$weight_cache[$cache_key] = [
            'weights' => $weights,
            // Very small tables: too few rows to tell common from rare.
            'search'  => ($n >= 4 && !empty($rare)) ? $rare : $keywords,
        ];
    }

    /**
     * Search knowledge base
     */
    private function search_knowledge(string $query, int $limit): array {
        global $wpdb;
        $table = $this->get_knowledge_table();
        $schema = $this->get_knowledge_schema();

        if (!$schema['exists']) {
            return [];
        }

        $has_priority  = $schema['has_priority'];
        $has_is_active = $schema['has_is_active'];
        $has_status    = $schema['has_status'];

        // Build conditions
        $pre_conditions = [];
        if ($has_is_active) {
            $pre_conditions[] = 'is_active = 1';
        }
        if ($has_status) {
            $pre_conditions[] = "status = 'published'";
        }
        // Bot-specific category filter
        if (!empty($this->knowledge_categories)) {
            $placeholders = implode(',', array_fill(0, count($this->knowledge_categories), '%s'));
            $pre_conditions[] = $wpdb->prepare("category IN ({$placeholders})", ...$this->knowledge_categories); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }
        $active_condition = !empty($pre_conditions) ? implode(' AND ', $pre_conditions) . ' AND' : '';
        $priority_column = $has_priority ? 'priority' : '0 as priority';

        $keywords = $this->extract_keywords($query);

        // Add original query to search (symbol removal only)
        $original_query = trim(preg_replace('/[、。！？「」『』（）\[\]【】・,.!?\'"：:；;]+/u', '', $query));
        if (raplsaich_mb_strlen($original_query) >= 2 && !in_array($original_query, $keywords, true)) {
            array_unshift($keywords, $original_query);
        }

        if (empty($keywords)) {
            return [];
        }

        // Same weighting as the page search: a word in most entries (the
        // organisation name, for example) must not pull in every entry.
        // Entries are ranked by how well they match first, then by priority;
        // ordering by priority alone kept the LIMIT from reaching the entry
        // the question was about.
        $stats   = $this->keyword_stats($table, $keywords, $active_condition);
        $weights = $stats['weights'];
        $search  = $stats['search'];
        if (empty($search)) {
            return [];
        }

        $where_clauses = [];
        $where_params  = [];
        foreach ($search as $keyword) {
            $like_param = '%' . $wpdb->esc_like($keyword) . '%';
            $where_clauses[] = "(title LIKE %s OR content LIKE %s)";
            $where_params[]  = $like_param;
            $where_params[]  = $like_param;
        }
        $rank_parts  = [];
        $rank_params = [];
        foreach ($weights as $keyword => $w) {
            $like_param    = '%' . $wpdb->esc_like((string) $keyword) . '%';
            $rank_parts[]  = '(CASE WHEN title LIKE %s THEN %f ELSE 0 END) + (CASE WHEN content LIKE %s THEN %f ELSE 0 END)';
            $rank_params[] = $like_param;
            $rank_params[] = 3 * $w;
            $rank_params[] = $like_param;
            $rank_params[] = $w;
        }

        $where     = implode(' OR ', $where_clauses);
        $rank      = implode(' + ', $rank_parts);
        $order_by  = $has_priority ? 'ORDER BY match_rank DESC, priority DESC, created_at DESC' : 'ORDER BY match_rank DESC, created_at DESC';
        $params    = array_merge($rank_params, $where_params, [$limit]);

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and SQL parts are safe internal values
        $sql = $wpdb->prepare(
            "SELECT id, title, content, category, {$priority_column}, ({$rank}) AS match_rank
             FROM {$table}
             WHERE {$active_condition} ({$where})
             {$order_by}
             LIMIT %d",
            ...$params
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($sql, ARRAY_A);

        if (empty($results)) {
            return [];
        }

        return array_map(function($item) use ($weights) {
            // Priority adds significant boost (each priority point = 20 score)
            $priority_boost = ((int) ($item['priority'] ?? 0)) * 20;
            return [
                'type'        => 'knowledge',
                'source_id'   => (int) ($item['id'] ?? 0),
                'title'       => $item['title'],
                'content'     => $item['content'],
                'category'    => $item['category'] ?? '',
                'priority'    => (int) ($item['priority'] ?? 0),
                'url'         => null,
                'score'       => $this->calculate_keyword_score($item, array_keys($weights), $weights) + 10 + $priority_boost, // Prioritize knowledge + priority boost
            ];
        }, $results);
    }

    /**
     * Check if the query is a greeting/chitchat (not an information-seeking question)
     */
    private function is_greeting(string $query): bool {
        $normalized = trim(raplsaich_mb_strtolower($query));
        // Remove trailing punctuation
        $normalized = preg_replace('/[。！？!?.…]+$/u', '', $normalized);
        $normalized = trim($normalized);

        $greetings = [
            'こんにちは', 'こんばんは', 'おはよう', 'おはようございます',
            'はじめまして', 'よろしく', 'よろしくお願いします',
            'ありがとう', 'ありがとうございます', 'どうも',
            'すみません', 'おつかれ', 'おつかれさま', 'お疲れ様',
            'やあ', 'ども', 'はーい', 'はい', 'うん',
            'hello', 'hi', 'hey', 'good morning', 'good evening',
            'good afternoon', 'thanks', 'thank you', 'bye', 'goodbye',
        ];

        return in_array($normalized, $greetings, true);
    }

    private function extract_keywords(string $text): array {
        // Remove symbols
        $text = preg_replace('/[、。！？「」『』（）\[\]【】・,.!?\'"：:；;]+/u', ' ', $text);
        $text = trim($text);

        if (empty($text)) {
            return [];
        }

        // Japanese stopwords (remove as substring)
        $jp_stopwords = ['について', 'に関して', 'とは', 'ですか', 'ください', 'ありますか', 'でしょうか', 'ですが', 'ですね', 'ですよ', 'ません', 'ました', 'します', 'される', 'している', 'された', 'できる', 'できます', 'ありません', 'おしえて', '教えて', 'どうやって', 'どのように', 'なぜ', 'どこ', 'いつ', 'だれ', 'なに', '何'];

        // Japanese particles used for splitting compound phrases
        $jp_split_particles = ['の', 'は', 'が', 'を', 'に', 'で', 'と', 'も', 'や', 'へ'];

        // Japanese particles/auxiliaries (remove at word boundary)
        $jp_particles = ['の', 'は', 'が', 'を', 'に', 'で', 'と', 'も', 'や', 'へ', 'から', 'まで', 'より', 'など', 'って', 'だと', 'では', 'には', 'とか', 'けど', 'でも'];

        // English stopwords. The list used to hold 20 words, so an everyday
        // question like "I need a stairlift" still searched for "need" — a word
        // that appears on most pages — and the keyword index returned whichever
        // page happened to use it. Function words and the verbs people open a
        // question with are removed; anything that can carry meaning on a real
        // site (help, support, cost, price, service…) is deliberately kept.
        $en_stopwords = [
            // Articles, conjunctions, prepositions
            'a', 'an', 'the', 'and', 'or', 'but', 'if', 'of', 'in', 'on', 'at',
            'to', 'for', 'with', 'from', 'by', 'as', 'than', 'then', 'so',
            // Pronouns and determiners
            'i', 'me', 'my', 'we', 'our', 'us', 'you', 'your', 'it', 'its',
            'this', 'that', 'these', 'those', 'there', 'here', 'any', 'some',
            'each', 'both', 'all',
            // Question words
            'what', 'whats', 'which', 'who', 'whom', 'whose', 'when', 'where',
            'why', 'how',
            // Auxiliaries and common verbs
            'is', 'am', 'are', 'was', 'were', 'be', 'been', 'being', 'do',
            'does', 'did', 'done', 'have', 'has', 'had', 'can', 'could',
            'will', 'would', 'shall', 'should', 'may', 'might', 'must',
            // Openers: the intent, not the subject
            'please', 'tell', 'know', 'about', 'need', 'needs', 'want',
            'wants', 'looking', 'thanks', 'thank', 'hello', 'hi', 'hey',
        ];

        $keywords = [];

        // Remove Japanese stopwords
        $cleaned = $text;
        foreach ($jp_stopwords as $sw) {
            $cleaned = str_replace($sw, ' ', $cleaned);
        }

        // Split by spaces
        $words = preg_split('/\s+/u', $cleaned, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $word = trim($word);

            // Exclude particle-only words
            if (in_array($word, $jp_particles, true)) {
                continue;
            }

            // Exclude English stopwords
            if (in_array(raplsaich_mb_strtolower($word), $en_stopwords, true)) {
                continue;
            }

            // Remove leading/trailing particles
            foreach ($jp_particles as $p) {
                if (raplsaich_mb_strlen($word) > raplsaich_mb_strlen($p)) {
                    // Remove trailing particle
                    if (raplsaich_mb_substr($word, -raplsaich_mb_strlen($p)) === $p) {
                        $word = raplsaich_mb_substr($word, 0, -raplsaich_mb_strlen($p));
                    }
                    // Remove leading particle
                    if (raplsaich_mb_substr($word, 0, raplsaich_mb_strlen($p)) === $p) {
                        $word = raplsaich_mb_substr($word, raplsaich_mb_strlen($p));
                    }
                }
            }

            // Add keywords with 2+ characters
            if (raplsaich_mb_strlen($word) >= 2) {
                $keywords[] = $word;
            }
        }

        // Split long Japanese keywords on particles to get sub-phrases
        // e.g. "AIチャットボットの料金プラン" → ["AIチャットボット", "料金プラン"]
        $sub_keywords = [];
        foreach ($keywords as $kw) {
            if (raplsaich_mb_strlen($kw) >= 6 && preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $kw)) {
                $particle_pattern = '/(' . implode('|', $jp_split_particles) . ')/u';
                $parts = preg_split($particle_pattern, $kw, -1, PREG_SPLIT_NO_EMPTY);
                if (count($parts) > 1) {
                    foreach ($parts as $part) {
                        $part = trim($part);
                        if (raplsaich_mb_strlen($part) >= 2 && !in_array($part, $keywords, true)) {
                            $sub_keywords[] = $part;
                        }
                    }
                }
            }
        }
        $keywords = array_merge($keywords, $sub_keywords);

        // Nothing left to search for. Japanese is written without spaces, so
        // joining what remains reconstructs a phrase worth matching. Doing the
        // same to English glues the words together ("how do I know" →
        // "howdoIknow"), which matches nothing and only invites a LIKE scan —
        // better to return nothing and let vector search answer the question.
        if (empty($keywords)) {
            $joined = trim(preg_replace('/\s+/u', '', $cleaned));
            if (raplsaich_mb_strlen($joined) >= 2
                && preg_match('/[\p{Hiragana}\p{Katakana}\p{Han}]/u', $joined)) {
                $keywords[] = $joined;
            }
        }

        return array_values(array_unique($keywords));
    }

    /**
     * 投稿IDでグループ化
     */
    private function group_by_post(array $results): array {
        $grouped = [];

        foreach ($results as $item) {
            $post_id = $item['post_id'];

            if (!isset($grouped[$post_id])) {
                $grouped[$post_id] = $item;
            } else {
                // Combine content if another chunk of same post
                $grouped[$post_id]['content'] .= "\n" . $item['content'];
                // Use higher score
                if ($item['score'] > $grouped[$post_id]['score']) {
                    $grouped[$post_id]['score'] = $item['score'];
                }
            }
        }

        return array_values($grouped);
    }

    /**
     * Get all distinct indexed page URLs
     */
    public function get_indexed_urls(int $limit = 20): array {
        return array_column($this->get_indexed_pages($limit), 'url');
    }

    /**
     * Get all distinct indexed pages with metadata (for content cards in "all" mode)
     */
    public function get_indexed_pages(int $limit = 20): array {
        global $wpdb;
        $table = $this->get_table_name();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT MIN(post_id) AS post_id, MIN(post_type) AS post_type, MIN(title) AS title, MIN(content) AS content, url
             FROM {$table}
             WHERE url IS NOT NULL AND url != ''
             GROUP BY url
             ORDER BY post_id DESC
             LIMIT %d",
            $limit
        ), ARRAY_A);

        $results = RAPLSAICH_Content_Index::filter_public($results ?: []);
        if (empty($results)) {
            return [];
        }

        return array_map(function ($item) {
            return [
                'type'      => 'index',
                'post_id'   => (int) ($item['post_id'] ?? 0),
                'post_type' => $item['post_type'] ?? '',
                'title'     => $item['title'] ?? '',
                'content'   => $item['content'] ?? '',
                'url'       => $item['url'],
                'score'     => 0,
            ];
        }, $results);
    }

    /**
     * キーワードマッチ数でスコア計算
     */
    private function calculate_keyword_score(array $item, array $keywords, array $weights = []): float {
        $score = 0;
        $text = raplsaich_mb_strtolower($item['title'] . ' ' . $item['content']);

        foreach ($keywords as $keyword) {
            $keyword_lower = raplsaich_mb_strtolower((string) $keyword);
            if ($keyword_lower === '') {
                continue;
            }
            // Rare keywords count fully, words found on most pages barely.
            $w = isset($weights[$keyword]) ? (float) $weights[$keyword] : 1.0;

            // Bonus if matched in title
            if (raplsaich_mb_strpos(raplsaich_mb_strtolower($item['title']), $keyword_lower) !== false) {
                $score += 3 * $w;
            }

            // Match count in body
            $count = raplsaich_mb_substr_count($text, $keyword_lower);
            $score += min($count, 5) * $w; // Max 5 points
        }

        return $score;
    }

    /**
     * コンテキスト文字列を構築
     * max_length: 最大文字数（デフォルト50000文字 ≒ 約25000トークン）
     * 現代のLLMは128K〜1Mトークンに対応しているため、十分な余裕を持たせる
     */
    public function build_context(array $results, int $max_length = 50000, string $query = ''): string {
        if (empty($results)) {
            return '';
        }

        $context_parts = [];
        $current_length = 0;
        $has_markers = false;

        foreach ($results as $result) {
            $content = $result['content'];
            $priority = $result['priority'] ?? 0;
            $is_qa = $this->is_qa_format($content);

            // Check if Q&A format content and extract relevant Q&A
            if (!empty($query) && $is_qa) {
                $relevant_qa = $this->extract_relevant_qa($content, $query);
                if (!empty($relevant_qa)) {
                    $content = $relevant_qa;
                }
            }

            // Adjust content length based on priority
            // Highest priority(100): Full text (max 10000 chars)
            // High priority(75): Max 7000 chars
            // Medium priority(50): Max 5000 chars
            // Low priority(25): Max 3000 chars
            // Normal(0): Max 2000 chars
            if ($priority >= 100) {
                $content_limit = 10000;
            } elseif ($priority >= 75) {
                $content_limit = 7000;
            } elseif ($priority >= 50) {
                $content_limit = 5000;
            } elseif ($priority >= 25) {
                $content_limit = 3000;
            } else {
                $content_limit = 2000;
            }
            $content = raplsaich_mb_substr($content, 0, $content_limit);

            // Add "..." if truncated
            if (raplsaich_mb_strlen($result['content']) > $content_limit && raplsaich_mb_strlen($content) >= $content_limit) {
                $content .= '...';
            }

            // Simpler format for Q&A (for smaller models)
            if ($is_qa) {
                $part = $content;
            } else {
                // Add priority label
                $priority_label = $priority > 0 ? " [Priority: {$priority}]" : '';

                $part = sprintf(
                    "【%s%s】\n%s",
                    $result['title'],
                    $priority_label,
                    $content
                );

                if (!empty($result['url'])) {
                    $part .= sprintf("\n(Source: %s)", $result['url']);
                }
            }

            $part_length = raplsaich_mb_strlen($part);

            if ($current_length + $part_length > $max_length) {
                break;
            }

            $context_parts[] = $part;
            $current_length += $part_length;
            if (!$is_qa) {
                $has_markers = true;
            }
        }

        $context = implode("\n\n---\n\n", $context_parts);

        // The 【title】 headings and (Source: …) lines are labels for the model.
        // Some models copy them into the answer as citations, leaving page
        // titles stuck to the end of sentences ("…zu senken Wärme."). With more
        // passages per question (1.25.0) this became frequent, so say plainly
        // that they are not part of the answer.
        if ($has_markers) {
            $context .= "\n\n[ABOUT THE LABELS ABOVE]\n"
                . "The 【title】 headings and (Source: …) lines only show where each passage comes from. "
                . "Do not copy page titles, source names or URLs into your answer as references or citations, "
                . "and do not add them after sentences. "
                . "You may link a page inside a sentence by putting the link on a fitting word, "
                . "for example \"available in our [online shop](url)\". "
                . "Never put a page title or link after the end of a sentence.";
        }

        return $context;
    }

    /**
     * Check if content is Q&A format
     */
    private function is_qa_format(string $content): bool {
        // Check if explicit Question/Answer patterns exist
        // Must have actual Q&A markers — generic "---" separators with colons are NOT sufficient
        return (
            preg_match('/Question\s*[:：]/ui', $content) && preg_match('/Answer\s*[:：]/ui', $content)
        ) || (
            preg_match('/(?:^|\n)\s*Q\s*[:：]/u', $content) && preg_match('/(?:^|\n)\s*A\s*[:：]/u', $content)
        );
    }

    /**
     * Extract relevant Q&A from Q&A format content
     */
    private function extract_relevant_qa(string $content, string $query): string {
        // Normalize query
        $query_normalized = $this->normalize_text($query);
        $query_semantic = $this->normalize_semantic($query);  // Semantic normalization
        $query_lower = raplsaich_mb_strtolower($query);

        // Extract keywords from query
        $query_keywords = $this->extract_keywords($query);

        // Extract important nouns from query (considering state before removing particles/stopwords)
        $important_nouns = $this->extract_important_nouns($query);

        // Split Q&A blocks (support multiple patterns)
        // Separated by "---" or 2+ empty lines
        $blocks = preg_split('/\n\s*-{2,}\s*\n|\r?\n\r?\n+/u', $content);

        if (empty($blocks)) {
            return '';
        }

        $scored_blocks = [];

        foreach ($blocks as $block) {
            $block = trim($block);
            if (empty($block)) {
                continue;
            }

            // Extract Question line (support multiple patterns)
            $question_line = '';
            if (preg_match('/(?:Question|Q)\s*[:：]\s*(.+?)(?:\n|$)/ui', $block, $matches)) {
                $question_line = trim($matches[1]);
            }

            // Calculate score
            $score = 0;
            $block_lower = raplsaich_mb_strtolower($block);
            $question_lower = raplsaich_mb_strtolower($question_line);
            $question_normalized = $this->normalize_text($question_line);
            $question_semantic = $this->normalize_semantic($question_line);  // Semantic normalization

            // Semantic normalization exact match (highest priority)
            if (!empty($question_semantic) && !empty($query_semantic) && $question_semantic === $query_semantic) {
                $score += 1000; // Semantic exact match
            }
            // Normalized text exact match
            elseif (!empty($question_normalized) && $question_normalized === $query_normalized) {
                $score += 950; // Character exact match
            }
            // Semantic normalization contains
            elseif (!empty($question_semantic) && raplsaich_mb_strpos($question_semantic, $query_semantic) !== false) {
                $score += 850;
            }
            elseif (!empty($query_semantic) && raplsaich_mb_strpos($query_semantic, $question_semantic) !== false) {
                $score += 800;
            }
            // Normalized text contains
            elseif (!empty($question_normalized) && raplsaich_mb_strpos($question_normalized, $query_normalized) !== false) {
                $score += 750;
            }
            elseif (!empty($query_normalized) && raplsaich_mb_strpos($query_normalized, $question_normalized) !== false) {
                $score += 700;
            }
            // Full query contained in Question line
            elseif (!empty($question_line) && raplsaich_mb_strpos($question_lower, $query_lower) !== false) {
                $score += 500;
            }
            // Full query contained in block
            elseif (raplsaich_mb_strpos($block_lower, $query_lower) !== false) {
                $score += 200;
            }

            // Important noun match (high weight)
            foreach ($important_nouns as $noun) {
                $noun_lower = raplsaich_mb_strtolower($noun);
                $noun_normalized = $this->normalize_text($noun);

                // Search in normalized Question line (also use semantic normalization)
                if (!empty($question_semantic) && raplsaich_mb_strpos($question_semantic, $noun_normalized) !== false) {
                    $score += 150; // Higher score for semantic normalization match
                } elseif (!empty($question_normalized) && raplsaich_mb_strpos($question_normalized, $noun_normalized) !== false) {
                    $score += 120; // Normalized match
                } elseif (raplsaich_mb_strpos($question_lower, $noun_lower) !== false) {
                    $score += 100; // High score if in Question line
                } elseif (raplsaich_mb_strpos($block_lower, $noun_lower) !== false) {
                    $score += 30;
                }
            }

            // Check keyword matches
            foreach ($query_keywords as $keyword) {
                $keyword_lower = raplsaich_mb_strtolower($keyword);
                if (raplsaich_mb_strpos($block_lower, $keyword_lower) !== false) {
                    $score += 20;

                    // Bonus if in Question line
                    if (raplsaich_mb_strpos($question_lower, $keyword_lower) !== false) {
                        $score += 50;
                    }
                }
            }

            if ($score > 0) {
                $scored_blocks[] = [
                    'content' => $block,
                    'score' => $score,
                    'question' => $question_line,
                ];
            }
        }

        if (empty($scored_blocks)) {
            // If no matching Q&A, return first few
            return implode("\n\n---\n\n", array_slice($blocks, 0, 5));
        }

        // Sort by score
        usort($scored_blocks, fn($a, $b) => $b['score'] <=> $a['score']);

        // If highest score is very high (exact match or high similarity), return only that Q&A
        // This prevents smaller models from mixing with other information
        if (!empty($scored_blocks) && $scored_blocks[0]['score'] >= 700) {
            // Return only exact match or very high match Q&A
            return "[EXACT MATCH - USE THIS ANSWER ONLY]\n" . $scored_blocks[0]['content'];
        }

        // Place highest score Q&A first (important for smaller models)
        $top_blocks = array_slice($scored_blocks, 0, 6);

        // Highlight highest score
        $result_parts = [];
        foreach ($top_blocks as $i => $block) {
            if ($i === 0 && $block['score'] >= 500) {
                // Mark most relevant Q&A
                $result_parts[] = "[BEST MATCH]\n" . $block['content'];
            } else {
                $result_parts[] = $block['content'];
            }
        }

        return implode("\n\n---\n\n", $result_parts);
    }

    /**
     * Normalize text (for comparison)
     */
    private function normalize_text(string $text): string {
        // Remove whitespace, symbols, question marks, etc.
        $normalized = preg_replace('/[\s\t\r\n]+/u', '', $text);
        $normalized = preg_replace('/[、。！？「」『』（）\[\]【】・,.!?\'"：:；;？！\s]+/u', '', $normalized);
        // Convert to lowercase
        $normalized = raplsaich_mb_strtolower($normalized);
        return $normalized;
    }

    /**
     * Semantic normalization (unify similar expressions)
     */
    private function normalize_semantic(string $text): string {
        // Unify similar expressions
        $replacements = [
            // Unify question patterns
            '/どのような|どんな|何の|なんの/u' => 'どんな',
            '/事|こと|もの/u' => 'こと',
            '/できますか|出来ますか|可能ですか/u' => 'できますか',
            '/ありますか|有りますか/u' => 'ありますか',
            // Unify work-related terms (to match "会計業務" → "会計")
            '/業務|作業|仕事/u' => '',
        ];

        $normalized = $text;
        foreach ($replacements as $pattern => $replacement) {
            $normalized = preg_replace($pattern, $replacement, $normalized);
        }

        // Remove whitespace and symbols
        $normalized = preg_replace('/[\s\t\r\n、。！？「」『』（）\[\]【】・,.!?\'"：:；;？！]+/u', '', $normalized);
        $normalized = raplsaich_mb_strtolower($normalized);

        return $normalized;
    }

    /**
     * Extract important nouns from query
     */
    private function extract_important_nouns(string $query): array {
        $nouns = [];

        // Remove common question patterns and extract nouns
        $patterns = [
            '/(?:は|が|を|に|で|と|も|の)?(?:どのような|どんな|何|なに)(?:事|こと|もの)?(?:を|が|に)?/u',
            '/(?:について|に関して|とは|ですか|ください|できますか|ありますか)/u',
            '/(?:教えて|おしえて|知りたい|したい)/u',
            '/(?:業務|作業|仕事)(?:は|が|を|に|で)?/u',  // "accounting work" → "accounting"
        ];

        $cleaned = $query;
        foreach ($patterns as $pattern) {
            $cleaned = preg_replace($pattern, ' ', $cleaned);
        }

        // Remove symbols
        $cleaned = preg_replace('/[、。！？「」『』（）\[\]【】・,.!?\'"：:；;]+/u', ' ', $cleaned);
        $cleaned = trim($cleaned);

        // Split by spaces and extract words with 2+ characters
        $words = preg_split('/\s+/u', $cleaned, -1, PREG_SPLIT_NO_EMPTY);

        foreach ($words as $word) {
            $word = trim($word);
            if (raplsaich_mb_strlen($word) >= 2) {
                $nouns[] = $word;
            }
        }

        return array_values(array_unique($nouns));
    }
}
