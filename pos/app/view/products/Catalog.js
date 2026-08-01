/**
 * Protech POS — Products management module.
 * Browse/search the catalog, filter by category, add/edit/delete items.
 */
Ext.define('ProtechPos.view.products.Catalog', {
    extend: 'Ext.grid.Panel',
    xtype: 'productscatalog',

    requires: [
        'ProtechPos.view.products.CatalogController',
        'ProtechPos.store.ProductsAdmin',
        'ProtechPos.store.Categories'
    ],
    controller: 'productscatalog',

    cls: 'pos-grid',
    store: { type: 'productsadmin' },
    emptyText: 'No products.',

    tbar: [
        { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">🍔 Products</b>' },
        '->',
        {
            xtype: 'combobox', reference: 'catFilter', emptyText: 'All categories',
            store: { type: 'categories' }, valueField: 'CatName', displayField: 'CatName',
            queryMode: 'local', width: 220, editable: false, clearable: true,
            listeners: { change: 'onFilter', clear: 'onFilter' }
        },
        {
            xtype: 'textfield', reference: 'search', emptyText: 'Search…', width: 220,
            triggers: { clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' } },
            listeners: { change: { fn: 'onFilter', buffer: 250 } }
        },
        { xtype: 'button', text: 'Add Product', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onAdd' }
    ],

    columns: [
        { text: 'Code', dataIndex: 'partcode', width: 90 },
        { text: 'Description', dataIndex: 'item_description', flex: 1 },
        { text: 'Category', dataIndex: 'category', width: 150 },
        { text: 'Unit', dataIndex: 'unit_measure', width: 80 },
        { text: 'Buy', dataIndex: 'buying_price', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
        { text: 'Sell', dataIndex: 'selling_price', width: 90, align: 'right', renderer: function (v, m, r) {
            var p = (v && v > 0) ? v : r.get('unit_price');
            return Ext.util.Format.number(p, '0,000.00');
        } },
        { text: 'Stock', dataIndex: 'quantity', width: 80, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000') },
        {
            xtype: 'actioncolumn', width: 80, text: 'Edit',
            items: [
                { iconCls: 'x-fa fa-edit', tooltip: 'Edit', handler: 'onEdit' },
                { iconCls: 'x-fa fa-trash', tooltip: 'Delete', handler: 'onDelete' }
            ]
        }
    ]
});
