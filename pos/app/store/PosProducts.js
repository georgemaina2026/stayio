/**
 * Catalog of sellable items for the POS till.
 * Reads care_tz_drugsandservices via getPosFunctions.php?task=getPosProducts.
 */
Ext.define('ProtechPos.store.PosProducts', {
    extend: 'Ext.data.Store',
    alias: 'store.posproducts',

    fields: [
        'partcode', 'item_description', 'item_full_description',
        'unit_measure', 'category', 'subCategory', 'imageUrl',
        { name: 'unit_price', type: 'float' },
        { name: 'selling_price', type: 'float' },
        { name: 'quantity', type: 'float' },   // stock on hand (care_ke_locstock)
        // Effective sell price: selling_price if set, else unit_price.
        {
            name: 'price', type: 'float',
            calculate: function (d) {
                return (d.selling_price && d.selling_price > 0) ? d.selling_price : d.unit_price;
            }
        }
    ],

    pageSize: 500,
    autoLoad: false,

    proxy: {
        type: 'ajax',
        url: 'pos/api/getPosFunctions.php',
        extraParams: { task: 'getPosProducts', start: 0, limit: 500 },
        reader: { type: 'json', rootProperty: 'data', totalProperty: 'total' }
    }
});
