// In MainController
onLogout: function() {
    var me = this;
    
    Ext.Ajax.request({
        url: '/api/auth/logout',
        method: 'POST',
        success: function() {
            var authStore = Hospitality.store.Auth;
            authStore.clearStorage();
            window.location.reload();
        },
        failure: function() {
            // Force clear even if server fails
            Hospitality.store.Auth.clearStorage();
            window.location.reload();
        }
    });
}