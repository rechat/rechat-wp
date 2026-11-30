<?php

/**
 * Mortgage rates data: Freddie Mac Primary Mortgage Market Survey (PMMS).
 *
 * Public weekly CSV (no API key): 30-year and 15-year fixed national averages,
 * published every Thursday. Fetched on the server, cached network-wide (site
 * transient + site option with the last good copy), never called from the browser.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('RCH_MORTGAGE_PMMS_CSV_URL')) {
    define('RCH_MORTGAGE_PMMS_CSV_URL', 'https://www.freddiemac.com/pmms/docs/PMMS_history.csv');
}

/** Transient (fresh copy, 12 h) and site option (last good copy, no expiry). */
define('RCH_MORTGAGE_RATES_TRANSIENT', 'rch_mortgage_rates_v1');
define('RCH_MORTGAGE_RATES_LAST_OPTION', 'rch_mortgage_rates_last_v1');
define('RCH_MORTGAGE_RATES_CRON_HOOK', 'rch_mortgage_rates_refresh');

/** Rate used by the calculators when no PMMS data could ever be loaded. */
define('RCH_MORTGAGE_FALLBACK_RATE', 6.5);

/**
 * Parse the PMMS CSV into the cached data shape.
 *
 * @param string $csv Raw CSV body.
 * @return array<string,mixed>|null Null when the file does not look like PMMS.
 */
function rch_mortgage_rates_parse_pmms_csv($csv)
{
    $lines = preg_split('/\r\n|\r|\n/', trim((string) $csv));
    if (! is_array($lines) || count($lines) < 10) {
        return null;
    }

    $header = array_map('trim', str_getcsv(array_shift($lines)));
    $i_date = array_search('date', $header, true);
    $i_30   = array_search('pmms30', $header, true);
    $i_15   = array_search('pmms15', $header, true);
    if ($i_date === false || $i_30 === false || $i_15 === false) {
        return null;
    }

    // Only the last ~60 rows matter (52-week history + change); the file starts in 1971.
    $rows = array();
    foreach (array_slice($lines, -60) as $line) {
        $cols = str_getcsv($line);
        $date = isset($cols[$i_date]) ? trim($cols[$i_date]) : '';
        $r30  = isset($cols[$i_30]) ? trim($cols[$i_30]) : '';
        $r15  = isset($cols[$i_15]) ? trim($cols[$i_15]) : '';
        $dt   = DateTime::createFromFormat('!n/j/Y', $date);
        if (! $dt || ! is_numeric($r30)) {
            continue;
        }
        $rows[] = array(
            'date' => $dt->format('Y-m-d'),
            '30'   => round((float) $r30, 2),
            '15'   => is_numeric($r15) ? round((float) $r15, 2) : null,
        );
    }

    if (count($rows) < 2) {
        return null;
    }

    $rows = array_slice($rows, -53);
    $last = $rows[count($rows) - 1];
    $prev = $rows[count($rows) - 2];

    $products = array();
    foreach (array('30', '15') as $term) {
        if ($last[$term] === null) {
            continue;
        }
        $history = array();
        foreach (array_slice($rows, -52) as $row) {
            if ($row[$term] !== null) {
                $history[] = array($row['date'], $row[$term]);
            }
        }
        $values = array_column($history, 1);

        $products[$term] = array(
            'term'     => (int) $term,
            'rate'     => $last[$term],
            'change'   => $prev[$term] !== null ? round($last[$term] - $prev[$term], 2) : null,
            'low_52'   => $values ? min($values) : null,
            'high_52'  => $values ? max($values) : null,
            'history'  => $history,
        );
    }

    if (empty($products['30'])) {
        return null;
    }

    return array(
        'source'     => 'Freddie Mac Primary Mortgage Market Survey®',
        'source_url' => 'https://www.freddiemac.com/pmms',
        'as_of'      => $last['date'],
        'fetched_at' => time(),
        'products'   => $products,
    );
}

/**
 * Download + parse PMMS. On success stores both cache layers.
 *
 * @return array<string,mixed>|null
 */
function rch_mortgage_rates_fetch()
{
    $response = wp_remote_get(
        RCH_MORTGAGE_PMMS_CSV_URL,
        array(
            'timeout'    => 15,
            'user-agent' => 'Mozilla/5.0 (compatible; RechatWordPress/' . (defined('RCH_VERSION') ? RCH_VERSION : '1') . ')',
        )
    );

    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        // Back off for an hour so a broken source does not slow down every page view.
        set_site_transient(RCH_MORTGAGE_RATES_TRANSIENT . '_fail', 1, HOUR_IN_SECONDS);
        return null;
    }

    $data = rch_mortgage_rates_parse_pmms_csv(wp_remote_retrieve_body($response));
    if (! $data) {
        set_site_transient(RCH_MORTGAGE_RATES_TRANSIENT . '_fail', 1, HOUR_IN_SECONDS);
        return null;
    }

    set_site_transient(RCH_MORTGAGE_RATES_TRANSIENT, $data, 12 * HOUR_IN_SECONDS);
    update_site_option(RCH_MORTGAGE_RATES_LAST_OPTION, $data);

    return $data;
}

/**
 * Current rates data (cached). Fetches synchronously only when there is no usable
 * copy at all or the last copy is more than 8 days old (a missed weekly release);
 * otherwise a stale copy is served and a background refresh is scheduled.
 *
 * @return array<string,mixed>|null
 */
function rch_mortgage_rates_get()
{
    static $memo = null;
    if ($memo !== null) {
        return $memo ?: null;
    }

    $fresh = get_site_transient(RCH_MORTGAGE_RATES_TRANSIENT);
    if (is_array($fresh) && ! empty($fresh['products'])) {
        $memo = $fresh;
        return $memo;
    }

    $last   = get_site_option(RCH_MORTGAGE_RATES_LAST_OPTION);
    $usable = is_array($last) && ! empty($last['products']);
    $stale  = ! $usable || (time() - (int) ($last['fetched_at'] ?? 0)) > 8 * DAY_IN_SECONDS;

    if ($stale && ! get_site_transient(RCH_MORTGAGE_RATES_TRANSIENT . '_fail')) {
        $data = rch_mortgage_rates_fetch();
        if ($data) {
            $memo = $data;
            return $memo;
        }
    } elseif (! wp_next_scheduled(RCH_MORTGAGE_RATES_CRON_HOOK)) {
        wp_schedule_single_event(time() + 30, RCH_MORTGAGE_RATES_CRON_HOOK);
    }

    $memo = $usable ? $last : false;
    return $memo ?: null;
}

add_action(RCH_MORTGAGE_RATES_CRON_HOOK, 'rch_mortgage_rates_fetch');

/**
 * Latest rate (percent) for a loan term. 20-year uses the 30-year average and
 * 10-year the 15-year one (PMMS only publishes those two).
 *
 * @param int $term_years Loan term.
 * @return float
 */
function rch_mortgage_rates_default_rate($term_years = 30)
{
    $data = rch_mortgage_rates_get();
    $key  = ((int) $term_years <= 15) ? '15' : '30';

    if (! empty($data['products'][$key]['rate'])) {
        return (float) $data['products'][$key]['rate'];
    }
    if (! empty($data['products']['30']['rate'])) {
        return (float) $data['products']['30']['rate'];
    }

    return (float) RCH_MORTGAGE_FALLBACK_RATE;
}

/**
 * Small payload for the front-end script (latest rates + as-of date, no history).
 *
 * @return array<string,mixed>
 */
function rch_mortgage_rates_client_payload()
{
    $data = rch_mortgage_rates_get();
    $out  = array(
        'asOf'   => $data['as_of'] ?? '',
        'source' => $data['source'] ?? '',
        'rates'  => array(),
    );
    foreach (array('30', '15') as $key) {
        if (! empty($data['products'][$key]['rate'])) {
            $out['rates'][$key] = (float) $data['products'][$key]['rate'];
        }
    }

    return $out;
}

/**
 * REST: GET /wp-json/rch/v1/mortgage-rates (public; same data the blocks render).
 */
function rch_mortgage_rates_register_rest_route()
{
    register_rest_route(
        'rch/v1',
        '/mortgage-rates',
        array(
            'methods'             => 'GET',
            'permission_callback' => '__return_true',
            'callback'            => static function () {
                $data = rch_mortgage_rates_get();
                if (! $data) {
                    return new WP_Error('rch_mortgage_rates_unavailable', 'Mortgage rates are not available right now.', array('status' => 503));
                }
                return rest_ensure_response($data);
            },
        )
    );
}
add_action('rest_api_init', 'rch_mortgage_rates_register_rest_route');
