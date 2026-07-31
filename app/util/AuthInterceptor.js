// app/util/AuthInterceptor.js
Ext.define('Stayio.util.AuthInterceptor', {
    singleton: true,
    
    constructor: function() {
        var me = this;
        
        Ext.Ajax.setDefaultHeaders({
            'Accept': 'application/json',
            'Content-Type': 'application/json'
        });
        
        // Before every request, attach token
        Ext.Ajax.on('beforerequest', function(conn, options) {
            var authStore = Ext.getStore('auth') || Stayio.store.Auth;
            
            if (authStore.isAuthenticated && authStore.accessToken) {
                options.headers = options.headers || {};
                options.headers['Authorization'] = 'Bearer ' + authStore.accessToken;
            }
        });
        
        // Global error handler for 401
        Ext.Ajax.on('requestexception', function(conn, response, options) {
            if (response.status === 401) {
                var responseData = Ext.decode(response.responseText || '{}', true);
                
                if (responseData && responseData.code === 'TOKEN_EXPIRED') {
                    // Try silent refresh
                    var authStore = Ext.getStore('auth') || Stayio.store.Auth;
                    
                    authStore.performRefresh().then(function(newToken) {
                        // Retry original request with new token
                        options.headers = options.headers || {};
                        options.headers['Authorization'] = 'Bearer ' + newToken;
                        Ext.Ajax.request(options);
                    }).catch(function() {
                        // Refresh failed — force login
                        me.forceLogin();
                    });
                } else {
                    me.forceLogin();
                }
            } else if (response.status === 403) {
                Ext.Msg.alert('Access Denied', 'You do not have permission for this action.');
            }
        });
    },
    
    forceLogin: function() {
        var authStore = Ext.getStore('auth') || Stayio.store.Auth;
        authStore.clearStorage();
        
        Ext.Msg.alert('Session Expired', 'Please log in again.', function() {
            window.location.hash = '#login';
        });
    }
});