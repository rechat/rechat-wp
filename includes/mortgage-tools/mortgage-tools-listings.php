<?php

/**
 * "Find homes in my budget": banner on the Active Listings page when the visitor arrives from
 * the Affordability Calculator (?maximum_price=…&rch_budget=1). The listings render already
 * applies maximum_price from the URL; this adds a short explanation, a "change your budget"
 * link and a clear message when no home matches.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Prepend the budget banner to the listings markup.
 *
 * @param string $html
 * @param array<string,mixed> $atts
 * @return string
 */
function rch_mortgage_listings_budget_banner($html, $atts)
{
    static $done = false;
    if ($done || empty($_GET['rch_budget']) || empty($atts['maximum_price'])) { // phpcs:ignore WordPress.Security.NonceVerification
        return $html;
    }
    $done   = true;
    $budget = rch_mortgage_money((float) $atts['maximum_price']);

    ob_start();
    ?>
    <div class="rch-mt-budget" data-rch-mt-budget role="status">
        <p class="rch-mt-budget__text" data-rch-mt-budget-ok>
            <?php
            /* translators: %s: price */
            echo esc_html(sprintf(__('Showing homes up to %s, the budget from your affordability estimate. Change the max price in the filters any time.', 'rechat-plugin'), $budget));
            ?>
        </p>
        <p class="rch-mt-budget__text" data-rch-mt-budget-empty hidden>
            <?php
            /* translators: %s: price */
            echo esc_html(sprintf(__('No homes match up to %s right now. Raise the max price in the filters, or change your budget.', 'rechat-plugin'), $budget));
            ?>
        </p>
        <a class="rch-mt-budget__link" href="#" data-rch-mt-budget-back hidden><?php esc_html_e('Change your budget', 'rechat-plugin'); ?></a>
    </div>
    <style>
        .rch-mt-budget{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px 20px;margin:0 0 20px;padding:14px 18px;border:1px solid rgba(23,32,42,.14);border-left:3px solid var(--rch-primary-color,#1f2933);border-radius:8px;background:#fff;color:#17202a;font-size:15px;line-height:1.45}
        .rch-mt-budget p{margin:0}
        .rch-mt-budget[data-state="empty"]{border-left-color:#b7791f;background:#fff9ef}
        .rch-mt-budget__link{color:inherit;font-weight:600;text-decoration:underline;text-underline-offset:3px;white-space:nowrap}
        .rch-mt-budget [hidden]{display:none!important}
    </style>
    <script>
    (function () {
        var box = document.querySelector('[data-rch-mt-budget]');
        if (!box) { return; }
        var back = box.querySelector('[data-rch-mt-budget-back]');
        try {
            var ref = document.referrer ? new URL(document.referrer) : null;
            if (ref && ref.host === window.location.host) {
                ref.hash = 'affordability';
                back.href = ref.toString();
                back.hidden = false;
            }
        } catch (e) {}
        function setEmpty(empty) {
            box.setAttribute('data-state', empty ? 'empty' : 'ok');
            box.querySelector('[data-rch-mt-budget-ok]').hidden = empty;
            box.querySelector('[data-rch-mt-budget-empty]').hidden = !empty;
        }
        // The Rechat SDK reports each fetch; an empty list (or its empty-state card) = no match.
        window.addEventListener('rechat-listings:fetched', function (e) {
            if (e && Array.isArray(e.detail)) { setEmpty(e.detail.length === 0); }
        });
        var root = box.parentNode;
        if (window.MutationObserver && root) {
            new MutationObserver(function () {
                var emptyCard = root.querySelector('.map-listing-grid__empty-state');
                if (emptyCard) { setEmpty(true); }
            }).observe(root, { childList: true, subtree: true });
        }
    })();
    </script>
    <?php
    return (string) ob_get_clean() . $html;
}
add_filter('rch_listing_list_html', 'rch_mortgage_listings_budget_banner', 10, 2);
