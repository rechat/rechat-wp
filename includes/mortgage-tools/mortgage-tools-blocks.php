<?php

/**
 * Mortgage tools: Gutenberg blocks, shortcodes, assets, "Mortgages page" pattern.
 *
 * Blocks (editor: src/blocks/mortgage-tools-blocks.js):
 *   rch-rechat-plugin/mortgage-calculator
 *   rch-rechat-plugin/mortgage-affordability
 *   rch-rechat-plugin/mortgage-rates
 *
 * Shortcodes (attributes = block attributes in snake_case, e.g. home_price,
 * lead_channel, tags="Buyer,Website"):
 *   [rch_mortgage_calculator] [rch_affordability_calculator] [rch_mortgage_rates]
 *   [rch_mortgages_page]  (all three in tabs + FAQ; prefix an attribute with calculator_ /
 *                          affordability_ / rates_ to target one tool; default_tab="rates")
 *
 * Container block rch-rechat-plugin/mortgage-tools shows its inner tool blocks as tabs.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Block name → tool key.
 *
 * @return array<string,string>
 */
function rch_mortgage_tools_blocks()
{
    return array(
        'rch-rechat-plugin/mortgage-calculator'    => 'calculator',
        'rch-rechat-plugin/mortgage-affordability' => 'affordability',
        'rch-rechat-plugin/mortgage-rates'         => 'rates',
    );
}

/**
 * Register front-end assets + blocks.
 */
function rch_mortgage_tools_register()
{
    // Version + file time: a changed asset busts browser/CDN caches even without a release bump.
    $css = RCH_PLUGIN_DIR . 'assets/css/rch-mortgage-tools.css';
    $js  = RCH_PLUGIN_DIR . 'assets/js/rch-mortgage-tools.js';
    wp_register_style('rch-mortgage-tools', RCH_PLUGIN_URL . 'assets/css/rch-mortgage-tools.css', array(), RCH_VERSION . '.' . (file_exists($css) ? filemtime($css) : 0));
    wp_register_script('rch-mortgage-tools', RCH_PLUGIN_URL . 'assets/js/rch-mortgage-tools.js', array(), RCH_VERSION . '.' . (file_exists($js) ? filemtime($js) : 0), true);

    // Rechat → General "primary color", only when it is a real colour (empty or the
    // untouched WordPress-blue default would hide or mis-brand the tools).
    $primary = sanitize_hex_color((string) get_option('_rch_primary_color', ''));
    if ($primary && strtolower($primary) !== '#2271b1') {
        wp_add_inline_style('rch-mortgage-tools', ':where(.rch-mt,.rch-mt-modal,.rch-mt-tabs){--rch-mt-primary:' . $primary . ';}');
    }

    if (! wp_script_is('rch-gutenberg-js', 'registered')) {
        wp_register_script(
            'rch-gutenberg-js',
            RCH_PLUGIN_URL . 'build/index.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-api-fetch'),
            RCH_VERSION,
            true
        );
    }

    $renderers = array(
        'calculator'    => 'rch_render_mortgage_calculator',
        'affordability' => 'rch_render_mortgage_affordability',
        'rates'         => 'rch_render_mortgage_rates',
    );

    foreach (rch_mortgage_tools_blocks() as $name => $tool) {
        $attributes = rch_mortgage_tool_attribute_schema($tool);
        foreach ($attributes as $key => $def) {
            if ($def['type'] === 'array') {
                $attributes[$key]['items'] = array('type' => 'string');
            }
        }
        register_block_type($name, array(
            'editor_script'   => 'rch-gutenberg-js',
            'editor_style'    => 'rch-mortgage-tools',
            'attributes'      => $attributes,
            'supports'        => array('align' => array('wide', 'full'), 'className' => true),
            'render_callback' => $renderers[$tool],
        ));
    }

    // Tabbed container: holds the tool blocks (each keeps its own settings).
    register_block_type('rch-rechat-plugin/mortgage-tools', array(
        'editor_script'   => 'rch-gutenberg-js',
        'editor_style'    => 'rch-mortgage-tools',
        'attributes'      => array(
            'defaultTab' => array('type' => 'string', 'default' => 'calculator'),
        ),
        'supports'        => array('align' => array('wide', 'full'), 'className' => true),
        'render_callback' => 'rch_render_mortgage_tools_block',
    ));
}
add_action('init', 'rch_mortgage_tools_register');

/**
 * Render the tabbed container from its inner tool blocks.
 *
 * @param array<string,mixed> $attributes
 * @param string              $content
 * @param WP_Block|null       $block
 * @return string
 */
function rch_render_mortgage_tools_block($attributes, $content = '', $block = null)
{
    $map    = rch_mortgage_tools_blocks();
    $panels = array();
    if ($block instanceof WP_Block) {
        foreach ($block->inner_blocks as $inner) {
            if (isset($map[$inner->name])) {
                $panels[] = array('tool' => $map[$inner->name], 'html' => $inner->render());
            }
        }
    }
    if (! $panels) {
        return $content;
    }

    $class = array();
    if (! empty($attributes['align'])) {
        $class[] = 'align' . sanitize_html_class($attributes['align']);
    }
    if (! empty($attributes['className'])) {
        $class[] = (string) $attributes['className'];
    }

    return rch_mortgage_tabs_html($panels, array(
        'default' => (string) ($attributes['defaultTab'] ?? 'calculator'),
        'class'   => implode(' ', $class),
    ));
}

/**
 * Enqueue CSS/JS (called by every renderer; idempotent).
 */
function rch_mortgage_tools_enqueue_assets()
{
    if (is_admin() || rch_mortgage_is_editor_preview()) {
        return;
    }

    wp_enqueue_style('rch-mortgage-tools');
    if (! wp_script_is('rch-mortgage-tools', 'enqueued')) {
        wp_enqueue_script('rch-mortgage-tools');
        wp_localize_script('rch-mortgage-tools', 'rchMortgageTools', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'rates'   => rch_mortgage_rates_client_payload(),
            'i18n'    => array(
                'affordable'  => __('Affordable', 'rechat-plugin'),
                'stretch'     => __('Stretch', 'rechat-plugin'),
                'difficult'   => __('Difficult', 'rechat-plugin'),
                'perYear'     => __('%s per year', 'rechat-plugin'),
                'perMonth'    => __('%s per month', 'rechat-plugin'),
                'rateSource'  => __('National average (Freddie Mac), week of %s', 'rechat-plugin'),
                'sending'     => __('Sending…', 'rechat-plugin'),
                'error'       => __('Something went wrong. Please try again.', 'rechat-plugin'),
                'year'        => __('Year', 'rechat-plugin'),
                'calculator'  => __('Mortgage calculator estimate', 'rechat-plugin'),
                'affordability' => __('Affordability estimate', 'rechat-plugin'),
                'rates'       => __('Mortgage rates inquiry', 'rechat-plugin'),
                'emailFailed' => __('We saved your request, but we couldn’t email the estimate right now. One of our agents will follow up with it.', 'rechat-plugin'),
            ),
        ));
    }
}

/**
 * Load the stylesheet in <head> on pages that use a tool (renderers enqueue too,
 * but a late enqueue prints the CSS in the footer).
 */
function rch_mortgage_tools_maybe_enqueue_early()
{
    if (! is_singular()) {
        return;
    }
    $post = get_post();
    if (! $post) {
        return;
    }

    $content = (string) $post->post_content;
    $uses    = false;
    foreach (array_keys(rch_mortgage_tools_blocks()) as $name) {
        if (has_block($name, $post)) {
            $uses = true;
            break;
        }
    }
    if (! $uses) {
        foreach (array('rch_mortgage_calculator', 'rch_affordability_calculator', 'rch_mortgage_rates', 'rch_mortgages_page') as $tag) {
            if (has_shortcode($content, $tag)) {
                $uses = true;
                break;
            }
        }
    }

    if ($uses) {
        wp_enqueue_style('rch-mortgage-tools');
    }
}
add_action('wp_enqueue_scripts', 'rch_mortgage_tools_maybe_enqueue_early');

/**
 * Snake-case shortcode atts → camelCase block attributes for a tool.
 *
 * @param string $tool
 * @param array<string,mixed> $atts
 * @return array<string,mixed>
 */
function rch_mortgage_tools_shortcode_to_attrs($tool, $atts)
{
    $out    = array();
    $schema = rch_mortgage_tool_attribute_schema($tool);
    foreach ((array) $atts as $key => $value) {
        $key = strtolower((string) $key);
        if ($key === 'tags') {
            $out['selectedTagsFrom'] = $value;
            continue;
        }
        if ($key === 'class') {
            $out['class'] = sanitize_text_field((string) $value);
            continue;
        }
        $camel = lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $key))));
        if (isset($schema[$camel])) {
            $out[$camel] = $value;
        }
    }

    return $out;
}

add_shortcode('rch_mortgage_calculator', static function ($atts) {
    return rch_render_mortgage_calculator(rch_mortgage_tools_shortcode_to_attrs('calculator', $atts));
});

add_shortcode('rch_affordability_calculator', static function ($atts) {
    return rch_render_mortgage_affordability(rch_mortgage_tools_shortcode_to_attrs('affordability', $atts));
});

add_shortcode('rch_mortgage_rates', static function ($atts) {
    return rch_render_mortgage_rates(rch_mortgage_tools_shortcode_to_attrs('rates', $atts));
});

/**
 * [rch_mortgages_page] — the three tools in one page body. Unprefixed attributes
 * apply to every tool; calculator_*, affordability_*, rates_* target one tool
 * (e.g. calculator_lead_channel="…" rates_tags="Rates").
 *
 * @param array<string,mixed>|string $atts
 * @return string
 */
function rch_mortgages_page_shortcode($atts)
{
    $atts  = (array) $atts;
    $split = array('calculator' => array(), 'affordability' => array(), 'rates' => array());
    foreach ($atts as $key => $value) {
        $matched = false;
        foreach (array_keys($split) as $tool) {
            if (strpos((string) $key, $tool . '_') === 0) {
                $split[$tool][substr((string) $key, strlen($tool) + 1)] = $value;
                $matched = true;
            }
        }
        if (! $matched) {
            foreach (array_keys($split) as $tool) {
                if (! isset($split[$tool][$key])) {
                    $split[$tool][$key] = $value;
                }
            }
        }
    }

    $default = isset($atts['default_tab']) ? sanitize_key($atts['default_tab']) : 'calculator';
    $panels  = array(
        array('tool' => 'calculator', 'html' => rch_render_mortgage_calculator(rch_mortgage_tools_shortcode_to_attrs('calculator', $split['calculator']))),
        array('tool' => 'affordability', 'html' => rch_render_mortgage_affordability(rch_mortgage_tools_shortcode_to_attrs('affordability', $split['affordability']))),
        array('tool' => 'rates', 'html' => rch_render_mortgage_rates(rch_mortgage_tools_shortcode_to_attrs('rates', $split['rates']))),
    );

    $html  = '<div class="rch-mt-page">';
    $html .= rch_mortgage_tabs_html($panels, array('default' => $default));
    $html .= rch_mortgages_faq_html();
    $html .= '</div>';

    return $html;
}
add_shortcode('rch_mortgages_page', 'rch_mortgages_page_shortcode');

/**
 * FAQ entries shared by the shortcode page and the block pattern.
 *
 * @return array<int, array{0:string,1:string}>
 */
function rch_mortgages_faq_items()
{
    return array(
        array(
            __('How is my monthly mortgage payment calculated?', 'rechat-plugin'),
            __('Principal and interest use the standard amortization formula: payment = loan × r ÷ (1 − (1 + r)^−n), where r is the annual rate divided by 12 and n is the number of monthly payments. Property tax, homeowners insurance, PMI and HOA fees are added on top.', 'rechat-plugin'),
        ),
        array(
            __('What is PMI and when does it go away?', 'rechat-plugin'),
            __('Private mortgage insurance is usually required on conventional loans with less than 20% down. You can ask your lender to cancel it once you reach 20% equity, and it ends automatically when the balance reaches 78% of the original home value.', 'rechat-plugin'),
        ),
        array(
            __('What is a debt-to-income ratio?', 'rechat-plugin'),
            __('It is the share of your gross monthly income that goes to housing costs and other debt payments. Lenders generally like to see 36% or less; many will go up to 43% or higher for strong borrowers.', 'rechat-plugin'),
        ),
        array(
            __('Where do the mortgage rates come from?', 'rechat-plugin'),
            __('Rates are Freddie Mac’s weekly Primary Mortgage Market Survey national averages for conventional, conforming loans. Your own rate depends on your credit score, down payment, loan type and lender.', 'rechat-plugin'),
        ),
    );
}

/**
 * FAQ as <details> (shortcode page).
 *
 * @return string
 */
function rch_mortgages_faq_html()
{
    $html = '<section class="rch-mt rch-mt--faq"><div class="rch-mt__head"><h2 class="rch-mt__title">' . esc_html__('Mortgage questions, answered', 'rechat-plugin') . '</h2></div>';
    foreach (rch_mortgages_faq_items() as $item) {
        $html .= '<details class="rch-mt__faq"><summary>' . esc_html($item[0]) . '</summary><p>' . esc_html($item[1]) . '</p></details>';
    }
    return $html . '</section>';
}

/**
 * "Mortgages page" block pattern (Rechat category).
 */
function rch_mortgage_tools_register_pattern()
{
    if (! function_exists('register_block_pattern')) {
        return;
    }

    if (function_exists('register_block_pattern_category')) {
        register_block_pattern_category('rechat', array('label' => __('Rechat', 'rechat-plugin')));
    }

    $faq = '';
    foreach (rch_mortgages_faq_items() as $item) {
        $faq .= '<!-- wp:details {"className":"rch-mt__faq"} --><details class="wp-block-details rch-mt__faq"><summary>' . esc_html($item[0]) . '</summary>'
            . '<!-- wp:paragraph --><p>' . esc_html($item[1]) . '</p><!-- /wp:paragraph --></details><!-- /wp:details -->';
    }

    $content = '<!-- wp:paragraph {"className":"rch-mt-page__intro"} --><p class="rch-mt-page__intro">' . esc_html__('Estimate your monthly payment, find a price that fits your budget and check this week’s average mortgage rates — then talk to our team about your next move.', 'rechat-plugin') . '</p><!-- /wp:paragraph -->'
        . '<!-- wp:rch-rechat-plugin/mortgage-tools {"align":"wide"} -->'
        . '<!-- wp:rch-rechat-plugin/mortgage-calculator {"title":"Mortgage calculator"} /-->'
        . '<!-- wp:rch-rechat-plugin/mortgage-affordability {"title":"How much can I afford?"} /-->'
        . '<!-- wp:rch-rechat-plugin/mortgage-rates {"title":"Today’s rates"} /-->'
        . '<!-- /wp:rch-rechat-plugin/mortgage-tools -->'
        . '<!-- wp:group {"className":"rch-mt rch-mt--faq","layout":{"type":"constrained"}} --><div class="wp-block-group rch-mt rch-mt--faq">'
        . '<!-- wp:heading {"className":"rch-mt__title"} --><h2 class="wp-block-heading rch-mt__title">' . esc_html__('Mortgage questions, answered', 'rechat-plugin') . '</h2><!-- /wp:heading -->'
        . $faq . '</div><!-- /wp:group -->';

    register_block_pattern('rch-rechat-plugin/mortgages-page', array(
        'title'       => __('Mortgages page (tabbed calculator, affordability, rates)', 'rechat-plugin'),
        'description' => __('Mortgage Calculator, Affordability Calculator and Mortgage Rates with a short FAQ.', 'rechat-plugin'),
        'categories'  => array('rechat'),
        'blockTypes'  => array('core/post-content'),
        'content'     => $content,
    ));
}
add_action('init', 'rch_mortgage_tools_register_pattern');
