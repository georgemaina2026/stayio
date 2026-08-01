/** Stock on hand per location (care_ke_locstock joined to items). */
Ext.define('ProtechPos.store.StockLevels', {
    extend: 'Ext.data.Store',
    alias: 'store.stocklevels',
    fields: [
        'PartCode', 'Item_Description', 'Store', 'Category',
        { name: 'Quantity', type: 'float' },
        { name: 'ReorderLevel', type: 'float' },
        'ID'
    ],
    autoLoad: false,
    proxy: {
        type: 'ajax',
        url: 'pos/api/products.php',
        extraParams: { task: 'getStockLevels', start: 0, limit: 5000 },
        reader: { type: 'json' }
    }
});
