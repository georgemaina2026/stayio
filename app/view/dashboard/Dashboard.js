/**
 * Cross-module dashboard.
 *
 * Everything comes from one GET /api/dashboard. Assembling it server-side is
 * deliberate: a dozen parallel requests would each see a slightly different
 * moment, and an occupancy figure that disagrees with the room list beneath it
 * destroys confidence in the whole screen.
 *
 * Rendered as raw HTML with canvases rather than a tree of Ext components. The
 * layout is a responsive card grid, which CSS does natively and Ext's box
 * layouts fight; and a dashboard is read, not operated.
 */
Ext.define('Stayio.view.dashboard.Dashboard', {
    extend: 'Ext.panel.Panel',
    xtype: 'stayio-dashboard',

    requires: [
        'Stayio.view.dashboard.DashboardController',
        'Stayio.util.Formatters'
    ],

    controller: 'stayio-dashboard',

    scrollable: 'y',
    cls: 'dash-root',
    bodyPadding: 14,

    initComponent: function () {
        this.dockedItems = [{
            xtype: 'toolbar',
            dock: 'top',
            items: [
                { xtype: 'component', itemId: 'dashTitle', cls: 'stayio-section-title',
                  html: 'Dashboard' },
                '->',
                { xtype: 'component', itemId: 'dashUpdated', cls: 'stayio-muted', html: '' },
                {
                    /*
                     * The dark treatment applies to this screen only, so its
                     * switch belongs here rather than in the shell header —
                     * a control in the header would imply it themed the whole
                     * app. Shown in both states so the way back is always
                     * visible, not buried in a settings panel.
                     */
                    itemId: 'dashThemeToggle',
                    cls: 'dash-theme-toggle',
                    handler: 'onToggleDashTheme'
                },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
            ]
        }];

        // One host element; the controller paints into it.
        this.items = [{
            xtype: 'component',
            itemId: 'dashBody',
            html: '<div class="stayio-muted">Loading…</div>'
        }];

        this.callParent(arguments);
    }
});
