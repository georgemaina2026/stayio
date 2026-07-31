Ext.define('Stayio.view.pos.PaymentModal', {
    extend: 'Ext.Dialog',
    xtype: 'pos-paymentmodal',
    
    title: 'Payment',
    width: 600,
    height: 500,
    
    layout: {
        type: 'hbox',
        align: 'stretch'
    },
    
    items: [{
        // Left: Payment methods
        xtype: 'container',
        flex: 1,
        layout: 'vbox',
        defaults: {
            xtype: 'button',
            flex: 1,
            margin: 8,
            ui: 'large'
        },
        items: [
            { text: 'Cash', iconCls: 'x-fa fa-money-bill', handler: 'onPayCash' },
            { text: 'Card', iconCls: 'x-fa fa-credit-card', handler: 'onPayCard' },
            { text: 'Mobile Money', iconCls: 'x-fa fa-mobile-alt', handler: 'onPayMobile' },
            { text: 'Split Payment', iconCls: 'x-fa fa-columns', handler: 'onSplitPay' }
        ]
    }, {
        // Right: Summary & change calculator
        xtype: 'container',
        flex: 1,
        layout: 'vbox',
        items: [{
            xtype: 'component',
            cls: 'payment-total',
            bind: { html: 'Total: <b>${total:number("0.00")}</b>' }
        }, {
            xtype: 'numberfield',
            label: 'Amount Tendered',
            bind: '{amountTendered}',
            listeners: {
                change: 'calculateChange'
            }
        }, {
            xtype: 'component',
            cls: 'payment-change',
            bind: { html: 'Change: <b>${change:number("0.00")}</b>' }
        }]
    }]
});