/**
 * Controller for the Protech POS main shell.
 * Handles logout and (for now) module tile clicks. Later phases wire each
 * tile to open its module view.
 */
Ext.define('ProtechPos.view.MainController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.posmain-shell',

    init: function () {
        var me = this,
            name = localStorage.getItem('pos_EmpName') || localStorage.getItem('pos_UserName') || '';
        me.lookup('userLabel').setHtml(name ? ('👤 ' + name) : '');
        // Land on the Home dashboard by default.
        me.getView().on('afterrender', function () {
            Ext.defer(function () { me.openModule('home'); }, 150);
        }, me, { single: true });
    },

    openModule: function (key) {
        var xtype = this.moduleXtypes[key],
            area = this.lookup('moduleArea');
        if (!xtype || !area) { return; }
        var existing = area.query(xtype)[0];
        if (!existing) { existing = area.add({ xtype: xtype }); }
        area.setActiveItem(existing);
        this.lookup('homeBtn').show();
    },

    // Maps a launcher tile to the xtype of the module view to open.
    moduleXtypes: {
        home: 'poshome',
        sales: 'possale',
        products: 'productscatalog',
        inventory: 'inventorymain',
        purchases: 'purchaseorders',
        suppliers: 'supplierslist',
        cashbook: 'cashbookmain',
        accounting: 'accountingmain',
        reports: 'reportsmain',
        admin: 'adminmain',
        orders: 'ordersmain',
        customers: 'customerslist'
    },

    onTileClick: function (view, record) {
        var key = record.get('key');
        if (!this.moduleXtypes[key]) {
            Ext.toast({
                html: '<b>' + record.get('label') + '</b> module — coming online in a later phase.',
                align: 't', width: 320
            });
            return;
        }
        this.openModule(key);
    },

    onHome: function () {
        var area = this.lookup('moduleArea');
        area.setActiveItem(0);
        this.lookup('homeBtn').hide();
    },

    onLogout: function () {
        Ext.Ajax.request({
            url: 'pos/api/auth.php',
            method: 'POST',
            params: { task: 'logout' },
            callback: function () {
                localStorage.removeItem('pos_LoggedIn');
                localStorage.removeItem('pos_UserName');
                localStorage.removeItem('pos_EmpName');
                localStorage.removeItem('pos_UserGroup');
                ProtechPos.app && ProtechPos.app.getMainView && ProtechPos.app.getMainView();
                Ext.Viewport && Ext.Viewport.destroy && Ext.Viewport.destroy();
                location.reload();
            }
        });
    }
});
