/**
 * Protech POS — Inventory / Stock Levels module.
 * Shows stock on hand per location with low-stock highlighting.
 */
Ext.define('ProtechPos.view.inventory.StockLevels', {
    extend: 'Ext.grid.Panel',
    xtype: 'stocklevels',

    requires: [
        'ProtechPos.view.inventory.StockLevelsController',
        'ProtechPos.store.StockLevels'
    ],
    controller: 'stocklevels',

    cls: 'pos-grid',
    store: { type: 'stocklevels' },
    emptyText: 'No stock records.',

    tbar: [
        { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">📦 Stock Levels</b>' },
        '->',
        {
            xtype: 'textfield', reference: 'search', emptyText: 'Search item / store…', width: 260,
            triggers: { clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' } },
            listeners: { change: { fn: 'onFilter', buffer: 250 } }
        },
        { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' }
    ],

    viewConfig: {
        getRowClass: function (rec) {
            var q = rec.get('Quantity'), r = rec.get('ReorderLevel');
            if (q <= 0) return 'pos-row-out';
            if (r > 0 && q <= r) return 'pos-row-low';
            return '';
        }
    },

    columns: [
        { text: 'Code', dataIndex: 'PartCode', width: 90 },
        { text: 'Item', dataIndex: 'Item_Description', flex: 1 },
        { text: 'Store', dataIndex: 'Store', width: 120 },
        { text: 'Category', dataIndex: 'Category', width: 120 },
        { text: 'Reorder', dataIndex: 'ReorderLevel', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000') },
        { text: 'On Hand', dataIndex: 'Quantity', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000') }
    ]
});
