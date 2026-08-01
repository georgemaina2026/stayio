/**
 * Protech POS — Purchases module. List purchase orders, view items, receive
 * goods (updates stock), and create new orders.
 */
Ext.define('ProtechPos.view.purchases.PurchaseOrders', {
    extend: 'Ext.grid.Panel',
    xtype: 'purchaseorders',

    requires: [
        'ProtechPos.view.purchases.PurchaseOrdersController',
        'ProtechPos.store.PurchaseOrders'
    ],
    controller: 'purchaseorders',

    cls: 'pos-grid',
    store: { type: 'purchaseorders' },
    emptyText: 'No purchase orders.',

    tbar: [
        { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">🛍️ Purchase Orders</b>' },
        '->',
        {
            xtype: 'textfield', reference: 'search', emptyText: 'Search PO / supplier…', width: 240,
            triggers: { clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' } },
            listeners: { change: { fn: 'onFilter', buffer: 250 } }
        },
        { xtype: 'button', text: 'New Order', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onNew' }
    ],

    columns: [
        { text: 'PO #', dataIndex: 'orderno', width: 90 },
        { text: 'Supplier', dataIndex: 'supplier', flex: 1 },
        { text: 'Order Date', dataIndex: 'orderDate', width: 140, renderer: function (v) { return v ? Ext.util.Format.date(new Date(v), 'd M Y') : ''; } },
        {
            text: 'Status', dataIndex: 'status', width: 120, align: 'center',
            renderer: function (v) {
                var c = { Completed: '#14B8A6', Received: '#14B8A6', Printed: '#3B82F6', Pending: '#F59E0B' }[v] || '#6B7280';
                return '<span style="background:' + c + ';color:#fff;padding:2px 10px;border-radius:10px;font-size:11px;font-weight:700;">' + (v || '—') + '</span>';
            }
        },
        { text: 'Recv/Ord', width: 100, align: 'center', renderer: function (v, m, r) { return r.get('received_qty') + ' / ' + r.get('ordered_qty'); } },
        { text: 'Total', dataIndex: 'total', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
        {
            xtype: 'actioncolumn', width: 90, text: 'Actions',
            items: [
                { iconCls: 'x-fa fa-eye', tooltip: 'View items', handler: 'onView' },
                { iconCls: 'x-fa fa-truck-loading', tooltip: 'Receive goods', handler: 'onReceive' }
            ]
        }
    ]
});
