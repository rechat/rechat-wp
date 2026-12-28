<?php
if (! defined('ABSPATH')) {
    exit();
}
/*******************************
 * Client Deals Gutenberg block.
 * Front-end output is the [rch_deals] shortcode. The editor shows a static
 * preview: deals belong to a signed-in client, so there is nothing live to show.
 ******************************/

function rch_register_block_assets_deals()
{
    if (! wp_script_is('rch-gutenberg-js', 'registered')) {
        wp_register_script(
            'rch-gutenberg-js',
            RCH_PLUGIN_URL . 'build/index.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-api-fetch'),
            RCH_VERSION,
            true
        );
    }

    register_block_type('rch-rechat-plugin/deals-block', array(
        'editor_script'   => 'rch-gutenberg-js',
        'attributes'      => array(
            'title'        => array('type' => 'string', 'default' => ''),
            'signinText'   => array('type' => 'string', 'default' => ''),
            'emptyMessage' => array('type' => 'string', 'default' => ''),
            'colorMode'    => array('type' => 'string', 'default' => ''),
        ),
        'render_callback' => 'rch_render_deals_block',
    ));
}
add_action('init', 'rch_register_block_assets_deals');

/**
 * Render callback. Calls the shortcode handler directly so quotes and brackets
 * in the texts survive (a built shortcode string would break on them).
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function rch_render_deals_block($attributes)
{
    $map  = array(
        'title'         => 'title',
        'signin_text'   => 'signinText',
        'empty_message' => 'emptyMessage',
        'color_mode'    => 'colorMode',
    );
    $atts = array();
    foreach ($map as $att => $key) {
        $value = isset($attributes[$key]) ? sanitize_text_field((string) $attributes[$key]) : '';
        // Empty → leave it out, so the shortcode default applies.
        if ($value !== '') {
            $atts[$att] = $value;
        }
    }

    return rch_display_deals_shortcode($atts);
}
