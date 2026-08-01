/** Controller for the Sales Dashboard. Builds KPIs + CSS charts from getSalesReport. */
Ext.define('ProtechPos.view.reports.DashboardController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.salesdashboard',

    init: function () { this.onRefresh(); },

    onRefresh: function () {
        var me = this,
            from = Ext.Date.format(this.lookup('from').getValue() || Ext.Date.getFirstDateOfMonth(new Date()), 'Y-m-d'),
            to = Ext.Date.format(this.lookup('to').getValue() || new Date(), 'Y-m-d');

        var reports = ['Daily Sales Summary', 'Sales by Payment Method', 'Sales by Product', 'Sales by Waiter/Cashier', 'Sales Tax Report'];
        var results = {}, pending = reports.length;
        me.lookup('board').setHtml('<div style="padding:40px;color:#6B7280;">Loading dashboard…</div>');

        reports.forEach(function (rep) {
            Ext.Ajax.request({
                url: 'pos/api/getPosFunctions.php', method: 'GET',
                params: { task: 'getSalesReport', report: rep, startDate: from, endDate: to },
                callback: function (o, ok, resp) {
                    var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = []; }
                    results[rep] = Ext.isArray(d) ? d : [];
                    if (--pending === 0) { me.render(results); }
                }
            });
        });
    },

    money: function (v) { return 'KES ' + Ext.util.Format.number(v || 0, '0,000'); },

    render: function (r) {
        var daily = r['Daily Sales Summary'] || [],
            pay = r['Sales by Payment Method'] || [],
            prod = r['Sales by Product'] || [],
            cashier = r['Sales by Waiter/Cashier'] || [],
            tax = r['Sales Tax Report'] || [];

        var totalSales = 0; daily.forEach(function (x) { totalSales += +x.totalSales || 0; });
        var txns = 0; pay.forEach(function (x) { txns += +x.totalTransactions || 0; });
        var vat = 0; tax.forEach(function (x) { vat += +x.VATCollected || 0; });
        var avg = txns ? totalSales / txns : 0;

        var html = '<div class="pos-dash-wrap">';

        // ---- KPI cards ----
        html += '<div class="pos-kpis">' +
            this.kpi('Total Sales', this.money(totalSales), 'pos-kpi-a', '💰') +
            this.kpi('Transactions', Ext.util.Format.number(txns, '0,000'), 'pos-kpi-b', '🧾') +
            this.kpi('Avg. Sale', this.money(avg), 'pos-kpi-c', '📊') +
            this.kpi('VAT Collected', this.money(vat), 'pos-kpi-d', '🏦') +
            '</div>';

        html += '<div class="pos-dash-grid">';

        // ---- Daily sales bar chart ----
        var maxDay = 0; daily.forEach(function (x) { maxDay = Math.max(maxDay, +x.totalSales || 0); });
        var bars = daily.slice(0, 14).reverse().map(function (x) {
            var h = maxDay ? Math.max(4, Math.round((+x.totalSales || 0) / maxDay * 130)) : 4;
            return '<div class="pos-bar-col"><div class="pos-bar" style="height:' + h + 'px" title="' + x.totalSales + '"></div>' +
                   '<div class="pos-bar-x">' + (x.salesDate || '').slice(5) + '</div></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">Daily Sales</div>' +
                '<div class="pos-bars">' + (bars || '<div class="pos-empty">No sales in range</div>') + '</div></div>';

        // ---- Payment method donut ----
        html += '<div class="pos-card"><div class="pos-card-h">Payment Mix</div>' + this.donut(pay) + '</div>';

        // ---- Top products ----
        var maxProd = 0; prod.forEach(function (x) { maxProd = Math.max(maxProd, +x.totalRevenue || 0); });
        var rows = prod.slice(0, 8).map(function (x) {
            var w = maxProd ? Math.round((+x.totalRevenue || 0) / maxProd * 100) : 0;
            return '<div class="pos-prow"><div class="pos-prow-name">' + (x.productName || '') + '</div>' +
                   '<div class="pos-prow-bar"><div class="pos-prow-fill" style="width:' + w + '%"></div></div>' +
                   '<div class="pos-prow-val">' + Ext.util.Format.number(x.totalRevenue || 0, '0,000') + '</div></div>';
        }).join('');
        html += '<div class="pos-card pos-card-wide"><div class="pos-card-h">Top Products</div>' +
                (rows || '<div class="pos-empty">No product sales</div>') + '</div>';

        // ---- Cashiers ----
        var crows = cashier.slice(0, 8).map(function (x) {
            return '<div class="pos-crow"><span>👤 ' + (x.waiterOrCashier || '—') + '</span>' +
                   '<span>' + (x.totalTransactions || 0) + ' txns</span>' +
                   '<b>' + Ext.util.Format.number(x.totalSales || 0, '0,000') + '</b></div>';
        }).join('');
        html += '<div class="pos-card"><div class="pos-card-h">By Cashier</div>' +
                (crows || '<div class="pos-empty">No data</div>') + '</div>';

        html += '</div></div>';
        this.lookup('board').setHtml(html);
    },

    kpi: function (label, value, cls, icon) {
        return '<div class="pos-kpi ' + cls + '"><div class="pos-kpi-icon">' + icon + '</div>' +
               '<div class="pos-kpi-val">' + value + '</div><div class="pos-kpi-label">' + label + '</div></div>';
    },

    donut: function (pay) {
        var colors = ['#6C2BD9', '#14B8A6', '#F59E0B', '#EC4899', '#3B82F6'];
        var total = 0; pay.forEach(function (x) { total += +x.totalSales || 0; });
        if (!total) return '<div class="pos-empty">No payments</div>';
        var acc = 0, stops = [], legend = '';
        pay.forEach(function (x, i) {
            var frac = (+x.totalSales || 0) / total, c = colors[i % colors.length];
            stops.push(c + ' ' + (acc * 100).toFixed(1) + '% ' + ((acc + frac) * 100).toFixed(1) + '%');
            acc += frac;
            legend += '<div class="pos-leg"><span class="pos-dot" style="background:' + c + '"></span>' +
                      (x.paymentMethod || '—') + ' · <b>' + Ext.util.Format.number(x.totalSales || 0, '0,000') + '</b></div>';
        });
        return '<div class="pos-donut-wrap"><div class="pos-donut" style="background:conic-gradient(' + stops.join(',') + ')"></div>' +
               '<div class="pos-legend">' + legend + '</div></div>';
    }
});
