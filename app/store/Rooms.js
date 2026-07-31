Ext.define('Stayio.store.Rooms', {
    extend: 'Ext.data.BufferedStore',
    alias: 'store.rooms',

    model: 'Stayio.model.Room',

    // Remote, buffered — a full property can run to thousands of rooms and the
    // floor plan / grid only ever renders one viewport's worth at a time.
    remoteSort: true,
    remoteFilter: true,
    pageSize: 100,
    leadingBufferZone: 200,
    trailingBufferZone: 100,

    proxy: {
        type: 'ajax',
        url: 'api/rooms/list.php',
        reader: {
            type: 'json',
            rootProperty: 'data',
            totalProperty: 'total'
        }
    },

    sorters: [
        { property: 'floor',       direction: 'ASC' },
        { property: 'room_number', direction: 'ASC' }
    ]
});
