<?php

/**
 * Mortgage calculator on the single listing page.
 *
 * - "Est. $X/mo" under the price (listing-header.php), a link to the calculator.
 * - "Payment Calculator" section after the features (listing-features.php), prefilled with
 *   the list price, the HOA fee and (when the MLS has it) the annual tax.
 *
 * Both template parts are included from the plugin by every theme override of
 * listing-single-custom.php, so the section reaches overridden pages too. A theme can call
 * rch_listing_mortgage_section_html() earlier to move it; it prints once per page.
 *
 * Shown for listings for sale with a price; not for leases or sold / expired / withdrawn statuses.
 * Off: Rechat → General → Listing page, or the `rch_listing_mortgage_calculator_enabled` filter.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Site setting + filter.
 *
 * @return bool
 */
function rch_listing_mortgage_enabled()
{
    $on = (string) get_option('rch_listing_mortgage_calculator', '1') !== '0';

    /**
     * Show the mortgage calculator on single listing pages.
     *
     * @param bool $on
     */
    return (bool) apply_filters('rch_listing_mortgage_calculator_enabled', $on);
}

/**
 * Statuses that get no calculator (the home cannot be bought now).
 *
 * @return string[] Lower-case Rechat statuses.
 */
function rch_listing_mortgage_hidden_statuses()
{
    return (array) apply_filters('rch_listing_mortgage_hidden_statuses', array(
        'sold',
        'leased',
        'closed',
        'expired',
        'withdrawn',
        'withdrawn sublisting',
        'cancelled',
        'canceled',
        'temp off market',
    ));
}

/**
 * Monthly HOA fee from the listing (association_fee + association_fee_frequency).
 *
 * @param array<string,mixed> $listing_detail
 * @return float 0 when unknown.
 */
function rch_listing_mortgage_monthly_hoa(array $listing_detail)
{
    $fee = $listing_detail['association_fee'] ?? ($listing_detail['property']['association_fee'] ?? null);
    if (! is_numeric($fee) || (float) $fee <= 0) {
        return 0.0;
    }
    $freq = strtolower(trim((string) ($listing_detail['association_fee_frequency'] ?? ($listing_detail['property']['association_fee_frequency'] ?? ''))));
    $freq = preg_replace('/[^a-z]/', '', $freq);

    $per_month = array(
        ''             => 1,  // most MLSs report monthly when the frequency is left blank
        'monthly'      => 1,
        'month'        => 1,
        'bimonthly'    => 2,  // every two months
        'quarterly'    => 3,
        'quarter'      => 3,
        'semiannually' => 6,
        'semiannual'   => 6,
        'annually'     => 12,
        'annual'       => 12,
        'yearly'       => 12,
    );
    if (! isset($per_month[ $freq ])) {
        return 0.0; // unknown frequency: better no HOA line than a wrong one
    }

    return round((float) $fee / $per_month[ $freq ]);
}

/**
 * Everything the listing calculator and the header estimate need, or null when the listing
 * gets no calculator.
 *
 * @param mixed $listing_detail
 * @return array<string,mixed>|null {
 *     @type array  $atts     Calculator attributes for rch_render_mortgage_calculator().
 *     @type float  $monthly  Estimated monthly payment (rounded, as the calculator shows it).
 * }
 */
function rch_listing_mortgage_context($listing_detail)
{
    static $cache = array();

    if (! is_array($listing_detail) || ! rch_listing_mortgage_enabled()) {
        return null;
    }
    $key = (string) ($listing_detail['id'] ?? '');
    if ($key !== '' && array_key_exists($key, $cache)) {
        return $cache[ $key ];
    }

    $ctx = rch_listing_mortgage_build_context($listing_detail);

    /**
     * Change or drop (return null) the calculator for one listing.
     *
     * @param array<string,mixed>|null $ctx
     * @param array<string,mixed>      $listing_detail
     */
    $ctx = apply_filters('rch_listing_mortgage_context', $ctx, $listing_detail);
    $ctx = is_array($ctx) ? $ctx : null;

    if ($key !== '') {
        $cache[ $key ] = $ctx;
    }

    return $ctx;
}

/**
 * @param array<string,mixed> $listing_detail
 * @return array<string,mixed>|null
 */
function rch_listing_mortgage_build_context(array $listing_detail)
{
    $price = $listing_detail['price'] ?? ($listing_detail['formatted']['price']['value'] ?? null);
    if (! is_numeric($price) || (float) $price < 10000) {
        return null;
    }
    $price = (float) $price;

    // Rentals: the price is a monthly rent.
    $transaction = strtolower((string) ($listing_detail['transaction_type'] ?? ''));
    $type        = strtolower((string) ($listing_detail['property']['property_type'] ?? ''));
    if (strpos($transaction, 'lease') !== false || strpos($transaction, 'rent') !== false || strpos($type, 'lease') !== false) {
        return null;
    }

    $status = strtolower(trim((string) ($listing_detail['status'] ?? '')));
    if ($status !== '' && in_array($status, rch_listing_mortgage_hidden_statuses(), true)) {
        return null;
    }

    $defaults = rch_mortgage_tool_normalize_atts('calculator', array());
    $help     = array();

    // Property tax: the MLS figure is the current owner's bill — a starting point, editable.
    $tax_rate   = $defaults['propertyTaxRate'];
    $annual_tax = $listing_detail['annual_tax'] ?? ($listing_detail['formatted']['annual_tax']['value'] ?? null);
    if (is_numeric($annual_tax) && (float) $annual_tax > 0) {
        $rate = (float) $annual_tax / $price * 100;
        if ($rate >= 0.05 && $rate <= 5) {
            $tax_rate        = round($rate, 2);
            $help['taxRate'] = sprintf(
                /* translators: %s: annual tax amount */
                __('per year, of the home price · MLS tax record: %s/yr', 'rechat-plugin'),
                rch_mortgage_money((float) $annual_tax)
            );
        }
    }

    $hoa = rch_listing_mortgage_monthly_hoa($listing_detail);
    if ($hoa > 0) {
        $help['hoa'] = __('per month · from this listing', 'rechat-plugin');
    }

    // Price slider: half to one and a half times the list price, in round steps.
    $step = 100000;
    foreach (array(1000, 2500, 5000, 10000, 25000, 50000, 100000) as $nice) {
        if ($nice >= $price / 200) {
            $step = $nice;
            break;
        }
    }
    $min  = max($step, floor($price * 0.5 / $step) * $step);
    $max  = ceil($price * 1.5 / $step) * $step;

    list($channel, $tags) = rch_listing_mortgage_lead_routing();

    $listing_id = (string) ($listing_detail['id'] ?? '');
    $atts = array(
        'title'              => '',
        'homePrice'          => $price,
        'downPaymentPercent' => $defaults['downPaymentPercent'],
        'propertyTaxRate'    => $tax_rate,
        'hoa'                => $hoa,
        'showAmortization'   => false,
        'ctaHeading'         => __('Want to lower this payment?', 'rechat-plugin'),
        'ctaText'            => __('Get this estimate by email, with tips from our team that could bring it down.', 'rechat-plugin'),
        'leadSource'         => __('Listing Mortgage Calculator', 'rechat-plugin'),
        'leadChannel'        => $channel,
        'selectedTagsFrom'   => $tags,
        'className'          => 'rch-mt--listing',
        'listing'            => array(
            'listingId'  => $listing_id,
            'mlsNumber'  => (string) ($listing_detail['mls_number'] ?? ''),
            'assignee'   => rch_listing_mortgage_offmarket_assignee(),
            'priceRange' => array($min, $max, $step),
            'priceHint'  => sprintf(
                /* translators: %s: list price */
                __('List price %s · change it to try an offer', 'rechat-plugin'),
                rch_mortgage_money($price)
            ),
            'help'       => $help,
        ),
    );

    /**
     * Calculator attributes on the listing page (e.g. downPaymentPercent, loanTerm,
     * insuranceRate, showAmortization, ctaEnabled).
     *
     * @param array<string,mixed> $atts
     * @param array<string,mixed> $listing_detail
     */
    $atts = (array) apply_filters('rch_listing_mortgage_calculator_atts', $atts, $listing_detail);

    // Same numbers the calculator paints first (header estimate must match it).
    $a = rch_mortgage_tool_normalize_atts('calculator', $atts);
    list($rate) = rch_mortgage_tool_rate($a);
    $b = rch_mortgage_payment_breakdown(array(
        'price'    => $a['homePrice'],
        'down'     => $a['homePrice'] * min(100, max(0, $a['downPaymentPercent'])) / 100,
        'rate'     => $rate,
        'term'     => $a['loanTerm'],
        'tax_rate' => $a['propertyTaxRate'],
        'ins_rate' => $a['insuranceRate'],
        'pmi_rate' => $a['pmiRate'],
        'hoa'      => $a['hoa'],
    ));
    $parts = rch_mortgage_rounded_parts($b);

    return array(
        'atts'    => $atts,
        'monthly' => (float) $parts['total'],
    );
}

/**
 * Lead channel + tags as the listing inquiry form uses them (listing-scripts.php): this
 * site's Rechat → General defaults, on a sub-site the main site's when empty.
 *
 * @return array{0:string,1:array<int,string>}
 */
function rch_listing_mortgage_lead_routing()
{
    $channel = (string) get_option('rch_lead_channels', '');
    $tags    = get_option('rch_selected_tags', array());

    if (is_multisite() && ! is_main_site()) {
        $tags_empty = ! is_array($tags) ? trim((string) $tags) === '' || trim((string) $tags) === '[]' : $tags === array();
        if ($channel === '' || $tags_empty) {
            switch_to_blog((int) get_main_site_id());
            if ($channel === '') {
                $channel = (string) get_option('rch_lead_channels', '');
            }
            if ($tags_empty) {
                $tags = get_option('rch_selected_tags', array());
            }
            restore_current_blog();
        }
    }

    if (function_exists('rch_leads_form_normalize_talk_tags')) {
        $tags = rch_leads_form_normalize_talk_tags($tags);
    } else {
        $tags = array_values(array_filter(array_map('sanitize_text_field', array_map('strval', (array) $tags)), 'strlen'));
    }

    return array(sanitize_text_field($channel), $tags);
}

/**
 * Off Market single: the agent picked in the listing's meta box gets the lead.
 *
 * @return string
 */
function rch_listing_mortgage_offmarket_assignee()
{
    if (! is_singular('off_market')) {
        return '';
    }
    $agent_id = (int) get_post_meta(get_the_ID(), 'agent_id', true);

    return $agent_id ? sanitize_email((string) get_post_meta($agent_id, 'email', true)) : '';
}

/**
 * "Est. $X/mo" link under the price.
 *
 * @param mixed $listing_detail
 * @return string
 */
function rch_listing_mortgage_estimate_html($listing_detail)
{
    $ctx = rch_listing_mortgage_context($listing_detail);
    if (! $ctx || $ctx['monthly'] <= 0) {
        return '';
    }
    rch_mortgage_tools_enqueue_assets();

    $value = sprintf(__('%s/mo', 'rechat-plugin'), rch_mortgage_money($ctx['monthly']));

    return '<a class="rch-listing-est-payment" href="#rch-listing-mortgage" data-rch-est-payment>'
        . '<svg class="rch-listing-est-payment__icon" width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><rect x="2.5" y="1.5" width="11" height="13" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.2"/><path d="M5 4.5h6M5 8h1M7.5 8h1M10 8h1M5 10.5h1M7.5 10.5h1M10 10.5h1" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>'
        . '<span class="rch-listing-est-payment__label">' . esc_html__('Est. payment', 'rechat-plugin') . '</span> '
        . '<span class="rch-listing-est-payment__value" data-rch-est-payment-value>' . esc_html($value) . '</span>'
        . '<span class="rch-listing-est-payment__cta">' . esc_html__('Calculate', 'rechat-plugin') . '</span>'
        . '</a>';
}

/**
 * "Payment Calculator" section (prints once per page).
 *
 * @param mixed $listing_detail
 * @return string
 */
function rch_listing_mortgage_section_html($listing_detail)
{
    static $done = false;
    if ($done) {
        return '';
    }
    $ctx = rch_listing_mortgage_context($listing_detail);
    if (! $ctx) {
        return '';
    }
    $done = true;

    $title = (string) apply_filters('rch_listing_mortgage_title', __('Payment Calculator', 'rechat-plugin'));

    ob_start();
    ?>
    <div class="rch-listing-mortgage" id="rch-listing-mortgage" tabindex="-1" data-rch-listing-mortgage>
        <div class="facilities-in-single-houses rch-listing-mortgage__head">
            <h2><?php echo esc_html($title); ?></h2>
            <p class="rch-listing-mortgage__lede"><?php esc_html_e('Your estimated monthly cost for this home. Change the price, down payment, rate or term to fit your plans.', 'rechat-plugin'); ?></p>
        </div>
        <?php echo rch_render_mortgage_calculator($ctx['atts']); // phpcs:ignore WordPress.Security.EscapeOutput ?>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Stylesheet in <head> on listing pages (the estimate prints before any renderer runs).
 */
function rch_listing_mortgage_enqueue_early()
{
    if ((get_query_var('listing_detail') || is_singular('off_market')) && rch_listing_mortgage_enabled()) {
        wp_enqueue_style('rch-mortgage-tools');
    }
}
add_action('wp_enqueue_scripts', 'rch_listing_mortgage_enqueue_early');
