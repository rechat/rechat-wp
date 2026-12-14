<?php
/**
 * Listing Share — "Share" button on the single listing page + link previews.
 *
 * 1. Button: rendered by the listing header template part (so theme overrides of
 *    listing-single-custom.php that include the plugin parts get it too). Opens a
 *    panel: Text message, Email, WhatsApp, Facebook, Copy link and — where the
 *    browser has the Web Share API (phones, Safari) — "More apps" (native sheet).
 *    Themes / custom templates can print it with rch_listing_share_button().
 * 2. Link previews: on /listing-detail/ pages the title, description, canonical,
 *    Open Graph and Twitter tags describe THE LISTING (address, price, cover photo,
 *    exact listing URL). The page is a virtual route (index.php?listing_detail=1),
 *    so SEO plugins treat it as the front page and would print the homepage title,
 *    image and URL. Handled for: no SEO plugin (auto-meta-tags.php), Rank Math, Yoast.
 *
 * Filters: rch_listing_share_enabled (bool, $listing), rch_listing_share_data (array, $listing),
 *          rch_listing_share_networks (array of ids), rch_listing_share_meta_enabled (bool).
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit();
}

/**
 * Remember the listing rendered on this request (set by fetch-single-listing.php before get_header()).
 *
 * @param array  $listing Listing payload from the API.
 * @param string $url     Canonical listing URL.
 * @return void
 */
function rch_listing_share_set_current(array $listing, $url)
{
    $GLOBALS['rch_listing_share_current'] = [
        'listing' => $listing,
        'url'     => (string) $url,
    ];
}

/**
 * The listing rendered on this request, if any.
 *
 * @return array|null [ 'listing' => array, 'url' => string ]
 */
function rch_listing_share_current()
{
    if (empty($GLOBALS['rch_listing_share_current']['listing']) || ! is_array($GLOBALS['rch_listing_share_current']['listing'])) {
        return null;
    }

    return $GLOBALS['rch_listing_share_current'];
}

/**
 * Read a formatted attribute's text from the listing payload.
 *
 * @param array  $listing Listing payload.
 * @param string $key     Key under `formatted`.
 * @param string $field   text | value | text_no_label.
 * @return string
 */
function rch_listing_share_formatted(array $listing, $key, $field = 'text')
{
    if (! isset($listing['formatted'][$key][$field]) || ! is_scalar($listing['formatted'][$key][$field])) {
        return '';
    }

    return trim(wp_strip_all_tags((string) $listing['formatted'][$key][$field]));
}

/**
 * Everything the button and the meta tags need for one listing.
 *
 * @param array  $listing Listing payload (API shape, or the Off Market adapter's).
 * @param string $url     Listing URL; empty = current listing / current page.
 * @return array{url:string,address:string,street:string,price:string,facts:string,title:string,text:string,description:string,image:string,image_alt:string,site:string}
 */
function rch_listing_share_data(array $listing, $url = '')
{
    if ($url === '') {
        $current = rch_listing_share_current();
        if ($current && $current['url'] !== '') {
            $url = $current['url'];
        } elseif (is_singular()) {
            $url = (string) get_permalink();
        } else {
            $path = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH) : '';
            $url  = is_string($path) && $path !== '' ? home_url(user_trailingslashit($path)) : home_url('/');
        }
    }

    $address = rch_listing_share_formatted($listing, 'full_address');
    $street  = rch_listing_share_formatted($listing, 'street_address');
    if ($address === '') {
        $address = $street;
    }
    $price = rch_listing_share_formatted($listing, 'price');

    $facts = [];
    $beds  = rch_listing_share_formatted($listing, 'bedroom_count', 'value');
    if ($beds !== '' && (float) $beds > 0) {
        /* translators: %s: number of bedrooms */
        $facts[] = sprintf(_n('%s bed', '%s beds', (int) ceil((float) $beds), 'rechat-plugin'), $beds);
    }
    $baths = rch_listing_share_formatted($listing, 'total_bathroom_count', 'value');
    if ($baths === '') {
        $baths = rch_listing_share_formatted($listing, 'bathrooms', 'value');
    }
    if ($baths !== '' && (float) $baths > 0) {
        /* translators: %s: number of bathrooms */
        $facts[] = sprintf(_n('%s bath', '%s baths', (int) ceil((float) $baths), 'rechat-plugin'), $baths);
    }
    $sqft = rch_listing_share_formatted($listing, 'square_feet', 'value');
    if ($sqft !== '' && (float) $sqft > 0) {
        /* translators: %s: living area in square feet */
        $facts[] = sprintf(__('%s sq ft', 'rechat-plugin'), number_format_i18n((float) $sqft));
    }
    $facts = implode(' · ', $facts);

    $site = wp_strip_all_tags((string) get_bloginfo('name'));

    $title = $address !== '' ? $address : __('Property listing', 'rechat-plugin');
    if ($price !== '') {
        $title .= ' | ' . $price;
    }

    // Short line used in text / email / WhatsApp messages (the URL is appended by the caller).
    $text_parts = array_filter([$address, implode(' · ', array_filter([$price, $facts]))]);
    $text       = implode(' — ', $text_parts);

    $description = '';
    if (! empty($listing['property']['description']) && is_string($listing['property']['description'])) {
        $description = $listing['property']['description'];
    }
    $lead        = implode(' · ', array_filter([$price, $facts]));
    $description = function_exists('rch_trim_meta_description')
        ? rch_trim_meta_description(trim($lead . ($lead !== '' && $description !== '' ? '. ' : '') . $description), 200)
        : wp_trim_words($lead . '. ' . $description, 35);

    $image = '';
    if (! empty($listing['cover_image_url']) && is_string($listing['cover_image_url'])) {
        $image = $listing['cover_image_url'];
    } elseif (! empty($listing['gallery_image_urls'][0]) && is_string($listing['gallery_image_urls'][0])) {
        $image = $listing['gallery_image_urls'][0];
    }
    if ($image !== '' && ! filter_var($image, FILTER_VALIDATE_URL)) {
        $image = '';
    }

    $data = [
        'url'         => esc_url_raw($url),
        'address'     => $address,
        'street'      => $street,
        'price'       => $price,
        'facts'       => $facts,
        'title'       => $title,
        'text'        => $text,
        'description' => $description,
        'image'       => esc_url_raw($image),
        'image_alt'   => $address !== '' ? $address : $title,
        'site'        => $site,
    ];

    /**
     * Filter the share data of one listing (button + link preview tags).
     *
     * @param array $data    Share data.
     * @param array $listing Listing payload.
     */
    return apply_filters('rch_listing_share_data', $data, $listing);
}

/* -------------------------------------------------------------------------
 * Button
 * ---------------------------------------------------------------------- */

/**
 * Inline SVG icons (24x24, currentColor). WhatsApp / Facebook marks: Simple Icons (CC0).
 *
 * @param string $name Icon id.
 * @return string
 */
function rch_listing_share_icon($name)
{
    $paths = [
        'share'    => '<path d="M12 3v12" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M7.5 7.5 12 3l4.5 4.5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M8 10.5H6.5A1.5 1.5 0 0 0 5 12v7.5A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5V12a1.5 1.5 0 0 0-1.5-1.5H16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
        'sms'      => '<path d="M4 5.5A1.5 1.5 0 0 1 5.5 4h13A1.5 1.5 0 0 1 20 5.5v9a1.5 1.5 0 0 1-1.5 1.5H10l-4.5 4v-4h0A1.5 1.5 0 0 1 4 14.5z" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/><circle cx="8.5" cy="10" r="1.1" fill="currentColor"/><circle cx="12" cy="10" r="1.1" fill="currentColor"/><circle cx="15.5" cy="10" r="1.1" fill="currentColor"/>',
        'email'    => '<rect x="3.5" y="5.5" width="17" height="13" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.8"/><path d="m4 6.5 8 6 8-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"/>',
        'whatsapp' => '<path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/>',
        'facebook' => '<path fill="currentColor" d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/>',
        'link'     => '<path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
        'more'     => '<circle cx="5.5" cy="12" r="1.6" fill="currentColor"/><circle cx="12" cy="12" r="1.6" fill="currentColor"/><circle cx="18.5" cy="12" r="1.6" fill="currentColor"/>',
        'check'    => '<path d="m5 12.5 4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'close'    => '<path d="M6 6l12 12M18 6 6 18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/>',
    ];
    if (! isset($paths[$name])) {
        return '';
    }

    return '<svg class="rch-share-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">' . $paths[$name] . '</svg>';
}

/**
 * Accent colour for the button: the plugin's primary colour when it is a real hex.
 *
 * @return array{bg:string,fg:string}|null
 */
function rch_listing_share_accent()
{
    $hex = sanitize_hex_color((string) get_option('_rch_primary_color', ''));
    if (! $hex) {
        return null;
    }
    $h = ltrim($hex, '#');
    if (strlen($h) === 3) {
        $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
    }
    $lin = static function ($c) {
        $c = $c / 255;
        return $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
    };
    $lum = 0.2126 * $lin(hexdec(substr($h, 0, 2))) + 0.7152 * $lin(hexdec(substr($h, 2, 2))) + 0.0722 * $lin(hexdec(substr($h, 4, 2)));

    // White text when it reaches 4.5:1 on the colour, else near-black.
    return [
        'bg' => $hex,
        'fg' => ((1.05) / ($lum + 0.05)) >= 4.5 ? '#ffffff' : '#111111',
    ];
}

/**
 * Enqueue the button's CSS + JS (registered in rch_listing_share_register_assets()).
 *
 * @return void
 */
function rch_listing_share_enqueue_assets()
{
    rch_listing_share_register_assets();
    wp_enqueue_style('rch-listing-share');
    wp_enqueue_script('rch-listing-share');
}

/**
 * Register the button's assets.
 *
 * @return void
 */
function rch_listing_share_register_assets()
{
    if (wp_script_is('rch-listing-share', 'registered')) {
        return;
    }
    wp_register_style('rch-listing-share', RCH_PLUGIN_ASSETS . 'css/rch-listing-share.css', [], RCH_VERSION);
    wp_register_script('rch-listing-share', RCH_PLUGIN_ASSETS . 'js/rch-listing-share.js', [], RCH_VERSION, true);
    wp_localize_script('rch-listing-share', 'rchListingShareL10n', [
        'copied'     => __('Link copied', 'rechat-plugin'),
        'copyFailed' => __('Copy failed — press and hold the link to copy it', 'rechat-plugin'),
    ]);
}

/**
 * Load the assets in <head> on listing pages (the button renders after wp_head).
 *
 * @return void
 */
function rch_listing_share_head_assets()
{
    if (get_query_var('listing_detail') || is_singular('off_market')) {
        rch_listing_share_enqueue_assets();
    }
}
add_action('wp_enqueue_scripts', 'rch_listing_share_head_assets', 20);

/**
 * HTML of the Share button + panel for one listing.
 *
 * @param array  $listing Listing payload.
 * @param string $url     Listing URL; empty = current listing / page.
 * @return string
 */
function rch_listing_share_button_html(array $listing, $url = '')
{
    /**
     * Turn the listing Share button off (per site / per listing).
     *
     * @param bool  $enabled Default true.
     * @param array $listing Listing payload.
     */
    if (! apply_filters('rch_listing_share_enabled', true, $listing)) {
        return '';
    }

    $d = rch_listing_share_data($listing, $url);
    if ($d['url'] === '') {
        return '';
    }

    rch_listing_share_enqueue_assets();

    $message = trim($d['text']);
    $intro   = __('Take a look at this home', 'rechat-plugin');
    $body    = ($message !== '' ? $intro . ': ' . $message : $intro) . "\n" . $d['url'];
    $subject = $d['address'] !== ''
        /* translators: %s: listing address */
        ? sprintf(__('Home for you: %s', 'rechat-plugin'), $d['address'])
        : __('A home you might like', 'rechat-plugin');

    $networks = [
        'sms'      => [
            'label' => __('Text message', 'rechat-plugin'),
            // "sms:?&body=" is read by both iOS (needs "&") and Android (needs "?").
            'href'  => 'sms:?&body=' . rawurlencode($body),
        ],
        'email'    => [
            'label' => __('Email', 'rechat-plugin'),
            'href'  => 'mailto:?subject=' . rawurlencode($subject) . '&body=' . rawurlencode($body),
        ],
        'whatsapp' => [
            'label' => __('WhatsApp', 'rechat-plugin'),
            'href'  => 'https://wa.me/?text=' . rawurlencode($body),
        ],
        'facebook' => [
            'label' => __('Facebook', 'rechat-plugin'),
            'href'  => 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode($d['url']),
        ],
    ];

    /**
     * Which share targets the panel lists, in order (sms, email, whatsapp, facebook).
     * Copy link and "More apps" are always added.
     *
     * @param string[] $ids     Network ids.
     * @param array    $listing Listing payload.
     */
    $ids = (array) apply_filters('rch_listing_share_networks', array_keys($networks), $listing);

    $uid    = 'rch-share-' . substr(md5($d['url'] . wp_rand()), 0, 8);
    $accent = rch_listing_share_accent();
    $style  = $accent ? ' style="--rch-share-accent:' . esc_attr($accent['bg']) . ';--rch-share-on-accent:' . esc_attr($accent['fg']) . '"' : '';

    ob_start();
    ?>
<div class="rch-listing-share" data-rch-share<?php echo $style; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from esc_attr() parts. ?>
    data-url="<?php echo esc_attr($d['url']); ?>"
    data-title="<?php echo esc_attr($d['title']); ?>"
    data-text="<?php echo esc_attr($message !== '' ? $intro . ': ' . $message : $intro); ?>">
    <button type="button" class="rch-listing-share__toggle" aria-haspopup="dialog" aria-expanded="false" aria-controls="<?php echo esc_attr($uid); ?>">
        <?php echo rch_listing_share_icon('share'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        <span><?php esc_html_e('Share', 'rechat-plugin'); ?></span>
    </button>
    <div class="rch-listing-share__backdrop" data-rch-share-close hidden></div>
    <div class="rch-listing-share__panel" id="<?php echo esc_attr($uid); ?>" role="dialog" aria-label="<?php esc_attr_e('Share this listing', 'rechat-plugin'); ?>" hidden>
        <div class="rch-listing-share__head">
            <p class="rch-listing-share__heading"><?php esc_html_e('Share this home', 'rechat-plugin'); ?></p>
            <button type="button" class="rch-listing-share__close" data-rch-share-close aria-label="<?php esc_attr_e('Close', 'rechat-plugin'); ?>">
                <?php echo rch_listing_share_icon('close'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </button>
        </div>
        <ul class="rch-listing-share__list">
            <?php foreach ($ids as $id) :
                if (! isset($networks[$id])) {
                    continue;
                }
                $n        = $networks[$id];
                $external = strpos($n['href'], 'https://') === 0;
                ?>
                <li>
                    <a class="rch-listing-share__item rch-listing-share__item--<?php echo esc_attr($id); ?>" data-rch-share-net="<?php echo esc_attr($id); ?>"
                        href="<?php echo esc_attr($n['href']); // esc_attr: esc_url() would drop sms: and re-encode the body. ?>"
                        <?php echo $external ? 'target="_blank" rel="noopener noreferrer"' : ''; ?>>
                        <?php echo rch_listing_share_icon($id); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                        <span><?php echo esc_html($n['label']); ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
            <li>
                <button type="button" class="rch-listing-share__item rch-listing-share__item--copy" data-rch-share-copy>
                    <?php echo rch_listing_share_icon('link'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span data-rch-share-copy-label><?php esc_html_e('Copy link', 'rechat-plugin'); ?></span>
                </button>
            </li>
            <li data-rch-share-native-row hidden>
                <button type="button" class="rch-listing-share__item rch-listing-share__item--more" data-rch-share-native>
                    <?php echo rch_listing_share_icon('more'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
                    <span><?php esc_html_e('More apps', 'rechat-plugin'); ?></span>
                </button>
            </li>
        </ul>
        <p class="rch-listing-share__url"><?php echo esc_html($d['url']); ?></p>
        <p class="rch-listing-share__status" role="status" aria-live="polite"></p>
    </div>
</div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Print the Share button (for themes / custom templates).
 *
 * @param array|null $listing Listing payload; null = the listing of this request.
 * @return void
 */
function rch_listing_share_button($listing = null)
{
    if (! is_array($listing)) {
        $current = rch_listing_share_current();
        $listing = $current ? $current['listing'] : null;
    }
    if (! is_array($listing)) {
        return;
    }
    echo rch_listing_share_button_html($listing); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}

/* -------------------------------------------------------------------------
 * Link previews (title, canonical, Open Graph, Twitter) on /listing-detail/
 * ---------------------------------------------------------------------- */

/**
 * Share data of the listing page being rendered, or null on any other page.
 *
 * @return array|null
 */
function rch_listing_share_meta_data()
{
    static $cache = null;
    if (! get_query_var('listing_detail')) {
        return null;
    }
    $current = rch_listing_share_current();
    if (! $current) {
        return null;
    }
    /**
     * Turn the listing link-preview tags off (e.g. an SEO plugin is configured for listings).
     *
     * @param bool $enabled Default true.
     */
    if (! apply_filters('rch_listing_share_meta_enabled', true)) {
        return null;
    }
    if ($cache === null) {
        $cache = rch_listing_share_data($current['listing'], $current['url']);
    }

    return $cache;
}

/**
 * <title>: "<address> | <price> – <site>" instead of "Property listing" / the homepage title.
 *
 * @param array $parts Document title parts.
 * @return array
 */
function rch_listing_share_document_title_parts($parts)
{
    $d = rch_listing_share_meta_data();
    if ($d && is_array($parts)) {
        $parts['title'] = $d['title'];
        unset($parts['tagline'], $parts['page']);
    }

    return $parts;
}
add_filter('document_title_parts', 'rch_listing_share_document_title_parts', 30);

/**
 * Plugin auto meta tags (no SEO plugin): listing description / title / photo / type.
 */
add_filter('rch_auto_meta_description', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d && $d['description'] !== '' ? $d['description'] : $v;
});
add_filter('rch_auto_meta_og_image', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d && $d['image'] !== '' ? $d['image'] : $v;
});
add_filter('rch_auto_meta_og_title', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d ? $d['title'] : $v;
});
add_filter('rch_auto_meta_canonical_url', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d && $d['url'] !== '' ? $d['url'] : $v;
});

/**
 * Open Graph + Twitter tags for the listing (used when an SEO plugin's own are switched off).
 *
 * @return void
 */
function rch_listing_share_print_social_tags()
{
    $d = rch_listing_share_meta_data();
    if (! $d) {
        return;
    }
    $tags = [
        ['property', 'og:locale', str_replace('-', '_', get_locale())],
        ['property', 'og:type', 'website'],
        ['property', 'og:title', $d['title']],
        ['property', 'og:description', $d['description']],
        ['property', 'og:url', $d['url']],
        ['property', 'og:site_name', $d['site']],
        ['property', 'og:image', $d['image']],
        ['property', 'og:image:secure_url', strpos($d['image'], 'https://') === 0 ? $d['image'] : ''],
        ['property', 'og:image:alt', $d['image'] !== '' ? $d['image_alt'] : ''],
        ['name', 'twitter:card', $d['image'] !== '' ? 'summary_large_image' : 'summary'],
        ['name', 'twitter:title', $d['title']],
        ['name', 'twitter:description', $d['description']],
        ['name', 'twitter:image', $d['image']],
        ['name', 'twitter:image:alt', $d['image'] !== '' ? $d['image_alt'] : ''],
    ];
    echo "<!-- Rechat listing share tags -->\n";
    foreach ($tags as $t) {
        if ((string) $t[2] === '') {
            continue;
        }
        $is_url = in_array($t[1], ['og:url', 'og:image', 'og:image:secure_url', 'twitter:image'], true);
        printf(
            '<meta %s="%s" content="%s" />' . "\n",
            esc_attr($t[0]),
            esc_attr($t[1]),
            $is_url ? esc_url($t[2]) : esc_attr($t[2])
        );
    }
}

/**
 * Rank Math: it sees /listing-detail/ as the front page (homepage title, canonical = home,
 * og:url = home, homepage image). Swap title / description / canonical and replace its
 * Facebook / Twitter / Slack tags with the listing's.
 *
 * @return void
 */
function rch_listing_share_rank_math()
{
    if (! defined('RANK_MATH_VERSION') || ! rch_listing_share_meta_data()) {
        return;
    }
    $d = rch_listing_share_meta_data();

    // Rank Math installed but its front end never loads (setup / account registration not
    // finished): it prints no tags at all, and the plugin's auto meta stays off because an SEO
    // plugin is "active". Print the listing's description, canonical and social tags ourselves.
    if (function_exists('rank_math') && ! isset(rank_math()->frontend) && ! defined('WPSEO_VERSION')) {
        add_action('wp_head', static function () use ($d) {
            if ($d['description'] !== '') {
                echo '<meta name="description" content="' . esc_attr($d['description']) . '" />' . "\n";
            }
            echo '<link rel="canonical" href="' . esc_url($d['url']) . '" />' . "\n";
            rch_listing_share_print_social_tags();
        }, 1);
        return;
    }

    add_filter('rank_math/frontend/title', static function () use ($d) {
        return $d['title'] . ' - ' . $d['site'];
    }, 99);
    add_filter('rank_math/frontend/description', static function ($v) use ($d) {
        return $d['description'] !== '' ? $d['description'] : $v;
    }, 99);
    foreach (['facebook', 'twitter', 'slack'] as $network) {
        remove_all_actions('rank_math/opengraph/' . $network);
    }
    add_action('rank_math/head', 'rch_listing_share_print_social_tags', 30);
}
// Rank Math builds its OpenGraph objects on `wp`; its head prints at wp_head:1.
add_action('wp_head', 'rch_listing_share_rank_math', 0);

/**
 * Listing page URL from the request path (no query string). Rank Math / Yoast may work out
 * the canonical before the listing is fetched (template_include), so this needs no API data.
 *
 * @return string Empty when this is not a listing page.
 */
function rch_listing_share_request_url()
{
    if (! get_query_var('listing_detail') || ! apply_filters('rch_listing_share_meta_enabled', true)) {
        return '';
    }
    $path = isset($_SERVER['REQUEST_URI']) ? wp_parse_url(wp_unslash($_SERVER['REQUEST_URI']), PHP_URL_PATH) : '';

    return is_string($path) && $path !== '' ? home_url(user_trailingslashit($path)) : '';
}
add_filter('rank_math/frontend/canonical', static function ($v) {
    $url = rch_listing_share_request_url();
    return $url !== '' ? $url : $v;
}, 99);

/**
 * Yoast SEO: same problem (front-page presentation) → listing title / description /
 * canonical, and its Open Graph / Twitter presenters replaced by the listing's tags.
 */
add_filter('wpseo_title', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d ? $d['title'] . ' - ' . $d['site'] : $v;
}, 99);
add_filter('wpseo_metadesc', static function ($v) {
    $d = rch_listing_share_meta_data();
    return $d && $d['description'] !== '' ? $d['description'] : $v;
}, 99);
add_filter('wpseo_canonical', static function ($v) {
    $url = rch_listing_share_request_url();
    return $url !== '' ? $url : $v;
}, 99);
add_filter('wpseo_frontend_presenter_classes', static function ($presenters) {
    if (! rch_listing_share_meta_data() || ! is_array($presenters)) {
        return $presenters;
    }
    $kept = array_values(array_filter($presenters, static function ($class) {
        return strpos((string) $class, '\\Open_Graph\\') === false && strpos((string) $class, '\\Twitter\\') === false;
    }));
    if (count($kept) !== count($presenters)) {
        $GLOBALS['rch_listing_share_yoast_social'] = true;
    }

    return $kept;
}, 99);
// Yoast prints its presenters on `wpseo_head` (priority -9999); ours follow when its social ones were removed.
add_action('wpseo_head', static function () {
    if (! empty($GLOBALS['rch_listing_share_yoast_social'])) {
        rch_listing_share_print_social_tags();
    }
}, 40);
