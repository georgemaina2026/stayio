Ext.define('Stayio.view.fb.KDSPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'kdspanel',

    title: 'Kitchen Display',
    cls: 'stayio-kds',
    scrollable: true,
    bodyPadding: 8,

    // Polling interval for new tickets (ms). The controller owns the task.
    config: {
        refreshInterval: 10000
    },

    tbar: [
        { xtype: 'combobox', itemId: 'stationFilter', emptyText: 'All stations', width: 160,
          queryMode: 'local', store: { fields: ['station'], data: [] } },
        '-',
        { xtype: 'button', itemId: 'toggleAutoRefresh', text: 'Auto Refresh', enableToggle: true, pressed: true },
        '->',
        { xtype: 'component', itemId: 'ticketCount' }
    ],

    items: [{
        xtype: 'dataview',
        itemId: 'tickets',
        itemSelector: '.stayio-kds-ticket',
        emptyText: '<div class="stayio-empty">No open tickets</div>',
        store: {
            fields: ['ticket_id', 'order_no', 'table_no', 'outlet', 'station', 'age_minutes', 'status', 'lines'],
            proxy: { type: 'ajax', url: 'api/fb/kds.php', reader: { type: 'json', rootProperty: 'data' } }
        },
        tpl: [
            '<tpl for=".">',
                '<div class="stayio-kds-ticket stayio-kds-{status:lowercase}" data-ticketid="{ticket_id}">',
                    '<div class="stayio-kds-head">#{order_no} &middot; Table {table_no} &middot; {age_minutes}m</div>',
                    '<ul class="stayio-kds-lines">',
                        '<tpl for="lines"><li>{qty} x {name}<tpl if="notes"> <em>({notes})</em></tpl></li></tpl>',
                    '</ul>',
                    '<div class="stayio-kds-actions">',
                        '<button class="stayio-kds-bump" data-ticketid="{ticket_id}">Bump</button>',
                    '</div>',
                '</div>',
            '</tpl>'
        ]
    }]
});
