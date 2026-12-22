<?php
/**
 * Rechat Plugin – Multisite: email many agents the login to their sub-site.
 *
 * The “Email logins to agents” card first checks who would get an email, then sends them one agent
 * per request. A run of several hundred therefore never hits a PHP time limit, can be stopped, and
 * can be picked up again (agents already emailed are skipped). Each send does the same as
 * “Update editor”: account created if missing, new password, login email.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/**
 * Reasons an agent is left out of a run, as shown to the admin.
 *
 * @return array<string,string>
 */
function rch_multisite_login_email_skip_labels(): array
{
    return [
        'not_agent'   => __('Not a published agent', 'rechat-plugin'),
        'no_site'     => __('No active sub-site', 'rechat-plugin'),
        'no_email'    => __('No valid email on the agent profile', 'rechat-plugin'),
        'super_admin' => __('Email belongs to a network super admin, whose password would change', 'rechat-plugin'),
        'emailed'     => __('Already got a login email', 'rechat-plugin'),
        'signed_in'   => __('Signed in right now', 'rechat-plugin'),
        'shared'      => __('Same email as another agent', 'rechat-plugin'),
    ];
}

/**
 * Why this agent should not get a login email in a bulk run.
 *
 * @param  int  $agent_post_id Agent post ID.
 * @param  bool $skip_done     Also leave out agents who were emailed before or are signed in.
 * @return string              Key of {@see rch_multisite_login_email_skip_labels()}, or '' to send.
 */
function rch_multisite_login_email_skip_reason(int $agent_post_id, bool $skip_done): string
{
    if (get_post_type($agent_post_id) !== 'agents' || get_post_status($agent_post_id) !== 'publish') {
        return 'not_agent';
    }

    if (! rch_multisite_is_agent_site_enabled($agent_post_id) || ! rch_multisite_get_agent_blog_id($agent_post_id)) {
        return 'no_site';
    }

    $email = sanitize_email((string) get_post_meta($agent_post_id, 'email', true));

    if (! is_email($email)) {
        return 'no_email';
    }

    $user_id = (int) email_exists($email);

    if ($user_id && is_super_admin($user_id)) {
        return 'super_admin';
    }

    if ($skip_done) {
        if (get_post_meta($agent_post_id, '_rch_agent_login_emailed_at', true)) {
            return 'emailed';
        }

        if ($user_id && WP_Session_Tokens::get_instance($user_id)->get_all()) {
            return 'signed_in';
        }
    }

    return '';
}

/**
 * Checks shared by both AJAX calls. Ends the request when one fails.
 *
 * @return void
 */
function rch_multisite_login_emails_verify_request(): void
{
    check_ajax_referer('rch_multisite_login_emails', '_nonce');

    if (! current_user_can('manage_network_options')) {
        wp_send_json_error(__('Insufficient permissions.', 'rechat-plugin'));
    }

    if (! rch_multisite_is_agent_credentials_email_enabled()) {
        wp_send_json_error(__('Turn on “Agent login emails” in Network settings and save first.', 'rechat-plugin'));
    }
}

/**
 * AJAX: list who a run would email. Sends and changes nothing.
 *
 * @return void
 */
function rch_multisite_ajax_login_emails_check(): void
{
    rch_multisite_login_emails_verify_request();

    $skip_done = ! empty($_POST['skip_done']);
    $pasted    = isset($_POST['only']) ? trim((string) wp_unslash($_POST['only'])) : '';
    $wanted    = []; // Pasted address => still without a matching agent.

    if ($pasted !== '') {
        preg_match_all('/[a-z0-9._%+&\'-]+@[a-z0-9.-]+/', strtolower($pasted), $found);
        $wanted = array_fill_keys(array_map(static fn($email) => trim($email, ".'-"), $found[0]), true);

        // A list without a single address must never turn into "everyone".
        if (! $wanted) {
            wp_send_json_error(__('No email addresses found in the list. Paste the agents’ emails, or empty the box to include every agent.', 'rechat-plugin'));
        }
    }

    $agents = get_posts([
        'post_type'   => 'agents',
        'numberposts' => -1,
        'post_status' => 'publish',
        'orderby'     => 'title',
        'order'       => 'ASC',
    ]);

    $send    = [];
    $skipped = [];
    $seen    = [];

    foreach ($agents as $agent) {
        $email = strtolower(sanitize_email((string) get_post_meta($agent->ID, 'email', true)));

        if ($pasted !== '') {
            if (! isset($wanted[$email])) {
                continue;
            }
            $wanted[$email] = false;
        }

        $reason = rch_multisite_login_email_skip_reason($agent->ID, $skip_done);

        // One account per address: a second email would replace the password in the first.
        if ($reason === '' && isset($seen[$email])) {
            $reason = 'shared';
        }

        if ($reason !== '') {
            $skipped[$reason][] = $agent->post_title;
            continue;
        }

        $seen[$email] = true;
        $send[]       = ['id' => $agent->ID, 'name' => esc_html($agent->post_title)];
    }

    $notes     = [];
    $unmatched = array_keys(array_filter($wanted));

    if ($unmatched) {
        $notes[] = sprintf(
            /* translators: 1: number of addresses, 2: the addresses */
            esc_html__('No agent has this email (%1$d): %2$s', 'rechat-plugin'),
            count($unmatched),
            esc_html(implode(', ', $unmatched))
        );
    }

    foreach (rch_multisite_login_email_skip_labels() as $reason => $label) {
        if (empty($skipped[$reason])) {
            continue;
        }

        $names = $skipped[$reason];
        $more  = count($names) - 10;
        $notes[] = sprintf(
            /* translators: 1: reason, 2: number of agents, 3: agent names */
            esc_html__('Skipped. %1$s (%2$d): %3$s', 'rechat-plugin'),
            esc_html($label),
            count($names),
            esc_html(implode(', ', array_slice($names, 0, 10)))
        ) . ($more > 0
            /* translators: %d: number of agents not listed by name */
            ? ' ' . sprintf(esc_html__('and %d more', 'rechat-plugin'), $more)
            : '');
    }

    wp_send_json_success([
        'message' => sprintf(
            /* translators: %d: number of agents */
            esc_html(_n('%d agent will get a login email.', '%d agents will get a login email.', count($send), 'rechat-plugin')),
            count($send)
        ),
        'errors'  => $notes,
        'agents'  => $send,
    ]);
}
add_action('wp_ajax_rch_multisite_login_emails_check', 'rch_multisite_ajax_login_emails_check');

/**
 * AJAX: email one agent their login.
 *
 * @return void
 */
function rch_multisite_ajax_login_emails_send(): void
{
    rch_multisite_login_emails_verify_request();

    $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
    // Checked again here: the agent may have been emailed or changed since the list was made.
    $reason  = rch_multisite_login_email_skip_reason($post_id, ! empty($_POST['skip_done']));

    if ($reason !== '') {
        wp_send_json_success([
            'sent' => false,
            'note' => esc_html(rch_multisite_login_email_skip_labels()[$reason]),
        ]);
    }

    $result = rch_multisite_sync_agent_site_editor($post_id, rch_multisite_get_agent_blog_id($post_id), true, false);

    if (empty($result['emailed'])) {
        wp_send_json_error(esc_html($result['message'] ?? __('An error occurred.', 'rechat-plugin')));
    }

    wp_send_json_success(['sent' => true]);
}
add_action('wp_ajax_rch_multisite_login_emails_send', 'rch_multisite_ajax_login_emails_send');
