// KDSView.js
Ext.define('Stayio.view.kds.KDSView', {
    extend: 'Ext.dataview.DataView',
    xtype: 'kds-view',
    
    layout: {
        type: 'hbox',
        wrap: true
    },
    
    itemTpl: [
        '<div class="kds-ticket {status}">',
        '   <div class="kds-header">',
        '       <span class="table">Table {table_number}</span>',
        '       <span class="time">{elapsed_minutes}m</span>',
        '   </div>',
        '   <div class="kds-items">',
        '       <tpl for="items">',
        '           <div class="kds-item {status}">{quantity}x {menu_item_name}</div>',
        '       </tpl>',
        '   </div>',
        '   <div class="kds-actions">',
        '       <tpl if="status == \'PREPARING\'">',
        '           <button class="btn-ready">READY</button>',
        '       </tpl>',
        '   </div>',
        '</div>'
    ],
    
    // Auto-refresh every 10 seconds
    initialize: function() {
        this.callParent();
        this.getStore().setAutoLoad(true);
        this.refreshTask = Ext.TaskManager.start({
            run: function() {
                this.getStore().load();
            },
            interval: 10000,
            scope: this
        });
    }
});