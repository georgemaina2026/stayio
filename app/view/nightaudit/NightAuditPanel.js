/**
 * Night audit — end of day.
 *
 * Deliberately a two-stage screen. The auditor sees what would block the close
 * and what the night's figures look like, and only then commits. Closing a
 * business date posts revenue to every in-house folio and cannot be undone
 * from the UI, so a single unguarded button would be the wrong shape.
 *
 * Rewritten: the previous version bound to a 'nightaudit' controller and
 * viewModel that were never written, so the panel could not be instantiated.
 */
Ext.define('Stayio.view.nightaudit.NightAuditPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'night-audit-panel',

    requires: [
        'Stayio.view.nightaudit.NightAuditController',
        'Stayio.util.Formatters'
    ],

    controller: 'nightaudit',

    layout: 'border',
    bodyPadding: 0,

    initComponent: function () {
        // Built per instance: Ext consumes toolbar configs in place, and a
        // class-level array is shared across every instance.
        this.dockedItems = [{
            xtype: 'toolbar',
            dock: 'top',
            items: [
                { xtype: 'component', itemId: 'auditTitle', cls: 'stayio-section-title',
                  html: 'Night Audit' },
                '->',
                { text: 'Re-check', iconCls: 'x-fa fa-list-check', handler: 'onPreflight' },
                { text: 'Close the day', itemId: 'runBtn', cls: 'stayio-btn-primary',
                  iconCls: 'x-fa fa-moon', disabled: true, handler: 'onRun' }
            ]
        }];

        this.items = [{
            region: 'north',
            xtype: 'container',
            itemId: 'preflightPanel',
            padding: 12,
            html: '<span class="stayio-muted">Running pre-flight checks…</span>'
        }, {
            region: 'center',
            xtype: 'container',
            itemId: 'snapshotPanel',
            scrollable: 'y',
            padding: 12
        }, {
            region: 'south',
            xtype: 'grid',
            itemId: 'historyGrid',
            title: 'Previous runs',
            height: 200,
            split: true,
            collapsible: true,
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'run_date', 'business_date', 'new_business_date',
                         'status', 'run_by_name', 'error_message'],
                data: []
            },
            columns: [
                { text: 'Run at', dataIndex: 'run_date', width: 150 },
                { text: 'Closed', dataIndex: 'business_date', width: 110 },
                { text: 'Opened', dataIndex: 'new_business_date', width: 110 },
                { text: 'By', dataIndex: 'run_by_name', flex: 1 },
                { text: 'Status', dataIndex: 'status', width: 110, align: 'center',
                  renderer: 'renderStatus' },
                { text: 'Error', dataIndex: 'error_message', flex: 2,
                  renderer: Ext.String.htmlEncode }
            ]
        }];

        this.callParent(arguments);
    }
});
