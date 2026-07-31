Ext.define('Stayio.view.kds.KDSViewport', {
    extend: 'Ext.Container',
    xtype: 'kds-viewport',
    
    requires: [
        'Stayio.view.kds.StationHeader',
        'Stayio.view.kds.TicketColumn',
        'Stayio.view.kds.KDSController',
        'Stayio.view.kds.KDSModel'
    ],
    
    controller: 'kds',
    viewModel: 'kds',
    
    layout: 'vbox',
    cls: 'kds-viewport',
    
    items: [{
        xtype: 'kds-stationheader',
        height: 80,
        docked: 'top'
    }, {
        xtype: 'container',
        flex: 1,
        layout: {
            type: 'hbox',
            align: 'stretch'
        },
        bind: {
            items: '{ticketColumns}'
        }
    }],
    
    initialize: function() {
        this.callParent();
        this.getController().initEventSource();
    }
});