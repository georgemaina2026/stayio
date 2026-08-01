/**
 * Full catalog for the Products management module (deduped, one row per item).
 */
Ext.define('ProtechPos.store.ProductsAdmin', {
    extend: 'Ext.data.Store',
    alias: 'store.productsadmin',

    fields: [
        'partcode', 'item_description', 'item_full_description', 'category', 'subCategory',
        'unit_measure', 'item_status', 'imageUrl', 'purchasing_class',
        { name: 'unit_price', type: 'float' },
        { name: 'selling_price', type: 'float' },
        { name: 'buying_price', type: 'float' },
        { name: 'vat', type: 'float' },
        { name: 'quantity', type: 'float' },
        { name: 'can_be_sold', type: 'int' },
        { name: 'can_be_purchased', type: 'int' }
    ],
    autoLoad: false,
    proxy: {
        type: 'ajax',
        url: 'pos/api/getPosFunctions.php',
        extraParams: { task: 'getPosProducts', start: 0, limit: 5000 },
        reader: { type: 'json', rootProperty: 'data', totalProperty: 'total' }
    }
});
