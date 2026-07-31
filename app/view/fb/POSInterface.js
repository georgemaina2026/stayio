Ext.define('Stayio.view.fb.POSInterface', {
    extend: 'Ext.panel.Panel',
    xtype: 'posinterface',

    requires: ['Stayio.util.Formatters'],

    title: 'Point of Sale',
    layout: 'border',
    cls: 'stayio-pos',

    items: [{
        // Menu categories + items, touch-sized tiles
        region: 'center',
        xtype: 'panel',
        itemId: 'menuArea',
        layout: 'border',
        items: [{
            region: 'north',
            xtype: 'segmentedbutton',
            itemId: 'categories',
            height: 44,
            allowToggle: true,
            items: []
        }, {
            region: 'center',
            xtype: 'dataview',
            itemId: 'menuItems',
            scrollable: true,
            itemSelector: '.stayio-pos-tile',
            store: {
                model: 'Stayio.model.MenuItem',
                proxy: { type: 'ajax', url: 'api/fb/menu.php', reader: { type: 'json', rootProperty: 'data' } }
            },
            tpl: [
                '<tpl for=".">',
                    '<div class="stayio-pos-tile<tpl if="!available"> stayio-pos-unavailable</tpl>" data-itemid="{menu_item_id}">',
                        '<div class="stayio-pos-name">{name}</div>',
                        '<div class="stayio-pos-price">{price}</div>',
                    '</div>',
                '</tpl>'
            ]
        }]
    }, {
        // Current order / check
        region: 'east',
        xtype: 'grid',
        itemId: 'orderLines',
        title: 'Current Order',
        width: 380,
        split: true,
        store: {
            fields: ['line_id', 'menu_item_id', 'name', 'qty', 'price', 'amount', 'notes'],
            data: []
        },
        columns: [
            { text: 'Item', dataIndex: 'name', flex: 1 },
            { text: 'Qty',  dataIndex: 'qty',  width: 60, align: 'center' },
            { text: 'Amount', dataIndex: 'amount', width: 100, align: 'right',
              renderer: Stayio.util.Formatters.money }
        ],
        tbar: [
            { xtype: 'textfield', itemId: 'tableNo', emptyText: 'Table', width: 90 },
            { xtype: 'numberfield', itemId: 'covers', emptyText: 'Covers', width: 90, minValue: 1 },
            '->',
            { text: 'Void Line', itemId: 'voidLine', disabled: true }
        ],
        bbar: [
            { xtype: 'displayfield', itemId: 'orderTotal', fieldLabel: 'Total', labelWidth: 50, flex: 1 }
        ],
        buttons: [
            { text: 'Send to Kitchen', itemId: 'sendOrder' },
            { text: 'Room Charge',     itemId: 'roomCharge' },
            { text: 'Settle',          itemId: 'settle' }
        ]
    }]
});
