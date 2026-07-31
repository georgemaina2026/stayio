/**
 * Find an in-house guest to post a room charge against.
 *
 * Only reservations with status IN_HOUSE and an OPEN folio are returned — the
 * server filters, so a checked-out guest can never appear here.
 */
Ext.define('Stayio.view.pos.Modals.RoomLookupModal', {
    extend: 'Ext.Dialog',
    xtype: 'pos-roomlookupmodal',

    title: 'Charge to Room',
    cls: 'stayio-pos-roomlookup',

    modal: true,
    closable: true,
    width: 620,
    height: 560,

    config: {
        /**
         * @cfg {Number} amount Amount that will be posted to the chosen folio.
         */
        amount: 0
    },

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    items: [
        {
            xtype: 'searchfield',
            itemId: 'search',
            placeholder: 'Room number or guest name…',
            margin: 12
        },
        {
            xtype: 'list',
            itemId: 'results',
            flex: 1,
            mode: 'SINGLE',
            emptyText: '<div class="stayio-pos-empty">No in-house guest matches</div>',
            itemTpl: [
                '<div class="stayio-pos-guest">',
                    '<div class="stayio-pos-guest-room">{room_number}</div>',
                    '<div class="stayio-pos-guest-name">{guest_name}</div>',
                    '<div class="stayio-pos-guest-folio">Folio {folio_no} &middot; Bal {balance}</div>',
                '</div>'
            ],
            store: {
                fields: [
                    'reservation_id', 'folio_id', 'folio_no',
                    'room_number', 'guest_name', 'balance', 'credit_limit'
                ],
                remoteFilter: true,
                proxy: {
                    type: 'ajax',
                    url: 'api/fb/inhouse.php',
                    reader: { type: 'json', rootProperty: 'data' }
                }
            }
        },
        {
            xtype: 'container',
            itemId: 'signature',
            cls: 'stayio-pos-signature',
            padding: 12,
            layout: { type: 'vbox', align: 'stretch' },
            items: [
                { xtype: 'checkboxfield', itemId: 'guestPresent', label: 'Guest signed the docket' },
                { xtype: 'textfield',     itemId: 'roomKeyRef',   label: 'Key / ID checked' }
            ]
        }
    ],

    buttons: [
        { text: 'Cancel', itemId: 'cancel' },
        { text: 'Post to Folio', itemId: 'postCharge', ui: 'confirm', disabled: true }
    ]

    /**
     * @event roomselected
     * @param {Stayio.view.pos.Modals.RoomLookupModal} this
     * @param {Ext.data.Model} folio
     */
});
