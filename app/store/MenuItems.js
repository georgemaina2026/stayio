Ext.define('Stayio.store.MenuItems', {
    extend: 'Ext.data.Store',
    alias: 'store.menuitems',

    model: 'Stayio.model.MenuItem',

    // Filtering is local: the whole menu for an outlet is small enough to hold
    // in memory, and the POS must keep working through a network blip.
    remoteFilter: false,
    autoLoad: true,

    proxy: {
        type: 'ajax',
        url: 'api/fb/menu.php',
        reader: { type: 'json', rootProperty: 'data' }
    },

    sorters: [
        { property: 'sort_order', direction: 'ASC' },
        { property: 'name',       direction: 'ASC' }
    ]
});
