Ext.define('Stayio.store.MenuCategories', {
    extend: 'Ext.data.Store',
    alias: 'store.menucategories',

    model: 'Stayio.model.MenuCategory',

    remoteFilter: false,
    autoLoad: true,

    proxy: {
        type: 'ajax',
        url: 'api/fb/categories.php',
        reader: { type: 'json', rootProperty: 'data' }
    },

    sorters: [{ property: 'sort_order', direction: 'ASC' }]
});
