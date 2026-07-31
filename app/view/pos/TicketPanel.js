/**
 * The open check: header, lines, totals, actions.
 */
Ext.define('Stayio.view.pos.TicketPanel', {
    extend: 'Ext.Container',
    xtype: 'pos-ticketpanel',

    requires: [
        'Stayio.view.pos.TicketList',
        'Stayio.view.pos.TicketSummary',
        'Stayio.view.pos.ActionBar'
    ],

    cls: 'stayio-pos-ticket',

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    flex: 4,

    items: [
        {
            xtype: 'container',
            itemId: 'ticketHeader',
            cls: 'stayio-pos-ticket-header',
            layout: { type: 'hbox', align: 'center' },
            padding: 8,
            items: [
                {
                    xtype: 'textfield',
                    itemId: 'tableNo',
                    placeholder: 'Table',
                    width: 100
                },
                {
                    xtype: 'numberfield',
                    itemId: 'covers',
                    placeholder: 'Covers',
                    width: 100,
                    minValue: 1,
                    margin: '0 0 0 8'
                },
                { xtype: 'component', flex: 1 },
                {
                    xtype: 'component',
                    itemId: 'orderNo',
                    cls: 'stayio-pos-orderno',
                    bind: { html: '#{order.order_no}' }
                }
            ]
        },
        { xtype: 'pos-ticketlist', flex: 1 },
        { xtype: 'pos-ticketsummary' },
        { xtype: 'pos-actionbar' }
    ]
});
