/** Product categories (care_tz_itemscat) for filters and the product form. */
Ext.define('ProtechPos.store.Categories', {
    extend: 'Ext.data.Store',
    alias: 'store.categories',
    fields: ['ID', 'CatName'],
    autoLoad: true,
    proxy: {
        type: 'ajax',
        url: 'pos/api/products.php',
        extraParams: { task: 'getItemsCategory' },
        reader: { type: 'json' }
    }
});
