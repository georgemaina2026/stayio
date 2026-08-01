/** Controller for the tabbed Reports module. */
Ext.define('ProtechPos.view.reports.ReportsController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.reportsmain',

    init: function () {
        this.lookup('shiftGrid').getStore().load();
        this.lookup('valGrid').getStore().load();
    },

    money: function (v) { return 'KES ' + Ext.util.Format.number(v || 0, '0,000.00'); },

    onRefreshShifts: function () { this.lookup('shiftGrid').getStore().load(); },

    // ---- Session reports (filter by shift, service person, pay mode) ----
    onRunSessionReport: function () {
        var shift = this.lookup('srShift').getValue();
        if (!shift) { Ext.toast('Pick a shift first'); return; }
        var store = this.lookup('sessRepGrid').getStore();
        store.getProxy().setExtraParams({
            task: 'sessionsReport',
            shiftId: shift,
            server: this.lookup('srServer').getValue() || '',
            payMode: this.lookup('srPayMode').getValue() || ''
        });
        store.load();
    },
    onRefreshValuation: function () { this.lookup('valGrid').getStore().load(); },

    // ---- Shift Z-report ----
    onShiftReport: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        Ext.Ajax.request({
            url: 'pos/api/sessions.php', method: 'GET', params: { task: 'shiftSummary', shiftId: rec.get('sessionID') },
            callback: function (o, ok, resp) {
                var s; try { s = Ext.decode(resp.responseText); } catch (e) { s = {}; }
                var rows = (s.byServer || []).map(function (r) {
                    return '<tr><td>👤 ' + r.servedBy + '</td><td class="r">' + r.c + '</td><td class="r">' + Ext.util.Format.number(r.t, '0,000.00') + '</td></tr>';
                }).join('');
                Ext.create('Ext.window.Window', {
                    title: '🧾 Z-Report — Shift #' + rec.get('sessionID') + ' (' + rec.get('openingDate') + ')',
                    modal: true, width: 420, bodyPadding: 20, cls: 'pos-form-win',
                    html: '<style>.zrep{width:100%;border-collapse:collapse}.zrep td{padding:6px 4px;border-bottom:1px solid #EEF0F6;font-size:13.5px}.zrep .r{text-align:right;font-weight:700}</style>' +
                        '<table class="zrep">' +
                        '<tr><td>Transactions</td><td class="r" colspan="2">' + (s.transactions || 0) + '</td></tr>' +
                        '<tr><td>💵 Cash</td><td class="r" colspan="2">' + me.money(s.cash) + '</td></tr>' +
                        '<tr><td>📱 M-Pesa</td><td class="r" colspan="2">' + me.money(s.mpesa) + '</td></tr>' +
                        '<tr><td>💳 Visa</td><td class="r" colspan="2">' + me.money(s.visa) + '</td></tr>' +
                        '<tr><td style="font-weight:800">TOTAL</td><td class="r" colspan="2" style="color:#6C2BD9;font-size:16px">' + me.money(s.total) + '</td></tr>' +
                        (rows ? '<tr><td colspan="3" style="padding-top:12px;font-weight:800">By service person</td></tr>' + rows : '') +
                        '</table>'
                }).show();
            }
        });
    },

    // ---- Collections ----
    onRunCollections: function () {
        var me = this,
            from = Ext.Date.format(me.lookup('colFrom').getValue() || new Date(), 'Y-m-d'),
            to = Ext.Date.format(me.lookup('colTo').getValue() || new Date(), 'Y-m-d'),
            body = me.lookup('collectionsBody');
        body.setHtml('<div style="padding:30px;color:#6B7280">Loading…</div>');

        var reports = ['Sales by Payment Method', 'Sales by Category', 'Sales by Product'];
        var out = {}, pending = reports.length;
        reports.forEach(function (rep) {
            Ext.Ajax.request({
                url: 'pos/api/getPosFunctions.php', method: 'GET',
                params: { task: 'getSalesReport', report: rep, startDate: from, endDate: to },
                callback: function (o, ok, resp) {
                    var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = []; }
                    out[rep] = Ext.isArray(d) ? d : [];
                    if (--pending === 0) { me.renderCollections(out, from, to); }
                }
            });
        });
    },

    renderCollections: function (r, from, to) {
        var me = this,
            pay = r['Sales by Payment Method'] || [],
            cat = r['Sales by Category'] || [],
            prod = r['Sales by Product'] || [];
        var tbl = function (title, rows, cols) {
            var h = '<div class="pos-card" style="margin-bottom:16px"><div class="pos-card-h">' + title + '</div>' +
                '<table style="width:100%;border-collapse:collapse">' +
                '<tr>' + cols.map(function (c) { return '<td style="font-weight:800;color:#6B7280;font-size:12px;padding:4px;border-bottom:2px solid #EEF0F6;' + (c.r ? 'text-align:right' : '') + '">' + c.h + '</td>'; }).join('') + '</tr>';
            if (!rows.length) { h += '<tr><td colspan="' + cols.length + '" style="padding:14px;color:#9AA1AE;text-align:center">No data in range</td></tr>'; }
            rows.forEach(function (row) {
                h += '<tr>' + cols.map(function (c) {
                    var v = row[c.d];
                    if (c.money) v = Ext.util.Format.number(v || 0, '0,000.00');
                    return '<td style="padding:6px 4px;border-bottom:1px solid #F1F3F9;font-size:13px;' + (c.r ? 'text-align:right;font-weight:700' : '') + '">' + (v == null ? '—' : v) + '</td>';
                }).join('') + '</tr>';
            });
            return h + '</table></div>';
        };
        var html = '<div class="pos-dash-wrap"><div style="color:#6B7280;margin-bottom:12px">' + from + ' → ' + to + '</div>' +
            tbl('Collections by payment method', pay, [
                { h: 'Method', d: 'paymentMethod' }, { h: 'Txns', d: 'totalTransactions', r: 1 },
                { h: 'Cash', d: 'totalCashPaid', r: 1, money: 1 }, { h: 'M-Pesa', d: 'totalMpesaPaid', r: 1, money: 1 },
                { h: 'Total', d: 'totalSales', r: 1, money: 1 }]) +
            tbl('Collections per category', cat, [
                { h: 'Category', d: 'productCategory' }, { h: 'Qty sold', d: 'totalQuantitySold', r: 1 },
                { h: 'Revenue', d: 'totalRevenue', r: 1, money: 1 }]) +
            tbl('Collections per brand / item', prod, [
                { h: 'Item', d: 'productName' }, { h: 'Qty sold', d: 'totalQuantitySold', r: 1 },
                { h: 'Revenue', d: 'totalRevenue', r: 1, money: 1 }]) +
            '</div>';
        me.lookup('collectionsBody').setHtml(html);
    },

    // ---- Item statement ----
    onRunItemStatement: function () {
        var me = this,
            pick = me.lookup('itemPick'),
            code = pick.getValue();
        if (!code) { Ext.toast('Pick an item'); return; }
        var body = me.lookup('itemBody');
        body.setHtml('<div style="padding:30px;color:#6B7280">Loading…</div>');
        Ext.Ajax.request({
            url: 'pos/api/inventory.php', method: 'GET', params: { task: 'itemStatement', partcode: code },
            callback: function (o, ok, resp) {
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (!d || !d.success) { body.setHtml('<div style="padding:30px;color:#DC2626">Could not load statement.</div>'); return; }
                var item = d.item || {}, stock = d.stock || [], moves = d.movements || [], sold = d.sold || {};
                var typeName = { 12: '📥 Received', 20: '🛠 Adjusted', 21: '📤 Xfer out', 22: '📥 Xfer in' };
                var stockRows = stock.map(function (s) { return '<span class="pos-shift-pill" style="margin-right:8px">' + s.loccode + ': <b>' + Ext.util.Format.number(s.quantity, '0,000') + '</b></span>'; }).join('');
                var mrows = moves.map(function (m) {
                    return '<tr><td>' + m.trandate + '</td><td>' + (typeName[m.type] || m.type) + '</td><td>' + m.loccode + '</td>' +
                        '<td style="text-align:right;font-weight:700;color:' + (m.qty < 0 ? '#DC2626' : '#14B8A6') + '">' + (m.qty > 0 ? '+' : '') + m.qty + '</td>' +
                        '<td style="text-align:right">' + m.newqoh + '</td><td>' + (m.reference || '') + '</td><td>' + (m.inputuser || '') + '</td></tr>';
                }).join('');
                body.setHtml('<div class="pos-dash-wrap">' +
                    '<div class="pos-card" style="margin-bottom:16px"><div class="pos-card-h">' + (item.item_description || code) + '</div>' +
                    '<div style="margin-bottom:8px">' + stockRows + '</div>' +
                    '<div style="color:#6B7280;font-size:13px">Sold to date: <b>' + Ext.util.Format.number(sold.qty || 0, '0,000') + '</b> units · Revenue: <b>KES ' + Ext.util.Format.number(sold.revenue || 0, '0,000.00') + '</b>' +
                    ' · Cost: KES ' + Ext.util.Format.number(item.buying_price || 0, '0,000.00') + ' · Price: KES ' + Ext.util.Format.number(item.selling_price || item.unit_price || 0, '0,000.00') + '</div></div>' +
                    '<div class="pos-card"><div class="pos-card-h">Movement history</div>' +
                    '<table style="width:100%;border-collapse:collapse;font-size:13px">' +
                    '<tr>' + ['Date', 'Type', 'Loc', 'Qty', 'QOH', 'Reference', 'By'].map(function (h) { return '<td style="font-weight:800;color:#6B7280;font-size:12px;padding:4px;border-bottom:2px solid #EEF0F6">' + h + '</td>'; }).join('') + '</tr>' +
                    (mrows || '<tr><td colspan="7" style="padding:14px;color:#9AA1AE;text-align:center">No movements recorded</td></tr>') +
                    '</table></div></div>');
            }
        });
    }
});
