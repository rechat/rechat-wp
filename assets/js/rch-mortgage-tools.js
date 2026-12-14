/**
 * Rechat mortgage tools (front end): tabs, Mortgage Calculator, Affordability Calculator,
 * Mortgage Rates, and the lead popup.
 *
 * Formulas mirror includes/mortgage-tools/mortgage-math.php — keep both in sync.
 */
(function () {
    'use strict';

    var cfg = window.rchMortgageTools || {};
    var i18n = cfg.i18n || {};
    var RATES = (cfg.rates && cfg.rates.rates) || {};
    var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    /* ---------- helpers ---------- */

    var moneyFmt = new Intl.NumberFormat('en-US', { style: 'currency', currency: 'USD', maximumFractionDigits: 0 });
    var numFmt = new Intl.NumberFormat('en-US', { maximumFractionDigits: 0 });
    var monthFmt = new Intl.DateTimeFormat('en-US', { month: 'short', year: 'numeric' });

    function money(v) { return moneyFmt.format(Math.round(v || 0)); }
    function moneyShort(v) {
        v = v || 0;
        if (v >= 1e6) { return '$' + (Math.round(v / 1e4) / 100).toString() + 'M'; }
        if (v >= 1e3) { return '$' + numFmt.format(Math.round(v / 1e3)) + 'K'; }
        return money(v);
    }
    function num(v) {
        var n = parseFloat(String(v == null ? '' : v).replace(/[^0-9.\-]/g, ''));
        return isFinite(n) ? n : 0;
    }
    function fmtInput(v) { return numFmt.format(Math.round(v || 0)); }
    function fmtPct(v) { return String(Math.round(v * 1000) / 1000); }
    function sprintf(str, val) { return String(str || '%s').replace('%s', val); }
    function monthsFromNow(n) {
        var d = new Date();
        d.setDate(1);
        d.setMonth(d.getMonth() + n);
        return monthFmt.format(d);
    }
    function defaultRate(term) {
        var key = Number(term) <= 15 ? '15' : '30';
        return RATES[key] || RATES['30'] || null;
    }
    function readConfig(root) {
        try { return JSON.parse(root.getAttribute('data-config') || '{}'); } catch (e) { return {}; }
    }

    /* ---------- formulas ---------- */

    function monthlyPI(loan, ratePct, years) {
        var n = Math.max(1, Math.round(years) * 12);
        var r = ratePct / 1200;
        if (loan <= 0) { return 0; }
        if (r <= 0) { return loan / n; }
        return loan * r / (1 - Math.pow(1 + r, -n));
    }

    function breakdown(i) {
        var price = Math.max(0, i.price);
        var down = Math.min(price, Math.max(0, i.down));
        var loan = price - down;
        var hasPmi = loan > 0 && price > 0 && down / price < 0.2;
        var b = {
            price: price, down: down, loan: loan,
            pi: monthlyPI(loan, i.rate, i.term),
            tax: price * i.taxRate / 1200,
            ins: price * i.insRate / 1200,
            pmi: hasPmi ? loan * i.pmiRate / 1200 : 0,
            hoa: Math.max(0, i.hoa),
            hasPmi: hasPmi
        };
        b.total = b.pi + b.tax + b.ins + b.pmi + b.hoa;
        return b;
    }

    function amortization(i) {
        var b = breakdown(i);
        var n = Math.max(1, Math.round(i.term) * 12);
        var r = i.rate / 1200;
        var balance = b.loan;
        var pmiCap = b.price * 0.78;
        var years = [];
        var totalInterest = 0;
        var pmiMonths = 0;
        var yp = 0;
        var yi = 0;
        for (var m = 1; m <= n && balance > 0.005; m++) {
            if (b.hasPmi && balance > pmiCap) { pmiMonths++; }
            var interest = balance * r;
            var principal = Math.min(balance, b.pi - interest);
            balance -= principal;
            totalInterest += interest;
            yp += principal;
            yi += interest;
            if (m % 12 === 0 || balance <= 0.005 || m === n) {
                years.push({ year: Math.ceil(m / 12), principal: yp, interest: yi, balance: Math.max(0, balance) });
                yp = 0;
                yi = 0;
            }
        }
        return { breakdown: b, years: years, months: n, totalInterest: totalInterest, pmiMonths: pmiMonths };
    }

    function maxPrice(budget, i) {
        var down = Math.max(0, i.down);
        var avail = budget - Math.max(0, i.hoa);
        if (avail <= 0) { return 0; }
        var k = monthlyPI(1, i.rate, i.term);
        var c = (i.taxRate + i.insRate) / 1200;
        var m = i.pmiRate / 1200;
        if (c > 0 && avail / c <= down) { return avail / c; }
        var noPmi = (avail + down * k) / (k + c);
        if (down >= 0.2 * noPmi) { return noPmi; }
        var withPmi = (avail + down * (k + m)) / (k + m + c);
        if (down < 0.2 * withPmi) { return withPmi; }
        return down * 5;
    }

    /* ---------- shared UI ---------- */

    function field(root, name) { return root.querySelector('[data-field="' + name + '"]'); }
    function setOut(root, name, text) {
        root.querySelectorAll('[data-out="' + name + '"]').forEach(function (el) { el.textContent = text; });
    }
    function setHint(root, name, text) {
        root.querySelectorAll('[data-hint="' + name + '"]').forEach(function (el) {
            el.textContent = text || '';
            if (el.tagName === 'P') { el.hidden = !text; }
        });
    }
    function term(root) {
        var checked = root.querySelector('[data-field="term"]:checked');
        return checked ? num(checked.value) : 30;
    }

    /** Fill the slider track up to the thumb (CSS reads --fill). */
    function paintRange(range) {
        var min = num(range.min);
        var max = num(range.max);
        var pct = max > min ? (num(range.value) - min) / (max - min) * 100 : 0;
        range.style.setProperty('--fill', Math.max(0, Math.min(100, pct)) + '%');
    }

    /** Keep each slider in step with its value input. */
    function syncRanges(root) {
        root.querySelectorAll('[data-range-for]').forEach(function (range) {
            var target = field(root, range.getAttribute('data-range-for'));
            if (target && document.activeElement !== range) {
                range.value = String(Math.min(num(range.max), Math.max(num(range.min), num(target.value))));
            }
            paintRange(range);
        });
    }

    function bindRanges(root, onChange) {
        root.querySelectorAll('[data-range-for]').forEach(function (range) {
            var name = range.getAttribute('data-range-for');
            range.addEventListener('input', function () {
                var target = field(root, name);
                if (!target) { return; }
                var isMoney = target.closest('.rch-mt-value') && target.closest('.rch-mt-value').querySelector('.rch-mt-value__affix') &&
                    target.closest('.rch-mt-value').querySelector('.rch-mt-value__affix').textContent.trim() === '$';
                target.value = isMoney ? fmtInput(num(range.value)) : fmtPct(num(range.value));
                paintRange(range);
                onChange(name);
            });
        });
    }

    function bindMoneyFormat(root, names) {
        names.forEach(function (name) {
            var el = field(root, name);
            if (!el) { return; }
            el.addEventListener('blur', function () { el.value = fmtInput(num(el.value)); });
        });
    }

    function readLoanInputs(root) {
        return {
            term: term(root),
            rate: num(field(root, 'rate').value),
            taxRate: num(field(root, 'taxRate').value),
            insRate: num(field(root, 'insRate').value),
            pmiRate: num(field(root, 'pmiRate').value),
            hoa: num(field(root, 'hoa').value)
        };
    }

    /** Interest rate follows the Freddie Mac average until the visitor picks their own. */
    function bindRate(root, state, recalc) {
        var rateEl = field(root, 'rate');
        var chip = root.querySelector('[data-rch-mt-avg-rate]');
        var hintEl = root.querySelector('p[data-hint="rate"]');
        var autoHint = hintEl ? hintEl.textContent : '';

        function setAuto(on) {
            state.rateAuto = on;
            if (chip) { chip.hidden = on || !defaultRate(term(root)); }
            if (hintEl) { hintEl.textContent = on ? autoHint : ''; hintEl.hidden = !on || !autoHint; }
        }

        rateEl.addEventListener('input', function () { setAuto(false); });
        root.querySelectorAll('[data-range-for="rate"]').forEach(function (r) {
            r.addEventListener('input', function () { setAuto(false); });
        });
        if (chip) {
            chip.addEventListener('click', function () {
                var r = defaultRate(term(root));
                if (r) { rateEl.value = fmtPct(r); }
                setAuto(true);
                recalc();
            });
        }
        root.querySelectorAll('[data-field="term"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                if (state.rateAuto) {
                    var r = defaultRate(term(root));
                    if (r) { rateEl.value = fmtPct(r); }
                }
                recalc();
            });
        });

        return { setAuto: setAuto };
    }

    /** Whole-dollar lines that add up to the shown total (mirrors rch_mortgage_rounded_parts). */
    function roundedParts(b) {
        var r = {};
        ['pi', 'tax', 'ins', 'pmi', 'hoa'].forEach(function (k) { r[k] = Math.round(b[k] || 0); });
        r.total = r.pi + r.tax + r.ins + r.pmi + r.hoa;
        return r;
    }

    function renderDonut(root, b) {
        var rp = roundedParts(b);
        var keys = ['pi', 'tax', 'ins', 'pmi', 'hoa'];
        var total = b.total > 0 ? b.total : 1;
        var active = keys.filter(function (k) { return b[k] > 0; }).length;
        var gap = active > 1 ? 0.8 : 0;
        var offset = 0;
        keys.forEach(function (key) {
            var share = b[key] / total * 100;
            var len = share > 0 ? Math.max(0.01, share - gap) : 0;
            var seg = root.querySelector('[data-seg="' + key + '"]');
            if (seg) {
                seg.setAttribute('stroke-dasharray', len.toFixed(3) + ' ' + (100 - len).toFixed(3));
                seg.setAttribute('stroke-dashoffset', (25 - offset).toFixed(3));
            }
            offset += share;
            setOut(root, key, money(rp[key]));
            root.querySelectorAll('[data-pct="' + key + '"]').forEach(function (el) { el.textContent = Math.round(share) + '%'; });
            var row = root.querySelector('[data-row="' + key + '"]');
            if (row && (key === 'pmi' || key === 'hoa')) { row.hidden = b[key] <= 0; }
        });
        setOut(root, 'total', money(rp.total));
    }

    function renderExtras(root, i, price, b) {
        setHint(root, 'taxRate', money(price * i.taxRate / 100) + '/yr');
        setHint(root, 'insRate', money(price * i.insRate / 100) + '/yr');
        setHint(root, 'pmiRate', b.hasPmi ? money(b.pmi) + '/mo' : '');
        setHint(root, 'hoa', '');
        setOut(root, 'extrasSummary', money(b.tax + b.ins + b.pmi + b.hoa) + '/mo');
    }

    /** Tell an enclosing tab bar the tool's headline number. */
    function headline(root, text) {
        root.setAttribute('data-tab-value', text);
        root.dispatchEvent(new CustomEvent('rch-mt:headline', { bubbles: true, detail: { text: text } }));
    }

    /* ---------- Mortgage Calculator ---------- */

    function initCalculator(root) {
        var state = readConfig(root);
        var downEdited = 'pct';
        var last = null;
        var bars = root.querySelector('[data-out="yearBars"]');
        var barIndex = 0;

        function readout(i) {
            if (!last || !last.am.years.length) { return; }
            barIndex = Math.max(0, Math.min(last.am.years.length - 1, i));
            var y = last.am.years[barIndex];
            setOut(root, 'yearReadout', 'Year ' + y.year + ' · Principal ' + money(y.principal) + ' · Interest ' + money(y.interest));
            if (bars) {
                Array.prototype.forEach.call(bars.children, function (el, idx) { el.classList.toggle('is-active', idx === barIndex); });
            }
        }

        function renderYears(am) {
            if (!bars) { return; }
            var max = 1;
            am.years.forEach(function (y) { max = Math.max(max, y.principal + y.interest); });
            var html = '';
            am.years.forEach(function (y) {
                html += '<span class="rch-mt-years__bar" style="height:' + ((y.principal + y.interest) / max * 100).toFixed(2) + '%">' +
                    '<span class="rch-mt-years__i" style="flex-grow:' + Math.round(y.interest) + '"></span>' +
                    '<span class="rch-mt-years__p" style="flex-grow:' + Math.round(y.principal) + '"></span></span>';
            });
            bars.innerHTML = html;
            setOut(root, 'lastYear', 'Year ' + am.years.length);
        }

        function recalc() {
            var priceEl = field(root, 'price');
            var downEl = field(root, 'down');
            var pctEl = field(root, 'downPct');
            var price = num(priceEl.value);
            var down;
            if (downEdited === 'pct') {
                down = price * Math.min(100, Math.max(0, num(pctEl.value))) / 100;
                if (document.activeElement !== downEl) { downEl.value = fmtInput(down); }
            } else {
                down = Math.min(price, num(downEl.value));
                if (document.activeElement !== pctEl) {
                    pctEl.value = price > 0 ? fmtPct(Math.round(down / price * 1000) / 10) : '0';
                }
            }

            var input = readLoanInputs(root);
            input.price = price;
            input.down = down;
            var am = amortization(input);
            var b = am.breakdown;
            last = { input: input, am: am };

            renderDonut(root, b);
            renderExtras(root, input, price, b);
            setOut(root, 'loan', money(b.loan));
            setOut(root, 'interest', money(am.totalInterest));
            setOut(root, 'payoff', monthsFromNow(am.months));
            var pmiRow = root.querySelector('[data-row="pmiEnds"]');
            if (pmiRow) {
                pmiRow.hidden = am.pmiMonths <= 0;
                setOut(root, 'pmiEnds', am.pmiMonths > 0 ? monthsFromNow(am.pmiMonths) : '');
            }
            renderYears(am);
            readout(Math.min(barIndex, am.years.length - 1));

            var tbody = root.querySelector('[data-out="schedule"]');
            if (tbody) {
                tbody.innerHTML = am.years.map(function (y) {
                    return '<tr><th scope="row">' + y.year + '</th><td>' + money(y.principal) + '</td><td>' +
                        money(y.interest) + '</td><td>' + money(y.balance) + '</td></tr>';
                }).join('');
            }
            syncRanges(root);
            headline(root, sprintf(state.tabValue || '%s/mo', money(roundedParts(b).total)));
        }

        field(root, 'downPct').addEventListener('input', function () { downEdited = 'pct'; });
        field(root, 'down').addEventListener('input', function () { downEdited = 'amount'; });
        bindMoneyFormat(root, ['price', 'down', 'hoa']);
        bindRanges(root, function (name) {
            if (name === 'downPct') { downEdited = 'pct'; }
            recalc();
        });
        var rateCtl = bindRate(root, state, recalc);
        var form = root.querySelector('.rch-mt__inputs');
        form.addEventListener('input', function (e) { if (!e.target.matches('[data-range-for]')) { recalc(); } });

        if (bars) {
            bars.addEventListener('pointermove', function (e) {
                var rect = bars.getBoundingClientRect();
                readout(Math.floor((e.clientX - rect.left) / rect.width * last.am.years.length));
            });
            bars.addEventListener('keydown', function (e) {
                if (e.key === 'ArrowLeft') { readout(barIndex - 1); e.preventDefault(); }
                if (e.key === 'ArrowRight') { readout(barIndex + 1); e.preventDefault(); }
            });
        }
        recalc();

        root.rchMt = {
            type: 'calculator',
            inputs: function () {
                if (!last) { return {}; }
                var i = last.input;
                return { price: i.price, down: i.down, rate: i.rate, term: i.term, taxRate: i.taxRate, insRate: i.insRate, pmiRate: i.pmiRate, hoa: i.hoa };
            },
            setRate: function (rate, years) {
                var radio = root.querySelector('[data-field="term"][value="' + years + '"]');
                if (radio) { radio.checked = true; }
                field(root, 'rate').value = fmtPct(rate);
                rateCtl.setAuto(false);
                recalc();
            },
            summary: function () {
                if (!last) { return ''; }
                var b = last.am.breakdown;
                return (i18n.calculator || 'Mortgage calculator estimate') + ': home price ' + money(b.price) +
                    ', down payment ' + money(b.down) + ' (' + (b.price > 0 ? Math.round(b.down / b.price * 1000) / 10 : 0) + '%)' +
                    ', ' + last.input.term + '-year at ' + fmtPct(last.input.rate) + '%' +
                    ', est. monthly payment ' + money(b.total) +
                    ' (P&I ' + money(b.pi) + ', tax ' + money(b.tax) + ', insurance ' + money(b.ins) +
                    (b.pmi > 0 ? ', PMI ' + money(b.pmi) : '') + (b.hoa > 0 ? ', HOA ' + money(b.hoa) : '') + ').';
            }
        };
    }

    /* ---------- Affordability Calculator ---------- */

    function initAffordability(root) {
        var state = readConfig(root);
        var okLimit = Number(state.affordable) || 36;
        var stretchLimit = Number(state.stretch) || 43;
        var slider = field(root, 'tryPrice');
        var needle = root.querySelector('[data-out="gaugeNeedle"]');
        var last = null;

        function inputs() {
            var i = readLoanInputs(root);
            i.income = num(field(root, 'income').value);
            i.debts = num(field(root, 'debts').value);
            i.down = num(field(root, 'down').value);
            return i;
        }

        function showPrice(i, price) {
            i.price = price;
            var b = breakdown(i);
            var monthly = i.income / 12;
            var dti = monthly > 0 ? (b.total + i.debts) / monthly * 100 : 0;
            // Tolerance: the max price sits exactly on the limit; float noise must not flip the tier.
            var tier = dti <= okLimit + 0.05 ? 'affordable' : (dti <= stretchLimit + 0.05 ? 'stretch' : 'difficult');

            var rp = roundedParts(b);
            setOut(root, 'tryPrice', money(price));
            ['pi', 'tax', 'ins', 'pmi', 'hoa'].forEach(function (k) {
                setOut(root, k, money(rp[k]));
                var row = root.querySelector('.rch-mt-lines [data-row="' + k + '"]');
                if (row && (k === 'pmi' || k === 'hoa')) { row.hidden = rp[k] <= 0; }
            });
            setOut(root, 'total', money(rp.total));
            setOut(root, 'loan', money(b.loan));
            updateFindLink(price);
            setOut(root, 'downPct', b.price > 0 ? (Math.round(b.down / b.price * 1000) / 10) + '%' : '—');
            setOut(root, 'dti', String(Math.round(dti)));
            setOut(root, 'tier', i18n[tier] || tier);
            root.setAttribute('data-tier', tier);
            if (needle) { needle.style.transform = 'rotate(' + (Math.min(180, Math.max(0, dti / 60 * 180)) - 90).toFixed(2) + 'deg)'; }
            renderExtras(root, i, price, b);
            if (slider) { paintRange(slider); }
            last = { input: i, breakdown: b, dti: dti, tier: tier };
        }

        // "Find homes in my budget": Active Listings with the selected price as the max-price filter.
        var findLinks = root.querySelectorAll('[data-rch-mt-find]');
        function updateFindLink(price) {
            findLinks.forEach(function (a) {
                try {
                    var url = new URL(a.getAttribute('data-rch-mt-find'), window.location.href);
                    url.searchParams.set('maximum_price', String(Math.round(price / 1000) * 1000));
                    url.searchParams.set('rch_budget', '1');
                    a.href = url.toString();
                } catch (e) {}
            });
        }

        function recalc() {
            var i = inputs();
            var monthly = i.income / 12;
            var price = maxPrice(monthly * okLimit / 100 - i.debts, i);
            var stretch = maxPrice(monthly * stretchLimit / 100 - i.debts, i);
            setOut(root, 'price', money(price));
            setOut(root, 'stretch', money(stretch));
            if (slider) {
                slider.max = String(Math.max(100000, Math.ceil(stretch * 1.35 / 10000) * 10000));
                slider.value = String(Math.round(price / 5000) * 5000);
            }
            state.maxPrice = price;
            // No room for a housing payment under the DTI limit: explain instead of showing $0.
            var zero = price < 1000;
            root.setAttribute('data-zero', zero ? '1' : '0');
            var zeroNote = root.querySelector('[data-rch-mt-zero]');
            if (zeroNote) { zeroNote.hidden = !zero; }
            showPrice(i, price);
            syncRanges(root);
            headline(root, zero ? '—' : 'Up to ' + moneyShort(price));
        }

        bindMoneyFormat(root, ['income', 'debts', 'down', 'hoa']);
        bindRanges(root, recalc);
        bindRate(root, state, recalc);
        var form = root.querySelector('.rch-mt__inputs');
        form.addEventListener('input', function (e) { if (!e.target.matches('[data-range-for]')) { recalc(); } });
        if (slider) {
            slider.addEventListener('input', function () { showPrice(inputs(), num(slider.value)); });
        }
        recalc();

        root.rchMt = {
            type: 'affordability',
            inputs: function () {
                if (!last) { return {}; }
                var i = last.input;
                return { income: i.income, debts: i.debts, down: i.down, rate: i.rate, term: i.term, taxRate: i.taxRate, insRate: i.insRate, pmiRate: i.pmiRate, hoa: i.hoa, tryPrice: last.breakdown.price };
            },
            summary: function () {
                if (!last) { return ''; }
                var i = last.input;
                return (i18n.affordability || 'Affordability estimate') + ': annual income ' + money(i.income) +
                    ', monthly debts ' + money(i.debts) + ', down payment ' + money(i.down) +
                    ', ' + i.term + '-year at ' + fmtPct(i.rate) + '%' +
                    '. Comfortable up to ' + money(state.maxPrice) +
                    '; looked at ' + money(last.breakdown.price) + ' = ' + money(last.breakdown.total) + '/mo, ' +
                    Math.round(last.dti) + '% DTI (' + (i18n[last.tier] || last.tier) + ').';
            }
        };
    }

    /* ---------- Mortgage Rates ---------- */

    function initRates(root) {
        var loanEl = field(root, 'loan');

        function recalc() {
            var loan = loanEl ? num(loanEl.value) : 0;
            root.querySelectorAll('[data-rate-pay]').forEach(function (el) {
                el.textContent = money(monthlyPI(loan, num(el.getAttribute('data-rate-pay')), num(el.getAttribute('data-term'))));
            });
            syncRanges(root);
        }

        if (loanEl) {
            bindMoneyFormat(root, ['loan']);
            bindRanges(root, recalc);
            loanEl.addEventListener('input', recalc);
            recalc();
        }

        // "Use this rate": the calculator in the same tab set, else the first one on the page.
        var tabs = root.closest('[data-rch-mt-tabs]');
        var calc = (tabs && tabs.querySelector('[data-rch-mt="calculator"]')) || document.querySelector('[data-rch-mt="calculator"]');
        if (calc && calc.rchMt) {
            root.querySelectorAll('[data-rch-mt-use-rate]').forEach(function (btn) {
                btn.hidden = false;
                btn.addEventListener('click', function () {
                    calc.rchMt.setRate(num(btn.getAttribute('data-rch-mt-use-rate')), btn.getAttribute('data-term'));
                    var panel = calc.closest('[role="tabpanel"]');
                    if (tabs && panel && tabs.rchMtSelect) {
                        tabs.rchMtSelect(panel.getAttribute('data-panel'), true);
                    } else {
                        calc.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                    }
                    var rateEl = calc.querySelector('[data-field="rate"]');
                    if (rateEl) { setTimeout(function () { rateEl.focus({ preventScroll: true }); }, 250); }
                });
            });
        }

        var chart = root.querySelector('[data-rch-mt-chart]');
        if (chart) { initChart(chart); }

        root.rchMt = {
            type: 'rates',
            inputs: function () { return loanEl ? { loan: num(loanEl.value) } : {}; },
            summary: function () {
                var parts = [];
                if (RATES['30']) { parts.push('30-year fixed ' + RATES['30'] + '%'); }
                if (RATES['15']) { parts.push('15-year fixed ' + RATES['15'] + '%'); }
                return (i18n.rates || 'Mortgage rates inquiry') + (parts.length ? ' (viewed ' + parts.join(', ') +
                    (cfg.rates.asOf ? ', week of ' + cfg.rates.asOf : '') + (loanEl ? ', loan amount ' + money(num(loanEl.value)) : '') + ').' : '.');
            }
        };
    }

    function initChart(chart) {
        var data;
        try { data = JSON.parse(chart.getAttribute('data-rch-mt-chart')); } catch (e) { return; }
        var plot = chart.querySelector('.rch-mt-chart__plot');
        var cross = chart.querySelector('.rch-mt-chart__cross');
        var tip = chart.querySelector('.rch-mt-chart__tip');
        var dots = { '30': chart.querySelector('.rch-mt-chart__dot--30'), '15': chart.querySelector('.rch-mt-chart__dot--15') };
        var n = data.dates.length;
        var index = n - 1;
        if (!plot || n < 2) { return; }

        function y(v) { return (1 - (v - data.lo) / (data.hi - data.lo)) * 100; }

        function show(i) {
            index = Math.max(0, Math.min(n - 1, i));
            var x = index / (n - 1) * 100;
            cross.setAttribute('x1', x);
            cross.setAttribute('x2', x);
            cross.hidden = false;
            var html = '<strong>' + data.dates[index] + '</strong>';
            ['30', '15'].forEach(function (key) {
                var v = data[key] && data[key][index];
                if (v == null || !dots[key]) { return; }
                dots[key].style.left = x + '%';
                dots[key].style.top = y(v) + '%';
                dots[key].hidden = false;
                html += '<span class="rch-mt-chart__tip-row rch-mt-chart__tip-row--' + key + '"><i aria-hidden="true"></i>' +
                    key + '-yr fixed <b>' + Number(v).toFixed(2) + '%</b></span>';
            });
            tip.innerHTML = html;
            tip.hidden = false;
            tip.style.left = Math.min(Math.max(x, 18), 82) + '%';
        }

        function hide() {
            cross.hidden = true;
            tip.hidden = true;
            Object.keys(dots).forEach(function (k) { if (dots[k]) { dots[k].hidden = true; } });
        }

        plot.addEventListener('pointermove', function (e) {
            var rect = plot.getBoundingClientRect();
            show(Math.round((e.clientX - rect.left) / rect.width * (n - 1)));
        });
        plot.addEventListener('pointerleave', hide);
        plot.setAttribute('tabindex', '0');
        plot.addEventListener('focus', function () { show(index); });
        plot.addEventListener('blur', hide);
        plot.addEventListener('keydown', function (e) {
            if (e.key === 'ArrowLeft') { show(index - 1); e.preventDefault(); }
            if (e.key === 'ArrowRight') { show(index + 1); e.preventDefault(); }
            if (e.key === 'Home') { show(0); e.preventDefault(); }
            if (e.key === 'End') { show(n - 1); e.preventDefault(); }
        });
    }

    /* ---------- Tabs ---------- */

    function initTabs(wrap) {
        var tabs = Array.prototype.slice.call(wrap.querySelectorAll('.rch-mt-tabs__list > [role="tab"]'));
        var panels = tabs.map(function (t) { return document.getElementById(t.getAttribute('aria-controls')); });
        if (!tabs.length) { return; }

        function select(slugOrIndex, focusPanel) {
            var idx = typeof slugOrIndex === 'number' ? slugOrIndex : tabs.findIndex(function (t) { return t.getAttribute('data-tab') === slugOrIndex; });
            if (idx < 0) { return; }
            tabs.forEach(function (t, i) {
                var on = i === idx;
                t.setAttribute('aria-selected', on ? 'true' : 'false');
                t.tabIndex = on ? 0 : -1;
                if (panels[i]) { panels[i].hidden = !on; }
            });
            wrap.setAttribute('data-active', tabs[idx].getAttribute('data-tab'));
            if (focusPanel && panels[idx]) {
                var top = wrap.getBoundingClientRect().top;
                if (top < 0 || top > window.innerHeight * 0.6) {
                    wrap.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                }
            }
        }
        wrap.rchMtSelect = select;

        tabs.forEach(function (tab, i) {
            tab.addEventListener('click', function () {
                select(i);
                if (window.history && history.replaceState) {
                    history.replaceState(null, '', '#' + tab.getAttribute('data-tab'));
                }
            });
            tab.addEventListener('keydown', function (e) {
                var next = null;
                if (e.key === 'ArrowRight' || e.key === 'ArrowDown') { next = (i + 1) % tabs.length; }
                if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') { next = (i - 1 + tabs.length) % tabs.length; }
                if (e.key === 'Home') { next = 0; }
                if (e.key === 'End') { next = tabs.length - 1; }
                if (next !== null) {
                    e.preventDefault();
                    select(next);
                    tabs[next].focus();
                }
            });
        });

        // Live headline numbers under each tab label.
        wrap.addEventListener('rch-mt:headline', function (e) {
            var panel = e.target.closest('[role="tabpanel"]');
            if (!panel) { return; }
            var tab = document.getElementById(panel.getAttribute('aria-labelledby'));
            var live = tab && tab.querySelector('[data-tab-live]');
            if (live) { live.textContent = e.detail.text; }
        });

        // Deep link: #calculator / #affordability / #rates.
        var hash = (window.location.hash || '').replace('#', '');
        if (hash && tabs.some(function (t) { return t.getAttribute('data-tab') === hash; })) {
            select(hash);
        } else {
            var current = tabs.findIndex(function (t) { return t.getAttribute('aria-selected') === 'true'; });
            select(current < 0 ? 0 : current);
        }
        window.addEventListener('hashchange', function () {
            var h = (window.location.hash || '').replace('#', '');
            if (tabs.some(function (t) { return t.getAttribute('data-tab') === h; })) { select(h, true); }
        });
    }

    /* ---------- Lead popup ---------- */

    var TOKENS = ['--rch-mt-primary', '--rch-mt-on-primary', '--rch-mt-ink', '--rch-mt-muted', '--rch-mt-surface',
        '--rch-mt-panel', '--rch-mt-line', '--rch-mt-field', '--rch-mt-radius', '--rch-mt-font-display'];

    function initLead(root) {
        root.querySelectorAll('[data-rch-mt-open]').forEach(function (btn) {
            var formId = btn.getAttribute('data-rch-mt-open');
            var dialog = document.getElementById(formId + '-dialog');
            var form = document.getElementById(formId);
            if (!dialog || !form || typeof dialog.showModal !== 'function') { return; }
            var done = dialog.querySelector('[data-rch-mt-done]');
            var status = form.querySelector('[data-rch-mt-status]');
            var submit = form.querySelector('[type="submit"]');
            var summaryEl = form.querySelector('[data-rch-mt-summary]');

            // Move the dialog to <body> so theme stacking contexts/transforms cannot trap it.
            document.body.appendChild(dialog);

            btn.addEventListener('click', function () {
                var cs = window.getComputedStyle(root);
                TOKENS.forEach(function (t) {
                    var v = cs.getPropertyValue(t);
                    if (v) { dialog.style.setProperty(t, v.trim()); }
                });
                dialog.style.fontFamily = cs.fontFamily;

                var summary = root.rchMt && root.rchMt.summary ? root.rchMt.summary() : '';
                if (summaryEl) { summaryEl.textContent = summary; summaryEl.hidden = !summary; }
                form.hidden = false;
                if (done) { done.hidden = true; }
                if (status) { status.textContent = ''; }
                dialog.showModal();
                document.documentElement.classList.add('rch-mt-modal-open');
            });

            dialog.addEventListener('close', function () {
                document.documentElement.classList.remove('rch-mt-modal-open');
                btn.focus();
            });
            dialog.addEventListener('click', function (e) {
                if (e.target === dialog || e.target.closest('[data-rch-mt-close]')) { dialog.close(); }
            });

            form.addEventListener('submit', function (e) {
                e.preventDefault();
                if (!form.reportValidity()) { return; }

                // Raw numbers only; the server rebuilds the lead note and the estimate from them.
                var inputsEl = form.querySelector('[data-rch-mt-inputs]');
                if (inputsEl) { inputsEl.value = JSON.stringify(root.rchMt && root.rchMt.inputs ? root.rchMt.inputs() : {}); }
                form.querySelector('[data-rch-mt-referer]').value = window.location.href;

                if (status) { status.textContent = i18n.sending || 'Sending…'; }
                if (submit) { submit.disabled = true; }

                var tokenPromise = window.rchLeadToken ? window.rchLeadToken(form) : Promise.resolve('');
                tokenPromise.then(function (token) {
                    var fd = new FormData(form);
                    if (token) { fd.append('rch_captcha_token', token); }
                    return fetch(cfg.ajaxUrl || form.action, { method: 'POST', body: fd, credentials: 'same-origin' });
                }).then(function (res) {
                    return res.json();
                }).then(function (json) {
                    if (submit) { submit.disabled = false; }
                    if (json && json.success) {
                        form.reset();
                        form.hidden = true;
                        if (status) { status.textContent = ''; }
                        if (done) {
                            var doneText = done.querySelector('[data-rch-mt-done-text]');
                            if (doneText && form.querySelector('[name="email_estimate"]') && form.querySelector('[name="email_estimate"]').value === '1' && json.data && json.data.emailed === false) {
                                doneText.textContent = i18n.emailFailed || 'We saved your request, but we couldn’t email the estimate right now. One of our agents will follow up with it.';
                            }
                            done.hidden = false;
                            var closeBtn = done.querySelector('button');
                            if (closeBtn) { closeBtn.focus(); }
                        }
                    } else if (status) {
                        status.textContent = (json && json.data && json.data.message) || i18n.error;
                    }
                }).catch(function () {
                    if (submit) { submit.disabled = false; }
                    if (status) { status.textContent = i18n.error || 'Something went wrong. Please try again.'; }
                });
            });
        });
    }

    /* ---------- Single listing page ---------- */

    /** "Est. payment" under the price follows the listing calculator; its link scrolls there. */
    function initListingEstimate() {
        var section = document.querySelector('[data-rch-listing-mortgage]');
        var links = document.querySelectorAll('[data-rch-est-payment]');
        if (!section || !links.length) { return; }

        section.addEventListener('rch-mt:headline', function (e) {
            var text = e.detail && e.detail.text;
            if (!text) { return; }
            document.querySelectorAll('[data-rch-est-payment-value]').forEach(function (el) { el.textContent = text; });
        });

        links.forEach(function (link) {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                section.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' });
                section.focus({ preventScroll: true }); // keyboard / screen reader users land on it
                if (window.history && window.history.replaceState) { window.history.replaceState(null, '', '#rch-listing-mortgage'); }
            });
        });
    }

    /* ---------- boot ---------- */

    function boot() {
        initListingEstimate(); // before the tools: their first recalc fires rch-mt:headline
        document.querySelectorAll('[data-rch-mt-tabs]').forEach(initTabs);
        var tools = document.querySelectorAll('[data-rch-mt]');
        tools.forEach(function (el) {
            var type = el.getAttribute('data-rch-mt');
            if (type === 'calculator') { initCalculator(el); }
            if (type === 'affordability') { initAffordability(el); }
        });
        tools.forEach(function (el) {
            if (el.getAttribute('data-rch-mt') === 'rates') { initRates(el); }
        });
        tools.forEach(initLead);
        document.documentElement.classList.add('rch-mt-ready');
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})();
