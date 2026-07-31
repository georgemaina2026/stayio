/**
 * Order lines. Swipe-left reveals void/discount so the action bar stays short.
 */
Ext.define('Stayio.view.pos.TicketList', {
    extend: 'Ext.dataview.List',
    xtype: 'pos-ticketlist',
    
    flex: 1,
    scrollable: true,
    emptyText: '<div class="ticket-empty">Tap items to start order</div>',
    
    itemTpl: [
        '<div class="ticket-line">',
        '   <div class="line-main">',
        '       <span class="qty">{quantity}x</span>',
        '       <span class="name">{menu_item_name}</span>',
        '       <span class="total">${line_total:number("0.00")}</span>',
        '   </div>',
        '   <tpl if="special_instructions">',
        '       <div class="line-modifiers">↳ {special_instructions}</div>',
        '   </tpl>',
        '</div>'
    ],
    
    itemCls: 'ticket-line-wrap',

    bind: {
        store: '{ticketLines}'
    },

    // Swipe actions for quick edit/delete
    plugins: {
        listswiper: {
            defaults: {
                ui: 'action'
            },
            right: [{
                iconCls: 'x-fa fa-edit',
                text: 'Edit',
                commit: 'onEditLine'
            }, {
                iconCls: 'x-fa fa-trash',
                text: 'Void',
                commit: 'onVoidLine',
                ui: 'decline'
            }]
        }
    },
    
    listeners: {
        itemtap: 'onTicketLineTap'  // Opens quantity/modifier modal
    }
});