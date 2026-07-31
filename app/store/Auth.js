// app/store/Auth.js
Ext.define('Stayio.store.Auth', {
    extend: 'Ext.data.Store',
    alias: 'store.auth',
    
    // Not a real data store — acts as auth state manager
    singleton: true,
    
    isAuthenticated: false,
    accessToken: null,
    refreshToken: null,
    tokenExpiry: null,
    user: null,
    refreshPromise: null,
    
    constructor: function() {
        this.callParent(arguments);
        this.loadFromStorage();
    },
    
    loadFromStorage: function() {
        var token = localStorage.getItem('hms_access_token');
        var refresh = localStorage.getItem('hms_refresh_token');
        var user = localStorage.getItem('hms_user');
        
        if (token && user) {
            this.accessToken = token;
            this.refreshToken = refresh;
            this.user = Ext.decode(user);
            this.isAuthenticated = true;
            this.scheduleRefresh();
        }
    },
    
    saveToStorage: function(tokens, userData) {
        this.accessToken = tokens.access_token;
        this.refreshToken = tokens.refresh_token;
        this.tokenExpiry = Date.now() + (tokens.expires_in * 1000);
        this.user = userData;
        this.isAuthenticated = true;
        
        localStorage.setItem('hms_access_token', tokens.access_token);
        localStorage.setItem('hms_refresh_token', tokens.refresh_token);
        localStorage.setItem('hms_user', Ext.encode(userData));
        
        this.scheduleRefresh();
    },
    
    clearStorage: function() {
        this.accessToken = null;
        this.refreshToken = null;
        this.user = null;
        this.isAuthenticated = false;
        
        localStorage.removeItem('hms_access_token');
        localStorage.removeItem('hms_refresh_token');
        localStorage.removeItem('hms_user');
    },
    
    scheduleRefresh: function() {
        var me = this;
        if (me.refreshTimer) clearTimeout(me.refreshTimer);
        
        // Refresh 2 minutes before expiry
        var timeToRefresh = me.tokenExpiry - Date.now() - 120000;
        if (timeToRefresh > 0) {
            me.refreshTimer = setTimeout(function() {
                me.performRefresh();
            }, timeToRefresh);
        }
    },
    
    performRefresh: function() {
        var me = this;
        
        // Prevent duplicate refresh requests
        if (me.refreshPromise) return me.refreshPromise;
        
        me.refreshPromise = new Ext.Promise(function(resolve, reject) {
            Ext.Ajax.request({
                url: '/api/auth/refresh',
                method: 'POST',
                jsonData: { refresh_token: me.refreshToken },
                success: function(response) {
                    var data = Ext.decode(response.responseText);
                    me.saveToStorage(data, me.user);
                    me.refreshPromise = null;
                    resolve(data.access_token);
                },
                failure: function(response) {
                    me.refreshPromise = null;
                    me.clearStorage();
                    reject(response);
                }
            });
        });
        
        return me.refreshPromise;
    },
    
    hasPermission: function(permission) {
        if (!this.user || !this.user.permissions) return false;
        return this.user.permissions.indexOf(permission) !== -1;
    },
    
    canAccessModule: function(module) {
        var deptModules = {
            'FRONT_OFFICE': ['frontdesk', 'reservations', 'rooms', 'guests', 'folios'],
            'HOUSEKEEPING': ['housekeeping', 'rooms'],
            'F&B': ['fb', 'pos', 'kds', 'inventory'],
            'ACCOUNTING': ['folios', 'nightaudit', 'reports'],
            'MANAGEMENT': ['all'],
            'IT': ['all']
        };
        var allowed = deptModules[this.user.department] || [];
        return allowed.indexOf('all') !== -1 || allowed.indexOf(module) !== -1;
    }
});