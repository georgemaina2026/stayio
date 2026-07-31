/**
 * Reusable touch numeric keypad. Owns no display of its own — it maintains a
 * buffer and fires `change` so the host (QuantityPad, PaymentModal) can render
 * the value however it likes.
 */
Ext.define('Stayio.view.pos.Components.NumPad', {
    extend: 'Ext.Container',
    xtype: 'pos-numpad',

    cls: 'stayio-pos-numpad',

    config: {
        /**
         * @cfg {Boolean} allowDecimal Show the decimal point key.
         */
        allowDecimal: true,

        /**
         * @cfg {String} value Current buffer.
         */
        value: ''
    },

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    /**
     * @event change
     * @param {Stayio.view.pos.Components.NumPad} this
     * @param {String} value
     */

    initialize: function () {
        var me = this,
            rows = [
                ['7', '8', '9'],
                ['4', '5', '6'],
                ['1', '2', '3'],
                [me.getAllowDecimal() ? '.' : '00', '0', 'DEL']
            ];

        me.callParent();

        me.add(rows.map(function (keys) {
            return {
                xtype: 'container',
                flex: 1,
                layout: { type: 'hbox', align: 'stretch' },
                defaults: { xtype: 'button', flex: 1, margin: 2, cls: 'stayio-pos-key' },
                items: keys.map(function (key) {
                    return {
                        text: key === 'DEL' ? '&larr;' : key,
                        keyValue: key,
                        handler: 'onKeyTap',
                        scope: me
                    };
                })
            };
        }));
    },

    onKeyTap: function (btn) {
        var key = btn.keyValue,
            value = this.getValue() || '';

        if (key === 'DEL') {
            value = value.slice(0, -1);
        } else if (key === '.') {
            // One decimal point only.
            if (value.indexOf('.') === -1) {
                value += value.length ? '.' : '0.';
            }
        } else {
            value += key;
        }

        this.setValue(value);
    },

    updateValue: function (value) {
        this.fireEvent('change', this, value);
    },

    /**
     * Clear the buffer without firing a spurious keypress.
     */
    reset: function () {
        this.setValue('');
    },

    /**
     * @return {Number} Buffer as a number, 0 when empty.
     */
    getNumericValue: function () {
        return parseFloat(this.getValue()) || 0;
    }
});
