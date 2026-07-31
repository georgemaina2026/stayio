Ext.define('Stayio.view.pos.RoomLookupModal', {
    extend: 'Ext.Dialog',
    xtype: 'pos-roomlookup',
    
    title: 'Charge to Room',
    width: 500,
    height: 600,
    maximizable: false,
    closable: true,
    
    layout: 'vbox',
    
    items: [{
        xtype: 'searchfield',
        placeholder: 'Search room number or guest name...',
        listeners: {
            change: 'onRoomSearch'  // Debounced remote search
        }
    }, {
        xtype: 'list',
        flex: 1,
        itemTpl: [
            '<div class="room-result">',
            '   <div class="room-num">Room {room_number}</div>',
            '   <div class="guest-name">{guest_name}</div>',
            '   <div class="folio-balance">Balance: ${folio_balance}</div>',
            '</div>'
        ],
        bind: '{occupancyResults}',
        listeners: {
            select: 'onRoomSelected'
        }
    }]
});