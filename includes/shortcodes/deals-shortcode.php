<?php

/**
 * Client Deals Shortcode
 *
 * Signed-in clients see the deals they are on and download the documents their
 * agent shared with them. Rechat's <rechat-deals> web component does the work;
 * this adds the sign-in prompt, because the component renders nothing for a
 * signed-out visitor.
 *
 * Usage: [rch_deals]
 *        [rch_deals title="My Deals" signin_text="Sign in to see your deals."]
 *        [rch_deals deal_id="bbfa3a63-2fa0-4164-88e2-143e6ac6f9a0"]  opens one deal
 *
 * A page with the shortcode also accepts ?deal_id=<UUID>, for links in emails.
 *
 * Needs: the site domain registered on a Rechat portal (see portal/portal-hostname.php)
 * and a Rechat SDK build that includes <rechat-deals>. Everything runs in the
 * browser with the client's own Rechat session: no client data passes through
 * WordPress, so the page is safe to cache.
 *
 * SDK docs: https://sdk.rechat.co/documents/Web_Components.Deals.html
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Default shortcode attributes.
 *
 * @return array
 */
function rch_deals_get_defaults()
{
    return [
        'title'         => '',  // optional heading; replaces the SDK's own "Deals" heading
        'signin_text'   => __('Sign in to see your deals and download the documents your agent shared with you.', 'rechat-plugin'),
        'empty_message' => '',  // empty = SDK default ("No deals yet")
        'color_mode'    => '',  // optional light|dark override for <rechat-root>
        'deal_id'       => '',  // open this deal directly
    ];
}

/**
 * Register the shortcode's CSS/JS.
 *
 * @return void
 */
function rch_deals_register_assets()
{
    wp_register_style('rch-deals', RCH_PLUGIN_ASSETS . 'css/rch-deals.css', [], RCH_VERSION);
    wp_register_script('rch-deals', RCH_PLUGIN_ASSETS . 'js/rch-deals.js', ['rechat-sdk-js'], RCH_VERSION, true);
}
add_action('init', 'rch_deals_register_assets');

/**
 * Load the CSS in <head> when the page content has the block or shortcode, so the
 * sign-in prompt never flashes unstyled. Templates that call do_shortcode() still
 * get it from the shortcode itself.
 *
 * @return void
 */
function rch_deals_enqueue_early()
{
    $post = is_singular() ? get_post() : null;
    if ($post && (has_shortcode($post->post_content, 'rch_deals') || has_block('rch-rechat-plugin/deals-block', $post))) {
        wp_enqueue_style('rch-deals');
    }
}
add_action('wp_enqueue_scripts', 'rch_deals_enqueue_early');

/**
 * [rch_deals] handler.
 *
 * @param array $atts
 * @return string
 */
function rch_display_deals_shortcode($atts)
{
    $atts = shortcode_atts(rch_deals_get_defaults(), $atts, 'rch_deals');

    if (function_exists('rch_register_rechat_sdk_assets')) {
        rch_register_rechat_sdk_assets();
    }
    wp_enqueue_style('rechat-sdk-css');
    wp_enqueue_script('rechat-sdk-js');
    wp_enqueue_style('rch-deals');
    wp_enqueue_script('rch-deals');

    $title   = trim((string) $atts['title']);
    $empty   = trim((string) $atts['empty_message']);
    $deal_id = strtolower(trim((string) $atts['deal_id']));
    $deal_id = wp_is_uuid($deal_id) ? $deal_id : '';

    $root_attrs = rch_get_rechat_root_attributes(
        ['brand' => get_option('rch_rechat_brand_id'), 'color_mode' => $atts['color_mode']],
        '',
        ''
    );

    $deals_attrs = '';
    if ($deal_id !== '') {
        $deals_attrs .= ' deal_id="' . esc_attr($deal_id) . '"';
    }
    if ($empty !== '') {
        $deals_attrs .= ' empty_message="' . esc_attr($empty) . '"';
    }

    ob_start();
    ?>
    <div class="rch-deals<?php echo $title !== '' ? ' rch-deals--titled' : ''; ?>" data-state="loading">
        <rechat-root <?php echo $root_attrs; ?>>
            <?php if ($title !== '') : ?>
                <h2 class="rch-deals__title"><?php echo esc_html($title); ?></h2>
            <?php endif; ?>

            <div class="rch-deals__account">
                <div class="rch-deals__prompt"><?php echo esc_html($atts['signin_text']); ?></div>
                <div class="rch-deals__user" aria-live="polite"></div>
                <rechat-login-button></rechat-login-button>
            </div>

            <div class="rch-deals__notice rch-deals__notice--unavailable" role="status">
                <?php esc_html_e('Client sign-in is not available right now. Please contact your agent for your documents.', 'rechat-plugin'); ?>
            </div>
            <div class="rch-deals__notice rch-deals__notice--error" role="alert">
                <?php esc_html_e('We could not load your deals. Please reload the page to try again.', 'rechat-plugin'); ?>
            </div>

            <?php if (current_user_can('manage_options')) : ?>
                <div class="rch-deals__admin" data-reason="portal">
                    <?php
                    printf(
                        /* translators: %s: site hostname */
                        esc_html__('Only admins see this: no Rechat portal is registered for %s, so clients cannot sign in. Register the domain under Rechat → Settings → Portal Log.', 'rechat-plugin'),
                        '<strong>' . esc_html((string) wp_parse_url(home_url('/'), PHP_URL_HOST)) . '</strong>'
                    );
                    ?>
                </div>
                <div class="rch-deals__admin" data-reason="sdk">
                    <?php esc_html_e('Only admins see this: the Rechat SDK did not load, or the loaded version does not include Deals.', 'rechat-plugin'); ?>
                </div>
            <?php endif; ?>

            <rechat-deals<?php echo $deals_attrs; ?>></rechat-deals>
        </rechat-root>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode('rch_deals', 'rch_display_deals_shortcode');
