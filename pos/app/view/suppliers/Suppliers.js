/**
 * Protech POS — Suppliers module. List, search, add/edit/delete vendors.
 */
Ext.define('ProtechPos.view.suppliers.Suppliers', {
    extend: 'Ext.grid.Panel',
    xtype: 'supplierslist',

    requires: [
        'ProtechPos.view.suppliers.SuppliersController',
        'ProtechPos.store.Suppliers'
    ],
    controller: 'supplierslist',

    cls: 'pos-grid',
    store: { type: 'suppliers' },
    emptyText: 'No suppliers.',

    tbar: [
        { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">🚚 Suppliers</b>' },
        '->',
        {
            xtype: 'textfield', reference: 'search', emptyText: 'Search suppliers…', width: 240,
            triggers: { clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' } },
            listeners: { change: { fn: 'onFilter', buffer: 250 } }
        },
        { xtype: 'button', text: 'Add Supplier', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onAdd' }
    ],

    columns: [
        { text: 'No.', dataIndex: 'supplierno', width: 90 },
        { text: 'Supplier', dataIndex: 'supplier', flex: 1 },
        { text: 'Mobile', dataIndex: 'mobile', width: 130 },
        { text: 'Email', dataIndex: 'email', width: 180 },
        { text: 'City', dataIndex: 'city', width: 110 },
        { text: 'Terms', dataIndex: 'paymentterms', width: 80, align: 'center' },
        { text: 'Balance', dataIndex: 'currBalance', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
        {
            xtype: 'actioncolumn', width: 80, text: 'Actions',
            items: [
                { iconCls: 'x-fa fa-edit', tooltip: 'Edit', handler: 'onEdit' },
                { iconCls: 'x-fa fa-trash', tooltip: 'Delete', handler: 'onDelete' }
            ]
        }
    ]
});
