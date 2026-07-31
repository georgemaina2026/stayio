Ext.define('Stayio.store.AvailableRooms', {
    extend: 'Ext.data.Store',
    alias: 'store.availablerooms',

    model: 'Stayio.model.Room',

    // Availability is always a function of a date range, so this store is never
    // auto-loaded — the caller sets arrival/departure then loads.
    autoLoad: false,
    remoteFilter: true,

    proxy: {
        type: 'ajax',
        url: 'api/rooms/available.php',
        reader: {
            type: 'json',
            rootProperty: 'data',
            totalProperty: 'total'
        }
    },

    /**
     * Load rooms free for the given stay dates.
     * @param {Date} arrival
     * @param {Date} departure
     * @param {Number} [roomTypeId]
     */
    loadForStay: function (arrival, departure, roomTypeId) {
        this.load({
            params: {
                arrival: Ext.Date.format(arrival, 'Y-m-d'),
                departure: Ext.Date.format(departure, 'Y-m-d'),
                room_type_id: roomTypeId || ''
            }
        });
    }
});
