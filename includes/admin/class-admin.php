<?php
/**
 * Admin class
 */

if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- admin page display reads, nonce verified by WordPress

class RAPLSAICH_Admin {

    /**
     * Log a diagnostic event code for display in Security Diagnostics.
     * Stores last 10 events in a transient (codes only, no sensitive data).
     *
     * @param string $code Short event code (e.g. 'api_test_failed', 'import_parse_error').
     */
    public static function log_diagnostic_event(string $code): void {
        $key = 'raplsaich_diag_events';
        $events = get_transient($key);
        if (!is_array($events)) {
            $events = [];
        }
        $events[] = [
            'code' => sanitize_key($code),
            'time' => time(),
        ];
        // Keep last 10 entries
        if (count($events) > 10) {
            $events = array_slice($events, -10);
        }
        set_transient($key, $events, DAY_IN_SECONDS);
    }

    /**
     * Get the required capability for managing the plugin.
     * Filterable to allow shop_manager or other roles access.
     *
     * @return string WordPress capability string.
     */
    public static function get_manage_cap(): string {
        return (string) apply_filters('raplsaich_manage_cap', 'manage_options');
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu(): void {
        $cap = self::get_manage_cap();

        // Main menu
        add_menu_page(
            __('AI Chatbot', 'rapls-ai-chatbot'),
            __('AI Chatbot', 'rapls-ai-chatbot'),
            $cap,
            'raplsaich-dashboard',
            [$this, 'render_dashboard_page'],
            'dashicons-format-chat',
            30
        );

        // Dashboard
        add_submenu_page(
            'raplsaich-dashboard',
            __('Dashboard', 'rapls-ai-chatbot'),
            __('Dashboard', 'rapls-ai-chatbot'),
            $cap,
            'raplsaich-dashboard',
            [$this, 'render_dashboard_page']
        );

        // Settings
        add_submenu_page(
            'raplsaich-dashboard',
            __('Settings', 'rapls-ai-chatbot'),
            __('Settings', 'rapls-ai-chatbot'),
            $cap,
            'raplsaich-settings',
            [$this, 'render_settings_page']
        );

        // Knowledge
        add_submenu_page(
            'raplsaich-dashboard',
            __('Knowledge', 'rapls-ai-chatbot'),
            __('Knowledge', 'rapls-ai-chatbot'),
            $cap,
            'raplsaich-knowledge',
            [$this, 'render_knowledge_page']
        );

        // When Pro is not active, show a single "Pro Features" overview page.
        // When Pro is active, Pro plugin adds its own menus (Site Learning, Conversations, etc.)
        if (!raplsaich_is_pro_active()) {
            add_submenu_page(
                'raplsaich-dashboard',
                __('Pro Features', 'rapls-ai-chatbot'),
                __('Pro Features', 'rapls-ai-chatbot') . ' <span class="raplsaich-pro-menu-badge">PRO</span>',
                $cap,
                'raplsaich-pro-features',
                [$this, 'render_pro_features_page']
            );
        }
    }

    /**
     * Show admin notice when message limit is reached
     */
    public function message_limit_notice(): void {
        // No artificial limits — users pay their own API costs.
    }

    /**
     * Show admin notice when handoff requests are pending
     */
    public function handoff_pending_notice(): void {
        $settings = get_option('raplsaich_settings', []);
        $pro_settings = raplsaich_get_ext_settings($settings);
        if (empty($pro_settings['human_handoff_enabled'])) {
            return;
        }

        $count = RAPLSAICH_Conversation::get_handoff_count();
        if ($count <= 0) {
            return;
        }

        $conversations_url = admin_url('admin.php?page=raplsaich-conversations');
        ?>
        <div class="notice notice-warning is-dismissible" style="border-left-color: #e65100;">
            <p>
                <strong style="color: #e65100;">&#x1f6a8; <?php esc_html_e('AI Chatbot — Handoff:', 'rapls-ai-chatbot'); ?></strong>
                <?php
                printf(
                    wp_kses(
                        /* translators: %1$d: number of pending handoff conversations, %2$s: link open tag, %3$s: link close tag */
                        _n(
                            '%1$d conversation is waiting for support. %2$sView conversations%3$s',
                            '%1$d conversations are waiting for support. %2$sView conversations%3$s',
                            $count,
                            'rapls-ai-chatbot'
                        ),
                        ['a' => ['href' => []]]
                    ),
                    (int) $count,
                    '<a href="' . esc_url($conversations_url) . '">',
                    '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Whether the review request should be shown on the current screen.
     *
     * Unlike a pure time delay, this only asks sites that actually got value
     * from the plugin, so we never prompt an install that never produced a
     * single conversation (which would invite a poor review). Plugin screens
     * only, dismissible once and never shown again.
     */
    public function should_show_review_request(): bool {
        // Only to users who manage the plugin.
        if (!current_user_can(self::get_manage_cap())) {
            return false;
        }

        // Permanently dismissed already?
        if (get_option('raplsaich_review_dismissed', false)) {
            return false;
        }

        // Plugin screens only — do not spam the rest of wp-admin.
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'raplsaich') === false) {
            return false;
        }

        // Bootstrap the activation timestamp for installs that predate it.
        $activated_at = (int) get_option('raplsaich_activated_at', 0);
        if (!$activated_at) {
            $activated_at = time();
            update_option('raplsaich_activated_at', $activated_at, false);
        }

        $convos = (int) RAPLSAICH_Conversation::get_count();

        // Never ask a site that has not yet had a real conversation.
        if ($convos < 1) {
            return false;
        }

        // Usage-proven threshold (strong signal, fires regardless of age) …
        $usage_threshold = (int) apply_filters('raplsaich_review_convo_threshold', 10);
        // … or a lighter "some use + enough time has passed" fallback.
        $min_days = (int) apply_filters('raplsaich_review_min_days', 7);
        $aged_enough = (time() - $activated_at) > $min_days * DAY_IN_SECONDS;

        return $convos >= $usage_threshold || $aged_enough;
    }

    /**
     * Show the review request (see should_show_review_request()).
     *
     * While the Black Friday notice is eligible for this user, the request is
     * held back on every plugin screen: the two never appear together, and the
     * one-week campaign reaches the existing users the request would otherwise
     * cover. Once the user dismisses the campaign, or it ends, the request
     * shows under its usual conditions again.
     */
    public function review_request_notice(): void {
        if (!$this->should_show_review_request()) {
            return;
        }
        if (RAPLSAICH_Promo_Notice::bf26()->is_eligible()) {
            return;
        }

        $convos = (int) RAPLSAICH_Conversation::get_count();
        $review_url = 'https://wordpress.org/support/plugin/rapls-ai-chatbot/reviews/#new-post';
        ?>
        <div class="notice notice-success is-dismissible raplsaich-review-notice" id="raplsaich-review-notice" style="border-left-color: #ffb900;">
            <p>
                <?php
                echo wp_kses(
                    sprintf(
                        /* translators: %1$d: number of conversations handled, %2$s: five-star review link */
                        _n(
                            'Rapls AI Chatbot has already handled %1$d conversation on your site. If it has been useful, would you leave a %2$s review on WordPress.org? It genuinely helps a small plugin.',
                            'Rapls AI Chatbot has already handled %1$d conversations on your site. If it has been useful, would you leave a %2$s review on WordPress.org? It genuinely helps a small plugin.',
                            $convos,
                            'rapls-ai-chatbot'
                        ),
                        (int) $convos,
                        '<a href="' . esc_url($review_url) . '" target="_blank" rel="noopener noreferrer">&#9733;&#9733;&#9733;&#9733;&#9733;</a>'
                    ),
                    ['a' => ['href' => true, 'target' => true, 'rel' => true]]
                );
                ?>
            </p>
        </div>
        <script>jQuery(function($){$('#raplsaich-review-notice').on('click','.notice-dismiss',function(){$.post(ajaxurl,{action:'raplsaich_dismiss_review',nonce:'<?php echo esc_js(wp_create_nonce('raplsaich_dismiss_review')); ?>'});});});</script>
        <?php
    }

    /**
     * Register settings
     */
    public function register_settings(): void {
        register_setting('raplsaich_settings_group', 'raplsaich_settings', [
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);

        // Keep the weekly-summary cron in sync with its opt-in setting.
        // Done lazily here (admin_init) so the activator stays side-effect-minimal.
        $settings = get_option('raplsaich_settings', []);
        $scheduled = wp_next_scheduled('raplsaich_weekly_summary');
        if (!empty($settings['weekly_summary_enabled']) && !$scheduled) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', 'raplsaich_weekly_summary');
        } elseif (empty($settings['weekly_summary_enabled']) && $scheduled) {
            wp_unschedule_event($scheduled, 'raplsaich_weekly_summary');
        }
    }

    /**
     * Sanitize imported/merged settings values (clamp numerics, sanitize strings).
     *
     * Unlike sanitize_settings() which handles form submission (tab detection, checkboxes),
     * this method sanitizes an already-merged settings array — suitable for imports.
     *
     * @param array $settings Merged settings array
     * @param array $existing Current stored settings (for fallback values)
     * @return array Sanitized settings
     */
    public function sanitize_settings_values(array $settings, array $existing = []): array {
        // Numeric clamps (same ranges as sanitize_settings and REST controller)
        if (isset($settings['max_tokens'])) {
            $settings['max_tokens'] = max(100, min(16384, absint($settings['max_tokens'])));
        }
        if (isset($settings['temperature'])) {
            $settings['temperature'] = max(0.0, min(2.0, floatval($settings['temperature'])));
        }
        if (isset($settings['message_history_count'])) {
            $settings['message_history_count'] = max(1, min(50, absint($settings['message_history_count'])));
        }
        if (isset($settings['rate_limit'])) {
            $settings['rate_limit'] = absint($settings['rate_limit']);
        }
        if (isset($settings['rate_limit_window'])) {
            $valid_windows = [60, 300, 600, 1800, 3600, 10800, 21600, 43200, 86400];
            $val = absint($settings['rate_limit_window']);
            $settings['rate_limit_window'] = in_array($val, $valid_windows, true) ? $val : ($existing['rate_limit_window'] ?? 3600);
        }
        if (isset($settings['crawler_max_results'])) {
            $settings['crawler_max_results'] = max(1, min(20, absint($settings['crawler_max_results'])));
        }
        if (isset($settings['badge_margin_right'])) {
            $settings['badge_margin_right'] = absint($settings['badge_margin_right']);
        }
        if (isset($settings['badge_margin_bottom'])) {
            $settings['badge_margin_bottom'] = absint($settings['badge_margin_bottom']);
        }

        // Color validation
        if (isset($settings['primary_color'])) {
            $color = sanitize_hex_color($settings['primary_color']);
            $settings['primary_color'] = $color ?: '#007bff';
        }

        // String sanitization for key text fields
        $text_fields = ['system_prompt', 'quota_error_message', 'welcome_message'];
        foreach ($text_fields as $field) {
            if (isset($settings[$field])) {
                $settings[$field] = sanitize_textarea_field($settings[$field]);
            }
        }

        // Response language allowlist
        if (isset($settings['response_language'])) {
            $valid_langs = ['', 'auto', 'en', 'ja', 'zh', 'ko', 'es', 'fr', 'de', 'pt', 'it', 'ru', 'ar', 'th', 'vi'];
            if (!in_array($settings['response_language'], $valid_langs, true)) {
                $settings['response_language'] = $existing['response_language'] ?? '';
            }
        }

        // Boolean fields
        $bool_fields = ['show_on_mobile', 'dark_mode', 'markdown_enabled', 'save_history', 'show_feedback_buttons', 'humanizer_enabled', 'grounding_strict_enabled', 'usage_enabled', 'usage_guest_ip_identify', 'usage_show_remaining', 'crawler_enabled', 'consent_strict_mode', 'embedding_enabled', 'web_search_enabled', 'mcp_enabled', 'recaptcha_enabled', 'recaptcha_lazy', 'trust_cloudflare_ip', 'trust_proxy_ip', 'delete_data_on_uninstall', 'page_context_enabled', 'model_fallback_enabled', 'cost_guard_enabled', 'weekly_summary_enabled', 'visitor_delete_enabled', 'ga4_events_enabled'];
        foreach ($bool_fields as $field) {
            if (isset($settings[$field])) {
                $settings[$field] = (bool) $settings[$field];
            }
        }

        // Widget theme allowlist
        if (isset($settings['widget_theme'])) {
            $valid_themes = ['default', 'simple', 'classic', 'light', 'minimal', 'flat', 'modern', 'gradient', 'dark', 'glass', 'rounded', 'ocean', 'sunset', 'forest', 'neon', 'elegant'];
            if (!in_array($settings['widget_theme'], $valid_themes, true)) {
                $settings['widget_theme'] = $existing['widget_theme'] ?? 'default';
            }
        }

        // AI provider allowlist
        if (isset($settings['ai_provider'])) {
            $valid_providers = ['openai', 'claude', 'gemini', 'openrouter', 'wpai', 'compat'];
            if (!in_array($settings['ai_provider'], $valid_providers, true)) {
                $settings['ai_provider'] = $existing['ai_provider'] ?? 'openai';
            }
        }

        // Embedding provider allowlist
        if (isset($settings['embedding_provider'])) {
            $valid_emb_providers = ['auto', 'openai', 'gemini', 'compat'];
            if (!in_array($settings['embedding_provider'], $valid_emb_providers, true)) {
                $settings['embedding_provider'] = $existing['embedding_provider'] ?? 'auto';
            }
        }

        // Additional numeric clamps
        if (isset($settings['retention_days'])) {
            $settings['retention_days'] = max(0, min(3650, absint($settings['retention_days'])));
        }
        if (isset($settings['crawler_chunk_size'])) {
            $settings['crawler_chunk_size'] = max(100, min(10000, absint($settings['crawler_chunk_size'])));
        }
        if (isset($settings['recaptcha_threshold'])) {
            $settings['recaptcha_threshold'] = max(0.1, min(1.0, floatval($settings['recaptcha_threshold'])));
        }

        // Additional allowlists
        if (isset($settings['sources_display_mode'])) {
            if (!in_array($settings['sources_display_mode'], ['none', 'matched', 'all'], true)) {
                $settings['sources_display_mode'] = $existing['sources_display_mode'] ?? 'none';
            }
        }
        if (isset($settings['recaptcha_fail_mode'])) {
            if (!in_array($settings['recaptcha_fail_mode'], ['open', 'closed'], true)) {
                $settings['recaptcha_fail_mode'] = $existing['recaptcha_fail_mode'] ?? 'open';
            }
        }
        if (isset($settings['badge_position'])) {
            if (!in_array($settings['badge_position'], ['bottom-right', 'bottom-left', 'top-right', 'top-left'], true)) {
                $settings['badge_position'] = $existing['badge_position'] ?? 'bottom-right';
            }
        }
        if (isset($settings['crawler_interval'])) {
            if (!in_array($settings['crawler_interval'], ['hourly', 'twicedaily', 'daily', 'weekly', 'monthly'], true)) {
                $settings['crawler_interval'] = $existing['crawler_interval'] ?? 'daily';
            }
        }

        return $settings;
    }

    /**
     * Sanitize settings
     */
    public function sanitize_settings(array $input): array {
        // Load existing settings to preserve values not in the form
        $existing = get_option('raplsaich_settings', []);
        $sanitized = [];

        // AI settings
        $sanitized['ai_provider'] = sanitize_text_field($input['ai_provider'] ?? ($existing['ai_provider'] ?? 'openai'));

        // Encrypt API keys:
        //  - New value submitted → encrypt and save
        //  - Empty value → keep existing (value is never output to HTML)
        //  - Explicit delete flag → clear the key
        foreach (['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'compat_api_key'] as $key_field) {
            $delete_flag = 'delete_' . $key_field;
            if (!empty($input[$delete_flag])) {
                // Explicit deletion requested via hidden field
                $sanitized[$key_field] = '';
            } elseif (array_key_exists($key_field, $input) && $input[$key_field] !== '') {
                // New key provided
                $sanitized[$key_field] = $this->maybe_encrypt_api_key($input[$key_field]);
            } else {
                // Empty or not submitted → preserve existing
                $sanitized[$key_field] = $existing[$key_field] ?? '';
            }
        }

        // Non-blocking prefix/length validation warnings for API keys
        $key_prefixes = [
            'openai_api_key'  => ['prefixes' => ['sk-'], 'label' => 'OpenAI'],
            'claude_api_key'  => ['prefixes' => ['sk-ant-'], 'label' => 'Claude'],
            'gemini_api_key'  => ['prefixes' => ['AIza', 'AQ.'], 'label' => 'Gemini'],
            'openrouter_api_key' => ['prefixes' => ['sk-or-'], 'label' => 'OpenRouter'],
        ];
        foreach ($key_prefixes as $kf => $meta) {
            $raw = $input[$kf] ?? '';
            if ($raw === '' || !empty($input['delete_' . $kf])) {
                continue;
            }
            $matches_prefix = false;
            foreach ($meta['prefixes'] as $pfx) {
                if (strpos($raw, $pfx) === 0) {
                    $matches_prefix = true;
                    break;
                }
            }
            if (!$matches_prefix) {
                add_settings_error(
                    'raplsaich_settings',
                    'api_key_prefix_' . $kf,
                    /* translators: 1: provider name, 2: expected prefix */
                    sprintf(__('%1$s API key does not start with the expected prefix (%2$s). The key has been saved, but please verify it is correct.', 'rapls-ai-chatbot'), $meta['label'], implode(' / ', $meta['prefixes'])),
                    'warning'
                );
            }
        }

        $sanitized['openai_model'] = sanitize_text_field($input['openai_model'] ?? ($existing['openai_model'] ?? 'gpt-4o-mini'));
        $sanitized['claude_model'] = sanitize_text_field($input['claude_model'] ?? ($existing['claude_model'] ?? 'claude-haiku-4-5-20251001'));
        $sanitized['gemini_model'] = sanitize_text_field($input['gemini_model'] ?? ($existing['gemini_model'] ?? 'gemini-3.5-flash-lite'));
        $sanitized['openrouter_model'] = sanitize_text_field($input['openrouter_model'] ?? ($existing['openrouter_model'] ?? 'openrouter/auto'));
        $sanitized['wpai_model']       = sanitize_text_field($input['wpai_model'] ?? ($existing['wpai_model'] ?? ''));

        // Generic OpenAI-compatible endpoint (Qwen/DashScope, DeepSeek, Zhipu, …).
        // Base URL + model are free-text; the API key is encrypted in the loop above.
        $sanitized['compat_base_url'] = raplsaich_normalize_compat_base_url(esc_url_raw(trim($input['compat_base_url'] ?? ($existing['compat_base_url'] ?? ''))));
        $sanitized['compat_model']    = sanitize_text_field($input['compat_model'] ?? ($existing['compat_model'] ?? ''));
        // Separate embedding endpoint (a user may chat on one vendor, embed on another).
        $sanitized['compat_embedding_base_url'] = raplsaich_normalize_compat_base_url(esc_url_raw(trim($input['compat_embedding_base_url'] ?? ($existing['compat_embedding_base_url'] ?? ''))));
        $sanitized['compat_embedding_model']    = sanitize_text_field($input['compat_embedding_model'] ?? ($existing['compat_embedding_model'] ?? ''));
        $compat_dims = absint($input['compat_embedding_dimensions'] ?? ($existing['compat_embedding_dimensions'] ?? 1024));
        $sanitized['compat_embedding_dimensions'] = max(1, min(4096, $compat_dims ?: 1024));

        // Chatbot settings
        $sanitized['bot_name'] = sanitize_text_field($input['bot_name'] ?? ($existing['bot_name'] ?? 'Assistant'));
        // Avatar can be emoji or image URL
        $avatar_input = $input['bot_avatar'] ?? ($existing['bot_avatar'] ?? '🤖');
        if (filter_var($avatar_input, FILTER_VALIDATE_URL) || preg_match('/^\//', $avatar_input)) {
            $sanitized['bot_avatar'] = esc_url_raw($avatar_input);
        } else {
            $sanitized['bot_avatar'] = sanitize_text_field($avatar_input);
        }
        $sanitized['welcome_message'] = sanitize_textarea_field($input['welcome_message'] ?? ($existing['welcome_message'] ?? ''));

        // Per-language welcome messages
        $allowed_welcome_langs = ['en', 'ja', 'zh', 'ko', 'es', 'fr', 'de', 'pt', 'it', 'ru', 'ar', 'th', 'vi'];
        $sanitized['welcome_messages'] = [];
        $input_welcome = $input['welcome_messages'] ?? ($existing['welcome_messages'] ?? []);
        if (is_array($input_welcome)) {
            foreach ($input_welcome as $lang => $msg) {
                if (in_array($lang, $allowed_welcome_langs, true)) {
                    $sanitized['welcome_messages'][$lang] = sanitize_textarea_field($msg);
                }
            }
        }

        $sanitized['system_prompt'] = sanitize_textarea_field($input['system_prompt'] ?? ($existing['system_prompt'] ?? ''));
        $valid_langs = ['', 'auto', 'en', 'ja', 'zh', 'ko', 'es', 'fr', 'de', 'pt', 'it', 'ru', 'ar', 'th', 'vi'];
        $raw_lang = $input['response_language'] ?? ($existing['response_language'] ?? '');
        $sanitized['response_language'] = in_array($raw_lang, $valid_langs, true) ? $raw_lang : '';
        $sanitized['quota_error_message'] = sanitize_text_field($input['quota_error_message'] ?? ($existing['quota_error_message'] ?? ''));
        $sanitized['max_tokens'] = max(100, min(16384, absint($input['max_tokens'] ?? ($existing['max_tokens'] ?? 1000))));
        $sanitized['temperature'] = max(0.0, min(2.0, floatval($input['temperature'] ?? ($existing['temperature'] ?? 0.7))));
        $sanitized['message_history_count'] = max(1, min(50, absint($input['message_history_count'] ?? ($existing['message_history_count'] ?? 10))));

        // Context prompt settings
        $sanitized['knowledge_exact_prompt'] = sanitize_textarea_field($input['knowledge_exact_prompt'] ?? ($existing['knowledge_exact_prompt'] ?? ''));
        $sanitized['knowledge_qa_prompt'] = sanitize_textarea_field($input['knowledge_qa_prompt'] ?? ($existing['knowledge_qa_prompt'] ?? ''));
        $sanitized['site_context_prompt'] = sanitize_textarea_field($input['site_context_prompt'] ?? ($existing['site_context_prompt'] ?? ''));

        // Feature prompt settings
        $sanitized['regenerate_prompt'] = sanitize_textarea_field($input['regenerate_prompt'] ?? ($existing['regenerate_prompt'] ?? ''));
        $sanitized['feedback_good_header'] = sanitize_textarea_field($input['feedback_good_header'] ?? ($existing['feedback_good_header'] ?? ''));
        $sanitized['feedback_bad_header'] = sanitize_textarea_field($input['feedback_bad_header'] ?? ($existing['feedback_bad_header'] ?? ''));
        $sanitized['summary_prompt'] = sanitize_textarea_field($input['summary_prompt'] ?? ($existing['summary_prompt'] ?? ''));

        // Restore defaults for prompt fields when saved empty
        $defaults = self::get_all_defaults();
        $prompt_fields = [
            'welcome_message', 'system_prompt', 'quota_error_message',
            'knowledge_exact_prompt', 'knowledge_qa_prompt', 'site_context_prompt',
            'regenerate_prompt', 'feedback_good_header', 'feedback_bad_header', 'summary_prompt',
        ];
        foreach ($prompt_fields as $field) {
            if (isset($sanitized[$field]) && trim($sanitized[$field]) === '' && !empty($defaults[$field])) {
                $sanitized[$field] = $defaults[$field];
            }
        }

        // Display settings (use array_key_exists for numeric values that could be 0)
        $valid_positions = ['bottom-right', 'bottom-left', 'top-right', 'top-left'];
        $sanitized['badge_position'] = in_array($input['badge_position'] ?? '', $valid_positions)
            ? sanitize_text_field($input['badge_position'])
            : ($existing['badge_position'] ?? 'bottom-right');
        $sanitized['badge_margin_right'] = array_key_exists('badge_margin_right', $input)
            ? absint($input['badge_margin_right'])
            : ($existing['badge_margin_right'] ?? 20);
        $sanitized['badge_margin_bottom'] = array_key_exists('badge_margin_bottom', $input)
            ? absint($input['badge_margin_bottom'])
            : ($existing['badge_margin_bottom'] ?? 20);
        $sanitized['badge_margin_right_mobile'] = array_key_exists('badge_margin_right_mobile', $input)
            ? absint($input['badge_margin_right_mobile'])
            : ($existing['badge_margin_right_mobile'] ?? 20);
        $sanitized['badge_margin_bottom_mobile'] = array_key_exists('badge_margin_bottom_mobile', $input)
            ? absint($input['badge_margin_bottom_mobile'])
            : ($existing['badge_margin_bottom_mobile'] ?? 20);
        $raw_badge_size = array_key_exists('badge_size', $input) ? absint($input['badge_size']) : ($existing['badge_size'] ?? 60);
        $sanitized['badge_size'] = max(30, min(120, $raw_badge_size));
        $raw_badge_size_m = array_key_exists('badge_size_mobile', $input) ? absint($input['badge_size_mobile']) : ($existing['badge_size_mobile'] ?? $sanitized['badge_size']);
        $sanitized['badge_size_mobile'] = max(30, min(120, $raw_badge_size_m));
        $badge_label_raw = array_key_exists('badge_label', $input) ? $input['badge_label'] : ($existing['badge_label'] ?? '');
        $sanitized['badge_label'] = raplsaich_mb_substr(sanitize_text_field((string) $badge_label_raw), 0, 40);
        $sanitized['primary_color'] = sanitize_hex_color($input['primary_color'] ?? ($existing['primary_color'] ?? '#007bff')) ?: '#007bff';

        // Widget theme
        $valid_themes = ['default', 'simple', 'classic', 'light', 'minimal', 'flat', 'modern', 'gradient', 'dark', 'glass', 'rounded', 'ocean', 'sunset', 'forest', 'neon', 'elegant'];
        $sanitized['widget_theme'] = in_array($input['widget_theme'] ?? '', $valid_themes)
            ? sanitize_text_field($input['widget_theme'])
            : ($existing['widget_theme'] ?? 'default');

        // Dark mode (check if Display Settings form was submitted by checking for badge_margin_right)
        $display_form_submitted = array_key_exists('badge_margin_right', $input);
        if ($display_form_submitted) {
            $sanitized['dark_mode'] = !empty($input['dark_mode']);
        } else {
            $sanitized['dark_mode'] = $existing['dark_mode'] ?? false;
        }

        if ($display_form_submitted) {
            $sanitized['show_on_mobile'] = !empty($input['show_on_mobile']);
        } else {
            $sanitized['show_on_mobile'] = $existing['show_on_mobile'] ?? true;
        }

        if ($display_form_submitted) {
            $sanitized['ios_keyboard_fix'] = !empty($input['ios_keyboard_fix']);
        } else {
            $sanitized['ios_keyboard_fix'] = $existing['ios_keyboard_fix'] ?? false;
        }

        // Where the message box sits in the full-screen mobile view.
        $mobile_input_positions = ['bottom', 'bottom_avoid', 'top'];
        $mobile_input_position = $display_form_submitted
            ? ($input['mobile_input_position'] ?? 'bottom')
            : ($existing['mobile_input_position'] ?? 'bottom');
        $sanitized['mobile_input_position'] = in_array($mobile_input_position, $mobile_input_positions, true)
            ? $mobile_input_position
            : 'bottom';

        // Page visibility settings (checkboxes: unchecked = not present when Display form submitted)
        if ($display_form_submitted) {
            $sanitized['badge_show_on_home'] = !empty($input['badge_show_on_home']);
            $sanitized['badge_show_on_posts'] = !empty($input['badge_show_on_posts']);
            $sanitized['badge_show_on_pages'] = !empty($input['badge_show_on_pages']);
            $sanitized['badge_show_on_archives'] = !empty($input['badge_show_on_archives']);
            $sanitized['badge_show_on_other'] = !empty($input['badge_show_on_other']);
        } else {
            $sanitized['badge_show_on_home'] = $existing['badge_show_on_home'] ?? true;
            $sanitized['badge_show_on_posts'] = $existing['badge_show_on_posts'] ?? true;
            $sanitized['badge_show_on_pages'] = $existing['badge_show_on_pages'] ?? true;
            $sanitized['badge_show_on_archives'] = $existing['badge_show_on_archives'] ?? true;
            $sanitized['badge_show_on_other'] = $existing['badge_show_on_other'] ?? true;
        }
        $sanitized['badge_include_ids'] = sanitize_text_field($input['badge_include_ids'] ?? ($existing['badge_include_ids'] ?? ''));
        $sanitized['badge_exclude_ids'] = sanitize_text_field($input['badge_exclude_ids'] ?? ($existing['badge_exclude_ids'] ?? ''));

        // Handle excluded_pages - if the form was submitted (indicated by excluded_pages_submitted flag)
        // but no pages are selected, clear the array
        if (array_key_exists('excluded_pages_submitted', $input)) {
            $sanitized['excluded_pages'] = array_key_exists('excluded_pages', $input)
                ? array_map('absint', (array) $input['excluded_pages'])
                : [];
        } else {
            $sanitized['excluded_pages'] = $existing['excluded_pages'] ?? [];
        }

        // Sentinel: settings.php includes _settings_page hidden field; crawler.php does not
        $settings_page_submitted = !empty($input['_settings_page']);

        // reCAPTCHA settings — trim keys to prevent whitespace-only values passing empty checks
        if ($settings_page_submitted) {
            $sanitized['recaptcha_enabled'] = !empty($input['recaptcha_enabled']);
        } else {
            $sanitized['recaptcha_enabled'] = $existing['recaptcha_enabled'] ?? false;
        }
        $sanitized['recaptcha_site_key'] = trim(sanitize_text_field($input['recaptcha_site_key'] ?? ($existing['recaptcha_site_key'] ?? '')));
        // Encrypt reCAPTCHA secret key (preserve existing if field submitted empty)
        // Use lighter sanitization — only trim + control char removal (sanitize_text_field
        // can strip characters that may appear in reCAPTCHA secret keys).
        if (array_key_exists('recaptcha_secret_key', $input) && trim($input['recaptcha_secret_key']) !== '') {
            $secret = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input['recaptcha_secret_key']));
            $sanitized['recaptcha_secret_key'] = $this->encrypt_secret($secret);
        } else {
            $sanitized['recaptcha_secret_key'] = $existing['recaptcha_secret_key'] ?? '';
        }
        $sanitized['recaptcha_threshold'] = max(0.1, min(1.0, floatval($input['recaptcha_threshold'] ?? ($existing['recaptcha_threshold'] ?? 0.5))));
        if ($settings_page_submitted) {
            $sanitized['recaptcha_use_existing'] = !empty($input['recaptcha_use_existing']);
            $sanitized['recaptcha_lazy'] = !empty($input['recaptcha_lazy']);
        } else {
            $sanitized['recaptcha_use_existing'] = $existing['recaptcha_use_existing'] ?? false;
            $sanitized['recaptcha_lazy'] = $existing['recaptcha_lazy'] ?? false;
        }

        // History settings (save_history has hidden input in crawler.php, but guard for safety)
        if ($settings_page_submitted || array_key_exists('save_history', $input)) {
            $sanitized['save_history'] = !empty($input['save_history']);
        } else {
            $sanitized['save_history'] = $existing['save_history'] ?? true;
        }
        $sanitized['retention_days'] = max(0, min(3650, absint($input['retention_days'] ?? ($existing['retention_days'] ?? 90))));

        // Web search setting (AI Settings tab)
        if ($settings_page_submitted) {
            $sanitized['web_search_enabled'] = !empty($input['web_search_enabled']);
        } else {
            $sanitized['web_search_enabled'] = $existing['web_search_enabled'] ?? false;
        }

        // Uninstall settings
        if ($settings_page_submitted) {
            $sanitized['delete_data_on_uninstall'] = !empty($input['delete_data_on_uninstall']);
        } else {
            $sanitized['delete_data_on_uninstall'] = $existing['delete_data_on_uninstall'] ?? false;
        }

        // WP Consent API: strict mode (require Consent API for storage/tracking)
        if ($settings_page_submitted) {
            $sanitized['consent_strict_mode'] = !empty($input['consent_strict_mode']);
        } else {
            $sanitized['consent_strict_mode'] = $existing['consent_strict_mode'] ?? false;
        }

        // Rate limiting
        $sanitized['rate_limit'] = absint($input['rate_limit'] ?? ($existing['rate_limit'] ?? 20));
        $valid_windows = [60, 300, 600, 1800, 3600, 10800, 21600, 43200, 86400];
        $raw_window = absint($input['rate_limit_window'] ?? ($existing['rate_limit_window'] ?? 3600));
        $sanitized['rate_limit_window'] = in_array($raw_window, $valid_windows, true) ? $raw_window : ($existing['rate_limit_window'] ?? 3600);

        // Cloudflare IP trust
        if ($settings_page_submitted) {
            $sanitized['trust_cloudflare_ip'] = !empty($input['trust_cloudflare_ip']);
            $sanitized['trust_proxy_ip'] = !empty($input['trust_proxy_ip']);
        } else {
            $sanitized['trust_cloudflare_ip'] = $existing['trust_cloudflare_ip'] ?? false;
            $sanitized['trust_proxy_ip'] = $existing['trust_proxy_ip'] ?? false;
        }

        // reCAPTCHA failure mode
        $sanitized['recaptcha_fail_mode'] = in_array($input['recaptcha_fail_mode'] ?? '', ['open', 'closed'], true)
            ? $input['recaptcha_fail_mode']
            : ($existing['recaptcha_fail_mode'] ?? 'open');

        // Crawler settings
        // The on/off switch is on two forms: the Site Learning screen (Pro;
        // crawler_interval is always present there) and the Site Learning
        // section of the settings screen (_site_learning_toggle marks it).
        $crawler_form_submitted = array_key_exists('crawler_interval', $input)
            || !empty($input['_site_learning_toggle']);
        if ($crawler_form_submitted) {
            // Either form: checkbox unchecked = not in input = false
            $sanitized['crawler_enabled'] = !empty($input['crawler_enabled']);
        } else {
            // Other form: preserve existing value
            $sanitized['crawler_enabled'] = $existing['crawler_enabled'] ?? false;
        }
        $sanitized['crawler_post_types'] = array_key_exists('crawler_post_types', $input)
            ? array_map('sanitize_text_field', $input['crawler_post_types'])
            : ($existing['crawler_post_types'] ?? ['all']);
        $crawler_interval_raw = sanitize_text_field($input['crawler_interval'] ?? ($existing['crawler_interval'] ?? 'daily'));
        $sanitized['crawler_interval'] = in_array($crawler_interval_raw, ['hourly', 'twicedaily', 'daily', 'weekly', 'monthly'], true)
            ? $crawler_interval_raw
            : 'daily';
        $sanitized['crawler_chunk_size'] = max(100, min(10000, absint($input['crawler_chunk_size'] ?? ($existing['crawler_chunk_size'] ?? 1000))));
        $sanitized['crawler_max_results'] = max(1, min(20, absint($input['crawler_max_results'] ?? ($existing['crawler_max_results'] ?? 3))));
        $sources_mode = $input['sources_display_mode'] ?? ($existing['sources_display_mode'] ?? 'matched');
        $sanitized['sources_display_mode'] = in_array($sources_mode, ['none', 'matched', 'all'], true) ? $sources_mode : 'matched';
        // Checkbox on both the Site Learning screen (Pro; always posts
        // sources_display_mode) and the Site Learning section of the settings
        // screen (_site_learning_toggle marks it).
        // Select in the Site Learning section of the settings screen.
        $slot_mode = !empty($input['_site_learning_toggle'])
            ? ($input['knowledge_slot_mode'] ?? 'matched_first')
            : ($existing['knowledge_slot_mode'] ?? 'matched_first');
        $sanitized['knowledge_slot_mode'] = in_array($slot_mode, ['matched_first', 'add', 'legacy'], true) ? $slot_mode : 'matched_first';
        $sanitized['remove_unknown_links'] = (array_key_exists('sources_display_mode', $input) || !empty($input['_site_learning_toggle']))
            ? !empty($input['remove_unknown_links'])
            : !empty($existing['remove_unknown_links']);
        $sanitized['remove_citation_links'] = (array_key_exists('sources_display_mode', $input) || !empty($input['_site_learning_toggle']))
            ? !empty($input['remove_citation_links'])
            : !empty($existing['remove_citation_links']);
        $link_target = $input['link_target'] ?? ($existing['link_target'] ?? '_blank');
        $sanitized['link_target'] = in_array($link_target, ['_blank', '_self'], true) ? $link_target : '_blank';
        $sanitized['crawler_exclude_ids'] = array_values(array_unique(array_map(
            'absint',
            array_filter($input['crawler_exclude_ids'] ?? ($existing['crawler_exclude_ids'] ?? []))
        )));

        // Embedding settings (on AI Settings form, Crawler form, or Display form)
        // The AI Settings tab renders embedding_enabled as a checkbox — unchecked
        // boxes are omitted from POST, so detect form submission via a non-checkbox
        // field (ai_provider) to distinguish "unchecked" from "not on this form".
        $ai_form_submitted = array_key_exists('ai_provider', $input);
        if ($ai_form_submitted || $crawler_form_submitted || array_key_exists('embedding_enabled', $input)) {
            $sanitized['embedding_enabled'] = !empty($input['embedding_enabled']);
        } else {
            $sanitized['embedding_enabled'] = $existing['embedding_enabled'] ?? false;
        }
        $valid_emb_providers = ['auto', 'openai', 'gemini', 'compat'];
        $sanitized['embedding_provider'] = in_array($input['embedding_provider'] ?? '', $valid_emb_providers, true)
            ? $input['embedding_provider']
            : ($existing['embedding_provider'] ?? 'auto');

        // Markdown rendering setting (Display Settings form)
        if ($display_form_submitted) {
            $sanitized['markdown_enabled'] = !empty($input['markdown_enabled']);
        } else {
            $sanitized['markdown_enabled'] = $existing['markdown_enabled'] ?? true;
        }

        // Feedback buttons setting (Chat Settings tab)
        if ($settings_page_submitted) {
            $sanitized['show_feedback_buttons'] = !empty($input['show_feedback_buttons']);
        } else {
            $sanitized['show_feedback_buttons'] = $existing['show_feedback_buttons'] ?? false;
        }

        // Humanizer / AI-smell scoring (Chat Settings tab) — detection only.
        if ($settings_page_submitted) {
            $sanitized['humanizer_enabled'] = !empty($input['humanizer_enabled']);
            $threshold = isset($input['humanizer_threshold']) ? (int) $input['humanizer_threshold'] : 40;
            $sanitized['humanizer_threshold'] = max(0, min(100, $threshold));
        } else {
            $sanitized['humanizer_enabled']   = $existing['humanizer_enabled'] ?? false;
            $sanitized['humanizer_threshold'] = isset($existing['humanizer_threshold'])
                ? max(0, min(100, (int) $existing['humanizer_threshold']))
                : 40;
        }

        // Grounding strict mode (refuse when no relevant site content is found).
        if ($settings_page_submitted) {
            $sanitized['grounding_strict_enabled'] = !empty($input['grounding_strict_enabled']);
            $gscore = isset($input['grounding_min_score']) ? (float) $input['grounding_min_score'] : 0.2;
            $sanitized['grounding_min_score'] = max(0.0, min(1.0, $gscore));
            $sanitized['grounding_fallback_message'] = isset($input['grounding_fallback_message'])
                ? sanitize_textarea_field($input['grounding_fallback_message'])
                : '';
        } else {
            $sanitized['grounding_strict_enabled'] = $existing['grounding_strict_enabled'] ?? false;
            $sanitized['grounding_min_score'] = isset($existing['grounding_min_score'])
                ? max(0.0, min(1.0, (float) $existing['grounding_min_score']))
                : 0.2;
            $sanitized['grounding_fallback_message'] = $existing['grounding_fallback_message'] ?? '';
        }

        // 1.12.0 additions: page context / model fallback / cost guard / weekly summary.
        if ($settings_page_submitted) {
            $sanitized['page_context_enabled']   = !empty($input['page_context_enabled']);
            $sanitized['model_fallback_enabled'] = !empty($input['model_fallback_enabled']);
            $sanitized['cost_guard_enabled']     = !empty($input['cost_guard_enabled']);
            $budget = isset($input['cost_guard_monthly_budget']) ? (float) $input['cost_guard_monthly_budget'] : 10.0;
            $sanitized['cost_guard_monthly_budget'] = max(0.0, min(100000.0, $budget));
            $sanitized['weekly_summary_enabled'] = !empty($input['weekly_summary_enabled']);
        } else {
            $sanitized['page_context_enabled']   = $existing['page_context_enabled'] ?? true;
            $sanitized['model_fallback_enabled'] = $existing['model_fallback_enabled'] ?? false;
            $sanitized['cost_guard_enabled']     = $existing['cost_guard_enabled'] ?? false;
            $sanitized['cost_guard_monthly_budget'] = isset($existing['cost_guard_monthly_budget'])
                ? max(0.0, min(100000.0, (float) $existing['cost_guard_monthly_budget']))
                : 10.0;
            $sanitized['weekly_summary_enabled'] = $existing['weekly_summary_enabled'] ?? false;
        }

        // 1.13.0 additions: visitor history deletion / GA4 event bridge.
        if ($settings_page_submitted) {
            $sanitized['visitor_delete_enabled'] = !empty($input['visitor_delete_enabled']);
            $sanitized['ga4_events_enabled']     = !empty($input['ga4_events_enabled']);
        } else {
            $sanitized['visitor_delete_enabled'] = $existing['visitor_delete_enabled'] ?? false;
            $sanitized['ga4_events_enabled']     = $existing['ga4_events_enabled'] ?? false;
        }

        // Usage control (⑤) — Free safety valve.
        if ($settings_page_submitted) {
            $sanitized['usage_enabled']           = !empty($input['usage_enabled']);
            $sanitized['usage_guest_ip_identify'] = !empty($input['usage_guest_ip_identify']);
            $sanitized['usage_show_remaining']    = !empty($input['usage_show_remaining']);
            $sanitized['usage_guest_daily_limit'] = max(0, (int) ($input['usage_guest_daily_limit'] ?? 0));
            $sanitized['usage_user_daily_limit']  = max(0, (int) ($input['usage_user_daily_limit'] ?? 0));
            $sanitized['usage_retention_days']    = max(1, (int) ($input['usage_retention_days'] ?? 30));
            // Optional: allow a safe HTML subset (links + basic emphasis) in the
            // "Limit reached" message so owners can point visitors to /login etc.
            $sanitized['usage_block_message_allow_html'] = !empty($input['usage_block_message_allow_html']);
            $sanitized['usage_block_message']     = isset($input['usage_block_message'])
                ? ($sanitized['usage_block_message_allow_html']
                    ? raplsaich_kses_usage_message($input['usage_block_message'])
                    : sanitize_textarea_field($input['usage_block_message']))
                : '';
        } else {
            $sanitized['usage_enabled']           = $existing['usage_enabled'] ?? false;
            $sanitized['usage_guest_ip_identify'] = $existing['usage_guest_ip_identify'] ?? true;
            $sanitized['usage_show_remaining']    = $existing['usage_show_remaining'] ?? false;
            $sanitized['usage_guest_daily_limit'] = max(0, (int) ($existing['usage_guest_daily_limit'] ?? 0));
            $sanitized['usage_user_daily_limit']  = max(0, (int) ($existing['usage_user_daily_limit'] ?? 0));
            $sanitized['usage_retention_days']    = max(1, (int) ($existing['usage_retention_days'] ?? 30));
            $sanitized['usage_block_message_allow_html'] = $existing['usage_block_message_allow_html'] ?? false;
            $sanitized['usage_block_message']     = $existing['usage_block_message'] ?? '';
        }

        // Preset question buttons (Chat Settings tab) — chips shown under the welcome message.
        if ($settings_page_submitted) {
            $sanitized['preset_questions_enabled']    = !empty($input['preset_questions_enabled']);
            $sanitized['preset_questions_persistent'] = !empty($input['preset_questions_persistent']);
            $sanitized['preset_questions_typing_placeholder'] = !empty($input['preset_questions_typing_placeholder']);
            $sanitized['preset_questions'] = self::sanitize_preset_questions(
                $input['preset_questions'] ?? []
            );
        } else {
            $sanitized['preset_questions_enabled']    = $existing['preset_questions_enabled'] ?? false;
            $sanitized['preset_questions_persistent'] = $existing['preset_questions_persistent'] ?? false;
            $sanitized['preset_questions_typing_placeholder'] = $existing['preset_questions_typing_placeholder'] ?? false;
            $sanitized['preset_questions']            = $existing['preset_questions'] ?? [];
        }

        // Glossary (Chat Settings tab) — proper nouns protected from mistranslation.
        if ($settings_page_submitted) {
            $sanitized['glossary_enabled'] = !empty($input['glossary_enabled']);
            $sanitized['glossary']         = self::sanitize_glossary($input['glossary'] ?? []);
        } else {
            $sanitized['glossary_enabled'] = $existing['glossary_enabled'] ?? false;
            $sanitized['glossary']         = $existing['glossary'] ?? [];
        }

        // MCP settings (AI Settings form — use _settings_page sentinel, not ai_provider which is also in crawler)
        if ($settings_page_submitted) {
            $sanitized['mcp_enabled'] = !empty($input['mcp_enabled']);
        } else {
            $sanitized['mcp_enabled'] = $existing['mcp_enabled'] ?? false;
        }
        // Preserve MCP API key hash (managed via AJAX, not form submission)
        // When called via update_option (AJAX key generation), $input may contain the new hash.
        $sanitized['mcp_api_key_hash'] = !empty($input['mcp_api_key_hash'])
            ? sanitize_text_field($input['mcp_api_key_hash'])
            : ($existing['mcp_api_key_hash'] ?? '');

        // Pro features settings
        $sanitized['extensions'] = $this->sanitize_extension_settings(
            $input['extensions'] ?? [],
            $existing['extensions'] ?? []
        );

        // Enhanced content extraction checkbox (on Crawler page, outside extensions form)
        if ($crawler_form_submitted) {
            $sanitized['extensions']['enhanced_content_extraction'] = !empty($input['enhanced_content_extraction']);
        }

        return $sanitized;
    }
    /**
     * Sanitize preset question button rows.
     *
     * Accepts either the raw ['label' => [...], 'question' => [...]] arrays
     * the repeater UI submits, or an already-shaped list of pairs.
     * Returns up to 10 entries with non-empty label and question, both
     * trimmed and length-capped (label ≤ 40 chars, question ≤ 200 chars).
     * Public so Pro per-bot sanitizers can reuse it.
     *
     * @param mixed $input
     * @return array<int,array{label:string,question:string}>
     */
    public static function sanitize_preset_questions($input): array {
        if (!is_array($input)) {
            return [];
        }

        // Repeater form posts as ['label' => [...], 'question' => [...], 'fixed_response' => [...]].
        // Re-shape into row-oriented pairs.
        if (isset($input['label']) && is_array($input['label'])) {
            $labels    = array_values($input['label']);
            $questions = isset($input['question']) && is_array($input['question'])
                ? array_values($input['question'])
                : [];
            $fixed_responses = isset($input['fixed_response']) && is_array($input['fixed_response'])
                ? array_values($input['fixed_response'])
                : [];
            $rows = [];
            $count = max(count($labels), count($questions), count($fixed_responses));
            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'label'          => $labels[$i]          ?? '',
                    'question'       => $questions[$i]       ?? '',
                    'fixed_response' => $fixed_responses[$i] ?? '',
                ];
            }
            $input = $rows;
        }

        $out = [];
        foreach ($input as $row) {
            if (!is_array($row)) {
                continue;
            }
            $label = function_exists('mb_substr')
                ? mb_substr(trim((string) ($row['label'] ?? '')), 0, 40)
                : substr(trim((string) ($row['label'] ?? '')), 0, 40);
            $question = function_exists('mb_substr')
                ? mb_substr(trim((string) ($row['question'] ?? '')), 0, 200)
                : substr(trim((string) ($row['question'] ?? '')), 0, 200);
            // Optional: when set, the bot replies with this exact text instead
            // of going to the AI provider. Lets admins build canned answers
            // for common questions (no token cost, instant reply).
            $fixed_response = function_exists('mb_substr')
                ? mb_substr(trim((string) ($row['fixed_response'] ?? '')), 0, 1000)
                : substr(trim((string) ($row['fixed_response'] ?? '')), 0, 1000);
            if ($label === '' || $question === '') {
                continue;
            }
            $entry = [
                'label'    => sanitize_text_field($label),
                'question' => sanitize_text_field($question),
            ];
            if ($fixed_response !== '') {
                // sanitize_textarea_field preserves line breaks but strips tags.
                $entry['fixed_response'] = sanitize_textarea_field($fixed_response);
            }
            $out[] = $entry;
            if (count($out) >= 10) {
                break;
            }
        }
        return $out;
    }

    /**
     * Sanitize glossary entries (proper-noun protection list).
     *
     * Each entry has a required `term` (the verbatim word/phrase the AI must
     * not translate or alter) and an optional `notes` field (free-form
     * instruction shown to the model, e.g. "EN: Staff Perks, ZH: 员工福利").
     * Up to 50 entries; term ≤ 100 chars; notes ≤ 300 chars.
     *
     * @param mixed $input
     * @return array<int,array{term:string,notes?:string}>
     */
    public static function sanitize_glossary($input): array {
        if (!is_array($input)) {
            return [];
        }

        if (isset($input['term']) && is_array($input['term'])) {
            $terms = array_values($input['term']);
            $notes = isset($input['notes']) && is_array($input['notes'])
                ? array_values($input['notes'])
                : [];
            $rows = [];
            $count = max(count($terms), count($notes));
            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'term'  => $terms[$i] ?? '',
                    'notes' => $notes[$i] ?? '',
                ];
            }
            $input = $rows;
        }

        $out = [];
        foreach ($input as $row) {
            if (!is_array($row)) {
                continue;
            }
            $term = function_exists('mb_substr')
                ? mb_substr(trim((string) ($row['term'] ?? '')), 0, 100)
                : substr(trim((string) ($row['term'] ?? '')), 0, 100);
            $notes = function_exists('mb_substr')
                ? mb_substr(trim((string) ($row['notes'] ?? '')), 0, 300)
                : substr(trim((string) ($row['notes'] ?? '')), 0, 300);
            if ($term === '') {
                continue;
            }
            $entry = ['term' => sanitize_text_field($term)];
            if ($notes !== '') {
                $entry['notes'] = sanitize_text_field($notes);
            }
            $out[] = $entry;
            if (count($out) >= 50) {
                break;
            }
        }
        return $out;
    }

    /**
     * Sanitize Pro features settings.
     * Free returns existing values unchanged; Pro handles sanitization via filter.
     */
    private function sanitize_extension_settings(array $input, array $existing): array {
        if (empty($input)) {
            return $existing;
        }
        // Pro plugin sanitizes its own settings via this filter
        return (array) apply_filters('raplsaich_sanitize_pro_settings', $existing, $input);
    }


    /**
     * Encrypt API key if needed
     */
    private function maybe_encrypt_api_key(string $key): string {
        if (empty($key)) {
            return $key;
        }

        // Already encrypted (GCM or CBC)
        if (strpos($key, 'encg:') === 0 || strpos($key, 'enc:') === 0) {
            return $key;
        }

        if (!function_exists('openssl_encrypt')) {
            return $key;
        }

        // Use AES-256-GCM (authenticated encryption with tamper detection)
        $encryption_key = self::get_encryption_key();
        $aad = self::get_encryption_aad();
        $iv = openssl_random_pseudo_bytes(12); // 12 bytes recommended for GCM
        $tag = '';
        $encrypted = openssl_encrypt($key, 'aes-256-gcm', $encryption_key, OPENSSL_RAW_DATA, $iv, $tag, $aad);

        if ($encrypted === false) {
            return $key;
        }

        raplsaich_record_encryption_state();

        // Format: encg: + base64(iv[12] + tag[16] + ciphertext)
        return 'encg:' . base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Derive a fixed-length 32-byte encryption key from wp_salt.
     * Normalizes the key material to avoid OpenSSL truncation/padding issues.
     */
    private static function get_encryption_key(): string {
        return raplsaich_encryption_key();
    }

    /**
     * Get Additional Authenticated Data (AAD) for GCM encryption.
     * Prevents ciphertext reuse across different sites or contexts.
     */
    private static function get_encryption_aad(): string {
        return raplsaich_encryption_aad();
    }

    /**
     * Whether the first-run onboarding panel should be shown.
     * True only when no provider API key has been saved yet.
     */
    public static function should_show_onboarding(array $settings): bool {
        $keys = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key'];
        foreach ($keys as $k) {
            if (!empty($settings[$k])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Enqueue admin styles
     */
    public function enqueue_styles(string $hook): void {
        // Menu badge styles on all admin pages
        wp_enqueue_style(
            'raplsaich-admin-menu',
            RAPLSAICH_PLUGIN_URL . 'assets/css/admin-menu.css',
            [],
            RAPLSAICH_VERSION
        );

        if (strpos($hook, 'raplsaich') === false) {
            return;
        }

        wp_enqueue_style(
            'raplsaich-admin',
            RAPLSAICH_PLUGIN_URL . 'assets/css/admin.css',
            [],
            RAPLSAICH_VERSION
        );

        // Page-specific CSS (extracted from inline <style> blocks)
        if (strpos($hook, 'raplsaich-settings') !== false) {
            wp_enqueue_style('raplsaich-badge-position', RAPLSAICH_PLUGIN_URL . 'assets/css/admin-badge-position.css', ['raplsaich-admin'], RAPLSAICH_VERSION);
        }
        if (strpos($hook, 'raplsaich-conversations') !== false) {
            wp_enqueue_style('raplsaich-conversations', RAPLSAICH_PLUGIN_URL . 'assets/css/admin-conversations.css', ['raplsaich-admin'], RAPLSAICH_VERSION);
        }
        if (strpos($hook, 'raplsaich-knowledge') !== false) {
            wp_enqueue_style('raplsaich-knowledge', RAPLSAICH_PLUGIN_URL . 'assets/css/admin-knowledge.css', ['raplsaich-admin'], RAPLSAICH_VERSION);
        }
        // Pro preview styles (upsell pages — only on pages that show Pro previews)
        if (strpos($hook, 'raplsaich-pro-settings') !== false || strpos($hook, 'raplsaich-analytics') !== false ||
            strpos($hook, 'raplsaich-leads') !== false || strpos($hook, 'raplsaich-audit-log') !== false ||
            strpos($hook, 'raplsaich-crawler') !== false || strpos($hook, 'raplsaich-conversations') !== false) {
            wp_enqueue_style('raplsaich-pro-preview', RAPLSAICH_PLUGIN_URL . 'assets/css/admin-pro-preview.css', ['raplsaich-admin'], RAPLSAICH_VERSION);
        }

        // Settings page JS (export/import/reset, avatar, multimodal checks)
        if (strpos($hook, 'raplsaich-settings') !== false) {
            $pro_settings = get_option('raplsaich_settings', []);
            $pro_feat = $pro_settings['extensions'] ?? [];
            $show_onboarding = self::should_show_onboarding($pro_settings);
            if ($show_onboarding) {
                wp_enqueue_style('raplsaich-onboarding', RAPLSAICH_PLUGIN_URL . 'assets/css/admin-onboarding.css', ['raplsaich-admin'], RAPLSAICH_VERSION);
            }
            wp_enqueue_script('raplsaich-admin-settings', RAPLSAICH_PLUGIN_URL . 'assets/js/admin-settings.js', ['jquery', 'raplsaich-admin'], RAPLSAICH_VERSION, true);
            wp_localize_script('raplsaich-admin-settings', 'raplsaichSettingsData', [
                'multimodalEnabled' => !empty($pro_feat['multimodal_enabled']),
                'onboarding'        => [
                    'visible'   => $show_onboarding,
                    'providers' => [
                        'openrouter' => [
                            'action'      => 'raplsaich_onboard_openrouter_test',
                            'keyPrefix'   => 'sk-or-',
                            'placeholder' => 'sk-or-v1-…',
                            'wrongFormat' => __('This does not look like an OpenRouter key. It should start with "sk-or-".', 'rapls-ai-chatbot'),
                            'networkError'=> __('Could not reach OpenRouter. Please try again later.', 'rapls-ai-chatbot'),
                        ],
                        'gemini'     => [
                            'action'      => 'raplsaich_onboard_gemini_test',
                            // No client-side prefix gate: Gemini keys are migrating from
                            // the legacy "AIza" format to the new "AQ." auth keys, so the
                            // server + live API call validate the key instead.
                            'keyPrefix'   => '',
                            'placeholder' => 'AIza… / AQ.Ab…',
                            'wrongFormat' => __('This does not look like a Gemini key.', 'rapls-ai-chatbot'),
                            'networkError'=> __('Could not reach Google. Please try again later.', 'rapls-ai-chatbot'),
                        ],
                    ],
                    'i18n'    => [
                        'emptyKey'        => __('Please enter an API key.', 'rapls-ai-chatbot'),
                        'testing'         => __('Testing connection…', 'rapls-ai-chatbot'),
                        'invalidKey'      => __('Key is not valid. Check that you copied it correctly.', 'rapls-ai-chatbot'),
                        'wrongFormat'     => __('This does not look like an OpenRouter key. It should start with "sk-or-".', 'rapls-ai-chatbot'),
                        'rateLimited'     => __('Free tier rate limit reached. Wait a moment or switch to a paid model.', 'rapls-ai-chatbot'),
                        'networkError'    => __('Could not reach the provider. Please try again later.', 'rapls-ai-chatbot'),
                        'parseError'      => __('Got an unexpected response. Please retry.', 'rapls-ai-chatbot'),
                        'success'         => __('Connected. Your chatbot is ready to deploy.', 'rapls-ai-chatbot'),
                        'genericError'    => __('Connection test failed.', 'rapls-ai-chatbot'),
                    ],
                ],
            ]);
        }

        // Page-specific JS (extracted from inline <script> blocks)
        if (strpos($hook, 'raplsaich-crawler') !== false) {
            wp_enqueue_script('raplsaich-crawler-types', RAPLSAICH_PLUGIN_URL . 'assets/js/admin-crawler-types.js', [], RAPLSAICH_VERSION, true);
        }
        // Tab groups JS for Pro settings preview
        if (strpos($hook, 'raplsaich-pro-settings') !== false) {
            wp_enqueue_script('raplsaich-tab-groups', RAPLSAICH_PLUGIN_URL . 'assets/js/admin-tab-groups.js', ['jquery'], RAPLSAICH_VERSION, true);
        }
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts(string $hook): void {
        if (strpos($hook, 'raplsaich') === false) {
            return;
        }

        // Enqueue media uploader and color picker for settings page
        if (strpos($hook, 'raplsaich-settings') !== false) {
            wp_enqueue_media();
            wp_enqueue_style('wp-color-picker');
        }

        // Enqueue Chart.js for dashboard
        if (strpos($hook, 'toplevel_page_raplsaich') !== false || strpos($hook, 'page_raplsaich-dashboard') !== false || $hook === 'toplevel_page_raplsaich-dashboard') {
            wp_enqueue_script(
                'raplsaich-chartjs',
                RAPLSAICH_PLUGIN_URL . 'assets/vendor/chart.js/chart.umd.min.js',
                [],
                '4.5.1',
                true
            );
        }

        wp_enqueue_script(
            'raplsaich-admin',
            RAPLSAICH_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery', 'wp-color-picker'],
            RAPLSAICH_VERSION,
            true
        );

        wp_localize_script('raplsaich-admin', 'raplsaichAdmin', [
            'ajaxUrl'   => admin_url('admin-ajax.php'),
            'nonce'     => wp_create_nonce('raplsaich_admin_nonce'),
            'restUrl'   => esc_url_raw(rest_url()),
            'restNonce' => wp_create_nonce('wp_rest'),
            'isPro'     => raplsaich_is_pro_active(),
            'defaults' => self::get_all_defaults(),
            'i18n'    => [
                'confirmDelete' => __('Are you sure you want to delete?', 'rapls-ai-chatbot'),
                'confirmDeleteAll' => __('Are you sure you want to delete all?', 'rapls-ai-chatbot'),
                'processing' => __('Processing...', 'rapls-ai-chatbot'),
                'success' => __('Success', 'rapls-ai-chatbot'),
                'error' => __('Error', 'rapls-ai-chatbot'),
                'selectFile' => __('Please select a file.', 'rapls-ai-chatbot'),
                'invalidJson' => __('Please select a JSON file.', 'rapls-ai-chatbot'),
                'confirmOverwrite' => __('Current settings will be overwritten. Continue?', 'rapls-ai-chatbot'),
                'importing' => __('Importing...', 'rapls-ai-chatbot'),
                'importFailed' => __('Import failed.', 'rapls-ai-chatbot'),
                'exporting' => __('Exporting...', 'rapls-ai-chatbot'),
                'exportFailed' => __('Export failed.', 'rapls-ai-chatbot'),
                'resetConfirm' => __("All settings will be reset. API keys will also be deleted.\n\nThis action cannot be undone.\n\nTo reset, type \"reset\":", 'rapls-ai-chatbot'),
                'resetTypeError' => __('Please type "reset".', 'rapls-ai-chatbot'),
                'resetting' => __('Resetting...', 'rapls-ai-chatbot'),
                'resetFailed' => __('Reset failed.', 'rapls-ai-chatbot'),
                'confirmResetTab' => __('Reset all settings in this tab to defaults?', 'rapls-ai-chatbot'),
                'confirmResetField' => __('Reset this field to default?', 'rapls-ai-chatbot'),
                'loadingModels' => __('Loading models...', 'rapls-ai-chatbot'),
                'noModels' => __('No models available', 'rapls-ai-chatbot'),
                'refreshModels' => __('Refresh model list', 'rapls-ai-chatbot'),
                'modelSaved' => __('(saved)', 'rapls-ai-chatbot'),
                'rightLabel' => __('Right:', 'rapls-ai-chatbot'),
                'leftLabel' => __('Left:', 'rapls-ai-chatbot'),
                'bottomLabel' => __('Bottom:', 'rapls-ai-chatbot'),
                'topLabel' => __('Top:', 'rapls-ai-chatbot'),
                'confirmDeleteApiKey' => __('Delete this API key?\nPlease save settings after deletion.', 'rapls-ai-chatbot'),
                'keyUnset' => __('Not set (will be deleted on save)', 'rapls-ai-chatbot'),
                'keyConfigured' => __('Configured', 'rapls-ai-chatbot'),
                'keyMask' => __('••••••••(configured)', 'rapls-ai-chatbot'),
                'enterApiKey' => __('Please enter an API key.', 'rapls-ai-chatbot'),
                'testing' => __('Testing...', 'rapls-ai-chatbot'),
                'connectionTest' => __('Connection test', 'rapls-ai-chatbot'),
                'confirmCrawl' => __('Run site-wide learning?\nThis may take a while depending on the number of pages.', 'rapls-ai-chatbot'),
                'crawling' => __('Learning...', 'rapls-ai-chatbot'),
                'exportConversations' => __('Export', 'rapls-ai-chatbot'),
                'quickReplyPlaceholder' => __('e.g., What are your business hours?', 'rapls-ai-chatbot'),
                'holidayNamePlaceholder' => __('Holiday name (optional)', 'rapls-ai-chatbot'),
                'templateNamePlaceholder' => __('Template name', 'rapls-ai-chatbot'),
                'templatePromptPlaceholder' => __('System prompt for this template...', 'rapls-ai-chatbot'),
                'exportSettings' => __('Export Settings', 'rapls-ai-chatbot'),
                'importSettings' => __('Import Settings', 'rapls-ai-chatbot'),
                'resetSettings' => __('Reset Settings', 'rapls-ai-chatbot'),
                'selectAvatar' => __('Select Avatar Image', 'rapls-ai-chatbot'),
                'useAsAvatar' => __('Use as Avatar', 'rapls-ai-chatbot'),
                'multimodalVision' => __('Multimodal is enabled. Please select a vision-capable model.', 'rapls-ai-chatbot'),
                'noVisionSupport' => __('No vision support', 'rapls-ai-chatbot'),
                'copied' => __('Copied!', 'rapls-ai-chatbot'),
            ],
        ]);
    }

    /**
     * Compute setup checklist steps for the dashboard.
     *
     * Each step: ['label' => string, 'done' => bool, 'url' => string, 'action' => string].
     *
     * @return array{steps: array, done: int, total: int}
     */
    public function get_setup_progress(): array {
        $settings = get_option('raplsaich_settings', []);

        $provider = $settings['ai_provider'] ?? 'openai';
        // wpai (WordPress AI Client) needs no key of its own.
        $key_done = ($provider === 'wpai') || !empty($settings[$provider . '_api_key']);

        $learn_done = RAPLSAICH_Content_Index::get_count() > 0;
        $convo_done = RAPLSAICH_Conversation::get_count() > 0;

        $steps = [
            [
                'label'  => __('Connect an AI provider', 'rapls-ai-chatbot'),
                'done'   => $key_done,
                'url'    => admin_url('admin.php?page=raplsaich-settings#tab-ai'),
                'action' => __('Set up API key', 'rapls-ai-chatbot'),
            ],
            [
                'label'  => __('Let the AI learn your site', 'rapls-ai-chatbot'),
                'done'   => $learn_done,
                // The switch and "Run Learning Now" are in Settings > AI Settings
                // (the full Site Learning screen exists only with Pro).
                'url'    => raplsaich_is_pro_active()
                    ? admin_url('admin.php?page=raplsaich-crawler')
                    : admin_url('admin.php?page=raplsaich-settings#tab-ai'),
                'action' => __('Run site learning', 'rapls-ai-chatbot'),
            ],
            [
                'label'  => __('Have your first conversation', 'rapls-ai-chatbot'),
                'done'   => $convo_done,
                'url'    => home_url('/'),
                'action' => __('Open your site and ask the bot', 'rapls-ai-chatbot'),
            ],
        ];

        $done = count(array_filter(array_column($steps, 'done')));

        return ['steps' => $steps, 'done' => $done, 'total' => count($steps)];
    }

    /**
     * Human-readable labels for provider error types recorded by the REST
     * controller (see RAPLSAICH_REST_Controller::record_provider_error()).
     *
     * @return array<string,string> type => translated label
     */
    public static function provider_error_type_labels(): array {
        return [
            'rate_limit'    => __('Rate limit', 'rapls-ai-chatbot'),
            'timeout'       => __('Timeout', 'rapls-ai-chatbot'),
            'auth'          => __('Authentication', 'rapls-ai-chatbot'),
            'quota_billing' => __('Quota / billing', 'rapls-ai-chatbot'),
            'server'        => __('Server error', 'rapls-ai-chatbot'),
            'unknown'       => __('Unknown', 'rapls-ai-chatbot'),
        ];
    }

    /**
     * Provider errors recorded in the last 24 hours (read-only prune).
     *
     * @return array[] entries: type, time, provider, model, status
     */
    private function get_recent_provider_errors(): array {
        $events = get_option('raplsaich_provider_errors', []);
        if (!is_array($events)) {
            return [];
        }
        $cutoff = time() - DAY_IN_SECONDS;
        return array_values(array_filter($events, static function ($ev) use ($cutoff) {
            return is_array($ev) && (int) ($ev['time'] ?? 0) >= $cutoff;
        }));
    }

    /**
     * When the site runs a Gemini 3 preview model AND rate-limit errors were
     * recorded in the last 24 hours, suggest switching to a stable model or
     * enabling Model Fallback. Returns the model name to mention in the
     * notice, or '' when the notice should not be shown.
     *
     * Dismissal is stored per model name, so switching to another Gemini 3
     * preview model re-arms the notice.
     */
    private function get_gemini3_ratelimit_notice_model(): string {
        $settings = get_option('raplsaich_settings', []);
        if (($settings['ai_provider'] ?? '') !== 'gemini') {
            return '';
        }
        $model = (string) ($settings['gemini_model'] ?? '');
        if (!preg_match('/^gemini-3\b.*preview/', $model)) {
            return '';
        }
        if (get_option('raplsaich_g3_notice_dismissed', '') === $model) {
            return '';
        }
        foreach ($this->get_recent_provider_errors() as $ev) {
            if (($ev['type'] ?? '') === 'rate_limit') {
                return $model;
            }
        }
        return '';
    }

    /**
     * AJAX: dismiss the Gemini 3 preview rate-limit notice (per model).
     */
    public function ajax_dismiss_g3_notice(): void {
        check_ajax_referer('raplsaich_dismiss_g3_notice', '_wpnonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $settings = get_option('raplsaich_settings', []);
        update_option('raplsaich_g3_notice_dismissed', (string) ($settings['gemini_model'] ?? ''), false);
        wp_send_json_success();
    }

    /**
     * System health checks shown on the dashboard.
     *
     * Each row: ['label', 'status' ('ok'|'warn'|'err'), 'detail'].
     * Cheap and read-only — no network calls here. REST reachability is
     * probed client-side; API connectivity has its own test button in
     * the settings screen.
     */
    public function get_health_checks(): array {
        $settings = get_option('raplsaich_settings', []);
        $checks = [];

        // AI provider key (wpai gets credentials from WP Connectors, no key here)
        $provider = $settings['ai_provider'] ?? 'openai';
        $key_ok = ($provider === 'wpai') || !empty($settings[$provider . '_api_key']);
        $checks[] = [
            'label'  => __('AI provider API key', 'rapls-ai-chatbot'),
            'status' => $key_ok ? 'ok' : 'err',
            'detail' => $key_ok
                ? strtoupper($provider)
                : __('No API key set for the selected provider.', 'rapls-ai-chatbot'),
        ];

        // Daily cleanup cron event
        $cleanup_next = wp_next_scheduled('raplsaich_cleanup_old_conversations');
        $checks[] = [
            'label'  => __('Daily cleanup schedule', 'rapls-ai-chatbot'),
            'status' => $cleanup_next ? 'ok' : 'warn',
            'detail' => $cleanup_next
                /* translators: %s: date and time of the next scheduled run */
                ? sprintf(__('Next run: %s', 'rapls-ai-chatbot'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $cleanup_next))
                : __('Not scheduled — deactivate and reactivate the plugin to restore it.', 'rapls-ai-chatbot'),
        ];

        // Crawl schedule + freshness (only meaningful when Site Learning is on)
        if (!empty($settings['crawler_enabled'])) {
            $crawl_next = wp_next_scheduled('raplsaich_crawl_site');
            $checks[] = [
                'label'  => __('Site crawl schedule', 'rapls-ai-chatbot'),
                'status' => $crawl_next ? 'ok' : 'warn',
                'detail' => $crawl_next
                    /* translators: %s: date and time of the next scheduled run */
                    ? sprintf(__('Next run: %s', 'rapls-ai-chatbot'), wp_date(get_option('date_format') . ' ' . get_option('time_format'), $crawl_next))
                    : __('Not scheduled — deactivate and reactivate the plugin to restore it.', 'rapls-ai-chatbot'),
            ];

            // The scheduled crawler runs incrementally (one batch per run), so
            // the full-sweep marker (raplsaich_last_crawl) can lag for days on a
            // large site. Read the per-run activity stamp so the status reflects
            // that crawls are actually running; fall back to the full-sweep marker
            // for sites last crawled before this stamp existed.
            $last_run  = (string) get_option('raplsaich_last_crawl_run', '');
            $last_crawl = $last_run !== '' ? $last_run : (string) get_option('raplsaich_last_crawl', '');
            if ($last_crawl === '') {
                $checks[] = [
                    'label'  => __('Last crawl', 'rapls-ai-chatbot'),
                    'status' => 'warn',
                    'detail' => __('Never run yet.', 'rapls-ai-chatbot'),
                ];
            } else {
                // Stored via current_time('mysql') — compare in site-local time.
                $last_ts = strtotime($last_crawl);
                $stale = $last_ts && (current_time('timestamp') - $last_ts) > 7 * DAY_IN_SECONDS;
                $checks[] = [
                    'label'  => __('Last crawl', 'rapls-ai-chatbot'),
                    'status' => $stale ? 'warn' : 'ok',
                    'detail' => $stale
                        /* translators: %s: date of the last crawl */
                        ? sprintf(__('More than 7 days ago (%s). Check WP-Cron.', 'rapls-ai-chatbot'), $last_crawl)
                        /* translators: %s: date and time of the last run */
                        : sprintf(__('Last run: %s', 'rapls-ai-chatbot'), $last_crawl),
                ];
            }
        }

        // WP-Cron availability
        $cron_disabled = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
        $checks[] = [
            'label'  => 'WP-Cron',
            'status' => $cron_disabled ? 'warn' : 'ok',
            'detail' => $cron_disabled
                ? __('WP-Cron is disabled (DISABLE_WP_CRON). Scheduled tasks require a server cron that requests wp-cron.php.', 'rapls-ai-chatbot')
                : __('Enabled', 'rapls-ai-chatbot'),
        ];

        // Content index
        $index_count = (int) RAPLSAICH_Content_Index::get_count();
        $checks[] = [
            'label'  => __('Content index', 'rapls-ai-chatbot'),
            'status' => $index_count > 0 ? 'ok' : 'warn',
            'detail' => $index_count > 0
                /* translators: %s: number of indexed entries */
                ? sprintf(__('%s entries', 'rapls-ai-chatbot'), number_format_i18n($index_count))
                : __('No content indexed yet — run site learning.', 'rapls-ai-chatbot'),
        ];

        // mbstring (plugin has fallbacks, but native is preferred)
        $mb = extension_loaded('mbstring');
        $checks[] = [
            'label'  => __('PHP mbstring extension', 'rapls-ai-chatbot'),
            'status' => $mb ? 'ok' : 'warn',
            'detail' => $mb
                ? __('Enabled', 'rapls-ai-chatbot')
                : __('Missing — multibyte-safe fallbacks are in use.', 'rapls-ai-chatbot'),
        ];

        // Provider errors in the last 24 hours (recorded by the REST controller)
        $provider_errors = $this->get_recent_provider_errors();
        if (empty($provider_errors)) {
            $checks[] = [
                'label'  => __('AI provider errors (24h)', 'rapls-ai-chatbot'),
                'status' => 'ok',
                'detail' => __('None in the last 24 hours.', 'rapls-ai-chatbot'),
            ];
        } else {
            $labels = self::provider_error_type_labels();
            $counts = [];
            foreach ($provider_errors as $ev) {
                $t = (string) ($ev['type'] ?? 'unknown');
                $counts[$t] = ($counts[$t] ?? 0) + 1;
            }
            arsort($counts);
            $parts = [];
            foreach ($counts as $t => $n) {
                $parts[] = sprintf('%s ×%d', $labels[$t] ?? $t, $n);
            }
            $last = end($provider_errors);
            $checks[] = [
                'label'  => __('AI provider errors (24h)', 'rapls-ai-chatbot'),
                'status' => 'warn',
                'detail' => implode(', ', $parts) . ' — ' . sprintf(
                    /* translators: 1: date/time of the last error, 2: model (or provider) in use, 3: HTTP status code */
                    __('last: %1$s (%2$s, HTTP %3$d)', 'rapls-ai-chatbot'),
                    wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) ($last['time'] ?? 0)),
                    ($last['model'] ?? '') !== '' ? $last['model'] : ($last['provider'] ?? '-'),
                    (int) ($last['status'] ?? 0)
                ),
            ];
        }

        return $checks;
    }

    /**
     * Warn on plugin screens when month-to-date cost approaches / exceeds the budget.
     */
    public function cost_guard_notice(): void {
        if (!current_user_can(self::get_manage_cap())) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || strpos((string) $screen->id, 'raplsaich') === false) {
            return;
        }

        $settings = get_option('raplsaich_settings', []);
        if (empty($settings['cost_guard_enabled'])) {
            return;
        }
        $budget = (float) ($settings['cost_guard_monthly_budget'] ?? 0);
        if ($budget <= 0) {
            return;
        }

        $mtd = RAPLSAICH_Cost_Calculator::get_month_to_date_cost();
        if ($mtd < $budget * 0.8) {
            return;
        }

        $over = $mtd >= $budget;
        $class = $over ? 'notice-error' : 'notice-warning';
        ?>
        <div class="notice <?php echo esc_attr($class); ?>">
            <p>
                <strong><?php esc_html_e('AI Chatbot — Cost Guard:', 'rapls-ai-chatbot'); ?></strong>
                <?php
                if ($over) {
                    printf(
                        /* translators: %1$s: month-to-date cost, %2$s: budget */
                        esc_html__('The monthly budget has been reached (%1$s of %2$s). The chatbot now replies with a fixed message instead of calling the AI. It resumes automatically next month, or you can raise the budget in Security settings.', 'rapls-ai-chatbot'),
                        esc_html(RAPLSAICH_Cost_Calculator::format_cost($mtd)),
                        esc_html(RAPLSAICH_Cost_Calculator::format_cost($budget))
                    );
                } else {
                    printf(
                        /* translators: %1$s: month-to-date cost, %2$s: budget */
                        esc_html__('This month\'s estimated API cost has reached %1$s of the %2$s budget (80%%+).', 'rapls-ai-chatbot'),
                        esc_html(RAPLSAICH_Cost_Calculator::format_cost($mtd)),
                        esc_html(RAPLSAICH_Cost_Calculator::format_cost($budget))
                    );
                }
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Industry starter templates: system prompt + preset questions, applied in one click.
     *
     * Keys are stable ids; labels/prompts are translatable so the ja bundle
     * ships Japanese-native templates.
     *
     * @return array<string, array{name: string, prompt: string, presets: array<int, array{label: string, question: string}>}>
     */
    public static function get_starter_templates(): array {
        $base_rules = __("Base your answers on the reference information from this site. If the information does not cover a question, say honestly that you don't have it and suggest contacting us. Never invent prices, dates, or availability. Reply in the visitor's language, politely and concisely.", 'rapls-ai-chatbot');

        return [
            'hotel' => [
                'name'    => __('Hotel / Tourism', 'rapls-ai-chatbot'),
                'prompt'  => __('You are the front-desk assistant for this accommodation. Help guests with room types, rates, check-in/out times, access, meals, and nearby sights. For bookings or date-specific availability, guide the visitor to the reservation page or phone instead of guessing.', 'rapls-ai-chatbot') . "\n\n" . $base_rules,
                'presets' => [
                    ['label' => __('Check-in times', 'rapls-ai-chatbot'), 'question' => __('What are the check-in and check-out times?', 'rapls-ai-chatbot')],
                    ['label' => __('Access', 'rapls-ai-chatbot'), 'question' => __('How do I get there from the nearest station or airport?', 'rapls-ai-chatbot')],
                    ['label' => __('Meals', 'rapls-ai-chatbot'), 'question' => __('What are the meal options and times?', 'rapls-ai-chatbot')],
                    ['label' => __('Cancellation', 'rapls-ai-chatbot'), 'question' => __('What is the cancellation policy?', 'rapls-ai-chatbot')],
                ],
            ],
            'retail' => [
                'name'    => __('Online Shop / Retail', 'rapls-ai-chatbot'),
                'prompt'  => __('You are the customer support assistant for this shop. Help visitors with products, sizes, stock, shipping costs and times, payment methods, and returns. For order-specific questions, ask for no personal data in chat and guide them to the contact form.', 'rapls-ai-chatbot') . "\n\n" . $base_rules,
                'presets' => [
                    ['label' => __('Shipping', 'rapls-ai-chatbot'), 'question' => __('How much is shipping and how long does delivery take?', 'rapls-ai-chatbot')],
                    ['label' => __('Returns', 'rapls-ai-chatbot'), 'question' => __('Can I return or exchange an item?', 'rapls-ai-chatbot')],
                    ['label' => __('Payment', 'rapls-ai-chatbot'), 'question' => __('Which payment methods do you accept?', 'rapls-ai-chatbot')],
                    ['label' => __('Gift wrapping', 'rapls-ai-chatbot'), 'question' => __('Do you offer gift wrapping?', 'rapls-ai-chatbot')],
                ],
            ],
            'clinic' => [
                'name'    => __('Clinic / Salon', 'rapls-ai-chatbot'),
                'prompt'  => __('You are the reception assistant for this clinic or salon. Help visitors with services, prices, business hours, directions, and what to bring. Never give medical diagnoses or personal health advice; for symptoms or urgent issues, tell the visitor to call or see a professional directly.', 'rapls-ai-chatbot') . "\n\n" . $base_rules,
                'presets' => [
                    ['label' => __('Hours', 'rapls-ai-chatbot'), 'question' => __('What are your business hours and closed days?', 'rapls-ai-chatbot')],
                    ['label' => __('First visit', 'rapls-ai-chatbot'), 'question' => __('What should I bring for my first visit?', 'rapls-ai-chatbot')],
                    ['label' => __('Prices', 'rapls-ai-chatbot'), 'question' => __('How much do your main services cost?', 'rapls-ai-chatbot')],
                    ['label' => __('Reservation', 'rapls-ai-chatbot'), 'question' => __('How do I make or change a reservation?', 'rapls-ai-chatbot')],
                ],
            ],
            'professional' => [
                'name'    => __('Professional Services / Consulting', 'rapls-ai-chatbot'),
                'prompt'  => __('You are the intake assistant for this professional practice. Explain service areas, typical process, fees, and how consultations work. Do not give legal, tax, or case-specific advice in chat; encourage booking a consultation for anything specific.', 'rapls-ai-chatbot') . "\n\n" . $base_rules,
                'presets' => [
                    ['label' => __('Services', 'rapls-ai-chatbot'), 'question' => __('What services do you provide?', 'rapls-ai-chatbot')],
                    ['label' => __('Fees', 'rapls-ai-chatbot'), 'question' => __('How are your fees structured?', 'rapls-ai-chatbot')],
                    ['label' => __('Consultation', 'rapls-ai-chatbot'), 'question' => __('How do I book an initial consultation?', 'rapls-ai-chatbot')],
                    ['label' => __('Online support', 'rapls-ai-chatbot'), 'question' => __('Do you support online meetings?', 'rapls-ai-chatbot')],
                ],
            ],
            'corporate' => [
                'name'    => __('Company Site', 'rapls-ai-chatbot'),
                'prompt'  => __('You are the reception assistant for this company website. Help visitors with what the company does, products and services, company profile, recruitment, and how to get in touch. Route sales inquiries and partnership requests to the contact form.', 'rapls-ai-chatbot') . "\n\n" . $base_rules,
                'presets' => [
                    ['label' => __('About us', 'rapls-ai-chatbot'), 'question' => __('What does your company do?', 'rapls-ai-chatbot')],
                    ['label' => __('Services', 'rapls-ai-chatbot'), 'question' => __('Can you tell me about your main products and services?', 'rapls-ai-chatbot')],
                    ['label' => __('Recruit', 'rapls-ai-chatbot'), 'question' => __('Are you currently hiring?', 'rapls-ai-chatbot')],
                    ['label' => __('Contact', 'rapls-ai-chatbot'), 'question' => __('How can I contact you?', 'rapls-ai-chatbot')],
                ],
            ],
        ];
    }

    /**
     * AJAX: apply an industry starter template (system prompt + preset questions).
     */
    public function ajax_apply_starter_template(): void {
        check_ajax_referer('raplsaich_apply_template', 'nonce');
        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(['message' => __('Permission denied.', 'rapls-ai-chatbot')], 403);
        }

        $template_id = sanitize_key(wp_unslash($_POST['template'] ?? ''));
        $templates = self::get_starter_templates();
        if (!isset($templates[$template_id])) {
            wp_send_json_error(['message' => __('Unknown template.', 'rapls-ai-chatbot')], 400);
        }

        $template = $templates[$template_id];
        $settings = get_option('raplsaich_settings', []);

        $settings['system_prompt'] = $template['prompt'];
        $settings['preset_questions_enabled'] = true;
        $settings['preset_questions'] = array_map(static function ($row) {
            return [
                'label'    => sanitize_text_field($row['label']),
                'question' => sanitize_text_field($row['question']),
            ];
        }, $template['presets']);

        update_option('raplsaich_settings', $settings);

        wp_send_json_success([
            'message' => __('Template applied. Reloading…', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * AJAX: clear the unanswered-question log.
     */
    public function ajax_clear_unanswered(): void {
        check_ajax_referer('raplsaich_clear_unanswered', 'nonce');
        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(['message' => __('Permission denied.', 'rapls-ai-chatbot')], 403);
        }

        delete_option('raplsaich_unanswered_log');
        wp_send_json_success([
            'message' => __('Cleared.', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * AJAX: generate FAQ draft from recent visitor questions.
     *
     * Collects up to 100 distinct user questions from the last 30 days and
     * asks the configured AI provider to cluster them into an FAQ draft
     * (Markdown). The draft is for the admin to review/edit — it is never
     * published automatically.
     */
    public function ajax_generate_faq(): void {
        check_ajax_referer('raplsaich_generate_faq_draft', 'nonce');
        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(['message' => __('Permission denied.', 'rapls-ai-chatbot')], 403);
        }

        global $wpdb;
        $table_messages = raplsaich_require_table_or_error('raplsaich_messages', __METHOD__);
        if (is_wp_error($table_messages)) {
            wp_send_json_error(['message' => $table_messages->get_error_message()], 500);
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $questions = $wpdb->get_col(
            "SELECT content FROM {$table_messages} WHERE role = 'user' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) ORDER BY created_at DESC LIMIT 200"
        );

        $clean = [];
        foreach ((array) $questions as $q) {
            $q = trim(wp_strip_all_tags((string) $q));
            if ($q === '') {
                continue;
            }
            if (raplsaich_mb_strlen($q) > 200) {
                $q = raplsaich_mb_substr($q, 0, 200);
            }
            $key = raplsaich_mb_strtolower($q);
            if (isset($clean[$key])) {
                continue;
            }
            $clean[$key] = $q;
            if (count($clean) >= 100) {
                break;
            }
        }

        if (count($clean) < 3) {
            wp_send_json_error([
                'message' => __('Not enough visitor questions yet. At least 3 questions from the last 30 days are needed.', 'rapls-ai-chatbot'),
            ], 400);
        }

        $settings = get_option('raplsaich_settings', []);
        $lang = (strpos(get_locale(), 'ja') === 0) ? 'Japanese' : 'English';

        $instruction = "You are helping a website owner draft an FAQ page.\n"
            . "Below is a list of real questions visitors asked the site's chatbot in the last 30 days.\n"
            . "1. Group similar questions together.\n"
            . "2. Pick the 10 most frequent/important topics (fewer if there are fewer topics).\n"
            . "3. Output in {$lang} as Markdown: for each topic write '### Q: <representative question>' followed by 'A: <short draft answer>'.\n"
            . "4. IMPORTANT: Do NOT invent facts about this specific company or its products. When the correct answer cannot be known from the questions alone, write a placeholder like [TO BE FILLED BY SITE OWNER] instead of guessing.\n"
            . "5. Output only the Markdown FAQ draft, no preamble.";

        $prompt = $instruction . "\n\nVisitor questions:\n- " . implode("\n- ", array_values($clean));

        try {
            $provider = raplsaich_create_ai_provider($settings);
            $result = $provider->send_message(
                [['role' => 'user', 'content' => $prompt]],
                ['max_tokens' => 2000, 'temperature' => 0.4]
            );
        } catch (Exception $e) {
            wp_send_json_error([
                /* translators: %s: error message from the AI provider */
                'message' => sprintf(__('FAQ generation failed: %s', 'rapls-ai-chatbot'), $e->getMessage()),
            ], 500);
        }

        $faq = trim((string) ($result['content'] ?? ''));
        if ($faq === '') {
            wp_send_json_error(['message' => __('The AI returned an empty response. Please try again.', 'rapls-ai-chatbot')], 500);
        }

        wp_send_json_success([
            'faq'       => $faq,
            'questions' => count($clean),
        ]);
    }

    /**
     * AJAX: save the generated FAQ draft as a WordPress page draft.
     *
     * Minimal Markdown → HTML (headings + paragraphs only); the admin
     * reviews and edits the draft in the block editor before publishing.
     */
    public function ajax_save_faq_draft(): void {
        check_ajax_referer('raplsaich_save_faq_draft', 'nonce');
        if (!current_user_can(self::get_manage_cap()) || !current_user_can('edit_pages')) {
            wp_send_json_error(['message' => __('Permission denied.', 'rapls-ai-chatbot')], 403);
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by check_ajax_referer above
        $faq = isset($_POST['faq']) ? sanitize_textarea_field(wp_unslash($_POST['faq'])) : '';
        $faq = trim($faq);
        if ($faq === '') {
            wp_send_json_error(['message' => __('Nothing to save — generate the FAQ draft first.', 'rapls-ai-chatbot')], 400);
        }
        if (raplsaich_mb_strlen($faq) > 40000) {
            $faq = raplsaich_mb_substr($faq, 0, 40000);
        }

        $html_lines = [];
        foreach (preg_split('/\r\n|\r|\n/', $faq) as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            if (strpos($line, '### ') === 0) {
                $html_lines[] = '<h3>' . esc_html(substr($line, 4)) . '</h3>';
            } elseif (strpos($line, '## ') === 0) {
                $html_lines[] = '<h2>' . esc_html(substr($line, 3)) . '</h2>';
            } elseif (strpos($line, '# ') === 0) {
                $html_lines[] = '<h2>' . esc_html(substr($line, 2)) . '</h2>';
            } else {
                $html_lines[] = '<p>' . esc_html($line) . '</p>';
            }
        }

        $post_id = wp_insert_post([
            'post_type'    => 'page',
            'post_status'  => 'draft',
            /* translators: %s: current date */
            'post_title'   => sprintf(__('FAQ draft (%s)', 'rapls-ai-chatbot'), wp_date(get_option('date_format'))),
            'post_content' => implode("\n", $html_lines),
        ], true);

        if (is_wp_error($post_id)) {
            wp_send_json_error(['message' => $post_id->get_error_message()], 500);
        }

        wp_send_json_success([
            'edit_url' => get_edit_post_link($post_id, 'raw'),
            'message'  => __('Draft page created.', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * Render dashboard page
     */
    public function render_dashboard_page(): void {
        $setup_progress = $this->get_setup_progress();
        $health_checks = $this->get_health_checks();
        $gemini3_notice_model = $this->get_gemini3_ratelimit_notice_model();
        $stats = $this->get_dashboard_stats();
        $usage_stats = RAPLSAICH_Cost_Calculator::get_usage_stats(30);
        $chart_data = RAPLSAICH_Cost_Calculator::get_chart_data(30);

        $pro = RAPLSAICH_Extensions::get_instance();
        $message_limit = $pro->get_message_limit();
        $is_unlimited = ($message_limit === PHP_INT_MAX);
        $remaining_messages = $is_unlimited ? null : $pro->get_remaining_messages();
        $used_messages = $is_unlimited ? null : ($message_limit - $remaining_messages);

        // Sort model_totals in-memory
        $allowed_model_orderby = ['ai_model', 'input_tokens', 'output_tokens', 'total_tokens', 'cost'];
        $model_orderby = isset($_GET['model_orderby']) && in_array(sanitize_text_field(wp_unslash($_GET['model_orderby'])), $allowed_model_orderby, true) ? sanitize_text_field(wp_unslash($_GET['model_orderby'])) : 'total_tokens';
        $model_order = isset($_GET['model_order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['model_order']))) === 'ASC' ? 'ASC' : 'DESC';

        if (!empty($usage_stats['model_totals'])) {
            usort($usage_stats['model_totals'], function ($a, $b) use ($model_orderby, $model_order) {
                $va = $a[$model_orderby] ?? 0;
                $vb = $b[$model_orderby] ?? 0;
                if (is_string($va)) {
                    $cmp = strcasecmp($va, $vb);
                } else {
                    $cmp = $va <=> $vb;
                }
                return $model_order === 'ASC' ? $cmp : -$cmp;
            });
        }

        $path = RAPLSAICH_PLUGIN_DIR . 'templates/admin/dashboard.php';
        if (file_exists($path)) {
            include $path;
        } else {
            $this->render_missing_template_notice('dashboard.php');
        }
    }

    /**
     * Show a clear error notice when an admin template file is missing.
     * Guards against the silent white-screen that occurs when a plugin deploy
     * (e.g. WordPress.org SVN or auto-update) ships without the templates directory.
     *
     * Templates are included inline (not via a helper) so render-method locals
     * stay in scope — this helper only renders the fallback notice.
     */
    private function render_missing_template_notice(string $filename): void {
        echo '<div class="wrap"><div class="notice notice-error"><p>';
        echo esc_html__('Rapls AI Chatbot: template file is missing. Please reinstall the plugin from WordPress.org.', 'rapls-ai-chatbot');
        echo '<br><code>' . esc_html($filename) . '</code>';
        echo '</p></div></div>';
    }

    /**
     * Render settings page
     */
    public function render_settings_page(): void {
        $settings = get_option('raplsaich_settings', []);

        // Auto-migrate legacy enc: (CBC) keys to encg: (GCM) on settings page load
        $this->maybe_migrate_legacy_keys($settings);

        // Auto-encrypt any plaintext API keys (always, regardless of data encryption toggle)
        $this->maybe_encrypt_plaintext_keys($settings);

        $openai_provider = new RAPLSAICH_OpenAI_Provider();
        $claude_provider = new RAPLSAICH_Claude_Provider();
        $gemini_provider = new RAPLSAICH_Gemini_Provider();
        $openrouter_provider = new RAPLSAICH_OpenRouter_Provider();
        $path = RAPLSAICH_PLUGIN_DIR . 'templates/admin/settings.php';
        if (file_exists($path)) {
            include $path;
        } else {
            $this->render_missing_template_notice('settings.php');
        }
    }

    /**
     * Migrate legacy CBC-encrypted keys to GCM format.
     * Called on settings page load so migration happens when an admin visits settings.
     */
    private function maybe_migrate_legacy_keys(array &$settings): void {
        $key_fields = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'recaptcha_secret_key'];
        $migrated = false;

        foreach ($key_fields as $field) {
            $value = $settings[$field] ?? '';
            if (empty($value)) {
                continue;
            }

            $is_encrypted = strpos($value, 'enc:') === 0 || strpos($value, 'encg:') === 0;
            if (!$is_encrypted) {
                continue;
            }

            // Decrypt fully (handles double/triple encryption from older sanitize_settings bug).
            // Best-effort: bypass the notice-setting wrapper so a stale leftover key
            // (e.g. from a now-unused provider) doesn't trigger the user-facing
            // "decryption failed" admin notice. The notice should only fire when the
            // currently-active provider's key is genuinely unusable.
            $decrypted = $value;
            for ($i = 0; $i < 3 && (strpos($decrypted, 'encg:') === 0 || strpos($decrypted, 'enc:') === 0); $i++) {
                $inner = ($field === 'recaptcha_secret_key')
                    ? self::decrypt_secret_static($decrypted)
                    : raplsaich_decrypt_api_key($decrypted);
                if (empty($inner)) {
                    break; // Decryption failed, stop
                }
                $decrypted = $inner;
            }

            if (empty($decrypted) || $decrypted === $value) {
                continue; // Decryption failed entirely, leave as-is
            }

            // Re-encrypt with single-layer GCM
            $re_encrypted = ($field === 'recaptcha_secret_key')
                ? $this->encrypt_secret($decrypted)
                : $this->maybe_encrypt_api_key($decrypted);

            if ($re_encrypted !== $value && strpos($re_encrypted, 'encg:') === 0) {
                $settings[$field] = $re_encrypted;
                $migrated = true;
            }
        }

        if ($migrated) {
            update_option('raplsaich_settings', $settings);
        }
    }

    /**
     * admin_init callback: auto-encrypt plaintext API keys on any admin page load.
     * Skips quickly if all keys are already encrypted (transient check).
     */
    public function maybe_encrypt_plaintext_keys_on_init(): void {
        // Cheap option read; returns immediately unless the key material changed.
        $this->maybe_rekey_secrets();

        // Quick skip: if we encrypted recently, don't re-check every request
        if (get_transient('raplsaich_keys_encrypted')) {
            return;
        }
        $settings = get_option('raplsaich_settings', []);
        $this->maybe_encrypt_plaintext_keys($settings);
        // Cache for 1 hour — re-check after that in case keys were changed externally
        set_transient('raplsaich_keys_encrypted', 1, HOUR_IN_SECONDS);
    }

    /**
     * Re-encrypt stored secrets when the encryption key itself changed.
     *
     * Runs when RAPLSAICH_ENCRYPTION_KEY is added (or changed) in wp-config.php:
     * values are read with the old key via raplsaich_encryption_keys() and
     * written back under the current one. Nothing is touched while the key is
     * unchanged, and a value that no key can read is left alone so the salt
     * diagnosis in api_key_decryption_notice() still has something to report.
     */
    public function maybe_rekey_secrets(): void {
        // A key nothing can read leaves the state unrecorded, so throttle the
        // retry — otherwise every admin request would rewrite the readable ones.
        if (get_transient('raplsaich_rekey_retry')) {
            return;
        }

        $diagnosis = raplsaich_encryption_diagnosis();
        if ($diagnosis['known'] && !$diagnosis['key_changed']) {
            return;
        }

        $settings = get_option('raplsaich_settings', []);
        if (!is_array($settings) || empty($settings)) {
            return;
        }

        $key_fields = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'compat_api_key', 'recaptcha_secret_key'];
        $changed = false;
        $failed  = false;

        foreach ($key_fields as $field) {
            $value = $settings[$field] ?? '';
            if (!is_string($value) || $value === '') {
                continue;
            }
            if (strpos($value, 'encg:') !== 0 && strpos($value, 'enc:') !== 0) {
                continue;
            }

            $plain = ($field === 'recaptcha_secret_key')
                ? self::decrypt_secret_static($value)
                : raplsaich_decrypt_api_key($value);

            if ($plain === '' || $plain === $value) {
                $failed = true; // Unreadable with every candidate key — leave it.
                continue;
            }

            $re_encrypted = ($field === 'recaptcha_secret_key')
                ? $this->encrypt_secret($plain)
                : $this->maybe_encrypt_api_key($plain);

            if (strpos($re_encrypted, 'encg:') === 0 && $re_encrypted !== $value) {
                $settings[$field] = $re_encrypted;
                $changed = true;
            }
        }

        if ($changed) {
            // Bypass sanitize filter to avoid re-processing
            global $wp_filter;
            $saved = isset($wp_filter['sanitize_option_raplsaich_settings']) ? $wp_filter['sanitize_option_raplsaich_settings'] : null;
            remove_all_filters('sanitize_option_raplsaich_settings');
            update_option('raplsaich_settings', $settings);
            if ($saved !== null) {
                $wp_filter['sanitize_option_raplsaich_settings'] = $saved;
            }
        }

        // Only claim the current key once nothing is left behind under an old one.
        if ($failed) {
            set_transient('raplsaich_rekey_retry', 1, HOUR_IN_SECONDS);
        } else {
            raplsaich_record_encryption_state();
        }
    }

    /**
     * Auto-encrypt plaintext API keys.
     * API keys are always encrypted regardless of the "data encryption" toggle
     * (which controls message encryption).
     */
    private function maybe_encrypt_plaintext_keys(array &$settings): void {
        $key_fields = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'recaptcha_secret_key'];
        $changed = false;

        foreach ($key_fields as $field) {
            $value = $settings[$field] ?? '';
            if (empty($value)) {
                continue;
            }
            // Already encrypted
            if (strpos($value, 'enc:') === 0 || strpos($value, 'encg:') === 0) {
                continue;
            }
            // Encrypt unconditionally (encrypt_secret has no prefix check, unlike maybe_encrypt_api_key)
            $encrypted = $this->encrypt_secret($value);
            if ($encrypted !== $value && strpos($encrypted, 'encg:') === 0) {
                $settings[$field] = $encrypted;
                $changed = true;
            }
        }

        if ($changed) {
            // Bypass sanitize filter to avoid re-processing
            global $wp_filter;
            $saved = isset($wp_filter['sanitize_option_raplsaich_settings']) ? $wp_filter['sanitize_option_raplsaich_settings'] : null;
            remove_all_filters('sanitize_option_raplsaich_settings');
            update_option('raplsaich_settings', $settings);
            if ($saved !== null) {
                $wp_filter['sanitize_option_raplsaich_settings'] = $saved;
            }
        }
    }

    /**
     * Render crawler page
     */
    public function render_crawler_page(): void {
        $crawler = new RAPLSAICH_Site_Crawler();
        $status = $crawler->get_status();
        $is_pro_active = raplsaich_is_pro_active();

        // Sort parameters
        $allowed_orderby = ['title', 'post_type', 'indexed_at'];
        $orderby = isset($_GET['orderby']) && in_array(sanitize_text_field(wp_unslash($_GET['orderby'])), $allowed_orderby, true) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : 'indexed_at';
        $order = isset($_GET['order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) === 'ASC' ? 'ASC' : 'DESC';

        $indexed_list = RAPLSAICH_Content_Index::get_list([
            'per_page' => 50,
            'orderby'  => $orderby,
            'order'    => $order,
        ]);

        // Post type statistics
        $post_type_counts = RAPLSAICH_Content_Index::get_post_type_counts();

        $path = RAPLSAICH_PLUGIN_DIR . 'templates/admin/crawler.php';
        if (file_exists($path)) {
            include $path;
        } else {
            $this->render_missing_template_notice('crawler.php');
        }
    }

    /**
     * Auto-close conversations inactive for 30+ minutes.
     * Called on conversations page render to supplement cron.
     */
    private function auto_close_stale_conversations(): void {
        $table = raplsaich_require_table('raplsaich_conversations', __METHOD__);
        if (!$table) {
            return;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        $wpdb->query(
            "UPDATE {$table} SET status = 'closed' WHERE status = 'active' AND updated_at < DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );
    }

    /**
     * Render conversations page
     */
    public function render_conversations_page(): void {
        // Auto-close stale conversations on page view (supplements cron for environments like Local by Flywheel)
        $this->auto_close_stale_conversations();

        $page = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;

        // Sort parameters
        $allowed_orderby = ['id', 'session_id', 'message_count', 'page_url', 'status', 'handoff_status', 'created_at', 'updated_at'];
        $orderby = isset($_GET['orderby']) && in_array(sanitize_text_field(wp_unslash($_GET['orderby'])), $allowed_orderby, true) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : 'created_at';
        $order = isset($_GET['order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) === 'ASC' ? 'ASC' : 'DESC';

        // Filter parameters
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        $status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';
        $date_from = isset($_GET['date_from']) ? sanitize_text_field(wp_unslash($_GET['date_from'])) : '';
        $date_to = isset($_GET['date_to']) ? sanitize_text_field(wp_unslash($_GET['date_to'])) : '';
        // Direct conversation id filter — used by analytics "View Conversation"
        // deep links so the target row always resolves even when encryption
        // makes ?s= search unreliable.
        $conversation_id = isset($_GET['conversation_id']) ? absint(wp_unslash($_GET['conversation_id'])) : 0;

        $list_args = [
            'page'            => $page,
            'per_page'        => 20,
            'orderby'         => $orderby,
            'order'           => $order,
            'search'          => $search,
            'status'          => $status_filter,
            'date_from'       => $date_from,
            'date_to'         => $date_to,
            'conversation_id' => $conversation_id,
        ];

        $conversations = RAPLSAICH_Conversation::get_list($list_args);
        $has_filters = $search !== '' || $status_filter !== '' || $date_from !== '' || $date_to !== '' || $conversation_id > 0;
        $total = $has_filters ? RAPLSAICH_Conversation::get_filtered_count($list_args) : RAPLSAICH_Conversation::get_count();

        // Statistics
        $conv_stats = [
            'total'    => RAPLSAICH_Conversation::get_count(),
            'active'   => RAPLSAICH_Conversation::get_count('active'),
            'closed'   => RAPLSAICH_Conversation::get_count('closed'),
            'archived' => RAPLSAICH_Conversation::get_count('archived'),
            'today'    => RAPLSAICH_Conversation::get_today_count(),
            'handoff'  => RAPLSAICH_Conversation::get_handoff_count(),
        ];

        $path = RAPLSAICH_PLUGIN_DIR . 'templates/admin/conversations.php';
        if (file_exists($path)) {
            include $path;
        } else {
            $this->render_missing_template_notice('conversations.php');
        }
    }

    /**
     * Render knowledge page
     */
    public function render_knowledge_page(): void {
        $page = isset($_GET['paged']) ? absint(wp_unslash($_GET['paged'])) : 1;
        $category = isset($_GET['category']) ? sanitize_text_field(wp_unslash($_GET['category'])) : '';
        $status_filter = isset($_GET['status']) ? sanitize_text_field(wp_unslash($_GET['status'])) : '';

        // Sort parameters
        $allowed_orderby = ['id', 'title', 'category', 'priority', 'created_at'];
        $orderby = isset($_GET['orderby']) && in_array(sanitize_text_field(wp_unslash($_GET['orderby'])), $allowed_orderby, true) ? sanitize_text_field(wp_unslash($_GET['orderby'])) : 'priority';
        $order = isset($_GET['order']) && strtoupper(sanitize_text_field(wp_unslash($_GET['order']))) === 'ASC' ? 'ASC' : 'DESC';

        $list_args = [
            'page'            => $page,
            'per_page'        => 20,
            'category'        => $category,
            'orderby'         => $orderby,
            'order'           => $order,
            'collapse_groups' => true,
        ];
        if (!empty($status_filter)) {
            $list_args['status'] = $status_filter;
        }

        $knowledge_list = RAPLSAICH_Knowledge::get_list($list_args);
        $total = RAPLSAICH_Knowledge::get_count($category, null, $status_filter, '', true);
        $categories = RAPLSAICH_Knowledge::get_categories();
        $draft_count = RAPLSAICH_Knowledge::get_draft_count();

        // Statistics — count documents (one per group), not individual chunks.
        $knowledge_stats = [
            'total'      => RAPLSAICH_Knowledge::get_count('', null, '', '', true),
            'active'     => RAPLSAICH_Knowledge::get_count('', 1, '', '', true),
            'inactive'   => RAPLSAICH_Knowledge::get_count('', 0, '', '', true),
            'categories' => count($categories),
        ];

        // Per-entry embedding failures, shown inline so an entry that could not
        // be embedded says why instead of silently indexing nothing.
        $embed_errors = RAPLSAICH_Knowledge::get_embed_errors();

        // For chunked documents (chunk_total > 1) the list shows the first chunk
        // as the representative row; roll up part/embedded counts and any embed
        // failure across the whole group so the one visible row tells the truth.
        $group_stats = [];
        foreach ($knowledge_list as $__item) {
            if (!empty($__item['group_id']) && (int) ($__item['chunk_total'] ?? 1) > 1) {
                $gid        = (string) $__item['group_id'];
                $member_ids = RAPLSAICH_Knowledge::group_member_ids($gid);
                $error_code = '';
                foreach ($member_ids as $mid) {
                    if (isset($embed_errors[$mid]) && is_array($embed_errors[$mid])) {
                        $error_code = (string) ($embed_errors[$mid]['code'] ?? '');
                        if ($error_code !== '') {
                            break;
                        }
                    }
                }
                $group_stats[(int) $__item['id']] = [
                    'parts'      => (int) $__item['chunk_total'],
                    'embedded'   => RAPLSAICH_Knowledge::count_group_embedded($gid),
                    'error_code' => $error_code,
                ];
            }
        }
        unset($__item);

        $path = RAPLSAICH_PLUGIN_DIR . 'templates/admin/knowledge.php';
        if (file_exists($path)) {
            include $path;
        } else {
            $this->render_missing_template_notice('knowledge.php');
        }
    }

    /**
     * Get dashboard stats
     */
    private function get_dashboard_stats(): array {
        return [
            'total_conversations' => RAPLSAICH_Conversation::get_count(),
            'today_messages'      => RAPLSAICH_Message::get_today_count(),
            'indexed_pages'       => RAPLSAICH_Content_Index::get_count(),
            'knowledge_count'     => RAPLSAICH_Knowledge::get_count('', 1),
            'total_tokens'        => RAPLSAICH_Message::get_total_tokens(30),
        ];
    }

    /**
     * Manual crawl AJAX
     */
    public function ajax_manual_crawl(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $crawler = new RAPLSAICH_Site_Crawler();
        $results = $crawler->crawl_all_manual();

        wp_send_json_success([
            'message' => sprintf(
                /* translators: 1: number of indexed items, 2: number of updated items, 3: number of skipped items */
                __('Crawl complete: %1$d indexed, %2$d updated, %3$d skipped', 'rapls-ai-chatbot'),
                $results['indexed'],
                $results['updated'],
                $results['skipped']
            ),
            'results' => $results,
        ]);
    }

    /**
     * Delete index by post_id AJAX
     */
    public function ajax_delete_index(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $post_id = absint(wp_unslash($_POST['post_id'] ?? 0));
        $index_id = absint(wp_unslash($_POST['index_id'] ?? 0));

        if (!$post_id && !$index_id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        // Delete by primary key (index_id) for external URLs (post_id=0), or by post_id for WP content
        $result = $index_id
            ? RAPLSAICH_Content_Index::delete_by_id($index_id)
            : RAPLSAICH_Content_Index::delete_by_post_id($post_id);

        if ($result !== false) {
            wp_send_json_success([
                'message' => __('Index deleted.', 'rapls-ai-chatbot'),
            ]);
        } else {
            wp_send_json_error(__('Failed to delete.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Delete all index AJAX
     */
    public function ajax_delete_all_index(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        if (!$this->verify_destructive_token('delete_all_index')) {
            return;
        }

        $result = RAPLSAICH_Content_Index::truncate();

        // Clear last crawl status
        delete_option('raplsaich_last_crawl');
        delete_option('raplsaich_last_crawl_run');
        delete_option('raplsaich_last_crawl_results');

        wp_send_json_success([
            'message' => __('All index data deleted.', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * Exclude a post from crawler AJAX
     */
    public function ajax_crawler_exclude_post(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $post_id = absint(wp_unslash($_POST['post_id'] ?? 0));
        if (!$post_id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        $settings = get_option('raplsaich_settings', []);
        $exclude_ids = $settings['crawler_exclude_ids'] ?? [];

        if (!in_array($post_id, $exclude_ids, true)) {
            $exclude_ids[] = $post_id;
            $settings['crawler_exclude_ids'] = array_values($exclude_ids);
            update_option('raplsaich_settings', $settings);
        }

        // Remove from index
        RAPLSAICH_Content_Index::delete_by_post_id($post_id);

        wp_send_json_success([
            /* translators: notification after excluding a page from learning */
            'message' => __('Excluded from learning.', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * Re-include a post in crawler AJAX
     */
    public function ajax_crawler_include_post(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $post_id = absint(wp_unslash($_POST['post_id'] ?? 0));
        if (!$post_id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        $settings = get_option('raplsaich_settings', []);
        $exclude_ids = $settings['crawler_exclude_ids'] ?? [];
        $exclude_ids = array_values(array_diff($exclude_ids, [$post_id]));
        $settings['crawler_exclude_ids'] = $exclude_ids;
        update_option('raplsaich_settings', $settings);

        wp_send_json_success([
            /* translators: notification after removing a page from the exclusion list */
            'message' => __('Exclusion removed.', 'rapls-ai-chatbot'),
        ]);
    }

    /**
     * API connection test AJAX
     */
    public function ajax_test_api(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $provider = sanitize_text_field(wp_unslash($_POST['provider'] ?? 'openai'));
        // Use lighter sanitization for API keys — sanitize_text_field strips characters
        // that some providers may use in key formats. Only remove control chars and trim.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- API keys contain special chars that sanitize_text_field strips
        $api_key = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_unslash($_POST['api_key'] ?? '')));
        $use_saved = !empty(sanitize_text_field(wp_unslash($_POST['use_saved'] ?? '')));

        // If no key entered but use_saved flag set, decrypt the saved key
        if (empty($api_key) && $use_saved) {
            $settings = get_option('raplsaich_settings', []);
            $key_field = $provider . '_api_key';
            $saved = $settings[$key_field] ?? '';
            if (!empty($saved)) {
                $api_key = $this->decrypt_api_key($saved);
            }
        }

        if (empty($api_key)) {
            wp_send_json_error(__('Please enter an API key.', 'rapls-ai-chatbot'));
        }

        try {
            if ($provider === 'claude') {
                $ai = new RAPLSAICH_Claude_Provider();
            } elseif ($provider === 'gemini') {
                $ai = new RAPLSAICH_Gemini_Provider();
            } elseif ($provider === 'openrouter') {
                $ai = new RAPLSAICH_OpenRouter_Provider();
            } elseif ($provider === 'compat') {
                // Generic OpenAI-compatible endpoint — needs the base URL to validate.
                $base_url = esc_url_raw(trim(wp_unslash($_POST['base_url'] ?? '')));
                if ($base_url === '') {
                    $settings = get_option('raplsaich_settings', []);
                    $base_url = $settings['compat_base_url'] ?? '';
                }
                if ($base_url === '') {
                    wp_send_json_error(__('Please enter the base URL first.', 'rapls-ai-chatbot'));
                }
                $ai = new RAPLSAICH_OpenAI_Compatible_Provider();
                $ai->set_base_url($base_url);
            } else {
                $ai = new RAPLSAICH_OpenAI_Provider();
            }

            $ai->set_api_key($api_key);

            if ($ai->validate_api_key()) {
                if (!$use_saved) {
                    $settings = get_option('raplsaich_settings', []);
                    $settings[$provider . '_api_key'] = $this->maybe_encrypt_api_key($api_key);
                    // Persist the base URL entered in the test so it isn't lost if the
                    // admin tests before saving the form.
                    if ($provider === 'compat' && !empty($base_url)) {
                        $settings['compat_base_url'] = $base_url;
                    }
                    update_option('raplsaich_settings', $settings);
                }
                wp_send_json_success(__('Connection successful! API key saved.', 'rapls-ai-chatbot'));
            } else {
                wp_send_json_error(__('Invalid API key.', 'rapls-ai-chatbot'));
            }
        } catch (Exception $e) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH ajax_test_api: ' . $e->getMessage());
            }
            self::log_diagnostic_event('api_test_failed');
            wp_send_json_error(__('API request failed. Please check your API key and try again.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Onboarding: validate a freshly entered OpenRouter API key, and on success
     * save it (encrypted), switch the active provider to OpenRouter, and set
     * the model to a concrete :free model id (resolved from /v1/models — the
     * "openrouter/free" router does not exist on the OpenRouter side). Used by
     * the empty-state panel for brand-new installs without any provider key.
     */
    public function ajax_onboard_openrouter_test(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(['code' => 'forbidden', 'message' => __('Permission denied.', 'rapls-ai-chatbot')]);
        }

        // Lighter sanitization for API keys — control chars + trim only.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $api_key = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_unslash($_POST['api_key'] ?? '')));

        if (empty($api_key)) {
            wp_send_json_error(['code' => 'empty', 'message' => __('Please enter an API key.', 'rapls-ai-chatbot')]);
        }

        // OpenRouter keys always begin with "sk-or-". Reject early so an OpenAI /
        // Anthropic key pasted into the wrong field never reaches OpenRouter.
        if (strpos($api_key, 'sk-or-') !== 0) {
            wp_send_json_error([
                'code'    => 'wrong_format',
                'message' => __('This does not look like an OpenRouter API key. OpenRouter keys start with "sk-or-". Generate one at openrouter.ai/keys.', 'rapls-ai-chatbot'),
            ]);
        }

        // Validate via GET /v1/auth/key (requires real auth — returns 401 for an
        // invalid or unrecognized key, unlike /v1/models which returns the public
        // catalog and falsely 200s for any string).
        $response = wp_remote_get('https://openrouter.ai/api/v1/auth/key', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'HTTP-Referer'  => get_site_url(),
                'X-Title'       => 'Rapls AI Chatbot',
            ],
        ]);

        if (is_wp_error($response)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH ajax_onboard_openrouter_test (network): ' . $response->get_error_message());
            }
            wp_send_json_error(['code' => 'network', 'message' => __('Could not reach OpenRouter. Please try again later.', 'rapls-ai-chatbot')]);
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code === 401 || $code === 403) {
            wp_send_json_error(['code' => 'auth', 'message' => __('Key is not valid. Check that you copied it correctly.', 'rapls-ai-chatbot')]);
        }
        if ($code === 429) {
            wp_send_json_error(['code' => 'rate_limit', 'message' => __('Free tier rate limit reached. Wait a moment or switch to a paid model.', 'rapls-ai-chatbot')]);
        }
        if ($code < 200 || $code >= 300) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH ajax_onboard_openrouter_test (http ' . $code . '): ' . wp_remote_retrieve_body($response));
            }
            wp_send_json_error(['code' => 'http_' . $code, 'message' => __('Got an unexpected response. Please retry.', 'rapls-ai-chatbot')]);
        }

        // /v1/auth/key returns {"data": {"label": ..., "usage": ..., "limit": ...}}
        // The presence of a "data" object confirms a genuine, authenticated reply.
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['data'])) {
            wp_send_json_error(['code' => 'parse', 'message' => __('Got an unexpected response. Please retry.', 'rapls-ai-chatbot')]);
        }

        // Key valid — now fetch the model catalog to pick a concrete :free model.
        $models_response = wp_remote_get('https://openrouter.ai/api/v1/models', [
            'timeout' => 15,
            'headers' => [
                'Authorization' => 'Bearer ' . $api_key,
                'HTTP-Referer'  => get_site_url(),
                'X-Title'       => 'Rapls AI Chatbot',
            ],
        ]);
        $picked = 'openrouter/auto';
        if (!is_wp_error($models_response) && wp_remote_retrieve_response_code($models_response) === 200) {
            $models_body = json_decode(wp_remote_retrieve_body($models_response), true);
            if (is_array($models_body) && !empty($models_body['data']) && is_array($models_body['data'])) {
                $picked = $this->pick_free_model_from_models_payload($models_body['data']);
            }
        }

        // Success — persist key (encrypted), switch provider + model.
        $settings = get_option('raplsaich_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }
        $settings['openrouter_api_key'] = $this->maybe_encrypt_api_key($api_key);
        $settings['ai_provider']        = 'openrouter';
        $settings['openrouter_model']   = $picked;
        update_option('raplsaich_settings', $settings);

        // Pre-warm the runtime resolver cache so /v1/models is not re-hit on first chat.
        set_transient('raplsaich_or_free_model_v1', $picked, 6 * HOUR_IN_SECONDS);

        wp_send_json_success([
            'message'  => __('Connected. Your chatbot is ready to deploy.', 'rapls-ai-chatbot'),
            'provider' => 'openrouter',
            'model'    => $picked,
        ]);
    }

    /**
     * Onboarding: validate a freshly entered Google Gemini API key, and on success
     * save it (encrypted), switch the active provider to Gemini, and set the model
     * to a free-tier model id (gemini-2.5-flash). Used by the empty-state panel for
     * brand-new installs without any provider key.
     *
     * Note: Gemini has no ":free" model suffix — "free" is a usage tier, not a model
     * variant. The OpenRouter free-model catalog logic does not apply here, so a
     * known free-tier model id is set directly.
     */
    public function ajax_onboard_gemini_test(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(['code' => 'forbidden', 'message' => __('Permission denied.', 'rapls-ai-chatbot')]);
        }

        // Lighter sanitization for API keys — control chars + trim only.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $api_key = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_unslash($_POST['api_key'] ?? '')));

        if (empty($api_key)) {
            wp_send_json_error(['code' => 'empty', 'message' => __('Please enter an API key.', 'rapls-ai-chatbot')]);
        }

        // Gemini keys come in two shapes: the legacy "AIza" standard key and the
        // newer "AQ." auth key that Google AI Studio now issues by default (the
        // "AIza" format is being phased out — standard keys are rejected from
        // 2026-06-19 unless restricted, and fully from 2026-09). We therefore do
        // not hard-require a Gemini prefix — the live API check below is
        // authoritative — but we still reject keys that clearly belong to another
        // provider so an OpenAI / OpenRouter key pasted here fails fast.
        if (strpos($api_key, 'sk-') === 0) {
            wp_send_json_error([
                'code'    => 'wrong_format',
                'message' => __('This looks like an OpenAI or OpenRouter key, not a Gemini key. Create a Gemini key at aistudio.google.com/apikey.', 'rapls-ai-chatbot'),
            ]);
        }

        // Validate via GET /v1beta/models (requires a valid key — returns 400/403 for
        // an invalid or unauthorized key). The key goes in the x-goog-api-key header
        // (Google's recommended method; keeps it out of logs and works with both the
        // legacy "AIza" and new "AQ." key formats). Same approach the provider uses.
        $response = wp_remote_get('https://generativelanguage.googleapis.com/v1beta/models', [
            'timeout' => 15,
            'headers' => ['x-goog-api-key' => $api_key],
        ]);

        if (is_wp_error($response)) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH ajax_onboard_gemini_test (network): ' . $response->get_error_message());
            }
            wp_send_json_error(['code' => 'network', 'message' => __('Could not reach Google. Please try again later.', 'rapls-ai-chatbot')]);
        }

        $code = (int) wp_remote_retrieve_response_code($response);

        if ($code === 400 || $code === 401 || $code === 403) {
            wp_send_json_error(['code' => 'auth', 'message' => __('Key is not valid. Check that you copied it correctly.', 'rapls-ai-chatbot')]);
        }
        if ($code === 429) {
            wp_send_json_error(['code' => 'rate_limit', 'message' => __('Free tier rate limit reached. Wait a moment or switch to a paid tier.', 'rapls-ai-chatbot')]);
        }
        if ($code < 200 || $code >= 300) {
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                error_log('RAPLSAICH ajax_onboard_gemini_test (http ' . $code . '): ' . wp_remote_retrieve_body($response));
            }
            wp_send_json_error(['code' => 'http_' . $code, 'message' => __('Got an unexpected response. Please retry.', 'rapls-ai-chatbot')]);
        }

        // A 200 with a "models" array confirms a genuine, authorized reply.
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['models'])) {
            wp_send_json_error(['code' => 'parse', 'message' => __('Got an unexpected response. Please retry.', 'rapls-ai-chatbot')]);
        }

        // Pick a free-tier default model, preferring gemini-2.5-flash, but fall back
        // to whatever the account can actually call if the preferred id is absent.
        $picked = $this->pick_free_gemini_model($body['models']);

        // Success — persist key (encrypted), switch provider + model.
        $settings = get_option('raplsaich_settings', []);
        if (!is_array($settings)) {
            $settings = [];
        }
        $settings['gemini_api_key'] = $this->maybe_encrypt_api_key($api_key);
        $settings['ai_provider']    = 'gemini';
        $settings['gemini_model']   = $picked;
        update_option('raplsaich_settings', $settings);

        wp_send_json_success([
            'message'  => __('Connected. Your chatbot is ready to deploy.', 'rapls-ai-chatbot'),
            'provider' => 'gemini',
            'model'    => $picked,
        ]);
    }

    /**
     * Pick a free-tier Gemini chat model id from a /v1beta/models "models" array.
     * Prefers the Gemini 3 Flash-Lite models (free tier, light thinking), then
     * 3.8 Flash, then the 2.5 models (served only to projects that already
     * used them); falls back to the preferred default id if the payload cannot
     * be matched.
     */
    private function pick_free_gemini_model(array $models): string {
        $available = [];
        foreach ($models as $m) {
            if (empty($m['name']) || !is_string($m['name'])) {
                continue;
            }
            // Only models that support text generation are usable for chat.
            $methods = $m['supportedGenerationMethods'] ?? [];
            if (is_array($methods) && !empty($methods) && !in_array('generateContent', $methods, true)) {
                continue;
            }
            $available[str_replace('models/', '', $m['name'])] = true;
        }

        $preferred = apply_filters('raplsaich_gemini_free_preferred', [
            'gemini-3.5-flash-lite',
            'gemini-3.1-flash-lite',
            'gemini-3.8-flash',
            'gemini-2.5-flash',
            'gemini-2.5-flash-lite',
        ]);

        foreach ($preferred as $candidate) {
            if (isset($available[$candidate])) {
                return $candidate;
            }
        }

        return 'gemini-3.5-flash-lite';
    }

    /**
     * Pick a concrete :free model id from a /v1/models data array.
     * Same preference order as RAPLSAICH_OpenRouter_Provider::resolve_free_model_id().
     * Returns 'openrouter/auto' if no free model is present in the payload.
     */
    private function pick_free_model_from_models_payload(array $data): string {
        $ids = [];
        foreach ($data as $m) {
            if (!empty($m['id']) && is_string($m['id'])) {
                $ids[$m['id']] = $m;
            }
        }

        $preferred = apply_filters('raplsaich_openrouter_free_preferred', [
            'openai/gpt-oss-120b:free',
            'nvidia/nemotron-3-super-120b-a12b:free',
            'google/gemma-4-31b-it:free',
            'z-ai/glm-4.5-air:free',
            'openai/gpt-oss-20b:free',
            'meta-llama/llama-3.3-70b-instruct:free',
            'nousresearch/hermes-3-llama-3.1-405b:free',
        ]);

        foreach ($preferred as $candidate) {
            if (isset($ids[$candidate])) {
                return $candidate;
            }
        }

        // Fallback: any :free model with zero prompt price, excluding obvious
        // non-chat patterns (safety classifiers, embeddings, audio, guard).
        $non_chat_patterns = ['safety', 'embed', '-audio', 'tts', 'guard'];
        foreach ($ids as $id => $m) {
            if (substr($id, -5) !== ':free') {
                continue;
            }
            if ((float) ($m['pricing']['prompt'] ?? 1) != 0) {
                continue;
            }
            $lower = strtolower($id);
            $is_non_chat = false;
            foreach ($non_chat_patterns as $pat) {
                if (strpos($lower, $pat) !== false) {
                    $is_non_chat = true;
                    break;
                }
            }
            if ($is_non_chat) {
                continue;
            }
            return $id;
        }

        return 'openrouter/auto';
    }

    /**
     * Fetch models from API via AJAX
     */
    public function ajax_fetch_models(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $provider = sanitize_text_field(wp_unslash($_POST['provider'] ?? 'openai'));
        // Use lighter sanitization for API keys — sanitize_text_field strips characters
        // that some providers may use in key formats. Only remove control chars and trim.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- API keys contain special chars that sanitize_text_field strips
        $api_key = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', wp_unslash($_POST['api_key'] ?? '')));
        $use_saved = !empty(sanitize_text_field(wp_unslash($_POST['use_saved'] ?? '')));
        $force_refresh = !empty(sanitize_text_field(wp_unslash($_POST['force_refresh'] ?? '')));

        // Use saved API key if requested
        if ($use_saved || empty($api_key)) {
            $settings = get_option('raplsaich_settings', []);
            $key_field = $provider . '_api_key';
            $saved_key = $settings[$key_field] ?? '';
            if (!empty($saved_key)) {
                $api_key = $this->decrypt_api_key($saved_key);
            }
        }

        if (empty($api_key)) {
            wp_send_json_error(__('API key is required.', 'rapls-ai-chatbot'));
        }

        // Create provider instance
        switch ($provider) {
            case 'claude':
                $ai = new RAPLSAICH_Claude_Provider();
                break;
            case 'gemini':
                $ai = new RAPLSAICH_Gemini_Provider();
                break;
            case 'openrouter':
                $ai = new RAPLSAICH_OpenRouter_Provider();
                break;
            default:
                $ai = new RAPLSAICH_OpenAI_Provider();
                $provider = 'openai';
                break;
        }

        $ai->set_api_key($api_key);

        // Delete cache if force refresh
        if ($force_refresh) {
            $cache_key = 'raplsaich_models_' . $provider . '_v2_' . md5($api_key);
            delete_transient($cache_key);
            // Also delete old cache key format
            delete_transient('raplsaich_models_' . $provider . '_' . md5($api_key));
        }

        // Try API fetch
        $models = $ai->fetch_models_from_api();
        $source = 'api';

        if (empty($models)) {
            // Fallback to hardcoded list
            $models = $ai->get_available_models();
            $source = 'hardcoded';
        } else {
            // Check if from cache (use v2 key format to match provider cache)
            $cache_key_v2 = 'raplsaich_models_' . $provider . '_v2_' . md5($api_key);
            if (get_transient($cache_key_v2) !== false && !$force_refresh) {
                $source = 'cached';
            }
        }

        // Build vision models list
        $vision_models = [];
        if ($provider === 'openai') {
            foreach (array_keys($models) as $model_id) {
                if ($ai->is_vision_model($model_id)) {
                    $vision_models[] = $model_id;
                }
            }
        } elseif ($provider === 'claude') {
            $vision_models = $ai->get_vision_models();
        } elseif ($provider === 'gemini') {
            foreach (array_keys($models) as $model_id) {
                if (strpos($model_id, 'gemini-2') !== false ||
                    strpos($model_id, 'gemini-3') !== false) {
                    $vision_models[] = $model_id;
                }
            }
        }

        wp_send_json_success([
            'models'        => $models,
            'vision_models' => $vision_models,
            'source'        => $source,
        ]);
    }

    /**
     * Decrypt API key.
     *
     * Delegates to the global raplsaich_decrypt_api_key() helper and sets
     * a transient on failure so the admin notice can be displayed.
     */
    private function decrypt_api_key(string $encrypted): string {
        $decrypted = raplsaich_decrypt_api_key($encrypted);

        // Set transient on failure so admin notice is shown
        if ($decrypted === '' && !empty($encrypted) && strpos($encrypted, 'sk-') !== 0 && strpos($encrypted, 'AIza') !== 0 && strpos($encrypted, 'AQ.') !== 0) {
            if (!get_transient('raplsaich_api_key_decryption_failed')) {
                set_transient('raplsaich_api_key_decryption_failed', true, HOUR_IN_SECONDS);
                // Snapshot now: a later re-save would overwrite the recorded
                // fingerprints and the notice could no longer tell the user
                // whether the salts are what changed.
                update_option('raplsaich_encryption_failure', raplsaich_encryption_diagnosis(), false);
            }
        }

        return $decrypted;
    }

    /**
     * The sentence shown when the saved Claude model has been retired.
     *
     * @param string $saved Saved model ID.
     * @param array  $info  RAPLSAICH_Claude_Provider::retirement() result.
     */
    public static function retired_claude_model_message(string $saved, array $info): string {
        $models = (new RAPLSAICH_Claude_Provider())->get_available_models();
        // "Claude Sonnet 4.6 (★ Recommended — …)" → "Claude Sonnet 4.6"
        $new_name = isset($models[$info['to']])
            ? trim(preg_replace('/\s*\(.*$/u', '', $models[$info['to']]))
            : $info['to'];

        if (!empty($info['retired'])) {
            return sprintf(
                /* translators: 1: retired model ID, 2: retirement date, 3: model now used */
                __('The Claude model "%1$s" was retired by Anthropic on %2$s, so chats are being sent to %3$s instead. Choose a model from the list and save to confirm.', 'rapls-ai-chatbot'),
                $saved,
                wp_date(get_option('date_format'), strtotime($info['retired'] . ' 12:00:00 UTC')),
                $new_name
            );
        }
        return sprintf(
            /* translators: 1: retired model ID, 2: model now used */
            __('The Claude model "%1$s" has been retired by Anthropic, so chats are being sent to %2$s instead. Choose a model from the list and save to confirm.', 'rapls-ai-chatbot'),
            $saved,
            $new_name
        );
    }

    /**
     * The sentence shown when the saved OpenAI or Gemini model has been shut
     * down. Claude keeps its own wording (retired_claude_model_message()).
     *
     * @param string $provider 'openai' or 'gemini'.
     * @param string $saved    Saved model ID.
     * @param array  $info     The provider's retirement() result.
     */
    public static function retired_model_message(string $provider, string $saved, array $info): string {
        if ($provider === 'claude') {
            return self::retired_claude_model_message($saved, $info);
        }
        $provider_object = $provider === 'gemini' ? new RAPLSAICH_Gemini_Provider() : new RAPLSAICH_OpenAI_Provider();
        $provider_label  = $provider === 'gemini' ? 'Gemini' : 'OpenAI';
        $models          = $provider_object->get_available_models();
        // "GPT-6 Luna (★ Recommended — …)" → "GPT-6 Luna"
        $new_name = isset($models[$info['to']])
            ? trim(preg_replace('/\s*\(.*$/u', '', $models[$info['to']]))
            : $info['to'];

        if (!empty($info['retired'])) {
            return sprintf(
                /* translators: 1: provider name (OpenAI or Gemini), 2: shut-down model ID, 3: shutdown date, 4: model now used */
                __('The %1$s model "%2$s" was shut down on %3$s, so chats are being sent to %4$s instead. Choose a model from the list and save to confirm.', 'rapls-ai-chatbot'),
                $provider_label,
                $saved,
                wp_date(get_option('date_format'), strtotime($info['retired'] . ' 12:00:00 UTC')),
                $new_name
            );
        }
        return sprintf(
            /* translators: 1: provider name (OpenAI or Gemini), 2: shut-down model ID, 3: model now used */
            __('The %1$s model "%2$s" has been shut down, so chats are being sent to %3$s instead. Choose a model from the list and save to confirm.', 'rapls-ai-chatbot'),
            $provider_label,
            $saved,
            $new_name
        );
    }

    /**
     * The warning shown while the saved model still answers but its
     * retirement has been announced.
     *
     * @param string $provider 'claude', 'openai' or 'gemini'.
     * @param string $saved    Saved model ID.
     * @param array  $info     The provider's scheduled_retirement() result.
     */
    public static function scheduled_retirement_message(string $provider, string $saved, array $info): string {
        switch ($provider) {
            case 'claude':
                $provider_object = new RAPLSAICH_Claude_Provider();
                $provider_label  = 'Claude';
                break;
            case 'gemini':
                $provider_object = new RAPLSAICH_Gemini_Provider();
                $provider_label  = 'Gemini';
                break;
            default:
                $provider_object = new RAPLSAICH_OpenAI_Provider();
                $provider_label  = 'OpenAI';
        }
        $models   = $provider_object->get_available_models();
        $new_name = isset($models[$info['to']])
            ? trim(preg_replace('/\s*\(.*$/u', '', $models[$info['to']]))
            : $info['to'];

        return sprintf(
            /* translators: 1: provider name (Claude, OpenAI or Gemini), 2: model ID, 3: retirement date, 4: model that will be used afterwards */
            __('The %1$s model "%2$s" is scheduled to be retired on %3$s. From then on, chats will be sent to %4$s. To choose the model yourself, select a current model from the list and save.', 'rapls-ai-chatbot'),
            $provider_label,
            $saved,
            wp_date(get_option('date_format'), strtotime($info['retired'] . ' 12:00:00 UTC')),
            $new_name
        );
    }

    /**
     * The saved model's announced-but-future retirement for the active
     * provider, or null.
     *
     * @param string $provider Provider key.
     * @param string $saved    Saved model ID.
     */
    public static function saved_model_scheduled_retirement(string $provider, string $saved): ?array {
        switch ($provider) {
            case 'claude':
                return RAPLSAICH_Claude_Provider::scheduled_retirement($saved);
            case 'openai':
                return RAPLSAICH_OpenAI_Provider::scheduled_retirement($saved);
            case 'gemini':
                return RAPLSAICH_Gemini_Provider::scheduled_retirement($saved);
        }
        return null;
    }

    /**
     * The saved model's retirement details for the active provider, or null.
     *
     * @param string $provider Provider key.
     * @param string $saved    Saved model ID.
     */
    public static function saved_model_retirement(string $provider, string $saved): ?array {
        switch ($provider) {
            case 'claude':
                return RAPLSAICH_Claude_Provider::retirement($saved);
            case 'openai':
                return RAPLSAICH_OpenAI_Provider::retirement($saved);
            case 'gemini':
                return RAPLSAICH_Gemini_Provider::retirement($saved);
        }
        return null;
    }

    /**
     * Admin notice when the selected Claude, OpenAI or Gemini model has been
     * retired / shut down.
     *
     * Once the model stopped answering, visitors were told the AI model was
     * unavailable and to contact the administrator - who had nothing in
     * wp-admin saying why. Shown on every admin screen until a model
     * is saved again, except the settings page, which says it next to the list.
     * (The method name predates OpenAI and Gemini; the hook is unchanged.)
     *
     * A retirement that is announced but still ahead gets a warning instead,
     * on this plugin's own screens only: the model still answers, so it is not
     * worth a notice on every admin screen (guideline 11).
     */
    public function retired_claude_model_notice(): void {
        if (!current_user_can(self::get_manage_cap())) {
            return;
        }
        $settings = get_option('raplsaich_settings', []);
        $provider = is_array($settings) ? (string) ($settings['ai_provider'] ?? '') : '';
        if (!in_array($provider, ['claude', 'openai', 'gemini'], true)) {
            return;
        }
        $saved = (string) ($settings[$provider . '_model'] ?? '');
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen check
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if ($page === 'raplsaich-settings') {
            return;
        }
        $info = self::saved_model_retirement($provider, $saved);
        if (!$info) {
            $scheduled = self::saved_model_scheduled_retirement($provider, $saved);
            if ($scheduled && strpos($page, 'raplsaich') === 0) {
                ?>
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e('Rapls AI Chatbot:', 'rapls-ai-chatbot'); ?></strong>
                        <?php echo esc_html(self::scheduled_retirement_message($provider, $saved, $scheduled)); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=raplsaich-settings')); ?>"><?php esc_html_e('Settings', 'rapls-ai-chatbot'); ?></a>
                    </p>
                </div>
                <?php
            }
            return;
        }
        $settings_url = admin_url('admin.php?page=raplsaich-settings');
        ?>
        <div class="notice notice-warning">
            <p>
                <strong><?php esc_html_e('Rapls AI Chatbot:', 'rapls-ai-chatbot'); ?></strong>
                <?php echo esc_html(self::retired_model_message($provider, $saved, $info)); ?>
                <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Settings', 'rapls-ai-chatbot'); ?></a>
            </p>
        </div>
        <?php
    }

    /**
     * Show admin notice when API key decryption fails
     */
    public function api_key_decryption_notice(): void {
        if (!get_transient('raplsaich_api_key_decryption_failed')) {
            return;
        }
        $settings = get_option('raplsaich_settings', []);

        // wpai provider (WordPress 7.0 AI Client) reads credentials from
        // Settings → Connectors, so a broken plugin-stored API key is
        // irrelevant. Clear the stale transient and skip the notice.
        $active_provider = $settings['ai_provider'] ?? 'openai';
        if ($active_provider === 'wpai') {
            delete_transient('raplsaich_api_key_decryption_failed');
            return;
        }

        // The transient may have been set while decrypting an *unused*
        // provider's stale key (e.g. an old Claude key left behind after
        // the user switched to OpenAI). Only nag the user if the active
        // provider's own key actually fails to decrypt. Otherwise clear
        // the transient and stay quiet.
        $active_key_field = $active_provider . '_api_key';
        $encrypted = $settings[$active_key_field] ?? '';
        if ($encrypted === '') {
            // No key set on the active provider — nothing to warn about.
            delete_transient('raplsaich_api_key_decryption_failed');
            delete_option('raplsaich_encryption_failure');
            return;
        }
        if (raplsaich_decrypt_api_key($encrypted) !== '') {
            // Active provider's key decrypts fine — the failure that set the
            // transient came from another (unused) provider's stored key.
            delete_transient('raplsaich_api_key_decryption_failed');
            delete_option('raplsaich_encryption_failure');
            return;
        }

        if (!current_user_can(self::get_manage_cap())) {
            return;
        }
        $settings_url = admin_url('admin.php?page=raplsaich-settings');

        // Snapshot taken when decryption first failed; falls back to a live
        // reading if the option is missing (e.g. upgraded mid-failure).
        $failure = get_option('raplsaich_encryption_failure', []);
        if (!is_array($failure) || !array_key_exists('salt_changed', $failure)) {
            $failure = raplsaich_encryption_diagnosis();
        }

        list($cause, $advice) = self::decryption_failure_explanation($failure);
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e('Rapls AI Chatbot:', 'rapls-ai-chatbot'); ?></strong>
                <?php
                printf(
                    /* translators: %s: link to settings page */
                    esc_html__('API key decryption failed. Please re-enter your API key in %s.', 'rapls-ai-chatbot'),
                    '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'rapls-ai-chatbot') . '</a>'
                );
                ?>
            </p>
            <?php if ($cause !== '') : ?>
                <p><?php echo esc_html($cause); ?></p>
            <?php endif; ?>
            <?php if ($advice !== '') : ?>
                <p><?php echo esc_html($advice); ?></p>
            <?php endif; ?>
        </div>
        <?php
        // Clear the transient once shown
        delete_transient('raplsaich_api_key_decryption_failed');
    }

    /**
     * Explain a decryption failure in plain words.
     *
     * Shared by the API-key and reCAPTCHA notices so both name the same cause.
     *
     * @param array $failure Result of raplsaich_encryption_diagnosis() (or its snapshot).
     * @return array [string $cause, string $advice] — either may be ''.
     */
    private static function decryption_failure_explanation(array $failure): array {
        $cause = '';
        if (!empty($failure['known']) && $failure['salt_changed'] === true) {
            $saved_at = !empty($failure['saved_at'])
                ? wp_date(get_option('date_format'), (int) $failure['saved_at'])
                : '';
            $cause = $saved_at !== ''
                /* translators: %s: date the key was last saved */
                ? sprintf(__('Your WordPress security salts have changed since the key was saved on %s. A security plugin that rotates salts, an object cache problem, or a restored database can all cause this.', 'rapls-ai-chatbot'), $saved_at)
                : __('Your WordPress security salts have changed since the key was saved. A security plugin that rotates salts, an object cache problem, or a restored database can all cause this.', 'rapls-ai-chatbot');
        } elseif (!empty($failure['known']) && $failure['salt_changed'] === false) {
            // The recorded fingerprint belongs to whichever secret was saved
            // last, not to this one — so "unchanged" cannot prove where this
            // value came from. List every way it can be left under an old key.
            $cause = __('Your WordPress security salts have not changed since a key was last saved, so this value was most likely saved under an earlier key: before the salts last changed, before RAPLSAICH_ENCRYPTION_KEY was added, or on another site (for example a database copied from staging or a restored backup).', 'rapls-ai-chatbot');
        }

        $advice = '';
        if (raplsaich_encryption_key_source() === 'salt') {
            $advice = __('To keep the key working even when the salts change, define RAPLSAICH_ENCRYPTION_KEY (a long random string) in wp-config.php.', 'rapls-ai-chatbot');
        }

        return [$cause, $advice];
    }

    /**
     * Warn when reCAPTCHA is on but its secret key can no longer be decrypted.
     *
     * The secret is encrypted with the same key as the API keys, so a salt
     * change breaks it too. The chat then refuses every message with
     * recaptcha_misconfigured, which visitors see only as the generic
     * "currently unavailable" text — and api_key_decryption_notice() never
     * looked at this field, so nothing told the site owner why.
     */
    public function recaptcha_secret_decryption_notice(): void {
        if (!current_user_can(self::get_manage_cap())) {
            return;
        }

        $settings = get_option('raplsaich_settings', []);
        if (!is_array($settings) || empty($settings['recaptcha_enabled'])) {
            return;
        }

        $secret = (string) ($settings['recaptcha_secret_key'] ?? '');
        if ($secret === '' || (strpos($secret, 'encg:') !== 0 && strpos($secret, 'enc:') !== 0)) {
            return; // Not set (a separate setup problem) or not encrypted.
        }

        // Same peel-off loop as verify_recaptcha(): older versions could
        // double-encrypt, so decrypt up to three layers.
        for ($i = 0; $i < 3 && (strpos($secret, 'encg:') === 0 || strpos($secret, 'enc:') === 0); $i++) {
            $secret = self::decrypt_secret_static($secret);
        }
        if ($secret !== '') {
            return;
        }

        list($cause, $advice) = self::decryption_failure_explanation(raplsaich_encryption_diagnosis());
        $settings_url = admin_url('admin.php?page=raplsaich-settings');
        ?>
        <div class="notice notice-error">
            <p>
                <strong><?php esc_html_e('Rapls AI Chatbot:', 'rapls-ai-chatbot'); ?></strong>
                <?php
                printf(
                    /* translators: %s: link to settings page */
                    esc_html__('The reCAPTCHA secret key could not be decrypted, so every chat message is being refused. Please re-enter the secret key in %s.', 'rapls-ai-chatbot'),
                    '<a href="' . esc_url($settings_url) . '">' . esc_html__('Settings', 'rapls-ai-chatbot') . '</a>'
                );
                ?>
            </p>
            <?php if ($cause !== '') : ?>
                <p><?php echo esc_html($cause); ?></p>
            <?php endif; ?>
            <?php if ($advice !== '') : ?>
                <p><?php echo esc_html($advice); ?></p>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Warn users whose Google Gemini key is a legacy "AIza" standard key.
     *
     * Google is retiring the standard "AIza" key format: from 2026-06-19 the
     * Gemini API rejects requests from *unrestricted* standard keys, and from
     * 2026-09 it rejects all standard keys. New keys issued by AI Studio are the
     * "AQ." auth format. This notice tells affected users how to keep working
     * (migrate to an "AQ." key, or restrict the existing key). It self-clears
     * once the stored key is an "AQ." key (the condition simply stops matching).
     *
     * Shown only on the plugin's own admin pages, and only when Gemini is
     * actually in use (chat provider or embedding provider).
     */
    /**
     * Tell the admin when the database refused the last settings write.
     * The flag is set by the update_option/add_option hooks in helpers.php.
     */
    public function settings_write_failed_notice(): void {
        if (!current_user_can(self::get_manage_cap()) || !get_transient('raplsaich_settings_write_failed')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'raplsaich') !== 0) {
            return;
        }

        // Shown once; the next failed write sets it again.
        delete_transient('raplsaich_settings_write_failed');

        echo '<div class="notice notice-error"><p>'
            . esc_html__('The chatbot settings could not be saved: the database rejected the last change, so the previous settings are still in effect. Try saving again. If this keeps happening, ask your host to check the database error log.', 'rapls-ai-chatbot')
            . '</p></div>';
    }

    public function gemini_legacy_key_notice(): void {
        if (!current_user_can(self::get_manage_cap())) {
            return;
        }

        // Plugin pages only — do not nag across all of wp-admin.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'raplsaich') !== 0) {
            return;
        }

        $settings = get_option('raplsaich_settings', []);
        if (!is_array($settings) || empty($settings['gemini_api_key'])) {
            return;
        }

        // Only warn when Gemini is actually used for chat or embeddings.
        $gemini_in_use = ($settings['ai_provider'] ?? '') === 'gemini'
            || ($settings['embedding_provider'] ?? '') === 'gemini';
        if (!$gemini_in_use) {
            return;
        }

        // Legacy standard keys start with "AIza"; the new auth keys start with
        // "AQ.". Only the legacy format is affected by the retirement.
        $key = raplsaich_decrypt_api_key($settings['gemini_api_key']);
        if ($key === '' || strpos($key, 'AIza') !== 0) {
            return;
        }

        $studio_url   = 'https://aistudio.google.com/apikey';
        $settings_url = admin_url('admin.php?page=raplsaich-settings');
        ?>
        <div class="notice notice-warning is-dismissible">
            <p>
                <strong><?php esc_html_e('Rapls AI Chatbot — Google Gemini API key action needed', 'rapls-ai-chatbot'); ?></strong>
            </p>
            <p>
                <?php esc_html_e('Your saved Google Gemini API key is a legacy "AIza" standard key. Google is retiring this key format: since June 19, 2026 the Gemini API rejects requests from unrestricted standard keys, and from September 2026 it rejects all standard keys. If you do nothing, your chatbot (and Gemini-based site learning, if enabled) will stop responding.', 'rapls-ai-chatbot'); ?>
            </p>
            <p><strong><?php esc_html_e('How to fix it (pick one):', 'rapls-ai-chatbot'); ?></strong></p>
            <ol style="margin: 4px 0 8px 20px;">
                <li>
                    <?php
                    printf(
                        /* translators: 1: opening link tag to Google AI Studio, 2: closing link tag, 3: opening link tag to settings, 4: closing link tag */
                        esc_html__('Recommended — create a new key in %1$sGoogle AI Studio%2$s (it will be issued in the new "AQ." auth format) and paste it into %3$sSettings → AI Settings → Gemini%4$s.', 'rapls-ai-chatbot'),
                        '<a href="' . esc_url($studio_url) . '" target="_blank" rel="noopener noreferrer">',
                        '</a>',
                        '<a href="' . esc_url($settings_url) . '">',
                        '</a>'
                    );
                    ?>
                </li>
                <li>
                    <?php esc_html_e('Or keep your current key working for now: in Google AI Studio, open the API Keys page, hover the key, choose "Add restrictions" → "Restrict to Gemini API only", and save. A restricted standard key keeps working past June 19, 2026, but is still fully retired in September 2026 — so plan to switch to an "AQ." key.', 'rapls-ai-chatbot'); ?>
                </li>
            </ol>
            <p>
                <?php esc_html_e('This notice disappears automatically once you save an "AQ." key.', 'rapls-ai-chatbot'); ?>
            </p>
        </div>
        <?php
    }

    /**
     * Show build identifier in admin footer on plugin pages.
     *
     * @param string $text Existing footer text.
     * @return string Modified footer text.
     */
    public function admin_footer_build_info($text) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'raplsaich') !== 0) {
            return $text;
        }
        $build = defined('RAPLSAICH_BUILD') ? RAPLSAICH_BUILD : '';
        if ($build && strpos($build, 'Format') === false) {
            $text .= ' | Rapls AI Chatbot v' . esc_html(RAPLSAICH_VERSION) . ' build ' . esc_html($build);
        } else {
            $text .= ' | Rapls AI Chatbot v' . esc_html(RAPLSAICH_VERSION);
        }
        return $text;
    }

    /**
     * Show admin notice when public API defense settings are weak
     */
    public function security_settings_notice(): void {
        if (!current_user_can(self::get_manage_cap())) {
            return;
        }

        $settings = get_option('raplsaich_settings', []);
        $errors   = [];
        $warnings = [];

        // Check reCAPTCHA misconfiguration (critical — chat is broken)
        $recaptcha_enabled = !empty($settings['recaptcha_enabled']);
        $recaptcha_site_key_set = !empty($settings['recaptcha_site_key']);
        $recaptcha_secret_set = !empty($settings['recaptcha_secret_key']);

        if ($recaptcha_enabled && (!$recaptcha_site_key_set || !$recaptcha_secret_set)) {
            $errors[] = __('reCAPTCHA is enabled but not fully configured (missing site key or secret key). Chat, lead, and offline endpoints will reject all requests until configured.', 'rapls-ai-chatbot');
        } elseif (!$recaptcha_enabled) {
            $warnings[] = __('reCAPTCHA is not enabled. Public chat and lead form endpoints are unprotected against bots.', 'rapls-ai-chatbot');
        }

        // Check rate limit
        $rate_limit = intval($settings['rate_limit'] ?? 20);
        if ($rate_limit <= 0) {
            $warnings[] = __('Rate limiting is disabled. Public API endpoints have no request frequency restrictions.', 'rapls-ai-chatbot');
        }

        // Check WP-Cron (informational — chat works without it, but crawl/cleanup won't run)
        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
            $warnings[] = __('WP-Cron is disabled (DISABLE_WP_CRON). Scheduled tasks (site crawl, conversation cleanup) will not run automatically. Chat functionality is not affected. If you use a server-side cron (crontab) to trigger wp-cron.php, you can safely ignore this notice.', 'rapls-ai-chatbot');
        }

        // M-1: Check SameSite=None on non-SSL site (cookie will silently fail in browsers)
        $samesite = apply_filters('raplsaich_cookie_samesite', 'Lax');
        if ($samesite === 'None' && !is_ssl()) {
            $errors[] = __('SameSite=None is set via the raplsaich_cookie_samesite filter, but this site does not use HTTPS. Browsers require Secure cookies for SameSite=None, so the session cookie will not be sent. Sessions will reset on every page load. Remove the filter or switch to HTTPS.', 'rapls-ai-chatbot');
        }

        // Proxy trust without trusted proxies configured
        if (!empty($settings['trust_proxy_ip'])) {
            $raw_proxies = (array) apply_filters('raplsaich_trusted_proxies', []);
            if (empty($raw_proxies) && empty($settings['trust_cloudflare_ip'])) {
                $warnings[] = __('Reverse proxy trust is enabled but no trusted proxy IPs are configured via the raplsaich_trusted_proxies filter. X-Forwarded-For header will only be trusted from private/loopback IPs. Add your proxy IPs via the filter for correct IP detection.', 'rapls-ai-chatbot');
            }
        }

        // Deep-link to the Security tab. assets/js/admin.js reads window.location.hash
        // on settings page load and activates the matching nav-tab, so appending the
        // anchor lands the admin directly on the relevant section instead of the
        // default AI Settings tab.
        $settings_url = admin_url('admin.php?page=raplsaich-settings') . '#tab-security';

        // Critical errors (red, not dismissible, shown on all admin pages)
        if (!empty($errors)) {
            ?>
            <div class="notice notice-error" id="raplsaich-security-error-notice">
                <p>
                    <strong><?php esc_html_e('Rapls AI Chatbot - Configuration Error:', 'rapls-ai-chatbot'); ?></strong>
                </p>
                <ul style="list-style: disc; margin-left: 20px;">
                    <?php foreach ($errors as $error) : ?>
                        <li><?php echo esc_html($error); ?></li>
                    <?php endforeach; ?>
                </ul>
                <p>
                    <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Go to Settings', 'rapls-ai-chatbot'); ?></a>
                </p>
            </div>
            <?php
        }

        // Warnings (yellow, dismissible, only on plugin pages)
        if (empty($warnings)) {
            return;
        }

        // Only show warnings on our plugin pages
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $page = isset($_GET['page']) ? sanitize_text_field(wp_unslash($_GET['page'])) : '';
        if (strpos($page, 'raplsaich') !== 0) {
            return;
        }

        // Allow dismissing for 30 days
        if (get_transient('raplsaich_security_notice_dismissed')) {
            return;
        }

        $dismiss_nonce = wp_create_nonce('raplsaich_dismiss_security_notice');
        ?>
        <div class="notice notice-warning is-dismissible" id="raplsaich-security-notice">
            <p>
                <strong><?php esc_html_e('Rapls AI Chatbot - Security:', 'rapls-ai-chatbot'); ?></strong>
            </p>
            <ul style="list-style: disc; margin-left: 20px;">
                <?php foreach ($warnings as $warning) : ?>
                    <li><?php echo esc_html($warning); ?></li>
                <?php endforeach; ?>
            </ul>
            <p>
                <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Go to Settings', 'rapls-ai-chatbot'); ?></a>
                &nbsp;|&nbsp;
                <a href="#" id="raplsaich-dismiss-security" style="color: #999;"><?php esc_html_e('Dismiss for 30 days', 'rapls-ai-chatbot'); ?></a>
            </p>
        </div>
        <?php
        $dismiss_js = sprintf(
            'document.getElementById("raplsaich-dismiss-security").addEventListener("click",function(e){' .
            'e.preventDefault();var x=new XMLHttpRequest();' .
            'x.open("POST","%s");x.setRequestHeader("Content-Type","application/x-www-form-urlencoded");' .
            'x.onload=function(){var n=document.getElementById("raplsaich-security-notice");if(n)n.remove();};' .
            'x.send("action=raplsaich_dismiss_security_notice&_wpnonce=%s");});',
            esc_url(admin_url('admin-ajax.php')),
            esc_js($dismiss_nonce)
        );
        wp_add_inline_script('raplsaich-admin', $dismiss_js);
    }

    /**
     * Encrypt a secret value (general purpose, idempotent — skips if already encrypted)
     */
    private function encrypt_secret(string $value): string {
        if (empty($value) || !function_exists('openssl_encrypt')) {
            return $value;
        }

        // Already encrypted (GCM or legacy CBC) — prevent double encryption
        if (strpos($value, 'encg:') === 0 || strpos($value, 'enc:') === 0) {
            return $value;
        }

        // Use AES-256-GCM (authenticated encryption with tamper detection)
        $encryption_key = self::get_encryption_key();
        $aad = self::get_encryption_aad();
        $iv = openssl_random_pseudo_bytes(12); // 12 bytes recommended for GCM
        $tag = '';
        $encrypted = openssl_encrypt($value, 'aes-256-gcm', $encryption_key, OPENSSL_RAW_DATA, $iv, $tag, $aad);

        if ($encrypted === false) {
            return $value;
        }

        raplsaich_record_encryption_state();

        // Format: encg: + base64(iv[12] + tag[16] + ciphertext)
        return 'encg:' . base64_encode($iv . $tag . $encrypted);
    }

    /**
     * Decrypt a secret value encrypted by encrypt_secret()
     */
    public static function decrypt_secret_static(string $value): string {
        if (empty($value)) {
            return $value;
        }

        // Must have enc: or encg: prefix to be treated as encrypted
        $is_gcm = strpos($value, 'encg:') === 0;
        $is_cbc = strpos($value, 'enc:') === 0;

        if (!$is_gcm && !$is_cbc) {
            return $value;
        }

        if (!function_exists('openssl_decrypt')) {
            return '';
        }

        $keys = raplsaich_encryption_keys();
        $aad  = self::get_encryption_aad();

        // AES-256-GCM (new format with tamper detection)
        if ($is_gcm) {
            $data = base64_decode(substr($value, 5), true);
            if ($data === false || strlen($data) <= 28) { // 12 (IV) + 16 (tag) = 28 minimum
                if (defined('WP_DEBUG') && WP_DEBUG) { error_log('RAPLSAICH: Secret decryption failed (invalid GCM data).'); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                return '';
            }

            $iv  = substr($data, 0, 12);
            $tag = substr($data, 12, 16);
            $encrypted_data = substr($data, 28);

            // Each candidate key, with AAD first (the site host may have changed).
            $decrypted = false;
            foreach ($keys as $key) {
                $decrypted = openssl_decrypt($encrypted_data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $aad);
                if ($decrypted === false) {
                    $decrypted = openssl_decrypt($encrypted_data, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
                }
                if ($decrypted !== false) {
                    break;
                }
            }

            if ($decrypted === false) {
                if (defined('WP_DEBUG') && WP_DEBUG) { error_log('RAPLSAICH: Secret decryption failed (GCM auth failed).'); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                return '';
            }

            return $decrypted;
        }

        // AES-256-CBC (legacy format, no tamper detection)
        $data = base64_decode(substr($value, 4), true);

        if ($data === false) {
            if (defined('WP_DEBUG') && WP_DEBUG) { error_log('RAPLSAICH: Secret decryption failed (invalid base64).'); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        $iv_length = openssl_cipher_iv_length('aes-256-cbc');
        if (strlen($data) <= $iv_length) {
            return '';
        }

        $iv = substr($data, 0, $iv_length);
        $encrypted_data = substr($data, $iv_length);

        $decrypted = false;
        foreach ($keys as $key) {
            $decrypted = openssl_decrypt($encrypted_data, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
            if ($decrypted !== false) {
                break;
            }
        }

        if ($decrypted === false) {
            if (defined('WP_DEBUG') && WP_DEBUG) { error_log('RAPLSAICH: Secret decryption failed (salt may have changed).'); } // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
            return '';
        }

        return $decrypted;
    }

    /**
     * Decrypt a secret value encrypted by encrypt_secret() (instance method)
     */
    private function decrypt_secret(string $value): string {
        return self::decrypt_secret_static($value);
    }

    /**
     * Get conversation messages AJAX
     */
    public function ajax_get_conversation_messages(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $conversation_id = absint(wp_unslash($_POST['conversation_id'] ?? 0));

        if (!$conversation_id) {
            wp_send_json_error(__('Conversation ID not specified.', 'rapls-ai-chatbot'));
        }

        $messages = RAPLSAICH_Message::get_by_conversation($conversation_id);
        $conversation = RAPLSAICH_Conversation::get_by_id($conversation_id);

        // AI-smell scoring (B-layer) is computed once here, only when enabled.
        $humanizer = (class_exists('RAPLSAICH_Humanizer') && RAPLSAICH_Humanizer::is_enabled())
            ? new RAPLSAICH_Humanizer()
            : null;

        raplsaich_db_datetimes_to_timestamps(array_column((array) $messages, 'created_at'));
        $formatted = array_map(function($msg) use ($humanizer) {
            $data = [
                'id'         => (int) $msg['id'],
                'role'       => $msg['role'],
                'content'    => $msg['content'],
                'created_at' => raplsaich_format_db_datetime($msg['created_at'], 'Y/m/d H:i:s'),
            ];
            // Provider error recorded on the triggering user message —
            // rendered as a badge in the conversation view. Labels/format
            // are resolved here so the JS stays i18n-free.
            if ($msg['role'] === 'user' && !empty($msg['metadata'])) {
                $meta = json_decode((string) $msg['metadata'], true);
                if (is_array($meta) && !empty($meta['ai_error']) && is_array($meta['ai_error'])) {
                    $err = $meta['ai_error'];
                    $labels = self::provider_error_type_labels();
                    $data['ai_error'] = [
                        'label'    => $labels[$err['type'] ?? ''] ?? (string) ($err['type'] ?? 'unknown'),
                        'time'     => !empty($err['time'])
                            ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $err['time'])
                            : '',
                        'provider' => (string) ($err['provider'] ?? ''),
                        'model'    => (string) ($err['model'] ?? ''),
                        'status'   => (int) ($err['status'] ?? 0),
                    ];
                }
            }
            // Add metadata for assistant messages
            if ($msg['role'] === 'assistant') {
                if (isset($msg['feedback'])) {
                    $data['feedback'] = (int) $msg['feedback'];
                }
                if (!empty($msg['ai_model'])) {
                    $data['ai_model'] = $msg['ai_model'];
                }
                if (!empty($msg['tokens_used'])) {
                    $data['tokens'] = (int) $msg['tokens_used'];
                }
                if (!empty($msg['cache_hit'])) {
                    $data['cache_hit'] = true;
                }
                // Attach AI-smell score (detection only; never alters content).
                if ($humanizer) {
                    $res = $humanizer->analyze((string) $msg['content']);
                    if (!$res->skipped) {
                        $data['humanizer'] = $res->to_array();
                    }
                }
            }
            return $data;
        }, $messages);

        wp_send_json_success([
            'messages'       => $formatted,
            'conversation_id' => $conversation_id,
            'handoff_status' => $conversation['handoff_status'] ?? null,
        ]);
    }

    /**
     * Delete conversation AJAX
     */
    public function ajax_delete_conversation(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $conversation_id = absint(wp_unslash($_POST['conversation_id'] ?? 0));

        if (!$conversation_id) {
            wp_send_json_error(__('Conversation ID not specified.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Conversation::delete($conversation_id);

        if ($result) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('conversation_deleted', 'conversation', $conversation_id);
            }
            wp_send_json_success(__('Conversation deleted.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to delete.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Archive conversation AJAX
     */
    public function ajax_archive_conversation(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $conversation_id = absint(wp_unslash($_POST['conversation_id'] ?? 0));
        if (!$conversation_id) {
            wp_send_json_error(__('Conversation ID not specified.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Conversation::update_status($conversation_id, 'archived');
        if ($result) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('conversation_archived', 'conversation', $conversation_id);
            }
            wp_send_json_success(__('Conversation archived.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to archive.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Unarchive (restore) conversation AJAX
     */
    public function ajax_unarchive_conversation(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $conversation_id = absint(wp_unslash($_POST['conversation_id'] ?? 0));
        if (!$conversation_id) {
            wp_send_json_error(__('Conversation ID not specified.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Conversation::update_status($conversation_id, 'closed');
        if ($result) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('conversation_unarchived', 'conversation', $conversation_id);
            }
            wp_send_json_success(__('Conversation restored.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to restore.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Bulk delete conversations AJAX
     */
    public function ajax_delete_conversations_bulk(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint sanitizes each element
        $ids = isset($_POST['conversation_ids']) ? array_map('absint', wp_unslash((array) $_POST['conversation_ids'])) : [];

        if (empty($ids)) {
            wp_send_json_error(__('No conversations selected for deletion.', 'rapls-ai-chatbot'));
        }

        $deleted = RAPLSAICH_Conversation::delete_multiple($ids);

        /* translators: %d: number of deleted conversations */
        wp_send_json_success(sprintf(__('%d conversations deleted.', 'rapls-ai-chatbot'), $deleted));
    }

    /**
     * Delete all conversations AJAX
     */
    public function ajax_delete_all_conversations(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        if (!$this->verify_destructive_token('delete_all_conversations')) {
            return;
        }

        RAPLSAICH_Conversation::delete_all();

        wp_send_json_success(__('All conversation history deleted.', 'rapls-ai-chatbot'));
    }

    /**
     * Reset handoff status AJAX
     */
    public function ajax_reset_handoff(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $conversation_id = isset($_POST['conversation_id']) ? absint(wp_unslash($_POST['conversation_id'])) : 0;
        if (!$conversation_id) {
            wp_send_json_error(__('Invalid conversation ID.', 'rapls-ai-chatbot'));
        }

        $pro = RAPLSAICH_Extensions::get_instance();
        $pro->cancel_handoff($conversation_id);

        wp_send_json_success(__('Handoff status reset.', 'rapls-ai-chatbot'));
    }

    /**
     * Add knowledge AJAX
     */
    public function ajax_add_knowledge(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $content = wp_kses_post(wp_unslash($_POST['content'] ?? ''));
        $category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
        $priority = min(100, max(0, absint(wp_unslash($_POST['priority'] ?? 0))));
        $type = sanitize_text_field(wp_unslash($_POST['type'] ?? 'qa'));
        if (!in_array($type, ['qa', 'template'], true)) {
            $type = 'qa';
        }

        if (empty($title) || empty($content)) {
            wp_send_json_error(__('Title and content are required.', 'rapls-ai-chatbot'));
        }

        // Check FAQ limit (always passes in Free — no artificial limits)
        $ext = RAPLSAICH_Extensions::get_instance();
        if (!$ext->can_add_faq()) {
            wp_send_json_error(__('Unable to add knowledge entry.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Knowledge::create([
            'title'    => $title,
            'content'  => $content,
            'category' => $category,
            'priority' => $priority,
            'type'     => $type,
        ]);

        if ($result) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('knowledge_created', 'knowledge', (int) $result['id'], ['title' => $title]);
            }
            wp_send_json_success([
                'message' => __('Knowledge added.', 'rapls-ai-chatbot'),
                'id'      => $result['id'],
            ]);
        } else {
            wp_send_json_error(__('Failed to add.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Import knowledge from file AJAX
     */
    public function ajax_import_knowledge(): void {
        try {
            check_ajax_referer('raplsaich_admin_nonce', 'nonce');

            if (!current_user_can(self::get_manage_cap())) {
                wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
            }

            if (empty($_FILES['file'])) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- file upload handled by wp_handle_upload
                wp_send_json_error(__('No file uploaded.', 'rapls-ai-chatbot'));
            }

            $file = $_FILES['file'];
            $category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));

            // Check file upload error
            if (isset($file['error']) && $file['error'] !== UPLOAD_ERR_OK) {
                $upload_errors = [
                    UPLOAD_ERR_INI_SIZE   => __('File size too large (php.ini limit)', 'rapls-ai-chatbot'),
                    UPLOAD_ERR_FORM_SIZE  => __('File size too large (form limit)', 'rapls-ai-chatbot'),
                    UPLOAD_ERR_PARTIAL    => __('File was only partially uploaded', 'rapls-ai-chatbot'),
                    UPLOAD_ERR_NO_FILE    => __('No file was uploaded', 'rapls-ai-chatbot'),
                    UPLOAD_ERR_NO_TMP_DIR => __('Missing temporary folder', 'rapls-ai-chatbot'),
                    UPLOAD_ERR_CANT_WRITE => __('Failed to write to disk', 'rapls-ai-chatbot'),
                ];
                $error_msg = $upload_errors[$file['error']] ?? __('Upload failed due to a server error.', 'rapls-ai-chatbot');
                wp_send_json_error($error_msg);
            }

            // Check file size (5MB)
            if ($file['size'] > 5 * 1024 * 1024) {
                wp_send_json_error(__('File size must be 5MB or less.', 'rapls-ai-chatbot'));
            }

            // Check FAQ limit (always passes in Free — no artificial limits)
            $ext = RAPLSAICH_Extensions::get_instance();
            if (!$ext->can_add_faq()) {
                wp_send_json_error(__('Unable to import knowledge file.', 'rapls-ai-chatbot'));
            }

            $result = RAPLSAICH_Knowledge::import_from_file($file, $category);

            if (is_wp_error($result)) {
                // Show the message only for codes whose message is a fixed
                // string written in RAPLSAICH_Knowledge::import_from_file(), so
                // the reason (a scanned PDF, a missing extension) reaches the
                // screen. Any other code gets the general message.
                $safe_messages = [
                    'empty_file'  => __('The uploaded file is empty.', 'rapls-ai-chatbot'),
                    'parse_error' => __('Could not parse the file. Please check the format.', 'rapls-ai-chatbot'),
                ];
                $fixed_codes = [
                    'upload_error',
                    'file_error',
                    'file_too_large',
                    'invalid_file_type',
                    'read_error',
                    'pdf_no_text',
                    'docx_not_supported',
                    'docx_parse_error',
                    'empty_content',
                    'encoding_error',
                ];
                $code = $result->get_error_code();
                if (in_array($code, $fixed_codes, true)) {
                    $msg = $result->get_error_message();
                } else {
                    $msg = $safe_messages[$code] ?? __('Import failed. Please check the file format and try again.', 'rapls-ai-chatbot');
                }
                if (defined('WP_DEBUG') && WP_DEBUG) {
                    // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
                    error_log('RAPLSAICH import error [' . $code . ']: ' . $result->get_error_message());
                }
                self::log_diagnostic_event('import_' . $code);
                wp_send_json_error($msg);
            }

            if (empty($result) || !is_array($result)) {
                wp_send_json_error(__('Failed to save data.', 'rapls-ai-chatbot'));
            }

            $parts = (int) ($result['parts'] ?? 1);
            $message = $parts > 1
                /* translators: %d: number of parts a large document was split into */
                ? sprintf(__('File imported and split into %d parts so each embeds on its own.', 'rapls-ai-chatbot'), $parts)
                : __('File imported.', 'rapls-ai-chatbot');
            wp_send_json_success([
                'message' => $message,
                'id'      => $result['id'] ?? 0,
                'title'   => $result['title'] ?? '',
                'parts'   => $parts,
            ]);
        } catch (Exception $e) {
            self::log_diagnostic_event('import_exception');
            wp_send_json_error(__('An error occurred.', 'rapls-ai-chatbot'));
        } catch (Error $e) {
            self::log_diagnostic_event('import_fatal');
            wp_send_json_error(__('An error occurred.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Get knowledge AJAX
     */
    public function ajax_get_knowledge(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $id = absint(wp_unslash($_POST['id'] ?? 0));

        if (!$id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        $knowledge = RAPLSAICH_Knowledge::get_by_id($id);

        if (!$knowledge) {
            wp_send_json_error(__('Knowledge not found.', 'rapls-ai-chatbot'));
        }

        wp_send_json_success($knowledge);
    }

    /**
     * Update knowledge AJAX
     */
    public function ajax_update_knowledge(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $id = absint(wp_unslash($_POST['id'] ?? 0));
        $title = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $content = wp_kses_post(wp_unslash($_POST['content'] ?? ''));
        $type = sanitize_text_field(wp_unslash($_POST['type'] ?? ''));
        $category = sanitize_text_field(wp_unslash($_POST['category'] ?? ''));
        $priority = min(100, max(0, absint(wp_unslash($_POST['priority'] ?? 0))));

        if (!$id || empty($title) || empty($content)) {
            wp_send_json_error(__('Required fields are missing.', 'rapls-ai-chatbot'));
        }

        $update_data = [
            'title'    => $title,
            'content'  => $content,
            'category' => $category,
            'priority' => $priority,
        ];

        if (!empty($type) && in_array($type, ['qa', 'template'], true)) {
            $update_data['type'] = $type;
        }

        $result = RAPLSAICH_Knowledge::update($id, $update_data);

        if ($result !== false) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('knowledge_updated', 'knowledge', $id, ['title' => $title]);
            }
            wp_send_json_success(__('Knowledge updated.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to update.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Delete knowledge AJAX
     */
    public function ajax_delete_knowledge(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $id = absint(wp_unslash($_POST['id'] ?? 0));

        if (!$id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Knowledge::delete($id);

        if ($result) {
            if (class_exists('RAPLSAICH_Audit_Logger')) {
                RAPLSAICH_Audit_Logger::log('knowledge_deleted', 'knowledge', $id);
            }
            wp_send_json_success(__('Knowledge deleted.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to delete.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Toggle knowledge active status AJAX
     */
    public function ajax_toggle_knowledge(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $id = absint(wp_unslash($_POST['id'] ?? 0));
        $is_active = isset($_POST['is_active']) ? absint(wp_unslash($_POST['is_active'])) : 1;

        if (!$id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        $result = RAPLSAICH_Knowledge::update($id, ['is_active' => $is_active]);

        if ($result !== false) {
            $status = $is_active ? __('enabled', 'rapls-ai-chatbot') : __('disabled', 'rapls-ai-chatbot');
            /* translators: %s: status (enabled/disabled) */
            wp_send_json_success(sprintf(__('Knowledge %s.', 'rapls-ai-chatbot'), $status));
        } else {
            wp_send_json_error(__('Failed to update.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Update knowledge priority AJAX
     */
    public function ajax_update_priority(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $id = absint(wp_unslash($_POST['id'] ?? 0));
        $priority = absint(wp_unslash($_POST['priority'] ?? 0));

        if (!$id) {
            wp_send_json_error(__('ID not specified.', 'rapls-ai-chatbot'));
        }

        // Clamp priority to 0-100
        $priority = min(100, max(0, $priority));

        $result = RAPLSAICH_Knowledge::update($id, ['priority' => $priority]);

        if ($result !== false) {
            wp_send_json_success(__('Priority updated.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to update.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * Export settings AJAX
     */
    public function ajax_export_settings(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $include_knowledge = !empty($_POST['include_knowledge']);

        $export_data = [
            'version' => RAPLSAICH_VERSION,
            'exported_at' => current_time('mysql'),
            'settings' => get_option('raplsaich_settings', []),
        ];

        // Exclude API keys and secrets for security
        $sensitive_keys = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'recaptcha_secret_key', 'mcp_api_key_hash'];
        foreach ($sensitive_keys as $key) {
            if (isset($export_data['settings'][$key])) {
                $export_data['settings'][$key] = '';
            }
        }
        // Also strip secrets from nested extensions
        $pro_sensitive = ['webhook_secret', 'line_channel_secret', 'line_channel_access_token', 'slack_webhook_url', 'google_sheets_url'];
        if (isset($export_data['settings']['extensions']) && is_array($export_data['settings']['extensions'])) {
            foreach ($pro_sensitive as $key) {
                if (isset($export_data['settings']['extensions'][$key])) {
                    $export_data['settings']['extensions'][$key] = '';
                }
            }
        }

        // Include knowledge data if requested
        if ($include_knowledge) {
            $knowledge_list = RAPLSAICH_Knowledge::get_list(['per_page' => 9999]);
            $export_data['knowledge'] = $knowledge_list;
        }

        wp_send_json_success($export_data);
    }

    /**
     * Import settings AJAX
     */
    public function ajax_import_settings(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and validated below
        $import_json = wp_unslash($_POST['import_data'] ?? '');
        if (empty($import_json)) {
            wp_send_json_error(__('No import data provided.', 'rapls-ai-chatbot'));
        }

        // Size limit: 200KB max
        if (strlen($import_json) > 200 * 1024) {
            wp_send_json_error(__('Import data is too large. Maximum 200KB.', 'rapls-ai-chatbot'));
        }

        $import_data = json_decode($import_json, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            self::log_diagnostic_event('settings_import_invalid_json');
            wp_send_json_error(__('Invalid JSON data.', 'rapls-ai-chatbot'));
        }

        // Import settings (allowlist-filtered)
        if (isset($import_data['settings']) && is_array($import_data['settings'])) {
            $current_settings = get_option('raplsaich_settings', []);
            $allowed_keys = array_keys(self::get_all_defaults());

            // Filter to only allowed keys
            $filtered_settings = array_intersect_key($import_data['settings'], array_flip($allowed_keys));

            // Keep current API keys (never overwrite with empty)
            $sensitive_keys = ['openai_api_key', 'claude_api_key', 'gemini_api_key', 'openrouter_api_key', 'recaptcha_secret_key', 'mcp_api_key_hash'];
            foreach ($sensitive_keys as $key) {
                if (!empty($current_settings[$key]) && empty($filtered_settings[$key])) {
                    $filtered_settings[$key] = $current_settings[$key];
                }
            }
            // Keep current Pro secrets (never overwrite with empty)
            $pro_sensitive = ['webhook_secret', 'line_channel_secret', 'line_channel_access_token', 'slack_webhook_url', 'google_sheets_url'];
            $current_pro = $current_settings['extensions'] ?? [];
            if (isset($filtered_settings['extensions']) && is_array($filtered_settings['extensions'])) {
                foreach ($pro_sensitive as $key) {
                    if (!empty($current_pro[$key]) && empty($filtered_settings['extensions'][$key])) {
                        $filtered_settings['extensions'][$key] = $current_pro[$key];
                    }
                }
            }

            // Merge with current settings (preserve keys not in import)
            $merged_settings = array_merge($current_settings, $filtered_settings);

            // Pass through sanitize_settings() to ensure imported values are valid
            // (clamps out-of-range numbers, sanitizes strings, etc.)
            $merged_settings = $this->sanitize_settings_values($merged_settings, $current_settings);

            update_option('raplsaich_settings', $merged_settings);
        }

        // Import knowledge data
        $knowledge_count = 0;
        if (isset($import_data['knowledge']) && is_array($import_data['knowledge'])) {
            foreach ($import_data['knowledge'] as $item) {
                $result = RAPLSAICH_Knowledge::create([
                    'title'     => sanitize_text_field($item['title'] ?? ''),
                    'content'   => wp_kses_post($item['content'] ?? ''),
                    'category'  => sanitize_text_field($item['category'] ?? ''),
                    'is_active' => absint($item['is_active'] ?? 1),
                ]);
                if ($result && !is_wp_error($result)) {
                    $knowledge_count++;
                }
            }
        }

        $message = __('Settings imported.', 'rapls-ai-chatbot');
        if ($knowledge_count > 0) {
            /* translators: %d: number of knowledge items */
            $message .= ' ' . sprintf(__('Knowledge: %d items', 'rapls-ai-chatbot'), $knowledge_count);
        }

        wp_send_json_success($message);
    }


    /**
     * Get all default settings
     */
    public static function get_all_defaults(): array {
        return [
            // AI Provider
            'ai_provider'           => 'openai',
            'openai_api_key'        => '',
            'openai_model'          => 'gpt-4o-mini',
            'claude_api_key'        => '',
            'claude_model'          => 'claude-haiku-4-5-20251001',
            'gemini_api_key'        => '',
            'gemini_model'          => 'gemini-3.5-flash-lite',
            'openrouter_api_key'    => '',
            'openrouter_model'      => 'openrouter/auto',
            'wpai_model'            => '',

            // Chatbot Settings
            'bot_name'              => 'Assistant',
            'bot_avatar'            => '🤖',
            'welcome_message'       => 'Hello! How can I help you today?',
            'welcome_messages'      => [],
            'system_prompt'         => "You are a knowledgeable assistant for this website. Follow these rules:\n\n1. ACCURACY: When reference information is provided, treat it as the primary and most reliable source. Base your answers on this information first.\n2. HONESTY: If the provided information does not cover the user's question, clearly state that you don't have specific information about it, then offer general guidance if appropriate.\n3. NO FABRICATION: Never invent facts, URLs, prices, dates, or specific details that are not in the provided reference information.\n4. CONCISENESS: Provide clear, focused answers. Avoid unnecessary repetition or filler.\n5. LANGUAGE: Always respond in the same language the user writes in.\n6. TONE: Be professional, friendly, and helpful.",
            'quota_error_message'   => 'The AI assistant has reached its usage limit for now. Please try again later, or contact us and we\'ll be happy to help.',
            'max_tokens'            => 1000,
            'temperature'           => 0.7,
            'message_history_count' => 10,

            // Context Prompts
            'knowledge_exact_prompt' => "=== STRICT INSTRUCTIONS ===\nAn EXACT MATCH has been found for the user's question.\nYou MUST:\n1. Use ONLY the Answer provided below\n2. DO NOT add any information not in this Answer\n3. DO NOT combine with other sources\n4. Respond naturally using this Answer's content\n\n=== ANSWER TO USE ===\n{context}\n=== END ===",
            'knowledge_qa_prompt'   => "=== CRITICAL INSTRUCTIONS ===\nBelow is a FAQ database. When the user asks a question:\n1. FIRST, look for [BEST MATCH] - this is the most relevant Q&A for the user's question\n2. If [BEST MATCH] exists, use that Answer to respond\n3. If no [BEST MATCH], find the Question that matches or is similar to the user's question\n4. Return the corresponding Answer from the FAQ\n5. DO NOT make up answers - ONLY use the information provided below\n\nIMPORTANT: The Answer after [BEST MATCH] is your primary response source.\n\n=== FAQ DATABASE ===\n{context}\n=== END FAQ DATABASE ===",
            'site_context_prompt'   => "[IMPORTANT: Reference Information]\nYou MUST use the following information as the primary source when answering. If the answer can be found in this information, use it directly.\nIf the reference information does NOT contain the answer, clearly state that you don't have specific information about it. Do NOT guess or fabricate details.\n\n{context}",

            // Feature Prompts
            'regenerate_prompt'     => '[REGENERATION REQUEST #{variation_number}]: The user wants a DIFFERENT answer. FORBIDDEN: Do not start with "{forbidden_start}". {style}. Create a completely new response with different wording. IMPORTANT: Do NOT use headings, labels, or section markers like【】or brackets. Write in natural flowing paragraphs. Complete all sentences fully.',
            'feedback_good_header'  => "[LEARNING FROM USER FEEDBACK - GOOD EXAMPLES]\nThe following responses received positive feedback. Use these as examples of good responses:",
            'feedback_bad_header'   => "[LEARNING FROM USER FEEDBACK - AVOID THESE PATTERNS]\nThe following responses received negative feedback. AVOID responding in similar ways:",
            'summary_prompt'        => 'Please summarize the following conversation in 2-3 sentences, highlighting the main topics discussed and any conclusions reached:',

            // Display Settings
            'badge_position'        => 'bottom-right',
            'badge_margin_right'    => 20,
            'badge_margin_bottom'   => 20,
            'badge_margin_right_mobile'  => 20,
            'badge_margin_bottom_mobile' => 20,
            'badge_size'            => 60,
            'badge_size_mobile'     => 60,
            'badge_label'           => '',
            'primary_color'         => '#007bff',
            'show_on_mobile'        => true,
            'ios_keyboard_fix'      => false,
            'mobile_input_position' => 'bottom', // bottom | bottom_avoid | top
            'widget_theme'          => 'default',
            'dark_mode'             => false,
            'markdown_enabled'      => true,
            'show_feedback_buttons' => false,
            'sources_display_mode'  => 'matched',
            'remove_unknown_links'  => false, // unlink own-site URLs in AI answers that don't exist
            'remove_citation_links' => false, // drop source titles stuck to the end of sentences
            'knowledge_slot_mode'   => 'matched_first', // matched_first | add | legacy
            // Where chat reply links open: '_blank' (new window/tab) or '_self' (same window).
            'link_target'           => '_blank',

            // Preset Question Buttons (chips shown under the welcome message)
            'preset_questions_enabled'    => false,
            'preset_questions_persistent' => false, // when true, also show after every bot reply
            'preset_questions_typing_placeholder' => false, // type the preset questions into the empty input as a placeholder
            'preset_questions'            => [],

            // Glossary (proper nouns / brand terms protected from mistranslation)
            'glossary_enabled' => false,
            'glossary'         => [],

            // Humanizer (AI-smell detection + scoring; detection only, no rewrite)
            'humanizer_enabled'   => false,
            'humanizer_threshold' => 40,

            // Grounding (strict mode: refuse when no relevant site content found)
            'grounding_strict_enabled'  => false,
            'grounding_min_score'       => 0.2,
            'grounding_fallback_message' => '',

            // Usage control (⑤) — Free safety valve; Pro adds roles/credits/dashboard
            'usage_enabled'             => false,
            'usage_guest_daily_limit'   => 0,   // 0 = unlimited
            'usage_user_daily_limit'    => 0,   // 0 = unlimited
            'usage_guest_ip_identify'   => true,
            'usage_retention_days'      => 30,
            'usage_block_message'       => '',
            'usage_block_message_allow_html' => false,
            'usage_show_remaining'      => false,

            // Page Visibility
            'badge_show_on_home'    => true,
            'badge_show_on_posts'   => true,
            'badge_show_on_pages'   => true,
            'badge_show_on_archives' => true,
            'badge_show_on_other'   => true,
            'badge_include_ids'     => '',
            'badge_exclude_ids'     => '',
            'excluded_pages'        => [],

            // History Settings
            'save_history'          => true,
            'retention_days'        => 90,

            // Chatbot Language
            'response_language'     => '',

            // Privacy / Consent
            'consent_strict_mode'   => false,
            'delete_data_on_uninstall' => false,

            // reCAPTCHA
            'recaptcha_enabled'     => false,
            'recaptcha_site_key'    => '',
            'recaptcha_secret_key'  => '',
            'recaptcha_threshold'   => 0.5,
            'recaptcha_use_existing' => false,
            'recaptcha_lazy'        => false,
            'recaptcha_fail_mode'   => 'open',

            // IP Trust
            'trust_cloudflare_ip'   => false,
            'trust_proxy_ip'        => false,

            // Rate Limiting
            'rate_limit'            => 20,
            'rate_limit_window'     => 3600,

            // Crawler Settings
            'crawler_enabled'       => true,
            'crawler_post_types'    => ['all'],
            'crawler_interval'      => 'daily',
            'crawler_chunk_size'    => 1000,
            'crawler_max_results'   => 3,
            'crawler_exclude_ids'   => [],

            // MCP
            'mcp_enabled'           => false,
            'mcp_api_key_hash'      => '',

            // Web Search & Embedding
            'web_search_enabled'    => false,
            'embedding_enabled'     => false,
            'embedding_provider'    => 'auto',

            // Page context / reliability / cost (1.12.0)
            'page_context_enabled'      => true,
            'model_fallback_enabled'    => false,
            'cost_guard_enabled'        => false,
            'cost_guard_monthly_budget' => 10,
            'weekly_summary_enabled'    => false,

            // Privacy / analytics (1.13.0)
            'visitor_delete_enabled'    => false,
            'ga4_events_enabled'        => false,

            // Extension settings managed by Pro plugin via filters.
            'extensions'            => [],
        ];
    }

    /**
     * Reset settings AJAX
     */
    public function ajax_reset_settings(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        if (!$this->verify_destructive_token('reset_settings')) {
            return;
        }

        // Use canonical defaults to ensure all keys are included
        $default_settings = self::get_all_defaults();

        update_option('raplsaich_settings', $default_settings);

        wp_send_json_success(__('Settings have been reset.', 'rapls-ai-chatbot'));
    }

    /**
     * Reset usage statistics AJAX
     */
    public function ajax_reset_usage(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        if (!$this->verify_destructive_token('reset_usage')) {
            return;
        }

        $result = RAPLSAICH_Cost_Calculator::reset_usage_stats();

        if ($result) {
            wp_send_json_success(__('Usage statistics have been reset.', 'rapls-ai-chatbot'));
        } else {
            wp_send_json_error(__('Failed to reset.', 'rapls-ai-chatbot'));
        }
    }

    /**
     * AJAX: Generate embeddings for unembedded chunks (batch processing)
     */
    public function ajax_generate_embeddings(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $generator = new RAPLSAICH_Embedding_Generator();
        if (!$generator->is_configured()) {
            wp_send_json_error(__('Embedding provider is not configured. Please check your API key settings.', 'rapls-ai-chatbot'));
        }

        $source = sanitize_text_field(wp_unslash($_POST['source'] ?? 'index'));
        $source = $source === 'knowledge' ? 'knowledge' : 'index';

        $result = RAPLSAICH_Embedding_Generator::process_pending_batch($source);

        // Rows still missing after this pass (the button loop may stop on a
        // rate limit or a row that keeps failing): let the background job
        // continue from here, so it reaches 100% without more clicks.
        if ($result['remaining'] > 0 && ($result['processed'] === 0 || $result['rate_limited'])) {
            RAPLSAICH_Embedding_Generator::schedule_pending(
                $result['rate_limited'] ? RAPLSAICH_Embedding_Generator::PENDING_RATE_LIMIT_DELAY : RAPLSAICH_Embedding_Generator::PENDING_INTERVAL
            );
        }

        if ($result['processed'] === 0 && $result['remaining'] === 0) {
            $message = __('All embeddings are up to date.', 'rapls-ai-chatbot');
        } else {
            /* translators: 1: number processed, 2: number remaining */
            $message = sprintf(__('Processed %1$d embeddings. %2$d remaining.', 'rapls-ai-chatbot'), $result['processed'], $result['remaining']);
        }

        wp_send_json_success([
            'processed'    => $result['processed'],
            'remaining'    => $result['remaining'],
            'failed'       => $result['failed'],
            'rate_limited' => $result['rate_limited'],
            'message'      => $message,
        ]);
    }

    /**
     * AJAX: Clear all embeddings
     */
    public function ajax_clear_embeddings(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        RAPLSAICH_Content_Index::clear_all_embeddings();
        RAPLSAICH_Knowledge::clear_all_embeddings();

        wp_send_json_success(['message' => __('All embeddings have been cleared.', 'rapls-ai-chatbot')]);
    }

    /**
     * AJAX: Get embedding status
     */
    public function ajax_embedding_status(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        $index_stats = RAPLSAICH_Content_Index::get_embedding_stats();
        $knowledge_stats = RAPLSAICH_Knowledge::get_embedding_stats();

        $generator = new RAPLSAICH_Embedding_Generator();

        wp_send_json_success([
            'configured'       => $generator->is_configured(),
            'provider'         => $generator->get_provider(),
            'model'            => $generator->get_model(),
            'index_total'      => $index_stats['total_chunks'],
            'index_embedded'   => $index_stats['embedded_chunks'],
            'knowledge_total'  => $knowledge_stats['total'],
            'knowledge_embedded' => $knowledge_stats['embedded'],
            'knowledge_failed' => count(RAPLSAICH_Knowledge::get_embed_errors()),
        ]);
    }

    /**
     * Dismiss security notice for 30 days
     */
    public function ajax_dismiss_security_notice(): void {
        check_ajax_referer('raplsaich_dismiss_security_notice', '_wpnonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        set_transient('raplsaich_security_notice_dismissed', true, 30 * DAY_IN_SECONDS);
        wp_send_json_success();
    }

    /**
     * AJAX: Generate a new MCP API key.
     * Stores hashed key, returns raw key (shown once only).
     */
    public function ajax_generate_mcp_key(): void {
        check_ajax_referer('raplsaich_generate_mcp_key', '_wpnonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        // Generate a 40-character alphanumeric key
        $raw_key = wp_generate_password(40, false);

        // Store hashed version
        // Bypass sanitize_settings callback to prevent it from overwriting
        // the hash with the stale $existing value (update_option triggers
        // sanitize_option_{option} which calls sanitize_settings).
        $settings = get_option('raplsaich_settings', []);
        $settings['mcp_api_key_hash'] = wp_hash_password($raw_key);
        global $wp_filter;
        $saved = isset($wp_filter['sanitize_option_raplsaich_settings']) ? $wp_filter['sanitize_option_raplsaich_settings'] : null;
        remove_all_filters('sanitize_option_raplsaich_settings');
        try {
            update_option('raplsaich_settings', $settings);
        } finally {
            if ($saved !== null) {
                $wp_filter['sanitize_option_raplsaich_settings'] = $saved;
            }
        }

        wp_send_json_success([
            'api_key'  => $raw_key,
            'endpoint' => rest_url('rapls-ai-chatbot/v1/mcp'),
        ]);
    }

    /**
     * Verify or issue a confirmation token for destructive operations.
     *
     * First call (no token): issues a short-lived token and returns false.
     * Second call (with token): validates and consumes the token, returns true.
     *
     * @param string $action Unique action key (e.g. 'delete_all_conversations').
     * @return bool True if confirmed, false if token was issued (caller should return).
     */
    private function verify_destructive_token(string $action): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce verified in the calling AJAX handler before this method is invoked
        $token = sanitize_text_field(wp_unslash($_POST['confirm_token'] ?? ''));
        $transient_key = 'raplsaich_confirm_' . $action . '_' . get_current_user_id();

        if (!empty($token)) {
            $stored = get_transient($transient_key);
            if ($stored && hash_equals($stored, $token)) {
                delete_transient($transient_key);
                return true;
            }
            wp_send_json_error(__('Confirmation expired or invalid. Please try again.', 'rapls-ai-chatbot'));
            return false; // unreachable, but for clarity
        }

        // Issue new token (10 min TTL)
        $new_token = wp_generate_password(32, false);
        set_transient($transient_key, $new_token, 10 * MINUTE_IN_SECONDS);
        wp_send_json_success([
            'confirm_required' => true,
            'confirm_token'    => $new_token,
            'message'          => __('Are you sure? This action cannot be undone. Click again to confirm.', 'rapls-ai-chatbot'),
        ]);
        return false; // unreachable
    }

    /**
     * Render Pro upsell page (for Leads and Analytics)
     */
    /**
     * Render the unified Pro Features overview page.
     * Single page with all Pro feature categories.
     */
    public function render_pro_features_page(): void {
        ?>
        <div class="wrap raplsaich-admin">
            <h1><?php esc_html_e('Pro Features', 'rapls-ai-chatbot'); ?></h1>

            <div class="raplsaich-pro-upgrade-banner">
                <div class="raplsaich-pro-upgrade-content">
                    <span class="dashicons dashicons-star-filled"></span>
                    <div>
                        <strong><?php esc_html_e('Upgrade to Pro', 'rapls-ai-chatbot'); ?></strong>
                        <p><?php esc_html_e('Extend your AI chatbot with analytics, lead capture, automation, and more.', 'rapls-ai-chatbot'); ?></p>
                    </div>
                    <a href="<?php echo esc_url(raplsaich_utm_url(raplsaich_pro_url(), 'settings', 'pro-page')); ?>" target="_blank" rel="noopener noreferrer" class="button button-primary">
                        <?php esc_html_e('Get Pro Version', 'rapls-ai-chatbot'); ?>
                    </a>
                </div>
            </div>

            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(320px,1fr));gap:20px;margin-top:20px;">

                <?php $this->render_feature_card(
                    __('Analytics Dashboard', 'rapls-ai-chatbot'),
                    __('Track chatbot performance with detailed analytics and reports.', 'rapls-ai-chatbot'),
                    [
                        __('Conversation and message statistics', 'rapls-ai-chatbot'),
                        __('User satisfaction scores', 'rapls-ai-chatbot'),
                        __('FAQ ranking and unresolved questions', 'rapls-ai-chatbot'),
                        __('API cost tracking per model', 'rapls-ai-chatbot'),
                        __('PDF report export', 'rapls-ai-chatbot'),
                    ],
                    'analytics.png'
                ); ?>

                <?php $this->render_feature_card(
                    __('Lead Capture', 'rapls-ai-chatbot'),
                    __('Capture and manage leads from chatbot conversations.', 'rapls-ai-chatbot'),
                    [
                        __('Customizable lead capture forms', 'rapls-ai-chatbot'),
                        __('Export leads (CSV/JSON)', 'rapls-ai-chatbot'),
                        __('Email notifications on new leads', 'rapls-ai-chatbot'),
                        __('Webhook integration (Slack, Zapier, CRM)', 'rapls-ai-chatbot'),
                    ],
                    'leads.png'
                ); ?>

                <?php $this->render_feature_card(
                    __('Site Learning', 'rapls-ai-chatbot'),
                    // The free version learns the site automatically (Settings >
                    // AI Settings); Pro adds the screen that controls it.
                    __('Control what the bot learns from your site.', 'rapls-ai-chatbot'),
                    [
                        __('Choose content types and the learning schedule', 'rapls-ai-chatbot'),
                        __('Exclude pages and manage learned pages', 'rapls-ai-chatbot'),
                        __('Enhanced HTML content extraction', 'rapls-ai-chatbot'),
                        __('WooCommerce product data auto-crawl', 'rapls-ai-chatbot'),
                    ],
                    'site-learning.png'
                ); ?>

                <?php $this->render_feature_card(
                    __('Conversations', 'rapls-ai-chatbot'),
                    __('View, manage, and export all chatbot conversations.', 'rapls-ai-chatbot'),
                    [
                        __('Full conversation history with search', 'rapls-ai-chatbot'),
                        __('Export conversations (CSV/JSON)', 'rapls-ai-chatbot'),
                        __('Operator mode for live chat takeover', 'rapls-ai-chatbot'),
                        __('Sentiment analysis per conversation', 'rapls-ai-chatbot'),
                    ],
                    'conversations.png'
                ); ?>

                <?php $this->render_feature_card(
                    __('Audit Log', 'rapls-ai-chatbot'),
                    __('Track administrative actions for compliance and security.', 'rapls-ai-chatbot'),
                    [
                        __('Detailed admin action history', 'rapls-ai-chatbot'),
                        __('Export audit log (CSV)', 'rapls-ai-chatbot'),
                        __('Configurable retention policy', 'rapls-ai-chatbot'),
                    ],
                    'audit-log.png'
                ); ?>

                <?php $this->render_feature_card(
                    __('Pro Settings', 'rapls-ai-chatbot'),
                    __('Unlock all Pro features and customization options.', 'rapls-ai-chatbot'),
                    [
                        __('Business hours & holiday schedules', 'rapls-ai-chatbot'),
                        __('Webhook & LINE integration', 'rapls-ai-chatbot'),
                        __('Human handoff & operator mode', 'rapls-ai-chatbot'),
                        __('Voice input & text-to-speech', 'rapls-ai-chatbot'),
                        __('Response caching & performance tools', 'rapls-ai-chatbot'),
                        __('Settings backup, rollback & staging', 'rapls-ai-chatbot'),
                    ],
                    'pro-settings.png'
                ); ?>

            </div>
        </div>
        <?php
    }

    /**
     * Render a single Pro feature card.
     */
    private function render_feature_card(string $title, string $description, array $features, string $image = ''): void {
        ?>
        <div class="raplsaich-pro-features-list">
            <?php if ($image) : ?>
            <img src="<?php echo esc_url(RAPLSAICH_PLUGIN_URL . 'assets/images/pro-preview/' . $image); ?>"
                 alt="<?php echo esc_attr($title); ?>"
                 style="max-width:100%;border-radius:4px;margin-bottom:12px;border:1px solid #ddd;">
            <?php endif; ?>
            <h3><?php echo esc_html($title); ?></h3>
            <p style="color:#666;margin-top:0;"><?php echo esc_html($description); ?></p>
            <ul>
                <?php foreach ($features as $feature) : ?>
                <li><span class="dashicons dashicons-yes"></span> <?php echo esc_html($feature); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php
    }


    /**
     * Reset all user sessions AJAX
     */
    public function ajax_reset_sessions(): void {
        check_ajax_referer('raplsaich_admin_nonce', 'nonce');

        if (!current_user_can(self::get_manage_cap())) {
            wp_send_json_error(__('Permission denied.', 'rapls-ai-chatbot'));
        }

        // Increment session version - this will invalidate all client sessions
        $current_version = get_option('raplsaich_session_version', 1);
        $new_version = $current_version + 1;
        update_option('raplsaich_session_version', $new_version);

        wp_send_json_success(__('All user sessions have been reset. Users will start new sessions on their next visit.', 'rapls-ai-chatbot'));
    }

    /**
     * Generate a sortable column header link
     *
     * @param string $column     Column key for orderby param
     * @param string $label      Display label for the column
     * @param string $current_orderby Currently active orderby value
     * @param string $current_order   Currently active order (ASC/DESC)
     * @param string $default_order   Default sort direction when first clicking
     * @param string $param_prefix    Optional prefix for query params (e.g. 'model_')
     * @return string HTML link
     */
    public static function sortable_column_header($column, $label, $current_orderby, $current_order, $default_order = 'ASC', $param_prefix = '') {
        $is_current = ($current_orderby === $column);
        $new_order = $is_current ? ($current_order === 'ASC' ? 'DESC' : 'ASC') : $default_order;

        $orderby_param = $param_prefix . 'orderby';
        $order_param = $param_prefix . 'order';

        $url = remove_query_arg('paged');
        $url = add_query_arg([
            $orderby_param => $column,
            $order_param   => $new_order,
        ], $url);

        $class = $is_current ? 'raplsaich-sorted' : 'raplsaich-sortable';
        $indicator = '';
        if ($is_current) {
            $indicator = ' <span class="raplsaich-sort-indicator">' . ($current_order === 'ASC' ? '&#9650;' : '&#9660;') . '</span>';
        }

        return '<a href="' . esc_url($url) . '" class="' . esc_attr($class) . '">' . esc_html($label) . $indicator . '</a>';
    }
}
