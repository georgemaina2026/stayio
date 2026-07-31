/**
 * Slide-up numeric keypad for setting a line quantity.
 *
 * Show with `setLine(record)`; the controller listens for the `quantityset`
 * event rather than reaching into the sheet.
 */
Ext.define('Stayio.view.pos.Modals.QuantityPad', {
    extend: 'Ext.Sheet',
    xtype: 'pos-quantitypad',

    requires: ['Stayio.view.pos.Components.NumPad'],

    cls: 'stayio-pos-quantitypad',

    side: 'bottom',
    height: 380,
    modal: true,
    hideOnMaskTap: true,
    swipeToDismiss: true,

    config: {
        /**
         * @cfg {Ext.data.Model} line The ticket line being edited.
         */
        line: null
    },

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    items: [
        {
            xtype: 'component',
            itemId: 'lineLabel',
            cls: 'stayio-pos-pad-label',
            padding: '12 16 4 16'
        },
        {
            xtype: 'component',
            itemId: 'display',
            cls: 'stayio-pos-pad-display',
            html: '0'
        },
        {
            xtype: 'pos-numpad',
            itemId: 'pad',
            flex: 1,
            allowDecimal: false
        },
        {
            xtype: 'toolbar',
            docked: 'bottom',
            defaults: { xtype: 'button', flex: 1, height: 52, margin: 4 },
            layout: { type: 'hbox', align: 'stretch' },
            items: [
                { itemId: 'cancel',  text: 'Cancel' },
                { itemId: 'confirm', text: 'Set Quantity', ui: 'confirm' }
            ]
        }
    ],

    /**
     * @event quantityset
     * @param {Stayio.view.pos.Modals.QuantityPad} this
     * @param {Ext.data.Model} line
     * @param {Number} quantity
     */

    updateLine: function (line) {
        if (!line || !this.rendered) {
            return;
        }

        this.down('#lineLabel').setHtml(line.get('name'));
        this.down('#display').setHtml(String(line.get('qty') || 0));
    }
});
