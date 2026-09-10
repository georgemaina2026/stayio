Ext.define('Stayio.util.Constants', {
    singleton: true,
    alternateClassName: ['Stayio.Constants'],

    /**
     * Shown in the login footer.
     *
     * Prefer Ext.manifest.version, which a production build fills in from
     * app.json, so a release cannot ship a stale number. Ext.manifest does
     * not exist in development, where the app boots through Ext.Loader
     * rather than the microloader, hence the literal fallback -- keep it in
     * step with app.json's version.
     */
    version: function () {
        var manifest = Ext.manifest || {};

        return (manifest.version || '1.0.0.0').replace(/\.0$/, '');
    },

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
