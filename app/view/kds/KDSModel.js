Ext.define('Stayio.view.kds.KDSModel', {
    extend: 'Ext.app.ViewModel',
    alias: 'viewmodel.kds',
    
    data: {
        stationId: 1,  // Passed via URL param or config
        stationName: 'Hot Kitchen',
        stationWarningMinutes: 20,
        stationCriticalMinutes: 30,
        currentTime: '',
        stats: {
            total_active: 0,
            new_count: 0,
            prep_count: 0,
            ready_count: 0,
            avg_prep_time: 0
        },
        previousNewCount: 0
    },
    
    formulas: {
        ticketColumns: function(get) {
            return [{
                xtype: 'kds-ticketcolumn',
                reference: 'newColumn',
                columnStatus: 'NEW',
                title: 'New Orders',
                color: '#c62828'
            }, {
                xtype: 'kds-ticketcolumn',
                reference: 'prepColumn',
                columnStatus: 'PREPARING',
                title: 'In Progress',
                color: '#f9a825'
            }, {
                xtype: 'kds-ticketcolumn',
                reference: 'readyColumn',
                columnStatus: 'READY',
                title: 'Ready / Expo',
                color: '#2e7d32'
            }];
        }
    }
});