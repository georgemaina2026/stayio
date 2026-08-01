/** Units of measure (care_unit_measurement). */
Ext.define('ProtechPos.store.Units', {
    extend: 'Ext.data.Store',
    alias: 'store.units',
    fields: ['ID', 'Name'],
    autoLoad: true,
    proxy: {
        type: 'ajax',
        url: 'pos/api/products.php',
        extraParams: { task: 'getUnitsofMeasure' },
        reader: { type: 'json', rootProperty: 'unitsMeasure' }
    }
});
