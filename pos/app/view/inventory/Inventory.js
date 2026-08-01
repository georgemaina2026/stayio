/**
 * Protech POS — Inventory module (tabbed).
 * Stock Levels · Transfers & Requests (store→counter) · Adjustments (admin,
 * audited) · Movement Log.
 */
Ext.define('ProtechPos.view.inventory.Inventory', {
    extend: 'Ext.tab.Panel',
    xtype: 'inventorymain',

    requires: [
        'ProtechPos.view.inventory.InventoryController',
        'ProtechPos.view.inventory.StockLevels',
        'ProtechPos.store.ProductsAdmin'
    ],
    controller: 'inventorymain',
    cls: 'pos-tabs',

    items: [
        { title: '📦 Stock Levels', xtype: 'stocklevels' },
        // ---- Transfers & requests ----
        {
            title: '🔄 Transfers', xtype: 'grid', reference: 'reqGrid', cls: 'pos-grid',
            store: {
                fields: ['id', 'partcode', 'item_description', 'from_loc', 'to_loc', 'requested_by', 'requested_at',
                         'status', 'actioned_by', 'actioned_at', { name: 'qty', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/inventory.php', extraParams: { task: 'listRequests', status: 'all' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No transfer requests yet.',
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Store → counter requests</b>' }, '->',
                { xtype: 'button', text: 'Request Items', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onNewRequest' },
                { xtype: 'button', text: 'Direct Transfer', iconCls: 'x-fa fa-exchange-alt', cls: 'pos-btn-mini', margin: '0 0 0 6', handler: 'onDirectTransfer' },
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', margin: '0 0 0 6', handler: 'onRefresh' }
            ],
            columns: [
                { text: '#', dataIndex: 'id', width: 60 },
                { text: 'Item', dataIndex: 'item_description', flex: 1 },
                { text: 'From', dataIndex: 'from_loc', width: 90 },
                { text: 'To', dataIndex: 'to_loc', width: 90 },
                { text: 'Qty', dataIndex: 'qty', width: 70, align: 'right' },
                { text: 'Requested By', dataIndex: 'requested_by', width: 120 },
                { text: 'When', dataIndex: 'requested_at', width: 150 },
                { text: 'Status', dataIndex: 'status', width: 110, renderer: function (v) {
                    var c = { pending: '#F59E0B', transferred: '#14B8A6', rejected: '#DC2626' }[v] || '#6B7280';
                    return '<span style="background:' + c + ';color:#fff;padding:2px 10px;border-radius:10px;font-size:11px;font-weight:700;">' + v + '</span>'; } },
                { text: 'Actioned By', dataIndex: 'actioned_by', width: 110 },
                {
                    xtype: 'actioncolumn', width: 80, text: 'Action',
                    items: [
                        { iconCls: 'x-fa fa-truck-loading', tooltip: 'Transfer (approve)', handler: 'onApproveRequest' },
                        { iconCls: 'x-fa fa-trash', tooltip: 'Reject', handler: 'onRejectRequest' }
                    ]
                }
            ]
        },
        // ---- Adjustments (admin) ----
        {
            title: '🛠 Adjustments', xtype: 'grid', reference: 'adjGrid', cls: 'pos-grid',
            store: {
                fields: ['ID', 'item_number', 'item_description', 'st_id', 'user', 'adjDate', 'adjTime', 'Reason',
                         { name: 'prev_qty', type: 'float' }, { name: 'new_qty', type: 'float' }, { name: 'delta', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/inventory.php', extraParams: { task: 'adjustmentLog' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No adjustments recorded.',
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Stock adjustments (admin only — fully audited)</b>' }, '->',
                { xtype: 'button', text: 'New Adjustment', iconCls: 'x-fa fa-sliders-h', cls: 'pos-btn-mini', handler: 'onNewAdjustment' }
            ],
            columns: [
                { text: 'Date', dataIndex: 'adjDate', width: 100 },
                { text: 'Time', dataIndex: 'adjTime', width: 80 },
                { text: 'Item', dataIndex: 'item_description', flex: 1 },
                { text: 'Store', dataIndex: 'st_id', width: 90 },
                { text: 'Before', dataIndex: 'prev_qty', width: 80, align: 'right' },
                { text: 'After', dataIndex: 'new_qty', width: 80, align: 'right' },
                { text: 'Change', dataIndex: 'delta', width: 90, align: 'right', renderer: function (v) {
                    return '<b style="color:' + (v < 0 ? '#DC2626' : '#14B8A6') + '">' + (v > 0 ? '+' : '') + Ext.util.Format.number(v, '0,000') + '</b>'; } },
                { text: 'Reason', dataIndex: 'Reason', width: 200 },
                { text: 'By', dataIndex: 'user', width: 110 }
            ]
        },
        // ---- Movement ledger ----
        {
            title: '📜 Movement Log', xtype: 'grid', reference: 'moveGrid', cls: 'pos-grid',
            store: {
                fields: ['stkmoveno', 'stockid', 'item_description', 'type', 'loccode', 'trandate', 'reference', 'narrative', 'inputuser',
                         { name: 'qty', type: 'float' }, { name: 'newqoh', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/inventory.php', extraParams: { task: 'movementLog' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No stock movements yet.',
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">Stock movement ledger</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' } ],
            columns: [
                { text: 'Date', dataIndex: 'trandate', width: 150 },
                { text: 'Item', dataIndex: 'item_description', flex: 1 },
                { text: 'Type', dataIndex: 'type', width: 110, renderer: function (v) {
                    return { 12: '📥 Received', 20: '🛠 Adjusted', 21: '📤 Xfer out', 22: '📥 Xfer in' }[v] || v; } },
                { text: 'Location', dataIndex: 'loccode', width: 90 },
                { text: 'Qty', dataIndex: 'qty', width: 80, align: 'right', renderer: function (v) {
                    return '<b style="color:' + (v < 0 ? '#DC2626' : '#14B8A6') + '">' + (v > 0 ? '+' : '') + Ext.util.Format.number(v, '0,000') + '</b>'; } },
                { text: 'New QOH', dataIndex: 'newqoh', width: 90, align: 'right' },
                { text: 'Reference', dataIndex: 'reference', width: 180 },
                { text: 'By', dataIndex: 'inputuser', width: 100 }
            ]
        }
    ]
});
