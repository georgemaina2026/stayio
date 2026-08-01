/**
 * Point of Sale workspace — hosts the Protech POS subsystem inside Stayio.
 *
 * The POS ships with its own shell (ProtechPos.view.Main), a Viewport with a
 * tile launcher. That shell is deliberately NOT reused here: its
 * MainController#onLogout calls Ext.Viewport.destroy() and clears the
 * pos_LoggedIn flag, which inside Stayio would tear down Stayio's own viewport
 * and leave a blank page. Stayio owns the session, so the POS must not manage
 * one of its own.
 *
 * Every POS module view is self-contained — verified: nothing outside the POS
 * shell's own controller references the shell, the viewport or that flag — so
 * they mount directly as tabs.
 *
 * Tabs render lazily, which is what keeps opening the till from also building
 * the accounting, cashbook and reports modules. Note that a lazily-rendered
 * tab's elements do not exist until it has been activated once.
 */
Ext.define('Stayio.view.pos.PosWorkspace', {
    extend: 'Ext.tab.Panel',
    xtype: 'pos-workspace',

    controller: 'pos-workspace',

    requires: [
        'Stayio.view.pos.PosWorkspaceController',
        // Adds the ROOM CHARGE tab to the POS payment window. Required here so
        // the override is loaded with the POS, not left to a production build.
        'Stayio.overrides.PosRoomCharge',
        'ProtechPos.view.pos.Sale',
        'ProtechPos.view.orders.Orders',
        'ProtechPos.view.customers.Customers',
        'ProtechPos.view.products.Catalog',
        'ProtechPos.view.inventory.Inventory',
        'ProtechPos.view.purchases.PurchaseOrders',
        'ProtechPos.view.suppliers.Suppliers',
        'ProtechPos.view.cashbook.Cashbook',
        'ProtechPos.view.accounting.Accounting',
        'ProtechPos.view.reports.Reports',
        'ProtechPos.view.dashboard.Home',
        'ProtechPos.view.admin.Admin'
    ],

    cls: 'pos-shell stayio-pos-workspace',

    /*
     * Twelve tabs will not fit on a narrow screen.
     *
     * This must be the layout's overflow handler, not `scrollable: 'horizontal'`
     * — a tab bar manages its own overflow, and giving it a scroller as well
     * makes Ext.tab.Bar#afterComponentLayout call scrollToItem against a
     * scroller whose element does not exist, throwing on getClientRegion every
     * time the bar lays out.
     */
    tabBar: {
        cls: 'pos-tabs',
        layout: {
            overflowHandler: 'scroller'
        }
    },

    // Deferred so switching to the POS module does not instantiate all twelve.
    deferredRender: true,

    /*
     * Tabs are added by the controller only after the POS session handshake has
     * succeeded. Instantiating the till first would fire its store loads before
     * $_SESSION exists, and every one would come back unauthenticated.
     */
    items: [],

    /**
     * The tab set, built by the controller once signed on.
     *
     * `permission` is the Stayio grant a user must hold for that tab. An F&B
     * server needs the till and the order list; they have no business in the
     * general ledger or the purchase ledger, so those tabs are not rendered for
     * them at all. The server-side checks in the POS endpoints still apply —
     * this only decides what is offered.
     */
    posTabs: [{
        title: 'Till',
        iconCls: 'x-fa fa-cash-register',
        permission: 'pos.order',
        layout: 'fit',
        items: [{ xtype: 'possale' }]
    }, {
        title: 'Orders',
        iconCls: 'x-fa fa-receipt',
        permission: 'pos.settle',
        layout: 'fit',
        items: [{ xtype: 'ordersmain' }]
    }, {
        title: 'Customers',
        iconCls: 'x-fa fa-handshake',
        permission: 'pos.settle',
        layout: 'fit',
        items: [{ xtype: 'customerslist' }]
    }, {
        title: 'Products',
        iconCls: 'x-fa fa-boxes-stacked',
        permission: 'menu.manage',
        layout: 'fit',
        items: [{ xtype: 'productscatalog' }]
    }, {
        title: 'Stock',
        iconCls: 'x-fa fa-warehouse',
        permission: 'inventory.view',
        layout: 'fit',
        items: [{ xtype: 'inventorymain' }]
    }, {
        title: 'Purchases',
        iconCls: 'x-fa fa-truck-loading',
        permission: 'purchase.view',
        layout: 'fit',
        items: [{ xtype: 'purchaseorders' }]
    }, {
        title: 'Suppliers',
        iconCls: 'x-fa fa-industry',
        permission: 'purchase.view',
        layout: 'fit',
        items: [{ xtype: 'supplierslist' }]
    }, {
        title: 'Cashbook',
        iconCls: 'x-fa fa-book',
        permission: 'report.financial',
        layout: 'fit',
        items: [{ xtype: 'cashbookmain' }]
    }, {
        title: 'Accounting',
        iconCls: 'x-fa fa-calculator',
        permission: 'report.financial',
        layout: 'fit',
        items: [{ xtype: 'accountingmain' }]
    }, {
        title: 'Reports',
        iconCls: 'x-fa fa-chart-line',
        permission: 'report.view',
        layout: 'fit',
        items: [{ xtype: 'reportsmain' }]
    }, {
        title: 'Sales Dashboard',
        iconCls: 'x-fa fa-gauge',
        permission: 'report.view',
        layout: 'fit',
        items: [{ xtype: 'poshome' }]
    }, {
        title: 'POS Admin',
        iconCls: 'x-fa fa-user-shield',
        permission: 'user.manage',
        layout: 'fit',
        items: [{ xtype: 'adminmain' }]
    }]
});
