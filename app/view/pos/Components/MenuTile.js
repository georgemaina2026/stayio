/**
 * One menu item tile in the MenuGrid.
 */
Ext.define('Stayio.view.pos.Components.MenuTile', {
    extend: 'Ext.dataview.component.DataItem',
    xtype: 'pos-menutile',

    requires: ['Stayio.util.Formatters'],

    cls: 'stayio-pos-tile',

    width: 150,
    height: 110,

    layout: {
        type: 'vbox',
        align: 'stretch',
        pack: 'center'
    },

    items: [
        { xtype: 'component', itemId: 'name',  cls: 'stayio-pos-tile-name' },
        { xtype: 'component', itemId: 'price', cls: 'stayio-pos-tile-price' },
        { xtype: 'component', itemId: 'badge', cls: 'stayio-pos-tile-badge', hidden: true }
    ],

    updateRecord: function (record) {
        this.callParent(arguments);

        if (!record) {
            return;
        }

        var available = record.get('is_available');

        this.down('#name').setHtml(record.get('name'));
        this.down('#price').setHtml(Stayio.util.Formatters.money(record.get('price')));

        // 86'd items stay visible but unselectable — cashiers look for them.
        this.down('#badge').setHidden(available).setHtml('86');
        this.toggleCls('stayio-pos-tile-unavailable', !available);
    }
});
