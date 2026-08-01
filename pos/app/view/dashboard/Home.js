/**
 * Protech POS — Home dashboard (the landing module).
 * All-in-one dashlets: sales KPIs, pay-mode split, projections, 14-day trend,
 * sales by staff, top items, stock position + low stock, credit outstanding.
 * Data comes from api/dashboard.php in a single call.
 */
Ext.define('ProtechPos.view.dashboard.Home', {
    extend: 'Ext.panel.Panel',
    xtype: 'poshome',

    requires: ['ProtechPos.view.dashboard.HomeController'],
    controller: 'poshome',

    bodyCls: 'pos-shell',
    scrollable: true,
    layout: 'fit',

    tbar: {
        cls: 'pos-catalog-bar',
        items: [
            { xtype: 'component', html: '<b style="font-size:16px;color:#1F2937;">🏠 Home — Business Overview</b>' },
            '->',
            { xtype: 'component', reference: 'stamp', style: 'color:#9AA1AE;font-size:12px;margin-right:10px;' },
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
