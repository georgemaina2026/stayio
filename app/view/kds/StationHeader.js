Ext.define('Stayio.view.kds.StationHeader', {
    extend: 'Ext.Container',
    xtype: 'kds-stationheader',
    
    layout: {
        type: 'hbox',
        align: 'center',
        pack: 'space-between'
    },
    
    padding: '0 20',
    cls: 'kds-header',
    
    items: [{
        xtype: 'component',
        cls: 'station-name',
        bind: { html: '{stationName}' }
    }, {
        xtype: 'container',
        layout: 'hbox',
        defaults: { xtype: 'component', cls: 'stat-box', margin: '0 10' },
        items: [{
            bind: { html: '<div class="stat-label">ACTIVE</div><div class="stat-value">{stats.total_active}</div>' }
        }, {
            bind: { html: '<div class="stat-label">NEW</div><div class="stat-value stat-new">{stats.new_count}</div>' }
        }, {
            bind: { html: '<div class="stat-label">PREP</div><div class="stat-value stat-prep">{stats.prep_count}</div>' }
        }, {
            bind: { html: '<div class="stat-label">READY</div><div class="stat-value stat-ready">{stats.ready_count}</div>' }
        }, {
            bind: { html: '<div class="stat-label">AVG TIME</div><div class="stat-value">{stats.avg_prep_time}m</div>' }
        }]
    }, {
        xtype: 'component',
        cls: 'clock',
        bind: { html: '{currentTime}' }
    }]
});