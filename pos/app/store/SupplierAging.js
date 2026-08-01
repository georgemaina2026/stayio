/** Supplier (AP) aging (account_supptrans). */
Ext.define('ProtechPos.store.SupplierAging', {
    extend: 'Ext.data.Store',
    alias: 'store.supplieraging',
    fields: ['ID', 'supplierno', 'supplier', 'transDate', 'duedate',
             { name: 'debit', type: 'float' }, { name: '_30', type: 'float' },
             { name: '_60', type: 'float' }, { name: '_90', type: 'float' },
             { name: 'Above90', type: 'float' }],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getAgingSuppliers' },
        reader: { type: 'json' }
    }
});
