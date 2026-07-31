/**
 * Room inventory.
 *
 * Rewritten. The version this replaces was a BufferedStore pointed at
 * 'api/rooms/list.php' — a URL that does not exist — with remoteSort and
 * remoteFilter enabled against an API that implements neither, and a sorter on
 * a 'floor' field the model does not have. It could not have loaded.
 *
 * Buffering is also the wrong shape here. It requires the server to support
 * range requests, and a guest house of this size returns its whole inventory in
 * one small response; sorting and filtering client-side keeps the grid instant
 * and the API simple. Revisit only if a property exceeds a few thousand keys.
 */
Ext.define('Stayio.store.Rooms', {
    extend: 'Ext.data.Store',
    alias: 'store.rooms',

    model: 'Stayio.model.Room',

    autoLoad: false,

    proxy: {
        type: 'ajax',
        url: '/api/rooms',
        reader: {
            type: 'json',
            rootProperty: 'data',
            totalProperty: 'total',
            successProperty: 'success',
            messageProperty: 'error'
        }
    },

    remoteSort: false,
    remoteFilter: false,

    sorters: [
        { property: 'floor_number', direction: 'ASC' },
        { property: 'room_number', direction: 'ASC' }
    ],

    /**
     * Status tile counts, read from the X-Room-Stats response header.
     *
     * Returned with the rows rather than fetched separately so the grid and its
     * summary can never disagree about the same moment.
     */
    statusCounts: null,

    listeners: {
        load: function (store, records, successful, operation) {
            var response = operation.getResponse(),
                header;

            if (!successful || !response) {
                return;
            }

            header = response.getResponseHeader
                ? response.getResponseHeader('X-Room-Stats')
                : null;

            if (header) {
                store.statusCounts = Ext.decode(header, true);
                store.fireEvent('statscounted', store, store.statusCounts);
            }
        }
    }
});
