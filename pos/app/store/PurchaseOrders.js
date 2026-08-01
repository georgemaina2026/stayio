/** Purchase orders list (purchorders + aggregated details). */
Ext.define('ProtechPos.store.PurchaseOrders', {
    extend: 'Ext.data.Store',
    alias: 'store.purchaseorders',
    fields: ['orderno', 'supplierno', 'supplier', 'orderDate', 'deliverydate', 'status',
             'paymentterms', 'initiator',
             { name: 'total', type: 'float' },
             { name: 'received_qty', type: 'float' },
             { name: 'ordered_qty', type: 'float' }],
    autoLoad: false,
    proxy: {
        type: 'ajax',
        url: 'pos/api/purchases.php',
        extraParams: { task: 'getPurchaseOrders' },
        reader: { type: 'json' }
    }
});
