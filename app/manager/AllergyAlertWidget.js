Ext.define('Stayio.view.manager.AllergyAlertWidget', {
    extend: 'Ext.dashboard.Part',
    xtype: 'manager-allergy-widget',
    
    viewTemplate: {
        layout: 'fit',
        title: '⚠️ Allergy Alerts',
        header: {
            style: { background: '#d32f2f', color: '#fff' }
        },
        items: [{
            xtype: 'list',
            store: {
                type: 'allergyalerts',
                autoLoad: true,
                autoSync: true
            },
            itemTpl: [
                '<div class="manager-alert-item {alert_status}">',
                '   <div class="alert-header">',
                '       <span class="alert-severity severity-{severity}">{severity}</span>',
                '       <span class="alert-time">{created_at:date("H:i")}</span>',
                '   </div>',
                '   <div class="alert-body">',
                '       <b>Table {table_number}</b> — {detected_keyword}<br>',
                '       <span class="alert-note">{special_instructions}</span>',
                '   </div>',
                '   <tpl if="alert_status === \'ACTIVE\'">',
                '       <div class="alert-actions">',
                '           <button class="btn-ack">Acknowledge</button>',
                '       </div>',
                '   </tpl>',
                '</div>'
            ],
            listeners: {
                itemtap: 'onManagerAcknowledge'
            }
        }]
    }
});