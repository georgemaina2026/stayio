/**
 * Tender window. Supports split tenders — each accepted payment is appended to
 * the tenders list and the balance recalculates until it reaches zero.
 */
Ext.define('Stayio.view.pos.Modals.PaymentModal', {
    extend: 'Ext.Dialog',
    xtype: 'pos-paymentmodal',

    requires: ['Stayio.view.pos.Components.NumPad'],

    title: 'Payment',
    cls: 'stayio-pos-payment',

    modal: true,
    closable: true,
    width: 720,
    height: 620,

    config: {
        /**
         * @cfg {Number} amountDue Outstanding total for the ticket.
         */
        amountDue: 0
    },

    layout: {
        type: 'hbox',
        align: 'stretch'
    },

    items: [
        {
            xtype: 'container',
            flex: 1,
            layout: { type: 'vbox', align: 'stretch' },
            items: [
                {
                    xtype: 'container',
                    cls: 'stayio-pos-payment-totals',
                    padding: 12,
                    layout: { type: 'vbox', align: 'stretch' },
                    items: [
                        { xtype: 'component', itemId: 'due',      cls: 'stayio-pos-due' },
                        { xtype: 'component', itemId: 'tendered', cls: 'stayio-pos-tendered' },
                        { xtype: 'component', itemId: 'change',   cls: 'stayio-pos-change' }
                    ]
                },
                {
                    xtype: 'segmentedbutton',
                    itemId: 'tenderType',
                    allowMultiple: false,
                    margin: '0 12',
                    defaults: { height: 48 },
                    items: [
                        { text: 'Cash',  value: 'CASH', pressed: true },
                        { text: 'Card',  value: 'CARD' },
                        { text: 'M-Pesa', value: 'MPESA' },
                        { text: 'Room',  value: 'ROOM_CHARGE' }
                    ]
                },
                {
                    xtype: 'container',
                    itemId: 'quickCash',
                    cls: 'stayio-pos-quickcash',
                    layout: { type: 'hbox', align: 'stretch' },
                    padding: 12,
                    defaults: { xtype: 'button', flex: 1, height: 48, margin: 2 },
                    items: [
                        { text: 'Exact', itemId: 'exactAmount' },
                        { text: '500',   itemId: 'quick500' },
                        { text: '1000',  itemId: 'quick1000' },
                        { text: '5000',  itemId: 'quick5000' }
                    ]
                },
                {
                    xtype: 'list',
                    itemId: 'tenders',
                    flex: 1,
                    margin: '0 12 12 12',
                    emptyText: '<div class="stayio-pos-empty">No tenders yet</div>',
                    itemTpl: '<div class="stayio-pos-tender">{method} <span>{amount}</span></div>',
                    store: { fields: ['method', 'amount', 'reference'], data: [] }
                }
            ]
        },
        {
            xtype: 'pos-numpad',
            itemId: 'pad',
            width: 280,
            allowDecimal: true
        }
    ],

    buttons: [
        { text: 'Cancel',       itemId: 'cancel' },
        { text: 'Add Tender',   itemId: 'addTender' },
        { text: 'Complete',     itemId: 'complete', ui: 'confirm', disabled: true }
    ]

    /**
     * @event paymentcomplete
     * @param {Stayio.view.pos.Modals.PaymentModal} this
     * @param {Object[]} tenders
     */
});
