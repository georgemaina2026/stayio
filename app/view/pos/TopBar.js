/**
 * Outlet / shift / cashier context plus the global POS actions.
 */
Ext.define('Stayio.view.pos.TopBar', {
    extend: 'Ext.Toolbar',
    xtype: 'pos-topbar',

    cls: 'stayio-pos-topbar',
    docked: 'top',
    height: 56,

    items: [
        {
            xtype: 'component',
            cls: 'stayio-pos-brand',
            html: 'Stayio POS'
        },
        {
            xtype: 'selectfield',
            itemId: 'outletSelect',
            width: 200,
            placeholder: 'Outlet',
            displayField: 'name',
            valueField: 'outlet_id',
            store: {
                fields: ['outlet_id', 'name'],
                proxy: {
                    type: 'ajax',
                    url: 'api/fb/outlets.php',
                    reader: { type: 'json', rootProperty: 'data' }
                },
                autoLoad: true
            }
        },
        {
            xtype: 'component',
            itemId: 'shiftLabel',
            cls: 'stayio-pos-shift',
            bind: { html: 'Shift: {shift.label}' }
        },
        '->',
        {
            xtype: 'component',
            itemId: 'clock',
            cls: 'stayio-pos-clock'
        },
        {
            xtype: 'button',
            itemId: 'openOrders',
            text: 'Open Orders',
            iconCls: 'x-fa fa-list',
            ui: 'action'
        },
        {
            xtype: 'button',
            itemId: 'cashierLabel',
            iconCls: 'x-fa fa-user',
            bind: { text: '{cashier.name}' },
            menu: [
                { text: 'Cash Drawer',  itemId: 'cashDrawer' },
                { text: 'X Report',     itemId: 'xReport' },
                { text: 'Z Report',     itemId: 'zReport' },
                { xtype: 'menuseparator' },
                { text: 'Lock Screen',  itemId: 'lockScreen' },
                { text: 'Close Shift',  itemId: 'closeShift' }
            ]
        }
    ]
});
