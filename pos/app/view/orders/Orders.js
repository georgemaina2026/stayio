/**
 * Protech POS — Orders module.
 * Open (pay-later) orders, all bills, and the M-Pesa Daraja message log.
 * Cashier receives payments (Cash / M-Pesa / Visa) from the orders list.
 */
Ext.define('ProtechPos.view.orders.Orders', {
    extend: 'Ext.tab.Panel',
    xtype: 'ordersmain',

    requires: ['ProtechPos.view.orders.OrdersController'],
    controller: 'ordersmain',
    cls: 'pos-tabs',

    items: [
        {
            title: '🧾 Open Orders', xtype: 'grid', reference: 'openGrid', cls: 'pos-grid',
            store: {
                fields: ['ID', 'bill_number', 'customer_name', 'servedBy', 'shift_no', 'date', 'paymentStatus', 'payment_method',
                         { name: 'total', type: 'float' }, { name: 'total_paid', type: 'float' }, { name: 'balance', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/orders.php', extraParams: { task: 'listOrders', status: 'open' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No open orders — everything is paid. 🎉',
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">Unpaid & partially-paid orders</b>' }, '->',
                { xtype: 'textfield', reference: 'searchOpen', emptyText: 'Search bill # / customer…', width: 230,
                  listeners: { change: { fn: 'onSearchOpen', buffer: 300 } } },
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' }
            ],
            columns: [
                { text: 'Bill #', dataIndex: 'bill_number', width: 90 },
                { text: 'Customer', dataIndex: 'customer_name', flex: 1 },
                { text: 'Served By', dataIndex: 'servedBy', width: 110 },
                { text: 'Date', dataIndex: 'date', width: 150 },
                { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Paid', dataIndex: 'total_paid', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Balance', dataIndex: 'balance', width: 110, align: 'right',
                  renderer: function (v) { return '<b style="color:#DC2626">' + Ext.util.Format.number(v, '0,000.00') + '</b>'; } },
                { text: 'Status', dataIndex: 'paymentStatus', width: 90, renderer: function (v) {
                    var c = { unpaid: '#DC2626', partial: '#F59E0B', paid: '#14B8A6' }[v] || '#6B7280';
                    return '<span style="background:' + c + ';color:#fff;padding:2px 10px;border-radius:10px;font-size:11px;font-weight:700;">' + v + '</span>'; } },
                {
                    xtype: 'actioncolumn', width: 110, text: 'Actions',
                    items: [
                        { iconCls: 'x-fa fa-eye', tooltip: 'View items', handler: 'onViewItems' },
                        { iconCls: 'x-fa fa-print', tooltip: 'Print order', handler: 'onPrintOrder' },
                        { iconCls: 'x-fa fa-cash-register', tooltip: 'Receive payment', handler: 'onReceive' }
                    ]
                }
            ]
        },
        {
            title: 'All Bills', xtype: 'grid', reference: 'allGrid', cls: 'pos-grid',
            store: {
                fields: ['ID', 'bill_number', 'customer_name', 'servedBy', 'date', 'paymentStatus', 'payment_method',
                         { name: 'total', type: 'float' }, { name: 'total_paid', type: 'float' }, { name: 'balance', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/orders.php', extraParams: { task: 'listOrders', status: 'all' }, reader: { type: 'json' } },
                autoLoad: false
            },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">All bills (latest 300)</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' } ],
            columns: [
                { text: 'Bill #', dataIndex: 'bill_number', width: 90 },
                { text: 'Customer', dataIndex: 'customer_name', flex: 1 },
                { text: 'Served By', dataIndex: 'servedBy', width: 110 },
                { text: 'Date', dataIndex: 'date', width: 150 },
                { text: 'Method', dataIndex: 'payment_method', width: 90 },
                { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Paid', dataIndex: 'total_paid', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Status', dataIndex: 'paymentStatus', width: 90 },
                { xtype: 'actioncolumn', width: 80, items: [
                    { iconCls: 'x-fa fa-eye', tooltip: 'View items', handler: 'onViewItems' },
                    { iconCls: 'x-fa fa-print', tooltip: 'Print receipt', handler: 'onPrintOrder' }
                ] }
            ]
        },
        {
            title: '📱 M-Pesa Log', xtype: 'grid', reference: 'mpesaGrid', cls: 'pos-grid',
            store: {
                fields: ['id', 'transaction_id', 'mpesa_receipt_number', 'phone_number', 'transaction_date', 'status', 'result_code', 'result_desc',
                         { name: 'amount', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/orders.php', extraParams: { task: 'mpesaLog' }, reader: { type: 'json' } },
                autoLoad: false
            },
            emptyText: 'No M-Pesa transactions yet.',
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">M-Pesa Daraja messages (STK pushes & callbacks)</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' } ],
            columns: [
                { text: 'Checkout Request ID', dataIndex: 'transaction_id', flex: 1 },
                { text: 'M-Pesa Receipt', dataIndex: 'mpesa_receipt_number', width: 150 },
                { text: 'Phone', dataIndex: 'phone_number', width: 120 },
                { text: 'Amount', dataIndex: 'amount', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Status', dataIndex: 'status', width: 90, renderer: function (v) {
                    var c = { success: '#14B8A6', pending: '#F59E0B', failed: '#DC2626' }[v] || '#6B7280';
                    return '<span style="background:' + c + ';color:#fff;padding:2px 10px;border-radius:10px;font-size:11px;font-weight:700;">' + (v || '—') + '</span>'; } },
                { text: 'Daraja Message', dataIndex: 'result_desc', flex: 1 },
                { text: 'Date', dataIndex: 'transaction_date', width: 150 }
            ]
        }
    ]
});
