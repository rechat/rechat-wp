<?php

/**
 * Mortgage formulas (server side). The same math lives in
 * assets/js/rch-mortgage-tools.js — keep both in sync.
 *
 * Monthly principal & interest: M = P·r / (1 − (1 + r)^−n), r = APR / 12, n = years × 12.
 * PMI applies while the down payment is under 20% and ends once the balance reaches
 * 78% of the original home price (Homeowners Protection Act automatic termination).
 *
 * @package Rechat
 */

if (! defined('ABSPATH')) {
    exit;
}

/** Debt-to-income tiers used by the affordability calculator (percent). */
define('RCH_MORTGAGE_DTI_AFFORDABLE', 36);
define('RCH_MORTGAGE_DTI_STRETCH', 43);

/**
 * Monthly principal + interest.
 *
 * @param float $loan       Loan amount.
 * @param float $rate_pct   Annual rate in percent.
 * @param int   $term_years Term in years.
 * @return float
 */
function rch_mortgage_monthly_pi($loan, $rate_pct, $term_years)
{
    $loan = max(0.0, (float) $loan);
    $n    = max(1, (int) $term_years * 12);
    $r    = (float) $rate_pct / 1200;

    if ($loan <= 0) {
        return 0.0;
    }
    if ($r <= 0) {
        return $loan / $n;
    }

    return $loan * $r / (1 - pow(1 + $r, -$n));
}

/**
 * Full monthly payment breakdown for a purchase.
 *
 * @param array<string,float|int> $in price, down, rate, term, tax_rate, ins_rate, pmi_rate, hoa
 * @return array<string,float|bool>
 */
function rch_mortgage_payment_breakdown(array $in)
{
    $price = max(0.0, (float) ($in['price'] ?? 0));
    $down  = min($price, max(0.0, (float) ($in['down'] ?? 0)));
    $loan  = $price - $down;
    $pi    = rch_mortgage_monthly_pi($loan, $in['rate'] ?? 0, $in['term'] ?? 30);
    $tax   = $price * (float) ($in['tax_rate'] ?? 0) / 1200;
    $ins   = $price * (float) ($in['ins_rate'] ?? 0) / 1200;
    $has_pmi = $loan > 0 && $price > 0 && ($down / $price) < 0.2;
    $pmi   = $has_pmi ? $loan * (float) ($in['pmi_rate'] ?? 0) / 1200 : 0.0;
    $hoa   = max(0.0, (float) ($in['hoa'] ?? 0));

    return array(
        'price'   => $price,
        'down'    => $down,
        'loan'    => $loan,
        'pi'      => $pi,
        'tax'     => $tax,
        'ins'     => $ins,
        'pmi'     => $pmi,
        'hoa'     => $hoa,
        'has_pmi' => $has_pmi,
        'total'   => $pi + $tax + $ins + $pmi + $hoa,
    );
}

/**
 * Amortization summary: yearly rows, total interest, payoff month, PMI end month.
 *
 * @param array<string,float|int> $in Same input as rch_mortgage_payment_breakdown().
 * @return array<string,mixed>
 */
function rch_mortgage_amortization(array $in)
{
    $b       = rch_mortgage_payment_breakdown($in);
    $n       = max(1, (int) ($in['term'] ?? 30) * 12);
    $r       = (float) ($in['rate'] ?? 0) / 1200;
    $balance = $b['loan'];
    $pmi_cap = $b['price'] * 0.78;

    $years          = array();
    $total_interest = 0.0;
    $total_pmi      = 0.0;
    $pmi_months     = 0;
    $year           = array('principal' => 0.0, 'interest' => 0.0);

    for ($m = 1; $m <= $n && $balance > 0.005; $m++) {
        if ($b['has_pmi'] && $balance > $pmi_cap) {
            $total_pmi += $b['pmi'];
            $pmi_months++;
        }
        $interest  = $balance * $r;
        $principal = min($balance, $b['pi'] - $interest);
        $balance  -= $principal;

        $total_interest     += $interest;
        $year['principal'] += $principal;
        $year['interest']  += $interest;

        if ($m % 12 === 0 || $balance <= 0.005 || $m === $n) {
            $years[] = array(
                'year'      => (int) ceil($m / 12),
                'principal' => $year['principal'],
                'interest'  => $year['interest'],
                'balance'   => max(0.0, $balance),
            );
            $year = array('principal' => 0.0, 'interest' => 0.0);
        }
    }

    return array(
        'breakdown'      => $b,
        'years'          => $years,
        'months'         => $n,
        'total_interest' => $total_interest,
        'total_pmi'      => $total_pmi,
        'pmi_months'     => $pmi_months,
    );
}

/**
 * Highest home price whose monthly housing cost fits a budget.
 *
 * Cost(p) = (p − D)·(k + m) + p·c + HOA, where k = P&I per $1 of loan, m = PMI/12 (only
 * while D < 20% of p) and c = (tax% + insurance%)/12. Solved for p in closed form, once
 * with PMI and once without, then the consistent solution is kept.
 *
 * @param float $budget Monthly housing budget.
 * @param array<string,float|int> $in down, rate, term, tax_rate, ins_rate, pmi_rate, hoa
 * @return float Price (0 when the budget does not cover HOA).
 */
function rch_mortgage_max_price($budget, array $in)
{
    $down = max(0.0, (float) ($in['down'] ?? 0));
    $hoa  = max(0.0, (float) ($in['hoa'] ?? 0));
    $avail = (float) $budget - $hoa;
    if ($avail <= 0) {
        return 0.0;
    }

    $k = rch_mortgage_monthly_pi(1, $in['rate'] ?? 0, $in['term'] ?? 30);
    $c = ((float) ($in['tax_rate'] ?? 0) + (float) ($in['ins_rate'] ?? 0)) / 1200;
    $m = (float) ($in['pmi_rate'] ?? 0) / 1200;

    // Cash purchase: the whole budget goes to tax/insurance/HOA.
    if ($c > 0 && $avail / $c <= $down) {
        return $avail / $c;
    }

    $no_pmi = ($avail + $down * $k) / ($k + $c);
    if ($down >= 0.2 * $no_pmi) {
        return $no_pmi;
    }

    $with_pmi = ($avail + $down * ($k + $m)) / ($k + $m + $c);
    if ($down < 0.2 * $with_pmi) {
        return $with_pmi;
    }

    // Between the two: exactly 20% down (no PMI) is the most the budget allows.
    return $down * 5;
}

/**
 * Affordability result for a household.
 *
 * @param array<string,float|int> $in income (annual), debts (monthly), down, rate, term, tax_rate, ins_rate, pmi_rate, hoa
 * @return array<string,mixed>
 */
function rch_mortgage_affordability(array $in)
{
    $monthly_income = max(0.0, (float) ($in['income'] ?? 0)) / 12;
    $debts          = max(0.0, (float) ($in['debts'] ?? 0));

    $budget_affordable = $monthly_income * RCH_MORTGAGE_DTI_AFFORDABLE / 100 - $debts;
    $budget_stretch    = $monthly_income * RCH_MORTGAGE_DTI_STRETCH / 100 - $debts;

    $price   = rch_mortgage_max_price($budget_affordable, $in);
    $stretch = rch_mortgage_max_price($budget_stretch, $in);

    $breakdown = rch_mortgage_payment_breakdown(array_merge($in, array('price' => $price)));
    $dti       = $monthly_income > 0 ? ($breakdown['total'] + $debts) / $monthly_income * 100 : 0.0;

    return array(
        'price'          => $price,
        'stretch_price'  => $stretch,
        'monthly_income' => $monthly_income,
        'breakdown'      => $breakdown,
        'dti'            => $dti,
    );
}

/**
 * Whole-dollar breakdown whose lines add up exactly to the shown total
 * (the total is the sum of the rounded lines). Keep in sync with roundedParts() in the JS.
 *
 * @param array<string,float|bool> $b Breakdown from rch_mortgage_payment_breakdown().
 * @return array{pi:int,tax:int,ins:int,pmi:int,hoa:int,total:int}
 */
function rch_mortgage_rounded_parts(array $b)
{
    $out = array();
    foreach (array('pi', 'tax', 'ins', 'pmi', 'hoa') as $key) {
        $out[$key] = (int) round((float) $b[$key]);
    }
    $out['total'] = array_sum($out);

    return $out;
}

/**
 * Money format for server-rendered values ($1,234). JS re-renders with Intl.
 *
 * @param float $value
 * @return string
 */
function rch_mortgage_money($value)
{
    $value = (float) $value;
    return ($value < 0 ? '-' : '') . '$' . number_format(abs(round($value)));
}
