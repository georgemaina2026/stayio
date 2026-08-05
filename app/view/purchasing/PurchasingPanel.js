/**
 * Purchasing and suppliers — property-wide.
 *
 * Moved out of the POS, where it only covered bar and restaurant stock. A hotel
 * also buys linen, amenities, cleaning supplies and maintenance parts, none of
 * which belongs to a till.
 *
 * Receiving here does three things at once: records the delivered quantity,
 * moves the stock, and posts the payable to the general ledger. Doing any one
 * without the others leaves the books, the stock count and the supplier's
 * statement disagreeing with each other.
 */
Ext.define('Stayio.view.purchasing.PurchasingPanel', {
    extend: 'Ext.tab.Panel',
    xtype: 'purchasing-panel',

    requires: [
        'Stayio.view.purchasing.PurchasingController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'purchasing',

    deferredRender: true,

    initComponent: function () {
        this.items = [this.buildOrdersTab(), this.buildSuppliersTab()];

        this.callParent(arguments);
    },

    buildOrdersTab: function () {
        return {
            title: 'Purchase Orders',
            xtype: 'grid',
            itemId: 'poGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'po_number', 'vendor_id', 'vendor_name', 'location_name',
                         'status', 'subtotal', 'tax_total', 'total', 'expected_delivery',
                         'notes', 'created_by_name', 'line_count', 'outstanding_lines',
                         'created_at'],
                data: []
            },
            viewConfig: {
                stripeRows: true,
                getRowClass: function (record) {
                    if (record.get('status') === 'PARTIAL') {
                        return 'stayio-row-warning';
                    }

                    // An order past its promised delivery and still outstanding.
                    var due = record.get('expected_delivery');

                    if (due && Number(record.get('outstanding_lines')) > 0
                        && due < Ext.Date.format(new Date(), 'Y-m-d')
                        && ['SENT', 'PARTIAL'].indexOf(record.get('status')) !== -1) {
                        return 'stayio-row-critical';
                    }

                    return '';
                }
            },
            columns: [
                { text: 'Order', dataIndex: 'po_number', width: 120 },
                { text: 'Supplier', dataIndex: 'vendor_name', flex: 1, minWidth: 180 },
                { text: 'Deliver to', dataIndex: 'location_name', width: 130 },
                { text: 'Expected', dataIndex: 'expected_delivery', width: 110, align: 'center',
                  renderer: 'renderExpected' },
                { text: 'Lines', dataIndex: 'line_count', width: 90, align: 'center',
                  renderer: 'renderLines' },
                { text: 'Net', dataIndex: 'subtotal', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Total', dataIndex: 'total', width: 140, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderStrong' },
                { text: 'Status', dataIndex: 'status', width: 115, align: 'center',
                  renderer: 'renderStatus' }
            ],
            tbar: [
                { text: 'New order', iconCls: 'x-fa fa-cart-plus',
                  cls: 'stayio-btn-primary', handler: 'onNewOrder' },
                { text: 'View', iconCls: 'x-fa fa-magnifying-glass',
                  itemId: 'viewPoBtn', disabled: true, handler: 'onViewOrder' },
                '-',
                { text: 'Send to supplier', iconCls: 'x-fa fa-paper-plane',
                  itemId: 'sendPoBtn', disabled: true, handler: 'onSendOrder' },
                { text: 'Receive goods', iconCls: 'x-fa fa-truck-loading',
                  itemId: 'receivePoBtn', disabled: true, handler: 'onReceiveOrder' },
                '->',
                { xtype: 'combobox', itemId: 'poStatusFilter', width: 160,
                  emptyText: 'All statuses', editable: false, queryMode: 'local',
                  displayField: 'label', valueField: 'value',
                  store: { fields: ['value', 'label'], data: [
                      { value: '', label: 'All statuses' },
                      { value: 'DRAFT', label: 'Draft' },
                      { value: 'SENT', label: 'Sent' },
                      { value: 'PARTIAL', label: 'Part received' },
                      { value: 'RECEIVED', label: 'Received' },
                      { value: 'CLOSED', label: 'Closed' }
                  ] },
                  listeners: { change: 'onPoFilterChange' } },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshOrders' }
            ],
            bbar: [{ xtype: 'tbtext', itemId: 'poSummary', html: '&nbsp;' }]
        };
    },

    buildSuppliersTab: function () {
        return {
            title: 'Suppliers',
            xtype: 'grid',
            itemId: 'vendorGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'name', 'contact_person', 'phone', 'email', 'address',
                         'payment_terms', 'kra_pin', 'order_count', 'total_purchased',
                         'on_order'],
                data: []
            },
            columns: [
                { text: 'Supplier', dataIndex: 'name', flex: 1, minWidth: 190 },
                { text: 'Contact', dataIndex: 'contact_person', width: 150 },
                { text: 'Phone', dataIndex: 'phone', width: 145 },
                { text: 'Email', dataIndex: 'email', width: 190,
                  renderer: Ext.String.htmlEncode },
                { text: 'Terms', dataIndex: 'payment_terms', width: 100 },
                { text: 'KRA PIN', dataIndex: 'kra_pin', width: 120 },
                { text: 'Orders', dataIndex: 'order_count', width: 80, align: 'center' },
                { text: 'On order', dataIndex: 'on_order', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderOnOrder' },
                { text: 'Purchased', dataIndex: 'total_purchased', width: 140, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' }
            ],
            tbar: [
                { text: 'New supplier', iconCls: 'x-fa fa-plus',
                  cls: 'stayio-btn-primary', handler: 'onNewVendor' },
                { text: 'Edit', iconCls: 'x-fa fa-pen',
                  itemId: 'editVendorBtn', disabled: true, handler: 'onEditVendor' },
                '->',
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshVendors' }
            ]
        };
    }
});
