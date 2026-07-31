/**
 * The POS working area: menu browser on the left, ticket on the right.
 * The 5:4 flex split keeps the ticket readable on a 10" terminal.
 */
Ext.define('Stayio.view.pos.MainContainer', {
    extend: 'Ext.Container',
    xtype: 'pos-maincontainer',

    requires: [
        'Stayio.view.pos.MenuBrowser',
        'Stayio.view.pos.TicketPanel'
    ],

    cls: 'stayio-pos-main',

    layout: {
        type: 'hbox',
        align: 'stretch'
    },

    flex: 1,

    items: [
        { xtype: 'pos-menubrowser', flex: 5 },
        { xtype: 'pos-ticketpanel', flex: 4 }
    ]
});
