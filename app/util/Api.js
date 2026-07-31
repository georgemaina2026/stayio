/**
 * Central AJAX policy: bearer tokens on the way out, 401 recovery on the way
 * back, and one consistent place that turns an error response into a message.
 *
 * Replaces util/AuthInterceptor.js, which had three defects:
 *   - Its logic sat in `constructor`, but app.js called `.init()`, so on a
 *     lazily-created singleton none of it was guaranteed to have run.
 *   - It set a global 'Content-Type: application/json' default header, which
 *     breaks GET requests and file uploads.
 *   - On 401 it re-issued the original request via Ext.Ajax.request(options),
 *     losing the caller's promise: the original store or callback never
 *     resolved, so grids sat masked forever.
 */
Ext.define('Stayio.util.Api', {
    singleton: true,

    // Observable so the shell can listen for 'sessionexpired'. Declared here
    // rather than applied afterwards with Ext.mixin.Observable.mixin(), which
    // takes (name, class) and throws when handed a single argument.
    mixins: ['Ext.mixin.Observable'],

    requires: ['Stayio.util.Session'],

    alternateClassName: ['Stayio.Api'],

    /** Prefix for every API path. */
    basePath: '/api',

    /** Set while a token refresh is in flight, so parallel 401s share one. */
    refreshPromise: null,

    /** Guards against stacking session-expired dialogs. */
    sessionExpiredShown: false,

    init: function () {
        var me = this;

        if (me.initialised) {
            return;
        }

        me.initialised = true;

        // Singletons are instantiated by Ext without arguments, so the mixin's
        // constructor has to be invoked explicitly before fireEvent works.
        me.mixins.observable.constructor.call(me);

        Ext.Ajax.setDefaultHeaders({
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        });

        // Attach the bearer token to every outbound request. Done on the event
        // rather than as a default header so a token acquired after boot is
        // picked up without re-registering anything.
        Ext.Ajax.on('beforerequest', me.onBeforeRequest, me);
    },

    onBeforeRequest: function (conn, options) {
        var session = Stayio.util.Session,
            token = session.getAccessToken();

        if (token && !options.skipAuth) {
            options.headers = options.headers || {};

            if (!options.headers.Authorization) {
                options.headers.Authorization = 'Bearer ' + token;
            }
        }
    },

    // -- Request -------------------------------------------------------------

    /**
     * Issue an API request and resolve with the decoded `data` payload.
     *
     * On a 401 the token is refreshed once and the request replayed, with the
     * result flowing back through the original promise — so a caller awaiting
     * this never has to know a refresh happened.
     *
     * @param {Object} options
     * @param {String} options.url Path, with or without the /api prefix.
     * @param {String} [options.method='GET']
     * @param {Object} [options.data] JSON body. Encoded automatically.
     * @param {Object} [options.params] Query string parameters.
     * @param {Boolean} [options.skipAuth] Omit the bearer token (login/refresh).
     * @param {Boolean} [options.raw] Resolve with the whole envelope rather
     * than just `data`.
     * @return {Ext.Promise}
     */
    request: function (options) {
        var me = this;

        return me.send(options).then(
            function (response) {
                return me.unwrap(response, options);
            },
            function (response) {
                // 401 with a live refresh token: renew and replay once. The
                // `_retried` flag stops a refresh that itself 401s from looping.
                if (response && response.status === 401 && !options._retried &&
                    Stayio.util.Session.getRefreshToken() && !options.skipAuth) {

                    return me.refresh().then(function () {
                        options._retried = true;

                        return me.send(options).then(function (retried) {
                            return me.unwrap(retried, options);
                        });
                    }, function () {
                        me.onSessionExpired();

                        return Ext.Promise.reject(me.describe(response));
                    });
                }

                return Ext.Promise.reject(me.handle(response));
            }
        );
    },

    /**
     * The bare transport. Kept separate from request() so the 401 replay can
     * re-send without recursing through the error handling.
     * @private
     */
    send: function (options) {
        var url = options.url;

        if (url.indexOf('http') !== 0 && url.indexOf(this.basePath) !== 0) {
            url = this.basePath + (url.charAt(0) === '/' ? '' : '/') + url;
        }

        return Ext.Ajax.request({
            url: url,
            method: options.method || 'GET',
            params: options.params,
            jsonData: options.data,
            timeout: options.timeout || 30000,
            skipAuth: options.skipAuth,
            headers: options.headers
        });
    },

    /**
     * Pull the useful part out of the `{success, data, total}` envelope.
     * @private
     */
    unwrap: function (response, options) {
        var payload = Ext.decode(response.responseText || '{}', true) || {};

        // The API reports business failures as success:false with HTTP 200 in
        // some paths, so a transport-level success is not enough on its own.
        if (payload.success === false) {
            return Ext.Promise.reject(payload.error || 'Request failed');
        }

        return options.raw ? payload : payload.data;
    },

    // -- Convenience wrappers ------------------------------------------------

    get: function (url, params, options) {
        return this.request(Ext.apply({ url: url, method: 'GET', params: params }, options));
    },

    post: function (url, data, options) {
        return this.request(Ext.apply({ url: url, method: 'POST', data: data }, options));
    },

    put: function (url, data, options) {
        return this.request(Ext.apply({ url: url, method: 'PUT', data: data }, options));
    },

    del: function (url, options) {
        return this.request(Ext.apply({ url: url, method: 'DELETE' }, options));
    },

    // -- Session -------------------------------------------------------------

    /**
     * Exchange the refresh token for a new access token. Concurrent callers
     * share one in-flight request rather than each starting their own, which
     * matters because the server rotates refresh tokens single-use: two
     * parallel refreshes would invalidate each other.
     */
    refresh: function () {
        var me = this,
            session = Stayio.util.Session;

        if (me.refreshPromise) {
            return me.refreshPromise;
        }

        me.refreshPromise = me.send({
            url: '/auth/refresh',
            method: 'POST',
            skipAuth: true,
            data: { refresh_token: session.getRefreshToken() }
        }).then(function (response) {
            var payload = Ext.decode(response.responseText || '{}', true) || {},
                tokens = payload.data || payload;

            if (!tokens || !tokens.access_token) {
                return Ext.Promise.reject('Malformed refresh response');
            }

            session.save(tokens);
            me.refreshPromise = null;

            return tokens.access_token;
        }, function (response) {
            me.refreshPromise = null;

            return Ext.Promise.reject(response);
        });

        return me.refreshPromise;
    },

    login: function (username, password) {
        var session = Stayio.util.Session;

        return this.request({
            url: '/auth/login',
            method: 'POST',
            skipAuth: true,
            raw: true,
            data: { username: username, password: password, device: 'web' }
        }).then(function (payload) {
            var data = payload.data || payload;

            session.save({
                access_token: data.access_token,
                refresh_token: data.refresh_token,
                expires_in: data.expires_in
            }, data.user);

            return data.user;
        });
    },

    logout: function () {
        var session = Stayio.util.Session;

        // Clear locally regardless of the server's answer: a failed logout
        // must not leave the user apparently signed in.
        return this.post('/auth/logout').then(
            function () {
                session.clear();
            },
            function () {
                session.clear();
            }
        );
    },

    onSessionExpired: function () {
        var me = this;

        Stayio.util.Session.clear();

        if (me.sessionExpiredShown) {
            return;
        }

        me.sessionExpiredShown = true;

        Ext.Msg.show({
            title: 'Session expired',
            message: 'Your session has ended. Please sign in again.',
            buttons: Ext.Msg.OK,
            icon: Ext.Msg.WARNING,
            fn: function () {
                me.sessionExpiredShown = false;
                me.fireEvent('sessionexpired', me);
                Ext.util.History.add('login');
                window.location.reload();
            }
        });
    },

    // -- Errors --------------------------------------------------------------

    /**
     * Turn a failed response into a message, surfacing it where appropriate.
     * @private
     */
    handle: function (response) {
        var message = this.describe(response);

        if (response && response.status === 403) {
            Ext.toast({
                html: message,
                title: 'Not permitted',
                align: 't',
                timeout: 4000
            });
        }

        return message;
    },

    /**
     * Best available human-readable description of a failure.
     * @private
     */
    describe: function (response) {
        var payload;

        if (!response) {
            return 'No response from the server.';
        }

        // status 0 means the request never completed: offline, DNS, or CORS.
        if (response.status === 0 || response.timedout) {
            return 'Cannot reach the server. Check your connection.';
        }

        payload = Ext.decode(response.responseText || '{}', true);

        if (payload) {
            if (payload.error) {
                return payload.error;
            }

            // Validation failures arrive as {errors: {field: message}}.
            if (payload.errors) {
                return Ext.Object.getValues(payload.errors).join('\n');
            }
        }

        if (response.status === 403) {
            return 'You do not have permission to do that.';
        }

        if (response.status === 404) {
            return 'Not found.';
        }

        if (response.status >= 500) {
            return 'The server encountered an error. Please try again.';
        }

        return response.statusText || 'Request failed.';
    }
});
