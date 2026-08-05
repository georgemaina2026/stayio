/**
 * Stock control — property-wide.
 *
 * Promoted out of the POS workspace onto the main menu. The POS still sells
 * against its own bar and restaurant catalogue in `protech_pos`; this is the
 * hotel's own holding — linen, amenities, cleaning supplies, minibar par,
 * kitchen stores — which housekeeping already writes to when it posts a minibar
 * charge. Keeping both stock tabs would have left two ledgers to reconcile.
 */
Ext.define('Stayio.view.inventory.StockGrid', {
    extend: 'Ext.tab.Panel',
    xtype: 'inventory-main',

    requires: [
        'Stayio.view.inventory.StockGridController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'inventory-main',

    deferredRender: true,

    initComponent: function () {
        // Per instance: Ext consumes toolbar configs in place, so a class-level
        // array is shared and breaks the second instance.
        this.items = [
            this.buildLevelsTab(),
            this.buildMovementsTab()
        ];

        this.callParent(arguments);
    },

    buildLevelsTab: function () {
        return {
            title: 'Stock on Hand',
            xtype: 'grid',
            itemId: 'levelsGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'item_id', 'sku', 'name', 'uom_consumption', 'reorder_level',
                         'reorder_qty', 'avg_cost', 'sale_price', 'category_name',
                         'location_id', 'location_name', 'location_type',
                         'qty_on_hand', 'qty_reserved', 'qty_available',
                         'value_at_cost', 'last_counted', 'stock_state'],
                data: []
            },
            viewConfig: {
                stripeRows: true,
                getRowClass: function (record) {
                    // 3 = nothing left, 2 = at or below reorder level.
                    var state = Number(record.get('stock_state'));

                    return state === 3 ? 'stayio-row-critical'
                        : (state === 2 ? 'stayio-row-warning' : '');
                }
            },
            columns: [
                { text: 'SKU', dataIndex: 'sku', width: 120 },
                { text: 'Item', dataIndex: 'name', flex: 1, minWidth: 190 },
                { text: 'Category', dataIndex: 'category_name', width: 135 },
                { text: 'Location', dataIndex: 'location_name', width: 130 },
                { text: 'On hand', dataIndex: 'qty_on_hand', width: 90, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderQty' },
                { text: 'Reserved', dataIndex: 'qty_reserved', width: 90, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderReserved' },
                { text: 'Reorder at', dataIndex: 'reorder_level', width: 95, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderQty' },
                { text: 'UoM', dataIndex: 'uom_consumption', width: 70 },
                { text: 'Value', dataIndex: 'value_at_cost', width: 110, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Counted', dataIndex: 'last_counted', width: 100, align: 'center',
                  renderer: 'renderCounted' }
            ],
            tbar: [
                { text: 'Receive', iconCls: 'x-fa fa-truck-loading',
                  cls: 'stayio-btn-primary', handler: 'onReceive' },
                { text: 'Issue', iconCls: 'x-fa fa-box-open', handler: 'onIssue' },
                { text: 'Transfer', iconCls: 'x-fa fa-right-left', handler: 'onTransfer' },
                '-',
                { text: 'Adjust count', iconCls: 'x-fa fa-scale-balanced',
                  itemId: 'adjustBtn', disabled: true, handler: 'onAdjust' },
                { text: 'Waste', iconCls: 'x-fa fa-trash-can',
                  itemId: 'wasteBtn', disabled: true, handler: 'onWaste' },
                '-',
                { text: 'History', iconCls: 'x-fa fa-clock-rotate-left',
                  itemId: 'historyBtn', disabled: true, handler: 'onItemHistory' },
                '->',
                { xtype: 'combobox', itemId: 'locationFilter', width: 165,
                  emptyText: 'All locations', editable: false, queryMode: 'local',
                  displayField: 'name', valueField: 'id',
                  store: { fields: ['id', 'name'], data: [] },
                  listeners: { change: 'onFilterChange' } },
                { xtype: 'checkbox', itemId: 'lowOnly', boxLabel: 'Low stock only',
                  listeners: { change: 'onFilterChange' } },
                { xtype: 'textfield', itemId: 'searchField', emptyText: 'Search…', width: 160,
                  listeners: { change: { fn: 'onFilterChange', buffer: 300 } } },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
            ],
            bbar: [{ xtype: 'tbtext', itemId: 'stockSummary', html: '&nbsp;' }]
        };
    },

    buildMovementsTab: function () {
        return {
            title: 'Movements',
            xtype: 'grid',
            itemId: 'movementsGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'created_at', 'movement_type', 'item_name', 'sku',
                         'qty', 'uom_consumption', 'unit_cost', 'from_location',
                         'to_location', 'reference_type', 'reference_id', 'notes',
                         'created_by_name'],
                data: []
            },
            columns: [
                { text: 'When', dataIndex: 'created_at', width: 150 },
                { text: 'Type', dataIndex: 'movement_type', width: 115, align: 'center',
                  renderer: 'renderMovementType' },
                { text: 'Item', dataIndex: 'item_name', flex: 1, minWidth: 180 },
                { text: 'Qty', dataIndex: 'qty', width: 80, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderQty' },
                { text: 'From', dataIndex: 'from_location', width: 125,
                  renderer: 'renderLocation' },
                { text: 'To', dataIndex: 'to_location', width: 125,
                  renderer: 'renderLocation' },
                { text: 'Source', dataIndex: 'reference_type', width: 110,
                  renderer: 'renderReference' },
                { text: 'By', dataIndex: 'created_by_name', width: 145 },
                { text: 'Note', dataIndex: 'notes', flex: 1, minWidth: 150,
                  renderer: Ext.String.htmlEncode }
            ],
            tbar: [
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'Append-only. Every change to a stock level is recorded here.' },
                '->',
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshMovements' }
            ]
        };
    }
});
