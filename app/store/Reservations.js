Ext.define('Stayio.store.Reservations', {
    extend: 'Ext.data.Store',
    alias: 'store.reservations',

    model: 'Stayio.model.Reservation',

    remoteSort: true,
    remoteFilter: true,
    pageSize: 50,
    autoLoad: false,

    proxy: {
        type: 'ajax',
        api: {
            read:    'api/reservations/list.php',
            create:  'api/reservations/create.php',
            update:  'api/reservations/update.php',
            destroy: 'api/reservations/cancel.php'
        },
        reader: {
            type: 'json',
            rootProperty: 'data',
            totalProperty: 'total'
        },
        writer: {
            type: 'json',
            rootProperty: 'data',
            encode: true,
            writeAllFields: true
        }
    },

    sorters: [
        { property: 'arrival', direction: 'ASC' }
    ]
});
