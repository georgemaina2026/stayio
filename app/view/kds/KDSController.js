Ext.define('Stayio.view.kds.KDSController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.kds',
    
    requires: ['Ext.data.identifier.Uuid'],
    
    eventSource: null,
    reconnectTimer: null,
    // In KDSController
initialize: function() {
    this.callParent();
    
    // Bump bar keyboard shortcuts
    Ext.getBody().on('keydown', function(e) {
        var focusedTicket = this.getFocusedTicket();
        if (!focusedTicket) return;
        
        switch(e.getKey()) {
            case Ext.event.Event.F1:  // START
                this.fireTicketAction(focusedTicket, 'start');
                break;
            case Ext.event.Event.F2:  // READY
                this.fireTicketAction(focusedTicket, 'ready');
                break;
            case Ext.event.Event.F3:  // BUMP
                this.fireTicketAction(focusedTicket, 'bump');
                break;
            case Ext.event.Event.UP:  // Navigate up
                this.focusPrevTicket();
                break;
            case Ext.event.Event.DOWN: // Navigate down
                this.focusNextTicket();
                break;
        }
    }, this);
},
    
    initEventSource: function() {
        var me = this,
            stationId = me.getViewModel().get('stationId'),
            url = '/api/kds/stream?station=' + stationId;
        
        me.connectSSE(url);
        
        // Clock updater
        Ext.TaskManager.start({
            run: function() {
                me.getViewModel().set('currentTime', 
                    Ext.Date.format(new Date(), 'H:i:s'));
            },
            interval: 1000
        });
        
        // Sound alert for new tickets
        me.newTicketSound = new Audio('/resources/sounds/kds-alert.mp3');
    },
    
    connectSSE: function(url) {
        var me = this;
        
        if (me.eventSource) {
            me.eventSource.close();
        }
        
        me.eventSource = new EventSource(url);
        
        me.eventSource.addEventListener('ticket-update', function(e) {
            var data = JSON.parse(e.data);
            me.processTicketUpdate(data);
        });
        
        me.eventSource.addEventListener('error', function() {
            console.warn('KDS SSE Error. Reconnecting...');
            me.eventSource.close();
            me.reconnectTimer = Ext.defer(function() {
                me.connectSSE(url);
            }, 5000);
        });
        
        me.eventSource.addEventListener('heartbeat', function() {
            // Connection alive
        });
    },
    
    processTicketUpdate: function(data) {
        var vm = this.getViewModel(),
            tickets = data.tickets;
        
        vm.set('stats', data.stats);
        
        // Distribute tickets into columns
        var newTickets = [], prepTickets = [], readyTickets = [];
        
        Ext.Array.each(tickets, function(ticket) {
            // Calculate elapsed class for CSS coloring
            var elapsed = ticket.elapsed_minutes;
            var warning = vm.get('stationWarningMinutes');
            var critical = vm.get('stationCriticalMinutes');
            
            ticket.elapsedClass = elapsed > critical ? 'critical' : 
                                  elapsed > warning ? 'warning' : 'normal';
            
            switch(ticket.status) {
                case 'NEW': newTickets.push(ticket); break;
                case 'PREPARING': prepTickets.push(ticket); break;
                case 'READY': readyTickets.push(ticket); break;
            }
        });
        
        // Update column stores
        this.lookupReference('newColumn').down('dataview').getStore().loadData(newTickets);
        this.lookupReference('prepColumn').down('dataview').getStore().loadData(prepTickets);
        this.lookupReference('readyColumn').down('dataview').getStore().loadData(readyTickets);
        
        // Play alert if new tickets arrived
        if (newTickets.length > vm.get('previousNewCount')) {
            this.newTicketSound.play().catch(function(){});
        }
        vm.set('previousNewCount', newTickets.length);
    },
    
    onTicketActionTap: function(dataview, index, target, record, e) {
        var me = this,
            ticketId = record.get('id'),
            btn = e.getTarget('.kds-btn');
        
        if (!btn) return;
        
        var action = '';
        if (btn.classList.contains('btn-start')) action = 'start';
        else if (btn.classList.contains('btn-ready')) action = 'ready';
        else if (btn.classList.contains('btn-bump')) action = 'bump';
        else if (btn.classList.contains('btn-recall')) action = 'recall';
        
        if (!action) return;
        
        // Visual feedback immediately
        btn.classList.add('pressed');
        
        Ext.Ajax.request({
            url: '/api/kds/tickets/' + ticketId + '/' + action,
            method: 'PUT',
            success: function(response) {
                // SSE will push update; no need to manually refresh
                Ext.toast('Ticket ' + action + 'ed');
            },
            failure: function(response) {
                Ext.Msg.alert('Error', 'Failed to update ticket');
                btn.classList.remove('pressed');
            }
        });
    },
    
    destroy: function() {
        if (this.eventSource) {
            this.eventSource.close();
        }
        if (this.reconnectTimer) {
            clearTimeout(this.reconnectTimer);
        }
        this.callParent();
    }
});