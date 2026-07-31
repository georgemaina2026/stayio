Ext.define('Stayio.view.kds.TicketColumn', {
    extend: 'Ext.Container',
    xtype: 'kds-ticketcolumn',
    
    config: {
        columnStatus: 'NEW',  // NEW | PREPARING | READY
        title: 'New Orders',
        color: '#c62828'
    },
    
    layout: 'vbox',
    flex: 1,
    margin: '0 5',
    cls: 'kds-column',
    
    items: [{
        xtype: 'component',
        cls: 'column-header',
        bind: {
            html: '<div class="col-title" style="border-color: {color}">{title}</div>' +
                  '<div class="col-count">{ticketCount} tickets</div>'
        }
    }, {
        xtype: 'dataview',
        reference: 'ticketList',
        flex: 1,
        scrollable: true,
        cls: 'ticket-dataview',
        
        itemTpl: [
            '<div class="kds-ticket-card status-{status} priority-{priority}">',
            '   <div class="ticket-header">',
            '       <span class="ticket-num">#{ticket_number}</span>',
            '       <span class="elapsed {elapsedClass}">{elapsed_minutes}m</span>',
            '   </div>',
            '   <div class="ticket-meta">',
            '       <tpl if="table_number">',
            '           <span class="meta-tag table">🪑 Table {table_number}</span>',
            '       </tpl>',
            '       <tpl if="room_number">',
            '           <span class="meta-tag room">🚪 Room {room_number}</span>',
            '       </tpl>',
            '       <span class="meta-tag server">👤 {server_name}</span>',
            '   </div>',
            '   <tpl if="priority !== \'NORMAL\'">',
            '       <div class="priority-badge priority-{priority}">{priority}</div>',
            '   </tpl>',
             '<tpl if="priority === \'ALLERGY\'">',
            '   <div class="allergy-banner">',
            '       ⚠️ ALLERGY ALERT — CHECK SPECIAL INSTRUCTIONS',
            '   </div>',
            '</tpl>',
            '   <div class="ticket-items">',
            '       <tpl for="items">',
            '           <div class="item-line status-{status}">',
            '               <span class="item-qty">{quantity}x</span>',
            '               <span class="item-name">{name}</span>',
            '               <tpl if="special_instructions">',
            '                   <div class="item-note">⚠️ {special_instructions}</div>',
            '               </tpl>',
            '           </div>',
            '       </tpl>',
            '   </div>',
            '   <div class="ticket-actions">',
            '       <tpl if="status == \'NEW\'">',
            '           <button class="kds-btn btn-start">▶ START</button>',
            '       </tpl>',
            '       <tpl if="status == \'PREPARING\'">',
            '           <button class="kds-btn btn-ready">✓ READY</button>',
            '       </tpl>',
            '       <tpl if="status == \'READY\'">',
            '           <button class="kds-btn btn-bump">⬆ BUMP</button>',
            '           <button class="kds-btn btn-recall">↩ RECALL</button>',
            '       </tpl>',
            '   </div>',
            '</div>'
        ],
        
        itemCls: 'kds-ticket-wrap',
        
        listeners: {
            itemtap: 'onTicketActionTap'
        }
    }],
    
    updateColumnStatus: function(status) {
        var titles = {
            'NEW': 'New Orders',
            'PREPARING': 'In Progress',
            'READY': 'Ready / Expo'
        };
        var colors = {
            'NEW': '#c62828',
            'PREPARING': '#f9a825',
            'READY': '#2e7d32'
        };
        this.setTitle(titles[status]);
        this.setColor(colors[status]);
    }
});