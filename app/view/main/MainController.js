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
        this.syncThemeToggle();

        if (Stayio.util.Session.isAuthenticated()) {
            this.enterWorkspace();
        } else {
            this.showLogin();
        }
    },

    // -- Theme ---------------------------------------------------------------

    /**
     * Current theme, read from the document rather than tracked separately.
     *
     * index.html stamps the attribute before the first paint, so the DOM is
     * already the source of truth; keeping a second copy in the controller
     * would only create something to fall out of step.
     */
    currentTheme: function () {
        return document.documentElement.getAttribute('data-stayio-theme') === 'dark'
            ? 'dark' : 'light';
    },

    onToggleTheme: function () {
        var next = this.currentTheme() === 'dark' ? 'light' : 'dark';

        document.documentElement.setAttribute('data-stayio-theme', next);

        try {
            window.localStorage.setItem('stayio.theme', next);
        } catch (e) {
            // Private browsing refuses to store. The theme still applies for
            // this session; it simply will not be remembered.
        }

        this.syncThemeToggle();

        /*
         * Charts paint to a canvas, so they keep the old theme's colours until
         * something redraws them. Re-rendering the dashboard is the only place
         * this matters — every other module is DOM and restyles itself.
         */
        var dashboard = Ext.ComponentQuery.query('stayio-dashboard')[0];

        if (dashboard && dashboard.getController()) {
            dashboard.getController().load();
        }
    },

    /**
     * Label the button with the action, not the state: the icon shows what you
     * will get, which is what people actually reach for.
     */
    syncThemeToggle: function () {
        var button = this.getView().down('#themeToggle'),
            dark = this.currentTheme() === 'dark';

        if (!button) {
            return;
        }

        button.setIconCls(dark ? 'x-fa fa-sun' : 'x-fa fa-moon');
        button.setTooltip(dark ? 'Switch to the light theme' : 'Switch to the dark theme');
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

        me.showModule(me.resolveLandingRoute());
    },

    /**
     * Where to land after signing in.
     *
     * Session picks by department, but that route's module may not be built yet.
     * Falling back to the first module the user can open avoids greeting them
     * with a "not built" panel when something usable is one click away.
     */
    resolveLandingRoute: function () {
        var view = this.getView(),
            session = Stayio.util.Session,
            preferred = session.getLandingRoute(),
            byRoute = {},
            fallback = null;

        Ext.each(view.modules, function (module) {
            byRoute[module.route] = module;
        });

        if (byRoute[preferred] && byRoute[preferred].built !== false
            && session.can(byRoute[preferred].permission)) {
            return preferred;
        }

        Ext.each(view.modules, function (module) {
            if (!fallback && module.built !== false && session.can(module.permission)) {
                fallback = module.route;
            }
        });

        // Nothing built that this user may open: show their intended module's
        // placeholder rather than nothing at all.
        return fallback || preferred;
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
        me.loadingModules = me.loadingModules || {};
        me.syncNavigationState(route);
        me.activeRoute = route;

        if (me.loadedModules[route]) {
            host.setActiveItem(me.loadedModules[route]);
            return;
        }

        // A second request for a module already being loaded must not build it
        // twice. The first instance would be orphaned and the second, handed
        // configs the first had already consumed, fails to construct — which
        // showed up as a working board with a "failed to load" panel sitting
        // on top of it.
        if (me.loadingModules[route]) {
            return;
        }

        me.loadingModules[route] = true;

        // Unbuilt modules short-circuit. Handing an absent class to Ext.Loader
        // would hang: a 404 produces no callback at all, because Ext.require's
        // fourth argument is `excludes`, not an error handler.
        if (module.built === false) {
            me.showModulePlaceholder(host, module,
                module.note || 'This module is not built yet.');
            return;
        }

        // Already defined — for instance because a production build bundled it.
        if (Ext.ClassManager.get(module.view)) {
            me.instantiateModule(host, module);
            return;
        }

        host.mask('Loading ' + module.text + '…');

        // The guard is armed BEFORE Ext.require, not after.
        //
        // Ext.Loader can resolve synchronously, in which case the callback runs
        // immediately — and if the guard were assigned afterwards, the
        // callback's clearLoadGuard() would have nothing to cancel and the
        // guard would then fire regardless, dropping a "could not be loaded"
        // placeholder on top of a module that had loaded perfectly well.
        me.loadGuards = me.loadGuards || {};
        me.loadGuards[route] = Ext.defer(function () {
            delete me.loadGuards[route];
            delete me.loadingModules[route];

            if (Ext.ClassManager.get(module.view)) {
                return;
            }

            host.unmask();
            me.showModulePlaceholder(host, module,
                'This module could not be loaded. Its view class '
                + module.view + ' was not found.');
        }, 8000);

        // Ext.require rather than a static dependency, so opening Front Desk
        // does not also download the POS and kitchen modules.
        //
        // The callback re-checks activeRoute before showing anything. Loading
        // is asynchronous, so a user who clicks Housekeeping while the landing
        // module is still fetching would otherwise have it yanked back the
        // moment that first request completed.
        Ext.require(module.view, function () {
            me.clearLoadGuard(route);
            delete me.loadingModules[route];
            host.unmask();

            if (me.activeRoute !== route) {
                // Superseded. Build it so it is cached for next time, but leave
                // whatever the user actually asked for on screen.
                me.instantiateModule(host, module, true);
                return;
            }

            me.instantiateModule(host, module);
        });
    },

    /**
     * Cancel one route's guard. Keyed by route because a single shared handle
     * is overwritten the moment a second module starts loading, leaving the
     * first timer running with no way to stop it.
     */
    clearLoadGuard: function (route) {
        if (this.loadGuards && this.loadGuards[route]) {
            Ext.undefer(this.loadGuards[route]);
            delete this.loadGuards[route];
        }
    },

    /**
     * Create a module's view and show it.
     *
     * @param {Boolean} [background] Build and cache without bringing it to the
     * front, for a load that was superseded by a later navigation.
     */
    instantiateModule: function (host, module, background) {
        var instance;

        // Already built. A second call would orphan the first instance and then
        // fail constructing the second, because Ext consumes parts of a config
        // during instantiation — which surfaced as a working board with a
        // "failed to load" panel stacked on top of it.
        if (this.loadedModules && this.loadedModules[module.route]) {
            if (!background) {
                host.setActiveItem(this.loadedModules[module.route]);
            }

            return;
        }

        try {
            instance = host.add({
                xtype: 'container',
                layout: 'fit',
                items: [{ xclass: module.view }]
            });
        } catch (e) {
            // Logged as well as shown: the placeholder gives the user a
            // sentence, but swallowing the stack makes a broken view very hard
            // to diagnose.
            Ext.log({ level: 'error', msg: 'Module ' + module.route + ' failed', dump: e });

            if (window.__stayioErrors) {
                window.__stayioErrors.push('module ' + module.route + ': ' + (e.message || e));
            }

            if (!background) {
                this.showModulePlaceholder(host, module,
                    'This module failed to load: ' + (e.message || e));
            }

            return;
        }

        this.loadedModules[module.route] = instance;

        if (!background) {
            host.setActiveItem(instance);
        }
    },

    /**
     * Stand-in panel for a module that is not available.
     *
     * Says plainly that the feature is absent rather than showing an empty
     * frame, which would look like a module that loaded and found no data.
     */
    showModulePlaceholder: function (host, module, message) {
        var placeholder = host.add({
            xtype: 'container',
            layout: { type: 'vbox', align: 'center', pack: 'center' },
            items: [{
                xtype: 'container',
                width: 440,
                cls: 'stayio-placeholder',
                items: [{
                    xtype: 'component',
                    html: '<div class="stayio-placeholder-icon">'
                        + '<span class="x-fa fa-screwdriver-wrench"></span></div>'
                }, {
                    xtype: 'component',
                    cls: 'stayio-placeholder-title',
                    html: Ext.String.htmlEncode(module.text)
                }, {
                    xtype: 'component',
                    cls: 'stayio-placeholder-body',
                    html: Ext.String.htmlEncode(message)
                }, {
                    xtype: 'component',
                    cls: 'stayio-placeholder-foot',
                    html: 'Front Desk and Rooms are the modules that work today.'
                }]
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
