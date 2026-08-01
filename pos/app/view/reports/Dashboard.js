/**
 * Protech POS — Sales Dashboard (the "Reports" module).
 * KPI cards + CSS charts (daily sales, payment mix, top products, cashiers)
 * driven by getPosFunctions.php?task=getSalesReport. No chart library needed.
 */
Ext.define('ProtechPos.view.reports.Dashboard', {
    extend: 'Ext.panel.Panel',
    xtype: 'salesdashboard',

    requires: ['ProtechPos.view.reports.DashboardController'],
    controller: 'salesdashboard',

    bodyCls: 'pos-shell',
    scrollable: true,
    layout: 'fit',

    tbar: {
        cls: 'pos-catalog-bar',
        items: [
            { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">📈 Sales Dashboard</b>' },
            '->',
            { xtype: 'datefield', reference: 'from', fieldLabel: 'From', labelWidth: 40, width: 180, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
            { xtype: 'datefield', reference: 'to', fieldLabel: 'To', labelWidth: 26, width: 165, format: 'Y-m-d', value: new Date() },
            { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefresh' }
        ]
    },

    items: [{
        xtype: 'component',
        reference: 'board',
        cls: 'pos-dash',
        html: '<div style="padding:40px;color:#6B7280;">Loading dashboard…</div>'
    }]
});
