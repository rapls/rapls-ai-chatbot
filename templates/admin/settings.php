<?php
/**
 * Settings page template
 */

if (!defined('ABSPATH')) {
    exit;
}
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables, not true globals
?>
<div class="wrap raplsaich-admin">
    <h1>
        <?php esc_html_e('AI Chatbot - Settings', 'rapls-ai-chatbot'); ?>
        <?php if (defined('RAPLSAICH_VERSION')) : ?>
        <span style="font-size:12px;font-weight:normal;color:#666;margin-left:8px;">
            v<?php echo esc_html(RAPLSAICH_VERSION); ?><?php if (defined('RAPLSAICH_BUILD') && RAPLSAICH_BUILD && strpos(RAPLSAICH_BUILD, 'Format') === false) : ?> (<?php echo esc_html(RAPLSAICH_BUILD); ?>)<?php endif; ?>
        </span>
        <?php endif; ?>
    </h1>

    <?php $is_pro_active = raplsaich_is_pro_active(); ?>
    <?php if (!$is_pro_active) : ?>
    <div class="raplsaich-pro-settings-banner">
        <span class="dashicons dashicons-star-filled"></span>
        <span><?php esc_html_e('Extend your AI chatbot with automation, analytics, and business-ready features.', 'rapls-ai-chatbot'); ?></span>
        <a href="<?php echo esc_url(raplsaich_utm_url(raplsaich_pro_url(), 'settings', 'pro-banner')); ?>" target="_blank" rel="noopener noreferrer" class="button">
            <?php esc_html_e('Learn More', 'rapls-ai-chatbot'); ?>
        </a>
    </div>
    <?php endif; ?>

    <?php if (RAPLSAICH_Admin::should_show_onboarding($settings)) : ?>
    <section class="raplsaich-onboarding" id="raplsaich-onboarding" aria-labelledby="raplsaich-onboarding-title">
        <h2 class="raplsaich-onboarding__title" id="raplsaich-onboarding-title">
            <?php esc_html_e('Start for free', 'rapls-ai-chatbot'); ?>
        </h2>
        <p class="raplsaich-onboarding__lead">
            <?php esc_html_e('No credit card needed. Choose a free provider, paste a key, and the chatbot starts answering in about a minute.', 'rapls-ai-chatbot'); ?>
        </p>
        <p class="raplsaich-onboarding__video">
            <a href="<?php echo esc_url(_x('https://www.youtube.com/watch?v=6mFve1lxvuw', 'Onboarding setup video URL — translators may point this to a localized walkthrough', 'rapls-ai-chatbot')); ?>" target="_blank" rel="noopener noreferrer">
                <?php esc_html_e('▶ Watch the setup video (about 5 minutes)', 'rapls-ai-chatbot'); ?>
            </a>
        </p>

        <!-- Scripted demo preview: shows the widget working before any API key exists.
             Self-contained (no chatbot.css / no REST calls) — client-side animation only. -->
        <div class="raplsaich-demo" id="raplsaich-demo">
            <p class="raplsaich-demo__caption"><?php esc_html_e('Preview — this is how the chatbot will behave once connected:', 'rapls-ai-chatbot'); ?></p>
            <div class="raplsaich-demo__window" aria-hidden="true">
                <div class="raplsaich-demo__header" style="background: <?php echo esc_attr($settings['primary_color'] ?? '#667eea'); ?>;">
                    <span class="raplsaich-demo__avatar">&#129302;</span>
                    <span class="raplsaich-demo__name"><?php echo esc_html($settings['bot_name'] ?? __('AI Assistant', 'rapls-ai-chatbot')); ?></span>
                </div>
                <div class="raplsaich-demo__messages" id="raplsaich-demo-messages"></div>
                <div class="raplsaich-demo__input">
                    <input type="text" disabled placeholder="<?php esc_attr_e('Demo preview — connect a key above to go live', 'rapls-ai-chatbot'); ?>">
                    <button type="button" class="button" id="raplsaich-demo-replay" title="<?php esc_attr_e('Replay demo', 'rapls-ai-chatbot'); ?>">&#8635;</button>
                </div>
            </div>
            <p class="raplsaich-demo__note"><?php esc_html_e('Scripted sample. After setup, answers come from your own pages and knowledge base.', 'rapls-ai-chatbot'); ?></p>
        </div>
        <style>
            .raplsaich-demo { max-width: 420px; margin: 0 0 24px; }
            .raplsaich-demo__caption { font-weight: 600; margin: 0 0 8px; }
            .raplsaich-demo__window { border: 1px solid #c3c4c7; border-radius: 12px; overflow: hidden; background: #fff; box-shadow: 0 4px 14px rgba(0,0,0,.08); }
            .raplsaich-demo__header { color: #fff; padding: 10px 14px; display: flex; align-items: center; gap: 8px; font-weight: 600; }
            .raplsaich-demo__messages { height: 190px; overflow-y: auto; padding: 12px; display: flex; flex-direction: column; gap: 8px; background: #f6f7f7; }
            .raplsaich-demo__msg { max-width: 80%; padding: 8px 12px; border-radius: 14px; font-size: 13px; line-height: 1.5; }
            .raplsaich-demo__msg--user { align-self: flex-end; background: <?php echo esc_attr($settings['primary_color'] ?? '#667eea'); ?>; color: #fff; border-bottom-right-radius: 4px; }
            .raplsaich-demo__msg--bot { align-self: flex-start; background: #fff; border: 1px solid #e0e0e0; border-bottom-left-radius: 4px; }
            .raplsaich-demo__typing { align-self: flex-start; padding: 10px 14px; }
            .raplsaich-demo__typing span { display: inline-block; width: 6px; height: 6px; margin: 0 2px; border-radius: 50%; background: #a7aaad; animation: raplsaichDemoBlink 1.2s infinite; }
            .raplsaich-demo__typing span:nth-child(2) { animation-delay: .2s; }
            .raplsaich-demo__typing span:nth-child(3) { animation-delay: .4s; }
            @keyframes raplsaichDemoBlink { 0%, 80%, 100% { opacity: .3; } 40% { opacity: 1; } }
            .raplsaich-demo__input { display: flex; gap: 6px; padding: 10px; border-top: 1px solid #e0e0e0; }
            .raplsaich-demo__input input { flex: 1; }
            .raplsaich-demo__note { color: #646970; font-size: 12px; margin: 6px 0 0; }
        </style>
        <script>
        (function () {
            var box = document.getElementById('raplsaich-demo-messages');
            if (!box) { return; }
            var script = [
                { role: 'user', text: <?php echo wp_json_encode(__('What are your business hours?', 'rapls-ai-chatbot')); ?> },
                { role: 'bot',  text: <?php echo wp_json_encode(__('We are open 10:00–18:00 on weekdays, closed on national holidays. You can also reach us through the contact form anytime.', 'rapls-ai-chatbot')); ?> },
                { role: 'user', text: <?php echo wp_json_encode(__('Which plan should I choose?', 'rapls-ai-chatbot')); ?> },
                { role: 'bot',  text: <?php echo wp_json_encode(__('For most small sites the Standard plan is enough. It includes everything in Light plus priority support — see the Pricing page for details.', 'rapls-ai-chatbot')); ?> }
            ];
            var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            var timers = [];
            function el(cls, text) {
                var d = document.createElement('div');
                d.className = cls;
                if (text) { d.textContent = text; }
                return d;
            }
            function play() {
                timers.forEach(clearTimeout);
                timers = [];
                box.innerHTML = '';
                var t = 400;
                script.forEach(function (m) {
                    if (m.role === 'bot') {
                        timers.push(setTimeout(function () {
                            var typing = el('raplsaich-demo__typing');
                            typing.innerHTML = '<span></span><span></span><span></span>';
                            box.appendChild(typing);
                            box.scrollTop = box.scrollHeight;
                        }, reduced ? 0 : t));
                        t += reduced ? 0 : 900;
                        timers.push(setTimeout(function () {
                            var typing = box.querySelector('.raplsaich-demo__typing');
                            if (typing) { typing.remove(); }
                            box.appendChild(el('raplsaich-demo__msg raplsaich-demo__msg--bot', m.text));
                            box.scrollTop = box.scrollHeight;
                        }, reduced ? 0 : t));
                    } else {
                        timers.push(setTimeout(function () {
                            box.appendChild(el('raplsaich-demo__msg raplsaich-demo__msg--user', m.text));
                            box.scrollTop = box.scrollHeight;
                        }, reduced ? 0 : t));
                    }
                    t += reduced ? 0 : 1100;
                });
            }
            var replay = document.getElementById('raplsaich-demo-replay');
            if (replay) { replay.addEventListener('click', play); }
            play();
        })();
        </script>

        <fieldset class="raplsaich-onboarding__providers" id="raplsaich-onboarding-providers">
            <legend class="raplsaich-onboarding__providers-legend">
                <?php esc_html_e('Choose how to start for free', 'rapls-ai-chatbot'); ?>
            </legend>

            <label class="raplsaich-onboarding__provider" for="raplsaich-onboarding-provider-openrouter">
                <input type="radio" name="raplsaich_onboarding_provider" value="openrouter"
                       id="raplsaich-onboarding-provider-openrouter" checked>
                <span class="raplsaich-onboarding__provider-body">
                    <span class="raplsaich-onboarding__provider-name"><?php esc_html_e('OpenRouter', 'rapls-ai-chatbot'); ?></span>
                    <span class="raplsaich-onboarding__provider-desc">
                        <?php esc_html_e('Free community models from many vendors. The line-up changes over time and per-minute limits are tight.', 'rapls-ai-chatbot'); ?>
                    </span>
                    <span class="raplsaich-onboarding__provider-note">
                        <?php esc_html_e('Free models are served by various upstream providers, each with its own data-handling policy.', 'rapls-ai-chatbot'); ?>
                    </span>
                </span>
            </label>

            <label class="raplsaich-onboarding__provider" for="raplsaich-onboarding-provider-gemini">
                <input type="radio" name="raplsaich_onboarding_provider" value="gemini"
                       id="raplsaich-onboarding-provider-gemini">
                <span class="raplsaich-onboarding__provider-body">
                    <span class="raplsaich-onboarding__provider-name"><?php esc_html_e('Google Gemini', 'rapls-ai-chatbot'); ?></span>
                    <span class="raplsaich-onboarding__provider-desc">
                        <?php esc_html_e("Google's stable models with solid Japanese quality. The free tier has per-minute and daily limits.", 'rapls-ai-chatbot'); ?>
                    </span>
                    <span class="raplsaich-onboarding__provider-note raplsaich-onboarding__provider-note--warn">
                        <?php esc_html_e("Gemini's free tier may use your submitted content to improve Google's models. If you do not want that, choose a paid tier or another provider.", 'rapls-ai-chatbot'); ?>
                    </span>
                </span>
            </label>
        </fieldset>

        <ol class="raplsaich-onboarding__steps">
            <li class="raplsaich-onboarding__step">
                <span class="raplsaich-onboarding__step-text" data-provider="openrouter">
                    <?php esc_html_e('Sign up at OpenRouter and create a free API key.', 'rapls-ai-chatbot'); ?>
                </span>
                <span class="raplsaich-onboarding__step-text" data-provider="gemini" hidden>
                    <?php esc_html_e('Open Google AI Studio and create a free API key.', 'rapls-ai-chatbot'); ?>
                </span>
                <div class="raplsaich-onboarding__links" data-provider="openrouter">
                    <a href="https://openrouter.ai" target="_blank" rel="noopener noreferrer" class="button">
                        <?php esc_html_e('Sign up at OpenRouter (no card)', 'rapls-ai-chatbot'); ?>
                    </a>
                    <a href="https://openrouter.ai/keys" target="_blank" rel="noopener noreferrer" class="button">
                        <?php esc_html_e('Create a key', 'rapls-ai-chatbot'); ?>
                    </a>
                </div>
                <div class="raplsaich-onboarding__links" data-provider="gemini" hidden>
                    <a href="https://aistudio.google.com/apikey" target="_blank" rel="noopener noreferrer" class="button">
                        <?php esc_html_e('Get a Gemini API key (no card)', 'rapls-ai-chatbot'); ?>
                    </a>
                </div>
            </li>
            <li class="raplsaich-onboarding__step">
                <?php esc_html_e('Paste the key into the field below.', 'rapls-ai-chatbot'); ?>
                <div class="raplsaich-onboarding__field">
                    <input type="password"
                           id="raplsaich-onboarding-key"
                           class="regular-text"
                           autocomplete="off"
                           spellcheck="false"
                           placeholder="sk-or-v1-…">
                </div>
            </li>
            <li class="raplsaich-onboarding__step">
                <?php esc_html_e('Press Test Connection to verify and save the key.', 'rapls-ai-chatbot'); ?>
                <div class="raplsaich-onboarding__field">
                    <button type="button" class="button button-primary" id="raplsaich-onboarding-test">
                        <?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>
            </li>
        </ol>

        <div class="raplsaich-onboarding__status" id="raplsaich-onboarding-status" role="status" aria-live="polite"></div>

        <div class="raplsaich-onboarding__success-cta" id="raplsaich-onboarding-cta" hidden>
            <p class="raplsaich-onboarding__reload-lead">
                <strong><?php esc_html_e('Setup complete. Reload this page to apply the saved settings.', 'rapls-ai-chatbot'); ?></strong>
            </p>
            <p class="raplsaich-onboarding__reload-action">
                <a href="<?php echo esc_url(admin_url('admin.php?page=raplsaich-settings')); ?>" class="button button-primary button-hero" id="raplsaich-onboarding-reload">
                    <?php esc_html_e('Reload this page now', 'rapls-ai-chatbot'); ?>
                </a>
            </p>
            <strong><?php esc_html_e('Next: add the chatbot to your site.', 'rapls-ai-chatbot'); ?></strong>
            <ul style="margin: 6px 0 0 18px;">
                <li><?php esc_html_e('Insert the Gutenberg block "AI Chatbot" into any page or post.', 'rapls-ai-chatbot'); ?></li>
                <li>
                    <?php
                    // translators: %s is the [raplsaich_chatbot] shortcode.
                    printf(esc_html__('Or place the shortcode %s anywhere in your content.', 'rapls-ai-chatbot'), '<code>[raplsaich_chatbot]</code>');
                    ?>
                </li>
                <li>
                    <?php
                    // translators: %s is the path to the Display Settings tab.
                    printf(esc_html__('Or enable sitewide display from %s.', 'rapls-ai-chatbot'), '<a href="#tab-display">' . esc_html__('Display Settings', 'rapls-ai-chatbot') . '</a>');
                    ?>
                </li>
            </ul>
        </div>

        <p class="raplsaich-onboarding__rate-limit" data-provider="openrouter">
            <?php esc_html_e('Free models have per-minute and per-day rate limits.', 'rapls-ai-chatbot'); ?>
            <a href="https://openrouter.ai/docs" target="_blank" rel="noopener noreferrer"><?php esc_html_e('See OpenRouter docs for current limits.', 'rapls-ai-chatbot'); ?></a>
        </p>
        <p class="raplsaich-onboarding__rate-limit" data-provider="gemini" hidden>
            <?php esc_html_e('The Gemini free tier has per-minute and per-day request limits.', 'rapls-ai-chatbot'); ?>
            <a href="https://ai.google.dev/gemini-api/docs/rate-limits" target="_blank" rel="noopener noreferrer"><?php esc_html_e('See Google AI docs for current limits.', 'rapls-ai-chatbot'); ?></a>
        </p>

        <p class="raplsaich-onboarding__escape">
            <a href="#raplsaich-onboarding-skip" id="raplsaich-onboarding-skip-link"><?php esc_html_e('Or use your own OpenAI / Claude / Gemini API key instead.', 'rapls-ai-chatbot'); ?></a>
        </p>
    </section>
    <?php endif; ?>

    <form method="post" action="options.php">
        <?php settings_fields('raplsaich_settings_group'); ?>

        <div class="raplsaich-settings-tabs">
            <nav class="nav-tab-wrapper">
                <a href="#tab-ai" class="nav-tab nav-tab-active"><?php esc_html_e('AI Settings', 'rapls-ai-chatbot'); ?></a>
                <a href="#tab-chat" class="nav-tab"><?php esc_html_e('Chat Settings', 'rapls-ai-chatbot'); ?></a>
                <a href="#tab-display" class="nav-tab"><?php esc_html_e('Display Settings', 'rapls-ai-chatbot'); ?></a>
                <a href="#tab-security" class="nav-tab"><?php esc_html_e('Security', 'rapls-ai-chatbot'); ?></a>
                <a href="#tab-data" class="nav-tab"><?php esc_html_e('Data Management', 'rapls-ai-chatbot'); ?></a>
            </nav>

            <!-- AI Settings -->
            <div id="tab-ai" class="tab-content active">
                <input type="hidden" name="raplsaich_settings[_settings_page]" value="1">
                <div class="raplsaich-tab-header">
                    <h2><?php esc_html_e('AI Settings', 'rapls-ai-chatbot'); ?></h2>
                    <button type="button" class="raplsaich-reset-tab-btn" data-tab="tab-ai">
                        <span class="dashicons dashicons-image-rotate"></span>
                        <?php esc_html_e('Reset to Default', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('AI Provider', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <select name="raplsaich_settings[ai_provider]" id="ai_provider">
                                <option value="openai" <?php selected($settings['ai_provider'] ?? '', 'openai'); ?>>OpenAI (ChatGPT)</option>
                                <option value="claude" <?php selected($settings['ai_provider'] ?? '', 'claude'); ?>>Anthropic (Claude)</option>
                                <option value="gemini" <?php selected($settings['ai_provider'] ?? '', 'gemini'); ?>>Google (Gemini)</option>
                                <option value="openrouter" <?php selected($settings['ai_provider'] ?? '', 'openrouter'); ?>>OpenRouter</option>
                                <option value="compat" <?php selected($settings['ai_provider'] ?? '', 'compat'); ?>><?php esc_html_e('OpenAI-compatible (Qwen / DashScope, DeepSeek, Zhipu…)', 'rapls-ai-chatbot'); ?></option>
                                <?php if (RAPLSAICH_WPAI_Provider::is_available()) : ?>
                                    <option value="wpai" <?php selected($settings['ai_provider'] ?? '', 'wpai'); ?>><?php esc_html_e('WordPress AI Client (Connectors)', 'rapls-ai-chatbot'); ?></option>
                                <?php endif; ?>
                            </select>
                            <details class="raplsaich-model-list-note" style="margin-top: 8px;">
                                <summary style="cursor: pointer; color: #50575e; font-style: italic;">
                                    <strong><?php esc_html_e('Note about the model list:', 'rapls-ai-chatbot'); ?></strong>
                                </summary>
                                <p class="description" style="margin-top: 6px;">
                                    <?php esc_html_e('The model dropdown below shows a curated list of known model identifiers per provider. Providers add, rename, and retire models continuously, and access to specific models also depends on your account plan and API key permissions. As a result, some entries in this list may not exist anymore, may be unavailable to your account, or may have been replaced by newer versions. If a chat request fails with "model not found" or "access denied", switch to a different model and try again. You can also use the refresh button next to the model dropdown to re-fetch the latest list from the provider (where supported).', 'rapls-ai-chatbot'); ?>
                                </p>
                            </details>
                        </td>
                    </tr>
                </table>

                <!-- OpenAI Settings -->
                <div id="openai-settings" class="provider-settings">
                    <h3><?php esc_html_e('OpenAI Settings', 'rapls-ai-chatbot'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[openai_api_key]"
                                           id="openai_api_key"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['openai_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : ''; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_openai_api_key]" id="delete_openai_api_key" value="0">
                                    <button type="button" class="button raplsaich-test-api" data-provider="openai"><?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?></button>
                                    <?php if (!empty($settings['openai_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="openai_api_key"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e('Enter your OpenAI API key.', 'rapls-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <?php
                                $openai_vision_models = $openai_provider->get_vision_models();
                                $openai_saved_model   = $settings['openai_model'] ?? 'gpt-4o-mini';
                                // A shut-down model is shown as the model actually answering
                                // (and said so below); one taken off the list but still served
                                // keeps its own option. Either way a save never quietly switches
                                // the site to the first option.
                                $openai_retirement    = RAPLSAICH_OpenAI_Provider::retirement($openai_saved_model);
                                $openai_shown_model   = $openai_retirement ? $openai_retirement['to'] : $openai_saved_model;
                                $openai_model_options = $openai_provider->get_available_models();
                                if ($openai_shown_model !== '' && !isset($openai_model_options[$openai_shown_model])) {
                                    $openai_model_options[$openai_shown_model] = $openai_shown_model;
                                }
                                ?>
                                <select name="raplsaich_settings[openai_model]" id="raplsaich-openai-model"
                                    data-initial-value="<?php echo esc_attr($openai_shown_model); ?>">
                                    <?php foreach ($openai_model_options as $value => $label): ?>
                                        <option value="<?php echo esc_attr($value); ?>"
                                            data-vision="<?php echo esc_attr($openai_provider->is_vision_model((string) $value) ? '1' : '0'); ?>"
                                            <?php selected($openai_shown_model, $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="button raplsaich-refresh-models" data-provider="openai" title="<?php esc_attr_e('Refresh model list', 'rapls-ai-chatbot'); ?>">
                                    <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                                </button>
                                <?php if ($openai_retirement) : ?>
                                    <p class="description" style="color: #d63638;">
                                        <?php echo esc_html(RAPLSAICH_Admin::retired_model_message('openai', $openai_saved_model, $openai_retirement)); ?>
                                    </p>
                                <?php endif; ?>
                                <?php $raplsaich_scheduled = $openai_retirement ? null : RAPLSAICH_OpenAI_Provider::scheduled_retirement($openai_saved_model); ?>
                                <?php if ($raplsaich_scheduled) : ?>
                                    <p class="description" style="color: #b26200;">
                                        <?php echo esc_html(RAPLSAICH_Admin::scheduled_retirement_message('openai', $openai_saved_model, $raplsaich_scheduled)); ?>
                                    </p>
                                <?php endif; ?>
                                <p class="description raplsaich-vision-warning" style="display: none; color: #d63638;">
                                    <?php esc_html_e('Multimodal is enabled. Please select a vision-capable model.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Claude Settings -->
                <div id="claude-settings" class="provider-settings">
                    <h3><?php esc_html_e('Claude Settings', 'rapls-ai-chatbot'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[claude_api_key]"
                                           id="claude_api_key"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['claude_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : ''; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_claude_api_key]" id="delete_claude_api_key" value="0">
                                    <button type="button" class="button raplsaich-test-api" data-provider="claude"><?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?></button>
                                    <?php if (!empty($settings['claude_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="claude_api_key"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e('Enter your Anthropic API key.', 'rapls-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <?php
                                $claude_vision_models = $claude_provider->get_vision_models();
                                $claude_saved_model   = $settings['claude_model'] ?? 'claude-haiku-4-5-20251001';
                                // A retired model has no option in the list, so the browser would
                                // show (and a save would store) the first option instead. Select
                                // the model that is actually answering, and say so below.
                                $claude_retirement    = RAPLSAICH_Claude_Provider::retirement($claude_saved_model);
                                $claude_shown_model   = $claude_retirement ? $claude_retirement['to'] : $claude_saved_model;
                                // A model taken off the list but still served (Sonnet 4.5
                                // until its retirement date) keeps its own option.
                                $claude_model_options = $claude_provider->get_available_models();
                                if ($claude_shown_model !== '' && !isset($claude_model_options[$claude_shown_model])) {
                                    $claude_model_options[$claude_shown_model] = $claude_shown_model;
                                }
                                ?>
                                <select name="raplsaich_settings[claude_model]" id="raplsaich-claude-model"
                                    data-initial-value="<?php echo esc_attr($claude_shown_model); ?>">
                                    <?php foreach ($claude_model_options as $value => $label): ?>
                                        <option value="<?php echo esc_attr($value); ?>"
                                            data-vision="<?php echo esc_attr(in_array($value, $claude_vision_models, true) ? '1' : '0'); ?>"
                                            <?php selected($claude_shown_model, $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="button raplsaich-refresh-models" data-provider="claude" title="<?php esc_attr_e('Refresh model list', 'rapls-ai-chatbot'); ?>">
                                    <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                                </button>
                                <?php if ($claude_retirement) : ?>
                                    <p class="description" style="color: #d63638;">
                                        <?php echo esc_html(RAPLSAICH_Admin::retired_claude_model_message($claude_saved_model, $claude_retirement)); ?>
                                    </p>
                                <?php endif; ?>
                                <?php $raplsaich_scheduled = $claude_retirement ? null : RAPLSAICH_Claude_Provider::scheduled_retirement($claude_saved_model); ?>
                                <?php if ($raplsaich_scheduled) : ?>
                                    <p class="description" style="color: #b26200;">
                                        <?php echo esc_html(RAPLSAICH_Admin::scheduled_retirement_message('claude', $claude_saved_model, $raplsaich_scheduled)); ?>
                                    </p>
                                <?php endif; ?>
                                <p class="description raplsaich-vision-warning" style="display: none; color: #d63638;">
                                    <?php esc_html_e('Multimodal is enabled. Please select a vision-capable model.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Gemini Settings -->
                <div id="gemini-settings" class="provider-settings">
                    <h3><?php esc_html_e('Gemini Settings', 'rapls-ai-chatbot'); ?></h3>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[gemini_api_key]"
                                           id="gemini_api_key"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['gemini_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : ''; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_gemini_api_key]" id="delete_gemini_api_key" value="0">
                                    <button type="button" class="button raplsaich-test-api" data-provider="gemini"><?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?></button>
                                    <?php if (!empty($settings['gemini_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="gemini_api_key"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e('Get your API key from Google AI Studio.', 'rapls-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <?php
                                $gemini_vision_models = $gemini_provider->get_vision_models();
                                $gemini_saved_model   = $settings['gemini_model'] ?? 'gemini-3.5-flash-lite';
                                // Same handling as OpenAI above.
                                $gemini_retirement    = RAPLSAICH_Gemini_Provider::retirement($gemini_saved_model);
                                $gemini_shown_model   = $gemini_retirement ? $gemini_retirement['to'] : $gemini_saved_model;
                                $gemini_model_options = $gemini_provider->get_available_models();
                                if ($gemini_shown_model !== '' && !isset($gemini_model_options[$gemini_shown_model])) {
                                    $gemini_model_options[$gemini_shown_model] = $gemini_shown_model;
                                }
                                ?>
                                <select name="raplsaich_settings[gemini_model]" id="raplsaich-gemini-model"
                                    data-initial-value="<?php echo esc_attr($gemini_shown_model); ?>">
                                    <?php foreach ($gemini_model_options as $value => $label): ?>
                                        <option value="<?php echo esc_attr($value); ?>"
                                            data-vision="<?php echo esc_attr(in_array($value, $gemini_vision_models, true) || strpos((string) $value, 'gemini-') === 0 ? '1' : '0'); ?>"
                                            <?php selected($gemini_shown_model, $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="button raplsaich-refresh-models" data-provider="gemini" title="<?php esc_attr_e('Refresh model list', 'rapls-ai-chatbot'); ?>">
                                    <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                                </button>
                                <?php if ($gemini_retirement) : ?>
                                    <p class="description" style="color: #d63638;">
                                        <?php echo esc_html(RAPLSAICH_Admin::retired_model_message('gemini', $gemini_saved_model, $gemini_retirement)); ?>
                                    </p>
                                <?php endif; ?>
                                <?php $raplsaich_scheduled = $gemini_retirement ? null : RAPLSAICH_Gemini_Provider::scheduled_retirement($gemini_saved_model); ?>
                                <?php if ($raplsaich_scheduled) : ?>
                                    <p class="description" style="color: #b26200;">
                                        <?php echo esc_html(RAPLSAICH_Admin::scheduled_retirement_message('gemini', $gemini_saved_model, $raplsaich_scheduled)); ?>
                                    </p>
                                <?php endif; ?>
                                <p class="description raplsaich-vision-warning" style="display: none; color: #d63638;">
                                    <?php esc_html_e('Multimodal is enabled. Please select a vision-capable model.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- OpenRouter Settings -->
                <?php if (RAPLSAICH_WPAI_Provider::is_available()) : ?>
                <div id="wpai-settings" class="provider-settings">
                    <h3><?php esc_html_e('WordPress AI Client', 'rapls-ai-chatbot'); ?></h3>
                    <p class="description" style="margin-bottom: 12px;">
                        <?php esc_html_e('Routes chat requests through the core AI Client introduced in WordPress 7.0. The provider and model are chosen by the site administrator under Settings → Connectors, so no API key is configured here.', 'rapls-ai-chatbot'); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Credentials', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <?php
                                $wpai_provider = new RAPLSAICH_WPAI_Provider();
                                $wpai_ready = $wpai_provider->validate_api_key();
                                ?>
                                <?php if ($wpai_ready) : ?>
                                    <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('A Connector is configured for text generation.', 'rapls-ai-chatbot'); ?></span>
                                <?php else : ?>
                                    <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('No text-generation Connector is configured yet.', 'rapls-ai-chatbot'); ?></span>
                                <?php endif; ?>
                                <p class="description">
                                    <?php
                                    printf(
                                        /* translators: %s: WordPress admin menu path */
                                        esc_html__('Open %s in wp-admin to connect OpenAI, Anthropic, or Google as a provider.', 'rapls-ai-chatbot'),
                                        '<strong>' . esc_html__('Settings → Connectors', 'rapls-ai-chatbot') . '</strong>'
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <select name="raplsaich_settings[wpai_model]" id="raplsaich-wpai-model">
                                    <?php foreach ($wpai_provider->get_available_models() as $value => $label) : ?>
                                        <option value="<?php echo esc_attr($value); ?>"
                                            <?php selected($settings['wpai_model'] ?? '', $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    <?php esc_html_e('This is a preference passed to using_model_preference(). The AI Client tries this model first and silently falls back to any compatible model in the active Connector if it is not available.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>

                    <h4 style="margin-top: 24px; padding-top: 16px; border-top: 1px solid #e5e5e5;">
                        <?php esc_html_e('Embedding API Key (for RAG)', 'rapls-ai-chatbot'); ?>
                    </h4>
                    <p class="description" style="margin-bottom: 12px;">
                        <?php esc_html_e('WordPress AI Client does not expose an embedding API, so RAG (vector search over your site content) needs a direct OpenAI or Gemini API key. Enter the key here even if your chat goes through Connectors. The key is used for embeddings only.', 'rapls-ai-chatbot'); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('OpenAI API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[openai_api_key]"
                                           id="openai_api_key_wpai_rag"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['openai_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : 'sk-...'; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_openai_api_key]" id="delete_openai_api_key_wpai_rag" value="0">
                                    <?php if (!empty($settings['openai_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="openai_api_key_wpai_rag"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('Used by the embedding generator when Embedding Provider is set to OpenAI (or Auto with OpenAI key present).', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Gemini API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[gemini_api_key]"
                                           id="gemini_api_key_wpai_rag"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['gemini_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : 'AIza... / AQ.Ab...'; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_gemini_api_key]" id="delete_gemini_api_key_wpai_rag" value="0">
                                    <?php if (!empty($settings['gemini_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="gemini_api_key_wpai_rag"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description">
                                    <?php esc_html_e('Used by the embedding generator when Embedding Provider is set to Gemini.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                <?php endif; ?>

                <div id="openrouter-settings" class="provider-settings">
                    <h3><?php esc_html_e('OpenRouter Settings', 'rapls-ai-chatbot'); ?></h3>
                    <p class="description" style="margin-bottom: 12px;">
                        <?php esc_html_e('Access 100+ AI models with a single API key. Get your key from openrouter.ai.', 'rapls-ai-chatbot'); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[openrouter_api_key]"
                                           id="openrouter_api_key"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['openrouter_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : ''; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_openrouter_api_key]" id="delete_openrouter_api_key" value="0">
                                    <button type="button" class="button raplsaich-test-api" data-provider="openrouter"><?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?></button>
                                    <?php if (!empty($settings['openrouter_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="openrouter_api_key"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e('Get your API key from openrouter.ai.', 'rapls-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <select name="raplsaich_settings[openrouter_model]" id="raplsaich-openrouter-model"
                                    data-initial-value="<?php echo esc_attr($settings['openrouter_model'] ?? 'openrouter/auto'); ?>">
                                    <?php foreach ($openrouter_provider->get_available_models() as $value => $label): ?>
                                        <option value="<?php echo esc_attr($value); ?>"
                                            <?php selected($settings['openrouter_model'] ?? 'openrouter/auto', $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="button raplsaich-refresh-models" data-provider="openrouter" title="<?php esc_attr_e('Refresh model list', 'rapls-ai-chatbot'); ?>">
                                    <span class="dashicons dashicons-update" style="vertical-align: middle;"></span>
                                </button>
                                <p class="description">
                                    <?php esc_html_e('Click the refresh button to fetch all available models from OpenRouter.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- OpenAI-compatible Settings -->
                <div id="compat-settings" class="provider-settings">
                    <h3><?php esc_html_e('OpenAI-compatible Settings', 'rapls-ai-chatbot'); ?></h3>
                    <p class="description" style="margin-bottom: 12px;">
                        <?php esc_html_e('Connect any AI service that supports the OpenAI Chat Completions format. This is how you use Chinese providers such as Alibaba Tongyi Qwen (DashScope), DeepSeek, or Zhipu GLM. Fill in the three fields below exactly as your provider gives them: the base URL, your API key, and the model name.', 'rapls-ai-chatbot'); ?>
                    </p>
                    <p class="description" style="margin-bottom: 12px;">
                        <?php esc_html_e('Example for Alibaba Qwen (DashScope): Base URL https://dashscope.aliyuncs.com/compatible-mode/v1 (use dashscope-intl outside China), Model qwen-plus, and your DashScope API key.', 'rapls-ai-chatbot'); ?>
                    </p>
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php esc_html_e('Base URL', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <input type="url" name="raplsaich_settings[compat_base_url]" id="compat_base_url"
                                       value="<?php echo esc_attr($settings['compat_base_url'] ?? ''); ?>"
                                       class="regular-text" placeholder="https://dashscope.aliyuncs.com/compatible-mode/v1">
                                <p class="description">
                                    <?php esc_html_e('Paste the base URL from your provider. It should end in /v1 (do not add /chat/completions yourself; the plugin adds it). For Alibaba Qwen (DashScope): use https://dashscope.aliyuncs.com/compatible-mode/v1 inside China, or https://dashscope-intl.aliyuncs.com/compatible-mode/v1 outside China. Some DashScope accounts are given a workspace-specific endpoint that looks like https://ws-xxxxxxxx.ap-southeast-1.maas.aliyuncs.com/compatible-mode/v1. In that case, paste exactly the URL shown in your DashScope console.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('API Key', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <div class="raplsaich-api-key-wrapper">
                                    <input type="password" name="raplsaich_settings[compat_api_key]"
                                           id="compat_api_key"
                                           value=""
                                           class="regular-text" autocomplete="off"
                                           placeholder="<?php echo !empty($settings['compat_api_key']) ? esc_attr__('••••••••(configured)', 'rapls-ai-chatbot') : ''; ?>">
                                    <input type="hidden" name="raplsaich_settings[delete_compat_api_key]" id="delete_compat_api_key" value="0">
                                    <button type="button" class="button raplsaich-test-api" data-provider="compat"><?php esc_html_e('Test Connection', 'rapls-ai-chatbot'); ?></button>
                                    <?php if (!empty($settings['compat_api_key'])): ?>
                                        <button type="button" class="button raplsaich-clear-api-key" data-target="compat_api_key"><?php esc_html_e('Remove', 'rapls-ai-chatbot'); ?></button>
                                        <span class="raplsaich-key-status raplsaich-key-set"><?php esc_html_e('Configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php else: ?>
                                        <span class="raplsaich-key-status raplsaich-key-empty"><?php esc_html_e('Not configured', 'rapls-ai-chatbot'); ?></span>
                                    <?php endif; ?>
                                </div>
                                <p class="description"><?php esc_html_e('Paste the API key issued by your provider. For Qwen, this is your DashScope API key (it starts with sk-).', 'rapls-ai-chatbot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e('Model', 'rapls-ai-chatbot'); ?></th>
                            <td>
                                <input type="text" name="raplsaich_settings[compat_model]" id="compat_model"
                                       value="<?php echo esc_attr($settings['compat_model'] ?? ''); ?>"
                                       class="regular-text" placeholder="qwen-plus">
                                <p class="description">
                                    <?php esc_html_e('Enter the chat model name exactly as your provider lists it. For Qwen: qwen-plus (recommended), qwen-turbo, or qwen-max. For other providers (DeepSeek, Zhipu GLM, and others), use the model name from the provider\'s model list.', 'rapls-ai-chatbot'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>

                <!-- Site Learning (the on/off switch and a manual run; the full
                     Site Learning screen with scope, schedule and the indexed list
                     is registered by Pro) -->
                <?php
                $raplsaich_crawl_status = (new RAPLSAICH_Site_Crawler())->get_status();
                $raplsaich_last_crawl   = $raplsaich_crawl_status['last_crawl_run'] ?: $raplsaich_crawl_status['last_crawl'];
                ?>
                <h3 id="site-learning" style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccd0d4;">
                    <?php esc_html_e('Site Learning', 'rapls-ai-chatbot'); ?>
                </h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Site Learning', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="hidden" name="raplsaich_settings[_site_learning_toggle]" value="1">
                            <label>
                                <input type="checkbox" name="raplsaich_settings[crawler_enabled]" value="1"
                                    <?php checked(!empty($settings['crawler_enabled'])); ?>>
                                <?php esc_html_e('Auto-learn site content', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('The bot learns your published content (posts, pages and other public post types) so it can answer from it. Learning runs once a day, and a post is learned again when you update it.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <p class="description">
                                <?php esc_html_e('Indexed Pages', 'rapls-ai-chatbot'); ?>:
                                <strong><?php echo esc_html(number_format_i18n((int) $raplsaich_crawl_status['indexed_count'])); ?></strong>
                                &nbsp;|&nbsp;
                                <?php esc_html_e('Last Crawl', 'rapls-ai-chatbot'); ?>:
                                <strong><?php echo $raplsaich_last_crawl ? esc_html(mysql2date(get_option('date_format') . ' ' . get_option('time_format'), (string) $raplsaich_last_crawl)) : esc_html__('Never', 'rapls-ai-chatbot'); ?></strong>
                            </p>
                            <p>
                                <button type="button" id="raplsaich-manual-crawl" class="button">
                                    <?php esc_html_e('Run Learning Now', 'rapls-ai-chatbot'); ?>
                                </button>
                                <span id="crawl-status"></span>
                            </p>
                            <?php if (raplsaich_is_pro_active()) : ?>
                                <p class="description">
                                    <a href="<?php echo esc_url(admin_url('admin.php?page=raplsaich-crawler')); ?>"><?php esc_html_e('Open the Site Learning screen to choose content types and the schedule, and to manage learned pages.', 'rapls-ai-chatbot'); ?></a>
                                </p>
                            <?php else : ?>
                                <p class="description">
                                    <?php esc_html_e('Choosing content types and the schedule, and managing learned pages, are part of Rapls AI Chatbot Pro.', 'rapls-ai-chatbot'); ?>
                                </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Links in Answers', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[remove_unknown_links]" value="1"
                                    <?php checked(!empty($settings['remove_unknown_links'])); ?>>
                                <?php esc_html_e('Remove links to pages on this site that do not exist', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('AI models sometimes make up URLs. When on, every link to this site in an answer is checked against the learned pages and WordPress (posts, pages, media, category and tag archives) before the answer is shown. Links to pages that are not found are removed and only their text is kept. Links to other sites are not changed.', 'rapls-ai-chatbot'); ?></p>
                            <label style="display: inline-block; margin-top: 10px;">
                                <input type="checkbox" name="raplsaich_settings[remove_citation_links]" value="1"
                                    <?php checked(!empty($settings['remove_citation_links'])); ?>>
                                <?php esc_html_e('Remove page titles added to the end of sentences', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Some AI models put the title of a source page, often as a link, right after a sentence, as in "…to cut costs Heating." When on, such a title is removed together with its link: a link to a source page at the end of a sentence, a bracketed source such as "(Source: URL)", or a title in 【】. Links inside a sentence and after a colon are kept. A sentence that ends with a link whose text is exactly a page title, as in "Visit Contact.", also loses that link, so leave this off unless you see the problem.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="raplsaich_crawler_max_results"><?php esc_html_e('Reference Count', 'rapls-ai-chatbot'); ?></label></th>
                        <td>
                            <input type="number" id="raplsaich_crawler_max_results" name="raplsaich_settings[crawler_max_results]"
                                   value="<?php echo esc_attr($settings['crawler_max_results'] ?? 3); ?>"
                                   min="1" max="20" class="small-text">
                            <p class="description"><?php esc_html_e('How many sources (learned pages and knowledge base entries) are given to the AI with each question. Values below 5 still use 5. When the same topic is spread over many pages, a higher number lets the answer draw on more of them, but every question sends more text to the AI and costs more. 8 to 10 suits most sites.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="raplsaich_knowledge_slot_mode"><?php esc_html_e('Knowledge Used on Every Question', 'rapls-ai-chatbot'); ?></label></th>
                        <td>
                            <?php $raplsaich_slot_mode = RAPLSAICH_Search_Engine::knowledge_slot_mode(); ?>
                            <select id="raplsaich_knowledge_slot_mode" name="raplsaich_settings[knowledge_slot_mode]">
                                <option value="matched_first" <?php selected($raplsaich_slot_mode, 'matched_first'); ?>><?php esc_html_e('Use what matches the question first (recommended)', 'rapls-ai-chatbot'); ?></option>
                                <option value="add" <?php selected($raplsaich_slot_mode, 'add'); ?>><?php esc_html_e('Add it to what matches the question', 'rapls-ai-chatbot'); ?></option>
                                <option value="legacy" <?php selected($raplsaich_slot_mode, 'legacy'); ?>><?php esc_html_e('Use the knowledge first (previous behavior)', 'rapls-ai-chatbot'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Active knowledge base entries, highest priority first, are given to the AI with every question, whatever was asked. Each answer uses as many sources as the Reference Count above (at least five). "Use what matches the question first" keeps at least three of them for pages and entries that match the question, such as a page that contains a name the visitor asked about, and fills the rest with that knowledge. "Add it to what matches the question" uses all of them for matches and adds the knowledge on top, which sends more text to the AI and costs more. "Use the knowledge first" is how earlier versions worked: on sites with five or more entries, matching pages could be left out.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                </table>

                <!-- Embedding Settings -->
                <h3 style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccd0d4;">
                    <?php esc_html_e('Vector Embedding (RAG)', 'rapls-ai-chatbot'); ?>
                </h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Vector Search', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[embedding_enabled]" value="1"
                                    <?php checked($settings['embedding_enabled'] ?? false); ?>>
                                <?php esc_html_e('Enable vector embedding search', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Uses AI embeddings for semantic search in addition to keyword matching. Improves search accuracy, especially for Japanese and other non-English languages.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Embedding Provider', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <select name="raplsaich_settings[embedding_provider]" id="embedding_provider"
                                data-initial-value="<?php echo esc_attr($settings['embedding_provider'] ?? 'auto'); ?>">
                                <?php foreach (RAPLSAICH_Embedding_Generator::get_available_providers() as $value => $label) : ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['embedding_provider'] ?? 'auto', $value); ?>>
                                        <?php echo esc_html($label); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p id="embedding-provider-change-warning" class="notice notice-warning" style="display:none;padding:8px 12px;margin:10px 0 0;">
                                <?php esc_html_e('You changed the embedding provider. After saving, open Site Learning and clear + regenerate the embeddings. Existing vectors were built with the previous provider and are ignored by search until rebuilt.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <?php
                            $current_provider = $settings['ai_provider'] ?? 'openai';
                            if (in_array($current_provider, ['claude', 'openrouter', 'wpai'], true)) :
                            ?>
                            <p class="description" style="color: #d63638;">
                                <?php esc_html_e('Note: Claude, OpenRouter, and the WordPress AI Client do not expose embedding APIs. An OpenAI or Gemini API key is required for embeddings.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr id="compat-embedding-fields" style="<?php echo (($settings['embedding_provider'] ?? '') === 'compat') ? '' : 'display:none;'; ?>">
                        <th scope="row"><?php esc_html_e('OpenAI-compatible Embedding', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <p style="margin:0 0 10px;">
                                <label style="display:block;margin-bottom:4px;font-weight:600;"><?php esc_html_e('Embedding base URL (optional)', 'rapls-ai-chatbot'); ?></label>
                                <input type="url" name="raplsaich_settings[compat_embedding_base_url]" id="compat_embedding_base_url"
                                       value="<?php echo esc_attr($settings['compat_embedding_base_url'] ?? ''); ?>"
                                       class="regular-text" placeholder="https://dashscope.aliyuncs.com/compatible-mode/v1">
                                <span class="description" style="display:block;"><?php esc_html_e('Usually leave this empty; it then reuses the Base URL and API key from the chat settings above (for Qwen this is the same DashScope endpoint). Only fill it in if your embeddings run on a different URL.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <p style="margin:0 0 10px;">
                                <label style="display:block;margin-bottom:4px;font-weight:600;"><?php esc_html_e('Embedding model', 'rapls-ai-chatbot'); ?></label>
                                <input type="text" name="raplsaich_settings[compat_embedding_model]" id="compat_embedding_model"
                                       value="<?php echo esc_attr($settings['compat_embedding_model'] ?? ''); ?>"
                                       class="regular-text" placeholder="text-embedding-v3">
                                <span class="description" style="display:block;"><?php esc_html_e('The embedding model name. For Qwen (DashScope) use text-embedding-v3 (recommended) or text-embedding-v4. Leave empty to use text-embedding-v3.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <p style="margin:0 0 10px;">
                                <label style="display:block;margin-bottom:4px;font-weight:600;"><?php esc_html_e('Dimensions', 'rapls-ai-chatbot'); ?></label>
                                <input type="number" name="raplsaich_settings[compat_embedding_dimensions]" id="compat_embedding_dimensions"
                                       value="<?php echo esc_attr($settings['compat_embedding_dimensions'] ?? 1024); ?>"
                                       min="1" max="4096" step="1" style="width:120px;">
                                <span class="description" style="display:block;"><?php esc_html_e('The vector size. For Qwen text-embedding-v3 use 1024 (recommended); it also supports 768 or 512. text-embedding-v4 goes up to 2048. If you change this, rebuild the embeddings afterwards.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <p class="description" style="color:#d63638;">
                                <?php esc_html_e('After switching the embedding provider or changing the dimensions, clear and regenerate embeddings so every chunk is re-embedded with the new model (old vectors of a different size are ignored by search).', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <?php
                    $emb_gen = new RAPLSAICH_Embedding_Generator($settings);
                    if ($emb_gen->is_configured()) :
                        $idx_stats = RAPLSAICH_Content_Index::get_embedding_stats();
                    ?>
                    <tr>
                        <th scope="row"><?php esc_html_e('Status', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <span style="color: #00a32a;">&#10003;</span>
                            <?php
                            /* translators: 1: embedding provider, 2: model name */
                            printf(esc_html__('Active: %1$s / %2$s', 'rapls-ai-chatbot'), esc_html(ucfirst($emb_gen->get_provider())), esc_html($emb_gen->get_model()));
                            ?>
                            <br>
                            <?php
                            /* translators: 1: embedded count, 2: total count */
                            printf(esc_html__('%1$s / %2$s chunks embedded', 'rapls-ai-chatbot'),
                                esc_html(number_format($idx_stats['embedded_chunks'])),
                                esc_html(number_format($idx_stats['total_chunks']))
                            );
                            ?>
                        </td>
                    </tr>
                    <?php elseif (!empty($settings['embedding_enabled'])) : ?>
                    <tr>
                        <th scope="row"><?php esc_html_e('Status', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <span style="color: #d63638;">&#10007;</span>
                            <?php esc_html_e('An OpenAI or Gemini API key is required for vector embedding.', 'rapls-ai-chatbot'); ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                </table>
                <script>
                (function () {
                    var sel = document.getElementById('embedding_provider');
                    if (!sel) { return; }
                    var row = document.getElementById('compat-embedding-fields');
                    var warn = document.getElementById('embedding-provider-change-warning');
                    var initial = sel.getAttribute('data-initial-value');
                    sel.addEventListener('change', function () {
                        if (row) { row.style.display = (this.value === 'compat') ? '' : 'none'; }
                        // Warn when the provider differs from the saved one — embeddings
                        // must be rebuilt after switching providers.
                        if (warn) { warn.style.display = (this.value !== initial) ? '' : 'none'; }
                    });
                })();
                </script>

                <!-- Answer Quality & Reliability (1.12.0) -->
                <h3 style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccd0d4;">
                    <?php esc_html_e('Answer Quality & Reliability', 'rapls-ai-chatbot'); ?>
                </h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Page Context', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[page_context_enabled]" value="1"
                                    <?php checked($settings['page_context_enabled'] ?? true); ?>>
                                <?php esc_html_e('Include the page the visitor is viewing as context', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Questions like "does this product ship overseas?" get grounded in the page the visitor is actually on. Adds a small amount of tokens per request.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Model Fallback', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[model_fallback_enabled]" value="1"
                                    <?php checked($settings['model_fallback_enabled'] ?? false); ?>>
                                <?php esc_html_e('Retry once with a cheaper model when the main model hits its quota', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('When the selected model returns a quota / rate-limit error, the reply is retried once with the same provider\'s lightweight model instead of showing an error to the visitor.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- MCP Settings -->
                <h3 style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ccd0d4;">
                    <?php esc_html_e('MCP (Model Context Protocol)', 'rapls-ai-chatbot'); ?>
                </h3>
                <p class="description" style="margin-bottom: 15px;">
                    <?php esc_html_e('Allow external AI agents (Claude Desktop, Cursor, etc.) to access your knowledge base and conversations via MCP.', 'rapls-ai-chatbot'); ?>
                </p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('MCP Server', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[mcp_enabled]" value="1"
                                    <?php checked($settings['mcp_enabled'] ?? false); ?>>
                                <?php esc_html_e('Enable MCP server', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('When enabled, external AI agents can connect to this site using the MCP protocol.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('MCP API Key', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <div id="raplsaich-mcp-key-section">
                                <?php if (!empty($settings['mcp_api_key_hash'])) : ?>
                                    <code id="raplsaich-mcp-key-display">••••••••••••••••••••</code>
                                <?php else : ?>
                                    <span id="raplsaich-mcp-key-display" style="color: #d63638;">
                                        <?php esc_html_e('No API key generated yet.', 'rapls-ai-chatbot'); ?>
                                    </span>
                                <?php endif; ?>
                                <br><br>
                                <button type="button" class="button" id="raplsaich-mcp-generate-key">
                                    <?php echo !empty($settings['mcp_api_key_hash'])
                                        ? esc_html__('Regenerate Key', 'rapls-ai-chatbot')
                                        : esc_html__('Generate Key', 'rapls-ai-chatbot'); ?>
                                </button>
                                <button type="button" class="button" id="raplsaich-mcp-copy-key" style="display: none;">
                                    <?php esc_html_e('Copy Key', 'rapls-ai-chatbot'); ?>
                                </button>
                            </div>
                            <p class="description">
                                <?php esc_html_e('The API key is shown only once when generated. Store it securely for use in your MCP client configuration.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('MCP Endpoint', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <code id="raplsaich-mcp-endpoint"><?php echo esc_url(rest_url('rapls-ai-chatbot/v1/mcp')); ?></code>
                            <button type="button" class="button button-small" id="raplsaich-mcp-copy-endpoint">
                                <?php esc_html_e('Copy', 'rapls-ai-chatbot'); ?>
                            </button>
                            <p class="description">
                                <?php esc_html_e('Use this URL in your MCP client (Claude Desktop, Cursor, etc.) configuration.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <!-- MCP Client Configuration Example -->
                <div style="margin-top: 10px; padding: 12px 15px; background: #f0f0f1; border-left: 4px solid #2271b1; border-radius: 2px;">
                    <strong><?php esc_html_e('Claude Desktop Configuration Example:', 'rapls-ai-chatbot'); ?></strong>
                    <pre style="margin: 8px 0 0; padding: 10px; background: #fff; border: 1px solid #c3c4c7; border-radius: 2px; font-size: 12px; overflow-x: auto;">{
  "mcpServers": {
    "<?php echo esc_js(sanitize_title(get_bloginfo('name'))); ?>": {
      "url": "<?php echo esc_url(rest_url('rapls-ai-chatbot/v1/mcp')); ?>",
      "headers": {
        "Authorization": "Bearer YOUR_MCP_API_KEY"
      }
    }
  }
}</pre>
                </div>

                <?php
                wp_localize_script('raplsaich-admin', 'raplsaichMcp', [
                    'nonce'        => wp_create_nonce('raplsaich_generate_mcp_key'),
                    'confirmGen'   => __('Generate a new MCP API key? The previous key will be invalidated.', 'rapls-ai-chatbot'),
                    'generating'   => __('Generating...', 'rapls-ai-chatbot'),
                    'regenerate'   => __('Regenerate Key', 'rapls-ai-chatbot'),
                    'errorGen'     => __('Error generating key.', 'rapls-ai-chatbot'),
                    'requestFail'  => __('Request failed.', 'rapls-ai-chatbot'),
                    'copied'       => __('Copied!', 'rapls-ai-chatbot'),
                    'copyKey'      => __('Copy Key', 'rapls-ai-chatbot'),
                    'copy'         => __('Copy', 'rapls-ai-chatbot'),
                ]);
                wp_add_inline_script('raplsaich-admin', '(function(){' .
                    'var L=raplsaichMcp,gB=document.getElementById("raplsaich-mcp-generate-key"),' .
                    'cK=document.getElementById("raplsaich-mcp-copy-key"),' .
                    'cE=document.getElementById("raplsaich-mcp-copy-endpoint"),' .
                    'kD=document.getElementById("raplsaich-mcp-key-display");' .
                    'function cp(t,b,o){if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(t).then(function(){b.textContent=L.copied;setTimeout(function(){b.textContent=o},2000)})}else{var a=document.createElement("textarea");a.value=t;a.style.cssText="position:fixed;opacity:0";document.body.appendChild(a);a.select();try{document.execCommand("copy");b.textContent=L.copied;setTimeout(function(){b.textContent=o},2000)}catch(e){}document.body.removeChild(a)}}' .
                    'if(gB){gB.addEventListener("click",function(){if(!confirm(L.confirmGen))return;gB.disabled=true;gB.textContent=L.generating;jQuery.post(ajaxurl,{action:"raplsaich_generate_mcp_key",_wpnonce:L.nonce},function(r){gB.disabled=false;gB.textContent=L.regenerate;if(r.success){var c=document.createElement("code");c.style.cssText="user-select:all;cursor:pointer;word-break:break-all";c.textContent=r.data.api_key;kD.textContent="";kD.appendChild(c);kD.style.color="";cK.style.display="inline-block";cK.dataset.key=r.data.api_key}else{alert(r.data||L.errorGen)}}).fail(function(){gB.disabled=false;gB.textContent=L.regenerate;alert(L.requestFail)})})}' .
                    'if(cK){cK.addEventListener("click",function(){var k=this.dataset.key;if(k)cp(k,cK,L.copyKey)})}' .
                    'if(cE){cE.addEventListener("click",function(){var e=document.getElementById("raplsaich-mcp-endpoint").textContent;cp(e,cE,L.copy)})}' .
                    '})();');
                ?>

            </div>

            <!-- Chat Settings -->
            <div id="tab-chat" class="tab-content">
                <div class="raplsaich-tab-header">
                    <h2><?php esc_html_e('Chat Settings', 'rapls-ai-chatbot'); ?></h2>
                    <button type="button" class="raplsaich-reset-tab-btn" data-tab="tab-chat">
                        <span class="dashicons dashicons-image-rotate"></span>
                        <?php esc_html_e('Reset to Default', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Bot Name', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="text" name="raplsaich_settings[bot_name]" id="raplsaich_bot_name"
                                   value="<?php echo esc_attr($settings['bot_name'] ?? 'Assistant'); ?>"
                                   class="regular-text">
                            <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_bot_name" data-default="Assistant">
                                <?php esc_html_e('Reset', 'rapls-ai-chatbot'); ?>
                            </button>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Avatar', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $bot_avatar_val = $settings['bot_avatar'] ?? '🤖';
                            $is_image = filter_var($bot_avatar_val, FILTER_VALIDATE_URL) || preg_match('/\.(jpg|jpeg|png|gif|svg|webp)$/i', $bot_avatar_val);
                            ?>
                            <div class="raplsaich-avatar-setting">
                                <div class="raplsaich-avatar-preview" style="margin-bottom: 10px;">
                                    <?php if ($is_image): ?>
                                        <img src="<?php echo esc_url($bot_avatar_val); ?>" alt="Avatar" style="width: 48px; height: 48px; border-radius: 50%; object-fit: cover; border: 2px solid #ddd;">
                                    <?php else: ?>
                                        <span style="font-size: 48px; line-height: 1;"><?php echo esc_html($bot_avatar_val); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div style="display: flex; gap: 10px; align-items: center; flex-wrap: wrap;">
                                    <input type="text" name="raplsaich_settings[bot_avatar]" id="raplsaich_bot_avatar"
                                           value="<?php echo esc_attr($bot_avatar_val); ?>"
                                           class="regular-text" placeholder="🤖">
                                    <button type="button" class="button" id="raplsaich-upload-avatar">
                                        <?php esc_html_e('Select Image', 'rapls-ai-chatbot'); ?>
                                    </button>
                                    <button type="button" class="button" id="raplsaich-reset-avatar">
                                        <?php esc_html_e('Reset to Emoji', 'rapls-ai-chatbot'); ?>
                                    </button>
                                </div>
                                <p class="description"><?php esc_html_e('Enter an emoji or select an image (recommended: 96x96px or larger, square).', 'rapls-ai-chatbot'); ?></p>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Welcome Message', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <textarea name="raplsaich_settings[welcome_message]" id="raplsaich_welcome_message" rows="3" class="large-text"><?php
                                echo esc_textarea($settings['welcome_message'] ?? 'Hello! How can I help you today?');
                            ?></textarea>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_welcome_message" data-default="Hello! How can I help you today?">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>

                            <?php
                            $welcome_messages = $settings['welcome_messages'] ?? [];
                            $welcome_langs = [
                                'en' => ['English', 'Hello! How can I help you today?'],
                                'ja' => ['日本語', 'こんにちは！何かお手伝いできることはありますか？'],
                                'zh' => ['中文', '您好！有什么可以帮助您的吗？'],
                                'ko' => ['한국어', '안녕하세요! 무엇을 도와드릴까요?'],
                                'es' => ['Español', '¡Hola! ¿En qué puedo ayudarte hoy?'],
                                'fr' => ['Français', 'Bonjour ! Comment puis-je vous aider aujourd\'hui ?'],
                                'de' => ['Deutsch', 'Hallo! Wie kann ich Ihnen heute helfen?'],
                                'pt' => ['Português', 'Olá! Como posso ajudá-lo hoje?'],
                                'it' => ['Italiano', 'Ciao! Come posso aiutarti oggi?'],
                                'ru' => ['Русский', 'Здравствуйте! Чем могу помочь?'],
                                'ar' => ['العربية', 'مرحبا! كيف يمكنني مساعدتك اليوم؟'],
                                'th' => ['ไทย', 'สวัสดีครับ! มีอะไรให้ช่วยไหมครับ?'],
                                'vi' => ['Tiếng Việt', 'Xin chào! Tôi có thể giúp gì cho bạn?'],
                            ];
                            ?>
                            <div id="raplsaich-per-language-welcome" style="display: <?php echo esc_attr(($settings['response_language'] ?? '') === 'auto' ? 'block' : 'none'); ?>; margin-top: 12px;">
                                <details>
                                    <summary style="cursor: pointer; font-weight: 600; margin-bottom: 8px;">
                                        <?php esc_html_e('Per-Language Welcome Messages', 'rapls-ai-chatbot'); ?>
                                    </summary>
                                    <div class="notice notice-info inline" style="margin: 8px 0 12px; padding: 8px 12px;">
                                        <p style="margin: 0;">
                                            <?php esc_html_e('Priority order:', 'rapls-ai-chatbot'); ?>
                                            <strong>1.</strong> <?php esc_html_e('Per-language message (below)', 'rapls-ai-chatbot'); ?>
                                            &rarr; <strong>2.</strong> <?php esc_html_e('Welcome Message (above)', 'rapls-ai-chatbot'); ?>
                                            &rarr; <strong>3.</strong> <?php esc_html_e('Built-in default translation', 'rapls-ai-chatbot'); ?>
                                        </p>
                                        <p class="description" style="margin: 4px 0 0;">
                                            <?php esc_html_e('If a per-language message is set, it is used. Otherwise, the Welcome Message above is shown. Built-in defaults are only used when the Welcome Message is unchanged.', 'rapls-ai-chatbot'); ?>
                                        </p>
                                    </div>
                                    <?php foreach ($welcome_langs as $lang_code => $lang_info) : ?>
                                        <div style="margin-bottom: 8px;">
                                            <label for="raplsaich_welcome_msg_<?php echo esc_attr($lang_code); ?>">
                                                <strong><?php echo esc_html($lang_info[0]); ?></strong> (<?php echo esc_html($lang_code); ?>)
                                            </label>
                                            <div style="display: flex; gap: 6px; align-items: flex-start;">
                                                <textarea
                                                    name="raplsaich_settings[welcome_messages][<?php echo esc_attr($lang_code); ?>]"
                                                    id="raplsaich_welcome_msg_<?php echo esc_attr($lang_code); ?>"
                                                    rows="2"
                                                    class="large-text"
                                                    placeholder="<?php echo esc_attr($lang_info[1]); ?>"
                                                ><?php echo esc_textarea($welcome_messages[$lang_code] ?? ''); ?></textarea>
                                                <button type="button" class="button button-small raplsaich-reset-welcome-lang" data-target="raplsaich_welcome_msg_<?php echo esc_attr($lang_code); ?>" style="flex-shrink: 0; margin-top: 4px;" title="<?php esc_attr_e('Clear', 'rapls-ai-chatbot'); ?>">&times;</button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                    <p>
                                        <button type="button" class="button button-small" id="raplsaich-reset-all-welcome-langs">
                                            <?php esc_html_e('Clear All', 'rapls-ai-chatbot'); ?>
                                        </button>
                                    </p>
                                </details>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Starter Template', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <select id="raplsaich-starter-template">
                                <option value=""><?php esc_html_e('— Choose your industry —', 'rapls-ai-chatbot'); ?></option>
                                <?php foreach (RAPLSAICH_Admin::get_starter_templates() as $tpl_id => $tpl): ?>
                                    <option value="<?php echo esc_attr($tpl_id); ?>"><?php echo esc_html($tpl['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="button" id="raplsaich-apply-template"><?php esc_html_e('Apply template', 'rapls-ai-chatbot'); ?></button>
                            <span id="raplsaich-template-status" role="status" aria-live="polite"></span>
                            <p class="description"><?php esc_html_e('Sets a ready-made system prompt and preset questions for your industry. Your current system prompt and preset questions will be replaced (other settings are untouched).', 'rapls-ai-chatbot'); ?></p>
                            <script>
                            jQuery(function ($) {
                                $('#raplsaich-apply-template').on('click', function () {
                                    var tpl = $('#raplsaich-starter-template').val();
                                    if (!tpl) { return; }
                                    if (!window.confirm(<?php echo wp_json_encode(__('Replace the current system prompt and preset questions with this template?', 'rapls-ai-chatbot')); ?>)) { return; }
                                    var $btn = $(this).prop('disabled', true);
                                    $.post(ajaxurl, {
                                        action: 'raplsaich_apply_starter_template',
                                        template: tpl,
                                        nonce: <?php echo wp_json_encode(wp_create_nonce('raplsaich_apply_template')); ?>
                                    }).done(function (res) {
                                        if (res && res.success) {
                                            $('#raplsaich-template-status').text(res.data.message);
                                            window.location.href = window.location.pathname + window.location.search + '#tab-chat';
                                            window.location.reload();
                                        } else {
                                            $('#raplsaich-template-status').text((res && res.data && res.data.message) || 'Error');
                                            $btn.prop('disabled', false);
                                        }
                                    }).fail(function () {
                                        $('#raplsaich-template-status').text('Error');
                                        $btn.prop('disabled', false);
                                    });
                                });
                            });
                            </script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('System Prompt', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_system_prompt = "You are a knowledgeable assistant for this website. Follow these rules:\n\n1. ACCURACY: When reference information is provided, treat it as the primary and most reliable source. Base your answers on this information first.\n2. HONESTY: If the provided information does not cover the user's question, clearly state that you don't have specific information about it, then offer general guidance if appropriate.\n3. NO FABRICATION: Never invent facts, URLs, prices, dates, or specific details that are not in the provided reference information.\n4. CONCISENESS: Provide clear, focused answers. Avoid unnecessary repetition or filler.\n5. LANGUAGE: Always respond in the same language the user writes in.\n6. TONE: Be professional, friendly, and helpful.";
                            ?>
                            <textarea name="raplsaich_settings[system_prompt]" id="raplsaich_system_prompt" rows="10" class="large-text"><?php
                                echo esc_textarea($settings['system_prompt'] ?? $default_system_prompt);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('A prompt that defines the AI behavior.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_system_prompt" data-default="<?php echo esc_attr($default_system_prompt); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Response Language', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <select name="raplsaich_settings[response_language]" id="raplsaich_response_language">
                                <option value="" <?php selected($settings['response_language'] ?? '', ''); ?>><?php esc_html_e('Site language', 'rapls-ai-chatbot'); ?> (<?php echo esc_html(get_locale()); ?>)</option>
                                <option value="auto" <?php selected($settings['response_language'] ?? '', 'auto'); ?>><?php esc_html_e('Auto-detect (match user language)', 'rapls-ai-chatbot'); ?></option>
                                <option value="en" <?php selected($settings['response_language'] ?? '', 'en'); ?>>English</option>
                                <option value="ja" <?php selected($settings['response_language'] ?? '', 'ja'); ?>>日本語</option>
                                <option value="zh" <?php selected($settings['response_language'] ?? '', 'zh'); ?>>中文</option>
                                <option value="ko" <?php selected($settings['response_language'] ?? '', 'ko'); ?>>한국어</option>
                                <option value="es" <?php selected($settings['response_language'] ?? '', 'es'); ?>>Español</option>
                                <option value="fr" <?php selected($settings['response_language'] ?? '', 'fr'); ?>>Français</option>
                                <option value="de" <?php selected($settings['response_language'] ?? '', 'de'); ?>>Deutsch</option>
                                <option value="pt" <?php selected($settings['response_language'] ?? '', 'pt'); ?>>Português</option>
                                <option value="it" <?php selected($settings['response_language'] ?? '', 'it'); ?>>Italiano</option>
                                <option value="ru" <?php selected($settings['response_language'] ?? '', 'ru'); ?>>Русский</option>
                                <option value="ar" <?php selected($settings['response_language'] ?? '', 'ar'); ?>>العربية</option>
                                <option value="th" <?php selected($settings['response_language'] ?? '', 'th'); ?>>ไทย</option>
                                <option value="vi" <?php selected($settings['response_language'] ?? '', 'vi'); ?>>Tiếng Việt</option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose the language for AI responses. "Auto-detect" will respond in the same language as the user\'s message.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><label for="raplsaich_message_history_count"><?php esc_html_e('Message History Count', 'rapls-ai-chatbot'); ?></label></th>
                        <td>
                            <input type="number" name="raplsaich_settings[message_history_count]" id="raplsaich_message_history_count"
                                value="<?php echo esc_attr($settings['message_history_count'] ?? 10); ?>"
                                min="1" max="50" class="small-text">
                            <p class="description"><?php esc_html_e('Number of previous messages sent as context to the AI. Higher values give more context but increase token usage.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Feedback Buttons', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[show_feedback_buttons]" value="1"
                                    <?php checked($settings['show_feedback_buttons'] ?? false); ?>>
                                <?php esc_html_e('Show feedback buttons (👍👎) on bot messages', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Allow users to rate bot responses with 👍👎. Feedback is used to improve AI response quality.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('AI-smell Score (Japanese)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[humanizer_enabled]" value="1"
                                    <?php checked($settings['humanizer_enabled'] ?? false); ?>>
                                <?php esc_html_e('Score Japanese bot replies for "AI-smell" in the Conversations log', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Adds a read-only score and breakdown to each Japanese bot reply in Conversations, so you can spot stiff, AI-sounding wording. It only detects and scores — it never changes replies, and non-Japanese replies are skipped.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="raplsaich_humanizer_threshold">
                                    <?php esc_html_e('Flag threshold', 'rapls-ai-chatbot'); ?>:
                                </label>
                                <input type="range" id="raplsaich_humanizer_threshold"
                                       name="raplsaich_settings[humanizer_threshold]"
                                       min="0" max="100" step="5"
                                       value="<?php echo esc_attr((string) ($settings['humanizer_threshold'] ?? 40)); ?>"
                                       oninput="document.getElementById('raplsaich_humanizer_threshold_val').textContent = this.value;">
                                <span id="raplsaich_humanizer_threshold_val"><?php echo esc_html((string) ($settings['humanizer_threshold'] ?? 40)); ?></span> / 100
                            </p>
                            <p class="description">
                                <?php esc_html_e('Scores above this value are shown in red ("high"). The banned-vocabulary and weights can be customized via the rapls_humanizer_* filters.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Preset Question Buttons', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[preset_questions_enabled]" value="1"
                                    <?php checked($settings['preset_questions_enabled'] ?? false); ?>>
                                <?php esc_html_e('Show preset question buttons under the welcome message', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Suggest common questions as one-tap buttons so visitors can start a conversation without typing. Buttons disappear once the user sends their first message. Up to 10 entries.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <?php
                            $preset_rows = $settings['preset_questions'] ?? [];
                            if (empty($preset_rows)) {
                                $preset_rows = [['label' => '', 'question' => '']];
                            }
                            ?>
                            <table class="raplsaich-presets-table" style="margin-top: 10px; border-collapse: collapse; width: 100%;">
                                <thead>
                                    <tr>
                                        <th style="width: 28px;" aria-label="<?php esc_attr_e('Drag to reorder', 'rapls-ai-chatbot'); ?>"></th>
                                        <th style="text-align: left; padding: 4px 8px; font-weight: 600; width: 180px;"><?php esc_html_e('Preset button label', 'rapls-ai-chatbot'); ?></th>
                                        <th style="text-align: left; padding: 4px 8px; font-weight: 600;"><?php esc_html_e('Question sent to the bot', 'rapls-ai-chatbot'); ?></th>
                                        <th style="text-align: left; padding: 4px 8px; font-weight: 600;">
                                            <?php esc_html_e('Fixed reply (optional)', 'rapls-ai-chatbot'); ?>
                                            <span class="description" style="display:block;font-weight:400;font-size:11px;color:#646970;">
                                                <?php esc_html_e('When set, the bot replies with this text instantly — no AI call, no token cost.', 'rapls-ai-chatbot'); ?>
                                            </span>
                                        </th>
                                        <th style="width: 32px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="raplsaich-presets-body">
                                    <?php foreach ($preset_rows as $row): ?>
                                        <tr class="raplsaich-presets-row" draggable="false">
                                            <td class="raplsaich-presets-drag-cell" style="padding: 2px 4px; vertical-align: middle; text-align: center; width: 28px;">
                                                <span class="raplsaich-presets-drag-handle" draggable="true" title="<?php esc_attr_e('Drag to reorder', 'rapls-ai-chatbot'); ?>" aria-label="<?php esc_attr_e('Drag to reorder', 'rapls-ai-chatbot'); ?>" style="cursor: grab; user-select: none; color: #999; font-size: 18px; line-height: 1; display: inline-block; padding: 6px 4px;">⋮⋮</span>
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <input type="text" name="raplsaich_settings[preset_questions][label][]"
                                                    value="<?php echo esc_attr($row['label'] ?? ''); ?>"
                                                    maxlength="40"
                                                    placeholder="<?php esc_attr_e('e.g. Pricing', 'rapls-ai-chatbot'); ?>"
                                                    class="regular-text"
                                                    style="width: 100%;">
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <textarea name="raplsaich_settings[preset_questions][question][]"
                                                    rows="2"
                                                    maxlength="200"
                                                    placeholder="<?php esc_attr_e('e.g. Could you tell me about the pricing plans?', 'rapls-ai-chatbot'); ?>"
                                                    class="large-text"
                                                    style="width: 100%; resize: vertical; min-height: 52px;"><?php echo esc_textarea($row['question'] ?? ''); ?></textarea>
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <textarea name="raplsaich_settings[preset_questions][fixed_response][]"
                                                    rows="2"
                                                    maxlength="1000"
                                                    placeholder="<?php esc_attr_e('Leave empty to use AI. Fill in to bypass AI with this text.', 'rapls-ai-chatbot'); ?>"
                                                    class="large-text"
                                                    style="width: 100%; resize: vertical; min-height: 52px;"><?php echo esc_textarea($row['fixed_response'] ?? ''); ?></textarea>
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <button type="button" class="button button-small raplsaich-presets-remove" aria-label="<?php esc_attr_e('Remove this row', 'rapls-ai-chatbot'); ?>">&times;</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p style="margin-top: 8px;">
                                <button type="button" class="button" id="raplsaich-presets-add">
                                    + <?php esc_html_e('Add a preset', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                            <p style="margin-top: 12px;">
                                <label>
                                    <input type="checkbox" name="raplsaich_settings[preset_questions_persistent]" value="1"
                                        <?php checked($settings['preset_questions_persistent'] ?? false); ?>>
                                    <?php esc_html_e('Also show preset buttons under every bot reply (not just the welcome message)', 'rapls-ai-chatbot'); ?>
                                </label>
                                <span class="description" style="display:block;margin-left:24px;color:#646970;">
                                    <?php esc_html_e('When on, the same preset chips reappear after each AI response — handy for navigation-style bots where visitors often jump between common topics. When off, the chips show only once after the welcome message.', 'rapls-ai-chatbot'); ?>
                                </span>
                            </p>
                            <p style="margin-top: 12px;">
                                <label>
                                    <input type="checkbox" name="raplsaich_settings[preset_questions_typing_placeholder]" value="1"
                                        <?php checked($settings['preset_questions_typing_placeholder'] ?? false); ?>>
                                    <?php esc_html_e('Type the preset questions into the empty message box, one after another', 'rapls-ai-chatbot'); ?>
                                </label>
                                <span class="description" style="display:block;margin-left:24px;color:#646970;">
                                    <?php esc_html_e('Shows visitors what they can ask before they start typing. The animation pauses while the visitor is typing. Visitors who have reduced motion turned on see the first question without animation.', 'rapls-ai-chatbot'); ?>
                                </span>
                            </p>
                            <script>
                            (function() {
                                var maxRows = 10;
                                var body = document.getElementById('raplsaich-presets-body');
                                var dragHandleHtml = '<span class="raplsaich-presets-drag-handle" draggable="true" title="<?php echo esc_js(__('Drag to reorder', 'rapls-ai-chatbot')); ?>" aria-label="<?php echo esc_js(__('Drag to reorder', 'rapls-ai-chatbot')); ?>" style="cursor: grab; user-select: none; color: #999; font-size: 18px; line-height: 1; display: inline-block; padding: 6px 4px;">⋮⋮</span>';

                                document.getElementById('raplsaich-presets-add').addEventListener('click', function() {
                                    if (body.querySelectorAll('.raplsaich-presets-row').length >= maxRows) {
                                        return;
                                    }
                                    var tr = document.createElement('tr');
                                    tr.className = 'raplsaich-presets-row';
                                    tr.setAttribute('draggable', 'false');
                                    tr.innerHTML =
                                        '<td class="raplsaich-presets-drag-cell" style="padding: 2px 4px; vertical-align: middle; text-align: center; width: 28px;">' + dragHandleHtml + '</td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><input type="text" name="raplsaich_settings[preset_questions][label][]" maxlength="40" class="regular-text" style="width: 100%;"></td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><textarea name="raplsaich_settings[preset_questions][question][]" rows="2" maxlength="200" class="large-text" style="width: 100%; resize: vertical; min-height: 52px;"></textarea></td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><textarea name="raplsaich_settings[preset_questions][fixed_response][]" rows="2" maxlength="1000" class="large-text" style="width: 100%; resize: vertical; min-height: 52px;"></textarea></td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><button type="button" class="button button-small raplsaich-presets-remove">&times;</button></td>';
                                    body.appendChild(tr);
                                });
                                body.addEventListener('click', function(e) {
                                    if (!e.target.classList.contains('raplsaich-presets-remove')) return;
                                    var rows = this.querySelectorAll('.raplsaich-presets-row');
                                    if (rows.length <= 1) {
                                        // Keep one empty row visible.
                                        var fields = e.target.closest('tr').querySelectorAll('input, textarea');
                                        fields.forEach(function(f) { f.value = ''; });
                                        return;
                                    }
                                    e.target.closest('tr').remove();
                                });

                                // Drag-to-reorder. Only the handle is draggable
                                // (so dragging text inside an input stays as
                                // text selection, not a row drag). On drag
                                // start we mark the parent tr as the drag
                                // source; on dragover we figure out whether
                                // to drop above or below the hovered row,
                                // then move the source on drop.
                                var dragSrcRow = null;
                                body.addEventListener('dragstart', function(e) {
                                    var handle = e.target.closest && e.target.closest('.raplsaich-presets-drag-handle');
                                    if (!handle) { e.preventDefault(); return; }
                                    dragSrcRow = handle.closest('tr.raplsaich-presets-row');
                                    if (!dragSrcRow) return;
                                    dragSrcRow.classList.add('is-dragging');
                                    if (e.dataTransfer) {
                                        e.dataTransfer.effectAllowed = 'move';
                                        // Some browsers won't start the drag without a payload.
                                        try { e.dataTransfer.setData('text/plain', 'preset-row'); } catch (_) {}
                                    }
                                });
                                body.addEventListener('dragend', function() {
                                    if (dragSrcRow) dragSrcRow.classList.remove('is-dragging');
                                    body.querySelectorAll('.is-drop-above, .is-drop-below').forEach(function(r) {
                                        r.classList.remove('is-drop-above');
                                        r.classList.remove('is-drop-below');
                                    });
                                    dragSrcRow = null;
                                });
                                body.addEventListener('dragover', function(e) {
                                    if (!dragSrcRow) return;
                                    var target = e.target.closest && e.target.closest('tr.raplsaich-presets-row');
                                    if (!target || target === dragSrcRow) return;
                                    e.preventDefault();
                                    if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
                                    var rect = target.getBoundingClientRect();
                                    var above = (e.clientY - rect.top) < (rect.height / 2);
                                    body.querySelectorAll('.is-drop-above, .is-drop-below').forEach(function(r) {
                                        r.classList.remove('is-drop-above');
                                        r.classList.remove('is-drop-below');
                                    });
                                    target.classList.add(above ? 'is-drop-above' : 'is-drop-below');
                                });
                                body.addEventListener('drop', function(e) {
                                    if (!dragSrcRow) return;
                                    var target = e.target.closest && e.target.closest('tr.raplsaich-presets-row');
                                    if (!target || target === dragSrcRow) return;
                                    e.preventDefault();
                                    var rect = target.getBoundingClientRect();
                                    var above = (e.clientY - rect.top) < (rect.height / 2);
                                    if (above) {
                                        target.parentNode.insertBefore(dragSrcRow, target);
                                    } else if (target.nextSibling) {
                                        target.parentNode.insertBefore(dragSrcRow, target.nextSibling);
                                    } else {
                                        target.parentNode.appendChild(dragSrcRow);
                                    }
                                });
                            })();
                            </script>
                            <style>
                                .raplsaich-presets-row.is-dragging { opacity: 0.4; }
                                .raplsaich-presets-row.is-drop-above td { box-shadow: inset 0 2px 0 #2271b1; }
                                .raplsaich-presets-row.is-drop-below td { box-shadow: inset 0 -2px 0 #2271b1; }
                                .raplsaich-presets-drag-handle:active { cursor: grabbing; }
                            </style>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Glossary (Proper Nouns)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[glossary_enabled]" value="1"
                                    <?php checked($settings['glossary_enabled'] ?? false); ?>>
                                <?php esc_html_e('Protect listed terms from translation or rewording', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Useful for product names, service names, brand names, and words that take on a different meaning when translated. The AI is instructed to keep these terms verbatim. Optionally provide per-language replacements in the Notes field.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <?php
                            $glossary_rows = $settings['glossary'] ?? [];
                            if (empty($glossary_rows)) {
                                $glossary_rows = [['term' => '', 'notes' => '']];
                            }
                            ?>
                            <table class="raplsaich-glossary-table" style="margin-top: 10px; border-collapse: collapse; width: 100%;">
                                <thead>
                                    <tr>
                                        <th style="text-align: left; padding: 4px 8px; font-weight: 600; width: 220px;"><?php esc_html_e('Term (kept verbatim)', 'rapls-ai-chatbot'); ?></th>
                                        <th style="text-align: left; padding: 4px 8px; font-weight: 600;">
                                            <?php esc_html_e('Notes (optional)', 'rapls-ai-chatbot'); ?>
                                            <span class="description" style="display:block;font-weight:400;font-size:11px;color:#646970;">
                                                <?php esc_html_e('e.g. "Always render as Staff Perks in English, 员工福利 in Chinese"', 'rapls-ai-chatbot'); ?>
                                            </span>
                                        </th>
                                        <th style="width: 32px;"></th>
                                    </tr>
                                </thead>
                                <tbody id="raplsaich-glossary-body">
                                    <?php foreach ($glossary_rows as $row): ?>
                                        <tr class="raplsaich-glossary-row">
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <input type="text" name="raplsaich_settings[glossary][term][]"
                                                    value="<?php echo esc_attr($row['term'] ?? ''); ?>"
                                                    maxlength="100"
                                                    placeholder="<?php esc_attr_e('e.g. Rapls Works', 'rapls-ai-chatbot'); ?>"
                                                    class="regular-text"
                                                    style="width: 100%;">
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <input type="text" name="raplsaich_settings[glossary][notes][]"
                                                    value="<?php echo esc_attr($row['notes'] ?? ''); ?>"
                                                    maxlength="300"
                                                    placeholder="<?php esc_attr_e('Leave empty to keep verbatim in every language', 'rapls-ai-chatbot'); ?>"
                                                    class="large-text"
                                                    style="width: 100%;">
                                            </td>
                                            <td style="padding: 2px 8px; vertical-align: top;">
                                                <button type="button" class="button button-small raplsaich-glossary-remove" aria-label="<?php esc_attr_e('Remove this row', 'rapls-ai-chatbot'); ?>">&times;</button>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                            <p style="margin-top: 8px;">
                                <button type="button" class="button" id="raplsaich-glossary-add">
                                    + <?php esc_html_e('Add a term', 'rapls-ai-chatbot'); ?>
                                </button>
                                <span class="description" style="margin-left:8px;"><?php esc_html_e('Up to 50 terms.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <script>
                            (function() {
                                var maxRows = 50;
                                document.getElementById('raplsaich-glossary-add').addEventListener('click', function() {
                                    var body = document.getElementById('raplsaich-glossary-body');
                                    if (body.querySelectorAll('.raplsaich-glossary-row').length >= maxRows) {
                                        return;
                                    }
                                    var tr = document.createElement('tr');
                                    tr.className = 'raplsaich-glossary-row';
                                    tr.innerHTML =
                                        '<td style="padding: 2px 8px; vertical-align: top;"><input type="text" name="raplsaich_settings[glossary][term][]" maxlength="100" class="regular-text" style="width: 100%;"></td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><input type="text" name="raplsaich_settings[glossary][notes][]" maxlength="300" class="large-text" style="width: 100%;"></td>' +
                                        '<td style="padding: 2px 8px; vertical-align: top;"><button type="button" class="button button-small raplsaich-glossary-remove">&times;</button></td>';
                                    body.appendChild(tr);
                                });
                                document.getElementById('raplsaich-glossary-body').addEventListener('click', function(e) {
                                    if (!e.target.classList.contains('raplsaich-glossary-remove')) return;
                                    var rows = this.querySelectorAll('.raplsaich-glossary-row');
                                    if (rows.length <= 1) {
                                        var fields = e.target.closest('tr').querySelectorAll('input');
                                        fields.forEach(function(f) { f.value = ''; });
                                        return;
                                    }
                                    e.target.closest('tr').remove();
                                });
                            })();
                            </script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('API Quota Error Message', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="text" name="raplsaich_settings[quota_error_message]"
                                   id="raplsaich_quota_error_message"
                                   value="<?php echo esc_attr($settings['quota_error_message'] ?? 'The AI assistant has reached its usage limit for now. Please try again later, or contact us and we\'ll be happy to help.'); ?>"
                                   class="large-text">
                            <p class="description"><?php esc_html_e('Message displayed when the API quota is exceeded or billing issue occurs.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_quota_error_message" data-default="The AI assistant has reached its usage limit for now. Please try again later, or contact us and we&#039;ll be happy to help.">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Max Tokens', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="number" name="raplsaich_settings[max_tokens]" id="raplsaich_max_tokens"
                                   value="<?php echo esc_attr($settings['max_tokens'] ?? 1000); ?>"
                                   min="100" max="16384" class="small-text">
                            <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_max_tokens" data-default="1000">
                                <?php esc_html_e('Reset', 'rapls-ai-chatbot'); ?>
                            </button>
                            <?php
                            $gpt5_info = RAPLSAICH_OpenAI_Provider::get_gpt5_effective_tokens((int) ($settings['max_tokens'] ?? 1000));
                            ?>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: 1: multiplier value, 2: effective token limit */
                                    esc_html__('For GPT-5 and reasoning models, this value is automatically multiplied (current filter value: x%1$d, approximate effective limit: %2$s tokens, recommended: x2-4) to account for internal reasoning tokens. Higher multipliers improve response completeness but increase API costs. Adjust via the raplsaich_gpt5_token_multiplier filter. The actual value may differ if the filter is context-dependent.', 'rapls-ai-chatbot'),
                                    (int) $gpt5_info['multiplier'],
                                    esc_html(number_format_i18n($gpt5_info['tokens']))
                                );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Temperature', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="number" name="raplsaich_settings[temperature]" id="raplsaich_temperature"
                                   value="<?php echo esc_attr($settings['temperature'] ?? 0.7); ?>"
                                   min="0" max="2" step="0.1" class="small-text">
                            <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_temperature" data-default="0.7">
                                <?php esc_html_e('Reset', 'rapls-ai-chatbot'); ?>
                            </button>
                            <p class="description"><?php esc_html_e('Closer to 0 is more deterministic, closer to 2 is more random.', 'rapls-ai-chatbot'); ?></p>
                            <?php
                            // Warning is rendered server-side (with `hidden`)
                            // and toggled by JS based on the live input value,
                            // so it works for both saved and freshly-typed values.
                            $temp_initial_over = ((float) ($settings['temperature'] ?? 0.7)) > 1.0;
                            ?>
                            <p class="description raplsaich-temperature-warning"
                               id="raplsaich-temperature-warning"
                               style="color: #d63638; margin-top: 4px;<?php echo $temp_initial_over ? '' : ' display: none;'; ?>">
                                <strong><?php esc_html_e('Warning:', 'rapls-ai-chatbot'); ?></strong>
                                <?php esc_html_e('Values above 1.0 often produce broken or multilingual gibberish output because the token probability distribution flattens. Recommended range is 0.0 – 1.0; use 0.2 for deterministic, 0.9 for creative.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <script>
                            (function () {
                                var input = document.getElementById('raplsaich_temperature');
                                var warn  = document.getElementById('raplsaich-temperature-warning');
                                if (!input || !warn) { return; }
                                function syncWarning() {
                                    var v = parseFloat(input.value);
                                    warn.style.display = (!isNaN(v) && v > 1.0) ? '' : 'none';
                                }
                                input.addEventListener('input', syncWarning);
                                input.addEventListener('change', syncWarning);
                                syncWarning();
                            })();
                            </script>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Web Search', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[web_search_enabled]" value="1"
                                    <?php checked(!empty($settings['web_search_enabled'])); ?>>
                                <?php esc_html_e('Enable Web Search', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('When the knowledge base does not contain a sufficient answer, the AI will automatically search the web in real time.', 'rapls-ai-chatbot'); ?></p>
                            <p class="description"><strong><?php esc_html_e('Note: Additional charges may apply depending on the provider.', 'rapls-ai-chatbot'); ?></strong></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Grounded Answers Only', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[grounding_strict_enabled]" value="1"
                                    <?php checked(!empty($settings['grounding_strict_enabled'])); ?>>
                                <?php esc_html_e('Only answer from this site\'s content; otherwise say it was not found', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('When on, if the knowledge base and site learning have no content relevant to the question, the bot replies that it could not find the information instead of answering from the model\'s general knowledge. This reduces hallucination. (Ignored when Web Search is on, or for bots with no knowledge base.)', 'rapls-ai-chatbot'); ?>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="raplsaich_grounding_min_score">
                                    <?php esc_html_e('Relevance threshold (vector search)', 'rapls-ai-chatbot'); ?>:
                                </label>
                                <input type="number" id="raplsaich_grounding_min_score"
                                       name="raplsaich_settings[grounding_min_score]"
                                       min="0" max="1" step="0.05" style="width:80px;"
                                       value="<?php echo esc_attr((string) ($settings['grounding_min_score'] ?? 0.2)); ?>">
                                <span class="description" style="display:inline;"><?php esc_html_e('0–1. Higher = stricter. Used when Vector Embedding (RAG) is enabled.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="raplsaich_grounding_fallback_message">
                                    <?php esc_html_e('"Not found" message', 'rapls-ai-chatbot'); ?>:
                                </label><br>
                                <textarea id="raplsaich_grounding_fallback_message"
                                          name="raplsaich_settings[grounding_fallback_message]"
                                          rows="2" class="large-text"
                                          placeholder="<?php esc_attr_e('Sorry, I could not find information about that on this site.', 'rapls-ai-chatbot'); ?>"><?php echo esc_textarea($settings['grounding_fallback_message'] ?? ''); ?></textarea>
                            </p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 30px 0;">

                <h3>
                    <label>
                        <input type="checkbox" id="raplsaich_advanced_context_toggle" class="raplsaich-advanced-toggle" data-target="raplsaich-advanced-context-section">
                        <?php esc_html_e('Context Prompts (Advanced)', 'rapls-ai-chatbot'); ?>
                    </label>
                </h3>
                <p class="description"><?php esc_html_e('These prompts are appended to the system prompt when knowledge base or site learning data is used. Use {context} as a placeholder for the actual content.', 'rapls-ai-chatbot'); ?></p>

                <div id="raplsaich-advanced-context-section" class="raplsaich-advanced-section raplsaich-advanced-disabled">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Knowledge Base (Exact Match)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_exact_match = "=== STRICT INSTRUCTIONS ===\nAn EXACT MATCH has been found for the user's question.\nYou MUST:\n1. Use ONLY the Answer provided below\n2. DO NOT add any information not in this Answer\n3. DO NOT combine with other sources\n4. Respond naturally using this Answer's content\n\n=== ANSWER TO USE ===\n{context}\n=== END ===";
                            ?>
                            <textarea name="raplsaich_settings[knowledge_exact_prompt]" id="raplsaich_knowledge_exact_prompt" rows="8" class="large-text"><?php
                                echo esc_textarea($settings['knowledge_exact_prompt'] ?? $default_exact_match);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Prompt used when an exact Q&A match is found in the knowledge base.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_knowledge_exact_prompt" data-default="<?php echo esc_attr($default_exact_match); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Knowledge Base (Q&A Format)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_qa_prompt = "=== CRITICAL INSTRUCTIONS ===\nBelow is a FAQ database. When the user asks a question:\n1. FIRST, look for [BEST MATCH] - this is the most relevant Q&A for the user's question\n2. If [BEST MATCH] exists, use that Answer to respond\n3. If no [BEST MATCH], find the Question that matches or is similar to the user's question\n4. Return the corresponding Answer from the FAQ\n5. DO NOT make up answers - ONLY use the information provided below\n\nIMPORTANT: The Answer after [BEST MATCH] is your primary response source.\n\n=== FAQ DATABASE ===\n{context}\n=== END FAQ DATABASE ===";
                            ?>
                            <textarea name="raplsaich_settings[knowledge_qa_prompt]" id="raplsaich_knowledge_qa_prompt" rows="10" class="large-text"><?php
                                echo esc_textarea($settings['knowledge_qa_prompt'] ?? $default_qa_prompt);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Prompt used when Q&A format knowledge is found (but not exact match).', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_knowledge_qa_prompt" data-default="<?php echo esc_attr($default_qa_prompt); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Site Learning Context', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_site_prompt = "[IMPORTANT: Reference Information]\nBelow is reference information from this site's knowledge base. You MUST use this as the primary source when answering.\n- Search the ENTIRE reference information thoroughly before concluding that no relevant data exists.\n- The user's wording may differ from the reference text (e.g. \"料金プラン\" vs \"料金体系\", \"price\" vs \"pricing\"). Match by MEANING, not exact keywords.\n- If ANY part of the reference information is relevant to the user's question, use it to answer.\n- Only say you don't have the information if, after careful review, absolutely nothing in the reference is related.\n\n{context}";
                            ?>
                            <textarea name="raplsaich_settings[site_context_prompt]" id="raplsaich_site_context_prompt" rows="6" class="large-text"><?php
                                echo esc_textarea($settings['site_context_prompt'] ?? $default_site_prompt);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Prompt used when site learning content is provided as context.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_site_context_prompt" data-default="<?php echo esc_attr($default_site_prompt); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                </table>
                </div><!-- /.raplsaich-advanced-context-section -->

                <hr style="margin: 30px 0;">

                <h3>
                    <label>
                        <input type="checkbox" id="raplsaich_advanced_feature_toggle" class="raplsaich-advanced-toggle" data-target="raplsaich-advanced-feature-section">
                        <?php esc_html_e('Feature Prompts (Advanced)', 'rapls-ai-chatbot'); ?>
                    </label>
                </h3>
                <p class="description"><?php esc_html_e('These prompts control how AI behaves for specific features.', 'rapls-ai-chatbot'); ?></p>

                <div id="raplsaich-advanced-feature-section" class="raplsaich-advanced-section raplsaich-advanced-disabled">
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Regenerate Response Instruction', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_regenerate_prompt = '[REGENERATION REQUEST #{variation_number}]: The user wants a DIFFERENT answer. FORBIDDEN: Do not start with "{forbidden_start}". {style}. Create a completely new response with different wording. IMPORTANT: Do NOT use headings, labels, or section markers like【】or brackets. Write in natural flowing paragraphs. Complete all sentences fully.';
                            ?>
                            <textarea name="raplsaich_settings[regenerate_prompt]" id="raplsaich_regenerate_prompt" rows="4" class="large-text"><?php
                                echo esc_textarea($settings['regenerate_prompt'] ?? $default_regenerate_prompt);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Instruction appended when user requests response regeneration.', 'rapls-ai-chatbot'); ?></p>
                            <details style="margin-top: 6px;">
                                <summary style="cursor: pointer; color: #2271b1; font-size: 13px;"><?php esc_html_e('Available placeholders', 'rapls-ai-chatbot'); ?></summary>
                                <ul style="margin: 6px 0 0 16px; font-size: 13px; color: #646970;">
                                    <li><code>{variation_number}</code> — <?php esc_html_e('A random number (1-1000) inserted each time to force the AI to generate a unique response.', 'rapls-ai-chatbot'); ?></li>
                                    <li><code>{forbidden_start}</code> — <?php esc_html_e('The first 50 characters of the previous response. The AI is instructed not to begin with the same text.', 'rapls-ai-chatbot'); ?></li>
                                    <li><code>{style}</code> — <?php esc_html_e('A randomly selected style instruction (e.g. "Use a casual tone", "Explain from a different angle") to vary the response.', 'rapls-ai-chatbot'); ?></li>
                                </ul>
                            </details>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_regenerate_prompt" data-default="<?php echo esc_attr($default_regenerate_prompt); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Feedback Learning: Good Examples', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_feedback_good = "[LEARNING FROM USER FEEDBACK - GOOD EXAMPLES]\nThe following responses received positive feedback. Use these as examples of good responses:";
                            ?>
                            <textarea name="raplsaich_settings[feedback_good_header]" id="raplsaich_feedback_good_header" rows="3" class="large-text"><?php
                                echo esc_textarea($settings['feedback_good_header'] ?? $default_feedback_good);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Header text prepended to positive feedback examples sent to AI.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_feedback_good_header" data-default="<?php echo esc_attr($default_feedback_good); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Feedback Learning: Bad Examples', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_feedback_bad = "[LEARNING FROM USER FEEDBACK - AVOID THESE PATTERNS]\nThe following responses received negative feedback. AVOID responding in similar ways:";
                            ?>
                            <textarea name="raplsaich_settings[feedback_bad_header]" id="raplsaich_feedback_bad_header" rows="3" class="large-text"><?php
                                echo esc_textarea($settings['feedback_bad_header'] ?? $default_feedback_bad);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Header text prepended to negative feedback examples sent to AI.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_feedback_bad_header" data-default="<?php echo esc_attr($default_feedback_bad); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Conversation Summary Prompt', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $default_summary_prompt = 'Please summarize the following conversation in 2-3 sentences, highlighting the main topics discussed and any conclusions reached:';
                            ?>
                            <textarea name="raplsaich_settings[summary_prompt]" id="raplsaich_summary_prompt" rows="3" class="large-text"><?php
                                echo esc_textarea($settings['summary_prompt'] ?? $default_summary_prompt);
                            ?></textarea>
                            <p class="description"><?php esc_html_e('Prompt used to generate conversation summaries.', 'rapls-ai-chatbot'); ?></p>
                            <p>
                                <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_summary_prompt" data-default="<?php echo esc_attr($default_summary_prompt); ?>">
                                    <?php esc_html_e('Reset to default', 'rapls-ai-chatbot'); ?>
                                </button>
                            </p>
                        </td>
                    </tr>
                </table>
                </div><!-- /.raplsaich-advanced-feature-section -->
            </div>

            <!-- Display Settings -->
            <div id="tab-display" class="tab-content">
                <div class="raplsaich-tab-header">
                    <h2><?php esc_html_e('Display Settings', 'rapls-ai-chatbot'); ?></h2>
                    <button type="button" class="raplsaich-reset-tab-btn" data-tab="tab-display">
                        <span class="dashicons dashicons-image-rotate"></span>
                        <?php esc_html_e('Reset to Default', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Widget Theme', 'rapls-ai-chatbot'); ?>
                            <span class="raplsaich-tooltip" data-tooltip="<?php esc_attr_e('Select the appearance theme for the chat widget. Pro version offers more refined design themes.', 'rapls-ai-chatbot'); ?>">?</span>
                        </th>
                        <td>
                            <?php
                            $current_theme = $settings['widget_theme'] ?? 'default';
                            $free_themes = [
                                'default' => __('Default', 'rapls-ai-chatbot'),
                                'simple' => __('Simple', 'rapls-ai-chatbot'),
                                'classic' => __('Classic', 'rapls-ai-chatbot'),
                                'light' => __('Light', 'rapls-ai-chatbot'),
                                'minimal' => __('Minimal', 'rapls-ai-chatbot'),
                                'flat' => __('Flat', 'rapls-ai-chatbot'),
                            ];
                            $pro_themes = [
                                'modern' => __('Modern', 'rapls-ai-chatbot'),
                                'gradient' => __('Gradient', 'rapls-ai-chatbot'),
                                'dark' => __('Dark', 'rapls-ai-chatbot'),
                                'glass' => __('Glass', 'rapls-ai-chatbot'),
                                'rounded' => __('Rounded', 'rapls-ai-chatbot'),
                                'ocean' => __('Ocean', 'rapls-ai-chatbot'),
                                'sunset' => __('Sunset', 'rapls-ai-chatbot'),
                                'forest' => __('Forest', 'rapls-ai-chatbot'),
                                'neon' => __('Neon', 'rapls-ai-chatbot'),
                                'elegant' => __('Elegant', 'rapls-ai-chatbot'),
                            ];
                            ?>
                            <div class="raplsaich-theme-selector">
                                <p class="raplsaich-theme-group-label"><?php esc_html_e('Free Themes', 'rapls-ai-chatbot'); ?></p>
                                <div class="raplsaich-theme-options">
                                    <?php foreach ($free_themes as $theme_key => $theme_name): ?>
                                        <label class="raplsaich-theme-option <?php echo esc_attr($current_theme === $theme_key ? 'selected' : ''); ?>">
                                            <input type="radio" name="raplsaich_settings[widget_theme]" value="<?php echo esc_attr($theme_key); ?>"
                                                <?php checked($current_theme, $theme_key); ?>>
                                            <span class="raplsaich-theme-preview raplsaich-theme-preview-<?php echo esc_attr($theme_key); ?>"></span>
                                            <span class="raplsaich-theme-name"><?php echo esc_html($theme_name); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>

                                <?php if ($is_pro_active): ?>
                                <p class="raplsaich-theme-group-label"><?php esc_html_e('Pro Themes', 'rapls-ai-chatbot'); ?></p>
                                <div class="raplsaich-theme-options">
                                    <?php foreach ($pro_themes as $theme_key => $theme_name): ?>
                                        <label class="raplsaich-theme-option <?php echo esc_attr($current_theme === $theme_key ? 'selected' : ''); ?>">
                                            <input type="radio" name="raplsaich_settings[widget_theme]" value="<?php echo esc_attr($theme_key); ?>"
                                                <?php checked($current_theme, $theme_key); ?>>
                                            <span class="raplsaich-theme-preview raplsaich-theme-preview-<?php echo esc_attr($theme_key); ?>"></span>
                                            <span class="raplsaich-theme-name"><?php echo esc_html($theme_name); ?></span>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                                <?php else: ?>
                                <p class="raplsaich-theme-group-label"><?php esc_html_e('Pro Themes', 'rapls-ai-chatbot'); ?> <span class="raplsaich-pro-badge-small">PRO</span></p>
                                <p class="description">
                                    <?php esc_html_e('10 additional themes available:', 'rapls-ai-chatbot'); ?>
                                    <?php echo esc_html(implode(', ', $pro_themes)); ?>
                                </p>
                                <p class="description">
                                    <a href="<?php echo esc_url(raplsaich_utm_url(raplsaich_pro_url(), 'settings', 'themes')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Upgrade to Pro to unlock all themes', 'rapls-ai-chatbot'); ?></a>
                                </p>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Badge Position', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php $badge_position = $settings['badge_position'] ?? 'bottom-right'; ?>
                            <div class="raplsaich-badge-position-selector">
                                <div class="raplsaich-badge-position-grid">
                                    <label class="raplsaich-badge-pos-option<?php echo esc_attr($badge_position === 'top-left' ? ' active' : ''); ?>">
                                        <input type="radio" name="raplsaich_settings[badge_position]" value="top-left" <?php checked($badge_position, 'top-left'); ?>>
                                        <span class="raplsaich-badge-pos-box">
                                            <span class="raplsaich-badge-pos-dot" style="top: 4px; left: 4px;"></span>
                                        </span>
                                        <span class="raplsaich-badge-pos-label"><?php esc_html_e('Top Left', 'rapls-ai-chatbot'); ?></span>
                                    </label>
                                    <label class="raplsaich-badge-pos-option<?php echo esc_attr($badge_position === 'top-right' ? ' active' : ''); ?>">
                                        <input type="radio" name="raplsaich_settings[badge_position]" value="top-right" <?php checked($badge_position, 'top-right'); ?>>
                                        <span class="raplsaich-badge-pos-box">
                                            <span class="raplsaich-badge-pos-dot" style="top: 4px; right: 4px;"></span>
                                        </span>
                                        <span class="raplsaich-badge-pos-label"><?php esc_html_e('Top Right', 'rapls-ai-chatbot'); ?></span>
                                    </label>
                                    <label class="raplsaich-badge-pos-option<?php echo esc_attr($badge_position === 'bottom-left' ? ' active' : ''); ?>">
                                        <input type="radio" name="raplsaich_settings[badge_position]" value="bottom-left" <?php checked($badge_position, 'bottom-left'); ?>>
                                        <span class="raplsaich-badge-pos-box">
                                            <span class="raplsaich-badge-pos-dot" style="bottom: 4px; left: 4px;"></span>
                                        </span>
                                        <span class="raplsaich-badge-pos-label"><?php esc_html_e('Bottom Left', 'rapls-ai-chatbot'); ?></span>
                                    </label>
                                    <label class="raplsaich-badge-pos-option<?php echo esc_attr($badge_position === 'bottom-right' ? ' active' : ''); ?>">
                                        <input type="radio" name="raplsaich_settings[badge_position]" value="bottom-right" <?php checked($badge_position, 'bottom-right'); ?>>
                                        <span class="raplsaich-badge-pos-box">
                                            <span class="raplsaich-badge-pos-dot" style="bottom: 4px; right: 4px;"></span>
                                        </span>
                                        <span class="raplsaich-badge-pos-label"><?php esc_html_e('Bottom Right', 'rapls-ai-chatbot'); ?></span>
                                    </label>
                                </div>
                                <div class="raplsaich-badge-margin-group" style="margin-top: 12px;">
                                    <span class="raplsaich-badge-margin-label"><strong><?php esc_html_e('Desktop', 'rapls-ai-chatbot'); ?></strong> <?php esc_html_e('Margin', 'rapls-ai-chatbot'); ?>:</span>
                                    <label id="raplsaich_margin_h_wrap">
                                        <span id="raplsaich_margin_h_label"><?php echo esc_html(in_array($badge_position, ['bottom-left', 'top-left']) ? __('Left:', 'rapls-ai-chatbot') : __('Right:', 'rapls-ai-chatbot')); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_margin_right]" id="raplsaich_badge_margin_right"
                                               value="<?php echo esc_attr($settings['badge_margin_right'] ?? 20); ?>"
                                               min="0" max="200" style="width: 70px;"> px
                                    </label>
                                    <label id="raplsaich_margin_v_wrap">
                                        <span id="raplsaich_margin_v_label"><?php echo esc_html(in_array($badge_position, ['top-right', 'top-left']) ? __('Top:', 'rapls-ai-chatbot') : __('Bottom:', 'rapls-ai-chatbot')); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_margin_bottom]" id="raplsaich_badge_margin_bottom"
                                               value="<?php echo esc_attr($settings['badge_margin_bottom'] ?? 20); ?>"
                                               min="0" max="200" style="width: 70px;"> px
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Size:', 'rapls-ai-chatbot'); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_size]" id="raplsaich_badge_size"
                                               value="<?php echo esc_attr($settings['badge_size'] ?? 60); ?>"
                                               min="30" max="120" style="width: 70px;"> px
                                    </label>
                                </div>
                                <div class="raplsaich-badge-margin-group" style="margin-top: 8px;">
                                    <span class="raplsaich-badge-margin-label"><strong><?php esc_html_e('Mobile', 'rapls-ai-chatbot'); ?></strong> <?php esc_html_e('Margin', 'rapls-ai-chatbot'); ?>:</span>
                                    <label>
                                        <span><?php echo esc_html(in_array($badge_position, ['bottom-left', 'top-left']) ? __('Left:', 'rapls-ai-chatbot') : __('Right:', 'rapls-ai-chatbot')); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_margin_right_mobile]" id="raplsaich_badge_margin_right_mobile"
                                               value="<?php echo esc_attr($settings['badge_margin_right_mobile'] ?? 20); ?>"
                                               min="0" max="200" style="width: 70px;"> px
                                    </label>
                                    <label>
                                        <span><?php echo esc_html(in_array($badge_position, ['top-right', 'top-left']) ? __('Top:', 'rapls-ai-chatbot') : __('Bottom:', 'rapls-ai-chatbot')); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_margin_bottom_mobile]" id="raplsaich_badge_margin_bottom_mobile"
                                               value="<?php echo esc_attr($settings['badge_margin_bottom_mobile'] ?? 20); ?>"
                                               min="0" max="200" style="width: 70px;"> px
                                    </label>
                                    <label>
                                        <span><?php esc_html_e('Size:', 'rapls-ai-chatbot'); ?></span>
                                        <input type="number" name="raplsaich_settings[badge_size_mobile]" id="raplsaich_badge_size_mobile"
                                               value="<?php echo esc_attr($settings['badge_size_mobile'] ?? ($settings['badge_size'] ?? 60)); ?>"
                                               min="30" max="120" style="width: 70px;"> px
                                    </label>
                                    <button type="button" class="button button-small" onclick="jQuery('#raplsaich_badge_margin_right,#raplsaich_badge_margin_bottom,#raplsaich_badge_margin_right_mobile,#raplsaich_badge_margin_bottom_mobile').val(20); jQuery('#raplsaich_badge_size,#raplsaich_badge_size_mobile').val(60); return false;">
                                        <?php esc_html_e('Reset', 'rapls-ai-chatbot'); ?>
                                    </button>
                                </div>
                            </div>
                            <!-- Badge position styles loaded via wp_enqueue_style('raplsaich-badge-position') -->
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Badge Label', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="text" name="raplsaich_settings[badge_label]" id="raplsaich_badge_label"
                                   value="<?php echo esc_attr($settings['badge_label'] ?? ''); ?>"
                                   maxlength="40" class="regular-text"
                                   placeholder="<?php esc_attr_e('e.g. Contact us here', 'rapls-ai-chatbot'); ?>">
                            <p class="description">
                                <?php esc_html_e('Optional text shown beside the badge icon, so first-time visitors know what the button does. Leave empty to show only the icon. Hidden on mobile to save space.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Badge Icon', 'rapls-ai-chatbot'); ?>
                            <?php if (!$is_pro_active): ?><span class="raplsaich-pro-badge-small">PRO</span><?php endif; ?>
                        </th>
                        <td>
                            <?php
                            $badge_pro_settings = raplsaich_get_ext_settings($settings);
                            $badge_icon_type = $badge_pro_settings['badge_icon_type'] ?? 'default';
                            $badge_icon_preset = $badge_pro_settings['badge_icon_preset'] ?? '';
                            $badge_icon_image = $badge_pro_settings['badge_icon_image'] ?? '';
                            $badge_icon_emoji = $badge_pro_settings['badge_icon_emoji'] ?? '';
                            ?>
                            <div class="raplsaich-badge-icon-preview" style="display: flex; align-items: center; gap: 15px;">
                                <div style="width: 60px; height: 60px; border-radius: 50%; background: <?php echo esc_attr($settings['primary_color'] ?? '#007bff'); ?>; display: flex; align-items: center; justify-content: center; color: #fff; box-shadow: 0 4px 12px rgba(0,0,0,0.15); flex-shrink: 0; cursor: pointer;">
                                    <?php if ($badge_icon_type === 'preset' && !empty($badge_icon_preset)) : ?>
                                        <?php
                                        // Force SVG to 28x28 by adding width/height attributes
                                        $preview_svg = raplsaich_get_badge_preset_svg($badge_icon_preset);
                                        $preview_svg = str_replace('<svg ', '<svg width="28" height="28" ', $preview_svg);
                                        $svg_tags = raplsaich_get_svg_allowed_tags();
                                        $svg_tags['svg']['width'] = true;
                                        $svg_tags['svg']['height'] = true;
                                        echo wp_kses($preview_svg, $svg_tags);
                                        ?>
                                    <?php elseif ($badge_icon_type === 'image' && !empty($badge_icon_image)) : ?>
                                        <img src="<?php echo esc_url($badge_icon_image); ?>" alt="" style="width: 100%; height: 100%; border-radius: 50%; object-fit: cover;">
                                    <?php elseif ($badge_icon_type === 'emoji' && !empty($badge_icon_emoji)) : ?>
                                        <span style="font-size: 28px; line-height: 1;"><?php echo esc_html($badge_icon_emoji); ?></span>
                                    <?php else : ?>
                                        <svg width="28" height="28" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H6l-2 2V4h16v12z"/><circle cx="8" cy="10" r="1.5"/><circle cx="12" cy="10" r="1.5"/><circle cx="16" cy="10" r="1.5"/></svg>
                                    <?php endif; ?>
                                </div>
                                <div>
                                    <?php if ($is_pro_active) : ?>
                                        <span class="description"><span class="raplsaich-pro-menu-badge raplsaich-pro-badge-active" style="font-size: 10px; padding: 1px 5px; vertical-align: middle;">PRO</span> <?php esc_html_e('Configured in Pro Settings > Badge Icon tab.', 'rapls-ai-chatbot'); ?></span>
                                    <?php else : ?>
                                        <span class="description">
                                            <span class="dashicons dashicons-star-filled" style="font-size: 14px; width: 14px; height: 14px; vertical-align: text-bottom; color: #667eea;"></span>
                                            <a href="<?php echo esc_url(raplsaich_utm_url(raplsaich_pro_url(), 'settings', 'badge-icon')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Upgrade to Pro to customize the badge icon with presets, images, or emoji.', 'rapls-ai-chatbot'); ?></a>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Primary Color', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="text" name="raplsaich_settings[primary_color]" id="raplsaich_primary_color"
                                   value="<?php echo esc_attr($settings['primary_color'] ?? '#007bff'); ?>"
                                   class="raplsaich-color-field" data-default-color="#007bff">
                            <button type="button" class="button button-small raplsaich-reset-field" data-target="raplsaich_primary_color" data-default="#007bff">
                                <?php esc_html_e('Reset', 'rapls-ai-chatbot'); ?>
                            </button>
                            <p class="description"><?php esc_html_e('This color is automatically set when you select a theme.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Dark Mode', 'rapls-ai-chatbot'); ?>
                            <?php if (!$is_pro_active): ?><span class="raplsaich-pro-badge-small">PRO</span><?php endif; ?>
                            <span class="raplsaich-tooltip" data-tooltip="<?php esc_attr_e('When dark mode is enabled, the chat widget displays in dark colors regardless of the selected theme.', 'rapls-ai-chatbot'); ?>">?</span>
                        </th>
                        <td>
                            <?php if ($is_pro_active): ?>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[dark_mode]" value="1"
                                    <?php checked($settings['dark_mode'] ?? false); ?>>
                                <?php esc_html_e('Enable dark mode for the chatbot', 'rapls-ai-chatbot'); ?>
                            </label>
                            <?php else: ?>
                            <p class="description">
                                <span class="dashicons dashicons-star-filled" style="color: #667eea; vertical-align: text-bottom;"></span>
                                <a href="<?php echo esc_url(raplsaich_utm_url(raplsaich_pro_url(), 'settings', 'dark-mode')); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Upgrade to Pro to enable dark mode for the chatbot.', 'rapls-ai-chatbot'); ?></a>
                            </p>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Mobile Display', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[show_on_mobile]" value="1"
                                    <?php checked($settings['show_on_mobile'] ?? true); ?>>
                                <?php esc_html_e('Show on mobile devices', 'rapls-ai-chatbot'); ?>
                            </label>
                            <br>
                            <label style="margin-top: 8px; display: inline-block;">
                                <input type="checkbox" name="raplsaich_settings[ios_keyboard_fix]" value="1"
                                    <?php checked($settings['ios_keyboard_fix'] ?? false); ?>>
                                <?php esc_html_e('iOS Safari keyboard fix', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Keeps the close button visible when the on-screen keyboard is open on iPhone Safari. Uses the VisualViewport API. Disable if it conflicts with your theme.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <?php $mobile_input_position = $settings['mobile_input_position'] ?? 'bottom'; ?>
                            <p style="margin-top: 12px;">
                                <label for="raplsaich_mobile_input_position"><?php esc_html_e('Message box position on phones', 'rapls-ai-chatbot'); ?></label><br>
                                <select id="raplsaich_mobile_input_position" name="raplsaich_settings[mobile_input_position]">
                                    <option value="bottom" <?php selected($mobile_input_position, 'bottom'); ?>><?php esc_html_e('Bottom', 'rapls-ai-chatbot'); ?></option>
                                    <option value="bottom_avoid" <?php selected($mobile_input_position, 'bottom_avoid'); ?>><?php esc_html_e('Bottom, clear of the keyboard buttons', 'rapls-ai-chatbot'); ?></option>
                                    <option value="top" <?php selected($mobile_input_position, 'top'); ?>><?php esc_html_e('Top, under the header', 'rapls-ai-chatbot'); ?></option>
                                </select>
                            </p>
                            <p class="description">
                                <?php esc_html_e('Applies when the chat fills the screen (480px wide or less). On iPhone, the buttons that float above the keyboard can cover the message box. "Bottom, clear of the keyboard buttons" adds space under the message box while the keyboard is open and turns on the keyboard fix above. "Top" moves the message box under the header, away from the keyboard.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Markdown Rendering', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[markdown_enabled]" value="1"
                                    <?php checked($settings['markdown_enabled'] ?? true); ?>>
                                <?php
                                /* translators: Markdown is a text formatting syntax used in AI responses */
                                esc_html_e('Enable Markdown rendering in bot messages', 'rapls-ai-chatbot');
                                ?>
                            </label>
                            <p class="description"><?php esc_html_e('Render bold, italic, code blocks, lists, and headings in AI responses.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Link Open Behavior', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php $link_target = $settings['link_target'] ?? '_blank'; ?>
                            <label style="margin-right:16px;">
                                <input type="radio" name="raplsaich_settings[link_target]" value="_blank"
                                    <?php checked($link_target, '_blank'); ?>>
                                <?php esc_html_e('Open in new window/tab', 'rapls-ai-chatbot'); ?>
                            </label>
                            <label>
                                <input type="radio" name="raplsaich_settings[link_target]" value="_self"
                                    <?php checked($link_target, '_self'); ?>>
                                <?php esc_html_e('Open in the same window', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Controls how links inside chat responses (knowledge base sources, web sources, content cards, action buttons, product cards, etc.) are opened.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Page Type Display', 'rapls-ai-chatbot'); ?>
                            <span class="raplsaich-tooltip" data-tooltip="<?php esc_attr_e('Select page types where the chatbot is displayed. Unchecking a type hides the chatbot on those pages.', 'rapls-ai-chatbot'); ?>">?</span>
                        </th>
                        <td>
                            <fieldset>
                                <label style="display: block; margin-bottom: 6px;">
                                    <input type="checkbox" name="raplsaich_settings[badge_show_on_home]" value="1"
                                        <?php checked($settings['badge_show_on_home'] ?? true); ?>>
                                    <?php esc_html_e('Homepage / Front Page', 'rapls-ai-chatbot'); ?>
                                </label>
                                <label style="display: block; margin-bottom: 6px;">
                                    <input type="checkbox" name="raplsaich_settings[badge_show_on_posts]" value="1"
                                        <?php checked($settings['badge_show_on_posts'] ?? true); ?>>
                                    <?php esc_html_e('Single Posts', 'rapls-ai-chatbot'); ?>
                                </label>
                                <label style="display: block; margin-bottom: 6px;">
                                    <input type="checkbox" name="raplsaich_settings[badge_show_on_pages]" value="1"
                                        <?php checked($settings['badge_show_on_pages'] ?? true); ?>>
                                    <?php esc_html_e('Pages', 'rapls-ai-chatbot'); ?>
                                </label>
                                <label style="display: block; margin-bottom: 6px;">
                                    <input type="checkbox" name="raplsaich_settings[badge_show_on_archives]" value="1"
                                        <?php checked($settings['badge_show_on_archives'] ?? true); ?>>
                                    <?php esc_html_e('Archives (Category, Tag, Date, Author)', 'rapls-ai-chatbot'); ?>
                                </label>
                                <label style="display: block; margin-bottom: 6px;">
                                    <input type="checkbox" name="raplsaich_settings[badge_show_on_other]" value="1"
                                        <?php checked($settings['badge_show_on_other'] ?? true); ?>>
                                    <?php esc_html_e('Other pages (products and other content types, attachments, 404)', 'rapls-ai-chatbot'); ?>
                                </label>
                            </fieldset>
                            <p class="description"><?php esc_html_e('Uncheck to hide the chatbot on specific page types. Note: Include IDs below will override these settings.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Include Only (IDs)', 'rapls-ai-chatbot'); ?>
                            <span class="raplsaich-tooltip" data-tooltip="<?php esc_attr_e('Enter IDs to show the chatbot only on those pages/posts. When empty, page type settings are used.', 'rapls-ai-chatbot'); ?>">?</span>
                        </th>
                        <td>
                            <input type="text" name="raplsaich_settings[badge_include_ids]"
                                   value="<?php echo esc_attr($settings['badge_include_ids'] ?? ''); ?>"
                                   class="regular-text" placeholder="<?php esc_attr_e('e.g. 10, 25, 142', 'rapls-ai-chatbot'); ?>">
                            <p class="description"><?php esc_html_e('Comma-separated post/page IDs. If set, the chatbot will ONLY be displayed on these pages (overrides page type settings above).', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Exclude (IDs)', 'rapls-ai-chatbot'); ?>
                            <span class="raplsaich-tooltip" data-tooltip="<?php esc_attr_e('The chatbot will be hidden on pages/posts with the specified IDs.', 'rapls-ai-chatbot'); ?>">?</span>
                        </th>
                        <td>
                            <input type="text" name="raplsaich_settings[badge_exclude_ids]"
                                   value="<?php echo esc_attr($settings['badge_exclude_ids'] ?? ''); ?>"
                                   class="regular-text" placeholder="<?php esc_attr_e('e.g. 5, 30, 200', 'rapls-ai-chatbot'); ?>">
                            <p class="description"><?php esc_html_e('Comma-separated post/page IDs. The chatbot will NOT be displayed on these pages.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Page Exclusion', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $excluded_pages = $settings['excluded_pages'] ?? [];
                            $pages = get_pages(['post_status' => 'publish', 'sort_column' => 'post_title']);
                            ?>
                            <div class="raplsaich-page-exclusion">
                                <!-- Empty value to ensure the field is submitted even when no pages are selected -->
                                <input type="hidden" name="raplsaich_settings[excluded_pages_submitted]" value="1">
                                <select id="raplsaich-page-selector" style="min-width: 300px;">
                                    <option value=""><?php esc_html_e('-- Select page to exclude --', 'rapls-ai-chatbot'); ?></option>
                                    <?php foreach ($pages as $page): ?>
                                        <?php if (!in_array($page->ID, $excluded_pages, true)): ?>
                                            <option value="<?php echo esc_attr($page->ID); ?>"><?php echo esc_html($page->post_title); ?></option>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </select>
                                <button type="button" class="button" id="raplsaich-add-excluded-page"><?php esc_html_e('Add', 'rapls-ai-chatbot'); ?></button>

                                <div id="raplsaich-excluded-pages-list" style="margin-top: 15px;">
                                    <?php if (!empty($excluded_pages)): ?>
                                        <?php foreach ($excluded_pages as $page_id): ?>
                                            <?php $page_title = get_the_title($page_id); ?>
                                            <?php if ($page_title): ?>
                                                <div class="raplsaich-excluded-page-item" data-page-id="<?php echo esc_attr($page_id); ?>" style="display: inline-flex; align-items: center; background: #f0f0f1; border-radius: 4px; padding: 5px 10px; margin: 3px 5px 3px 0;">
                                                    <span><?php echo esc_html($page_title); ?></span>
                                                    <input type="hidden" name="raplsaich_settings[excluded_pages][]" value="<?php echo esc_attr($page_id); ?>">
                                                    <button type="button" class="raplsaich-remove-excluded-page" style="background: none; border: none; cursor: pointer; color: #a00; margin-left: 8px; font-size: 16px;">&times;</button>
                                                </div>
                                            <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <p class="description"><?php esc_html_e('Select specific pages to hide the chatbot (dropdown-based). For posts, use Exclude IDs above.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 20px 0;">
                <h3><?php esc_html_e('Cross-Site Embed', 'rapls-ai-chatbot'); ?></h3>
                <p class="description" style="margin-bottom: 15px;">
                    <?php esc_html_e('Use the code below to display this chatbot on external sites. Paste it before the closing </body> tag.', 'rapls-ai-chatbot'); ?>
                </p>
                <?php
                $embed_site_url = esc_url(home_url());
                $embed_plugin_url = esc_url(RAPLSAICH_PLUGIN_URL . 'assets/js/embed-loader.js');
                $embed_primary_color = esc_attr($settings['primary_color'] ?? '#007bff');
                // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- embed snippet for external sites, not enqueued here
                $embed_script_code = '<script src="' . $embed_plugin_url . '"' . "\n"
                    . '        data-site="' . $embed_site_url . '"' . "\n"
                    . '        data-color="' . $embed_primary_color . '"' . "\n"
                    . '        data-position="right"' . "\n"
                    . '        async></script>';
                $embed_iframe_code = '<iframe src="' . $embed_site_url . '/?raplsaich_embed=1"' . "\n"
                    . '        style="width:400px;height:600px;border:none;border-radius:12px;box-shadow:0 4px 12px rgba(0,0,0,.15)"' . "\n"
                    . '        allow="clipboard-write"' . "\n"
                    . '        title="Chat"></iframe>';
                ?>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Script Embed (Recommended)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <div style="position:relative;">
                                <textarea id="raplsaich-embed-script-code" class="large-text code" rows="5" readonly onclick="this.select()"><?php echo esc_textarea($embed_script_code); ?></textarea>
                                <button type="button" class="button button-small raplsaich-copy-embed" data-target="raplsaich-embed-script-code" style="margin-top:5px;">
                                    <?php esc_html_e('Copy', 'rapls-ai-chatbot'); ?>
                                </button>
                            </div>
                            <p class="description"><?php esc_html_e('Displays a floating chat badge. Click to open the chat window.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Iframe Embed', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <div style="position:relative;">
                                <textarea id="raplsaich-embed-iframe-code" class="large-text code" rows="4" readonly onclick="this.select()"><?php echo esc_textarea($embed_iframe_code); ?></textarea>
                                <button type="button" class="button button-small raplsaich-copy-embed" data-target="raplsaich-embed-iframe-code" style="margin-top:5px;">
                                    <?php esc_html_e('Copy', 'rapls-ai-chatbot'); ?>
                                </button>
                            </div>
                            <p class="description"><?php esc_html_e('Embeds the chat directly in the page at the specified size.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Security Settings -->
            <div id="tab-security" class="tab-content">
                <div class="raplsaich-tab-header">
                    <h2><?php esc_html_e('Security Settings', 'rapls-ai-chatbot'); ?></h2>
                    <button type="button" class="raplsaich-reset-tab-btn" data-tab="tab-security">
                        <span class="dashicons dashicons-image-rotate"></span>
                        <?php esc_html_e('Reset to Default', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>

                <h3><?php esc_html_e('reCAPTCHA', 'rapls-ai-chatbot'); ?></h3>
                <p class="description">
                    <?php esc_html_e('Use Google reCAPTCHA v3 to prevent spam.', 'rapls-ai-chatbot'); ?>
                    <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Get keys from Google reCAPTCHA Admin Console', 'rapls-ai-chatbot'); ?></a>
                </p>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Enable reCAPTCHA', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[recaptcha_enabled]" value="1"
                                    <?php checked($settings['recaptcha_enabled'] ?? false); ?>>
                                <?php esc_html_e('Protect with reCAPTCHA v3', 'rapls-ai-chatbot'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Site Key', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="text" name="raplsaich_settings[recaptcha_site_key]"
                                   value="<?php echo esc_attr($settings['recaptcha_site_key'] ?? ''); ?>"
                                   class="regular-text" autocomplete="off">
                            <p class="description"><?php esc_html_e('reCAPTCHA v3 site key', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Secret Key', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="password" name="raplsaich_settings[recaptcha_secret_key]"
                                   value=""
                                   class="regular-text" autocomplete="off"
                                   placeholder="<?php echo esc_attr(!empty($settings['recaptcha_secret_key']) ? '••••••••' : ''); ?>">
                            <p class="description">
                                <?php esc_html_e('reCAPTCHA v3 secret key', 'rapls-ai-chatbot'); ?>
                                <?php if (!empty($settings['recaptcha_secret_key'])): ?>
                                    <span style="color: #46b450;">&#10003; <?php esc_html_e('Key saved (encrypted). Leave empty to keep current key.', 'rapls-ai-chatbot'); ?></span>
                                <?php endif; ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Score Threshold', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="number" name="raplsaich_settings[recaptcha_threshold]"
                                   value="<?php echo esc_attr($settings['recaptcha_threshold'] ?? 0.5); ?>"
                                   min="0.1" max="1" step="0.1" class="small-text">
                            <p class="description"><?php esc_html_e('0.1-1.0 (default: 0.5). Requests below this score will be blocked.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Use Existing reCAPTCHA', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[recaptcha_use_existing]" value="1"
                                    <?php checked($settings['recaptcha_use_existing'] ?? false); ?>>
                                <?php esc_html_e('Use existing reCAPTCHA on the page', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('If another plugin (e.g., Contact Form 7) loads reCAPTCHA, avoid loading the script twice.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Load reCAPTCHA', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[recaptcha_lazy]" value="1"
                                    <?php checked($settings['recaptcha_lazy'] ?? false); ?>>
                                <?php esc_html_e('Only when the chat is opened', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Google\'s reCAPTCHA script (about 700 KB on mobile) is then loaded when a visitor opens the chat or clicks into its input, not on every page load, so pages where nobody chats stay lighter. The first message waits a moment for it. reCAPTCHA v3 scores visitors partly from how they used the page before the check, so scores can be a little less accurate. Not used with "Use existing reCAPTCHA on the page".', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 30px 0;">

                <h3><?php esc_html_e('Access Control', 'rapls-ai-chatbot'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Consent Strict Mode', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[consent_strict_mode]" value="1"
                                    <?php checked($settings['consent_strict_mode'] ?? false); ?>>
                                <?php esc_html_e('Require WP Consent API for localStorage and conversion tracking (GDPR strict)', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('When enabled, user ID persistence (localStorage) and conversion tracking are disabled unless a consent management plugin (WP Consent API) is active and the user has granted consent. When disabled, these features work as usual regardless of consent status.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <div class="notice notice-warning inline" style="margin: 8px 0; padding: 4px 12px;">
                                <p><?php esc_html_e('Note: When strict mode is ON and no Consent API plugin is installed, window size memory, session persistence, and conversion tracking will be disabled. The chatbot itself will still work normally.', 'rapls-ai-chatbot'); ?></p>
                            </div>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Rate Limit', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                                <div>
                                    <input type="number" name="raplsaich_settings[rate_limit]"
                                           value="<?php echo esc_attr($settings['rate_limit'] ?? 20); ?>"
                                           min="0" class="small-text">
                                    <span><?php esc_html_e('requests', 'rapls-ai-chatbot'); ?></span>
                                </div>
                                <span>/</span>
                                <div>
                                    <select name="raplsaich_settings[rate_limit_window]">
                                        <option value="60" <?php selected($settings['rate_limit_window'] ?? 3600, 60); ?>><?php esc_html_e('1 minute', 'rapls-ai-chatbot'); ?></option>
                                        <option value="300" <?php selected($settings['rate_limit_window'] ?? 3600, 300); ?>><?php esc_html_e('5 minutes', 'rapls-ai-chatbot'); ?></option>
                                        <option value="600" <?php selected($settings['rate_limit_window'] ?? 3600, 600); ?>><?php esc_html_e('10 minutes', 'rapls-ai-chatbot'); ?></option>
                                        <option value="1800" <?php selected($settings['rate_limit_window'] ?? 3600, 1800); ?>><?php esc_html_e('30 minutes', 'rapls-ai-chatbot'); ?></option>
                                        <option value="3600" <?php selected($settings['rate_limit_window'] ?? 3600, 3600); ?>><?php esc_html_e('1 hour', 'rapls-ai-chatbot'); ?></option>
                                        <option value="10800" <?php selected($settings['rate_limit_window'] ?? 3600, 10800); ?>><?php esc_html_e('3 hours', 'rapls-ai-chatbot'); ?></option>
                                        <option value="21600" <?php selected($settings['rate_limit_window'] ?? 3600, 21600); ?>><?php esc_html_e('6 hours', 'rapls-ai-chatbot'); ?></option>
                                        <option value="43200" <?php selected($settings['rate_limit_window'] ?? 3600, 43200); ?>><?php esc_html_e('12 hours', 'rapls-ai-chatbot'); ?></option>
                                        <option value="86400" <?php selected($settings['rate_limit_window'] ?? 3600, 86400); ?>><?php esc_html_e('1 day', 'rapls-ai-chatbot'); ?></option>
                                    </select>
                                </div>
                            </div>
                            <p class="description"><?php esc_html_e('Limit per IP address. Set requests to 0 for unlimited.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Usage Control', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[usage_enabled]" value="1"
                                    <?php checked(!empty($settings['usage_enabled'])); ?>>
                                <?php esc_html_e('Cap how much the chatbot can be used per visitor / user', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Protects your own API spend (BYOK) when the chatbot is open to guests or members. Counts are kept on your server. This is separate from the per-IP Rate Limit above: it caps total daily usage per visitor/user, not request frequency.', 'rapls-ai-chatbot'); ?>
                            </p>
                            <div style="margin-top:8px; display:flex; gap:18px; flex-wrap:wrap;">
                                <div>
                                    <label for="raplsaich_usage_guest_daily_limit"><?php esc_html_e('Guest limit (per day)', 'rapls-ai-chatbot'); ?></label><br>
                                    <input type="number" id="raplsaich_usage_guest_daily_limit" min="0" class="small-text"
                                           name="raplsaich_settings[usage_guest_daily_limit]"
                                           value="<?php echo esc_attr((string) ($settings['usage_guest_daily_limit'] ?? 0)); ?>">
                                    <span class="description" style="display:inline;"><?php esc_html_e('messages (0 = unlimited)', 'rapls-ai-chatbot'); ?></span>
                                </div>
                                <div>
                                    <label for="raplsaich_usage_user_daily_limit"><?php esc_html_e('Logged-in user limit (per day)', 'rapls-ai-chatbot'); ?></label><br>
                                    <input type="number" id="raplsaich_usage_user_daily_limit" min="0" class="small-text"
                                           name="raplsaich_settings[usage_user_daily_limit]"
                                           value="<?php echo esc_attr((string) ($settings['usage_user_daily_limit'] ?? 0)); ?>">
                                    <span class="description" style="display:inline;"><?php esc_html_e('messages (0 = unlimited)', 'rapls-ai-chatbot'); ?></span>
                                </div>
                            </div>
                            <p style="margin-top:10px;">
                                <label>
                                    <input type="checkbox" name="raplsaich_settings[usage_guest_ip_identify]" value="1"
                                        <?php checked(!isset($settings['usage_guest_ip_identify']) || !empty($settings['usage_guest_ip_identify'])); ?>>
                                    <?php esc_html_e('Identify guests by IP + session (more accurate). Uncheck for session-only (stricter privacy).', 'rapls-ai-chatbot'); ?>
                                </label>
                                <br>
                                <span class="description"><?php esc_html_e('The IP is never stored in plain text — only a salted hash is used to count usage. Guest usage rows are auto-deleted after the retention period below. Mention this in your privacy policy if you enable IP identification.', 'rapls-ai-chatbot'); ?></span>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="raplsaich_usage_retention_days"><?php esc_html_e('Usage data retention (days)', 'rapls-ai-chatbot'); ?></label>
                                <input type="number" id="raplsaich_usage_retention_days" min="1" class="small-text"
                                       name="raplsaich_settings[usage_retention_days]"
                                       value="<?php echo esc_attr((string) ($settings['usage_retention_days'] ?? 30)); ?>">
                            </p>
                            <p style="margin-top:8px;">
                                <label>
                                    <input type="checkbox" name="raplsaich_settings[usage_show_remaining]" value="1"
                                        <?php checked(!empty($settings['usage_show_remaining'])); ?>>
                                    <?php esc_html_e('Show the remaining allowance in the limit message (e.g. "Remaining: 3")', 'rapls-ai-chatbot'); ?>
                                </label>
                            </p>
                            <p style="margin-top:8px;">
                                <label for="raplsaich_usage_block_message"><?php esc_html_e('"Limit reached" message', 'rapls-ai-chatbot'); ?></label><br>
                                <textarea id="raplsaich_usage_block_message" name="raplsaich_settings[usage_block_message]"
                                          rows="2" class="large-text"
                                          placeholder="<?php esc_attr_e('The daily limit has been reached. Please try again later, or sign in.', 'rapls-ai-chatbot'); ?>"><?php echo esc_textarea($settings['usage_block_message'] ?? ''); ?></textarea>
                            </p>
                            <p style="margin-top:8px;">
                                <label>
                                    <input type="checkbox" name="raplsaich_settings[usage_block_message_allow_html]" value="1"
                                        <?php checked(!empty($settings['usage_block_message_allow_html'])); ?>>
                                    <?php esc_html_e('Allow a safe HTML subset in this message (links and basic emphasis)', 'rapls-ai-chatbot'); ?>
                                </label>
                                <span class="description" style="display:block;margin-top:4px;">
                                    <?php
                                    printf(
                                        /* translators: %s: list of allowed HTML tags */
                                        esc_html__('When enabled, you can use %s in this message. Example: Please <a href="/login">log in</a> or go <a href="/vip">VIP</a>. Everything else is removed.', 'rapls-ai-chatbot'),
                                        '<code>&lt;a href&gt;</code>, <code>&lt;br&gt;</code>, <code>&lt;strong&gt;</code>, <code>&lt;em&gt;</code>'
                                    );
                                    ?>
                                </span>
                            </p>
                            <p class="description"><?php esc_html_e('Role-based limits, per-user credits, and a usage dashboard are available in Pro.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Monthly Cost Guard', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[cost_guard_enabled]" value="1"
                                    <?php checked(!empty($settings['cost_guard_enabled'])); ?>>
                                <?php esc_html_e('Stop calling the AI when this month\'s estimated cost reaches a budget', 'rapls-ai-chatbot'); ?>
                            </label>
                            <div style="margin-top:8px;">
                                <label for="raplsaich_cost_guard_budget"><?php esc_html_e('Monthly budget (USD)', 'rapls-ai-chatbot'); ?></label>
                                <input type="number" id="raplsaich_cost_guard_budget" min="0" step="0.5" class="small-text"
                                       name="raplsaich_settings[cost_guard_monthly_budget]"
                                       value="<?php echo esc_attr((string) ($settings['cost_guard_monthly_budget'] ?? 10)); ?>">
                                <?php
                                if (class_exists('RAPLSAICH_Cost_Calculator')) {
                                    printf(
                                        /* translators: %s: formatted month-to-date estimated cost */
                                        '<span class="description" style="display:inline; margin-left:8px;">' . esc_html__('This month so far: %s', 'rapls-ai-chatbot') . '</span>',
                                        esc_html(RAPLSAICH_Cost_Calculator::format_cost(RAPLSAICH_Cost_Calculator::get_month_to_date_cost()))
                                    );
                                }
                                ?>
                            </div>
                            <p class="description">
                                <?php esc_html_e('When the estimated month-to-date API cost reaches the budget, the bot replies with a fixed message instead of calling the AI, and resumes automatically next month. Costs are estimates based on recorded token usage — set the budget below your provider\'s own hard limit.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Cloudflare Integration', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[trust_cloudflare_ip]" value="1"
                                    <?php checked($settings['trust_cloudflare_ip'] ?? false); ?>>
                                <?php esc_html_e('Trust Cloudflare CF-Connecting-IP header', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Enable only if your site is behind Cloudflare. Uses Cloudflare\'s header to detect the real visitor IP for rate limiting.', 'rapls-ai-chatbot'); ?></p>
                            <p class="description" style="color: #d63638;"><strong><?php esc_html_e('Security warning: Only enable this if ALL traffic to your server passes through Cloudflare. If your server is directly accessible (bypassing Cloudflare), attackers can forge this header to bypass rate limiting and IP blocking.', 'rapls-ai-chatbot'); ?></strong></p>

                            <div style="margin-top: 16px; padding-top: 12px; border-top: 1px solid #dcdcde;">
                            <label>
                                <input type="checkbox" name="raplsaich_settings[trust_proxy_ip]" value="1"
                                    <?php checked($settings['trust_proxy_ip'] ?? false); ?>>
                                <?php esc_html_e('Trust reverse proxy X-Forwarded-For header', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Enable if your site is behind a reverse proxy (Nginx, AWS ALB, etc.) that sets X-Forwarded-For. Uses the first public IP from the header for rate limiting.', 'rapls-ai-chatbot'); ?></p>
                            <p class="description" style="color: #d63638;"><strong><?php esc_html_e('Security warning: Only enable this if ALL traffic passes through your trusted proxy. Otherwise attackers can forge this header.', 'rapls-ai-chatbot'); ?></strong></p>
                            </div>

                            <details style="margin-top: 12px;">
                                <summary style="cursor: pointer; font-weight: 600; font-size: 13px; color: #2271b1;"><?php esc_html_e('Trusted proxy setup guide', 'rapls-ai-chatbot'); ?></summary>
                                <div style="margin-top: 8px; padding: 12px; background: #f6f7f7; border-radius: 4px; font-size: 13px; line-height: 1.8;">
                                    <?php echo wp_kses(
                                        '<p style="margin: 0 0 10px;"><strong>' . __('Setup checklist', 'rapls-ai-chatbot') . '</strong></p>'
                                        . '<ol style="margin: 0 0 12px 20px; padding: 0;">'
                                        . '<li>' . __('Confirm <code>REMOTE_ADDR</code> shows your proxy IP (not the visitor IP) before enabling', 'rapls-ai-chatbot') . '</li>'
                                        . '<li>' . __('For Cloudflare: enable "Trust Cloudflare" above (uses CF-Connecting-IP, no CIDR needed)', 'rapls-ai-chatbot') . '</li>'
                                        . '<li>' . __('For other proxies: add their IPs/CIDRs via the <code>raplsaich_trusted_proxies</code> filter', 'rapls-ai-chatbot') . '</li>'
                                        . '<li>' . __('Verify in Security Diagnostics below that client IPs are detected correctly', 'rapls-ai-chatbot') . '</li>'
                                        . '</ol>'
                                        . '<p style="margin: 0 0 10px;"><strong>' . __('Filter usage', 'rapls-ai-chatbot') . '</strong></p>'
                                        . '<p style="margin: 0 0 6px;">' . __('Add trusted proxy IPs or CIDR ranges via <code>raplsaich_trusted_proxies</code> filter:', 'rapls-ai-chatbot') . '</p>'
                                        . '<table style="font-size: 12px; border-collapse: collapse; margin: 0 0 12px;">'
                                        . '<tr><td style="padding: 2px 12px 2px 0; font-weight: 600;">Cloudflare</td><td style="padding: 2px 0;"><code>172.64.0.0/13, 104.16.0.0/13, 173.245.48.0/20</code> …</td></tr>'
                                        . '<tr><td style="padding: 2px 12px 2px 0; font-weight: 600;">AWS ALB</td><td style="padding: 2px 0;">' . __('Your VPC CIDR (e.g. <code>10.0.0.0/8</code>)', 'rapls-ai-chatbot') . '</td></tr>'
                                        . '</table>'
                                        . '<p style="margin: 0 0 6px; color: #d63638; font-weight: 600;">' . __('Note', 'rapls-ai-chatbot') . '</p>'
                                        . '<ul style="margin: 0 0 0 16px; padding: 0; color: #50575e;">'
                                        . '<li>' . __('Cloudflare IP ranges change periodically. Hardcoded CIDRs may become stale.', 'rapls-ai-chatbot') . '</li>'
                                        . '<li>' . __('If misconfigured, rate limiting applies to the proxy IP instead of real visitors.', 'rapls-ai-chatbot') . '</li>'
                                        . '</ul>',
                                        ['p' => ['style' => []], 'ol' => ['style' => []], 'ul' => ['style' => []], 'li' => [], 'strong' => [], 'code' => [], 'table' => ['style' => []], 'tr' => [], 'td' => ['style' => []]]
                                    ); ?>
                                </div>
                            </details>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('reCAPTCHA Failure Mode', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <select name="raplsaich_settings[recaptcha_fail_mode]">
                                <option value="open" <?php selected($settings['recaptcha_fail_mode'] ?? 'open', 'open'); ?>><?php esc_html_e('Fail-open (allow requests)', 'rapls-ai-chatbot'); ?></option>
                                <option value="closed" <?php selected($settings['recaptcha_fail_mode'] ?? 'open', 'closed'); ?>><?php esc_html_e('Fail-closed (block requests)', 'rapls-ai-chatbot'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Behavior when reCAPTCHA verification server is unreachable. Fail-open allows requests through (recommended for most sites). Fail-closed blocks requests for maximum security.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 30px 0;">

                <h2><?php esc_html_e('Security Diagnostics', 'rapls-ai-chatbot'); ?></h2>
                <p class="description"><?php esc_html_e('Current security configuration status (read-only).', 'rapls-ai-chatbot'); ?></p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Allowed Origin Hosts', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            // Use the same function as runtime to guarantee display matches actual checks.
                            $rest_controller = new RAPLSAICH_REST_Controller();
                            $diag_hosts = $rest_controller->get_allowed_origin_hosts();
                            ?>
                            <code><?php echo esc_html(implode(', ', $diag_hosts)); ?></code>
                            <?php if (empty($diag_hosts)) : ?>
                                <span style="color:#d63638;"><strong><?php esc_html_e('Warning: No allowed hosts detected. Origin/Referer checks will reject all requests.', 'rapls-ai-chatbot'); ?></strong></span>
                            <?php endif; ?>
                            <p class="description"><?php esc_html_e('These hostnames are accepted for Origin/Referer checks and reCAPTCHA hostname validation (same source as runtime). Custom hosts can be added via the raplsaich_allowed_origins filter.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Recent Bot Detections (past hour)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $bot_types = [
                                'honeypot_offl'  => __('Honeypot (Offline)', 'rapls-ai-chatbot'),
                                'timing_offl'    => __('Timing (Offline)', 'rapls-ai-chatbot'),
                                'future_ts_offl' => __('Future clock (Offline)', 'rapls-ai-chatbot'),
                                'honeypot_pub'   => __('Honeypot (Chat)', 'rapls-ai-chatbot'),
                                'timing_pub'     => __('Timing (Chat)', 'rapls-ai-chatbot'),
                                'future_ts_pub'  => __('Future clock (Chat)', 'rapls-ai-chatbot'),
                                'honeypot_lead'  => __('Honeypot (Lead)', 'rapls-ai-chatbot'),
                                'timing_lead'    => __('Timing (Lead)', 'rapls-ai-chatbot'),
                                'future_ts_lead' => __('Future clock (Lead)', 'rapls-ai-chatbot'),
                            ];
                            $has_detections = false;
                            $use_cache = wp_using_ext_object_cache();
                            foreach ($bot_types as $bkey => $blabel) {
                                $tkey = 'raplsaich_bot_drop_' . $bkey;
                                $bcount = $use_cache
                                    ? (int) wp_cache_get($tkey, 'raplsaich_bot')
                                    : (int) get_transient($tkey);
                                // future_ts counters are always exact; others are sampled 1-in-10
                                $is_future_ts = strpos($bkey, 'future_ts_') === 0;
                                $is_sampled = (!$use_cache && !$is_future_ts);
                                if ($is_sampled && $bcount > 0) {
                                    $bcount *= 10;
                                }
                                if ($bcount > 0) {
                                    $has_detections = true;
                                    $suffix = $is_sampled ? ' ' . esc_html__('(approx)', 'rapls-ai-chatbot') : '';
                                    echo '<span style="margin-right:16px;">' . esc_html($blabel) . ': <strong>' . esc_html($bcount) . '</strong>' . esc_html($suffix) . '</span>';
                                }
                            }
                            if (!$has_detections) {
                                echo '<em>' . esc_html__('No bot activity detected in the past hour.', 'rapls-ai-chatbot') . '</em>';
                            }
                            ?>
                            <p class="description"><?php esc_html_e('Requests blocked by bot detection in the past hour. "(approx)" = sampled 1-in-10, shown as estimated total (×10). "Future clock" values are exact when client IP is available, otherwise sampled. High numbers may indicate your forms are being targeted.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('XFF Truncated (past hour)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $xff_key = 'raplsaich_xff_truncated';
                            $xff_count = $use_cache
                                ? (int) wp_cache_get($xff_key, 'raplsaich_bot')
                                : (int) get_transient($xff_key);
                            if (!$use_cache && $xff_count > 0) {
                                $xff_count *= 10;
                            }
                            if ($xff_count > 0) {
                                echo '<strong>' . esc_html($xff_count) . '</strong>';
                            } else {
                                echo '<em>' . esc_html__('None in the past hour.', 'rapls-ai-chatbot') . '</em>';
                            }
                            ?>
                            <p class="description"><?php esc_html_e('Number of oversized X-Forwarded-For headers truncated (past hour). High numbers may indicate a CDN/proxy chain issue or an attack. Check your trusted proxy configuration.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('IP Detection', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $diag_settings = get_option('raplsaich_settings', []);
                            $remote_addr = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '—';
                            $xff = isset($_SERVER['HTTP_X_FORWARDED_FOR']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR'])) : '';
                            $cf_ip = isset($_SERVER['HTTP_CF_CONNECTING_IP']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_CF_CONNECTING_IP'])) : '';
                            $trust_cf = !empty($diag_settings['trust_cloudflare_ip']);
                            $trust_proxy = !empty($diag_settings['trust_proxy_ip']);
                            ?>
                            <table class="widefat striped" style="max-width:600px;">
                                <tr><td>REMOTE_ADDR</td><td><code><?php echo esc_html($remote_addr); ?></code></td></tr>
                                <?php if ($trust_cf) : ?>
                                <tr><td>CF-Connecting-IP</td><td><code><?php echo esc_html($cf_ip ?: '—'); ?></code>
                                    <?php if ($cf_ip) : ?><span style="color:green;">&#x2713;</span><?php else : ?><span style="color:#d63638;">&#x2717; <?php esc_html_e('Not present', 'rapls-ai-chatbot'); ?></span><?php endif; ?>
                                </td></tr>
                                <?php endif; ?>
                                <?php if ($trust_proxy) : ?>
                                <tr><td>X-Forwarded-For</td><td><code><?php echo esc_html($xff ?: '—'); ?></code>
                                    <?php if ($xff) : ?><span style="color:green;">&#x2713;</span><?php else : ?><span style="color:#999;"><?php esc_html_e('Not present (expected if accessing directly)', 'rapls-ai-chatbot'); ?></span><?php endif; ?>
                                </td></tr>
                                <tr><td><?php esc_html_e('Trusted Proxies', 'rapls-ai-chatbot'); ?></td><td>
                                    <?php
                                    $raw_proxies = (array) apply_filters('raplsaich_trusted_proxies', []);
                                    if (!empty($raw_proxies)) {
                                        echo '<code>' . esc_html(implode(', ', array_slice($raw_proxies, 0, 10))) . '</code>';
                                        if (count($raw_proxies) > 10) {
                                            echo ' (+' . (int) (count($raw_proxies) - 10) . ')';
                                        }
                                    } else {
                                        echo '<em>' . esc_html__('None configured (private/loopback IPs are always trusted)', 'rapls-ai-chatbot') . '</em>';
                                    }
                                    ?>
                                </td></tr>
                                <?php endif; ?>
                            </table>
                            <p class="description"><?php esc_html_e('Shows the IP headers visible in this admin request. Visitor requests may show different values depending on your proxy/CDN configuration.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Recent Admin Failures (past 24h)', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $diag_events = get_transient('raplsaich_diag_events');
                            if (is_array($diag_events) && !empty($diag_events)) {
                                $recent = array_reverse($diag_events);
                                echo '<ul style="margin:0;">';
                                foreach ($recent as $evt) {
                                    $time_ago = human_time_diff($evt['time'], time());
                                    echo '<li><code>' . esc_html($evt['code']) . '</code> — '
                                         . /* translators: %s: time difference */ sprintf(esc_html__('%s ago', 'rapls-ai-chatbot'), esc_html($time_ago))
                                         . '</li>';
                                }
                                echo '</ul>';
                            } else {
                                echo '<em>' . esc_html__('No recent failures recorded.', 'rapls-ai-chatbot') . '</em>';
                            }
                            ?>
                            <p class="description"><?php esc_html_e('Last 10 admin operation failure codes (no sensitive details). Helps diagnose API key testing, import, and other configuration issues.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Environment', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $env_items = [];
                            $env_items[] = 'PHP ' . PHP_VERSION;
                            $env_items[] = 'WP ' . get_bloginfo('version');
                            $env_items[] = wp_using_ext_object_cache()
                                ? __('Object cache: active', 'rapls-ai-chatbot')
                                : __('Object cache: not available (bot counters use DB sampling)', 'rapls-ai-chatbot');
                            if (!function_exists('dns_get_record')) {
                                $env_items[] = '<span style="color:#d63638;">' . esc_html__('dns_get_record: not available (IPv6 SSRF validation limited)', 'rapls-ai-chatbot') . '</span>';
                            }
                            echo wp_kses(implode(' &middot; ', $env_items), ['span' => ['style' => []]]);
                            ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Object Cache', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php if (wp_using_ext_object_cache()) : ?>
                                <?php
                                // Verify transients actually work (Redis/Memcached may be misconfigured)
                                $test_key = 'raplsaich_diag_oc_test';
                                set_transient($test_key, 'ok', 60);
                                $test_result = get_transient($test_key);
                                delete_transient($test_key);
                                if ($test_result === 'ok') :
                                ?>
                                    <span style="color:green;">&#x2713;</span> <?php esc_html_e('External object cache active, transient read/write verified.', 'rapls-ai-chatbot'); ?>
                                <?php else : ?>
                                    <span style="color:#d63638;">&#x2717;</span> <?php esc_html_e('External object cache detected but transient read/write test failed. Session rate limits and bot counters may not persist.', 'rapls-ai-chatbot'); ?>
                                <?php endif; ?>
                            <?php else : ?>
                                <span style="color:#999;">—</span> <?php esc_html_e('Not active (using database). Rate limits and bot counters use DB-backed transients.', 'rapls-ai-chatbot'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('reCAPTCHA Config', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $rc_enabled = !empty($diag_settings['recaptcha_enabled']);
                            $rc_site = trim($diag_settings['recaptcha_site_key'] ?? '');
                            $rc_secret = trim($diag_settings['recaptcha_secret_key'] ?? '');
                            if (!$rc_enabled) :
                            ?>
                                <span style="color:#999;">—</span> <?php esc_html_e('Disabled', 'rapls-ai-chatbot'); ?>
                            <?php elseif (!empty($rc_site) && !empty($rc_secret)) : ?>
                                <span style="color:green;">&#x2713;</span> <?php esc_html_e('Enabled — site key and secret key configured.', 'rapls-ai-chatbot'); ?>
                            <?php elseif (!empty($rc_site) && empty($rc_secret)) : ?>
                                <span style="color:#d63638;">&#x2717;</span> <?php esc_html_e('Site key is set but secret key is missing. reCAPTCHA verification will fail.', 'rapls-ai-chatbot'); ?>
                            <?php elseif (empty($rc_site) && !empty($rc_secret)) : ?>
                                <span style="color:#d63638;">&#x2717;</span> <?php esc_html_e('Secret key is set but site key is missing. reCAPTCHA widget will not load.', 'rapls-ai-chatbot'); ?>
                            <?php else : ?>
                                <span style="color:#d63638;">&#x2717;</span> <?php esc_html_e('Enabled but both keys are missing. reCAPTCHA will not function.', 'rapls-ai-chatbot'); ?>
                            <?php endif; ?>
                            <?php
                            // Warn if offline-message (Pro) is enabled but reCAPTCHA is not configured
                            $pro_settings = raplsaich_get_ext_settings($diag_settings);
                            $offline_enabled = !empty($pro_settings['offline_message_enabled']);
                            if ($offline_enabled && !$rc_enabled) :
                            ?>
                                <br><span style="color:#d63638;">&#x26A0;</span>
                                <strong><?php esc_html_e('Offline Messages will not work', 'rapls-ai-chatbot'); ?></strong>
                                — <?php esc_html_e('This feature requires reCAPTCHA. Visitors will see "form unavailable" until reCAPTCHA is enabled and configured above.', 'rapls-ai-chatbot'); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Plugin Tables', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            global $wpdb;
                            $missing_tables = [];
                            $check_failed = false;
                            foreach (raplsaich_table_suffixes() as $suffix) {
                                $full = $wpdb->prefix . $suffix;
                                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                                $result = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $full));
                                if (!empty($wpdb->last_error)) {
                                    $check_failed = true;
                                    break;
                                }
                                if (!$result) {
                                    $missing_tables[] = $suffix;
                                }
                            }
                            if ($check_failed) :
                            ?>
                                <span style="color:#dba617;">&#x26A0;</span>
                                <?php esc_html_e('Unable to verify tables (database permission issue). SHOW TABLES query failed — check that the database user has sufficient privileges.', 'rapls-ai-chatbot'); ?>
                                <br><small><?php esc_html_e('Check DB user privileges for SHOW TABLES, or ask your hosting provider about WAF rule exceptions for wp-admin requests.', 'rapls-ai-chatbot'); ?></small>
                                <?php
                                $support_info = sprintf(
                                    "Issue: SHOW TABLES LIKE query is blocked in wp-admin.\nURL: %s\nDate: %s\nPlugin: Rapls AI Chatbot v%s\nPHP: %s / WP: %s",
                                    esc_url(admin_url()),
                                    gmdate('Y-m-d H:i:s') . ' UTC',
                                    defined('RAPLSAICH_VERSION') ? RAPLSAICH_VERSION : '?',
                                    PHP_VERSION,
                                    get_bloginfo('version')
                                );
                                ?>
                                <br><button type="button" class="button button-small" id="raplsaich-copy-support" data-info="<?php echo esc_attr($support_info); ?>"><?php esc_html_e('Copy support info', 'rapls-ai-chatbot'); ?></button>
                                <span id="raplsaich-copy-status" style="margin-left:6px;display:none;"></span>
                                <textarea id="raplsaich-copy-fallback" class="raplsaich-supportinfo-fallback" style="display:none;width:100%;max-width:100%;margin-top:4px;box-sizing:border-box;font-size:12px;font-family:monospace;" rows="5" readonly></textarea>
                                <?php
                                wp_add_inline_script('raplsaich-admin', '(function(){' .
                                    'var b=document.getElementById("raplsaich-copy-support");if(!b)return;' .
                                    'b.addEventListener("click",function(){var info=b.dataset.info,' .
                                    's=document.getElementById("raplsaich-copy-status"),' .
                                    'f=document.getElementById("raplsaich-copy-fallback");' .
                                    'if(f.getAttribute("data-visible")==="1"){f.focus();f.select();return}' .
                                    'if(navigator.clipboard&&navigator.clipboard.writeText){' .
                                    'navigator.clipboard.writeText(info).then(function(){' .
                                    's.textContent=' . wp_json_encode(__('Copied!', 'rapls-ai-chatbot')) . ';' .
                                    's.style.color="green";s.style.display="inline";f.style.display="none";f.removeAttribute("data-visible")' .
                                    '}).catch(function(){' .
                                    'f.value=info;f.style.display="block";f.setAttribute("data-visible","1");f.focus();f.select();' .
                                    's.textContent=' . wp_json_encode(__('Copy failed — please select and copy manually.', 'rapls-ai-chatbot')) . ';' .
                                    's.style.color="#d63638";s.style.display="inline"' .
                                    '})}else{' .
                                    'f.value=info;f.style.display="block";f.setAttribute("data-visible","1");f.focus();f.select();' .
                                    's.textContent=' . wp_json_encode(__('Clipboard not available — please copy manually.', 'rapls-ai-chatbot')) . ';' .
                                    's.style.color="#d63638";s.style.display="inline"}})})();');
                                ?>
                            <?php elseif (empty($missing_tables)) : ?>
                                <span style="color:green;">&#x2713;</span> <?php echo esc_html(sprintf(
                                    /* translators: %d: number of tables */
                                    __('All %d tables exist.', 'rapls-ai-chatbot'),
                                    count(raplsaich_table_suffixes())
                                )); ?>
                            <?php else : ?>
                                <span style="color:#d63638;">&#x2717;</span>
                                <?php echo esc_html(sprintf(
                                    /* translators: %s: comma-separated list of missing table names */
                                    __('Missing tables: %s — analytics and features using these tables will return empty results. Try deactivating and reactivating the plugin.', 'rapls-ai-chatbot'),
                                    implode(', ', $missing_tables)
                                )); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('REST API', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <?php
                            $rest_url = get_rest_url(null, 'rapls-ai-chatbot/v1/message-limit');
                            $rest_args = [
                                'timeout'     => 5,
                                'redirection' => 0,
                                'user-agent'  => 'RAPLSAICH-Diagnostics/' . RAPLSAICH_VERSION,
                            ];
                            /** Allow insecure SSL for self-signed certs (default: false). */
                            if (apply_filters('raplsaich_diag_allow_insecure_ssl', false)) {
                                $rest_args['sslverify'] = false;
                            }
                            $rest_response = wp_remote_get($rest_url, $rest_args);
                            if (is_wp_error($rest_response)) :
                            ?>
                                <span style="color:#d63638;">&#x2717;</span>
                                <?php
                                /* translators: %s: error message */
                                echo esc_html(sprintf(__('REST API unreachable: %s. Chat functionality may not work.', 'rapls-ai-chatbot'), $rest_response->get_error_message()));
                                ?>
                            <?php else :
                                $code = wp_remote_retrieve_response_code($rest_response);
                                if ($code >= 200 && $code < 500) : ?>
                                    <span style="color:green;">&#x2713;</span> <?php esc_html_e('Reachable', 'rapls-ai-chatbot'); ?> <code><?php echo esc_html($code); ?></code>
                                <?php else : ?>
                                    <span style="color:#d63638;">&#x2717;</span> <?php esc_html_e('Unexpected response code:', 'rapls-ai-chatbot'); ?> <code><?php echo esc_html($code); ?></code>
                                <?php endif; ?>
                            <?php endif; ?>
                            <p class="description"><?php esc_html_e('Tests if the plugin REST API endpoint is reachable from the server. Some security plugins or .htaccess rules may block REST API access.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Compatibility Note', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <p class="description"><?php esc_html_e('If users cannot submit forms (offline messages, lead capture), check that your JS optimization plugin (e.g. Autoptimize, WP Rocket, LiteSpeed Cache) does not defer or exclude the chatbot scripts. Excluding the chatbot page from optimization usually resolves this.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>

            <!-- Data Management -->
            <div id="tab-data" class="tab-content">
                <div class="raplsaich-tab-header">
                    <h2><?php esc_html_e('Data Management', 'rapls-ai-chatbot'); ?></h2>
                    <button type="button" class="raplsaich-reset-tab-btn" data-tab="tab-data">
                        <span class="dashicons dashicons-image-rotate"></span>
                        <?php esc_html_e('Reset to Default', 'rapls-ai-chatbot'); ?>
                    </button>
                </div>

                <h3><?php esc_html_e('Conversation History', 'rapls-ai-chatbot'); ?></h3>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Save History', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[save_history]" value="1"
                                    <?php checked($settings['save_history'] ?? true); ?>>
                                <?php esc_html_e('Save conversation history', 'rapls-ai-chatbot'); ?>
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('History Retention', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="number" name="raplsaich_settings[retention_days]"
                                   value="<?php echo esc_attr($settings['retention_days'] ?? 90); ?>"
                                   min="0" max="3650" class="small-text"> <?php esc_html_e('days', 'rapls-ai-chatbot'); ?>
                            <p class="description"><?php esc_html_e('0 for unlimited retention', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Weekly Summary Email', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[weekly_summary_enabled]" value="1"
                                    <?php checked($settings['weekly_summary_enabled'] ?? false); ?>>
                                <?php esc_html_e('Email a weekly summary to the site admin', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php
                                printf(
                                    /* translators: %s: admin email address */
                                    esc_html__('Once a week: conversation count, AI replies, estimated cost, and recent visitor questions. Sent to %s.', 'rapls-ai-chatbot'),
                                    esc_html(get_option('admin_email'))
                                );
                                ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Visitor History Deletion', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[visitor_delete_enabled]" value="1"
                                    <?php checked($settings['visitor_delete_enabled'] ?? false); ?>>
                                <?php esc_html_e('Show a "Delete my chat history" button to visitors', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Lets each visitor permanently delete their own stored conversation from this site (privacy / GDPR friendly). Only shown when Save History is enabled.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Google Analytics 4 Events', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[ga4_events_enabled]" value="1"
                                    <?php checked($settings['ga4_events_enabled'] ?? false); ?>>
                                <?php esc_html_e('Send chatbot events to Google Analytics 4', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Fires raplsaich_chat_open, raplsaich_message_sent, and raplsaich_response_received events via gtag.js. Requires GA4 (gtag.js) to already be installed on your site — the plugin never loads it by itself.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Delete Data on Uninstall', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" name="raplsaich_settings[delete_data_on_uninstall]" value="1"
                                    <?php checked($settings['delete_data_on_uninstall'] ?? false); ?>>
                                <?php esc_html_e('Delete all conversation history, knowledge base, leads, and other plugin data when the plugin is uninstalled', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description" style="color: #d63638;">
                                <?php esc_html_e('Warning: This action is irreversible. If disabled, plugin settings will still be removed but database tables (conversations, knowledge base, leads) will be preserved.', 'rapls-ai-chatbot'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <hr style="margin: 30px 0;">

                <h3><?php esc_html_e('Import/Export Settings', 'rapls-ai-chatbot'); ?></h3>
                <p class="description"><?php esc_html_e('Export or import all settings as a JSON file.', 'rapls-ai-chatbot'); ?></p>

                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e('Export', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <button type="button" id="raplsaich-export-settings" class="button button-secondary">
                                <?php esc_html_e('Export Settings', 'rapls-ai-chatbot'); ?>
                            </button>
                            <label style="margin-left: 15px;">
                                <input type="checkbox" id="raplsaich-export-include-knowledge" checked>
                                <?php esc_html_e('Include knowledge data', 'rapls-ai-chatbot'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Download current settings as a JSON file.', 'rapls-ai-chatbot'); ?></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Import', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <input type="file" id="raplsaich-import-file" accept=".json">
                            <button type="button" id="raplsaich-import-settings" class="button button-secondary" style="margin-left: 10px;">
                                <?php esc_html_e('Import Settings', 'rapls-ai-chatbot'); ?>
                            </button>
                            <p class="description"><?php esc_html_e('Upload an exported JSON file to restore settings.', 'rapls-ai-chatbot'); ?></p>
                            <p id="raplsaich-import-status"></p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Reset Settings', 'rapls-ai-chatbot'); ?></th>
                        <td>
                            <button type="button" id="raplsaich-reset-settings" class="button button-secondary" style="color: #a00;">
                                <?php esc_html_e('Reset Settings', 'rapls-ai-chatbot'); ?>
                            </button>
                            <p class="description"><?php esc_html_e('Reset all settings to default values. API keys will also be deleted.', 'rapls-ai-chatbot'); ?></p>
                            <p id="raplsaich-reset-status"></p>
                        </td>
                    </tr>
                </table>
            </div>
        </div>

        <div id="raplsaich-global-submit">
            <?php submit_button(__('Save Settings', 'rapls-ai-chatbot')); ?>
        </div>
    </form>

    <?php
    // Time-limited promotion (Black Friday 2026). Outside the form and the
    // tabs, so it never nests in the form; draws nothing outside its window.
    RAPLSAICH_Promo_Notice::bf26()->render();
    ?>
</div>

<!-- Settings JS loaded via wp_enqueue_script("raplsaich-admin-settings") -->
