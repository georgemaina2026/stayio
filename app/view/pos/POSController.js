// In POS Controller
Ext.define('Stayio.view.pos.POSController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.pos',
    
    // LocalStorage queue for offline orders
    offlineQueue: [],
    
    onMenuItemTap: function(view, index, target, record) {
        if (!navigator.onLine) {
            // Queue locally
            this.offlineQueue.push({
                action: 'addItem',
                menuItemId: record.get('id'),
                timestamp: new Date()
            });
            Ext.toast('Item queued (offline)');
            return;
        }
        this.addItemToOrder(record);
    },
    
    // Sync when back online
    onConnectionRestore: function() {
        var me = this;
        if (me.offlineQueue.length > 0) {
            Ext.Ajax.request({
                url: '/api/fb/orders/bulk-sync',
                method: 'POST',
                jsonData: { actions: me.offlineQueue },
                success: function() {
                    me.offlineQueue = [];
                    Ext.toast('Offline orders synced');
                }
            });
        }
    }
});