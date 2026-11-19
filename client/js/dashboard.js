/**
 * silvershop-suite/dashboard — chart mounting.
 *
 * Each chart widget renders a <canvas> plus an inert <script type="application/json"> payload and a
 * no-JS data table. This script reads the JSON and draws the chart with Chart.js (bundled in
 * client/thirdparty). It mounts through jQuery.entwine's onmatch/onunmatch so charts (re)draw and tear
 * down cleanly across the admin's PJAX content swaps, and falls back to a plain DOMContentLoaded pass
 * where entwine is unavailable. If Chart.js is missing (e.g. the vendored file is still the placeholder
 * stub), every widget keeps its visible data table — nothing errors.
 *
 * Colours come from the shared cms-ui / admin CSS custom properties, so the charts track the admin's
 * light / dark theme automatically.
 */
(function () {
    'use strict';

    function hasChartLib() {
        return typeof window.Chart !== 'undefined';
    }

    function cssVar(name, fallback) {
        try {
            var root = document.querySelector('.ssd-dashboard') || document.documentElement;
            var value = getComputedStyle(root).getPropertyValue(name);
            return (value && value.trim()) ? value.trim() : fallback;
        } catch (e) {
            return fallback;
        }
    }

    // Soften a solid #rrggbb to a muted bar fill (~65% alpha over the panel) so the funnel's status
    // colours don't read as heavy blocks. Non-hex colours (rgb/named) are left as-is.
    function soften(color) {
        return /^#[0-9a-f]{6}$/i.test(color) ? color + 'a6' : color;
    }

    function themeColours() {
        var dark = document.documentElement.getAttribute('data-bs-theme') === 'dark';
        return {
            // All chart colours come from overridable CSS custom properties (see dashboard.css); the
            // literals here are only fallbacks. The accent is the admin LINK blue (not --bs-primary,
            // which is a green in this theme); bars/sparklines reuse the cms-ui --ss-badge-* tokens.
            accent: cssVar('--ssd-chart-accent', dark ? '#52a7e4' : '#0b6fb8'),
            accentFill: cssVar('--ssd-chart-accent-fill', 'rgba(11, 111, 184, 0.12)'),
            text: cssVar('--bs-body-color', dark ? '#c7d0dd' : '#43536d'),
            grid: cssVar('--ssd-chart-grid', dark ? 'rgba(255,255,255,0.12)' : 'rgba(0,0,0,0.08)'),
            variant: function (name) {
                return cssVar('--ss-badge-' + name, '#455b6c');
            }
        };
    }

    function readPayload(container) {
        var node = container.querySelector('.ssd-chart__data');
        if (!node) {
            return null;
        }
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (e) {
            return null;
        }
    }

    function buildConfig(payload, colours) {
        var labels = payload.labels || [];
        var values = payload.values || [];

        if (payload.type === 'sparkline') {
            // Colour hint from the field: a cms-ui badge variant (success/danger/neutral/info) or 'accent'.
            var name = payload.color || 'accent';
            var line, fillColour;
            if (name === 'accent') {
                line = colours.accent;
                fillColour = colours.accentFill;
            } else {
                line = cssVar('--ss-badge-' + name, colours.accent);
                fillColour = cssVar('--ss-badge-' + name + '-bg', 'rgba(11, 111, 184, 0.14)');
            }
            return {
                type: 'line',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        borderColor: line,
                        backgroundColor: fillColour,
                        borderWidth: 2,
                        pointRadius: 0,
                        tension: 0.35,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { enabled: false } },
                    scales: { x: { display: false }, y: { display: false } },
                    elements: { line: { borderJoinStyle: 'round' } }
                }
            };
        }

        if (payload.type === 'bar') {
            var variants = payload.variants || [];
            var barColours = values.map(function (v, i) {
                return soften(colours.variant(variants[i] || 'neutral'));
            });
            var horizontal = payload.orientation === 'horizontal';
            return {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: barColours,
                        borderWidth: 0,
                        borderRadius: 4,
                        borderSkipped: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: horizontal ? 'y' : 'x',
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { ticks: { color: colours.text }, grid: { color: colours.grid } },
                        y: { ticks: { color: colours.text }, grid: { color: colours.grid } }
                    }
                }
            };
        }

        // Default: line (revenue hero), with a soft fill.
        return {
            type: 'line',
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    borderColor: colours.accent,
                    backgroundColor: colours.accentFill,
                    borderWidth: 2,
                    pointRadius: 0,
                    tension: 0.3,
                    fill: true
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { ticks: { color: colours.text }, grid: { display: false } },
                    y: { ticks: { color: colours.text }, grid: { color: colours.grid }, beginAtZero: true }
                }
            }
        };
    }

    function mount(container) {
        if (!container || container._ssdChart) {
            return;
        }
        if (!hasChartLib()) {
            return; // leave the data-table fallback visible
        }
        var payload = readPayload(container);
        var canvas = container.querySelector('.ssd-chart__canvas');
        if (!payload || !canvas) {
            return;
        }
        try {
            // Reveal the canvas (gives it a sized box) before Chart measures it.
            container.classList.add('ssd-has-chart');
            container._ssdChart = new window.Chart(canvas.getContext('2d'), buildConfig(payload, themeColours()));
        } catch (e) {
            container.classList.remove('ssd-has-chart');
            if (window.console && window.console.warn) {
                window.console.warn('[silvershop-suite/dashboard] chart mount failed', e);
            }
        }
    }

    function unmount(container) {
        if (container && container._ssdChart) {
            try {
                container._ssdChart.destroy();
            } catch (e) { /* no-op */ }
            container._ssdChart = null;
            container.classList.remove('ssd-has-chart');
        }
    }

    // Compact-list rows (DashboardListField): a left-click anywhere on a linked row does a FULL
    // navigation to the record. We deliberately bypass the admin's ajax link handling — it would load
    // the target section's content but not its section-specific CSS/JS (cross-section nav), leaving e.g.
    // an order screen unstyled. `link.href` is the absolute URL (resolved against the page's <base>);
    // window.location ignores <base>, so we must use the absolute form, not the relative attribute.
    // Middle-click / ctrl-click still open the inner link in a new tab (a separate auxclick, not caught).
    document.addEventListener('click', function (event) {
        if (!event.target.closest || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey) {
            return;
        }
        var row = event.target.closest('.ssd-list__row--link');
        if (!row) {
            return;
        }
        var link = row.querySelector('a.ssd-list__link');
        if (link && link.href) {
            event.preventDefault();
            window.location.href = link.href;
        }
    });

    // Reveal / hide the custom date inputs when the range dropdown changes (delegated, so it survives
    // PJAX content swaps). The form still works without this — Custom + Apply also shows the inputs.
    document.addEventListener('change', function (event) {
        var select = event.target;
        if (!select || !select.matches || !select.matches('[data-ssd-range]')) {
            return;
        }
        var form = select.closest('form');
        var custom = form ? form.querySelector('[data-ssd-custom]') : null;
        if (custom) {
            custom.hidden = select.value !== 'custom';
        }
    });

    var $ = window.jQuery;
    if ($ && $.entwine) {
        $.entwine('ss', function ($) {
            $('.ssd-dashboard .ssd-chart').entwine({
                onmatch: function () {
                    mount(this[0]);
                    this._super();
                },
                onunmatch: function () {
                    unmount(this[0]);
                    this._super();
                }
            });
        });
    } else {
        // Fallback for a non-entwine context.
        var run = function () {
            document.querySelectorAll('.ssd-dashboard .ssd-chart').forEach(mount);
        };
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', run);
        } else {
            run();
        }
    }
})();
