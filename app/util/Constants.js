Ext.define('Stayio.util.Constants', {
    singleton: true,
    alternateClassName: ['Stayio.Constants'],

    CURRENCY: 'KES',

    ROOM_STATUSES: [
        'VACANT_CLEAN',
        'VACANT_DIRTY',
        'OCCUPIED',
        'OUT_OF_ORDER',
        'BLOCKED'
    ],

    HOUSEKEEPING_STATUSES: [
        'CLEAN',
        'DIRTY',
        'INSPECTED',
        'IN_PROGRESS'
    ],

    RESERVATION_STATUSES: [
        'TENTATIVE',
        'CONFIRMED',
        'IN_HOUSE',
        'CHECKED_OUT',
        'CANCELLED',
        'NO_SHOW'
    ],

    FOLIO_STATUSES: ['OPEN', 'CLOSED', 'TRANSFERRED'],

    FB_ORDER_STATUSES: ['OPEN', 'SENT', 'SERVED', 'BILLED', 'PAID', 'VOID'],

    SETTLEMENT_METHODS: ['CASH', 'CARD', 'MPESA', 'ROOM_CHARGE', 'BANK', 'COMPLIMENTARY'],

    MOVEMENT_TYPES: [
        'GRN',            // goods received
        'ISSUE',          // store to outlet
        'TRANSFER',       // store to store
        'RETURN',
        'WASTAGE',
        'ADJUSTMENT',
        'OPENING_BALANCE'
    ],

    ITIMS_PAYLOAD_TYPES: ['ARRIVAL', 'DEPARTURE', 'AMENDMENT'],

    ITIMS_SYNC_STATUSES: ['PENDING', 'SENT', 'ACKNOWLEDGED', 'FAILED'],

    // Colour key rendered in the floor plan toolbar; the classes are defined in
    // the app stylesheet alongside .stayio-status-*.
    FLOORPLAN_LEGEND: [
        '<span class="stayio-legend stayio-status-vacant_clean">Vacant Clean</span>',
        '<span class="stayio-legend stayio-status-vacant_dirty">Vacant Dirty</span>',
        '<span class="stayio-legend stayio-status-occupied">Occupied</span>',
        '<span class="stayio-legend stayio-status-out_of_order">Out of Order</span>'
    ].join(' '),

    DATE_FORMAT: 'd/m/Y',
    DATETIME_FORMAT: 'd/m/Y H:i',
    API_DATE_FORMAT: 'Y-m-d',
    API_DATETIME_FORMAT: 'Y-m-d H:i:s'
});
