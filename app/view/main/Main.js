Ext.define('Stayio.view.main.Main', {
    extend: 'Ext.container.Viewport',
    xtype: 'app-main',

    requires: [
        'Stayio.util.AuthInterceptor',
        'Stayio.view.auth.Login'
    ],

     controller: 'main',
    viewModel: 'main',
    
    layout: 'card',
    
    items: [{
        xtype: 'auth-login',
        itemId: 'loginCard'
    }, {
        xtype: 'container',
        itemId: 'appContainer',
        layout: 'border', // or responsive layout
        
        items: [{
            xtype: 'toolbar',
            docked: 'top',
            height: 50,
            items: [{
                xtype: 'component',
                html: '🏨 HMS',
                cls: 'app-brand'
            }, {
                xtype: 'segmentedbutton',
                allowMultiple: false,
                bind: {
                    hidden: '{!isAuthenticated}'
                },
                items: [
                    { text: 'Front Desk', route: 'frontdesk', permission: 'reservation.view' },
                    { text: 'POS', route: 'pos', permission: 'fb.order' },
                    { text: 'KDS', route: 'kds', permission: 'kds.view' },
                    { text: 'Inventory', route: 'inventory', permission: 'inventory.view' },
                    { text: 'Night Audit', route: 'nightaudit', permission: 'audit.run' },
                    { text: 'Admin', route: 'admin', permission: 'user.manage' }
                ],
                listeners: {
                    change: 'onNavChange'
                }
            }, '->', {
                xtype: 'component',
                bind: { html: '👤 {userName} | {userDepartment}' }
            }, {
                xtype: 'button',
                iconCls: 'x-fa fa-sign-out-alt',
                handler: 'onLogout',
                bind: { hidden: '{!isAuthenticated}' }
            }]
        }, {
            xtype: 'container',
            flex: 1,
            reference: 'contentArea',
            layout: 'card'
        }]
    }],
    
    initialize: function() {
        this.callParent();
        this.checkAuthState();
    },
    
    checkAuthState: function() {
        var authStore = Hospitality.store.Auth;
        if (authStore.isAuthenticated) {
            this.setActiveItem(1); // Show app
            this.applyPermissions();
        } else {
            this.setActiveItem(0); // Show login
        }
    },
    
    applyPermissions: function() {
        var authStore = Hospitality.store.Auth;
        var nav = this.down('segmentedbutton');
        
        nav.items.each(function(btn) {
            var perm = btn.getPermission ? btn.getPermission() : btn.permission;
            var hasPerm = authStore.hasPermission(perm) || authStore.canAccessModule(btn.getRoute());
            btn.setHidden(!hasPerm);
        });
    }
});