/**
 * Establishes the POS session before any POS view is created.
 *
 * The POS backend reads $_SESSION. Its views load their stores as soon as they
 * are instantiated, so if the tabs were built up front every one of those
 * requests would fire before a session existed and come back unauthenticated —
 * an empty till with no obvious cause. The tabs are therefore added only after
 * pos/api/sso.php has exchanged the Stayio token for a POS session.
 */
Ext.define('Stayio.view.pos.PosWorkspaceController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.pos-workspace',

    requires: [
        'Stayio.util.Api',
        'Stayio.util.Session'
    ],

    /**
     * Sign on once the view is on screen.
     *
     * Not from init(): the controller's view reference is not established until
     * callParent has run, and mask() needs a rendered component in any case.
     */
    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.signOn, this, { single: true });
    },

    /**
     * Exchange the Stayio access token for a POS PHP session, then build the
     * workspace.
     */
    signOn: function () {
        var me = this,
            view = me.getView();

        view.mask('Connecting to point of sale…');

        Ext.Ajax.request({
            url: 'pos/api/sso.php',
            method: 'POST',
            // The POS session lives in a cookie, so credentials must ride along.
            // Same origin here, but explicit is safer if the POS is ever split
            // onto its own host.
            withCredentials: true,
            headers: {
                Authorization: 'Bearer ' + Stayio.util.Session.getAccessToken()
            },
            success: function (response) {
                var payload = Ext.decode(response.responseText || '{}', true) || {};

                view.unmask();

                if (payload.success) {
                    me.buildTabs(payload);
                } else {
                    me.showSignOnFailure(payload.Error || 'Point of sale sign-on failed.');
                }
            },
            failure: function (response) {
                var payload = Ext.decode(response.responseText || '{}', true) || {};

                view.unmask();
                me.showSignOnFailure(
                    payload.Error
                    || 'Could not reach the point of sale service (HTTP ' + response.status + ').'
                );
            }
        });
    },

    /**
     * Add the tabs this user is entitled to.
     *
     * Filtering by permission rather than showing every tab means a server is
     * not presented with an Accounting tab that would only fail when opened.
     */
    buildTabs: function (session) {
        var view = this.getView(),
            tabs;

        tabs = Ext.Array.filter(view.posTabs, function (tab) {
            return Stayio.util.Session.can(tab.permission);
        });

        if (tabs.length === 0) {
            // The SSO gate let them through but no individual tab matched,
            // which means the permission sets have drifted apart. Say so rather
            // than showing an empty tab bar.
            this.showSignOnFailure(
                'Your role has point of sale access but no specific POS area. '
                + 'Ask an administrator to review your permissions.'
            );

            return;
        }

        view.add(tabs);
        view.setActiveTab(0);
    },

    showSignOnFailure: function (message) {
        var view = this.getView();

        view.removeAll(true);
        view.getTabBar().hide();

        view.add({
            xtype: 'container',
            layout: { type: 'vbox', align: 'center', pack: 'center' },
            items: [{
                xtype: 'container',
                width: 460,
                cls: 'stayio-placeholder',
                items: [{
                    xtype: 'component',
                    html: '<div class="stayio-placeholder-icon">'
                        + '<span class="x-fa fa-plug-circle-xmark"></span></div>'
                }, {
                    xtype: 'component',
                    cls: 'stayio-placeholder-title',
                    html: 'Point of Sale unavailable'
                }, {
                    xtype: 'component',
                    cls: 'stayio-placeholder-body',
                    html: Ext.String.htmlEncode(message)
                }, {
                    xtype: 'button',
                    text: 'Try again',
                    cls: 'stayio-btn-primary',
                    margin: '18 0 0 0',
                    handler: 'onRetrySignOn'
                }]
            }]
        });
    },

    onRetrySignOn: function () {
        var view = this.getView();

        view.removeAll(true);
        view.getTabBar().show();
        this.signOn();
    }
});
