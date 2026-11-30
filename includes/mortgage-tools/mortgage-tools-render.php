<?php

/**
 * Mortgage tools: shared pieces — attribute schema, rate + lead routing resolution,
 * the lead popup, wrapper helpers. Tool markup lives in mortgage-tools-views.php.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Attribute schema per tool (camelCase = block attribute; shortcodes use snake_case).
 *
 * @param string $tool calculator|affordability|rates
 * @return array<string, array{type:string, default:mixed}>
 */
function rch_mortgage_tool_attribute_schema($tool)
{
    $lead_defaults = array(
        'calculator'    => array('Mortgage Calculator', 'Ready to talk numbers?', 'Send us this estimate and our team will help you plan your next move.', 'Talk to an expert'),
        'affordability' => array('Affordability Calculator', 'Start shopping with confidence', 'Share your budget and we will show you homes that fit it.', 'Find homes in my budget'),
        'rates'         => array('Mortgage Rates', 'Questions about today’s rates?', 'Our team can connect you with trusted local lenders.', 'Get in touch'),
    );
    list($source, $cta_heading, $cta_text, $cta_button) = $lead_defaults[$tool];

    $schema = array(
        'title'            => array('type' => 'string', 'default' => ''),
        'intro'            => array('type' => 'string', 'default' => ''),
        'anchor'           => array('type' => 'string', 'default' => ''), // section id (jump links)
        // Lead popup.
        'ctaEnabled'       => array('type' => 'boolean', 'default' => true),
        'ctaHeading'       => array('type' => 'string', 'default' => $cta_heading),
        'ctaText'          => array('type' => 'string', 'default' => $cta_text),
        'ctaButtonText'    => array('type' => 'string', 'default' => $cta_button),
        'formTitle'        => array('type' => 'string', 'default' => $cta_heading),
        'submitButtonText' => array('type' => 'string', 'default' => 'Send'),
        'leadChannel'      => array('type' => 'string', 'default' => ''),
        'leadChannelName'  => array('type' => 'string', 'default' => ''),
        'selectedTagsFrom' => array('type' => 'array', 'default' => array()),
        'leadSource'       => array('type' => 'string', 'default' => $source),
        'phoneRequired'    => array('type' => 'boolean', 'default' => false),
        'consentText'      => array('type' => 'string', 'default' => ''),
        'privacyPolicyUrl' => array('type' => 'string', 'default' => ''),
    );

    $loan = array(
        'loanTerm'        => array('type' => 'number', 'default' => 30),
        'interestRate'    => array('type' => 'string', 'default' => ''), // '' = latest Freddie Mac average
        'propertyTaxRate' => array('type' => 'number', 'default' => 1.1),
        'insuranceRate'   => array('type' => 'number', 'default' => 0.35),
        'pmiRate'         => array('type' => 'number', 'default' => 0.5),
        'hoa'             => array('type' => 'number', 'default' => 0),
    );

    if ($tool === 'calculator') {
        $schema['title']['default'] = 'Mortgage calculator';
        $schema += array(
            'homePrice'          => array('type' => 'number', 'default' => 450000),
            'downPaymentPercent' => array('type' => 'number', 'default' => 20),
            'showAmortization'   => array('type' => 'boolean', 'default' => true),
        ) + $loan;
    } elseif ($tool === 'affordability') {
        $schema['title']['default'] = 'How much house can I afford?';
        $schema += array(
            'annualIncome' => array('type' => 'number', 'default' => 100000),
            'monthlyDebts' => array('type' => 'number', 'default' => 500),
            'downPayment'  => array('type' => 'number', 'default' => 60000),
        ) + $loan;
    } else {
        $schema['title']['default'] = 'Today’s mortgage rates';
        $schema += array(
            'showChart'   => array('type' => 'boolean', 'default' => true),
            'exampleLoan' => array('type' => 'number', 'default' => 400000),
        );
    }

    return $schema;
}

/**
 * Merge raw attributes onto the schema defaults with type casting.
 *
 * @param string $tool
 * @param array<string,mixed> $raw
 * @return array<string,mixed>
 */
function rch_mortgage_tool_normalize_atts($tool, $raw)
{
    $out = array();
    foreach (rch_mortgage_tool_attribute_schema($tool) as $key => $def) {
        $value = array_key_exists($key, (array) $raw) ? $raw[$key] : $def['default'];
        switch ($def['type']) {
            case 'boolean':
                $value = is_string($value) ? ! in_array(strtolower($value), array('', '0', 'false', 'no', 'off'), true) : (bool) $value;
                break;
            case 'number':
                $value = is_numeric($value) ? (float) $value : (float) $def['default'];
                break;
            case 'array':
                if (is_string($value)) {
                    $value = array_filter(array_map('trim', explode(',', $value)), 'strlen');
                }
                $value = array_values(array_map('sanitize_text_field', array_map('strval', (array) $value)));
                break;
            default:
                $value = (string) $value;
        }
        $out[$key] = $value;
    }

    $out['loanTerm'] = isset($out['loanTerm']) && in_array((int) $out['loanTerm'], array(10, 15, 20, 30), true) ? (int) $out['loanTerm'] : 30;

    return $out;
}

/**
 * Interest rate for a tool: explicit attribute, else latest PMMS average.
 *
 * @param array<string,mixed> $a Normalized attributes.
 * @return array{0:float,1:bool} [rate, is_auto]
 */
function rch_mortgage_tool_rate(array $a)
{
    $explicit = trim((string) ($a['interestRate'] ?? ''));
    if ($explicit !== '' && is_numeric($explicit) && (float) $explicit > 0) {
        return array((float) $explicit, false);
    }

    return array(rch_mortgage_rates_default_rate($a['loanTerm'] ?? 30), true);
}

/**
 * Small text under the rate field naming its source.
 *
 * @param bool $is_auto
 * @return string
 */
function rch_mortgage_rate_hint($is_auto)
{
    if (! $is_auto) {
        return '';
    }
    $data = rch_mortgage_rates_get();
    if (empty($data['as_of'])) {
        return '';
    }

    return sprintf(
        /* translators: %s: date */
        __('National average (Freddie Mac), week of %s', 'rechat-plugin'),
        wp_date(get_option('date_format', 'M j, Y'), strtotime($data['as_of'] . ' 12:00:00'))
    );
}

/**
 * Lead channel / tags for a tool, falling back to the site defaults (Rechat → General).
 *
 * @param array<string,mixed> $a
 * @return array{0:string,1:array<int,string>}
 */
function rch_mortgage_tool_lead_routing(array $a)
{
    $channel = trim((string) ($a['leadChannel'] ?? ''));
    if ($channel === '') {
        $channel = sanitize_text_field((string) get_option('rch_lead_channels', ''));
    }

    // Site default is stored either as an array or as a JSON string ('["Lead"]').
    $raw  = ! empty($a['selectedTagsFrom']) ? $a['selectedTagsFrom'] : get_option('rch_selected_tags', array());
    if (function_exists('rch_leads_form_normalize_talk_tags')) {
        $tags = rch_leads_form_normalize_talk_tags($raw);
    } else {
        $tags = array_values(array_filter(array_map('sanitize_text_field', array_map('strval', (array) $raw)), 'strlen'));
    }

    return array($channel, $tags);
}

/**
 * Section id: the anchor attribute when set (first use only), else a unique id.
 *
 * @param array<string,mixed> $a
 * @param string $prefix
 * @return string
 */
function rch_mortgage_instance_id(array $a, $prefix)
{
    static $used = array();
    $anchor = sanitize_title((string) ($a['anchor'] ?? ''));
    if ($anchor !== '' && empty($used[$anchor])) {
        $used[$anchor] = true;
        return $anchor;
    }

    return wp_unique_id($prefix);
}

/**
 * True while rendering the block editor preview (ServerSideRender).
 *
 * @return bool
 */
function rch_mortgage_is_editor_preview()
{
    return defined('REST_REQUEST') && REST_REQUEST && isset($_GET['context']) && $_GET['context'] === 'edit'; // phpcs:ignore WordPress.Security.NonceVerification
}


/**
 * Lead call-to-action + popup (<dialog>) with the Rechat lead form.
 *
 * Posts to the same AJAX action as the Leads Form block (rch_submit_lead_rechat_api),
 * so nonce, anti-spam, agent-subsite assignee and POST /leads behave identically.
 * The visitor's numbers are appended to the lead note by the front-end script.
 *
 * @param string $uid
 * @param array<string,mixed> $a Normalized attributes.
 * @return string
 */
function rch_mortgage_lead_cta_html($uid, array $a)
{
    if (empty($a['ctaEnabled'])) {
        return '';
    }

    list($channel, $tags) = rch_mortgage_tool_lead_routing($a);
    $is_editor = rch_mortgage_is_editor_preview();

    if ($channel === '') {
        if ($is_editor) {
            return '<p class="rch-mt__notice">' . esc_html__('Lead button hidden: choose a Lead Channel in the block settings (or a default channel in Rechat → General).', 'rechat-plugin') . '</p>';
        }
        return '';
    }

    $form_id  = $uid . '-lead';
    $assignee = function_exists('rch_leads_form_resolve_assignee_email') ? rch_leads_form_resolve_assignee_email('') : '';
    $privacy  = trim((string) $a['privacyPolicyUrl']);
    if ($a['consentText'] !== '' && $privacy === '' && function_exists('get_privacy_policy_url')) {
        $privacy = (string) get_privacy_policy_url();
    }

    if (! $is_editor && function_exists('rch_lead_antispam_enqueue_captcha')) {
        rch_lead_antispam_enqueue_captcha();
    }

    ob_start();
    ?>
    <div class="rch-mt__cta">
        <?php if ($a['ctaHeading'] !== '') : ?><p class="rch-mt__cta-heading"><?php echo esc_html($a['ctaHeading']); ?></p><?php endif; ?>
        <?php if ($a['ctaText'] !== '') : ?><p class="rch-mt__cta-text"><?php echo esc_html($a['ctaText']); ?></p><?php endif; ?>
        <button type="button" class="rch-mt__button" data-rch-mt-open="<?php echo esc_attr($form_id); ?>" aria-haspopup="dialog"><?php echo esc_html($a['ctaButtonText']); ?></button>
    </div>

    <?php if (! $is_editor) : ?>
    <dialog class="rch-mt-modal" id="<?php echo esc_attr($form_id); ?>-dialog" aria-labelledby="<?php echo esc_attr($form_id); ?>-title">
        <div class="rch-mt-modal__card">
            <button type="button" class="rch-mt-modal__close" data-rch-mt-close aria-label="<?php esc_attr_e('Close', 'rechat-plugin'); ?>">
                <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M4 4l12 12M16 4L4 16" stroke="currentColor" stroke-width="1.6" fill="none" stroke-linecap="round"/></svg>
            </button>
            <form id="<?php echo esc_attr($form_id); ?>" class="rch-mt-modal__form" method="post" action="<?php echo esc_url(admin_url('admin-ajax.php')); ?>" data-rch-mt-lead>
                <h2 class="rch-mt-modal__title" id="<?php echo esc_attr($form_id); ?>-title"><?php echo esc_html($a['formTitle']); ?></h2>
                <p class="rch-mt-modal__summary" data-rch-mt-summary></p>

                <input type="hidden" name="action" value="rch_submit_lead_rechat_api" />
                <input type="hidden" name="rch_lead_nonce_field" value="<?php echo esc_attr(wp_create_nonce('rch_lead_form')); ?>" />
                <?php
                if (function_exists('rch_lead_antispam_render_fields')) {
                    rch_lead_antispam_render_fields();
                    rch_lead_antispam_render_captcha();
                }
                ?>
                <input type="hidden" name="lead_channel" value="<?php echo esc_attr($channel); ?>" />
                <input type="hidden" name="assignee_email" value="<?php echo esc_attr($assignee); ?>" />
                <input type="hidden" name="use_mortgage_question_lead_source" value="0" />
                <input type="hidden" name="lead_source_custom" value="<?php echo esc_attr($a['leadSource']); ?>" />
                <input type="hidden" name="tags_json" value="<?php echo esc_attr(wp_json_encode($tags)); ?>" />
                <input type="hidden" name="referer_url" value="" data-rch-mt-referer />
                <input type="hidden" name="note" value="" data-rch-mt-note />

                <div class="rch-mt-modal__row">
                    <div class="rch-mt-modal__group">
                        <label for="<?php echo esc_attr($form_id); ?>-first"><?php esc_html_e('First Name', 'rechat-plugin'); ?></label>
                        <input type="text" id="<?php echo esc_attr($form_id); ?>-first" name="first_name" autocomplete="given-name" required />
                    </div>
                    <div class="rch-mt-modal__group">
                        <label for="<?php echo esc_attr($form_id); ?>-last"><?php esc_html_e('Last Name', 'rechat-plugin'); ?></label>
                        <input type="text" id="<?php echo esc_attr($form_id); ?>-last" name="last_name" autocomplete="family-name" required />
                    </div>
                </div>
                <div class="rch-mt-modal__group">
                    <label for="<?php echo esc_attr($form_id); ?>-email"><?php esc_html_e('Email Address', 'rechat-plugin'); ?></label>
                    <input type="email" id="<?php echo esc_attr($form_id); ?>-email" name="email" autocomplete="email" required />
                </div>
                <div class="rch-mt-modal__group">
                    <label for="<?php echo esc_attr($form_id); ?>-phone"><?php echo esc_html($a['phoneRequired'] ? __('Phone Number', 'rechat-plugin') : __('Phone Number (optional)', 'rechat-plugin')); ?></label>
                    <input type="tel" id="<?php echo esc_attr($form_id); ?>-phone" name="phone_number" autocomplete="tel" <?php echo $a['phoneRequired'] ? 'required' : ''; ?> />
                </div>
                <div class="rch-mt-modal__group">
                    <label for="<?php echo esc_attr($form_id); ?>-message"><?php esc_html_e('Message (optional)', 'rechat-plugin'); ?></label>
                    <textarea id="<?php echo esc_attr($form_id); ?>-message" rows="3" data-rch-mt-message></textarea>
                </div>

                <?php if ($a['consentText'] !== '' || $privacy !== '') : ?>
                    <p class="rch-mt-modal__consent">
                        <?php echo esc_html($a['consentText']); ?>
                        <?php if ($privacy !== '') : ?>
                            <a href="<?php echo esc_url($privacy); ?>" target="_blank" rel="noopener"><?php esc_html_e('Privacy Policy', 'rechat-plugin'); ?></a>
                        <?php endif; ?>
                    </p>
                <?php endif; ?>

                <button type="submit" class="rch-mt__button rch-mt-modal__submit"><?php echo esc_html($a['submitButtonText']); ?></button>
                <p class="rch-mt-modal__status" role="status" aria-live="polite" data-rch-mt-status></p>
            </form>
            <div class="rch-mt-modal__done" data-rch-mt-done hidden>
                <p class="rch-mt-modal__title"><?php esc_html_e('Thank you!', 'rechat-plugin'); ?></p>
                <p><?php esc_html_e('We received your details and will be in touch soon.', 'rechat-plugin'); ?></p>
                <button type="button" class="rch-mt__button" data-rch-mt-close><?php esc_html_e('Close', 'rechat-plugin'); ?></button>
            </div>
        </div>
    </dialog>
    <?php endif; ?>
    <?php
    return (string) ob_get_clean();
}

/**
 * Title + intro.
 *
 * @param array<string,mixed> $a
 * @return string
 */
function rch_mortgage_head_html(array $a)
{
    if ($a['title'] === '' && $a['intro'] === '') {
        return '';
    }
    $out = '<div class="rch-mt__head">';
    if ($a['title'] !== '') {
        $out .= '<h2 class="rch-mt__title">' . esc_html($a['title']) . '</h2>';
    }
    if ($a['intro'] !== '') {
        $out .= '<p class="rch-mt__intro">' . esc_html($a['intro']) . '</p>';
    }
    return $out . '</div>';
}

/**
 * Wrapper classes (block align + custom class).
 *
 * @param string $tool
 * @param array<string,mixed> $raw
 * @return string
 */
function rch_mortgage_wrapper_class($tool, $raw)
{
    $classes = array('rch-mt', 'rch-mt--' . $tool);
    if (! empty($raw['align'])) {
        $classes[] = 'align' . sanitize_html_class($raw['align']);
    }
    if (! empty($raw['className'])) {
        $classes[] = (string) $raw['className'];
    }
    if (! empty($raw['class'])) {
        $classes[] = (string) $raw['class'];
    }
    return implode(' ', array_map('esc_attr', $classes));
}
