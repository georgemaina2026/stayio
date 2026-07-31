/**
 * Shell behaviour: card switching, permission-driven navigation, lazy module
 * loading and sign-out.
 *
 * The file this replaces was not valid JavaScript. It opened with the comment
 * "// In MainController" followed by a bare `onLogout: function () {...}`
 * object-literal fragment at file scope — no Ext.define, no enclosing object —
 * so loading it was a syntax error that took the whole application down.
 */
Ext.define('Stayio.view.main.MainController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.main',

    requires: [
        'Stayio.util.Api',
        'Stayio.util.Session'
    ],

    /** Route of the module currently on screen. */
    activeRoute: null,

    init: function () {
        var me = this;

        // A 401 that survives a refresh attempt lands here, wherever in the app
        // the user happens to be.
        Stayio.util.Api.on('sessionexpired', me.showLogin, me);

        me.callParent(arguments);
    },

    /**
     * Decide which card to show. Runs after the viewport is rendered so
     * lookupReference and child queries are safe.
     */
    onAfterRender: function () {
        if (Stayio.util.Session.isAuthenticated()) {
            this.enterWorkspace();
        } else {
            this.showLogin();
        }
    },

    // -- Session transitions -------------------------------------------------

    onLoginSuccess: function () {
        this.enterWorkspace();
    },

    showLogin: function () {
        var view = this.getView(),
            login = view.down('#loginCard');

        view.setActiveItem(login);

        // Reset the submit button, which the login controller left disabled and
        // relabelled while the request was in flight.
        var button = login.lookupReference('submitButton');

        if (button) {
            button.enable();
            button.setText('SIGN IN');
        }
    },

    /**
     * Show the workspace: build the navigation the signed-in user is entitled
     * to, then open their landing module.
     */
    enterWorkspace: function () {
        var me = this,
            view = me.getView(),
            session = Stayio.util.Session;

        view.setActiveItem(view.down('#workspaceCard'));

        me.renderUserLabel();
        me.buildNavigation();

        // Load property settings once per session: currency symbol, tax rate
        // and business date are needed by nearly every module.
        Stayio.util.Api.get('/config').then(function (settings) {
            Stayio.propertySettings = settings;
            me.renderUserLabel();
        }, Ext.emptyFn);

        me.showModule(session.getLandingRoute());
    },

    onSignOut: function () {
        var me = this;

        Ext.Msg.confirm('Sign out', 'End this session?', function (choice) {
            if (choice !== 'yes') {
                return;
            }

            Stayio.util.Api.logout().then(function () {
                me.teardownWorkspace();
                me.showLogin();
            });
        });
    },

    /**
     * Discard loaded module views on sign-out so the next user does not inherit
     * the previous one's data — an in-house guest list left on screen after a
     * shift change is a real disclosure.
     */
    teardownWorkspace: function () {
        var host = this.getView().down('#moduleHost');

        if (host) {
            host.removeAll(true);
        }

        this.activeRoute = null;
        this.loadedModules = null;
    },

    // -- Navigation ----------------------------------------------------------

    renderUserLabel: function () {
        var session = Stayio.util.Session,
            label = this.getView().down('#userLabel'),
            property = Stayio.propertySettings,
            parts;

        if (!label) {
            return;
        }

        parts = ['<b>' + Ext.String.htmlEncode(session.getUserName()) + '</b>'];

        if (session.getDepartment()) {
            parts.push(Ext.String.htmlEncode(session.getDepartment().replace(/_/g, ' ')));
        }

        // The business date is the property's operating date, which can differ
        // from today before the night audit runs — worth showing so staff are
        // never guessing which date a charge will post against.
        if (property && property.business_date) {
            parts.push('Business date ' + Ext.String.htmlEncode(property.business_date));
        }

        label.setHtml(parts.join(' &nbsp;|&nbsp; '));
    },

    buildNavigation: function () {
        var me = this,
            view = me.getView(),
            nav = view.down('#moduleNav'),
            session = Stayio.util.Session,
            buttons = [];

        if (!nav) {
            return;
        }

        nav.removeAll(true);

        Ext.each(view.modules, function (module) {
            if (!session.can(module.permission)) {
                return;
            }

            buttons.push({
                xtype: 'button',
                text: module.text,
                // Stored in a plain property and read directly; the previous
                // version used btn.getRoute(), which needs a declared config.
                moduleRoute: module.route,
                enableToggle: true,
                toggleGroup: 'stayio-modules',
                allowDepress: false,
                height: 52,
                minWidth: 92,
                handler: function (button) {
                    me.showModule(button.moduleRoute);
                }
            });
        });

        if (buttons.length === 0) {
            // A role with no module permissions would otherwise show an empty
            // header and look broken rather than misconfigured.
            nav.add({
                xtype: 'component',
                cls: 'stayio-user',
                html: 'No modules are available for your role.'
            });

            return;
        }

        nav.add(buttons);
    },

    /**
     * Show a module, instantiating its view the first time it is opened.
     */
    showModule: function (route) {
        var me = this,
            view = me.getView(),
            host = view.down('#moduleHost'),
            module = Ext.Array.findBy(view.modules, function (m) {
                return m.route === route;
            });

        if (!host || !module) {
            return;
        }

        if (!Stayio.util.Session.can(module.permission)) {
            return;
        }

        me.loadedModules = me.loadedModules || {};
        me.syncNavigationState(route);
        me.activeRoute = route;

        if (me.loadedModules[route]) {
            host.setActiveItem(me.loadedModules[route]);
            return;
        }

        host.mask('Loading ' + module.text + '…');

        // Ext.require rather than a static dependency, so opening Front Desk
        // does not also download the POS and kitchen modules.
        //
        // The fourth argument is the failure callback. Without it a module whose
        // file is missing leaves the mask up forever with no explanation, which
        // reads as a hung application rather than an absent feature.
        Ext.require(
            module.view,
            function () {
                var instance;

                host.unmask();

                if (!Ext.ClassManager.get(module.view)) {
                    me.showModulePlaceholder(host, module,
                        'This module is not built yet.');
                    return;
                }

                try {
                    instance = host.add({
                        xtype: 'container',
                        layout: 'fit',
                        items: [{ xclass: module.view }]
                    });
                } catch (e) {
                    me.showModulePlaceholder(host, module,
                        'This module failed to load: ' + (e.message || e));
                    return;
                }

                me.loadedModules[route] = instance;
                host.setActiveItem(instance);
            },
            me,
            function () {
                host.unmask();
                me.showModulePlaceholder(host, module, 'This module is not built yet.');
            }
        );
    },

    showModulePlaceholder: function (host, module, message) {
        var placeholder = host.add({
            xtype: 'container',
            padding: 30,
            items: [{
                xtype: 'component',
                cls: 'stayio-section-title',
                html: Ext.String.htmlEncode(module.text)
            }, {
                xtype: 'component',
                cls: 'stayio-muted',
                html: Ext.String.htmlEncode(message)
            }]
        });

        this.loadedModules[module.route] = placeholder;
        host.setActiveItem(placeholder);
    },

    /**
     * Keep the header buttons in step with the active module, including when
     * navigation was triggered from somewhere other than a button click.
     */
    syncNavigationState: function (route) {
        var nav = this.getView().down('#moduleNav');

        if (!nav) {
            return;
        }

        nav.items.each(function (button) {
            if (button.setPressed) {
                button.suspendEvents();
                button.setPressed(button.moduleRoute === route);
                button.resumeEvents();
            }
        });
    }
});
