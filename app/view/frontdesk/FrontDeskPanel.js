/**
 * Front desk — the day sheet.
 *
 * Arrivals, departures and in-house for the business date, with the actions a
 * clerk actually performs: check in, check out, open the folio.
 *
 * Everything comes from a single GET /api/frontdesk/summary. Fetching the three
 * lists separately would let them disagree about the same moment, which for
 * arrivals and in-house is exactly the kind of inconsistency that has someone
 * walking to a room that was just filled.
 */
Ext.define('Stayio.view.frontdesk.FrontDeskPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'frontdeskpanel',

    requires: [
        'Stayio.view.frontdesk.FrontDeskController',
        'Stayio.util.Formatters',
        'Ext.tab.Panel',
        'Ext.grid.Panel'
    ],

    controller: 'frontdesk',

    layout: 'border',

    items: [{
        // Summary tiles across the top.
        xtype: 'container',
        region: 'north',
        itemId: 'statsBar',
        cls: 'stayio-statbar',
        padding: '10 12',
        html: '<span class="stayio-muted">Loading…</span>'
    }, {
        xtype: 'tabpanel',
        region: 'center',
        itemId: 'deskTabs',

        items: [{
            title: 'Arrivals',
            itemId: 'arrivalsTab',
            xtype: 'grid',
            cls: 'stayio-grid-header',
            store: { fields: [], data: [] },
            columns: [
                { text: 'Reservation', dataIndex: 'reservation_code', width: 130 },
                { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 160, renderer: 'renderGuest' },
                { text: 'Rooms', dataIndex: 'room_numbers', width: 110, renderer: 'renderRooms' },
                { text: 'Nights', dataIndex: 'nights', width: 70, align: 'center' },
                { text: 'Pax', dataIndex: 'num_adults', width: 55, align: 'center' },
                { text: 'Source', dataIndex: 'booking_source', width: 90, renderer: 'renderHumanised' },
                { text: 'Total', dataIndex: 'total_amount', width: 110, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Status', dataIndex: 'status', width: 110, align: 'center', renderer: 'renderStatus' }
            ],
            tbar: [
                { text: 'Check In', iconCls: 'x-fa fa-right-to-bracket',
                  cls: 'stayio-btn-primary', itemId: 'checkInBtn', disabled: true, handler: 'onCheckIn' },
                { text: 'Assign Room', iconCls: 'x-fa fa-key',
                  itemId: 'assignBtn', disabled: true, handler: 'onAssignRoom' },
                '-',
                { text: 'Cancel Booking', iconCls: 'x-fa fa-ban',
                  itemId: 'cancelBtn', disabled: true, handler: 'onCancel' }
            ]
        }, {
            title: 'Departures',
            itemId: 'departuresTab',
            xtype: 'grid',
            cls: 'stayio-grid-header',
            store: { fields: [], data: [] },
            columns: [
                { text: 'Reservation', dataIndex: 'reservation_code', width: 130 },
                { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 160, renderer: 'renderGuest' },
                { text: 'Rooms', dataIndex: 'room_numbers', width: 110, renderer: 'renderRooms' },
                { text: 'Balance', dataIndex: 'folio_balance', width: 120, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderBalance' },
                { text: 'Status', dataIndex: 'status', width: 110, align: 'center', renderer: 'renderStatus' }
            ],
            tbar: [
                { text: 'Check Out', iconCls: 'x-fa fa-right-from-bracket',
                  cls: 'stayio-btn-primary', itemId: 'checkOutBtn', disabled: true, handler: 'onCheckOut' },
                { text: 'Open Folio', iconCls: 'x-fa fa-file-invoice',
                  itemId: 'folioBtn2', disabled: true, handler: 'onOpenFolio' }
            ]
        }, {
            title: 'In House',
            itemId: 'inHouseTab',
            xtype: 'grid',
            cls: 'stayio-grid-header',
            store: { fields: [], data: [] },
            columns: [
                { text: 'Room', dataIndex: 'room_numbers', width: 90, renderer: 'renderRooms' },
                { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 160, renderer: 'renderGuest' },
                { text: 'Reservation', dataIndex: 'reservation_code', width: 130 },
                { text: 'Arrived', dataIndex: 'check_in', width: 105, align: 'center' },
                { text: 'Departs', dataIndex: 'check_out', width: 105, align: 'center' },
                { text: 'Balance', dataIndex: 'folio_balance', width: 120, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderBalance' }
            ],
            tbar: [
                { text: 'Open Folio', iconCls: 'x-fa fa-file-invoice',
                  cls: 'stayio-btn-primary', itemId: 'folioBtn', disabled: true, handler: 'onOpenFolio' },
                { text: 'Check Out', iconCls: 'x-fa fa-right-from-bracket',
                  itemId: 'checkOutBtn2', disabled: true, handler: 'onCheckOut' }
            ]
        }]
    }],

    dockedItems: [{
        xtype: 'toolbar',
        dock: 'top',
        items: [
            { xtype: 'component', itemId: 'dateLabel', cls: 'stayio-section-title', html: 'Front Desk' },
            '->',
            { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', handler: 'onRefresh' }
        ]
    }]
});
