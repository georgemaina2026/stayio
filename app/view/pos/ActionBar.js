/**
 * Bottom action row. Touch-sized targets; destructive actions kept apart from
 * Send/Pay so they are not hit by accident.
 */
Ext.define('Stayio.view.pos.ActionBar', {
    extend: 'Ext.Toolbar',
    xtype: 'pos-actionbar',

    cls: 'stayio-pos-actionbar',
    docked: 'bottom',
    height: 72,

    defaults: {
        xtype: 'button',
        flex: 1,
        height: 56,
        margin: 4
    },

    layout: {
        type: 'hbox',
        align: 'stretch'
    },

    items: [
        { itemId: 'holdOrder',  text: 'Hold',     iconCls: 'x-fa fa-pause' },
        { itemId: 'discount',   text: 'Discount', iconCls: 'x-fa fa-percent' },
        { itemId: 'voidOrder',  text: 'Void',     iconCls: 'x-fa fa-ban', ui: 'decline' },
        { itemId: 'sendOrder',  text: 'Send',     iconCls: 'x-fa fa-cutlery', ui: 'action' },
        { itemId: 'roomCharge', text: 'Room',     iconCls: 'x-fa fa-bed' },
        { itemId: 'payOrder',   text: 'Pay',      iconCls: 'x-fa fa-money', ui: 'confirm' }
    ]
});
