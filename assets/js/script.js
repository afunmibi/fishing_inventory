/**
 * FishCool Co. — Shared UI Interactions & Interactive Offline Charts
 */
(function () {
    'use strict';

    // Mobile sidebar toggle with body scroll lock & ESC key close
    window.toggleSidebar = function (forceState) {
        var sidebar = document.getElementById('sidebar');
        if (!sidebar) return;
        var isOpen;
        if (typeof forceState === 'boolean') {
            isOpen = sidebar.classList.toggle('show', forceState);
        } else {
            isOpen = sidebar.classList.toggle('show');
        }
        document.body.classList.toggle('sidebar-open', isOpen);
    };

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            window.toggleSidebar(false);
        }
    });

    // Generic client-side table search + optional select filter
    window.initTableFilter = function (options) {
        var searchInput = options.searchInput ? document.querySelector(options.searchInput) : null;
        var filters = (options.filters || []).map(function (f) {
            return { el: document.querySelector(f.selector), attr: f.attr };
        });
        var rows = Array.prototype.slice.call(document.querySelectorAll(options.rowSelector));
        var emptyRow = options.emptySelector ? document.querySelector(options.emptySelector) : null;
        var countEl = options.countSelector ? document.querySelector(options.countSelector) : null;

        function apply() {
            var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
            var visible = 0;

            rows.forEach(function (row) {
                var textMatch = !q || row.textContent.toLowerCase().indexOf(q) !== -1;
                var filterMatch = filters.every(function (f) {
                    if (!f.el || !f.el.value) return true;
                    return (row.getAttribute(f.attr) || '') === f.el.value;
                });
                var show = textMatch && filterMatch;
                row.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (emptyRow) {
                emptyRow.style.display = visible === 0 ? '' : 'none';
            }
            if (countEl) {
                countEl.textContent = visible;
            }
        }

        if (searchInput) searchInput.addEventListener('input', apply);
        filters.forEach(function (f) {
            if (f.el) f.el.addEventListener('change', apply);
        });
    };

    // Auto-dismiss success flash messages after 5s
    document.addEventListener('DOMContentLoaded', function () {
        var alerts = document.querySelectorAll('.fc-alert.alert-success');
        alerts.forEach(function (el) {
            setTimeout(function () {
                if (el && el.parentNode && window.bootstrap && window.bootstrap.Alert) {
                    try {
                        window.bootstrap.Alert.getOrCreateInstance(el).close();
                    } catch (e) {}
                }
            }, 5000);
        });
    });

    function formatCurrency(val, currency) {
        var neg = val < 0 ? '-' : '';
        return neg + currency + Math.abs(val).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    // Interactive grouped bar chart (Sales vs Purchases) with hover tooltip
    window.renderCashflowChart = function (canvasId, series, currency) {
        var canvas = document.getElementById(canvasId);
        if (!canvas || !canvas.getContext || !series || !series.length) return;

        var wrap = canvas.parentElement;
        var tooltip = wrap.querySelector('.chart-tooltip');
        if (!tooltip) {
            tooltip = document.createElement('div');
            tooltip.className = 'chart-tooltip';
            wrap.appendChild(tooltip);
        }

        var dpr = window.devicePixelRatio || 1;
        var rect = wrap.getBoundingClientRect();
        var width = Math.max(260, rect.width);
        var isCompact = width < 440;
        var height = isCompact ? 215 : 245;

        canvas.width = width * dpr;
        canvas.height = height * dpr;
        canvas.style.width = width + 'px';
        canvas.style.height = height + 'px';

        var ctx = canvas.getContext('2d');
        var pad = { top: 18, right: 12, bottom: 32, left: isCompact ? 48 : 64 };
        var plotW = width - pad.left - pad.right;
        var plotH = height - pad.top - pad.bottom;

        var maxVal = 1000;
        series.forEach(function (d) {
            if (d.credits > maxVal) maxVal = d.credits;
            if (d.debits > maxVal) maxVal = d.debits;
        });
        var magnitude = Math.pow(10, Math.floor(Math.log10(maxVal)));
        maxVal = Math.ceil(maxVal / magnitude) * magnitude;

        var groupW = plotW / series.length;
        var barW = Math.min(22, Math.max(10, groupW * 0.28));
        var gap = 5;

        function draw(activeIdx) {
            ctx.save();
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            ctx.clearRect(0, 0, width, height);
            ctx.font = '600 11px "Plus Jakarta Sans", system-ui, sans-serif';

            // Horizontal gridlines
            var steps = 4;
            for (var i = 0; i <= steps; i++) {
                var y = pad.top + (plotH / steps) * i;
                var val = maxVal - (maxVal / steps) * i;

                ctx.strokeStyle = '#e2e8f0';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(pad.left, y);
                ctx.lineTo(width - pad.right, y);
                ctx.stroke();

                ctx.fillStyle = '#94a3b8';
                ctx.textAlign = 'right';
                ctx.textBaseline = 'middle';
                var label = val >= 1000000
                    ? currency + (val / 1000000).toFixed(1) + 'M'
                    : val >= 1000
                        ? currency + (val / 1000).toFixed(0) + 'k'
                        : currency + val.toFixed(0);
                ctx.fillText(label, pad.left - 8, y);
            }

            series.forEach(function (d, idx) {
                var centerX = pad.left + groupW * idx + groupW / 2;

                if (idx === activeIdx) {
                    ctx.fillStyle = 'rgba(14, 165, 233, 0.08)';
                    ctx.fillRect(pad.left + groupW * idx + 4, pad.top, groupW - 8, plotH);
                }

                var creditH = (d.credits / maxVal) * plotH;
                var debitH = (d.debits / maxVal) * plotH;

                drawRoundedBar(ctx, centerX - barW - gap / 2, pad.top + plotH - creditH, barW, creditH, '#38bdf8', '#0284c7');
                drawRoundedBar(ctx, centerX + gap / 2, pad.top + plotH - debitH, barW, debitH, '#fbbf24', '#f59e0b');

                ctx.fillStyle = idx === activeIdx ? '#0f172a' : '#64748b';
                ctx.textAlign = 'center';
                ctx.textBaseline = 'top';
                ctx.fillText(d.label, centerX, pad.top + plotH + 10);
            });
            ctx.restore();
        }

        draw(-1);

        function inspectAtClientX(clientX) {
            var cRect = canvas.getBoundingClientRect();
            var mx = clientX - cRect.left;
            if (mx < pad.left || mx > width - pad.right) {
                tooltip.classList.remove('show');
                draw(-1);
                return;
            }
            var idx = Math.floor((mx - pad.left) / groupW);
            if (idx < 0 || idx >= series.length) return;

            var d = series[idx];
            var net = d.credits - d.debits;
            draw(idx);

            tooltip.innerHTML =
                '<div class="tt-date">' + (d.full_label || d.label) + '</div>' +
                '<div class="tt-row"><span><i class="legend-dot" style="background:#0ea5e9;"></i>Inflows</span><strong>' + formatCurrency(d.credits, currency) + '</strong></div>' +
                '<div class="tt-row"><span><i class="legend-dot" style="background:#f59e0b;"></i>Outflows</span><strong>' + formatCurrency(d.debits, currency) + '</strong></div>' +
                '<div class="tt-row tt-net"><span>Net</span><strong style="color:' + (net >= 0 ? '#34d399' : '#f87171') + ';">' + formatCurrency(net, currency) + '</strong></div>';

            var left = Math.min(width - 185, Math.max(8, pad.left + groupW * idx + groupW / 2 - 85));
            tooltip.style.left = left + 'px';
            tooltip.style.top = '8px';
            tooltip.classList.add('show');
        }

        canvas.onmousemove = function (e) { inspectAtClientX(e.clientX); };
        canvas.onclick = function (e) { inspectAtClientX(e.clientX); };
        canvas.ontouchstart = function (e) {
            if (e.touches && e.touches[0]) {
                inspectAtClientX(e.touches[0].clientX);
            }
        };

        canvas.onmouseleave = function () {
            tooltip.classList.remove('show');
            draw(-1);
        };
    };

    // Crisp Donut Chart for Category Revenue / Stock Mix
    window.renderDonutChart = function (canvasId, segments, currency) {
        var canvas = document.getElementById(canvasId);
        if (!canvas || !canvas.getContext || !segments || !segments.length) return;

        var total = segments.reduce(function (s, seg) { return s + seg.value; }, 0);
        if (total <= 0) return;

        var dpr = window.devicePixelRatio || 1;
        var size = 190;
        canvas.width = size * dpr;
        canvas.height = size * dpr;
        canvas.style.width = size + 'px';
        canvas.style.height = size + 'px';

        var ctx = canvas.getContext('2d');
        ctx.scale(dpr, dpr);

        var cx = size / 2;
        var cy = size / 2;
        var outerR = 82;
        var innerR = 54;
        var startAngle = -Math.PI / 2;

        segments.forEach(function (seg) {
            var slice = (seg.value / total) * Math.PI * 2;
            ctx.beginPath();
            ctx.arc(cx, cy, outerR, startAngle, startAngle + slice);
            ctx.arc(cx, cy, innerR, startAngle + slice, startAngle, true);
            ctx.closePath();
            ctx.fillStyle = seg.color;
            ctx.fill();
            startAngle += slice;
        });

        ctx.fillStyle = '#64748b';
        ctx.font = '600 10px "Plus Jakarta Sans", system-ui, sans-serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText('TOTAL', cx, cy - 10);

        ctx.fillStyle = '#0f172a';
        ctx.font = '800 13px "Plus Jakarta Sans", system-ui, sans-serif';
        var shortTotal = total >= 1000000
            ? currency + (total / 1000000).toFixed(2) + 'M'
            : total >= 1000
                ? currency + (total / 1000).toFixed(1) + 'k'
                : currency + total.toFixed(0);
        ctx.fillText(shortTotal, cx, cy + 8);
    };

    function drawRoundedBar(ctx, x, y, w, h, colorTop, colorBottom) {
        if (h < 1) {
            ctx.fillStyle = '#e2e8f0';
            ctx.fillRect(x, y - 2, w, 2);
            return;
        }
        var r = Math.min(5, w / 2, h);
        var grad = ctx.createLinearGradient(x, y, x, y + h);
        grad.addColorStop(0, colorTop);
        grad.addColorStop(1, colorBottom);
        ctx.fillStyle = grad;
        ctx.beginPath();
        ctx.moveTo(x, y + h);
        ctx.lineTo(x, y + r);
        ctx.quadraticCurveTo(x, y, x + r, y);
        ctx.lineTo(x + w - r, y);
        ctx.quadraticCurveTo(x + w, y, x + w, y + r);
        ctx.lineTo(x + w, y + h);
        ctx.closePath();
        ctx.fill();
    }
})();
