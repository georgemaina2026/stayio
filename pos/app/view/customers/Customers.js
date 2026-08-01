/**
 * Protech POS — Customer management (credit customers).
 * Customers pay on credit and are linked to the service person who serves them.
 */
Ext.define('ProtechPos.view.customers.Customers', {
    extend: 'Ext.grid.Panel',
    xtype: 'customerslist',

    requires: ['ProtechPos.view.customers.CustomersController'],
    controller: 'customerslist',

    cls: 'pos-grid',
    store: {
        fields: ['id', 'customer_name', 'phone', 'id_number', 'served_by', 'status', 'created_by', 'created_at',
                 { name: 'credit_limit', type: 'float' }, { name: 'outstanding', type: 'float' }],
        proxy: { type: 'ajax', url: 'pos/api/customers.php', extraParams: { task: 'getCustomers' }, reader: { type: 'json' } },
        autoLoad: false
    },
    emptyText: 'No customers yet.',

    tbar: [
        { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">🤝 Credit Customers</b>' },
        '->',
        {
            xtype: 'textfield', reference: 'search', emptyText: 'Search name / phone…', width: 230,
            triggers: { clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' } },
            listeners: { change: { fn: 'onFilter', buffer: 250 } }
        },
        { xtype: 'button', text: 'Add Customer', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onAdd' }
    ],

    columns: [
        { text: 'Customer', dataIndex: 'customer_name', flex: 1 },
        { text: 'Phone', dataIndex: 'phone', width: 130 },
        { text: 'ID No.', dataIndex: 'id_number', width: 110 },
        { text: 'Served By', dataIndex: 'served_by', width: 120,
          renderer: function (v) { return v ? '👤 ' + v : '—'; } },
        { text: 'Credit Limit', dataIndex: 'credit_limit', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
        { text: 'Outstanding', dataIndex: 'outstanding', width: 120, align: 'right',
          renderer: function (v, m, r) {
              var over = v > r.get('credit_limit') && r.get('credit_limit') > 0;
              return '<b style="color:' + (v > 0 ? (over ? '#DC2626' : '#F59E0B') : '#14B8A6') + '">' + Ext.util.Format.number(v, '0,000.00') + '</b>';
          } },
        {
            xtype: 'actioncolumn', width: 110, text: 'Actions',
            items: [
                { iconCls: 'x-fa fa-file-invoice', tooltip: 'Statement', handler: 'onStatement' },
                { iconCls: 'x-fa fa-edit', tooltip: 'Edit', handler: 'onEdit' },
                { iconCls: 'x-fa fa-trash', tooltip: 'Remove', handler: 'onDelete' }
            ]
        }
    ]
});
