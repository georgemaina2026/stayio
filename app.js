/**
 * Stayio — application bootstrap.
 *
 * Replaces extjs_app_bootstrap.js, which was written against a 'Hospitality'
 * namespace that no class in app/ ever used, so nothing it referenced resolved.
 *
 * Module views are loaded on demand the first time their route is visited.
 * Keeping them out of `requires` holds the initial payload down while still
 * letting Sencha Cmd see the dependency for the production bundle.
 */
Ext.application({
    name: 'Stayio',

    requires: [
        'Stayio.util.Constants',
        'Stayio.util.Formatters',
        'Stayio.util.Session',
        'Stayio.util.Api',
        'Stayio.view.main.Main'
    ],

    // The shell owns routing and the module card stack.
    mainView: 'Stayio.view.main.Main',

    /**
     * Ext calls this before mainView is instantiated. Session state has to be
     * rehydrated from storage first so the shell knows on its very first paint
     * whether to show the login card or the application.
     */
    init: function () {
        Stayio.util.Api.init();
        Stayio.util.Session.restore();
    },

    launch: function () {
        // Remove the pre-Ext splash once the viewport has rendered, so the user
        // never sees a blank white frame between the two.
        var splash = Ext.get('stayio-splash');

        if (splash) {
            splash.destroy();
        }
    },

    /**
     * Fired when the browser is put to sleep or the tab is backgrounded for a
     * long time. Tokens may well have expired, so force a session check rather
     * than letting the next API call fail with a confusing 401.
     */
    onAppUpdate: function () {
        Ext.Msg.confirm(
            'Update available',
            'A new version of Stayio has been deployed. Reload now?',
            function (choice) {
                if (choice === 'yes') {
                    window.location.reload();
                }
            }
        );
    }
});
