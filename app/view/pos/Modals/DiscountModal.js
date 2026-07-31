/**
 * Apply a discount to a single line or the whole ticket.
 *
 * Anything above the cashier's discount ceiling requires a supervisor PIN; the
 * controller decides when to reveal the override field.
 */
Ext.define('Stayio.view.pos.Modals.DiscountModal', {
    extend: 'Ext.Dialog',
    xtype: 'pos-discountmodal',

    title: 'Apply Discount',
    cls: 'stayio-pos-discount',

    modal: true,
    closable: true,
    width: 520,

    config: {
        /**
         * @cfg {String} scope 'LINE' or 'ORDER'.
         */
        scope: 'ORDER',

        /**
         * @cfg {Ext.data.Model} line Set when scope is 'LINE'.
         */
        line: null,

        /**
         * @cfg {Number} baseAmount Amount the discount is calculated against.
         */
        baseAmount: 0
    },

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    padding: 12,

    items: [
        {
            xtype: 'component',
            itemId: 'scopeLabel',
            cls: 'stayio-pos-discount-scope'
        },
        {
            xtype: 'segmentedbutton',
            itemId: 'discountMode',
            allowMultiple: false,
            margin: '8 0',
            defaults: { height: 44, flex: 1 },
            items: [
                { text: 'Percent', value: 'PERCENT', pressed: true },
                { text: 'Amount',  value: 'AMOUNT' }
            ]
        },
        {
            xtype: 'numberfield',
            itemId: 'discountValue',
            label: 'Value',
            labelWidth: 110,
            minValue: 0
        },
        {
            xtype: 'selectfield',
            itemId: 'discountReason',
            label: 'Reason',
            labelWidth: 110,
            placeholder: 'Select a reason',
            options: [
                { text: 'Staff Meal',        value: 'STAFF' },
                { text: 'Management Comp',   value: 'COMP' },
                { text: 'Service Recovery',  value: 'RECOVERY' },
                { text: 'Loyalty / Member',  value: 'LOYALTY' },
                { text: 'Promotion',         value: 'PROMO' }
            ]
        },
        {
            xtype: 'textfield',
            itemId: 'discountNote',
            label: 'Note',
            labelWidth: 110
        },
        {
            xtype: 'passwordfield',
            itemId: 'supervisorPin',
            label: 'Supervisor PIN',
            labelWidth: 110,
            hidden: true
        },
        {
            xtype: 'component',
            itemId: 'preview',
            cls: 'stayio-pos-discount-preview'
        }
    ],

    buttons: [
        { text: 'Cancel', itemId: 'cancel' },
        { text: 'Apply',  itemId: 'apply', ui: 'confirm' }
    ]

    /**
     * @event discountapplied
     * @param {Stayio.view.pos.Modals.DiscountModal} this
     * @param {Object} discount {mode, value, reason, note}
     */
});
