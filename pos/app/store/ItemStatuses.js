/** Item statuses (care_ke_itemstatus). */
Ext.define('ProtechPos.store.ItemStatuses', {
    extend: 'Ext.data.Store',
    alias: 'store.itemstatuses',
    fields: ['ID', 'Description'],
    autoLoad: true,
    proxy: {
        type: 'ajax',
        url: 'pos/api/products.php',
        extraParams: { task: 'getItemStatus' },
        reader: { type: 'json', rootProperty: 'itemStatus' }
    }
});
