<?php

/**
 * Mortgage tools: lead popup submit (AJAX rch_mortgage_lead) + "Email me my estimate".
 *
 * Same security as the Leads Form block (nonce or signed timestamp, rch_lead_antispam_check,
 * agent sub-sites must assign the lead to their agent). The lead note is built HERE from the
 * visitor's numbers (recomputed with the PHP formulas), never taken from the browser.
 *
 * Estimate email: Rechat API POST /emails (email campaign) from the connected Rechat user to
 * the visitor's address (recipient_type "Email").
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Numeric inputs a popup may send (inputs_json), clamped to sane ranges.
 *
 * @param string $json
 * @return array<string,float>
 */
function rch_mortgage_lead_read_inputs($json)
{
    $raw    = json_decode((string) $json, true);
    $raw    = is_array($raw) ? $raw : array();
    $limits = array(
        'price'    => array(0, 100000000),
        'down'     => array(0, 100000000),
        'rate'     => array(0, 30),
        'term'     => array(1, 40),
        'taxRate'  => array(0, 10),
        'insRate'  => array(0, 10),
        'pmiRate'  => array(0, 5),
        'hoa'      => array(0, 100000),
        'income'   => array(0, 100000000),
        'debts'    => array(0, 10000000),
        'tryPrice' => array(0, 100000000),
        'loan'     => array(0, 100000000),
    );
    $out = array();
    foreach ($limits as $key => $range) {
        if (isset($raw[$key]) && is_numeric($raw[$key])) {
            $out[$key] = min($range[1], max($range[0], (float) $raw[$key]));
        }
    }
    if (isset($out['term']) && ! in_array((int) $out['term'], array(10, 15, 20, 30), true)) {
        $out['term'] = 30;
    }

    return $out;
}

/**
 * Loan input array for the math helpers from popup inputs.
 *
 * @param array<string,float> $in
 * @param float $price
 * @return array<string,float|int>
 */
function rch_mortgage_lead_loan_input(array $in, $price)
{
    return array(
        'price'    => (float) $price,
        'down'     => (float) ($in['down'] ?? 0),
        'rate'     => (float) ($in['rate'] ?? rch_mortgage_rates_default_rate((int) ($in['term'] ?? 30))),
        'term'     => (int) ($in['term'] ?? 30),
        'tax_rate' => (float) ($in['taxRate'] ?? 1.1),
        'ins_rate' => (float) ($in['insRate'] ?? 0.35),
        'pmi_rate' => (float) ($in['pmiRate'] ?? 0.5),
        'hoa'      => (float) ($in['hoa'] ?? 0),
        'income'   => (float) ($in['income'] ?? 0),
        'debts'    => (float) ($in['debts'] ?? 0),
    );
}

/**
 * Plain-text lead note summary for a tool.
 *
 * @param string $tool
 * @param array<string,float> $in
 * @return string
 */
function rch_mortgage_lead_summary($tool, array $in)
{
    if ($tool === 'calculator' && isset($in['price'])) {
        $am = rch_mortgage_amortization(rch_mortgage_lead_loan_input($in, $in['price']));
        $b  = $am['breakdown'];
        $rp = rch_mortgage_rounded_parts($b);
        $lines = array(
            'Mortgage calculator estimate',
            'Home price: ' . rch_mortgage_money($b['price']),
            'Down payment: ' . rch_mortgage_money($b['down']) . ($b['price'] > 0 ? ' (' . round($b['down'] / $b['price'] * 100, 1) . '%)' : ''),
            'Loan: ' . rch_mortgage_money($b['loan']) . ', ' . (int) ($in['term'] ?? 30) . '-year at ' . rch_mortgage_input_value($in['rate'] ?? 0) . '%',
            'Monthly payment: ' . rch_mortgage_money($rp['total']) . ' (P&I ' . rch_mortgage_money($rp['pi']) . ', tax ' . rch_mortgage_money($rp['tax'])
                . ', insurance ' . rch_mortgage_money($rp['ins']) . ($rp['pmi'] ? ', PMI ' . rch_mortgage_money($rp['pmi']) : '')
                . ($rp['hoa'] ? ', HOA ' . rch_mortgage_money($rp['hoa']) : '') . ')',
            'Total interest: ' . rch_mortgage_money($am['total_interest']),
        );
        return implode("\n", $lines);
    }

    if ($tool === 'affordability' && isset($in['income'])) {
        $loan_in = rch_mortgage_lead_loan_input($in, 0);
        $r       = rch_mortgage_affordability($loan_in);
        $budget  = isset($in['tryPrice']) && $in['tryPrice'] > 0 ? $in['tryPrice'] : $r['price'];
        $b       = rch_mortgage_payment_breakdown(array_merge($loan_in, array('price' => $budget)));
        $rp      = rch_mortgage_rounded_parts($b);
        $monthly = $loan_in['income'] / 12;
        $dti     = $monthly > 0 ? ($b['total'] + $loan_in['debts']) / $monthly * 100 : 0;
        $lines   = array(
            'Affordability estimate',
            'Selected budget (home price): ' . rch_mortgage_money($budget),
            'Comfortable budget (36% DTI): ' . rch_mortgage_money($r['price']) . ' · Stretch (43% DTI): ' . rch_mortgage_money($r['stretch_price']),
            'Annual income: ' . rch_mortgage_money($loan_in['income']) . ' · Monthly debts: ' . rch_mortgage_money($loan_in['debts']) . ' · Down payment: ' . rch_mortgage_money($loan_in['down']),
            'Loan: ' . (int) $loan_in['term'] . '-year at ' . rch_mortgage_input_value($loan_in['rate']) . '%',
            'Monthly payment at the selected budget: ' . rch_mortgage_money($rp['total']) . ' (' . round($dti) . '% debt-to-income)',
        );
        return implode("\n", $lines);
    }

    if ($tool === 'rates') {
        $data  = rch_mortgage_rates_get();
        $parts = array();
        foreach (array('30', '15') as $key) {
            if (! empty($data['products'][$key]['rate'])) {
                $parts[] = $key . '-year fixed ' . number_format((float) $data['products'][$key]['rate'], 2) . '%';
            }
        }
        $line = 'Mortgage rates inquiry' . ($parts ? ' (viewed ' . implode(', ', $parts) . (! empty($data['as_of']) ? ', week of ' . $data['as_of'] : '') . ')' : '');
        if (! empty($in['loan'])) {
            $line .= "\nLoan amount: " . rch_mortgage_money($in['loan']);
        }
        return $line;
    }

    return '';
}

/**
 * POST /leads (same payload shape as the Leads Form block).
 *
 * @param string $lead_channel
 * @param array<string,mixed> $lead
 * @return array{ok:bool, code:int, message:string}
 */
function rch_mortgage_post_lead($lead_channel, array $lead)
{
    $token = (string) get_option('rch_rechat_access_token', '');
    $brand = (string) get_option('rch_rechat_brand_id', '');
    if ($token === '' || $brand === '') {
        return array('ok' => false, 'code' => 503, 'message' => 'Rechat is not connected (missing token or brand).');
    }

    $response = wp_remote_post(
        rtrim(RECHAT_API_BASE_URL, '/') . '/leads',
        array(
            'timeout' => 25,
            'headers' => array(
                'Content-Type'   => 'application/json',
                'Authorization'  => 'Bearer ' . $token,
                'X-RECHAT-BRAND' => $brand,
            ),
            'body'    => wp_json_encode(array('metadata' => array('lead_channel' => $lead_channel), 'lead' => $lead)),
        )
    );
    if (is_wp_error($response)) {
        return array('ok' => false, 'code' => 502, 'message' => $response->get_error_message());
    }
    $code = (int) wp_remote_retrieve_response_code($response);
    $data = json_decode((string) wp_remote_retrieve_body($response), true);

    return array(
        'ok'      => $code >= 200 && $code < 300,
        'code'    => $code,
        'message' => is_array($data) && isset($data['message']) ? (string) $data['message'] : '',
    );
}

/**
 * AJAX: mortgage tool lead (+ estimate email for the calculator).
 */
function rch_ajax_mortgage_lead()
{
    $nonce_ok = isset($_POST['rch_lead_nonce_field'])
        && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rch_lead_nonce_field'])), 'rch_lead_form');
    $ts_ok = function_exists('rch_lead_antispam_verify_timestamp') && defined('RCH_LEAD_TS_FIELD')
        && isset($_POST[ RCH_LEAD_TS_FIELD ])
        && rch_lead_antispam_verify_timestamp((string) wp_unslash($_POST[ RCH_LEAD_TS_FIELD ]));
    if (! $nonce_ok && ! $ts_ok) {
        wp_send_json_error(array('message' => __('Invalid security token. Please reload the page.', 'rechat-plugin')), 403);
    }

    if (function_exists('rch_lead_antispam_check')) {
        $spam = rch_lead_antispam_check($_POST);
        if (empty($spam['ok'])) {
            if (! empty($spam['silent'])) {
                wp_send_json_success(array('status' => 200, 'emailed' => false));
            }
            wp_send_json_error(array('message' => ! empty($spam['message']) ? $spam['message'] : __('Submission rejected.', 'rechat-plugin')), 429);
        }
    }

    $channel = isset($_POST['lead_channel']) ? sanitize_text_field(wp_unslash($_POST['lead_channel'])) : '';
    if ($channel === '') {
        wp_send_json_error(array('message' => 'Lead channel is required.'), 400);
    }

    $tool = isset($_POST['tool']) ? sanitize_key(wp_unslash($_POST['tool'])) : '';
    if (! in_array($tool, array('calculator', 'affordability', 'rates'), true)) {
        $tool = '';
    }

    $assignee = function_exists('rch_leads_form_resolve_assignee_email')
        ? rch_leads_form_resolve_assignee_email(isset($_POST['assignee_email']) ? (string) wp_unslash($_POST['assignee_email']) : '')
        : '';
    $is_agent_subsite = function_exists('rch_is_rechat_agent_only_subsite') && rch_is_rechat_agent_only_subsite();
    if ($is_agent_subsite && $assignee === '') {
        wp_send_json_error(array('message' => 'A valid agent assignee email is required.'), 400);
    }

    $first   = isset($_POST['first_name']) ? sanitize_text_field(wp_unslash($_POST['first_name'])) : '';
    $last    = isset($_POST['last_name']) ? sanitize_text_field(wp_unslash($_POST['last_name'])) : '';
    $email   = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
    $phone   = isset($_POST['phone_number']) ? sanitize_text_field(wp_unslash($_POST['phone_number'])) : '';
    $message = isset($_POST['note']) ? sanitize_textarea_field(wp_unslash($_POST['note'])) : '';
    $source  = isset($_POST['lead_source_custom']) ? sanitize_text_field(wp_unslash($_POST['lead_source_custom'])) : '';
    $referer = isset($_POST['referer_url']) ? esc_url_raw(wp_unslash($_POST['referer_url'])) : '';

    $timeline_key   = isset($_POST['timeline']) ? sanitize_text_field(wp_unslash($_POST['timeline'])) : '';
    $timeline_opts  = rch_mortgage_timeline_options();
    $timeline_label = isset($timeline_opts[ $timeline_key ]) ? $timeline_opts[ $timeline_key ] : '';

    $tags = array();
    if (isset($_POST['tags_json'])) {
        $decoded = json_decode(wp_unslash((string) $_POST['tags_json']), true);
        foreach ((array) $decoded as $t) {
            $t = sanitize_text_field((string) $t);
            if ($t !== '') {
                $tags[] = $t;
            }
        }
    }

    $inputs  = rch_mortgage_lead_read_inputs(isset($_POST['inputs_json']) ? wp_unslash((string) $_POST['inputs_json']) : '');
    $summary = $tool !== '' ? rch_mortgage_lead_summary($tool, $inputs) : '';

    $note_parts = array();
    if ($message !== '') {
        $note_parts[] = $message;
    }
    if ($timeline_label !== '') {
        $note_parts[] = 'Timeline (when hoping to buy): ' . $timeline_label;
    }
    if ($summary !== '') {
        $note_parts[] = $summary;
    }

    $lead = array(
        'first_name'   => $first,
        'last_name'    => $last,
        'email'        => $email,
        'phone_number' => $phone,
        'source_type'  => 'Website',
        'lead_source'  => $source,
        'note'         => implode("\n\n", $note_parts),
        'tag'          => $tags,
    );
    if ($phone === '') {
        unset($lead['phone_number']);
    }
    if ($referer !== '') {
        $lead['referer_url'] = $referer;
    }
    // Calculator on a listing detail page: attach the lead to that listing (same fields as
    // the listing inquiry form). Off-market ids ("off-market-<post id>") do not exist in Rechat.
    $listing_id = isset($_POST['listing_id']) ? sanitize_text_field(wp_unslash($_POST['listing_id'])) : '';
    $mlsid      = isset($_POST['mlsid']) ? sanitize_text_field(wp_unslash($_POST['mlsid'])) : '';
    if ($listing_id !== '' && strpos($listing_id, 'off-market-') !== 0) {
        $lead['listing_id'] = $listing_id;
    }
    if ($mlsid !== '') {
        $lead['mlsid'] = $mlsid;
    }
    if ($assignee !== '') {
        $lead['assignees'] = array(array('email' => $assignee));
    }

    $result = rch_mortgage_post_lead($channel, $lead);
    if (! $result['ok']) {
        wp_send_json_error(
            array('message' => $result['message'] !== '' ? $result['message'] : __('Lead request failed.', 'rechat-plugin'), 'status' => $result['code']),
            $result['code'] >= 400 && $result['code'] < 600 ? $result['code'] : 502
        );
    }

    $emailed = false;
    $wants_email = isset($_POST['email_estimate']) && (string) wp_unslash($_POST['email_estimate']) === '1';
    if ($tool === 'calculator' && $wants_email && isset($inputs['price'])) {
        $emailed = rch_mortgage_send_estimate_email($email, $first, $inputs, $referer);
    }

    wp_send_json_success(array('status' => $result['code'], 'emailed' => $emailed));
}
add_action('wp_ajax_rch_mortgage_lead', 'rch_ajax_mortgage_lead');
add_action('wp_ajax_nopriv_rch_mortgage_lead', 'rch_ajax_mortgage_lead');

/**
 * Rechat user id of the connected account (sender of the estimate email). Cached 12 h.
 *
 * @return string
 */
function rch_mortgage_rechat_user_id()
{
    $cached = get_transient('rch_mortgage_rechat_user_id');
    if (is_string($cached) && $cached !== '') {
        return $cached;
    }

    $token = (string) get_option('rch_rechat_access_token', '');
    $brand = (string) get_option('rch_rechat_brand_id', '');
    if ($token === '') {
        return '';
    }
    $response = wp_remote_get(
        rtrim(RECHAT_API_BASE_URL, '/') . '/users/self',
        array(
            'timeout' => 15,
            'headers' => array(
                'Accept'         => 'application/json',
                'Authorization'  => 'Bearer ' . $token,
                'X-RECHAT-BRAND' => $brand,
            ),
        )
    );
    if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200) {
        return '';
    }
    $data = json_decode((string) wp_remote_retrieve_body($response), true);
    $id   = is_array($data) && ! empty($data['data']['id']) ? sanitize_text_field((string) $data['data']['id']) : '';
    if ($id !== '') {
        set_transient('rch_mortgage_rechat_user_id', $id, 12 * HOUR_IN_SECONDS);
    }

    return $id;
}

/**
 * Brand colour for emails (Rechat primary colour when it is a real colour).
 *
 * @return string
 */
function rch_mortgage_email_color()
{
    $c = sanitize_hex_color((string) get_option('_rch_primary_color', ''));
    return ($c && strtolower($c) !== '#2271b1') ? $c : '#1f2933';
}

/**
 * Estimate email: HTML + text with the payment breakdown and tips that could lower it.
 *
 * @param string $first
 * @param array<string,float> $in
 * @param string $page_url
 * @return array{subject:string, html:string, text:string}
 */
function rch_mortgage_estimate_email_content($first, array $in, $page_url)
{
    $loan_in = rch_mortgage_lead_loan_input($in, $in['price']);
    $am      = rch_mortgage_amortization($loan_in);
    $b       = $am['breakdown'];
    $rp      = rch_mortgage_rounded_parts($b);
    $site    = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
    $color   = rch_mortgage_email_color();
    $term    = (int) $loan_in['term'];
    $rate    = (float) $loan_in['rate'];
    $page    = $page_url !== '' ? $page_url : home_url('/');

    // Tips with the visitor's own numbers.
    $tips = array();
    if ($rp['pmi'] > 0 && $b['price'] > 0) {
        $more = max(0, $b['price'] * 0.2 - $b['down']);
        $tips[] = sprintf('Reach 20%% down to skip PMI. Adding about %s to your down payment would remove the %s/month PMI charge.', rch_mortgage_money($more), rch_mortgage_money($rp['pmi']));
    }
    if ($rate > 0.5 && $b['loan'] > 0) {
        $save = $b['pi'] - rch_mortgage_monthly_pi($b['loan'], $rate - 0.25, $term);
        $tips[] = sprintf('Compare at least three lenders. A rate just 0.25%% lower would save about %s a month on this loan.', rch_mortgage_money($save));
    }
    if ($term < 30 && $b['loan'] > 0) {
        $tips[] = sprintf('A 30-year term would bring principal and interest down to about %s a month (you would pay more interest over the life of the loan).', rch_mortgage_money(rch_mortgage_monthly_pi($b['loan'], $rate, 30)));
    }
    $tips[] = 'Raise your credit score before you apply. Even a small increase can qualify you for a lower rate.';
    $tips[] = 'Ask lenders about discount points: paying a little upfront can lower your rate for the whole loan.';
    $tips[] = 'Shop your homeowners insurance and check property-tax exemptions (such as a homestead exemption) where you plan to buy.';

    $rows = array(
        array('Principal & interest', $rp['pi']),
        array('Property tax', $rp['tax']),
        array('Home insurance', $rp['ins']),
    );
    if ($rp['pmi'] > 0) {
        $rows[] = array('PMI (mortgage insurance)', $rp['pmi']);
    }
    if ($rp['hoa'] > 0) {
        $rows[] = array('HOA fees', $rp['hoa']);
    }
    $details = array(
        array('Home price', rch_mortgage_money($b['price'])),
        array('Down payment', rch_mortgage_money($b['down']) . ($b['price'] > 0 ? ' (' . round($b['down'] / $b['price'] * 100, 1) . '%)' : '')),
        array('Loan amount', rch_mortgage_money($b['loan'])),
        array('Rate and term', rch_mortgage_input_value($rate) . '%, ' . $term . ' years'),
        array('Total interest', rch_mortgage_money($am['total_interest'])),
    );

    $subject = sprintf('Your mortgage estimate: %s/month', rch_mortgage_money($rp['total']));

    $e = static function ($s) {
        return esc_html((string) $s);
    };
    $cell  = 'padding:10px 0;border-bottom:1px solid #e6e8eb;font-size:15px;';
    $html  = '<!doctype html><html><body style="margin:0;padding:0;background:#f4f5f7;">';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:24px 0;"><tr><td align="center">';
    $html .= '<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;font-family:Helvetica,Arial,sans-serif;color:#17202a;">';
    $html .= '<tr><td style="background:' . $e($color) . ';padding:22px 32px;color:#ffffff;font-size:18px;font-weight:bold;">' . $e($site) . '</td></tr>';
    $html .= '<tr><td style="padding:32px 32px 8px;">';
    $html .= '<p style="margin:0 0 12px;font-size:16px;">' . ($first !== '' ? 'Hi ' . $e($first) . ',' : 'Hi,') . '</p>';
    $html .= '<p style="margin:0 0 24px;font-size:16px;line-height:1.5;">Here is the mortgage estimate you created on ' . $e($site) . ', with a few ways you could lower the monthly payment.</p>';
    $html .= '<p style="margin:0;font-size:14px;color:#5b6570;">Estimated monthly payment</p>';
    $html .= '<p style="margin:4px 0 20px;font-size:36px;font-weight:bold;">' . $e(rch_mortgage_money($rp['total'])) . '</p>';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
    foreach ($rows as $row) {
        $html .= '<tr><td style="' . $cell . '">' . $e($row[0]) . '</td><td align="right" style="' . $cell . 'font-weight:bold;">' . $e(rch_mortgage_money($row[1])) . '</td></tr>';
    }
    $html .= '<tr><td style="padding:12px 0;font-size:16px;font-weight:bold;">Total per month</td><td align="right" style="padding:12px 0;font-size:16px;font-weight:bold;">' . $e(rch_mortgage_money($rp['total'])) . '</td></tr>';
    $html .= '</table>';
    $html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:20px;background:#f4f5f7;border-radius:8px;"><tr><td style="padding:16px 18px;">';
    foreach ($details as $d) {
        $html .= '<p style="margin:0 0 6px;font-size:14px;color:#5b6570;">' . $e($d[0]) . ': <strong style="color:#17202a;">' . $e($d[1]) . '</strong></p>';
    }
    $html .= '</td></tr></table>';
    $html .= '<h2 style="margin:32px 0 12px;font-size:20px;">Ways to lower your monthly payment</h2><ul style="margin:0;padding-left:20px;font-size:15px;line-height:1.55;">';
    foreach ($tips as $tip) {
        $html .= '<li style="margin:0 0 10px;">' . $e($tip) . '</li>';
    }
    $html .= '</ul>';
    $html .= '<p style="margin:28px 0 8px;"><a href="' . esc_url($page) . '" style="display:inline-block;background:' . $e($color) . ';color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 22px;border-radius:8px;">Revisit your estimate</a></p>';
    $html .= '<p style="margin:16px 0 0;font-size:15px;line-height:1.5;">Questions? Just reply to this email and we will help.</p>';
    $html .= '</td></tr>';
    $html .= '<tr><td style="padding:24px 32px 28px;font-size:12px;line-height:1.5;color:#7a838c;">Estimates are for illustration only and are not a loan offer. Taxes, insurance and PMI vary by location, lender and credit profile.</td></tr>';
    $html .= '</table></td></tr></table></body></html>';

    $text  = ($first !== '' ? 'Hi ' . $first . ',' : 'Hi,') . "\n\nHere is the mortgage estimate you created on " . $site . ".\n\n";
    $text .= 'Estimated monthly payment: ' . rch_mortgage_money($rp['total']) . "\n";
    foreach ($rows as $row) {
        $text .= '- ' . $row[0] . ': ' . rch_mortgage_money($row[1]) . "\n";
    }
    $text .= "\n";
    foreach ($details as $d) {
        $text .= $d[0] . ': ' . $d[1] . "\n";
    }
    $text .= "\nWays to lower your monthly payment:\n";
    foreach ($tips as $tip) {
        $text .= '- ' . $tip . "\n";
    }
    $text .= "\nRevisit your estimate: " . $page . "\n\nEstimates are for illustration only and are not a loan offer.";

    return array('subject' => $subject, 'html' => $html, 'text' => $text);
}

/**
 * Send the estimate email through Rechat (POST /emails). At most one email per address
 * every 10 minutes. Returns true when Rechat accepted the email.
 *
 * @param string $email
 * @param string $first
 * @param array<string,float> $in
 * @param string $page_url
 * @return bool
 */
function rch_mortgage_send_estimate_email($email, $first, array $in, $page_url)
{
    if (! is_email($email)) {
        return false;
    }
    $throttle = 'rch_mt_mail_' . md5(strtolower($email));
    if (get_transient($throttle)) {
        return false;
    }

    $token = (string) get_option('rch_rechat_access_token', '');
    $brand = (string) get_option('rch_rechat_brand_id', '');
    $from  = rch_mortgage_rechat_user_id();
    if ($token === '' || $brand === '' || $from === '') {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Rechat mortgage estimate email: missing token, brand or Rechat user id.');
        }
        return false;
    }

    $content = rch_mortgage_estimate_email_content($first, $in, $page_url);
    $body    = array(
        'from'                  => $from,
        'brand'                 => $brand,
        'to'                    => array(array('email' => $email, 'recipient_type' => 'Email')),
        'subject'               => $content['subject'],
        'html'                  => $content['html'],
        'text'                  => $content['text'],
        'due_at'                => gmdate('Y-m-d\TH:i:s.000\Z'),
        'notifications_enabled' => false,
        'tags'                  => array('mortgage-estimate'),
        'headers'               => (object) array(),
    );

    /**
     * Filter the Rechat email campaign body for the estimate email.
     *
     * @param array $body
     * @param array $in Visitor inputs.
     */
    $body = apply_filters('rch_mortgage_estimate_email_body', $body, $in);

    $response = wp_remote_post(
        rtrim(RECHAT_API_BASE_URL, '/') . '/emails',
        array(
            'timeout' => 25,
            'headers' => array(
                'Content-Type'   => 'application/json',
                'Authorization'  => 'Bearer ' . $token,
                'X-RECHAT-BRAND' => $brand,
            ),
            'body'    => wp_json_encode($body),
        )
    );
    $code = is_wp_error($response) ? 0 : (int) wp_remote_retrieve_response_code($response);
    if ($code < 200 || $code >= 300) {
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log('Rechat mortgage estimate email failed: HTTP ' . $code . ' ' . (is_wp_error($response) ? $response->get_error_message() : substr((string) wp_remote_retrieve_body($response), 0, 300)));
        }
        return false;
    }

    set_transient($throttle, 1, 10 * MINUTE_IN_SECONDS);
    return true;
}
