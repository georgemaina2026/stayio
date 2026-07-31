// app/view/auth/LoginController.js
Ext.define('Stayio.view.auth.LoginController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.authlogin',
    
    onLoginSubmit: function() {
        var me = this,
            form = me.lookupReference('loginForm'),
            values = form.getValues(),
            errorCmp = me.lookupReference('errorMsg');
        
        if (!values.username || !values.password) {
            errorCmp.setHtml('Please enter username and password');
            errorCmp.show();
            return;
        }
        
        errorCmp.hide();
        me.getView().mask('Signing in...');
        
        Ext.Ajax.request({
            url: '/api/auth/login',
            method: 'POST',
            jsonData: values,
            success: function(response) {
                var data = Ext.decode(response.responseText);
                var authStore = Stayio.store.Auth;
                
                authStore.saveToStorage({
                    access_token: data.access_token,
                    refresh_token: data.refresh_token,
                    expires_in: data.expires_in
                }, data.user);
                
                // Route based on department
                me.routeByDepartment(data.user.department);
            },
            failure: function(response) {
                var data = Ext.decode(response.responseText || '{}', true);
                errorCmp.setHtml(data.error || 'Login failed');
                errorCmp.show();
            },
            callback: function() {
                me.getView().unmask();
            }
        });
    },
    
    routeByDepartment: function(department) {
        var routes = {
            'FRONT_OFFICE': '#frontdesk',
            'HOUSEKEEPING': '#housekeeping',
            'F&B': '#pos',
            'ACCOUNTING': '#nightaudit',
            'MANAGEMENT': '#dashboard',
            'IT': '#admin'
        };
        
        window.location.hash = routes[department] || '#dashboard';
    }
});