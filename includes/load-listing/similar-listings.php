<?php

/**
 * "More Homes Like This" on the single listing page.
 *
 * The page prints an empty, hidden section (listing-modal.php, so it also runs under every
 * theme override of listing-single-custom.php) with the facts of the home. After load,
 * assets/js/rch-similar-listings.js asks GET /wp-json/rechat/v1/similar-listings, which:
 *   1. searches Rechat (/valerts, the site's brand = its MLS feeds) for homes for sale (or for
 *      rent, when this one is a rental) around the home, in a price band, ±1 bedroom;
 *      the area and band widen in steps until there are enough;
 *   2. drops this home and MLS duplicates (same address from two feeds), ranks the rest by
 *      price, distance, beds, size and property subtype, keeps the best 8;
 *   3. returns cards with the SDK listing card markup (.rechat-listing-card …), so the SDK
 *      stylesheet and each theme's own card styling apply.
 * Results are cached per home for 6 hours. No results: the section stays hidden.
 *
 * Off: Rechat → General → Listing Page, or the `rch_similar_listings_enabled` filter.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

define('RCH_SIMILAR_LISTINGS_MAX', 8);

/**
 * @return bool
 */
function rch_similar_listings_enabled()
{
    $on = (string) get_option('rch_listing_similar_homes', '1') !== '0';

    /**
     * Show "More Homes Like This" on single listing pages.
     *
     * @param bool $on
     */
    return (bool) apply_filters('rch_similar_listings_enabled', $on);
}

/**
 * Search inputs taken from the listing on the page (null = not enough data).
 *
 * @param mixed $listing_detail
 * @return array<string,mixed>|null
 */
function rch_similar_listings_query_from_listing($listing_detail)
{
    if (! is_array($listing_detail) || empty($listing_detail['id'])) {
        return null;
    }
    // Off Market posts are not in Rechat search.
    if (strpos((string) $listing_detail['id'], 'off-market-') === 0) {
        return null;
    }

    $loc = $listing_detail['property']['address']['location'] ?? ($listing_detail['location'] ?? null);
    $lat = is_array($loc) ? ($loc['latitude'] ?? null) : null;
    $lng = is_array($loc) ? ($loc['longitude'] ?? null) : null;
    $price = $listing_detail['price'] ?? ($listing_detail['formatted']['price']['value'] ?? null);
    if (! is_numeric($lat) || ! is_numeric($lng) || ! is_numeric($price) || (float) $price <= 0) {
        return null;
    }

    $prop        = (array) ($listing_detail['property'] ?? array());
    $type        = (string) ($prop['property_type'] ?? '');
    $transaction = strtolower((string) ($listing_detail['transaction_type'] ?? ''));
    $is_lease    = stripos($type, 'lease') !== false || strpos($transaction, 'lease') !== false || strpos($transaction, 'rent') !== false;
    if ($type === '') {
        $type = $is_lease ? 'Residential Lease' : 'Residential';
    }

    $city = (string) ($listing_detail['property']['address']['city'] ?? ($listing_detail['address']['city'] ?? ''));
    $state = (string) ($listing_detail['property']['address']['state'] ?? ($listing_detail['address']['state'] ?? ''));

    return array(
        'id'      => (string) $listing_detail['id'],
        'lat'     => round((float) $lat, 5),
        'lng'     => round((float) $lng, 5),
        'price'   => (float) $price,
        'beds'    => is_numeric($prop['bedroom_count'] ?? null) ? (int) $prop['bedroom_count'] : null,
        'sqm'     => is_numeric($prop['square_meters'] ?? null) ? (float) $prop['square_meters'] : null,
        'type'    => $type,
        'subtype' => (string) ($prop['property_subtype'] ?? ''),
        'lease'   => $is_lease,
        'city'    => $city,
        'state'   => $state,
    );
}

/**
 * Hidden section the script fills (printed once per page).
 *
 * @param mixed $listing_detail
 * @return string
 */
function rch_similar_listings_section_html($listing_detail)
{
    static $done = false;
    if ($done || ! rch_similar_listings_enabled()) {
        return '';
    }
    $q = rch_similar_listings_query_from_listing($listing_detail);
    if (! $q) {
        return '';
    }
    $done = true;

    wp_enqueue_style('rch-similar-listings');
    wp_enqueue_script('rch-similar-listings');

    $endpoint = add_query_arg(array(
        'id'      => $q['id'],
        'lat'     => $q['lat'],
        'lng'     => $q['lng'],
        'price'   => round($q['price']),
        'beds'    => $q['beds'] === null ? '' : $q['beds'],
        'sqm'     => $q['sqm'] === null ? '' : round($q['sqm']),
        'type'    => $q['type'],
        'subtype' => $q['subtype'],
    ), rest_url('rechat/v1/similar-listings'));

    $title = (string) apply_filters('rch_similar_listings_title', __('More Homes Like This', 'rechat-plugin'), $listing_detail);
    $sub   = $q['lease']
        ? __('Rentals with a similar price, size and location.', 'rechat-plugin')
        : __('Homes for sale with a similar price, size and location.', 'rechat-plugin');

    $more_url = rch_similar_listings_more_url($q);

    // Same SDK look switches as <rechat-root> (color mode, compact theme, sharp corners).
    $look = '';
    if (function_exists('rch_get_rechat_color_mode')) {
        $look .= ' color-mode="' . esc_attr(rch_get_rechat_color_mode()) . '"';
    }
    if (function_exists('rch_get_rechat_ui_theme') && rch_get_rechat_ui_theme() === 'compact') {
        $look .= ' data-theme="compact"';
    }
    if (function_exists('rch_get_rechat_ui_radii') && rch_get_rechat_ui_radii() === 'sharp') {
        $look .= ' data-radii="sharp"';
    }

    ob_start();
    ?>
    <div class="container rch-similar-wrap" data-rch-similar data-endpoint="<?php echo esc_url($endpoint); ?>" hidden>
        <div class="rch-similar"<?php echo $look; // phpcs:ignore WordPress.Security.EscapeOutput ?> aria-labelledby="rch-similar-title" role="region">
            <div class="facilities-in-single-houses rch-similar__head">
                <div class="rch-similar__heading">
                    <h2 id="rch-similar-title"><?php echo esc_html($title); ?></h2>
                    <p class="rch-similar__sub"><?php echo esc_html($sub); ?></p>
                </div>
                <div class="rch-similar__actions">
                    <?php if ($more_url !== '') : ?>
                        <a class="rch-similar__more" href="<?php echo esc_url($more_url); ?>"><?php esc_html_e('See more homes', 'rechat-plugin'); ?></a>
                    <?php endif; ?>
                    <div class="rch-similar__nav" data-rch-similar-nav hidden>
                        <button type="button" class="rch-similar__arrow" data-rch-similar-prev aria-label="<?php esc_attr_e('Previous homes', 'rechat-plugin'); ?>">
                            <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M12.5 4.5 7 10l5.5 5.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                        <button type="button" class="rch-similar__arrow" data-rch-similar-next aria-label="<?php esc_attr_e('Next homes', 'rechat-plugin'); ?>">
                            <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M7.5 4.5 13 10l-5.5 5.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </div>
                </div>
            </div>
            <ul class="rch-similar__track" data-rch-similar-list></ul>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * "See more homes": the Active Listings page around the home, in the price band, with the beds.
 *
 * @param array<string,mixed> $q
 * @return string
 */
function rch_similar_listings_more_url(array $q)
{
    if ($q['lease'] || ! function_exists('rch_mortgage_listings_url')) {
        return '';
    }
    $page = rch_mortgage_listings_url(array());
    if ($page === '') {
        return '';
    }
    $args = array(
        'minimum_price' => (int) (floor($q['price'] * 0.75 / 1000) * 1000),
        'maximum_price' => (int) (ceil($q['price'] * 1.25 / 1000) * 1000),
    );
    if ($q['beds']) {
        $args['minimum_bedrooms'] = max(1, $q['beds'] - 1);
    }
    // Map centred on the home (the search follows the map); a text search on the city name
    // also matches look-alike places ("North Miami Beach").
    $args['map_latitude']  = $q['lat'];
    $args['map_longitude'] = $q['lng'];
    $args['map_zoom']      = 14;

    return (string) apply_filters('rch_similar_listings_more_url', add_query_arg(array_map('rawurlencode', $args), $page), $q);
}

/* ---------- REST: pick the homes ---------- */

add_action('rest_api_init', static function () {
    register_rest_route('rechat/v1', '/similar-listings', array(
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => 'rch_similar_listings_rest',
        'args'                => array(
            'id'      => array('type' => 'string', 'required' => true),
            'lat'     => array('type' => 'number', 'required' => true, 'minimum' => -90, 'maximum' => 90),
            'lng'     => array('type' => 'number', 'required' => true, 'minimum' => -180, 'maximum' => 180),
            'price'   => array('type' => 'number', 'required' => true, 'minimum' => 1),
            'beds'    => array('type' => 'string', 'default' => ''),
            'sqm'     => array('type' => 'string', 'default' => ''),
            'type'    => array('type' => 'string', 'default' => 'Residential'),
            'subtype' => array('type' => 'string', 'default' => ''),
        ),
    ));
});

/**
 * @param WP_REST_Request $request
 * @return WP_REST_Response
 */
function rch_similar_listings_rest($request)
{
    if (! rch_similar_listings_enabled()) {
        return new WP_REST_Response(array('count' => 0, 'html' => ''), 200);
    }

    $type = sanitize_text_field((string) $request['type']);
    $q = array(
        'id'      => preg_replace('/[^a-zA-Z0-9-]/', '', (string) $request['id']),
        'lat'     => round((float) $request['lat'], 4),
        'lng'     => round((float) $request['lng'], 4),
        'price'   => (float) $request['price'],
        'beds'    => is_numeric($request['beds']) ? (int) $request['beds'] : null,
        'sqm'     => is_numeric($request['sqm']) ? (float) $request['sqm'] : null,
        'type'    => in_array($type, array('Residential', 'Residential Lease', 'Lots & Acreage', 'Commercial', 'Multi-Family'), true) ? $type : 'Residential',
        'subtype' => sanitize_text_field((string) $request['subtype']),
    );

    $key    = 'rch_similar_' . md5(get_current_blog_id() . '|' . wp_json_encode($q) . '|' . get_option('rch_rechat_brand_id'));
    $cached = get_transient($key);
    if (! is_array($cached)) {
        $failed = false;
        $rows   = rch_similar_listings_find($q, $failed);
        $cached = array(
            'count' => count($rows),
            'html'  => rch_similar_listings_cards_html($rows),
        );
        // A failed search is not kept (next visitor tries again); no matches are re-checked hourly.
        if ($rows) {
            set_transient($key, $cached, 6 * HOUR_IN_SECONDS);
        } elseif (! $failed) {
            set_transient($key, $cached, HOUR_IN_SECONDS);
        }
    }

    $response = new WP_REST_Response($cached, 200);
    $response->header('Cache-Control', 'public, max-age=1800');

    return $response;
}

/**
 * Search in widening steps, then rank.
 *
 * @param array<string,mixed> $q
 * @param bool $failed Set to true when a Rechat request failed.
 * @return array<int,array<string,mixed>> Compact listing rows, best first.
 */
function rch_similar_listings_find(array $q, &$failed = false)
{
    // [half-size of the search box in degrees of latitude (~1.6 / 4 / 12 miles), price band].
    $steps = (array) apply_filters('rch_similar_listings_search_steps', array(
        array(0.025, 0.25),
        array(0.06, 0.35),
        array(0.18, 0.5),
    ), $q);

    $seen = array();
    $pool = array();
    foreach ($steps as $step) {
        list($half, $band) = $step;
        $found = rch_similar_listings_search($q, (float) $half, (float) $band);
        if ($found === null) {
            $failed = true;
            break;
        }
        foreach ($found as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '' || $id === $q['id'] || isset($seen[ $id ])) {
                continue;
            }
            $seen[ $id ] = true;
            $pool[]      = $row;
        }
        if (count(rch_similar_listings_dedupe($pool, $q)) >= 4) {
            break;
        }
    }

    $pool = rch_similar_listings_dedupe($pool, $q);
    foreach ($pool as $i => $row) {
        $pool[ $i ]['_score'] = rch_similar_listings_score($row, $q);
    }
    usort($pool, static function ($a, $b) {
        return $a['_score'] <=> $b['_score'];
    });

    return array_slice($pool, 0, (int) apply_filters('rch_similar_listings_max', RCH_SIMILAR_LISTINGS_MAX));
}

/**
 * One /valerts search.
 *
 * @param array<string,mixed> $q
 * @param float $half Box half-size (degrees latitude).
 * @param float $band Price band (fraction).
 * @return array<int,array<string,mixed>>|null Null when the request failed.
 */
function rch_similar_listings_search(array $q, $half, $band)
{
    $lat_half = $half;
    $lng_half = $half / max(0.2, cos(deg2rad($q['lat'])));
    $lat = $q['lat'];
    $lng = $q['lng'];

    $body = array(
        'limit'            => 40,
        'listing_statuses' => array('Active', 'Coming Soon'),
        'property_types'   => array($q['type']),
        'minimum_price'    => (int) floor($q['price'] * (1 - $band)),
        'maximum_price'    => (int) ceil($q['price'] * (1 + $band)),
        'points'           => array(
            array('latitude' => $lat + $lat_half, 'longitude' => $lng - $lng_half),
            array('latitude' => $lat + $lat_half, 'longitude' => $lng + $lng_half),
            array('latitude' => $lat - $lat_half, 'longitude' => $lng + $lng_half),
            array('latitude' => $lat - $lat_half, 'longitude' => $lng - $lng_half),
            array('latitude' => $lat + $lat_half, 'longitude' => $lng - $lng_half),
        ),
    );
    if ($q['beds'] !== null && $q['beds'] > 0) {
        $body['minimum_bedrooms'] = max(0, $q['beds'] - 1);
        $body['maximum_bedrooms'] = $q['beds'] + 1;
    }

    /**
     * Rechat /valerts body for one search step.
     *
     * @param array<string,mixed> $body
     * @param array<string,mixed> $q
     */
    $body = (array) apply_filters('rch_similar_listings_search_body', $body, $q);

    $response = wp_remote_post(rtrim(RECHAT_API_BASE_URL, '/') . '/valerts?order_by[]=-list_date', array(
        'headers' => array(
            'Content-Type'   => 'application/json',
            'X-RECHAT-BRAND' => (string) get_option('rch_rechat_brand_id'),
            'Authorization'  => 'Bearer ' . get_option('rch_rechat_access_token'),
        ),
        'body'    => wp_json_encode($body),
        'timeout' => 15,
    ));
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return null;
    }
    $json = json_decode(wp_remote_retrieve_body($response), true);
    if (! is_array($json)) {
        return null;
    }

    return (isset($json['data']) && is_array($json['data'])) ? $json['data'] : array();
}

/**
 * One row per address (the same home can come from two MLS feeds); keep the row with a photo.
 *
 * @param array<int,array<string,mixed>> $rows
 * @param array<string,mixed> $q
 * @return array<int,array<string,mixed>>
 */
function rch_similar_listings_dedupe(array $rows, array $q)
{
    $by = array();
    foreach ($rows as $row) {
        $addr = (array) ($row['address'] ?? array());
        $key  = strtolower(preg_replace('/[^a-z0-9]/i', '', (string) ($addr['street_address'] ?? '') . ($addr['postal_code'] ?? '')));
        if ($key === '') {
            $key = (string) ($row['id'] ?? '');
        }
        if (! isset($by[ $key ]) || (empty($by[ $key ]['cover_image_url']) && ! empty($row['cover_image_url']))) {
            $by[ $key ] = $row;
        }
    }

    return array_values($by);
}

/**
 * Lower = more alike.
 *
 * @param array<string,mixed> $row
 * @param array<string,mixed> $q
 * @return float
 */
function rch_similar_listings_score(array $row, array $q)
{
    $p     = (array) ($row['compact_property'] ?? array());
    $price = (float) ($row['price'] ?? 0);
    $score = $price > 0 ? abs(log($price / $q['price'])) * 4 : 3;

    $lat = (float) ($row['location']['latitude'] ?? $q['lat']);
    $lng = (float) ($row['location']['longitude'] ?? $q['lng']);
    $km  = 111 * sqrt(pow($lat - $q['lat'], 2) + pow(($lng - $q['lng']) * cos(deg2rad($q['lat'])), 2));
    $score += $km / 4;

    if ($q['beds'] !== null && is_numeric($p['bedroom_count'] ?? null)) {
        $score += abs((int) $p['bedroom_count'] - $q['beds']) * 0.5;
    }
    if ($q['sqm'] && is_numeric($p['square_meters'] ?? null) && (float) $p['square_meters'] > 0) {
        $score += abs(log((float) $p['square_meters'] / $q['sqm'])) * 1.5;
    }
    if ($q['subtype'] !== '' && strcasecmp((string) ($p['property_subtype'] ?? ''), $q['subtype']) !== 0) {
        $score += 0.8;
    }
    if (empty($row['cover_image_url'])) {
        $score += 2;
    }

    return (float) apply_filters('rch_similar_listings_score', $score, $row, $q);
}

/* ---------- Cards (SDK markup) ---------- */

/**
 * @param array<int,array<string,mixed>> $rows
 * @return string
 */
function rch_similar_listings_cards_html(array $rows)
{
    $out = '';
    foreach ($rows as $row) {
        $out .= rch_similar_listings_card_html($row);
    }

    return $out;
}

/**
 * Detail page URL (same pattern as the SDK's listing_hyperlink_href).
 *
 * @param array<string,mixed> $row
 * @return string
 */
function rch_similar_listings_url(array $row)
{
    $addr   = (array) ($row['address'] ?? array());
    $city   = sanitize_title((string) ($addr['city'] ?? ''));
    $street = sanitize_title((string) ($addr['street_address'] ?? ''));
    $id     = rawurlencode((string) $row['id']);

    if ($city !== '' && $street !== '') {
        return home_url('/listing-detail/' . $city . '/' . $street . '/' . $id . '/');
    }

    return home_url('/listing-detail/' . ($street !== '' ? $street : 'listing') . '/' . $id . '/');
}

/**
 * Status badge colour (as the SDK paints it).
 *
 * @param string $status
 * @return string
 */
function rch_similar_listings_status_color($status)
{
    $s = strtolower($status);
    if (strpos($s, 'coming') !== false) {
        return 'rgb(37, 99, 235)';
    }
    if (strpos($s, 'pending') !== false || strpos($s, 'contract') !== false || strpos($s, 'contingent') !== false) {
        return 'rgb(234, 133, 0)';
    }

    return 'rgb(0, 139, 70)';
}

/**
 * One card: the SDK's .rechat-listing-card--default markup (no favourite / photo buttons).
 *
 * @param array<string,mixed> $row Compact listing from /valerts.
 * @return string
 */
function rch_similar_listings_card_html(array $row)
{
    $p      = (array) ($row['compact_property'] ?? array());
    $addr   = (array) ($row['address'] ?? array());
    $status = (string) ($row['formatted']['original_mls_status_label']['text'] ?? ($row['status'] ?? ''));
    $price  = (string) ($row['formatted']['price']['text'] ?? ('$' . number_format((float) ($row['price'] ?? 0))));
    if (stripos((string) ($p['property_type'] ?? ''), 'lease') !== false && stripos($price, '/mo') === false) {
        $price .= __('/mo', 'rechat-plugin');
    }
    $street = (string) ($addr['street_address'] ?? '');
    $place  = trim(implode(', ', array_filter(array((string) ($addr['city'] ?? ''), trim(($addr['state'] ?? '') . ' ' . ($addr['postal_code'] ?? ''))))));
    $full   = trim($street . ($street !== '' && $place !== '' ? ', ' : '') . $place);

    $facts = array();
    if (is_numeric($p['bedroom_count'] ?? null)) {
        $facts[] = sprintf(_n('%s Bed', '%s Beds', (int) $p['bedroom_count'], 'rechat-plugin'), number_format_i18n((int) $p['bedroom_count']));
    }
    $baths = (int) ($p['full_bathroom_count'] ?? 0) + 0.5 * (int) ($p['half_bathroom_count'] ?? 0);
    if ($baths <= 0 && is_numeric($p['bathroom_count'] ?? null)) {
        $baths = (float) $p['bathroom_count'];
    }
    if ($baths > 0) {
        $facts[] = sprintf(__('%s Baths', 'rechat-plugin'), rtrim(rtrim(number_format($baths, 1), '0'), '.'));
    }
    if (is_numeric($p['square_meters'] ?? null) && (float) $p['square_meters'] > 0) {
        $facts[] = sprintf(__('%s Sq Ft', 'rechat-plugin'), number_format(round((float) $p['square_meters'] * 10.7639)));
    }

    $mls = trim((string) ($row['mls_display_name'] ?? '') . ' ' . (string) ($row['mls_number'] ?? ''));
    $img = (string) ($row['cover_image_url'] ?? '');

    ob_start();
    ?>
    <li class="rch-similar__item rechat-listings-list__item">
        <a class="rechat-component listing-card__hyperlink" href="<?php echo esc_url(rch_similar_listings_url($row)); ?>">
            <div class="rechat-listing-card rechat-listing-card--default">
                <div class="rechat-listing-card__media">
                    <span class="rechat-listing-card__photo">
                        <?php if ($img !== '') : ?>
                            <img class="rechat-listing-card__photo-image" src="<?php echo esc_url($img); ?>" alt="<?php echo esc_attr($full); ?>" loading="lazy" decoding="async" />
                        <?php endif; ?>
                    </span>
                    <?php if ($status !== '') : ?>
                        <div class="rechat-listing-card__media-top">
                            <span class="rechat-listing-status-badge" style="background-color: <?php echo esc_attr(rch_similar_listings_status_color($status)); ?>;"><?php echo esc_html($status); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
                <div class="rechat-listing-card__content">
                    <div class="rechat-listing-card__price-row">
                        <span class="rechat-listing-card__price"><?php echo esc_html($price); ?></span>
                    </div>
                    <div class="rechat-listing-card__details">
                        <?php if ($facts) : ?>
                            <div class="rechat-listing-card__property-info">
                                <?php foreach ($facts as $i => $fact) : ?>
                                    <?php if ($i > 0) : ?><span aria-hidden="true" class="rechat-listing-card__property-info-separator"></span><?php endif; ?>
                                    <span class="rechat-listing-card__property-info-item"><?php echo esc_html($fact); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($full !== '') : ?>
                            <div class="rechat-listing-card__address"><?php echo esc_html($full); ?></div>
                        <?php endif; ?>
                    </div>
                    <?php if ($mls !== '') : ?>
                        <div class="rechat-listing-card__mls"><?php echo esc_html($mls); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </a>
    </li>
    <?php
    return (string) ob_get_clean();
}

/* ---------- Assets ---------- */

add_action('wp_enqueue_scripts', static function () {
    $css = RCH_PLUGIN_DIR . 'assets/css/rch-similar-listings.css';
    $js  = RCH_PLUGIN_DIR . 'assets/js/rch-similar-listings.js';
    wp_register_style('rch-similar-listings', RCH_PLUGIN_URL . 'assets/css/rch-similar-listings.css', array(), RCH_VERSION . '.' . (file_exists($css) ? filemtime($css) : 0));
    wp_register_script('rch-similar-listings', RCH_PLUGIN_URL . 'assets/js/rch-similar-listings.js', array(), RCH_VERSION . '.' . (file_exists($js) ? filemtime($js) : 0), true);

    // In <head> on listing pages (the section prints after the main content).
    if (get_query_var('listing_detail') && rch_similar_listings_enabled()) {
        wp_enqueue_style('rch-similar-listings');
    }
}, 5);
