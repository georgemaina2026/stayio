/**
 * Authentication state for the browser tab.
 *
 * Replaces store/Auth.js, which extended Ext.data.Store while holding no
 * records — it wanted a singleton with observable state, not a data store, and
 * subclassing Store meant `Ext.getStore('auth')` and the real singleton could
 * return different objects.
 *
 * Nothing here talks to the network. Refresh is Api's job, because Api is what
 * detects the 401 that triggers it; this class only holds and persists state.
 */
Ext.define('Stayio.util.Session', {
    singleton: true,

    mixins: ['Ext.mixin.Observable'],

    alternateClassName: ['Stayio.Session'],

    config: {
        accessToken: null,
        refreshToken: null,
        /** Epoch ms at which accessToken stops being accepted. */
        expiresAt: null,
        user: null
    },

    /**
     * localStorage keys. Prefixed so two Stayio deployments on the same host
     * (staging and production, say) do not overwrite each other's session.
     */
    STORAGE_KEY: 'stayio.session',

    constructor: function (config) {
        this.mixins.observable.constructor.call(this, config);
        this.initConfig(config);
    },

    // -- Persistence ---------------------------------------------------------

    /**
     * Rehydrate from localStorage. Called from Application#init, before the
     * viewport exists, so the shell's first paint already knows whether to show
     * the login card.
     */
    restore: function () {
        var raw = null,
            saved;

        try {
            raw = window.localStorage.getItem(this.STORAGE_KEY);
        } catch (e) {
            // Private browsing modes throw on localStorage access. Treat it as
            // "no session" rather than failing to boot.
            return false;
        }

        if (!raw) {
            return false;
        }

        saved = Ext.decode(raw, true);

        // A truncated or hand-edited value must not wedge the app on a broken
        // session: discard it and fall through to the login screen.
        if (!saved || !saved.accessToken || !saved.user) {
            this.clear();
            return false;
        }

        this.setAccessToken(saved.accessToken);
        this.setRefreshToken(saved.refreshToken);
        this.setExpiresAt(saved.expiresAt);
        this.setUser(saved.user);

        return true;
    },

    /**
     * Store the result of a successful login or refresh.
     *
     * @param {Object} tokens `{access_token, refresh_token, expires_in}` as
     * returned by POST /api/auth/login.
     * @param {Object} [user] Omitted on refresh, where the user has not changed.
     */
    save: function (tokens, user) {
        this.setAccessToken(tokens.access_token);
        this.setExpiresAt(Ext.Date.now() + (tokens.expires_in * 1000));

        // A refresh may legitimately not rotate the refresh token.
        if (tokens.refresh_token) {
            this.setRefreshToken(tokens.refresh_token);
        }

        if (user) {
            this.setUser(user);
        }

        this.persist();
        this.fireEvent('authenticated', this, this.getUser());
    },

    persist: function () {
        try {
            window.localStorage.setItem(this.STORAGE_KEY, Ext.encode({
                accessToken: this.getAccessToken(),
                refreshToken: this.getRefreshToken(),
                expiresAt: this.getExpiresAt(),
                user: this.getUser()
            }));
        } catch (e) {
            // Out of quota or blocked. The in-memory session still works for
            // this tab; only surviving a reload is lost.
        }
    },

    clear: function () {
        this.setAccessToken(null);
        this.setRefreshToken(null);
        this.setExpiresAt(null);
        this.setUser(null);

        try {
            window.localStorage.removeItem(this.STORAGE_KEY);
        } catch (e) {
            // Nothing to do; see persist().
        }

        this.fireEvent('cleared', this);
    },

    // -- State ---------------------------------------------------------------

    isAuthenticated: function () {
        return !!(this.getAccessToken() && this.getUser());
    },

    /**
     * True when the access token is past, or nearly past, its expiry.
     *
     * @param {Number} [skewMs=30000] Treat a token expiring within this window
     * as already expired, so a request is not sent with a token that will lapse
     * in flight.
     */
    isExpired: function (skewMs) {
        var expiresAt = this.getExpiresAt();

        if (!expiresAt) {
            return false;
        }

        return Ext.Date.now() >= (expiresAt - (skewMs === undefined ? 30000 : skewMs));
    },

    // -- Authorisation -------------------------------------------------------

    /**
     * Does the signed-in user hold `permission`?
     *
     * Three ways to match, checked in order:
     *   '*'            — the superuser wildcard
     *   'folio.post'   — an exact grant
     *   'folio.*'      — a module-wide grant covering 'folio.post'
     *
     * The server enforces the same rules; this is only for hiding controls the
     * user cannot action.
     */
    can: function (permission) {
        var user = this.getUser(),
            granted = user && user.permissions,
            module,
            i;

        if (!permission) {
            return true;
        }

        if (!granted || !granted.length) {
            return false;
        }

        module = permission.indexOf('.') === -1
            ? null
            : permission.substring(0, permission.indexOf('.')) + '.*';

        for (i = 0; i < granted.length; i++) {
            if (granted[i] === '*' || granted[i] === permission ||
                (module && granted[i] === module)) {
                return true;
            }
        }

        return false;
    },

    /**
     * True if the user holds at least one of `permissions`.
     * @param {String[]} permissions
     */
    canAny: function (permissions) {
        var i;

        if (!permissions || !permissions.length) {
            return true;
        }

        for (i = 0; i < permissions.length; i++) {
            if (this.can(permissions[i])) {
                return true;
            }
        }

        return false;
    },

    getUserName: function () {
        var user = this.getUser();

        return user ? (user.name || user.username) : '';
    },

    getDepartment: function () {
        var user = this.getUser();

        return user ? user.department : null;
    },

    getOutletId: function () {
        var user = this.getUser();

        return user ? user.outlet_id : null;
    },

    /**
     * The module a user should land on after signing in, by department. Falls
     * back to the first module their permissions allow.
     */
    getLandingRoute: function () {
        var byDepartment = {
                FRONT_OFFICE: 'frontdesk',
                HOUSEKEEPING: 'housekeeping',
                'F&B': 'pos',
                ACCOUNTING: 'nightaudit',
                MANAGEMENT: 'dashboard',
                IT: 'admin'
            },
            candidates = [
                ['frontdesk', 'reservation.view'],
                ['rooms', 'room.view'],
                ['pos', 'pos.order'],
                ['kds', 'kds.view'],
                ['inventory', 'inventory.view'],
                ['housekeeping', 'housekeeping.view'],
                ['nightaudit', 'audit.run'],
                ['admin', '*']
            ],
            preferred = byDepartment[this.getDepartment()],
            i;

        if (preferred) {
            return preferred;
        }

        for (i = 0; i < candidates.length; i++) {
            if (this.can(candidates[i][1])) {
                return candidates[i][0];
            }
        }

        return 'dashboard';
    }
});
