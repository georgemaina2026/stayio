Ext.define('Stayio.view.pos.POSModel', {
    extend: 'Ext.app.ViewModel',
    alias: 'viewmodel.pos',
    
    data: {
        selectedOutletId: 1,
        selectedCategoryId: null,
        currentOrder: null,        // Order record
        numpadValue: '1',
        amountTendered: 0
    },
    
    formulas: {
        subtotal: function(get) {
            var order = get('currentOrder');
            return order ? order.get('subtotal') : 0;
        },
        taxAmount: function(get) {
            return get('subtotal') * 0.10;  // Configurable
        },
        total: function(get) {
            return get('subtotal') + get('taxAmount');
        },
        change: function(get) {
            var tendered = parseFloat(get('amountTendered')) || 0;
            return Math.max(0, tendered - get('total'));
        }
    },
    
    stores: {
        menuItems: {
            type: 'menuitems',
            filters: [{
                property: 'category_id',
                value: '{selectedCategoryId}'
            }]
        },
        ticketLines: {
            type: 'fborderitems',
            filters: [{
                property: 'order_id',
                value: '{currentOrder.id}'
            }]
        }
    }
});