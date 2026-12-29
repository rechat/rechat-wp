<?php
/**
 * Contact opt-in (call / email / text consent) for every Rechat lead form.
 *
 * One setting (Rechat → General → Lead capture → Contact opt-in) covers the Leads Form block,
 * [rch_leads_form], the listing inquiry form, the agent page form and the mortgage tools popup.
 * On a multisite, a sub-site with nothing filled in uses the main site's settings.
 * Everything is empty / off by default, so forms stay as they were until a site turns it on.
 *
 * Theme templates that print their own lead form can use:
 *   rch_lead_phone_required()  – is the phone field required?
 *   rch_lead_consent_html()    – the opt-in text, printed above the submit button.
 *
 * @package Rechat_Plugin
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * The opt-in settings saved on the current site.
 *
 * @return array{text:string,privacy_url:string,phone_optional:bool}
 */
function rch_lead_consent_read_site(): array
{
    $text = trim((string) get_option('rch_lead_consent_text', ''));
    $url  = trim((string) get_option('rch_lead_consent_privacy_url', ''));

    // Opt-in text without its own link uses this site's Privacy Policy page (Settings → Privacy).
    if ($text !== '' && $url === '') {
        $url = (string) get_privacy_policy_url();
    }

    return array(
        'text'           => $text,
        'privacy_url'    => $url,
        'phone_optional' => (string) get_option('rch_lead_phone_optional', '') === '1',
    );
}

/**
 * The opt-in settings that apply here: this site's, else the network main site's.
 *
 * @return array{text:string,privacy_url:string,phone_optional:bool}
 */
function rch_lead_consent_settings(): array
{
    $settings = rch_lead_consent_read_site();
    $is_empty = $settings['text'] === '' && $settings['privacy_url'] === '' && ! $settings['phone_optional'];

    if ($is_empty && is_multisite() && ! is_main_site()) {
        switch_to_blog((int) get_main_site_id());
        $settings = rch_lead_consent_read_site();
        restore_current_blog();
    }

    return (array) apply_filters('rch_lead_consent_settings', $settings);
}

/**
 * Whether the phone field is required. The site setting can only make it optional.
 *
 * @param bool $form_default The form's own setting.
 */
function rch_lead_phone_required(bool $form_default = true): bool
{
    return $form_default && ! rch_lead_consent_settings()['phone_optional'];
}

/** Label for the phone field. */
function rch_lead_phone_label(bool $required): string
{
    return $required ? __('Phone Number', 'rechat-plugin') : __('Phone Number (optional)', 'rechat-plugin');
}

/**
 * Opt-in text and privacy link for a form. A form's own text / link wins over the site setting.
 *
 * @return array{text:string,privacy_url:string}
 */
function rch_lead_consent_resolve(string $text = '', string $privacy_url = ''): array
{
    $text        = trim($text);
    $privacy_url = trim($privacy_url);
    $site        = rch_lead_consent_settings();

    if ($privacy_url === '') {
        $privacy_url = $site['privacy_url'];
    }
    // The form has its own text, the site has no opt-in link: this site's Privacy Policy page.
    if ($text !== '' && $privacy_url === '') {
        $privacy_url = (string) get_privacy_policy_url();
    }

    return array(
        'text'        => $text !== '' ? $text : $site['text'],
        'privacy_url' => $privacy_url,
    );
}

/**
 * The opt-in paragraph, or '' when there is nothing to show.
 */
function rch_lead_consent_html(string $class = 'rch-lead-consent', string $text = '', string $privacy_url = ''): string
{
    $consent = rch_lead_consent_resolve($text, $privacy_url);
    if ($consent['text'] === '' && $consent['privacy_url'] === '') {
        return '';
    }

    $html = '<p class="' . esc_attr($class) . '">' . esc_html($consent['text']);
    if ($consent['privacy_url'] !== '') {
        $html .= ' <a href="' . esc_url($consent['privacy_url']) . '" target="_blank" rel="noopener">'
            . esc_html__('Privacy Policy', 'rechat-plugin') . '</a>';
    }

    return $html . '</p>';
}

/* -------------------------------------------------------------------------
 * Settings (Rechat → General → Lead capture)
 * ---------------------------------------------------------------------- */

/** Register the settings after the listing / agent lead capture sections. */
function rch_lead_consent_register_settings(): void
{
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_lead_consent_text', array(
        'type'              => 'string',
        'sanitize_callback' => 'sanitize_textarea_field',
        'default'           => '',
    ));
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_lead_consent_privacy_url', array(
        'type'              => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default'           => '',
    ));
    register_setting(RCH_APPEARANCE_SETTINGS_GROUP, 'rch_lead_phone_optional', array(
        'type'              => 'string',
        'sanitize_callback' => static function ($value): string {
            return (string) $value === '1' ? '1' : '';
        },
        'default'           => '',
    ));

    add_settings_section(
        'rch_lead_consent_section',
        __('Contact opt-in (all lead forms)', 'rechat-plugin'),
        'rch_lead_consent_render_intro',
        'appearance_setting'
    );
    add_settings_field('rch_lead_consent_text', __('Opt-in text', 'rechat-plugin'), 'rch_lead_consent_render_text', 'appearance_setting', 'rch_lead_consent_section', array('label_for' => 'rch_lead_consent_text'));
    add_settings_field('rch_lead_consent_privacy_url', __('Privacy Policy link', 'rechat-plugin'), 'rch_lead_consent_render_url', 'appearance_setting', 'rch_lead_consent_section', array('label_for' => 'rch_lead_consent_privacy_url'));
    add_settings_field('rch_lead_phone_optional', __('Phone number', 'rechat-plugin'), 'rch_lead_consent_render_phone', 'appearance_setting', 'rch_lead_consent_section');
}
add_action('admin_init', 'rch_lead_consent_register_settings', 20);

function rch_lead_consent_render_intro(): void
{
    echo '<p>' . esc_html__('Shown above the submit button of every Rechat lead form: Leads Form block and shortcode, listing pages, agent pages and mortgage tools. A Leads Form block with its own consent text keeps it.', 'rechat-plugin') . '</p>';
    if (is_multisite()) {
        echo '<p>' . esc_html(is_main_site()
            ? __('Agent and office sites use these settings too, unless they fill in their own.', 'rechat-plugin')
            : __('Leave all three empty to use the main site\'s settings.', 'rechat-plugin')) . '</p>';
    }
}

function rch_lead_consent_render_text(): void
{
    printf(
        '<textarea id="rch_lead_consent_text" name="rch_lead_consent_text" rows="5" class="large-text">%s</textarea><p class="description">%s</p>',
        esc_textarea((string) get_option('rch_lead_consent_text', '')),
        esc_html__('Do not type the policy link here: "Privacy Policy" is added as a link after the text.', 'rechat-plugin')
    );
}

function rch_lead_consent_render_url(): void
{
    printf(
        '<input type="url" id="rch_lead_consent_privacy_url" name="rch_lead_consent_privacy_url" value="%s" class="regular-text" /><p class="description">%s</p>',
        esc_attr((string) get_option('rch_lead_consent_privacy_url', '')),
        esc_html__('Empty = the page chosen in Settings → Privacy.', 'rechat-plugin')
    );
}

function rch_lead_consent_render_phone(): void
{
    printf(
        '<label><input type="checkbox" name="rch_lead_phone_optional" value="1" %s /> %s</label><p class="description">%s</p>',
        checked((string) get_option('rch_lead_phone_optional', ''), '1', false),
        esc_html__('Phone number is optional on every lead form', 'rechat-plugin'),
        esc_html__('Text message registration (A2P 10DLC) needs visitors to be able to send the form without agreeing to texts.', 'rechat-plugin')
    );
}
