/** Controller for the Home dashboard — renders every dashlet from one API call. */
Ext.define('ProtechPos.view.dashboard.HomeController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.poshome',

    init: function () { this.onRefresh(); },

    money: function (v) { return 'KES ' + Ext.util.Format.number(v || 0, '0,000'); },

    onRefresh: function () {
        var me = this;
        Ext.Ajax.request({
            url: 'pos/api/dashboard.php', method: 'GET',
            callback: function (o, ok, resp) {
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (d && d.success) { me.render(d); }
                else { me.lookup('board').setHtml('<div style="padding:40px;color:#DC2626;">Could not load the dashboard.</div>'); }
            }
        });
    },

    render: function (d) {
        var me = this,
            money = me.money,
            n = function (v, f) { return Ext.util.Format.number(v || 0, f || '0,000'); };

        var html = '<div class="pos-dash-wrap">';

        // ---------- KPI row ----------
        html += '<div class="pos-kpis">' +
            me.kpi('Today\'s Sales', money(d.today.sales), 'pos-kpi-a', '💰', d.today.txns + ' transactions') +
            me.kpi('Month to Date', money(d.month.sales), 'pos-kpi-b', '📆', d.month.txns + ' transactions') +
            me.kpi('Credit Outstanding', money(d.credit.outstanding), 'pos-kpi-c', '🤝', d.credit.open_orders + ' open orders') +
            me.kpi('Stock Value (cost)', money(d.stock.cost_value), 'pos-kpi-d', '📦', n(d.stock.items) + ' items · ' + n(d.stock.units) + ' units') +
            '</div>';

        html += '<div class="pos-dash-grid">';

        // ---------- 1) sales by category (pie — first dashlet) ----------
        html += '<div class="pos-card"><div class="pos-card-h">🥧 Sales by Category (month)</div>' +
            '<div class="pos-chart-box pos-chart-center"><canvas id="posChartCat"></canvas></div></div>';

        // ---------- 2) pay-mode split (pills + doughnut chart) ----------
        var pm = d.paymode, pmTotal = pm.cash + pm.mpesa + pm.visa;
        html += '<div class="pos-card"><div class="pos-card-h">💳 Sales by Pay Mode (month)</div>' +
            '<div class="pos-chart-split"><div class="pos-chart-box"><canvas id="posChartPay"></canvas></div>' +
            '<div class="pos-pay-pills pos-pay-pills-col">' +
            me.payPill('💵 Cash', pm.cash, pmTotal, '#14B8A6') +
            me.payPill('📱 M-Pesa', pm.mpesa, pmTotal, '#6C2BD9') +
            me.payPill('💳 Visa', pm.visa, pmTotal, '#3B82F6') +
            '</div></div></div>';

        // ---------- 3) projection ----------
        var p = d.projection;
        var pct = p.days_in_month ? Math.round(p.days_elapsed / p.days_in_month * 100) : 0;
        html += '<div class="pos-card"><div class="pos-card-h">🔮 Month Projection</div>' +
            '<div class="pos-proj-big">' + money(p.month_end) + '</div>' +
            '<div class="pos-proj-sub">projected month-end · avg ' + money(p.avg_daily) + ' / day</div>' +
            '<div class="pos-proj-bar"><div class="pos-proj-fill" style="width:' + pct + '%"></div></div>' +
            '<div class="pos-proj-sub">Day ' + p.days_elapsed + ' of ' + p.days_in_month + ' (' + pct + '% of month)</div></div>';

        // ---------- 4) 30-day trend (full-width line chart) ----------
        html += '<div class="pos-card pos-card-wide"><div class="pos-card-h">📈 Daily Sales Trend — last 30 days</div>' +
            '<div class="pos-chart-hero"><canvas id="posChartTrend"></canvas></div></div>';

        // ---------- sales by staff ----------
        var maxS = 0; (d.staff || []).forEach(function (x) { maxS = Math.max(maxS, +x.total || 0); });
        var srows = (d.staff || []).map(function (x) {
            var w = maxS ? Math.round((+x.total || 0) / maxS * 100) : 0;
            return '<div class="pos-prow"><div class="pos-prow-name">👤 ' + (x.servedBy || '—') + ' <span style="color:#9AA1AE">(' + x.txns + ')</span></div>' +
                   '<div class="pos-prow-bar"><div class="pos-prow-fill" style="width:' + w + '%"></div></div>' +
                   '<div class="pos-prow-val">' + n(x.total) + '</div></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">👥 Sales by Staff (month)</div>' +
            (srows || '<div class="pos-empty">No sales yet</div>') + '</div>';

        // ---------- top items ----------
        var maxI = 0; (d.topItems || []).forEach(function (x) { maxI = Math.max(maxI, +x.revenue || 0); });
        var irows = (d.topItems || []).map(function (x) {
            var w = maxI ? Math.round((+x.revenue || 0) / maxI * 100) : 0;
            return '<div class="pos-prow"><div class="pos-prow-name">' + x.name + ' <span style="color:#9AA1AE">×' + n(x.qty) + '</span></div>' +
                   '<div class="pos-prow-bar"><div class="pos-prow-fill" style="width:' + w + '%"></div></div>' +
                   '<div class="pos-prow-val">' + n(x.revenue) + '</div></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">🏆 Top Items (month)</div>' +
            (irows || '<div class="pos-empty">No sales yet</div>') + '</div>';

        // ---------- low stock ----------
        var lrows = (d.stock.low || []).map(function (x) {
            return '<div class="pos-crow"><span>' + x.item_description + ' <span style="color:#9AA1AE">(' + x.loccode + ')</span></span>' +
                   '<span style="color:#DC2626;font-weight:700">' + n(x.quantity) + ' left</span>' +
                   '<span style="color:#9AA1AE">reorder @ ' + n(x.reorderlevel) + '</span></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">⚠️ Low Stock' +
            (d.stock.low_count ? ' <span class="pos-badge-red">' + d.stock.low_count + '</span>' : '') + '</div>' +
            (lrows || '<div class="pos-empty">All stocked up ✔</div>') + '</div>';

        // ---------- credit / debtors ----------
        var drows = (d.credit.debtors || []).map(function (x) {
            return '<div class="pos-crow"><span>🤝 ' + (x.customer_name || '—') + '</span>' +
                   '<span>' + x.orders + ' order' + (x.orders > 1 ? 's' : '') + '</span>' +
                   '<b style="color:#DC2626">' + n(x.balance) + '</b></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">💳 Credit Sales — outstanding</div>' +
            (drows || '<div class="pos-empty">No outstanding credit 🎉</div>') + '</div>';

        html += '</div></div>';

        me.lookup('board').setHtml(html);
        var stamp = me.lookup('stamp');
        if (stamp) { stamp.setHtml('Updated ' + Ext.Date.format(new Date(), 'H:i:s')); }

        // draw the Chart.js graphs once the HTML is in the DOM
        Ext.defer(function () { me.drawCharts(d); }, 60);
    },

    // ---------- Chart.js graphs ----------
    _charts: null,

    drawCharts: function (d) {
        var me = this;
        if (typeof window.Chart === 'undefined') { return; }   // library not loaded — pills/bars still show
        // destroy previous instances (refresh re-renders the canvases)
        (me._charts || []).forEach(function (c) { try { c.destroy(); } catch (e) {} });
        me._charts = [];

        var brand = ['#6C2BD9', '#14B8A6', '#F59E0B', '#EC4899', '#3B82F6', '#10B981', '#F97316', '#8B5CF6'];
        var moneyTip = function (ctx) {
            var v = ctx.parsed && (ctx.parsed.y !== undefined ? ctx.parsed.y : ctx.parsed);
            return ' KES ' + Ext.util.Format.number(v || 0, '0,000');
        };

        // 1) daily trend — gradient area line
        var elT = document.getElementById('posChartTrend');
        if (elT) {
            var g = elT.getContext('2d').createLinearGradient(0, 0, 0, 210);
            g.addColorStop(0, 'rgba(108,43,217,.30)'); g.addColorStop(1, 'rgba(37,117,252,.02)');
            me._charts.push(new Chart(elT, {
                type: 'line',
                data: {
                    labels: (d.trend || []).map(function (x) { return (x.d || '').slice(5); }),
                    datasets: [{
                        label: 'Sales', data: (d.trend || []).map(function (x) { return +x.t || 0; }),
                        borderColor: '#6C2BD9', backgroundColor: g, fill: true,
                        tension: .35, borderWidth: 3, pointRadius: 4,
                        pointBackgroundColor: '#fff', pointBorderColor: '#6C2BD9', pointBorderWidth: 2
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { display: false }, tooltip: { callbacks: { label: moneyTip } } },
                    scales: {
                        y: { beginAtZero: true, grid: { color: '#EEF1F8' },
                             ticks: { callback: function (v) { return v >= 1000 ? (v / 1000) + 'k' : v; } } },
                        x: { grid: { display: false } }
                    }
                }
            }));
        }

        // 2) pay-mode doughnut
        var elP = document.getElementById('posChartPay');
        if (elP) {
            me._charts.push(new Chart(elP, {
                type: 'doughnut',
                data: {
                    labels: ['Cash', 'M-Pesa', 'Visa'],
                    datasets: [{
                        data: [d.paymode.cash, d.paymode.mpesa, d.paymode.visa],
                        backgroundColor: ['#14B8A6', '#6C2BD9', '#3B82F6'],
                        borderWidth: 3, borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false, cutout: '62%',
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                               tooltip: { callbacks: { label: moneyTip } } }
                }
            }));
        }

        // 3) sales-by-category pie
        var elC = document.getElementById('posChartCat');
        if (elC) {
            var cats = d.byCategory || [];
            me._charts.push(new Chart(elC, {
                type: 'pie',
                data: {
                    labels: cats.map(function (x) { return x.name; }),
                    datasets: [{
                        data: cats.map(function (x) { return +x.revenue || 0; }),
                        backgroundColor: brand, borderWidth: 2, borderColor: '#fff'
                    }]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    plugins: { legend: { position: 'right', labels: { boxWidth: 12, font: { size: 11 } } },
                               tooltip: { callbacks: { label: moneyTip } } }
                }
            }));
        }
    },

    kpi: function (label, value, cls, icon, sub) {
        return '<div class="pos-kpi ' + cls + '"><div class="pos-kpi-icon">' + icon + '</div>' +
               '<div class="pos-kpi-val">' + value + '</div><div class="pos-kpi-label">' + label + '</div>' +
               (sub ? '<div class="pos-kpi-sub">' + sub + '</div>' : '') + '</div>';
    },

    payPill: function (label, val, total, color) {
        var pct = total ? Math.round(val / total * 100) : 0;
        return '<div class="pos-pay-pill" style="background:' + color + '">' + label +
               '<span class="a">' + this.money(val) + '</span><span class="p">' + pct + '%</span></div>';
    }
});
