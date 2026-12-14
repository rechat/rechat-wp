<?php
// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}



/*******************************
 * Sanitization callbacks
 ******************************/
/**
 * Store ISO country codes uppercase (matches Rechat boundaries API).
 */
function rch_sanitize_boundary_country_option($input)
{
    $v = sanitize_text_field($input);
    if ($v === '') {
        return '';
    }
    return strtoupper($v);
}

function rch_sanitize_lead_channel($input)
{
    return sanitize_text_field($input);
}

function rch_sanitize_tags($input)
{
    if (!is_string($input)) {
        return '[]';
    }

    $tags = json_decode($input, true);
    if (!is_array($tags)) {
        return '[]';
    }

    $sanitized_tags = array_map('sanitize_text_field', $tags);
    return wp_json_encode($sanitized_tags);
}    // Sanitize function for JSON array (used for tags)
function rch_sanitize_json_array($input)
{
    // Decode the JSON string
    $decoded = json_decode($input, true);

    // If it's not valid JSON or not an array, return empty JSON array
    if (!is_array($decoded)) {
        return '[]';
    }

    // Sanitize each item and re-encode
    $sanitized = array_map('sanitize_text_field', $decoded);
    return wp_json_encode($sanitized);
}

/*******************************
 * Define the setting fields
 ******************************/
function rch_appearance_setting()
{
    // Primary color setting
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, '_rch_primary_color', [
        'type' => 'string',
        'sanitize_callback' => 'sanitize_hex_color',
        'default' => '#2271b1',
    ]);

    // Posts per page setting
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, '_rch_posts_per_page', [
        'type' => 'integer',
        'sanitize_callback' => 'absint',
        'default' => 10,
    ]);

    // Lead channel for listing page
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_lead_channels', [
        'type' => 'string',
        'sanitize_callback' => 'rch_sanitize_lead_channel',
        'default' => '',
    ]);

    // Lead channel for agent page
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_agents_lead_channels', [
        'type' => 'string',
        'sanitize_callback' => 'rch_sanitize_lead_channel',
        'default' => '',
    ]);

    // Tags for listing page
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_selected_tags', [
        'type' => 'string',
        'sanitize_callback' => 'rch_sanitize_json_array',
        'default' => '[]',
    ]);

    // Tags for agent page
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_agents_selected_tags', [
        'type' => 'string',
        'sanitize_callback' => 'rch_sanitize_json_array',
        'default' => '[]',
    ]);

    // Section for listing page lead capture
    add_settings_section(
        'rch_theme_appearance_setting',
        __('Listing Page Lead Capture', 'rechat-plugin'),
        null,
        'appearance_setting'
    );

    // Lead source field for listing page
    add_settings_field(
        'rch_lead_channels',
        __('Lead Source', 'rechat-plugin'),
        'rch_render_lead_capture_field',
        'appearance_setting',
        'rch_theme_appearance_setting',
        [
            'option_name' => 'rch_lead_channels',
            'field_type' => 'lead_channel',
        ]
    );

    // Tags field for listing page
    add_settings_field(
        'rch_select_tag',
        __('Tags', 'rechat-plugin'),
        'rch_render_lead_capture_field',
        'appearance_setting',
        'rch_theme_appearance_setting',
        [
            'option_name' => 'rch_selected_tags',
            'field_type' => 'tags',
            'select_id' => 'tag-select',
            'container_id' => 'selected-tags-container',
            'hidden_input_id' => 'rch_selected_tags_input',
        ]
    );

    // Section for agent page lead capture
    add_settings_section(
        'rch_agents_section',
        __('Agent Page Lead Capture', 'rechat-plugin'),
        null,
        'appearance_setting'
    );

    // Lead source field for agent page
    add_settings_field(
        'rch_agents_lead_channels',
        __('Lead Source', 'rechat-plugin'),
        'rch_render_lead_capture_field',
        'appearance_setting',
        'rch_agents_section',
        [
            'option_name' => 'rch_agents_lead_channels',
            'field_type' => 'lead_channel',
        ]
    );

    // Tags field for agent page
    add_settings_field(
        'rch_agents_select_tag',
        __('Tags', 'rechat-plugin'),
        'rch_render_lead_capture_field',
        'appearance_setting',
        'rch_agents_section',
        [
            'option_name' => 'rch_agents_selected_tags',
            'field_type' => 'tags',
            'select_id' => 'agent-tag-select',
            'container_id' => 'agent-selected-tags-container',
            'hidden_input_id' => 'rch_agents_selected_tags_input',
        ]
    );
}
add_action('admin_init', 'rch_appearance_setting');

/*******************************
 * Define the General settings fields
 ******************************/
function rch_general_setting()
{
    // Register listing display mode setting
    register_setting('general_settings', 'rch_listing_display_mode', array(
        'type' => 'string',
        'default' => 'combined',
        'sanitize_callback' => 'sanitize_text_field'
    ));

    register_setting('general_settings', 'rch_selected_country', array(
        'type' => 'string',
        'default' => '',
        'sanitize_callback' => 'rch_sanitize_boundary_country_option',
    ));

    register_setting('general_settings', 'rch_selected_state', array(
        'type' => 'string',
        'default' => '',
        'sanitize_callback' => 'sanitize_text_field',
    ));

    // Section for agent page listing display
    add_settings_section(
        'rch_agents_listing_display_section',
        __('Agent Page Listing Display', 'rechat-plugin'),
        'rch_render_agents_listing_display_description',
        'general_settings'
    );

    // Add radio buttons for listing display mode
    add_settings_field(
        'rch_listing_display_mode',
        __('Listing Display Mode', 'rechat-plugin'),
        'rch_render_listing_display_mode_field',
        'general_settings',
        'rch_agents_listing_display_section'
    );

    add_settings_section(
        'rch_country_state_section',
        __('Country & State', 'rechat-plugin'),
        'rch_render_country_state_section_description',
        'general_settings'
    );

    add_settings_field(
        'rch_selected_country',
        __('Country', 'rechat-plugin'),
        'rch_render_general_country_field',
        'general_settings',
        'rch_country_state_section'
    );

    add_settings_field(
        'rch_selected_state',
        __('State / Province', 'rechat-plugin'),
        'rch_render_general_state_field',
        'general_settings',
        'rch_country_state_section'
    );

    // ── Listing page: mortgage calculator ────────────────────────────────
    register_setting('general_settings', 'rch_listing_mortgage_calculator', array(
        'type'              => 'string',
        'default'           => '1',
        'sanitize_callback' => static function ($value) {
            return (string) $value === '1' ? '1' : '0';
        },
    ));

    register_setting('general_settings', 'rch_listing_similar_homes', array(
        'type'              => 'string',
        'default'           => '1',
        'sanitize_callback' => static function ($value) {
            return (string) $value === '1' ? '1' : '0';
        },
    ));

    add_settings_section(
        'rch_listing_page_section',
        __('Listing Page', 'rechat-plugin'),
        '__return_false',
        'general_settings'
    );

    add_settings_field(
        'rch_listing_mortgage_calculator',
        __('Mortgage calculator', 'rechat-plugin'),
        'rch_render_listing_mortgage_calculator_field',
        'general_settings',
        'rch_listing_page_section'
    );

    add_settings_field(
        'rch_listing_similar_homes',
        __('More Homes Like This', 'rechat-plugin'),
        'rch_render_listing_similar_homes_field',
        'general_settings',
        'rch_listing_page_section'
    );

    // ── Lead form spam protection (CAPTCHA) ──────────────────────────────
    register_setting('general_settings', 'rch_lead_captcha_provider', array(
        'type'              => 'string',
        'default'           => 'none',
        'sanitize_callback' => 'rch_sanitize_lead_captcha_provider',
    ));
    foreach (array(
        'rch_lead_turnstile_site_key',
        'rch_lead_turnstile_secret_key',
        'rch_lead_recaptcha_site_key',
        'rch_lead_recaptcha_secret_key',
    ) as $rch_captcha_option) {
        register_setting('general_settings', $rch_captcha_option, array(
            'type'              => 'string',
            'default'           => '',
            'sanitize_callback' => 'sanitize_text_field',
        ));
    }

    add_settings_section(
        'rch_lead_spam_section',
        __('Lead form spam protection', 'rechat-plugin'),
        'rch_render_lead_spam_section_description',
        'general_settings'
    );

    add_settings_field(
        'rch_lead_captcha',
        __('CAPTCHA', 'rechat-plugin'),
        'rch_render_lead_captcha_field',
        'general_settings',
        'rch_lead_spam_section'
    );

    // ── Neighborhood / place boundary finder (lookup tool) ───────────────
    add_settings_section(
        'rch_boundary_finder_section',
        __('Neighborhood / place boundary finder', 'rechat-plugin'),
        'rch_render_boundary_finder_description',
        'general_settings'
    );

    add_settings_field(
        'rch_boundary_finder',
        __('Find boundary ID', 'rechat-plugin'),
        'rch_render_boundary_finder_field',
        'general_settings',
        'rch_boundary_finder_section'
    );
}

add_action('admin_init', 'rch_general_setting');

/**
 * Checkbox: "More Homes Like This" row on single listing pages.
 */
function rch_render_listing_similar_homes_field()
{
    $on = (string) get_option('rch_listing_similar_homes', '1') !== '0';
    ?>
    <input type="hidden" name="rch_listing_similar_homes" value="0" />
    <label>
        <input type="checkbox" name="rch_listing_similar_homes" value="1" <?php checked($on); ?> />
        <?php esc_html_e('Show “More Homes Like This” on listing pages', 'rechat-plugin'); ?>
    </label>
    <p class="description"><?php esc_html_e('Up to 8 homes for sale (or rentals, on a rental) near the listing, at a similar price, with about the same number of bedrooms. The search widens on its own when there are few nearby; the row is hidden when nothing matches. Results are kept for 6 hours.', 'rechat-plugin'); ?></p>
    <?php
}

/**
 * Checkbox: mortgage calculator + "Est. payment" on single listing pages.
 */
function rch_render_listing_mortgage_calculator_field()
{
    $on = (string) get_option('rch_listing_mortgage_calculator', '1') !== '0';
    ?>
    <input type="hidden" name="rch_listing_mortgage_calculator" value="0" />
    <label>
        <input type="checkbox" name="rch_listing_mortgage_calculator" value="1" <?php checked($on); ?> />
        <?php esc_html_e('Show a payment calculator on listing pages', 'rechat-plugin'); ?>
    </label>
    <p class="description"><?php esc_html_e('Adds “Est. payment $…/mo” under the price and a Payment Calculator section after the features, prefilled with the list price, HOA fee and MLS tax. Hidden for rentals and for sold, expired or withdrawn listings. Its “Email me my estimate” leads use the default lead channel and tags, and are linked to the listing.', 'rechat-plugin'); ?></p>
    <?php
}

/**
 * Section blurb for the boundary finder tool.
 */
function rch_render_boundary_finder_description()
{
    echo '<p>' . esc_html__('Search a neighborhood, city, or ZIP and copy its Rechat boundary ID (UUID) to use in the listing block or shortcodes (filter_boundary_ids).', 'rechat-plugin') . '</p>';
}

/**
 * Render the boundary finder: search input + live results with copy-to-clipboard.
 */
function rch_render_boundary_finder_field()
{
    $rest_url = esc_url_raw(rest_url('rch/v1/boundary-search'));
    $nonce    = wp_create_nonce('wp_rest');
    ?>
    <div class="rch-boundary-finder" style="max-width:560px;">
        <input
            type="text"
            id="rch-boundary-finder-input"
            class="regular-text"
            placeholder="<?php esc_attr_e('Type a neighborhood, city, or ZIP…', 'rechat-plugin'); ?>"
            autocomplete="off"
            style="width:100%;"
        />
        <p class="description" style="margin:6px 0;"><?php esc_html_e('Type at least 2 characters. Click a result to copy its boundary ID.', 'rechat-plugin'); ?></p>
        <div id="rch-boundary-finder-status" style="margin:6px 0;color:#787c82;font-size:12px;"></div>
        <ul id="rch-boundary-finder-results" style="list-style:none;margin:8px 0 0;padding:0;"></ul>
    </div>
    <script>
    (function () {
        var input = document.getElementById('rch-boundary-finder-input');
        var results = document.getElementById('rch-boundary-finder-results');
        var status = document.getElementById('rch-boundary-finder-status');
        if (!input) { return; }

        var restUrl = <?php echo wp_json_encode($rest_url); ?>;
        var nonce = <?php echo wp_json_encode($nonce); ?>;
        var timer = null;

        // Do not submit the settings form when pressing Enter in the finder.
        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter') { e.preventDefault(); }
        });

        function esc(s) {
            return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
                return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
            });
        }

        function copy(text, btn) {
            var done = function () {
                var old = btn.textContent;
                btn.textContent = '<?php echo esc_js(__('Copied!', 'rechat-plugin')); ?>';
                setTimeout(function () { btn.textContent = old; }, 1200);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(done).catch(function () { window.prompt('Copy', text); });
            } else {
                window.prompt('Copy', text);
            }
        }

        function render(options) {
            results.innerHTML = '';
            if (!options || !options.length) {
                status.textContent = '<?php echo esc_js(__('No matches.', 'rechat-plugin')); ?>';
                return;
            }
            status.textContent = '';
            options.forEach(function (opt) {
                var li = document.createElement('li');
                li.style.cssText = 'display:flex;align-items:center;gap:10px;padding:8px 10px;border:1px solid #e0e0e0;border-radius:6px;margin-bottom:6px;background:#fff;';
                li.innerHTML =
                    '<span style="flex:1;"><strong>' + esc(opt.label) + '</strong>' +
                    (opt.type || opt.subtitle
                        ? ' <span style="color:#787c82;font-size:12px;">' +
                          esc([opt.type ? String(opt.type).replace(/_/g, ' ') : '', opt.subtitle].filter(Boolean).join(' · ')) +
                          '</span>'
                        : '') +
                    '<br>' +
                    '<code style="font-size:11px;color:#50575e;">' + esc(opt.value) + '</code></span>' +
                    '<button type="button" class="button button-small">' + '<?php echo esc_js(__('Copy ID', 'rechat-plugin')); ?>' + '</button>';
                var btn = li.querySelector('button');
                btn.addEventListener('click', function () { copy(opt.value, btn); });
                results.appendChild(li);
            });
        }

        input.addEventListener('input', function () {
            var q = input.value.trim();
            if (timer) { clearTimeout(timer); }
            results.innerHTML = '';
            if (q.length < 2) { status.textContent = ''; return; }
            status.textContent = '<?php echo esc_js(__('Searching…', 'rechat-plugin')); ?>';
            timer = setTimeout(function () {
                fetch(restUrl + '?q=' + encodeURIComponent(q) + '&limit=8', {
                    headers: { 'X-WP-Nonce': nonce },
                    credentials: 'same-origin'
                })
                    .then(function (res) { return res.json(); })
                    .then(function (data) { render(data && data.options ? data.options : []); })
                    .catch(function () { status.textContent = '<?php echo esc_js(__('Search failed. Is Rechat connected?', 'rechat-plugin')); ?>'; });
            }, 300);
        });
    })();
    </script>
    <?php
}

/**
 * Whitelist the CAPTCHA provider option.
 *
 * @param string $value Raw value.
 * @return string
 */
function rch_sanitize_lead_captcha_provider($value)
{
    $value = sanitize_text_field((string) $value);
    return in_array($value, array('turnstile', 'recaptcha_v3'), true) ? $value : 'none';
}

/**
 * Section blurb for the spam-protection settings.
 */
function rch_render_lead_spam_section_description()
{
    echo '<p>' . esc_html__('Built-in anti-spam (honeypot, timing, rate limiting, validation) is always on for every lead form. Optionally add a CAPTCHA for stronger protection. It is enforced only when a provider is selected and both keys are filled in.', 'rechat-plugin') . '</p>';
}

/**
 * Render the CAPTCHA provider selector + key fields.
 */
function rch_render_lead_captcha_field()
{
    $provider       = (string) get_option('rch_lead_captcha_provider', 'none');
    $turnstile_site = (string) get_option('rch_lead_turnstile_site_key', '');
    $turnstile_sec  = (string) get_option('rch_lead_turnstile_secret_key', '');
    $recaptcha_site = (string) get_option('rch_lead_recaptcha_site_key', '');
    $recaptcha_sec  = (string) get_option('rch_lead_recaptcha_secret_key', '');
    ?>
    <fieldset class="rch-lead-captcha-settings">
        <label style="display:block;margin-bottom:6px;">
            <input type="radio" name="rch_lead_captcha_provider" value="none" <?php checked($provider, 'none'); ?> />
            <?php esc_html_e('None (built-in anti-spam only)', 'rechat-plugin'); ?>
        </label>
        <label style="display:block;margin-bottom:6px;">
            <input type="radio" name="rch_lead_captcha_provider" value="turnstile" <?php checked($provider, 'turnstile'); ?> />
            <?php esc_html_e('Cloudflare Turnstile', 'rechat-plugin'); ?>
        </label>
        <label style="display:block;margin-bottom:12px;">
            <input type="radio" name="rch_lead_captcha_provider" value="recaptcha_v3" <?php checked($provider, 'recaptcha_v3'); ?> />
            <?php esc_html_e('Google reCAPTCHA v3', 'rechat-plugin'); ?>
        </label>

        <div class="rch-captcha-keys" data-provider="turnstile" style="margin:0 0 14px;padding:12px 14px;border:1px solid #dcdcde;border-radius:8px;max-width:560px;">
            <strong><?php esc_html_e('Cloudflare Turnstile keys', 'rechat-plugin'); ?></strong>
            <p style="margin:6px 0;">
                <label style="display:block;font-weight:600;"><?php esc_html_e('Site key', 'rechat-plugin'); ?></label>
                <input type="text" class="regular-text" name="rch_lead_turnstile_site_key" value="<?php echo esc_attr($turnstile_site); ?>" autocomplete="off" />
            </p>
            <p style="margin:6px 0;">
                <label style="display:block;font-weight:600;"><?php esc_html_e('Secret key', 'rechat-plugin'); ?></label>
                <input type="password" class="regular-text" name="rch_lead_turnstile_secret_key" value="<?php echo esc_attr($turnstile_sec); ?>" autocomplete="off" />
            </p>
            <p class="description"><?php echo wp_kses_post(__('Get keys at <a href="https://dash.cloudflare.com/?to=/:account/turnstile" target="_blank" rel="noopener">Cloudflare → Turnstile</a>.', 'rechat-plugin')); ?></p>
        </div>

        <div class="rch-captcha-keys" data-provider="recaptcha_v3" style="margin:0 0 6px;padding:12px 14px;border:1px solid #dcdcde;border-radius:8px;max-width:560px;">
            <strong><?php esc_html_e('reCAPTCHA v3 keys', 'rechat-plugin'); ?></strong>
            <p style="margin:6px 0;">
                <label style="display:block;font-weight:600;"><?php esc_html_e('Site key', 'rechat-plugin'); ?></label>
                <input type="text" class="regular-text" name="rch_lead_recaptcha_site_key" value="<?php echo esc_attr($recaptcha_site); ?>" autocomplete="off" />
            </p>
            <p style="margin:6px 0;">
                <label style="display:block;font-weight:600;"><?php esc_html_e('Secret key', 'rechat-plugin'); ?></label>
                <input type="password" class="regular-text" name="rch_lead_recaptcha_secret_key" value="<?php echo esc_attr($recaptcha_sec); ?>" autocomplete="off" />
            </p>
            <p class="description"><?php echo wp_kses_post(__('Get keys at <a href="https://www.google.com/recaptcha/admin" target="_blank" rel="noopener">Google reCAPTCHA admin</a> (choose reCAPTCHA v3).', 'rechat-plugin')); ?></p>
        </div>
    </fieldset>
    <script>
    (function () {
        var fs = document.querySelector('.rch-lead-captcha-settings');
        if (!fs) { return; }
        function sync() {
            var val = (fs.querySelector('input[name="rch_lead_captcha_provider"]:checked') || {}).value || 'none';
            fs.querySelectorAll('.rch-captcha-keys').forEach(function (box) {
                box.style.display = (box.getAttribute('data-provider') === val) ? '' : 'none';
            });
        }
        fs.addEventListener('change', function (e) {
            if (e.target && e.target.name === 'rch_lead_captcha_provider') { sync(); }
        });
        sync();
    })();
    </script>
    <?php
}

/**
 * Section blurb for country / state (General Settings).
 */
function rch_render_country_state_section_description()
{
    echo '<p>' . esc_html__('Choose Any to search all countries, or pick a country and then a state or province. States load from Rechat after you pick a country.', 'rechat-plugin') . '</p>';
}

/**
 * Country: hidden field (submitted on save) + display select filled via AJAX (fast page load + cache).
 */
function rch_render_general_country_field()
{
    $selected = (string) get_option('rch_selected_country', '');

    printf(
        '<input type="hidden" name="rch_selected_country" id="rch_selected_country" value="%s" autocomplete="off" />',
        esc_attr($selected)
    );
    echo '<p class="description rch-boundary-country-status" style="margin:0 0 6px;">' . esc_html__('Loading countries…', 'rechat-plugin') . '</p>';
    echo '<select id="rch_selected_country_display" class="regular-text" autocomplete="off" aria-busy="true">';
    printf('<option value="">%s</option>', esc_html__('Any', 'rechat-plugin'));
    echo '</select>';
    echo '<span class="rch-boundary-country-loading" style="display:inline-block;margin-inline-start:8px;vertical-align:middle;" role="status" aria-live="polite">';
    echo '<span class="spinner is-active" style="float:none;margin:0 4px 0 0;visibility:visible;"></span>';
    echo '<span class="rch-boundary-country-loading-text"></span>';
    echo '</span>';
}

/**
 * State: hidden field (always submitted) + display select (no name — synced by JS; avoids disabled fields missing from POST).
 */
function rch_render_general_state_field()
{
    $country        = (string) get_option('rch_selected_country', '');
    $selected_state = (string) get_option('rch_selected_state', '');

    printf(
        '<input type="hidden" name="rch_selected_state" id="rch_selected_state" value="%s" autocomplete="off" />',
        esc_attr($selected_state)
    );

    $disabled_attr = ($country === '') ? ' disabled="disabled"' : '';

    printf('<select id="rch_selected_state_display" class="regular-text" autocomplete="off"%s>', $disabled_attr);
    printf(
        '<option value="">%s</option>',
        esc_html__('Select a state / province', 'rechat-plugin')
    );
    if ($country !== '' && $selected_state !== '') {
        printf(
            '<option value="%1$s" selected="selected">%2$s</option>',
            esc_attr($selected_state),
            esc_html($selected_state)
        );
    }
    echo '</select>';
    echo '<span class="rch-boundary-state-loading" style="display:none;margin-inline-start:8px;vertical-align:middle;" role="status" aria-live="polite">';
    echo '<span class="spinner is-active" style="float:none;margin:0 4px 0 0;visibility:visible;"></span>';
    echo '<span class="rch-boundary-state-loading-text"></span>';
    echo '</span>';
    echo '<p class="rch-boundary-state-error description" style="display:none;margin-top:8px;color:#b32d2d;"></p>';
}

/*******************************
 * Render agents listing display description
 ******************************/
function rch_render_agents_listing_display_description()
{
    echo '<p>' . __('Choose how listings should be displayed on agent pages.', 'rechat-plugin') . '</p>';
}


/*******************************
 * Render listing display mode field
 ******************************/
function rch_render_listing_display_mode_field()
{
    $display_mode = get_option('rch_listing_display_mode', 'combined');
    ?>
    <fieldset>
        <label>
            <input type="radio" name="rch_listing_display_mode" value="combined" <?php checked('combined', $display_mode); ?> />
            <strong><?php _e('Combined (Default)', 'rechat-plugin'); ?></strong>
            <p class="description" style="margin-left: 25px;"><?php _e('Show all listings (Active + Sold) together in a single section', 'rechat-plugin'); ?></p>
        </label>
        <br><br>
        <label>
            <input type="radio" name="rch_listing_display_mode" value="separate" <?php checked('separate', $display_mode); ?> />
            <strong><?php _e('Separate Sections', 'rechat-plugin'); ?></strong>
            <p class="description" style="margin-left: 25px;"><?php _e('Show Active and Sold listings in two separate sections with independent pagination', 'rechat-plugin'); ?></p>
        </label>
        <br><br>
        <label>
            <input type="radio" name="rch_listing_display_mode" value="active-only" <?php checked('active-only', $display_mode); ?> />
            <strong><?php _e('Active Only', 'rechat-plugin'); ?></strong>
            <p class="description" style="margin-left: 25px;"><?php _e('Show only Active listings (Active, Incoming, Coming Soon, Active Under Contract, Active Option Contract, Active Contingent, Active Kick Out, Pending)', 'rechat-plugin'); ?></p>
        </label>
        <br><br>
        <label>
            <input type="radio" name="rch_listing_display_mode" value="sold-only" <?php checked('sold-only', $display_mode); ?> />
            <strong><?php _e('Sold Only', 'rechat-plugin'); ?></strong>
            <p class="description" style="margin-left: 25px;"><?php _e('Show only Sold listings (Sold, Leased)', 'rechat-plugin'); ?></p>
        </label>
    </fieldset>
    <?php
}

/*******************************
 * Helper function to fetch API data
 ******************************/
function rch_fetch_lead_channels()
{
    $brand_id = get_option('rch_rechat_brand_id');
    if (empty($brand_id)) {
        return ['success' => false, 'message' => __('Brand ID not configured.', 'rechat-plugin')];
    }

    $api_url = rtrim(RECHAT_API_BASE_URL, '/') . '/brands/' . rawurlencode((string) $brand_id) . '/leads/channels';
    $access_token = get_option('rch_rechat_access_token');

    return rch_api_request($api_url, $access_token);
}

function rch_fetch_tags()
{
    $api_url = rtrim(RECHAT_API_BASE_URL, '/') . '/contacts/tags';
    $access_token = get_option('rch_rechat_access_token');
    $brand_id = get_option('rch_rechat_brand_id');

    if (empty($brand_id)) {
        return ['success' => false, 'message' => __('Brand ID not configured.', 'rechat-plugin')];
    }

    return rch_api_request($api_url, $access_token, $brand_id);
}

/*******************************
 * Unified field render callback
 ******************************/
function rch_render_lead_capture_field($args)
{
    $option_name = isset($args['option_name']) ? $args['option_name'] : '';
    $field_type = isset($args['field_type']) ? $args['field_type'] : '';

    if (empty($option_name) || empty($field_type)) {
        return;
    }

    if ($field_type === 'lead_channel') {
        rch_render_lead_channel_select($option_name);
    } elseif ($field_type === 'tags') {
        $select_id = isset($args['select_id']) ? $args['select_id'] : 'tag-select';
        $container_id = isset($args['container_id']) ? $args['container_id'] : 'selected-tags-container';
        $hidden_input_id = isset($args['hidden_input_id']) ? $args['hidden_input_id'] : 'rch_selected_tags_input';

        rch_render_tags_select($option_name, $select_id, $container_id, $hidden_input_id);
    }
}

/*******************************
 * Render lead channel select field
 ******************************/
function rch_render_lead_channel_select($option_name)
{
    $field_id = esc_attr($option_name);
    $saved     = (string) get_option($option_name, '');
    ?>
    <div class="rch-async-lead-channel" data-rch-lead-channel-async="1" data-selected="<?php echo esc_attr($saved); ?>">
        <p class="description rch-lead-channel-loading-msg" style="margin:0 0 8px;">
            <span class="spinner is-active" style="float:none;margin:0 6px 0 0;vertical-align:middle;visibility:visible;"></span>
            <?php esc_html_e('Loading lead sources…', 'rechat-plugin'); ?>
        </p>
        <select id="<?php echo $field_id; ?>" name="<?php echo $field_id; ?>" class="rch-lead-channel-select regular-text" disabled style="display:none;"></select>
        <p class="description rch-lead-channel-selected-name" style="display:none;margin-top:6px;"></p>
        <p class="description rch-lead-channel-empty" style="display:none;margin-top:6px;"><?php esc_html_e('No lead sources available.', 'rechat-plugin'); ?></p>
        <p class="description rch-lead-channel-error" style="display:none;margin-top:6px;color:#b32d2d;"></p>
    </div>
    <?php
}

/*******************************
 * Render tags select field with chips
 ******************************/
function rch_render_tags_select($option_name, $select_id, $container_id, $hidden_input_id)
{
    $selected_tags_json = get_option($option_name, '[]');
    $selected_tags     = json_decode((string) $selected_tags_json, true);
    if (! is_array($selected_tags)) {
        $selected_tags = [];
    }
    $hidden_value = wp_json_encode($selected_tags, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    ?>
    <div
        class="rch-async-tags"
        data-rch-tags-async="1"
        data-select-id="<?php echo esc_attr($select_id); ?>"
        data-container-id="<?php echo esc_attr($container_id); ?>"
        data-hidden-input-id="<?php echo esc_attr($hidden_input_id); ?>"
    >
        <p class="description rch-tags-loading-msg" style="margin:0 0 8px;">
            <span class="spinner is-active" style="float:none;margin:0 6px 0 0;vertical-align:middle;visibility:visible;"></span>
            <?php esc_html_e('Loading tags…', 'rechat-plugin'); ?>
        </p>
        <select id="<?php echo esc_attr($select_id); ?>" style="width:100%;margin-bottom:10px;display:none;" disabled></select>
        <div id="<?php echo esc_attr($container_id); ?>" class="rch-tags-chip-wrap" style="margin-bottom:10px;display:none;"></div>
        <input type="hidden" name="<?php echo esc_attr($option_name); ?>" id="<?php echo esc_attr($hidden_input_id); ?>" value="<?php echo esc_attr($hidden_value); ?>">
        <p class="description rch-tags-empty" style="display:none;"><?php esc_html_e('No tags available.', 'rechat-plugin'); ?></p>
        <p class="description rch-tags-error" style="display:none;color:#b32d2d;"></p>
    </div>
    <?php
}

/*******************************
 * AJAX handler for updating all data
 ******************************/
function rch_update_all_data()
{
    // Verify nonce for security
    if (!check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(__('Security check failed.', 'rechat-plugin'));
        return;
    }

    // Verify user capabilities
    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(__('Insufficient permissions.', 'rechat-plugin'));
        return;
    }

    // Get primary color and logo
    rch_get_primary_color_and_logo();

    // Call the function to fetch and update data
    $result = rch_update_agents_offices_regions_data();

    if (!is_array($result) || !array_key_exists('success', $result)) {
        wp_send_json_error(__('Unexpected sync response.', 'rechat-plugin'));
        return;
    }

    if ($result['success']) {
        wp_send_json_success($result['data'] ?? array());
        return;
    }

    $error_message = isset($result['message']) ? (string) $result['message'] : __('Sync failed.', 'rechat-plugin');
    wp_send_json_error($error_message);
}
add_action('wp_ajax_rch_update_all_data', 'rch_update_all_data');

/**
 * GET a brand with its children + users; return the unwrapped data envelope.
 *
 * @param string $brand  Brand id.
 * @param string $token  Access token.
 * @param array  $stats  Counters (by ref): fetched / fetch_failed.
 * @return array{ok:bool, code:int, data:array}
 */
function rch_map_fetch_brand_data($brand, $token, array &$stats)
{
    $url = rtrim(RECHAT_API_BASE_URL, '/') . '/brands/' . rawurlencode((string) $brand)
        . '?associations[]=brand.children&associations[]=brand.users';

    $res  = rch_api_request($url, $token);
    $stats['fetched']++;

    if (empty($res['success'])) {
        $stats['fetch_failed']++;
        return array('ok' => false, 'code' => 0, 'data' => array());
    }

    $code    = (int) ($res['response_code'] ?? 0);
    $payload = is_array($res['data']) ? $res['data'] : array();
    $data    = (isset($payload['data']) && is_array($payload['data'])) ? $payload['data'] : $payload;
    $ok      = ($code >= 200 && $code < 300);

    if (! $ok) {
        $stats['fetch_failed']++;
    }

    return array('ok' => $ok, 'code' => $code, 'data' => is_array($data) ? $data : array());
}

/**
 * Recursively collect single-user ("personal") brands from the INLINE brand tree.
 *
 * The `associations[]=brand.children&associations[]=brand.users` response nests
 * the full subtree inline (each brand carries its own children[] + users[]), so
 * one API call returns everything — no per-brand re-fetching. Every brand at any
 * depth with EXACTLY ONE user is recorded as user_id => brand_id; the walk
 * descends into every child that itself has an inline children[] array.
 *
 * @param array    $data         Brand data (with children[]; each child has users[]).
 * @param array    $mappings     By ref: user_id => personal brand_id.
 * @param array    $visited      By ref: brand ids already scanned (loop guard).
 * @param array    $stats        By ref: counters.
 * @param callable $normalize_id id normalizer.
 * @param int      $depth        Current recursion depth.
 * @return void
 */
function rch_map_collect_personal_brands(array $data, array &$mappings, array &$visited, array &$stats, $normalize_id, $depth = 0)
{
    if ($depth > 20) {
        return;
    }

    $children = (isset($data['children']) && is_array($data['children'])) ? $data['children'] : array();

    foreach ($children as $child) {
        if (! is_array($child)) {
            continue;
        }
        $child_id = isset($child['id']) ? (string) $child['id'] : '';
        if ($child_id === '' || isset($visited[$child_id])) {
            continue;
        }
        $visited[$child_id] = true;
        $stats['children_seen']++;

        $users = (isset($child['users']) && is_array($child['users'])) ? $child['users'] : array();

        // Any brand (at any depth) with exactly one user is a personal brand.
        if (count($users) === 1) {
            $user = reset($users);
            $uid  = (is_array($user) && isset($user['id'])) ? $normalize_id($user['id']) : '';
            if ($uid !== '') {
                $mappings[$uid] = $child_id;
            }
        }

        // Descend into the inline subtree (offices/teams hold the personal brands).
        if (isset($child['children']) && is_array($child['children'])) {
            rch_map_collect_personal_brands($child, $mappings, $visited, $stats, $normalize_id, $depth + 1);
        }
    }
}

/*******************************
 * AJAX handler: map child-brand IDs onto agents
 *
 * Recursively walks the connected brand's subtree; every brand with EXACTLY ONE
 * user (a personal brand) is mapped user_id => brand_id, then that brand id is
 * stored on the matching agent CPT (api_id == user id) under meta `brand_id`.
 * Grouping brands (offices/teams) are descended into. Does not touch Sync.
 ******************************/
function rch_map_agent_brands()
{
    if (! check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(__('Security check failed.', 'rechat-plugin'));
        return;
    }

    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(__('Insufficient permissions.', 'rechat-plugin'));
        return;
    }

    $token = (string) get_option('rch_rechat_access_token', '');
    $brand = (string) get_option('rch_rechat_brand_id', '');

    if ($token === '' || $brand === '') {
        wp_send_json_error(__('Not connected to Rechat (missing access token or brand ID).', 'rechat-plugin'));
        return;
    }

    // Normalize an id for comparison: strip surrounding whitespace AND wrapping
    // quotes so hidden formatting differences don't break the string match.
    $normalize_id = static function ($raw): string {
        return trim((string) $raw, " \t\n\r\0\x0B\"'");
    };

    $mappings = array(); // user_id => personal brand_id (whole subtree)
    $visited  = array(); // brand ids already scanned
    $stats    = array('fetched' => 0, 'fetch_failed' => 0, 'children_seen' => 0);

    // Fetch the connected brand, then recurse into groupings to reach personal brands.
    $root = rch_map_fetch_brand_data($brand, $token, $stats);
    if (! $root['ok']) {
        $msg = ($root['code'] === 401)
            ? __('Rechat API returned 401 (expired/invalid token). Refresh the token on the Connect tab and try again.', 'rechat-plugin')
            : ($root['code'] === 0
                ? __('Could not reach the Rechat API.', 'rechat-plugin')
                : sprintf(__('Rechat API returned HTTP %d.', 'rechat-plugin'), $root['code']));
        wp_send_json_error($msg);
        return;
    }

    rch_map_collect_personal_brands($root['data'], $mappings, $visited, $stats, $normalize_id, 0);

    // Build agent api_id => post_id map (all non-trashed statuses, not publish-only).
    $agent_posts = get_posts(array(
        'post_type'   => 'agents',
        'numberposts' => -1,
        'fields'      => 'ids',
        'post_status' => array('publish', 'draft', 'pending', 'private', 'future'),
    ));
    $api_id_to_post = array();
    foreach ($agent_posts as $pid) {
        $aid = $normalize_id(get_post_meta($pid, 'api_id', true));
        if ($aid !== '') {
            $api_id_to_post[$aid] = (int) $pid;
        }
    }

    // Assign every matching agent's brand_id (iterates the full mapping).
    $updated       = 0;
    $unmatched     = 0;
    $unmatched_ids = array();
    foreach ($mappings as $user_id => $brand_id_val) {
        if (isset($api_id_to_post[$user_id])) {
            update_post_meta($api_id_to_post[$user_id], 'brand_id', $brand_id_val);
            $updated++;
        } else {
            $unmatched++;
            $unmatched_ids[] = $user_id;
        }
    }

    $summary = sprintf(
        /* translators: 1: agents updated, 2: personal brands with no matching agent, 3: personal brands found, 4: brands scanned */
        __('Mapped brands: updated %1$d agent(s). %2$d personal brand(s) had no matching agent. Found %3$d personal brand(s) across %4$d brand(s) scanned.', 'rechat-plugin'),
        $updated,
        $unmatched,
        count($mappings),
        $stats['fetched']
    );

    wp_send_json_success(array(
        'message'   => $summary,
        'updated'   => $updated,
        'unmatched' => $unmatched,
        'found'     => count($mappings),
        'scanned'   => $stats['fetched'],
        // Debug: mapping_keys = personal-brand user ids found; agent_api_ids = every
        // agent's api_id; unmatched_ids = user ids with no agent; stats = fetch counts.
        'debug'     => array(
            'mapping_keys'  => array_keys($mappings),
            'agent_api_ids' => array_keys($api_id_to_post),
            'unmatched_ids' => $unmatched_ids,
            'stats'         => $stats,
        ),
    ));
}
add_action('wp_ajax_rch_map_agent_brands', 'rch_map_agent_brands');

/**
 * AJAX: return state/province options for a country (Rechat boundaries/search with omit[]=boundary.geometry).
 */
function rch_ajax_fetch_boundary_states()
{
    if (! check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(array('message' => __('Security check failed.', 'rechat-plugin')));
    }

    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(array('message' => __('Insufficient permissions.', 'rechat-plugin')));
    }

    $country = isset($_POST['country']) ? sanitize_text_field(wp_unslash($_POST['country'])) : '';
    if ($country === '') {
        wp_send_json_error(array('message' => __('Select a country first.', 'rechat-plugin')));
    }

    if (! function_exists('rch_rechat_fetch_boundaries_for_settings')) {
        wp_send_json_error(array('message' => __('Rechat helpers are not available.', 'rechat-plugin')));
    }

    $force_refresh = ! empty($_POST['force_refresh']);
    $options         = rch_rechat_fetch_boundaries_for_settings('state', strtoupper($country), $force_refresh);
    wp_send_json_success(array('options' => $options));
}

add_action('wp_ajax_rch_fetch_boundary_states', 'rch_ajax_fetch_boundary_states');

/**
 * AJAX: return country options (Rechat boundaries/search with omit[]=boundary.geometry; transient-cached).
 */
function rch_ajax_fetch_boundary_countries()
{
    if (! check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(array('message' => __('Security check failed.', 'rechat-plugin')));
    }

    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(array('message' => __('Insufficient permissions.', 'rechat-plugin')));
    }

    if (! function_exists('rch_rechat_fetch_boundaries_for_settings')) {
        wp_send_json_error(array('message' => __('Rechat helpers are not available.', 'rechat-plugin')));
    }

    $force_refresh = ! empty($_POST['force_refresh']);
    $options         = rch_rechat_fetch_boundaries_for_settings('country', '', $force_refresh);
    wp_send_json_success(array('options' => $options));
}

add_action('wp_ajax_rch_fetch_boundary_countries', 'rch_ajax_fetch_boundary_countries');

/**
 * AJAX: lead channels for Rechat settings (async UI).
 */
function rch_ajax_fetch_lead_channels_settings()
{
    if (! check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => __('Security check failed.', 'rechat-plugin')]);
    }

    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'rechat-plugin')]);
    }

    $response = rch_fetch_lead_channels();
    if (empty($response['success'])) {
        $msg = isset($response['message']) ? (string) $response['message'] : __('Could not load lead sources.', 'rechat-plugin');
        wp_send_json_error(['message' => $msg]);
    }

    $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
    $rows = isset($data['data']) && is_array($data['data']) ? $data['data'] : [];
    $out  = [];

    foreach ($rows as $channel) {
        if (! is_array($channel)) {
            continue;
        }
        $id = isset($channel['id']) ? (string) $channel['id'] : '';
        $name = '';
        if (isset($channel['name'])) {
            $name = (string) $channel['name'];
        } elseif (isset($channel['title'])) {
            $name = (string) $channel['title'];
        }
        $out[] = [
            'id'    => $id,
            'name'  => $name,
            // Back-compat for older JS that expects "title"
            'title' => $name,
        ];
    }

    wp_send_json_success(['channels' => $out]);
}

add_action('wp_ajax_rch_fetch_lead_channels_settings', 'rch_ajax_fetch_lead_channels_settings');

/**
 * AJAX: contact tags for Rechat settings (async UI).
 */
function rch_ajax_fetch_tags_settings()
{
    if (! check_ajax_referer('rch_ajax_nonce', 'nonce', false)) {
        wp_send_json_error(['message' => __('Security check failed.', 'rechat-plugin')]);
    }

    if (! function_exists('rch_current_user_can_manage_rechat') || ! rch_current_user_can_manage_rechat()) {
        wp_send_json_error(['message' => __('Insufficient permissions.', 'rechat-plugin')]);
    }

    $response = rch_fetch_tags();
    if (empty($response['success'])) {
        $msg = isset($response['message']) ? (string) $response['message'] : __('Could not load tags.', 'rechat-plugin');
        wp_send_json_error(['message' => $msg]);
    }

    $data = isset($response['data']) && is_array($response['data']) ? $response['data'] : [];
    $rows = isset($data['data']) && is_array($data['data']) ? $data['data'] : [];
    $out  = [];

    foreach ($rows as $tag) {
        if (! is_array($tag)) {
            continue;
        }
        $name = isset($tag['tag']) ? trim((string) $tag['tag']) : '';
        if ($name !== '') {
            $out[] = ['tag' => $name];
        }
    }

    wp_send_json_success(['tags' => $out]);
}

add_action('wp_ajax_rch_fetch_tags_settings', 'rch_ajax_fetch_tags_settings');
