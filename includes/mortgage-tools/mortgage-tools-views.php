<?php

/**
 * Mortgage tools: markup for the Mortgage Calculator, Affordability Calculator,
 * Mortgage Rates and the tabbed "Mortgage tools" container.
 *
 * Every value is computed in PHP for the first paint (no-JS + editor preview);
 * assets/js/rch-mortgage-tools.js recalculates on input.
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/** Slider ranges (the typed value may go beyond them; the slider then pins at its end). */
function rch_mortgage_slider_ranges()
{
    return array(
        'price'   => array(50000, 2000000, 5000),
        'downPct' => array(0, 50, 0.5),
        'rate'    => array(2, 10, 0.01),
        'income'  => array(20000, 500000, 1000),
        'debts'   => array(0, 5000, 25),
        'down'    => array(0, 400000, 1000),
        'loan'    => array(100000, 1500000, 5000),
    );
}

/**
 * Number for an input (no trailing zeros, thousands separators for money).
 *
 * @param float $value
 * @param bool  $money
 * @return string
 */
function rch_mortgage_input_value($value, $money = false)
{
    if ($money) {
        return number_format(round((float) $value));
    }

    return rtrim(rtrim(number_format((float) $value, 3, '.', ''), '0'), '.');
}

/**
 * Short money label for tabs / chips ($348K, $1.2M).
 *
 * @param float $value
 * @return string
 */
function rch_mortgage_money_short($value)
{
    $value = (float) $value;
    if ($value >= 1000000) {
        return '$' . rtrim(rtrim(number_format($value / 1000000, 2), '0'), '.') . 'M';
    }
    if ($value >= 1000) {
        return '$' . number_format(round($value / 1000)) . 'K';
    }
    return rch_mortgage_money($value);
}

/**
 * Field with an editable value and a slider under it.
 *
 * @param string $uid
 * @param string $field   data-field key (the slider is data-range-for the same key).
 * @param string $label
 * @param float  $value
 * @param array<string,mixed> $opts prefix, suffix, money (bool), hint, extra (html after value), range key,
 *                                  range_values (array min, max, step: overrides the shared range)
 * @return string
 */
function rch_mortgage_slider_field($uid, $field, $label, $value, array $opts = array())
{
    $ranges = rch_mortgage_slider_ranges();
    $range  = $ranges[$opts['range'] ?? $field] ?? array(0, 100, 1);
    if (! empty($opts['range_values']) && is_array($opts['range_values']) && count($opts['range_values']) === 3) {
        $range = array_values($opts['range_values']);
    }
    $money  = ! empty($opts['money']);
    $id     = $uid . '-' . $field;
    $hint   = (string) ($opts['hint'] ?? '');

    ob_start();
    ?>
    <div class="rch-mt-field">
        <div class="rch-mt-field__head">
            <label class="rch-mt-field__label" for="<?php echo esc_attr($id); ?>"><?php echo esc_html($label); ?></label>
            <div class="rch-mt-field__values">
                <?php echo $opts['extra_before'] ?? ''; // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <span class="rch-mt-value">
                    <?php if (! empty($opts['prefix'])) : ?><span class="rch-mt-value__affix" aria-hidden="true"><?php echo esc_html($opts['prefix']); ?></span><?php endif; ?>
                    <input class="rch-mt-value__input" type="text" inputmode="decimal" autocomplete="off" id="<?php echo esc_attr($id); ?>" data-field="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr(rch_mortgage_input_value($value, $money)); ?>"<?php echo $hint !== '' ? ' aria-describedby="' . esc_attr($id) . '-hint"' : ''; ?> />
                    <?php if (! empty($opts['suffix'])) : ?><span class="rch-mt-value__affix" aria-hidden="true"><?php echo esc_html($opts['suffix']); ?></span><?php endif; ?>
                </span>
            </div>
        </div>
        <input class="rch-mt-range" type="range" data-range-for="<?php echo esc_attr($opts['range_for'] ?? $field); ?>" min="<?php echo esc_attr((string) $range[0]); ?>" max="<?php echo esc_attr((string) $range[1]); ?>" step="<?php echo esc_attr((string) $range[2]); ?>" value="<?php echo esc_attr((string) min($range[1], max($range[0], (float) ($opts['range_value'] ?? $value)))); ?>" aria-label="<?php echo esc_attr($label); ?>" tabindex="-1" />
        <p class="rch-mt-field__hint" id="<?php echo esc_attr($id); ?>-hint" data-hint="<?php echo esc_attr($field); ?>"<?php echo $hint === '' ? ' hidden' : ''; ?>><?php echo esc_html($hint); ?></p>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Loan term as a segmented control (radio buttons).
 *
 * @param string $uid
 * @param int    $term
 * @return string
 */
function rch_mortgage_term_field($uid, $term)
{
    ob_start();
    ?>
    <fieldset class="rch-mt-field rch-mt-term">
        <legend class="rch-mt-field__label"><?php esc_html_e('Loan term', 'rechat-plugin'); ?></legend>
        <div class="rch-mt-segment">
            <?php foreach (array(30, 20, 15, 10) as $years) : ?>
                <label class="rch-mt-segment__item">
                    <input type="radio" name="<?php echo esc_attr($uid); ?>-term" value="<?php echo esc_attr((string) $years); ?>" data-field="term" <?php checked((int) $term, $years); ?> />
                    <span><?php echo esc_html(sprintf(__('%d yr', 'rechat-plugin'), $years)); ?></span>
                </label>
            <?php endforeach; ?>
        </div>
    </fieldset>
    <?php
    return (string) ob_get_clean();
}

/**
 * Interest rate slider + "use this week's average" chip.
 *
 * @param string $uid
 * @param float  $rate
 * @param bool   $rate_auto
 * @return string
 */
function rch_mortgage_rate_field($uid, $rate, $rate_auto)
{
    $data = rch_mortgage_rates_get();
    $hint = '';
    if ($rate_auto && ! empty($data['as_of'])) {
        $hint = sprintf(
            /* translators: %s: date */
            __('Freddie Mac national average, week of %s', 'rechat-plugin'),
            wp_date('M j, Y', strtotime($data['as_of'] . ' 12:00:00'))
        );
    }
    $chip = '<button type="button" class="rch-mt-chip" data-rch-mt-avg-rate' . ($rate_auto ? ' hidden' : '') . '>' . esc_html__('Use avg.', 'rechat-plugin') . '</button>';

    return rch_mortgage_slider_field($uid, 'rate', __('Interest rate', 'rechat-plugin'), $rate, array(
        'suffix'       => '%',
        'hint'         => $hint,
        'extra_before' => $chip,
    ));
}

/**
 * Taxes / insurance / PMI / HOA (progressive disclosure).
 *
 * @param string $uid
 * @param array<string,mixed> $a
 * @param array<string,string> $help Help text per field (taxRate, insRate, pmiRate, hoa) replacing the default.
 * @return string
 */
function rch_mortgage_costs_fields($uid, array $a, array $help = array())
{
    $rows = array(
        array('taxRate', __('Property tax', 'rechat-plugin'), $a['propertyTaxRate'], '%', $help['taxRate'] ?? __('per year, of the home price', 'rechat-plugin')),
        array('insRate', __('Home insurance', 'rechat-plugin'), $a['insuranceRate'], '%', $help['insRate'] ?? __('per year, of the home price', 'rechat-plugin')),
        array('pmiRate', __('PMI', 'rechat-plugin'), $a['pmiRate'], '%', $help['pmiRate'] ?? __('per year, of the loan · under 20% down', 'rechat-plugin')),
        array('hoa', __('HOA fees', 'rechat-plugin'), $a['hoa'], '$', $help['hoa'] ?? __('per month', 'rechat-plugin')),
    );

    ob_start();
    ?>
    <details class="rch-mt-more">
        <summary>
            <span><?php esc_html_e('Taxes, insurance, PMI & HOA', 'rechat-plugin'); ?></span>
            <span class="rch-mt-more__sum" data-out="extrasSummary"></span>
        </summary>
        <div class="rch-mt-more__grid">
            <?php foreach ($rows as $row) : ?>
                <?php list($field, $label, $value, $unit, $help) = $row; ?>
                <div class="rch-mt-mini">
                    <label class="rch-mt-mini__label" for="<?php echo esc_attr($uid . '-' . $field); ?>"><?php echo esc_html($label); ?></label>
                    <span class="rch-mt-value rch-mt-value--box">
                        <?php if ($unit === '$') : ?><span class="rch-mt-value__affix" aria-hidden="true">$</span><?php endif; ?>
                        <input class="rch-mt-value__input" type="text" inputmode="decimal" autocomplete="off" id="<?php echo esc_attr($uid . '-' . $field); ?>" data-field="<?php echo esc_attr($field); ?>" value="<?php echo esc_attr(rch_mortgage_input_value($value, $unit === '$')); ?>" aria-describedby="<?php echo esc_attr($uid . '-' . $field); ?>-hint" />
                        <?php if ($unit === '%') : ?><span class="rch-mt-value__affix" aria-hidden="true">%</span><?php endif; ?>
                    </span>
                    <span class="rch-mt-mini__hint" id="<?php echo esc_attr($uid . '-' . $field); ?>-hint"><?php echo esc_html($help); ?> <strong data-hint="<?php echo esc_attr($field); ?>"></strong></span>
                </div>
            <?php endforeach; ?>
        </div>
    </details>
    <?php
    return (string) ob_get_clean();
}

/**
 * Donut (SVG, circumference 100) + legend for a payment breakdown.
 *
 * @param array<string,float|bool> $b
 * @param string $center_label
 * @return string
 */
function rch_mortgage_donut_html(array $b, $center_label)
{
    $parts = array(
        'pi'  => __('Principal & interest', 'rechat-plugin'),
        'tax' => __('Property tax', 'rechat-plugin'),
        'ins' => __('Home insurance', 'rechat-plugin'),
        'pmi' => __('PMI', 'rechat-plugin'),
        'hoa' => __('HOA fees', 'rechat-plugin'),
    );
    $total  = max(0.01, (float) $b['total']);
    $rp     = rch_mortgage_rounded_parts($b); // shown values add up to the shown total
    $offset = 0.0;
    $active = array_filter(array_keys($parts), static function ($k) use ($b) {
        return (float) $b[$k] > 0;
    });
    $gap = count($active) > 1 ? 0.8 : 0;

    ob_start();
    ?>
    <div class="rch-mt-donut">
        <div class="rch-mt-donut__chart">
            <svg viewBox="0 0 42 42" class="rch-mt-donut__svg" aria-hidden="true" focusable="false">
                <circle class="rch-mt-donut__track" cx="21" cy="21" r="15.9155" />
                <?php foreach ($parts as $key => $label) : ?>
                    <?php
                    $share = (float) $b[$key] / $total * 100;
                    $len   = $share > 0 ? max(0.01, $share - $gap) : 0;
                    ?>
                    <circle class="rch-mt-donut__seg rch-mt-donut__seg--<?php echo esc_attr($key); ?>" data-seg="<?php echo esc_attr($key); ?>" cx="21" cy="21" r="15.9155" stroke-dasharray="<?php echo esc_attr(round($len, 3) . ' ' . round(100 - $len, 3)); ?>" stroke-dashoffset="<?php echo esc_attr((string) round(25 - $offset, 3)); ?>" />
                    <?php $offset += $share; ?>
                <?php endforeach; ?>
            </svg>
            <div class="rch-mt-donut__center" aria-live="polite" aria-atomic="true">
                <span class="rch-mt-donut__value" data-out="total"><?php echo esc_html(rch_mortgage_money($rp['total'])); ?></span>
                <span class="rch-mt-donut__label"><?php echo esc_html($center_label); ?></span>
            </div>
        </div>
        <ul class="rch-mt-legend">
            <?php foreach ($parts as $key => $label) : ?>
                <li class="rch-mt-legend__row" data-row="<?php echo esc_attr($key); ?>"<?php echo ((float) $b[$key] <= 0 && in_array($key, array('pmi', 'hoa'), true)) ? ' hidden' : ''; ?>>
                    <span class="rch-mt-legend__dot rch-mt-legend__dot--<?php echo esc_attr($key); ?>" aria-hidden="true"></span>
                    <span class="rch-mt-legend__label"><?php echo esc_html($label); ?></span>
                    <span class="rch-mt-legend__pct" data-pct="<?php echo esc_attr($key); ?>"><?php echo esc_html(round((float) $b[$key] / $total * 100) . '%'); ?></span>
                    <span class="rch-mt-legend__value" data-out="<?php echo esc_attr($key); ?>"><?php echo esc_html(rch_mortgage_money($rp[$key])); ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Principal vs interest per year (stacked columns) — "where your payments go".
 *
 * @param array<int,array<string,float>> $years
 * @return string
 */
function rch_mortgage_years_chart_html(array $years)
{
    if (! $years) {
        return '';
    }
    $max = 0.0;
    foreach ($years as $y) {
        $max = max($max, $y['principal'] + $y['interest']);
    }
    $max   = max(1.0, $max);
    $first = $years[0];

    ob_start();
    ?>
    <div class="rch-mt-years">
        <div class="rch-mt-years__head">
            <span class="rch-mt-years__title"><?php esc_html_e('Where your payments go', 'rechat-plugin'); ?></span>
            <span class="rch-mt-years__keys">
                <span><i class="rch-mt-years__key rch-mt-years__key--p" aria-hidden="true"></i><?php esc_html_e('Principal', 'rechat-plugin'); ?></span>
                <span><i class="rch-mt-years__key rch-mt-years__key--i" aria-hidden="true"></i><?php esc_html_e('Interest', 'rechat-plugin'); ?></span>
            </span>
        </div>
        <p class="rch-mt-years__readout" data-out="yearReadout" aria-live="polite">
            <?php
            printf(
                /* translators: 1: year, 2: principal, 3: interest */
                esc_html__('Year %1$s · Principal %2$s · Interest %3$s', 'rechat-plugin'),
                esc_html((string) $first['year']),
                esc_html(rch_mortgage_money($first['principal'])),
                esc_html(rch_mortgage_money($first['interest']))
            );
            ?>
        </p>
        <div class="rch-mt-years__bars" data-out="yearBars" tabindex="0" role="img" aria-label="<?php esc_attr_e('Principal and interest paid each year. Use the arrow keys to read each year.', 'rechat-plugin'); ?>">
            <?php foreach ($years as $y) : ?>
                <?php $h = ($y['principal'] + $y['interest']) / $max * 100; ?>
                <span class="rch-mt-years__bar" style="height: <?php echo esc_attr((string) round($h, 2)); ?>%">
                    <span class="rch-mt-years__i" style="flex-grow: <?php echo esc_attr((string) round($y['interest'])); ?>"></span>
                    <span class="rch-mt-years__p" style="flex-grow: <?php echo esc_attr((string) round($y['principal'])); ?>"></span>
                </span>
            <?php endforeach; ?>
        </div>
        <div class="rch-mt-years__axis" aria-hidden="true">
            <span><?php esc_html_e('Year 1', 'rechat-plugin'); ?></span>
            <span data-out="lastYear"><?php echo esc_html(sprintf(__('Year %d', 'rechat-plugin'), count($years))); ?></span>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Tab metadata a tool exposes to the tabbed container.
 *
 * @param string $tool
 * @param string $label
 * @param string $value Live headline (updated by JS).
 * @return string data-* attributes.
 */
function rch_mortgage_tab_attrs($tool, $label, $value)
{
    return ' data-tab-label="' . esc_attr($label) . '" data-tab-value="' . esc_attr($value) . '"';
}

/**
 * Mortgage Calculator.
 *
 * @param array<string,mixed> $raw Block attributes or camelCased shortcode atts.
 * @return string
 */
function rch_render_mortgage_calculator($raw = array())
{
    rch_mortgage_tools_enqueue_assets();

    $a   = rch_mortgage_tool_normalize_atts('calculator', $raw);
    $uid = rch_mortgage_instance_id($a, 'rch-mt-calc-');
    list($rate, $rate_auto) = rch_mortgage_tool_rate($a);

    $price    = max(0, $a['homePrice']);
    $down_pct = min(100, max(0, $a['downPaymentPercent']));
    $down     = $price * $down_pct / 100;
    $am = rch_mortgage_amortization(array(
        'price'    => $price,
        'down'     => $down,
        'rate'     => $rate,
        'term'     => $a['loanTerm'],
        'tax_rate' => $a['propertyTaxRate'],
        'ins_rate' => $a['insuranceRate'],
        'pmi_rate' => $a['pmiRate'],
        'hoa'      => $a['hoa'],
    ));
    $b = $am['breakdown'];

    // Listing detail page (rch_listing_mortgage_section_html): price slider around the
    // list price, field help naming the MLS source, listing id / MLS # on the lead.
    $listing = isset($raw['listing']) && is_array($raw['listing']) ? $raw['listing'] : array();

    $config = array('rateAuto' => $rate_auto, 'tabValue' => __('%s/mo', 'rechat-plugin'));

    ob_start();
    ?>
    <section class="<?php echo rch_mortgage_wrapper_class('calculator', $raw); // phpcs:ignore WordPress.Security.EscapeOutput ?>" id="<?php echo esc_attr($uid); ?>" data-rch-mt="calculator" data-config="<?php echo esc_attr(wp_json_encode($config)); ?>"<?php echo rch_mortgage_tab_attrs('calculator', $a['title'] !== '' ? $a['title'] : __('Mortgage calculator', 'rechat-plugin'), sprintf(__('%s/mo', 'rechat-plugin'), rch_mortgage_money($b['total']))); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
        <?php echo rch_mortgage_head_html($a); // phpcs:ignore WordPress.Security.EscapeOutput ?>
        <div class="rch-mt__grid">
            <form class="rch-mt__inputs" onsubmit="return false;" aria-label="<?php esc_attr_e('Loan details', 'rechat-plugin'); ?>">
                <?php
                echo rch_mortgage_slider_field($uid, 'price', __('Home price', 'rechat-plugin'), $price, array('prefix' => '$', 'money' => true, 'range_values' => $listing['priceRange'] ?? array(), 'hint' => (string) ($listing['priceHint'] ?? ''))); // phpcs:ignore WordPress.Security.EscapeOutput
                $down_pct_input = '<span class="rch-mt-value rch-mt-value--pct"><input class="rch-mt-value__input" type="text" inputmode="decimal" autocomplete="off" data-field="downPct" aria-label="' . esc_attr__('Down payment percent', 'rechat-plugin') . '" value="' . esc_attr(rch_mortgage_input_value($down_pct)) . '" /><span class="rch-mt-value__affix" aria-hidden="true">%</span></span>';
                echo rch_mortgage_slider_field($uid, 'down', __('Down payment', 'rechat-plugin'), $down, array('prefix' => '$', 'money' => true, 'range' => 'downPct', 'range_for' => 'downPct', 'range_value' => $down_pct, 'extra_before' => $down_pct_input)); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_rate_field($uid, $rate, $rate_auto); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_term_field($uid, $a['loanTerm']); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_costs_fields($uid, $a, (array) ($listing['help'] ?? array())); // phpcs:ignore WordPress.Security.EscapeOutput
                ?>
            </form>

            <div class="rch-mt__results">
                <?php echo rch_mortgage_donut_html($b, __('per month', 'rechat-plugin')); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <dl class="rch-mt-stats">
                    <div><dt><?php esc_html_e('Loan amount', 'rechat-plugin'); ?></dt><dd data-out="loan"><?php echo esc_html(rch_mortgage_money($b['loan'])); ?></dd></div>
                    <div><dt><?php esc_html_e('Total interest', 'rechat-plugin'); ?></dt><dd data-out="interest"><?php echo esc_html(rch_mortgage_money($am['total_interest'])); ?></dd></div>
                    <div><dt><?php esc_html_e('Payoff', 'rechat-plugin'); ?></dt><dd data-out="payoff"><?php echo esc_html(wp_date('M Y', strtotime('+' . $am['months'] . ' months'))); ?></dd></div>
                    <div data-row="pmiEnds"<?php echo $am['pmi_months'] > 0 ? '' : ' hidden'; ?>><dt><?php esc_html_e('PMI ends', 'rechat-plugin'); ?></dt><dd data-out="pmiEnds"><?php echo esc_html($am['pmi_months'] > 0 ? wp_date('M Y', strtotime('+' . $am['pmi_months'] . ' months')) : ''); ?></dd></div>
                </dl>
                <?php echo rch_mortgage_lead_cta_html($uid, $a, 'calculator', $listing); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            </div>
        </div>

        <?php if ($a['showAmortization']) : ?>
            <div class="rch-mt-schedule">
                <?php echo rch_mortgage_years_chart_html($am['years']); // phpcs:ignore WordPress.Security.EscapeOutput ?>
                <details class="rch-mt-more rch-mt-more--table">
                    <summary><span><?php esc_html_e('Amortization schedule (table)', 'rechat-plugin'); ?></span></summary>
                    <div class="rch-mt-table-wrap" tabindex="0">
                        <table class="rch-mt-table">
                            <thead><tr>
                                <th scope="col"><?php esc_html_e('Year', 'rechat-plugin'); ?></th>
                                <th scope="col"><?php esc_html_e('Principal', 'rechat-plugin'); ?></th>
                                <th scope="col"><?php esc_html_e('Interest', 'rechat-plugin'); ?></th>
                                <th scope="col"><?php esc_html_e('Balance', 'rechat-plugin'); ?></th>
                            </tr></thead>
                            <tbody data-out="schedule">
                                <?php foreach ($am['years'] as $row) : ?>
                                    <tr>
                                        <th scope="row"><?php echo esc_html((string) $row['year']); ?></th>
                                        <td><?php echo esc_html(rch_mortgage_money($row['principal'])); ?></td>
                                        <td><?php echo esc_html(rch_mortgage_money($row['interest'])); ?></td>
                                        <td><?php echo esc_html(rch_mortgage_money($row['balance'])); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        <?php endif; ?>

        <p class="rch-mt__disclaimer"><?php esc_html_e('Estimates for illustration only, not a loan offer. Taxes, insurance and PMI vary by location, lender and credit profile.', 'rechat-plugin'); ?></p>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Semicircle debt-to-income gauge (0–60% scale).
 *
 * @param float $dti
 * @return string
 */
function rch_mortgage_gauge_html($dti)
{
    $scale   = 60;
    $ok      = RCH_MORTGAGE_DTI_AFFORDABLE / $scale * 100;
    $stretch = (RCH_MORTGAGE_DTI_STRETCH - RCH_MORTGAGE_DTI_AFFORDABLE) / $scale * 100;
    $angle   = min(180, max(0, $dti / $scale * 180)) - 90;
    $arc     = 'M 20 100 A 80 80 0 0 1 180 100';

    ob_start();
    ?>
    <div class="rch-mt-gauge">
        <svg class="rch-mt-gauge__svg" viewBox="0 0 200 112" aria-hidden="true" focusable="false">
            <path class="rch-mt-gauge__zone rch-mt-gauge__zone--ok" d="<?php echo esc_attr($arc); ?>" pathLength="100" stroke-dasharray="<?php echo esc_attr(round($ok - 0.8, 2) . ' 100'); ?>" />
            <path class="rch-mt-gauge__zone rch-mt-gauge__zone--stretch" d="<?php echo esc_attr($arc); ?>" pathLength="100" stroke-dasharray="<?php echo esc_attr(round($stretch - 0.8, 2) . ' 100'); ?>" stroke-dashoffset="<?php echo esc_attr((string) round(-$ok, 2)); ?>" />
            <path class="rch-mt-gauge__zone rch-mt-gauge__zone--hard" d="<?php echo esc_attr($arc); ?>" pathLength="100" stroke-dasharray="<?php echo esc_attr(round(100 - $ok - $stretch, 2) . ' 100'); ?>" stroke-dashoffset="<?php echo esc_attr((string) round(-($ok + $stretch), 2)); ?>" />
            <g class="rch-mt-gauge__needle" data-out="gaugeNeedle" style="transform: rotate(<?php echo esc_attr((string) round($angle, 2)); ?>deg)">
                <line x1="100" y1="100" x2="100" y2="34" />
                <circle cx="100" cy="100" r="6" />
            </g>
        </svg>
        <div class="rch-mt-gauge__readout">
            <span class="rch-mt-gauge__value"><span data-out="dti"><?php echo esc_html((string) round($dti)); ?></span>%</span>
            <span class="rch-mt-gauge__label"><?php esc_html_e('debt-to-income', 'rechat-plugin'); ?> · <strong data-out="tier"><?php esc_html_e('Affordable', 'rechat-plugin'); ?></strong></span>
        </div>
        <ul class="rch-mt-gauge__keys">
            <li><i class="rch-mt-gauge__key rch-mt-gauge__key--ok" aria-hidden="true"></i><?php echo esc_html(sprintf(__('Comfortable ≤%d%%', 'rechat-plugin'), RCH_MORTGAGE_DTI_AFFORDABLE)); ?></li>
            <li><i class="rch-mt-gauge__key rch-mt-gauge__key--stretch" aria-hidden="true"></i><?php echo esc_html(sprintf(__('Stretch %1$d–%2$d%%', 'rechat-plugin'), RCH_MORTGAGE_DTI_AFFORDABLE, RCH_MORTGAGE_DTI_STRETCH)); ?></li>
            <li><i class="rch-mt-gauge__key rch-mt-gauge__key--hard" aria-hidden="true"></i><?php echo esc_html(sprintf(__('Difficult >%d%%', 'rechat-plugin'), RCH_MORTGAGE_DTI_STRETCH)); ?></li>
        </ul>
    </div>
    <?php
    return (string) ob_get_clean();
}

/**
 * Affordability Calculator.
 *
 * @param array<string,mixed> $raw
 * @return string
 */
function rch_render_mortgage_affordability($raw = array())
{
    rch_mortgage_tools_enqueue_assets();

    $a   = rch_mortgage_tool_normalize_atts('affordability', $raw);
    $uid = rch_mortgage_instance_id($a, 'rch-mt-afford-');
    list($rate, $rate_auto) = rch_mortgage_tool_rate($a);

    $r = rch_mortgage_affordability(array(
        'income'   => $a['annualIncome'],
        'debts'    => $a['monthlyDebts'],
        'down'     => $a['downPayment'],
        'rate'     => $rate,
        'term'     => $a['loanTerm'],
        'tax_rate' => $a['propertyTaxRate'],
        'ins_rate' => $a['insuranceRate'],
        'pmi_rate' => $a['pmiRate'],
        'hoa'      => $a['hoa'],
    ));
    $b = $r['breakdown'];

    $config = array(
        'rateAuto'   => $rate_auto,
        'affordable' => RCH_MORTGAGE_DTI_AFFORDABLE,
        'stretch'    => RCH_MORTGAGE_DTI_STRETCH,
    );
    $slider_max = max(100000, ceil($r['stretch_price'] * 1.35 / 10000) * 10000);

    ob_start();
    ?>
    <section class="<?php echo rch_mortgage_wrapper_class('affordability', $raw); // phpcs:ignore WordPress.Security.EscapeOutput ?>" id="<?php echo esc_attr($uid); ?>" data-rch-mt="affordability" data-zero="<?php echo $r['price'] > 0 ? '0' : '1'; ?>" data-config="<?php echo esc_attr(wp_json_encode($config)); ?>"<?php echo rch_mortgage_tab_attrs('affordability', $a['title'] !== '' ? $a['title'] : __('How much can I afford?', 'rechat-plugin'), sprintf(__('Up to %s', 'rechat-plugin'), rch_mortgage_money_short($r['price']))); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
        <?php echo rch_mortgage_head_html($a); // phpcs:ignore WordPress.Security.EscapeOutput ?>
        <div class="rch-mt__grid">
            <form class="rch-mt__inputs" onsubmit="return false;" aria-label="<?php esc_attr_e('Your finances', 'rechat-plugin'); ?>">
                <?php
                echo rch_mortgage_slider_field($uid, 'income', __('Annual income', 'rechat-plugin'), $a['annualIncome'], array('prefix' => '$', 'money' => true, 'hint' => __('Before taxes, all borrowers combined.', 'rechat-plugin'))); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_slider_field($uid, 'debts', __('Monthly debts', 'rechat-plugin'), $a['monthlyDebts'], array('prefix' => '$', 'money' => true, 'hint' => __('Car and student loans, card minimums, alimony.', 'rechat-plugin'))); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_slider_field($uid, 'down', __('Down payment', 'rechat-plugin'), $a['downPayment'], array('prefix' => '$', 'money' => true)); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_rate_field($uid, $rate, $rate_auto); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_term_field($uid, $a['loanTerm']); // phpcs:ignore WordPress.Security.EscapeOutput
                echo rch_mortgage_costs_fields($uid, $a); // phpcs:ignore WordPress.Security.EscapeOutput
                ?>
            </form>

            <div class="rch-mt__results">
                <div class="rch-mt-zero" data-rch-mt-zero role="status"<?php echo $r['price'] > 0 ? ' hidden' : ''; ?>>
                    <p class="rch-mt-zero__title"><?php esc_html_e('Based on your income and monthly debts, we couldn’t estimate a home-buying budget.', 'rechat-plugin'); ?></p>
                    <p class="rch-mt-zero__text"><?php echo esc_html(sprintf(__('Your current debts leave no room for a housing payment under the %d%% debt-to-income limit. A higher income, lower monthly debts or a larger down payment would change that.', 'rechat-plugin'), RCH_MORTGAGE_DTI_STRETCH)); ?></p>
                </div>
                <div class="rch-mt-prices" aria-live="polite" aria-atomic="true">
                    <div class="rch-mt-price rch-mt-price--main">
                        <span class="rch-mt-price__label"><?php esc_html_e('Comfortable budget', 'rechat-plugin'); ?></span>
                        <span class="rch-mt-price__value" data-out="price"><?php echo esc_html(rch_mortgage_money($r['price'])); ?></span>
                        <span class="rch-mt-price__note"><?php echo esc_html(sprintf(__('at %d%% debt-to-income', 'rechat-plugin'), RCH_MORTGAGE_DTI_AFFORDABLE)); ?></span>
                    </div>
                    <div class="rch-mt-price">
                        <span class="rch-mt-price__label"><?php esc_html_e('Stretch budget', 'rechat-plugin'); ?></span>
                        <span class="rch-mt-price__value" data-out="stretch"><?php echo esc_html(rch_mortgage_money($r['stretch_price'])); ?></span>
                        <span class="rch-mt-price__note"><?php echo esc_html(sprintf(__('at %d%% debt-to-income', 'rechat-plugin'), RCH_MORTGAGE_DTI_STRETCH)); ?></span>
                    </div>
                </div>

                <div class="rch-mt-try">
                    <div class="rch-mt-field__head">
                        <label class="rch-mt-field__label" for="<?php echo esc_attr($uid); ?>-try"><?php esc_html_e('Try a home price', 'rechat-plugin'); ?></label>
                        <output class="rch-mt-try__value" data-out="tryPrice" for="<?php echo esc_attr($uid); ?>-try"><?php echo esc_html(rch_mortgage_money($r['price'])); ?></output>
                    </div>
                    <input type="range" class="rch-mt-range" id="<?php echo esc_attr($uid); ?>-try" data-field="tryPrice" min="0" max="<?php echo esc_attr((string) $slider_max); ?>" step="5000" value="<?php echo esc_attr((string) (round($r['price'] / 5000) * 5000)); ?>" />
                </div>

                <?php echo rch_mortgage_gauge_html($r['dti']); // phpcs:ignore WordPress.Security.EscapeOutput ?>

                <?php $rp = rch_mortgage_rounded_parts($b); ?>
                <ul class="rch-mt-lines" aria-label="<?php esc_attr_e('Monthly payment at this price', 'rechat-plugin'); ?>">
                    <li data-row="pi"><span><?php esc_html_e('Principal & interest', 'rechat-plugin'); ?></span><strong data-out="pi"><?php echo esc_html(rch_mortgage_money($rp['pi'])); ?></strong></li>
                    <li data-row="tax"><span><?php esc_html_e('Property tax', 'rechat-plugin'); ?></span><strong data-out="tax"><?php echo esc_html(rch_mortgage_money($rp['tax'])); ?></strong></li>
                    <li data-row="ins"><span><?php esc_html_e('Home insurance', 'rechat-plugin'); ?></span><strong data-out="ins"><?php echo esc_html(rch_mortgage_money($rp['ins'])); ?></strong></li>
                    <li data-row="pmi"<?php echo $rp['pmi'] > 0 ? '' : ' hidden'; ?>><span><?php esc_html_e('PMI (mortgage insurance)', 'rechat-plugin'); ?></span><strong data-out="pmi"><?php echo esc_html(rch_mortgage_money($rp['pmi'])); ?></strong></li>
                    <li data-row="hoa"<?php echo $rp['hoa'] > 0 ? '' : ' hidden'; ?>><span><?php esc_html_e('HOA fees', 'rechat-plugin'); ?></span><strong data-out="hoa"><?php echo esc_html(rch_mortgage_money($rp['hoa'])); ?></strong></li>
                    <li class="rch-mt-lines__total"><span><?php esc_html_e('Monthly payment at this price', 'rechat-plugin'); ?></span><strong data-out="total"><?php echo esc_html(rch_mortgage_money($rp['total'])); ?></strong></li>
                </ul>
                <dl class="rch-mt-stats">
                    <div><dt><?php esc_html_e('Loan amount', 'rechat-plugin'); ?></dt><dd data-out="loan"><?php echo esc_html(rch_mortgage_money($b['loan'])); ?></dd></div>
                    <div><dt><?php esc_html_e('Down payment', 'rechat-plugin'); ?></dt><dd data-out="downPct"><?php echo esc_html($b['price'] > 0 ? round($b['down'] / $b['price'] * 100, 1) . '%' : '—'); ?></dd></div>
                </dl>
                <?php echo rch_mortgage_lead_cta_html($uid, $a, 'affordability'); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            </div>
        </div>
        <p class="rch-mt__disclaimer">
            <?php
            printf(
                /* translators: 1: affordable DTI, 2: stretch DTI */
                esc_html__('Comfortable = housing costs plus debts at or under %1$s%% of gross monthly income; stretch = up to %2$s%%. PMI is added under 20%% down. Estimates only, not a loan approval.', 'rechat-plugin'),
                esc_html((string) RCH_MORTGAGE_DTI_AFFORDABLE),
                esc_html((string) RCH_MORTGAGE_DTI_STRETCH)
            );
            ?>
        </p>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * 52-week line chart (30-year solid, 15-year dashed). SVG lines + HTML labels.
 *
 * @param array<string,mixed> $data Rates data.
 * @return string
 */
function rch_mortgage_rates_chart_html(array $data)
{
    $series = array();
    foreach (array('30', '15') as $key) {
        if (! empty($data['products'][$key]['history'])) {
            $series[$key] = $data['products'][$key]['history'];
        }
    }
    if (empty($series['30']) || count($series['30']) < 4) {
        return '';
    }

    $values = array();
    foreach ($series as $points) {
        foreach ($points as $p) {
            $values[] = (float) $p[1];
        }
    }
    // Round tick step (0.25 / 0.5 / 1 point) so the axis reads 6.00, 6.50, 7.00 …
    $span = max(0.2, max($values) - min($values));
    $step = 1.0;
    foreach (array(0.25, 0.5, 1.0) as $candidate) {
        if ($span / $candidate <= 5) {
            $step = $candidate;
            break;
        }
    }
    $lo = floor(min($values) / $step) * $step;
    $hi = ceil(max($values) / $step) * $step;
    if ($hi - $lo < 2 * $step) {
        $hi = $lo + 2 * $step;
    }

    $count = count($series['30']);
    $x     = static function ($i) use ($count) {
        return $count > 1 ? $i / ($count - 1) * 100 : 0;
    };
    $y = static function ($v) use ($lo, $hi) {
        return (1 - ($v - $lo) / ($hi - $lo)) * 100;
    };

    $paths = array();
    foreach ($series as $key => $points) {
        $d = '';
        foreach ($points as $i => $p) {
            $d .= ($i === 0 ? 'M' : 'L') . round($x($i), 3) . ' ' . round($y((float) $p[1]), 3) . ' ';
        }
        $paths[$key] = trim($d);
    }
    // Soft area under the 30-year line.
    $area = $paths['30'] . ' L100 100 L0 100 Z';

    $ticks = array();
    for ($t = $lo; $t <= $hi + 0.0001; $t += $step) {
        $ticks[] = round($t, 2);
    }

    $labels = array();
    foreach (array(0, (int) round($count / 4), (int) round($count / 2), (int) round($count * 3 / 4), $count - 1) as $i) {
        $labels[$i] = wp_date('M Y', strtotime($series['30'][$i][0] . ' 12:00:00'));
    }

    $chart_data = array(
        'dates' => array_map(static function ($p) {
            return wp_date('M j, Y', strtotime($p[0] . ' 12:00:00'));
        }, $series['30']),
        '30'    => array_column($series['30'], 1),
        '15'    => isset($series['15']) ? array_column($series['15'], 1) : array(),
        'lo'    => $lo,
        'hi'    => $hi,
    );

    $names = array('30' => __('30-year fixed', 'rechat-plugin'), '15' => __('15-year fixed', 'rechat-plugin'));

    ob_start();
    ?>
    <figure class="rch-mt-chart" data-rch-mt-chart="<?php echo esc_attr(wp_json_encode($chart_data)); ?>">
        <figcaption class="rch-mt-chart__head">
            <span class="rch-mt-chart__title"><?php esc_html_e('Rate trend, last 52 weeks', 'rechat-plugin'); ?></span>
            <span class="rch-mt-chart__legend">
                <?php foreach ($series as $key => $points) : ?>
                    <span class="rch-mt-chart__key rch-mt-chart__key--<?php echo esc_attr($key); ?>"><i aria-hidden="true"></i><?php echo esc_html($names[$key]); ?></span>
                <?php endforeach; ?>
            </span>
        </figcaption>
        <div class="rch-mt-chart__body">
            <div class="rch-mt-chart__yaxis" aria-hidden="true">
                <?php foreach ($ticks as $tick) : ?>
                    <span style="top: <?php echo esc_attr((string) round($y($tick), 3)); ?>%"><?php echo esc_html(number_format($tick, 2)); ?>%</span>
                <?php endforeach; ?>
            </div>
            <div class="rch-mt-chart__plot">
                <svg class="rch-mt-chart__svg" viewBox="0 0 100 100" preserveAspectRatio="none" role="img" aria-label="<?php echo esc_attr(sprintf(__('30-year fixed rate moved between %1$s%% and %2$s%% over the last 52 weeks.', 'rechat-plugin'), number_format((float) $data['products']['30']['low_52'], 2), number_format((float) $data['products']['30']['high_52'], 2))); ?>">
                    <?php foreach ($ticks as $tick) : ?>
                        <line class="rch-mt-chart__grid" x1="0" x2="100" y1="<?php echo esc_attr((string) round($y($tick), 3)); ?>" y2="<?php echo esc_attr((string) round($y($tick), 3)); ?>" vector-effect="non-scaling-stroke" />
                    <?php endforeach; ?>
                    <path class="rch-mt-chart__area" d="<?php echo esc_attr($area); ?>" />
                    <?php foreach ($paths as $key => $d) : ?>
                        <path class="rch-mt-chart__line rch-mt-chart__line--<?php echo esc_attr($key); ?>" d="<?php echo esc_attr($d); ?>" vector-effect="non-scaling-stroke" />
                    <?php endforeach; ?>
                    <line class="rch-mt-chart__cross" x1="0" x2="0" y1="0" y2="100" vector-effect="non-scaling-stroke" hidden />
                </svg>
                <?php foreach ($series as $key => $points) : ?>
                    <span class="rch-mt-chart__end rch-mt-chart__end--<?php echo esc_attr($key); ?>" style="top: <?php echo esc_attr((string) round($y((float) end($points)[1]), 3)); ?>%"><?php echo esc_html(number_format((float) end($points)[1], 2)); ?>%</span>
                    <span class="rch-mt-chart__dot rch-mt-chart__dot--<?php echo esc_attr($key); ?>" hidden></span>
                <?php endforeach; ?>
                <div class="rch-mt-chart__tip" role="presentation" hidden></div>
            </div>
            <div class="rch-mt-chart__xaxis" aria-hidden="true">
                <?php foreach ($labels as $i => $label) : ?>
                    <span style="left: <?php echo esc_attr((string) round($x($i), 3)); ?>%"><?php echo esc_html($label); ?></span>
                <?php endforeach; ?>
            </div>
        </div>
    </figure>
    <?php
    return (string) ob_get_clean();
}

/**
 * Mortgage Rates.
 *
 * @param array<string,mixed> $raw
 * @return string
 */
function rch_render_mortgage_rates($raw = array())
{
    rch_mortgage_tools_enqueue_assets();

    $a    = rch_mortgage_tool_normalize_atts('rates', $raw);
    $uid  = rch_mortgage_instance_id($a, 'rch-mt-rates-');
    $data = rch_mortgage_rates_get();
    $loan = max(1000, $a['exampleLoan']);

    $names = array('30' => __('30-year fixed', 'rechat-plugin'), '15' => __('15-year fixed', 'rechat-plugin'));
    $tab   = ! empty($data['products']['30']['rate'])
        ? sprintf(__('30-yr %s%%', 'rechat-plugin'), number_format((float) $data['products']['30']['rate'], 2))
        : '';

    ob_start();
    ?>
    <section class="<?php echo rch_mortgage_wrapper_class('rates', $raw); // phpcs:ignore WordPress.Security.EscapeOutput ?>" id="<?php echo esc_attr($uid); ?>" data-rch-mt="rates"<?php echo rch_mortgage_tab_attrs('rates', $a['title'] !== '' ? $a['title'] : __('Today’s rates', 'rechat-plugin'), $tab); // phpcs:ignore WordPress.Security.EscapeOutput ?>>
        <?php echo rch_mortgage_head_html($a); // phpcs:ignore WordPress.Security.EscapeOutput ?>
        <?php if (! $data) : ?>
            <p class="rch-mt__notice"><?php esc_html_e('Mortgage rates are not available right now. Please check back soon.', 'rechat-plugin'); ?></p>
        <?php else : ?>
            <div class="rch-mt-rates-top">
                <p class="rch-mt-rates-top__asof">
                    <?php
                    printf(
                        /* translators: %s: date */
                        esc_html__('National averages · week of %s', 'rechat-plugin'),
                        esc_html(wp_date('F j, Y', strtotime($data['as_of'] . ' 12:00:00')))
                    );
                    ?>
                </p>
                <?php
                echo rch_mortgage_slider_field($uid, 'loan', __('Loan amount', 'rechat-plugin'), $loan, array('prefix' => '$', 'money' => true)); // phpcs:ignore WordPress.Security.EscapeOutput
                ?>
            </div>

            <div class="rch-mt-rate-cards">
                <?php foreach ($data['products'] as $key => $p) : ?>
                    <?php
                    $change = $p['change'];
                    $dir    = $change === null || abs($change) < 0.005 ? 'flat' : ($change > 0 ? 'up' : 'down');
                    $lo     = (float) $p['low_52'];
                    $hi     = (float) $p['high_52'];
                    $pos    = $hi > $lo ? ((float) $p['rate'] - $lo) / ($hi - $lo) * 100 : 50;
                    ?>
                    <?php /* No <header>/<article>/<h3>: themes style the bare elements (fixed site header). */ ?>
                    <div class="rch-mt-rate-card rch-mt-rate-card--<?php echo esc_attr($key); ?>">
                        <div class="rch-mt-rate-card__head">
                            <p class="rch-mt-rate-card__name"><?php echo esc_html($names[$key] ?? $key); ?></p>
                            <span class="rch-mt-trend rch-mt-trend--<?php echo esc_attr($dir); ?>">
                                <?php if ($dir !== 'flat') : ?>
                                    <svg width="10" height="10" viewBox="0 0 10 10" aria-hidden="true" focusable="false"><path d="<?php echo $dir === 'up' ? 'M5 1l4 6H1z' : 'M5 9L1 3h8z'; ?>" fill="currentColor"/></svg>
                                <?php endif; ?>
                                <?php echo esc_html($change === null ? '—' : (($change > 0 ? '+' : '') . number_format($change, 2))); ?>
                                <span class="screen-reader-text"><?php echo esc_html($dir === 'up' ? __('percentage points higher than last week', 'rechat-plugin') : ($dir === 'down' ? __('percentage points lower than last week', 'rechat-plugin') : __('unchanged from last week', 'rechat-plugin'))); ?></span>
                            </span>
                        </div>
                        <p class="rch-mt-rate-card__rate"><?php echo esc_html(number_format((float) $p['rate'], 2)); ?><span>%</span></p>
                        <div class="rch-mt-range52">
                            <div class="rch-mt-range52__track" aria-hidden="true"><span class="rch-mt-range52__mark" style="left: <?php echo esc_attr((string) round($pos, 1)); ?>%"></span></div>
                            <div class="rch-mt-range52__labels">
                                <span><?php echo esc_html(number_format($lo, 2)); ?>%</span>
                                <span><?php esc_html_e('52-week range', 'rechat-plugin'); ?></span>
                                <span><?php echo esc_html(number_format($hi, 2)); ?>%</span>
                            </div>
                        </div>
                        <div class="rch-mt-rate-card__pay">
                            <span><?php esc_html_e('Monthly principal & interest', 'rechat-plugin'); ?></span>
                            <strong data-rate-pay="<?php echo esc_attr((string) $p['rate']); ?>" data-term="<?php echo esc_attr((string) $key); ?>"><?php echo esc_html(rch_mortgage_money(rch_mortgage_monthly_pi($loan, $p['rate'], (int) $key))); ?></strong>
                        </div>
                        <button type="button" class="rch-mt__button rch-mt__button--ghost" data-rch-mt-use-rate="<?php echo esc_attr((string) $p['rate']); ?>" data-term="<?php echo esc_attr((string) $key); ?>" hidden>
                            <?php esc_html_e('Use this rate', 'rechat-plugin'); ?>
                            <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3 8h9M8.5 4.5 12 8l-3.5 3.5" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($a['showChart']) : ?>
                <?php echo rch_mortgage_rates_chart_html($data); // phpcs:ignore WordPress.Security.EscapeOutput ?>
            <?php endif; ?>

            <p class="rch-mt__disclaimer">
                <?php
                printf(
                    /* translators: 1: source name with link */
                    esc_html__('Source: %1$s. Averages for conventional, conforming loans with 20%% down and excellent credit; your rate depends on your credit, down payment, loan and lender.', 'rechat-plugin'),
                    '<a href="' . esc_url($data['source_url']) . '" target="_blank" rel="noopener">' . esc_html($data['source']) . '</a>'
                );
                ?>
            </p>
        <?php endif; ?>
        <div class="rch-mt__rates-cta"><?php echo rch_mortgage_lead_cta_html($uid, $a, 'rates'); // phpcs:ignore WordPress.Security.EscapeOutput ?></div>
    </section>
    <?php
    return (string) ob_get_clean();
}

/**
 * Tab icons (inline SVG, stroke = currentColor).
 *
 * @param string $tool
 * @return string
 */
function rch_mortgage_tab_icon($tool)
{
    $paths = array(
        'calculator'    => '<rect x="5" y="3" width="14" height="18" rx="2"/><path d="M8 7h8M8 11h2M12 11h0M16 11h0M8 15h2M12 15h0M16 15v3M8 18h2M12 18h0"/>',
        'affordability' => '<path d="M3 11.5 12 4l9 7.5"/><path d="M5.5 10v10h13V10"/><path d="M10 20v-5h4v5"/>',
        'rates'         => '<path d="M3 17l5-5 4 3 8-8"/><path d="M15 7h5v5"/>',
    );
    return '<svg class="rch-mt-tab__icon" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$tool] ?? '') . '</svg>';
}

/**
 * Tabbed container: one tab per tool, one panel visible at a time.
 *
 * @param array<int,array{tool:string,html:string}> $panels Rendered tool sections.
 * @param array<string,mixed> $opts class, default (tool key)
 * @return string
 */
function rch_mortgage_tabs_html(array $panels, array $opts = array())
{
    if (! $panels) {
        return '';
    }
    $uid     = wp_unique_id('rch-mt-tabs-');
    $default = (string) ($opts['default'] ?? '');
    $active  = 0;
    foreach ($panels as $i => $panel) {
        if ($panel['tool'] === $default) {
            $active = $i;
        }
    }

    $tabs = '';
    $body = '';
    foreach ($panels as $i => $panel) {
        $label = __('Tool', 'rechat-plugin');
        $value = '';
        if (preg_match('/data-tab-label="([^"]*)"/', $panel['html'], $m)) {
            $label = html_entity_decode($m[1], ENT_QUOTES);
        }
        if (preg_match('/data-tab-value="([^"]*)"/', $panel['html'], $m)) {
            $value = html_entity_decode($m[1], ENT_QUOTES);
        }
        $slug   = $panel['tool'] === 'calculator' ? 'calculator' : ($panel['tool'] === 'affordability' ? 'affordability' : 'rates');
        $tab_id = $uid . '-tab-' . $i;
        $pan_id = $uid . '-panel-' . $i;
        $on     = $i === $active;

        $tabs .= '<button type="button" role="tab" class="rch-mt-tab" id="' . esc_attr($tab_id) . '" aria-controls="' . esc_attr($pan_id) . '" aria-selected="' . ($on ? 'true' : 'false') . '" tabindex="' . ($on ? '0' : '-1') . '" data-tab="' . esc_attr($slug) . '">'
            . rch_mortgage_tab_icon($panel['tool'])
            . '<span class="rch-mt-tab__text"><span class="rch-mt-tab__label">' . esc_html($label) . '</span>'
            . '<span class="rch-mt-tab__value" data-tab-live>' . esc_html($value) . '</span></span>'
            . '</button>';

        $body .= '<div class="rch-mt-tabs__panel" role="tabpanel" id="' . esc_attr($pan_id) . '" aria-labelledby="' . esc_attr($tab_id) . '" data-panel="' . esc_attr($slug) . '" tabindex="-1"' . ($on ? '' : ' hidden') . '>' . $panel['html'] . '</div>';
    }

    $class = 'rch-mt-tabs';
    if (! empty($opts['class'])) {
        $class .= ' ' . $opts['class'];
    }

    return '<div class="' . esc_attr($class) . '" data-rch-mt-tabs>'
        . '<div class="rch-mt-tabs__list" role="tablist" aria-label="' . esc_attr__('Mortgage tools', 'rechat-plugin') . '">' . $tabs . '</div>'
        . '<div class="rch-mt-tabs__panels">' . $body . '</div>'
        . '</div>';
}
