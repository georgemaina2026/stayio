Ext.define('Stayio.view.nightaudit.NightAuditPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'night-audit-panel',
    
    controller: 'nightaudit',
    viewModel: 'nightaudit',
    
    layout: 'vbox',
    cls: 'night-audit-panel',
    
    items: [{
        xtype: 'container',
        layout: 'hbox',
        items: [{
            xtype: 'component',
            cls: 'business-date',
            bind: { html: 'Business Date: <b>{businessDate}</b>' }
        }, {
            xtype: 'button',
            text: 'Run Night Audit',
            scale: 'large',
            ui: 'action',
            handler: 'onRunAudit',
            bind: { disabled: '{isRunning}' }
        }]
    }, {
        xtype: 'container',
        layout: 'hbox',
        defaults: { xtype: 'panel', flex: 1, margin: 10, bodyPadding: 15 },
        items: [{
            title: 'Pre-Flight Checks',
            items: [{
                xtype: 'list',
                bind: '{preCheckResults}',
                itemTpl: [
                    '<div class="check-item {status}">',
                    '   <span class="check-icon">{status === "PASS" ? "✓" : "✗"}</span>',
                    '   <span class="check-name">{name}</span>',
                    '   <span class="check-detail">{detail}</span>',
                    '</div>'
                ]
            }]
        }, {
            title: 'Posting Summary',
            items: [{
                xtype: 'component',
                bind: {
                    html: '<div class="stat-big">{roomCharges.posted}</div>' +
                          '<div class="stat-label">Room Charges Posted</div>' +
                          '<div class="stat-big">${roomCharges.revenue}</div>' +
                          '<div class="stat-label">Room Revenue</div>'
                }
            }]
        }]
    }, {
        xtype: 'grid',
        title: 'Audit History',
        flex: 1,
        bind: '{auditHistory}',
        columns: [
            { text: 'Run Date', dataIndex: 'run_date', width: 150, formatter: 'date("Y-m-d H:i")' },
            { text: 'Business Date', dataIndex: 'business_date', width: 120 },
            { text: 'Run By', dataIndex: 'runner_name', width: 150 },
            { text: 'Status', dataIndex: 'status', width: 100, renderer: function(v) {
                return v === 'COMPLETED' ? '<span style="color:green">✓</span> Completed' : '<span style="color:red">✗</span> Failed';
            }},
            { text: 'Details', dataIndex: 'results_json', flex: 1, renderer: function(v) {
                var data = JSON.parse(v);
                return 'Rooms: ' + (data.room_charges?.posted || 0) + ', No-shows: ' + (data.no_shows || 0);
            }}
        ]
    }],
    
    onRunAudit: function() {
        var me = this;
        Ext.Msg.confirm('Confirm', 'Run night audit for ' + me.getViewModel().get('businessDate') + '?', function(btn) {
            if (btn !== 'yes') return;
            
            me.mask('Running Night Audit...');
            me.getViewModel().set('isRunning', true);
            
            Ext.Ajax.request({
                url: '/api/night-audit/run',
                method: 'POST',
                timeout: 120000,
                success: function(response) {
                    var result = Ext.decode(response.responseText);
                    Ext.Msg.alert('Success', 'Night audit completed. Revenue: $' + result.room_charges.revenue);
                    me.getViewModel().getStore('auditHistory').reload();
                },
                failure: function(response) {
                    Ext.Msg.alert('Error', Ext.decode(response.responseText).error);
                },
                callback: function() {
                    me.unmask();
                    me.getViewModel().set('isRunning', false);
                }
            });
        });
    }
});