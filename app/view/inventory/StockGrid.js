Ext.define('Stayio.view.inventory.StockGrid', {
    extend: 'Ext.grid.Panel',
    xtype: 'stockgrid',

    requires: ['Stayio.util.Formatters'],

    title: 'Stock on Hand',

    store: {
        model: 'Stayio.model.InventoryItem',
        remoteSort: true,
        remoteFilter: true,
        pageSize: 100,
        proxy: {
            type: 'ajax',
            url: 'api/inventory/stock.php',
            reader: { type: 'json', rootProperty: 'data', totalProperty: 'total' }
        }
    },

    columns: [
        { text: 'Code',        dataIndex: 'item_code',   width: 120 },
        { text: 'Description', dataIndex: 'description', flex: 1 },
        { text: 'Category',    dataIndex: 'category',    width: 140 },
        { text: 'UoM',         dataIndex: 'uom',         width: 80 },
        { text: 'On Hand',     dataIndex: 'qty_on_hand', width: 100, align: 'right',
          renderer: 'renderQty' },
        { text: 'Reorder',     dataIndex: 'reorder_level', width: 100, align: 'right' },
        { text: 'Unit Cost',   dataIndex: 'unit_cost',   width: 110, align: 'right',
          renderer: Stayio.util.Formatters.money },
        { text: 'Value',       dataIndex: 'value',       width: 120, align: 'right',
          renderer: Stayio.util.Formatters.money }
    ],

    tbar: [
        { xtype: 'combobox', itemId: 'storeFilter', emptyText: 'All stores', width: 180,
          displayField: 'name', valueField: 'store_id', queryMode: 'local',
          store: { fields: ['store_id', 'name'], proxy: { type: 'ajax', url: 'api/inventory/stores.php' } } },
        { xtype: 'checkbox', itemId: 'belowReorder', boxLabel: 'Below reorder only', margin: '0 0 0 8' },
        '->',
        { text: 'Movement', itemId: 'newMovement', iconCls: 'x-fa fa-exchange' },
        { text: 'Export',   itemId: 'export',      iconCls: 'x-fa fa-download' }
    ],

    bbar: { xtype: 'pagingtoolbar', displayInfo: true },

    // Flag anything at or under its reorder level.
    renderQty: function (v, meta, rec) {
        if (rec.get('reorder_level') && v <= rec.get('reorder_level')) {
            meta.tdCls = 'stayio-below-reorder';
        }
        return Ext.util.Format.number(v, '0,000.00');
    }
});
