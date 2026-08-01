/** Suppliers list (suppliers table). */
Ext.define('ProtechPos.store.Suppliers', {
    extend: 'Ext.data.Store',
    alias: 'store.suppliers',
    fields: ['supplierno', 'supplier', 'mobile', 'telephone', 'email', 'supptype',
             'paymentterms', 'city', 'country', 'salesPerson',
             { name: 'currBalance', type: 'float' }],
    autoLoad: false,
    proxy: {
        type: 'ajax',
        url: 'pos/api/purchases.php',
        extraParams: { task: 'getSuppliers' },
        reader: { type: 'json' }
    }
});
