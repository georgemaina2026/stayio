Ext.define('Stayio.view.kds.expo.ExpoViewport', {
    extend: 'Ext.Container',
    xtype: 'kds-expo',
    
    controller: 'kdsexpo',
    viewModel: 'kdsexpo',
    
    layout: 'vbox',
    cls: 'kds-expo-viewport',
    
    items: [{
        xtype: 'toolbar',
        docked: 'top',
        height: 70,
        cls: 'expo-header',
        items: [{
            xtype: 'component',
            html: '<div class="expo-title">EXPO STATION</div>',
            flex: 1
        }, {
            xtype: 'segmentedbutton',
            allowMultiple: false,
            items: [
                { text: 'All Active', pressed: true, filter: 'all' },
                { text: 'Ready', filter: 'ready' },
                { text: 'Waiting', filter: 'waiting' }
            ],
            listeners: {
                change: 'onFilterChange'
            }
        }, {
            xtype: 'component',
            bind: {
                html: '<div class="expo-stats">' +
                      'Ready: <b>{stats.ready_to_serve}</b> | ' +
                      'Active: <b>{stats.total_active}</b>' +
                      '</div>'
            }
        }]
    }, {
        xtype: 'dataview',
        reference: 'expoGrid',
        flex: 1,
        scrollable: true,
        cls: 'expo-dataview',
        
        itemTpl: [
            '<div class="expo-ticket {is_complete: "complete"}">',
            '   <div class="expo-ticket-header">',
            '       <span class="expo-ticket-num">Order #{fb_order_id}</span>',
            '       <span class="expo-timer {elapsedClass}">{elapsed_minutes}m</span>',
            '   </div>',
            '   <div class="expo-meta">',
            '       <span class="tag">🪑 Table {table_number}</span>',
            '       <span class="tag">👤 {server_name}</span>',
            '       <tpl if="priority !== \'NORMAL\'">',
            '           <span class="tag priority-{priority}">{priority}</span>',
            '       </tpl>',
            '   </div>',
            '   ',
            '   <div class="station-progress">',
            '       <div class="progress-bar" style="width: {progress_pct}%"></div>',
            '       <span class="progress-text">{ready_items}/{total_items} ready</span>',
            '   </div>',
            '   ',
            '   <div class="expo-items">',
            '       <tpl for="all_items">',
            '           <div class="expo-item station-{station_code} status-{item_status}">',
            '               <span class="item-station-dot" style="background: {stationColor}"></span>',
            '               <span class="item-qty">{qty}x</span>',
            '               <span class="item-name">{name}</span>',
            '               <span class="item-station">{station}</span>',
            '               <tpl if="instructions">',
            '                   <div class="item-note">⚠️ {instructions}</div>',
            '               </tpl>',
            '           </div>',
            '       </tpl>',
            '   </div>',
            '   ',
            '   <tpl if="is_complete">',
            '       <div class="expo-actions">',
            '           <button class="btn-serve">✓ MARK SERVED</button>',
            '       </div>',
            '   </tpl>',
            '</div>'
        ],
        
        itemCls: 'expo-ticket-wrap',
        
        listeners: {
            itemtap: 'onExpoTicketTap'
        }
    }],
    
    initialize: function() {
        this.callParent();
        this.getController().initExpoStream();
    }
});