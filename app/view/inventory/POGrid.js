Ext.define('Stayio.view.inventory.POGrid', {
    extend: 'Ext.grid.Panel',
    xtype: 'pogrid',

    requires: ['Stayio.util.Formatters'],

    title: 'Purchase Orders',

    store: {
        fields: [
            'po_id', 'po_no', 'supplier_id', 'supplier',
            { name: 'po_date', type: 'date', dateFormat: 'Y-m-d' },
            { name: 'expected_date', type: 'date', dateFormat: 'Y-m-d' },
            'status', 'total', 'received_pct', 'raised_by'
        ],
        remoteSort: true,
        pageSize: 50,
        proxy: {
            type: 'ajax',
            url: 'api/inventory/purchaseorders.php',
            reader: { type: 'json', rootProperty: 'data', totalProperty: 'total' }
        }
    },

    columns: [
        { text: 'PO No',     dataIndex: 'po_no',    width: 130 },
        { text: 'Supplier',  dataIndex: 'supplier', flex: 1 },
        { text: 'Date',      dataIndex: 'po_date',  width: 110, xtype: 'datecolumn', format: 'd/m/Y' },
        { text: 'Expected',  dataIndex: 'expected_date', width: 110, xtype: 'datecolumn', format: 'd/m/Y' },
        { text: 'Status',    dataIndex: 'status',   width: 120 },
        { text: 'Received',  dataIndex: 'received_pct', width: 110, xtype: 'widgetcolumn',
          widget: { xtype: 'progressbarwidget', textTpl: '{percent:number("0")}%' } },
        { text: 'Total',     dataIndex: 'total',    width: 130, align: 'right',
          renderer: Stayio.util.Formatters.money },
        { text: 'Raised By', dataIndex: 'raised_by', width: 140 }
    ],

    tbar: [
        { text: 'New PO',  itemId: 'newPo',   iconCls: 'x-fa fa-plus' },
        { text: 'Approve', itemId: 'approvePo', disabled: true },
        { text: 'Receive', itemId: 'receivePo', disabled: true },
        '-',
        { text: 'Print',   itemId: 'printPo',  disabled: true },
        '->',
        { xtype: 'combobox', itemId: 'statusFilter', emptyText: 'All statuses', width: 160,
          queryMode: 'local',
          store: ['DRAFT', 'PENDING_APPROVAL', 'APPROVED', 'PART_RECEIVED', 'RECEIVED', 'CANCELLED'] }
    ],

    bbar: { xtype: 'pagingtoolbar', displayInfo: true }
});
