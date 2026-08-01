/**
 * Protech POS — Reports module (tabbed).
 * Dashboard · Shift Reports · Collections (method/category/brand) ·
 * Single Item Statement · Stock Valuation.
 * (POS equivalents of the ihmis pharmacy/cashbook reports.)
 */
Ext.define('ProtechPos.view.reports.Reports', {
    extend: 'Ext.tab.Panel',
    xtype: 'reportsmain',

    requires: [
        'ProtechPos.view.reports.ReportsController',
        'ProtechPos.view.reports.Dashboard',
        'ProtechPos.store.ProductsAdmin'
    ],
    controller: 'reportsmain',
    cls: 'pos-tabs',

    items: [
        { title: '📈 Dashboard', xtype: 'salesdashboard' },

        // ---- Shift reports ----
        {
            title: '🧾 Shift Reports', xtype: 'grid', reference: 'shiftGrid', cls: 'pos-grid',
            store: {
                fields: ['sessionID', 'openBy', 'pointSale', 'openingDate', 'openingtime', 'closing_date', 'status', 'shiftDayStatus', 'rec_type'],
                proxy: { type: 'ajax', url: 'pos/api/admin.php', extraParams: { task: 'getSessions' }, reader: {
                    type: 'json',
                    transform: function (data) { return Ext.isArray(data) ? data.filter(function (r) { return r && r.rec_type === 'shift'; }) : data; }
                } },
                autoLoad: false
            },
            emptyText: 'No shifts yet.',
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">Counter shifts — click 📄 for the Z-report</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefreshShifts' } ],
            columns: [
                { text: 'Shift #', dataIndex: 'sessionID', width: 90 },
                { text: 'Opened By', dataIndex: 'openBy', flex: 1 },
                { text: 'Point', dataIndex: 'pointSale', width: 100 },
                { text: 'Date', dataIndex: 'openingDate', width: 110 },
                { text: 'Opened', dataIndex: 'openingtime', width: 90 },
                { text: 'Closed', dataIndex: 'closing_date', width: 150 },
                { text: 'Status', dataIndex: 'shiftDayStatus', width: 100 },
                { xtype: 'actioncolumn', width: 60, items: [{ iconCls: 'x-fa fa-file-invoice', tooltip: 'Z-Report', handler: 'onShiftReport' }] }
            ]
        },

        // ---- Session reports (per service person, filterable) ----
        {
            title: '👤 Session Reports', xtype: 'grid', reference: 'sessRepGrid', cls: 'pos-grid',
            store: {
                fields: ['sessionID', 'openBy', 'opened', 'closed', 'status',
                         { name: 'transactions', type: 'int' }, { name: 'cash', type: 'float' },
                         { name: 'mpesa', type: 'float' }, { name: 'visa', type: 'float' }, { name: 'total', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/sessions.php', extraParams: { task: 'sessionsReport' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'Pick a shift and Run.',
            features: [{ ftype: 'summary' }],
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Sessions in shift</b>' }, '->',
                {
                    xtype: 'combobox', reference: 'srShift', emptyText: 'Shift…', width: 220, editable: false,
                    store: {
                        fields: ['shiftId', 'openBy', 'openingDate', 'shiftDayStatus'],
                        proxy: { type: 'ajax', url: 'pos/api/sessions.php', extraParams: { task: 'listShifts' }, reader: { type: 'json' } },
                        autoLoad: true
                    },
                    valueField: 'shiftId', queryMode: 'local',
                    displayTpl: '<tpl for=".">Shift #{shiftId} · {openingDate}</tpl>',
                    tpl: '<ul class="x-list-plain"><tpl for="."><li class="x-boundlist-item">Shift #{shiftId} · {openingDate} · {openBy} ({shiftDayStatus})</li></tpl></ul>'
                },
                {
                    xtype: 'combobox', reference: 'srServer', emptyText: 'All service people', width: 170, editable: false, clearable: true,
                    store: {
                        fields: ['username'],
                        proxy: { type: 'ajax', url: 'pos/api/sessions.php', extraParams: { task: 'listPinUsers' }, reader: { type: 'json' } },
                        autoLoad: true
                    },
                    valueField: 'username', displayField: 'username', queryMode: 'local'
                },
                {
                    xtype: 'combobox', reference: 'srPayMode', emptyText: 'All pay modes', width: 150, editable: false, clearable: true,
                    store: [['Cash', '💵 Cash'], ['Mpesa', '📱 M-Pesa'], ['Visa', '💳 Visa'], ['order', '🧾 Pay-later']],
                    queryMode: 'local'
                },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunSessionReport' }
            ],
            columns: [
                { text: 'Session #', dataIndex: 'sessionID', width: 90, summaryRenderer: function () { return 'TOTAL'; } },
                { text: 'Service Person', dataIndex: 'openBy', flex: 1 },
                { text: 'Opened', dataIndex: 'opened', width: 150 },
                { text: 'Closed', dataIndex: 'closed', width: 150, renderer: function (v) { return v || '—'; } },
                { text: 'Status', dataIndex: 'status', width: 90, renderer: function (v) {
                    var c = v === 'active' ? '#14B8A6' : '#9AA1AE';
                    return '<span style="color:#fff;background:' + c + ';padding:2px 8px;border-radius:8px;font-size:11px">' + v + '</span>'; } },
                { text: 'Txns', dataIndex: 'transactions', width: 70, align: 'right', summaryType: 'sum' },
                { text: 'Cash', dataIndex: 'cash', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'M-Pesa', dataIndex: 'mpesa', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Visa', dataIndex: 'visa', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Total', dataIndex: 'total', width: 120, align: 'right',
                  renderer: function (v) { return '<b style="color:#6C2BD9">' + Ext.util.Format.number(v, '0,000.00') + '</b>'; },
                  summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },

        // ---- Collections ----
        {
            title: '💵 Collections', reference: 'collectionsTab',
            layout: 'fit', bodyCls: 'pos-shell',
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Cash / M-Pesa / Visa collections</b>' }, '->',
                { xtype: 'datefield', reference: 'colFrom', fieldLabel: 'From', labelWidth: 40, width: 180, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
                { xtype: 'datefield', reference: 'colTo', fieldLabel: 'To', labelWidth: 26, width: 165, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunCollections' }
            ],
            items: [{ xtype: 'component', reference: 'collectionsBody', cls: 'pos-dash', scrollable: true, html: '<div style="padding:30px;color:#6B7280">Pick a date range and Run.</div>' }]
        },

        // ---- Single item statement ----
        {
            title: '📄 Item Statement', reference: 'itemTab',
            layout: 'fit', bodyCls: 'pos-shell',
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Single item statement</b>' }, '->',
                {
                    xtype: 'combobox', reference: 'itemPick', emptyText: 'Pick an item…', width: 320,
                    store: { type: 'productsadmin', autoLoad: true },
                    valueField: 'partcode', displayField: 'item_description', queryMode: 'local', typeAhead: true
                },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunItemStatement' }
            ],
            items: [{ xtype: 'component', reference: 'itemBody', cls: 'pos-dash', scrollable: true, html: '<div style="padding:30px;color:#6B7280">Pick an item and Run.</div>' }]
        },

        // ---- Stock valuation ----
        {
            title: '💰 Stock Valuation', xtype: 'grid', reference: 'valGrid', cls: 'pos-grid',
            store: {
                fields: ['stockid', 'item_description', 'category', 'loccode',
                         { name: 'quantity', type: 'float' }, { name: 'buying_price', type: 'float' },
                         { name: 'buy_value', type: 'float' }, { name: 'selling_price', type: 'float' }, { name: 'sell_value', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/inventory.php', extraParams: { task: 'stockValuation' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No stock on hand.',
            features: [{ ftype: 'summary' }],
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">Stock valuation (on hand × cost)</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefreshValuation' } ],
            columns: [
                { text: 'Item', dataIndex: 'item_description', flex: 1, summaryRenderer: function () { return 'TOTAL'; } },
                { text: 'Category', dataIndex: 'category', width: 130 },
                { text: 'Location', dataIndex: 'loccode', width: 90 },
                { text: 'On Hand', dataIndex: 'quantity', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000') },
                { text: 'Cost', dataIndex: 'buying_price', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Cost Value', dataIndex: 'buy_value', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Sell Value', dataIndex: 'sell_value', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        }
    ]
});
