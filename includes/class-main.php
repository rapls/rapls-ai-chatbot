<?php
/**
 * Main plugin class
 */

if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table names from raplsaich_require_table() cannot use placeholders

class RAPLSAICH_Main {

    /**
     * Loader instance
     */
    protected $loader;

    /**
     * Plugin version
     */
    protected $version;

    /**
     * Constructor
     */
    public function __construct() {
        $this->version = RAPLSAICH_VERSION;

        $this->load_dependencies();
        $this->maybe_upgrade();
        $this->define_admin_hooks();
        $this->define_public_hooks();
        $this->define_api_hooks();
        $this->define_cron_hooks();
    }

    /**
     * Handle version upgrade process.
     *
     * Runs on every request via constructor (not just activation), so
     * upgrades apply even when files are replaced without activation hook.
     * MUST: upgrade() must stay lightweight — only version mismatch triggers it,
     * but it blocks the current request until complete.
     */
    private function maybe_upgrade() {
        $current_version = get_option('raplsaich_version', '0');

        if (version_compare($current_version, $this->version, '<')) {
            // Run lightweight upgrade (no rewrite flush).
            // Activator is require_once'd here; all model classes are already
            // available via load_dependencies() which runs before this method.
            // Upgrade must only use early WP APIs ($wpdb, options, transients).
            // Sentinel: RAPLSAICH_PLUGIN_DIR must be defined by plugin entry point.
            // MU-plugin/autoloader may trigger this benignly (not fatal).
            // Triage: single occurrence in MU setup = safe to ignore;
            // continuous updates in standard setup = investigate load order.
            // Static guard limits DB writes to 1/process.
            if (defined('WP_DEBUG') && WP_DEBUG && !defined('RAPLSAICH_PLUGIN_DIR')) {
                static $bootstrap_warned = false;
                if (!$bootstrap_warned) {
                    $bootstrap_warned = true;
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('RAPLSAICH: maybe_upgrade() called before plugin bootstrap — constants missing');
                    $now     = time();
                    $last_ts = (int) get_option('raplsaich_diag_boot_order_last_seen', 0);
                    // Throttle: update at most once per 60s across all workers.
                    // Note: last_seen may lag up to 60s behind actual occurrence.
                    if (($now - $last_ts) >= 60) {
                        // _first_seen: set only once. Strict false check avoids
                        // treating stored "0" as unset.
                        if (false === get_option('raplsaich_diag_boot_order_first_seen', false)) {
                            update_option('raplsaich_diag_boot_order_first_seen', $now, false);
                        }
                        update_option('raplsaich_diag_boot_order_last_seen', $now, false);
                    }
                }
            }
            require_once RAPLSAICH_PLUGIN_DIR . 'includes/class-activator.php';
            RAPLSAICH_Activator::upgrade();
            // Versions before 1.25.5 also learned password-protected posts.
            RAPLSAICH_Content_Index::delete_non_public();
        }
    }

    /**
     * Load dependencies
     */
    private function load_dependencies() {
        // Pro features stubs (for compatibility — skipped if Pro already loaded)
        if (!class_exists('RAPLSAICH_Extensions', false)) {
            require_once RAPLSAICH_PLUGIN_DIR . 'includes/class-extensions.php';
        }

        // Parsers
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/parsers/class-pdf-parser.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/parsers/class-docx-parser.php';

        // Models
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/models/class-conversation.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/models/class-message.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/models/class-content-index.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/models/class-knowledge.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/models/class-lead.php';

        // Utilities
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/class-cost-calculator.php';

        // Exceptions
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/exceptions/class-quota-exceeded-exception.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/exceptions/class-communication-exception.php';

        // AI Providers
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/interface-ai-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-openai-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-claude-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-gemini-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-openrouter-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-openai-compatible-provider.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/ai-providers/class-wpai-provider.php';

        // Crawler
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-content-extractor.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-content-chunker.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-embedding-generator.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-vector-search.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-search-engine.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/crawler/class-site-crawler.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/class-link-guard.php';

        // Humanizer (B-layer: AI-smell detection + scoring; detection only)
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/humanizer/class-rapls-humanizer-result.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/humanizer/class-rapls-humanizer-rules.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/humanizer/class-rapls-humanizer-detector.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/humanizer/class-rapls-humanizer-cleaner.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/humanizer/class-rapls-humanizer.php';

        // Usage control (⑤): per-actor metering + limiting (server-side, BYOK-safe)
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/usage/class-rapls-usage-actor.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/usage/class-rapls-usage-store.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/usage/class-rapls-usage-meter.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/usage/class-rapls-usage-limiter.php';

        // API
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/api/class-rest-controller.php';

        // Admin
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/admin/class-admin.php';
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/admin/class-promo-notice.php';

        // Frontend
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/frontend/class-chatbot-widget.php';

        // WP-CLI commands (ops: status / cleanup / crawl / unanswered)
        if (defined('WP_CLI') && WP_CLI) {
            require_once RAPLSAICH_PLUGIN_DIR . 'includes/cli/class-cli.php';
        }

        $this->loader = new RAPLSAICH_Loader();
    }

    /**
     * Define admin hooks
     */
    private function define_admin_hooks() {
        $admin = new RAPLSAICH_Admin();

        $this->loader->add_action('admin_menu', $admin, 'add_admin_menu');
        $this->loader->add_action('admin_notices', $admin, 'message_limit_notice');
        $this->loader->add_action('admin_notices', $admin, 'api_key_decryption_notice');
        $this->loader->add_action('admin_notices', $admin, 'retired_claude_model_notice');
        $this->loader->add_action('admin_notices', $admin, 'recaptcha_secret_decryption_notice');
        $this->loader->add_action('admin_notices', $admin, 'gemini_legacy_key_notice');
        $this->loader->add_action('admin_notices', $admin, 'settings_write_failed_notice');
        $this->loader->add_action('admin_notices', $admin, 'security_settings_notice');
        $this->loader->add_action('admin_notices', $admin, 'handoff_pending_notice');
        $this->loader->add_action('admin_notices', $admin, 'review_request_notice');
        // In-plugin promotion notice (Settings screen only): the dismiss link.
        add_action('admin_init', ['RAPLSAICH_Promo_Notice', 'handle_dismiss_request']);
        $this->loader->add_action('admin_notices', $admin, 'cost_guard_notice');
        $this->loader->add_action('admin_init', $admin, 'register_settings');
        $this->loader->add_action('admin_init', $this, 'add_privacy_policy_content');
        $this->loader->add_action('admin_init', $this, 'maybe_upgrade_database');
        $this->loader->add_action('admin_init', $admin, 'maybe_encrypt_plaintext_keys_on_init');
        $this->loader->add_action('admin_enqueue_scripts', $admin, 'enqueue_styles');
        $this->loader->add_action('admin_enqueue_scripts', $admin, 'enqueue_scripts');
        $this->loader->add_filter('update_footer', $admin, 'admin_footer_build_info', 20);

        // AJAX
        $this->loader->add_action('wp_ajax_raplsaich_manual_crawl', $admin, 'ajax_manual_crawl');
        $this->loader->add_action('wp_ajax_raplsaich_delete_index', $admin, 'ajax_delete_index');
        $this->loader->add_action('wp_ajax_raplsaich_delete_all_index', $admin, 'ajax_delete_all_index');
        $this->loader->add_action('wp_ajax_raplsaich_crawler_exclude_post', $admin, 'ajax_crawler_exclude_post');
        $this->loader->add_action('wp_ajax_raplsaich_crawler_include_post', $admin, 'ajax_crawler_include_post');
        $this->loader->add_action('wp_ajax_raplsaich_test_api', $admin, 'ajax_test_api');
        $this->loader->add_action('wp_ajax_raplsaich_apply_starter_template', $admin, 'ajax_apply_starter_template');
        $this->loader->add_action('wp_ajax_raplsaich_clear_unanswered', $admin, 'ajax_clear_unanswered');
        // NOTE: action is *_draft — Pro registers wp_ajax_raplsaich_generate_faq
        // for its own knowledge-gap FAQ generator; the names must not collide.
        $this->loader->add_action('wp_ajax_raplsaich_generate_faq_draft', $admin, 'ajax_generate_faq');
        $this->loader->add_action('wp_ajax_raplsaich_save_faq_draft', $admin, 'ajax_save_faq_draft');
        $this->loader->add_action('wp_ajax_raplsaich_onboard_openrouter_test', $admin, 'ajax_onboard_openrouter_test');
        $this->loader->add_action('wp_ajax_raplsaich_onboard_gemini_test', $admin, 'ajax_onboard_gemini_test');
        $this->loader->add_action('wp_ajax_raplsaich_get_conversation_messages', $admin, 'ajax_get_conversation_messages');
        $this->loader->add_action('wp_ajax_raplsaich_delete_conversation', $admin, 'ajax_delete_conversation');
        $this->loader->add_action('wp_ajax_raplsaich_archive_conversation', $admin, 'ajax_archive_conversation');
        $this->loader->add_action('wp_ajax_raplsaich_unarchive_conversation', $admin, 'ajax_unarchive_conversation');
        $this->loader->add_action('wp_ajax_raplsaich_delete_conversations_bulk', $admin, 'ajax_delete_conversations_bulk');
        $this->loader->add_action('wp_ajax_raplsaich_delete_all_conversations', $admin, 'ajax_delete_all_conversations');
        $this->loader->add_action('wp_ajax_raplsaich_reset_handoff', $admin, 'ajax_reset_handoff');

        // Knowledge AJAX
        $this->loader->add_action('wp_ajax_raplsaich_add_knowledge', $admin, 'ajax_add_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_import_knowledge', $admin, 'ajax_import_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_get_knowledge', $admin, 'ajax_get_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_update_knowledge', $admin, 'ajax_update_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_delete_knowledge', $admin, 'ajax_delete_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_toggle_knowledge', $admin, 'ajax_toggle_knowledge');
        $this->loader->add_action('wp_ajax_raplsaich_update_priority', $admin, 'ajax_update_priority');

        // Embedding AJAX
        $this->loader->add_action('wp_ajax_raplsaich_generate_embeddings', $admin, 'ajax_generate_embeddings');
        $this->loader->add_action('wp_ajax_raplsaich_clear_embeddings', $admin, 'ajax_clear_embeddings');
        $this->loader->add_action('wp_ajax_raplsaich_embedding_status', $admin, 'ajax_embedding_status');

        // Settings import/export/reset AJAX
        $this->loader->add_action('wp_ajax_raplsaich_export_settings', $admin, 'ajax_export_settings');
        $this->loader->add_action('wp_ajax_raplsaich_import_settings', $admin, 'ajax_import_settings');
        $this->loader->add_action('wp_ajax_raplsaich_reset_settings', $admin, 'ajax_reset_settings');
        $this->loader->add_action('wp_ajax_raplsaich_reset_usage', $admin, 'ajax_reset_usage');

        // Session reset AJAX
        $this->loader->add_action('wp_ajax_raplsaich_reset_sessions', $admin, 'ajax_reset_sessions');

        // Model fetch AJAX
        $this->loader->add_action('wp_ajax_raplsaich_fetch_models', $admin, 'ajax_fetch_models');

        // Dismiss security notice
        $this->loader->add_action('wp_ajax_raplsaich_dismiss_security_notice', $admin, 'ajax_dismiss_security_notice');

        // Dismiss Gemini 3 preview rate-limit notice (System Health)
        $this->loader->add_action('wp_ajax_raplsaich_dismiss_g3_notice', $admin, 'ajax_dismiss_g3_notice');

        // MCP API key generation
        $this->loader->add_action('wp_ajax_raplsaich_generate_mcp_key', $admin, 'ajax_generate_mcp_key');
    }

    /**
     * Define public hooks
     */
    private function define_public_hooks() {
        $widget = new RAPLSAICH_Chatbot_Widget();

        $this->loader->add_action('wp_enqueue_scripts', $widget, 'enqueue_styles');
        $this->loader->add_action('wp_enqueue_scripts', $widget, 'enqueue_scripts');
        $this->loader->add_action('wp_footer', $widget, 'render_widget');

        // Shortcode [rapls_chatbot] and [raplsaich_chatbot] for inline embedding
        add_shortcode('rapls_chatbot', [$widget, 'render_shortcode']);
        add_shortcode('raplsaich_chatbot', [$widget, 'render_shortcode']);

        // Gutenberg block (server-side rendered, wraps the shortcode)
        add_action('init', function () {
            register_block_type(RAPLSAICH_PLUGIN_DIR . 'includes/block');
            // No path: the JSON comes from the WordPress.org language pack,
            // like the .mo. Pointing at languages/ would look for a file the
            // package no longer carries.
            wp_set_script_translations(
                'rapls-ai-chatbot-chatbot-editor-script',
                'rapls-ai-chatbot'
            );
        });

        // Cross-site embed endpoint: ?raplsaich_embed=1
        add_filter('query_vars', function ($vars) {
            $vars[] = 'raplsaich_embed';
            return $vars;
        });
        $this->loader->add_action('template_redirect', $widget, 'maybe_render_embed_page');
    }

    /**
     * Define REST API hooks
     */
    private function define_api_hooks() {
        $api = new RAPLSAICH_REST_Controller();

        $this->loader->add_action('rest_api_init', $api, 'register_routes');

        // MCP Server (conditional on setting)
        $settings = get_option('raplsaich_settings', []);
        if (!empty($settings['mcp_enabled'])) {
            require_once RAPLSAICH_PLUGIN_DIR . 'includes/mcp/class-mcp-tool-registry.php';
            require_once RAPLSAICH_PLUGIN_DIR . 'includes/mcp/class-mcp-server.php';
            $mcp = new RAPLSAICH_MCP_Server();
            $this->loader->add_action('rest_api_init', $mcp, 'register_routes');
        }
    }

    /**
     * Register custom cron schedules (monthly).
     *
     * @param array $schedules Existing schedules.
     * @return array
     */
    public function add_cron_schedules($schedules) {
        // Guard against pre-init translation: wp_schedule_event() from Pro plugin
        // at plugins_loaded applies this filter before WP 6.7's textdomain is ready.
        $i18n_ready = did_action('init');
        if (!isset($schedules['monthly'])) {
            $schedules['monthly'] = [
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => $i18n_ready ? __('Monthly', 'rapls-ai-chatbot') : 'Monthly',
            ];
        }
        if (!isset($schedules['raplsaich_half_hourly'])) {
            $schedules['raplsaich_half_hourly'] = [
                'interval' => 30 * MINUTE_IN_SECONDS,
                'display'  => $i18n_ready ? __('Every 30 minutes', 'rapls-ai-chatbot') : 'Every 30 minutes',
            ];
        }
        return $schedules;
    }

    /**
     * Define cron hooks
     */
    private function define_cron_hooks() {
        // Register custom schedules
        $this->loader->add_filter('cron_schedules', $this, 'add_cron_schedules');

        // Cleanup is always registered
        $this->loader->add_action('raplsaich_cleanup_old_conversations', $this, 'cleanup_old_conversations');

        // Weekly admin summary email (opt-in; scheduling synced in admin)
        $this->loader->add_action('raplsaich_weekly_summary', $this, 'send_weekly_summary');

        // Crawler hooks deferred to init so Pro singleton is available
        $this->loader->add_action('init', $this, 'maybe_register_crawler_hooks');
    }

    /**
     * Send the weekly summary email to the site admin.
     *
     * Opt-in via the weekly_summary_enabled setting. Plain text on purpose:
     * better deliverability and nothing to break in mail clients.
     */
    public function send_weekly_summary() {
        $settings = get_option('raplsaich_settings', []);
        if (empty($settings['weekly_summary_enabled'])) {
            return;
        }

        global $wpdb;
        $table_conversations = raplsaich_require_table('raplsaich_conversations', 'send_weekly_summary');
        $table_messages = raplsaich_require_table('raplsaich_messages', 'send_weekly_summary');
        if (!$table_conversations || !$table_messages) {
            return;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $convo_count = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM {$table_conversations} WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $recent_questions = $wpdb->get_col(
            "SELECT content FROM {$table_messages} WHERE role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY) ORDER BY created_at DESC LIMIT 5"
        );

        $usage = RAPLSAICH_Cost_Calculator::get_usage_stats(7);
        $reply_count = (int) ($usage['totals']['message_count'] ?? 0);
        $cost_formatted = (string) ($usage['totals']['cost_formatted'] ?? '$0.00');

        $site_name = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);

        /* translators: %s: site name */
        $subject = sprintf(__('[%s] AI Chatbot weekly summary', 'rapls-ai-chatbot'), $site_name);

        $lines = [];
        /* translators: %s: site name */
        $lines[] = sprintf(__('AI Chatbot on %s — the last 7 days:', 'rapls-ai-chatbot'), $site_name);
        $lines[] = '';
        /* translators: %d: number of conversations */
        $lines[] = sprintf(__('Conversations: %d', 'rapls-ai-chatbot'), $convo_count);
        /* translators: %d: number of AI replies */
        $lines[] = sprintf(__('AI replies: %d', 'rapls-ai-chatbot'), $reply_count);
        /* translators: %s: formatted estimated cost */
        $lines[] = sprintf(__('Estimated API cost: %s', 'rapls-ai-chatbot'), $cost_formatted);

        if (!empty($recent_questions)) {
            $lines[] = '';
            $lines[] = __('Recent visitor questions:', 'rapls-ai-chatbot');
            foreach ($recent_questions as $q) {
                $q = trim(wp_strip_all_tags((string) $q));
                if (raplsaich_mb_strlen($q) > 80) {
                    $q = raplsaich_mb_substr($q, 0, 80) . '…';
                }
                if ($q !== '') {
                    $lines[] = '- ' . $q;
                }
            }
        }

        // Content-gap report: questions the bot could not answer from site
        // content this period — the single most actionable item for admins.
        $unanswered = get_option('raplsaich_unanswered_log', []);
        if (is_array($unanswered) && !empty($unanswered)) {
            $week_ago = time() - WEEK_IN_SECONDS;
            $recent_unanswered = array_filter($unanswered, function ($entry) use ($week_ago) {
                return (int) ($entry['t'] ?? 0) >= $week_ago;
            });
            if (!empty($recent_unanswered)) {
                $lines[] = '';
                $lines[] = __('Questions the bot could not answer (consider adding content):', 'rapls-ai-chatbot');
                $shown = 0;
                foreach ($recent_unanswered as $entry) {
                    $q = trim((string) ($entry['q'] ?? ''));
                    if ($q === '') {
                        continue;
                    }
                    if (raplsaich_mb_strlen($q) > 80) {
                        $q = raplsaich_mb_substr($q, 0, 80) . '…';
                    }
                    $n = (int) ($entry['n'] ?? 1);
                    $lines[] = '- ' . $q . ($n > 1 ? ' (×' . $n . ')' : '');
                    if (++$shown >= 3) {
                        break;
                    }
                }
            }
        }

        $lines[] = '';
        /* translators: %s: dashboard URL */
        $lines[] = sprintf(__('Details: %s', 'rapls-ai-chatbot'), admin_url('admin.php?page=raplsaich-dashboard'));
        $lines[] = __('To stop these emails: Settings > Data Management > Weekly Summary Email.', 'rapls-ai-chatbot');

        wp_mail(get_option('admin_email'), $subject, implode("\n", $lines));
    }

    /**
     * Register crawler hooks (Site Learning available in all versions)
     */
    public function maybe_register_crawler_hooks() {
        $crawler = new RAPLSAICH_Site_Crawler();
        add_action('raplsaich_crawl_site', [$crawler, 'crawl_all']);
        add_action('save_post', [$crawler, 'on_save_post'], 10, 2);
        add_action('delete_post', [$crawler, 'on_delete_post']);
        add_action(RAPLSAICH_Embedding_Generator::PENDING_HOOK, ['RAPLSAICH_Embedding_Generator', 'run_pending']);

        // The daily event is scheduled on activation only. When Site Learning
        // is switched on and the event has gone missing (cron reset, a
        // migration), schedule it again so learning resumes. Admin requests
        // only, to keep the check off the front end.
        if (is_admin() && !wp_next_scheduled('raplsaich_crawl_site')) {
            $settings = get_option('raplsaich_settings', []);
            if (!empty($settings['crawler_enabled'])) {
                wp_schedule_event(time() + 300, 'daily', 'raplsaich_crawl_site');
            }
        }
    }

    /**
     * Delete old conversations
     */
    public function cleanup_old_conversations() {
        global $wpdb;

        $settings = get_option('raplsaich_settings', []);
        $pro = raplsaich_get_ext_settings($settings);

        if (!empty($pro['data_retention_enabled'])) {
            $retention_days = max(1, (int) ($pro['data_retention_days'] ?? 365));
        } else {
            $retention_days = isset($settings['retention_days']) ? (int) $settings['retention_days'] : 90;
        }

        if ($retention_days <= 0) {
            return;
        }

        // Whitelist-validated table names for raw SQL.
        $table_conversations = raplsaich_require_table('raplsaich_conversations', 'cleanup_old_conversations');
        $table_messages = raplsaich_require_table('raplsaich_messages', 'cleanup_old_conversations');
        if (!$table_conversations || !$table_messages) {
            return;
        }

        // Auto-close stale active conversations (no activity for 30 minutes)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            "UPDATE {$table_conversations} SET status = 'closed' WHERE status = 'active' AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );

        // Get old conversation IDs
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $old_conversations = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$table_conversations} WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $retention_days
        ));

        if (!empty($old_conversations)) {
            $batch_size = 1000;
            $batches = array_chunk($old_conversations, $batch_size);

            foreach ($batches as $batch) {
                $ids_placeholder = implode(',', array_fill(0, count($batch), '%d'));

                // Delete messages
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$table_messages} WHERE conversation_id IN ({$ids_placeholder})",
                    ...$batch
                ));

                // Delete conversations
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->query($wpdb->prepare(
                    "DELETE FROM {$table_conversations} WHERE id IN ({$ids_placeholder})",
                    ...$batch
                ));
            }
        }

        // Usage metering rows (⑤) — short TTL housekeeping, especially for guest
        // rows (privacy). Independent of conversation retention.
        if (class_exists('RAPLSAICH_Usage_Store')) {
            $usage_ttl = isset($settings['usage_retention_days'])
                ? max(1, (int) $settings['usage_retention_days'])
                : 30;
            RAPLSAICH_Usage_Store::cleanup($usage_ttl);
        }

        /**
         * Allow Pro plugin to extend cleanup to additional tables (leads, audit_log, etc.).
         *
         * @param int $retention_days Number of days to retain data.
         */
        do_action('raplsaich_after_cleanup', $retention_days);
    }

    /**
     * Add privacy policy content
     */
    public function add_privacy_policy_content() {
        if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
            return;
        }

        $content = sprintf(
            '<h2>%s</h2>
            <p>%s</p>
            <h3>%s</h3>
            <ul>
                <li>%s</li>
                <li>%s</li>
                <li>%s</li>
                <li>%s</li>
            </ul>
            <h3>%s</h3>
            <ul>
                <li>%s</li>
                <li>%s</li>
                <li>%s</li>
                <li>%s</li>
            </ul>
            <h3>%s</h3>
            <p>%s</p>
            <h3>%s</h3>
            <p>%s</p>',
            esc_html__( 'Rapls AI Chatbot', 'rapls-ai-chatbot' ),
            esc_html__( 'This plugin provides AI-powered chat functionality. When chat history saving is enabled, the following data may be collected and stored:', 'rapls-ai-chatbot' ),
            esc_html__( 'Data Collected', 'rapls-ai-chatbot' ),
            esc_html__( 'Chat messages (user questions and AI responses)', 'rapls-ai-chatbot' ),
            esc_html__( 'Session identifiers', 'rapls-ai-chatbot' ),
            esc_html__( 'Page URLs where conversations occurred', 'rapls-ai-chatbot' ),
            esc_html__( 'Hashed IP addresses (SHA-256, for rate limiting)', 'rapls-ai-chatbot' ),
            esc_html__( 'External Services', 'rapls-ai-chatbot' ),
            esc_html__( 'OpenAI API (api.openai.com) - for GPT model responses', 'rapls-ai-chatbot' ),
            esc_html__( 'Anthropic API (api.anthropic.com) - for Claude model responses', 'rapls-ai-chatbot' ),
            esc_html__( 'Google AI API (generativelanguage.googleapis.com) - for Gemini model responses', 'rapls-ai-chatbot' ),
            esc_html__( 'OpenRouter API (openrouter.ai) - for multi-provider model access', 'rapls-ai-chatbot' ),
            esc_html__( 'Data Retention', 'rapls-ai-chatbot' ),
            esc_html__( 'Conversation data is automatically deleted after the configured retention period. Administrators can also manually delete conversations at any time.', 'rapls-ai-chatbot' ),
            esc_html__( 'User Controls', 'rapls-ai-chatbot' ),
            esc_html__( 'Chat history saving can be disabled in the plugin settings. When disabled, no conversation data is stored.', 'rapls-ai-chatbot' )
        );

        wp_add_privacy_policy_content(
            'Rapls AI Chatbot',
            wp_kses_post( $content )
        );
    }

    /**
     * Check and upgrade database if needed
     */
    public function maybe_upgrade_database() {
        // Skip if maybe_upgrade() already ran column migrations this request
        if (get_option('raplsaich_version', '0') === RAPLSAICH_VERSION) {
            $db_version = get_option('raplsaich_db_version', '0');
            if (version_compare($db_version, RAPLSAICH_VERSION, '<')) {
                update_option('raplsaich_db_version', RAPLSAICH_VERSION);
            }
            return;
        }
        $db_version = get_option('raplsaich_db_version', '0');
        if (version_compare($db_version, RAPLSAICH_VERSION, '<')) {
            $this->upgrade_database();
            update_option('raplsaich_db_version', RAPLSAICH_VERSION);
        }
    }

    /**
     * Upgrade database schema (delegates to Activator to avoid duplication)
     */
    private function upgrade_database() {
        require_once RAPLSAICH_PLUGIN_DIR . 'includes/class-activator.php';
        RAPLSAICH_Activator::upgrade_columns();
    }

    /**
     * Run the plugin
     */
    public function run() {
        $this->loader->run();
    }

    /**
     * Get version
     */
    public function get_version() {
        return $this->version;
    }
}
