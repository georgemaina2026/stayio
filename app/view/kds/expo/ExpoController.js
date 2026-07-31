Ext.define('Stayio.view.kds.expo.ExpoController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.kdsexpo',
    
    initExpoStream: function() {
        var me = this;
        
        // Expo uses same SSE endpoint but with station=EXPO or special flag
        var url = '/api/kds/expo-stream';
        
        me.eventSource = new EventSource(url);
        me.eventSource.addEventListener('expo-update', function(e) {
            var data = JSON.parse(e.data);
            me.processExpoData(data);
        });
        
        // Auto-refresh every 5 seconds as backup
        me.refreshTask = Ext.TaskManager.start({
            run: function() {
                if (me.eventSource.readyState !== 1) {
                    me.loadExpoData();
                }
            },
            interval: 5000,
            scope: me
        });
    },
    
    processExpoData: function(data) {
        var store = this.lookupReference('expoGrid').getStore();
        
        Ext.Array.each(data.tickets, function(ticket) {
            // Color-code by station
            var stationColors = {
                'HOT_KITCHEN': '#ef5350',
                'COLD_KITCHEN': '#42a5f5',
                'PASTRY': '#ab47bc',
                'BAR': '#ffca28'
            };
            
            Ext.Array.each(ticket.all_items, function(item) {
                item.stationColor = stationColors[item.station_code] || '#888';
            });
            
            // Elapsed class
            var elapsed = ticket.elapsed_minutes;
            ticket.elapsedClass = elapsed > 30 ? 'critical' : elapsed > 20 ? 'warning' : 'normal';
        });
        
        store.loadData(data.tickets);
        this.getViewModel().set('stats', data.stats);
    },
    
    onExpoTicketTap: function(view, index, target, record, e) {
        if (e.getTarget('.btn-serve')) {
            Ext.Msg.confirm('Serve Order', 'Mark entire order as served?', function(btn) {
                if (btn === 'yes') {
                    Ext.Ajax.request({
                        url: '/api/kds/expo/' + record.get('fb_order_id') + '/serve',
                        method: 'POST',
                        success: function() {
                            Ext.toast('Order served');
                        }
                    });
                }
            });
        }
    },
    
    onFilterChange: function(seg, btn, isPressed) {
        if (!isPressed) return;
        var store = this.lookupReference('expoGrid').getStore();
        var filter = btn.getFilter();
        
        store.clearFilter();
        if (filter === 'ready') {
            store.filterBy(function(rec) { return rec.get('is_complete'); });
        } else if (filter === 'waiting') {
            store.filterBy(function(rec) { return !rec.get('is_complete'); });
        }
    }
});