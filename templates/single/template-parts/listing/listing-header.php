<?php
/**
 * Listing Header Template Part
 * 
 * Displays the property price, address, and MLS number
 * 
 * @package Rechat
 * @param array $listing_detail The listing data
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="rch-single-price-house">
    <?php echo sanitize_text_field($listing_detail['formatted']['price']['text']); ?>
</div>

<?php
// "Est. $X/mo" → payment calculator section (includes/mortgage-tools/mortgage-tools-listing-page.php).
if (function_exists('rch_listing_mortgage_estimate_html')) {
    echo rch_listing_mortgage_estimate_html($listing_detail); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
?>

<h1 class="rch-single-address">
    <?php
    // Check if address property exists
    if (isset($listing_detail['formatted']['full_address']['text'])) {
        $address = $listing_detail['formatted']['full_address']['text'];
        echo esc_html($address);

        // Display MLS number if available
        if (isset($listing_detail['mls_number']) && !empty($listing_detail['mls_number'])) {
            echo ' <span class="rch-mls-number">(MLS#: ' . esc_html($listing_detail['mls_number']) . ')</span>';
        }
    } else {
        echo '<p>Address information not available.</p>';
    }
    ?>
</h1>

<?php
// Share button (text, email, WhatsApp, Facebook, copy link, native share sheet).
if (function_exists('rch_listing_share_button_html')) {
    echo rch_listing_share_button_html($listing_detail); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
?>
