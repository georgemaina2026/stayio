/**
 * Thin browser-side wrapper over the server's ITIMS proxy endpoints.
 *
 * Credentials never reach the browser: every call here hits a local PHP endpoint
 * which holds the client id/secret and signs the outbound request.
 */
Ext.define('Stayio.util.ITIMSClient', {
    singleton: true,
    alternateClassName: ['Stayio.ITIMSClient'],

    requires: ['Stayio.util.Constants'],

    endpoints: {
        config:     'api/itims/config.php',
        test:       'api/itims/test.php',
        submit:     'api/itims/submit.php',
        retry:      'api/itims/retry.php',
        synclog:    'api/itims/synclog.php',
        payload:    'api/itims/payload.php'
    },

    /**
     * Load the stored ITIMS configuration.
     * @param {Function} callback (success, data)
     * @param {Object} [scope]
     */
    loadConfig: function (callback, scope) {
        this.request(this.endpoints.config, { action: 'read' }, callback, scope);
    },

    /**
     * Persist the ITIMS configuration.
     */
    saveConfig: function (values, callback, scope) {
        this.request(this.endpoints.config, Ext.apply({ action: 'save' }, values), callback, scope);
    },

    /**
     * Ping the configured ITIMS endpoint and report reachability + auth.
     */
    testConnection: function (callback, scope) {
        this.request(this.endpoints.test, {}, callback, scope);
    },

    /**
     * Submit an arrival/departure/amendment for one reservation.
     * @param {Number} reservationId
     * @param {String} payloadType One of Constants.ITIMS_PAYLOAD_TYPES
     */
    submit: function (reservationId, payloadType, callback, scope) {
        this.request(this.endpoints.submit, {
            reservation_id: reservationId,
            payload_type: payloadType
        }, callback, scope);
    },

    /**
     * Re-send previously failed submissions.
     * @param {Number[]} logIds Empty/omitted retries every FAILED entry.
     */
    retry: function (logIds, callback, scope) {
        this.request(this.endpoints.retry, {
            log_ids: Ext.encode(logIds || [])
        }, callback, scope);
    },

    /**
     * Fetch the raw JSON that was (or would be) sent for a log entry.
     */
    getPayload: function (logId, callback, scope) {
        this.request(this.endpoints.payload, { log_id: logId }, callback, scope);
    },

    /**
     * Shared Ajax plumbing — normalises transport failures and API-level
     * `success: false` into a single callback signature.
     * @private
     */
    request: function (url, params, callback, scope) {
        Ext.Ajax.request({
            url: url,
            method: 'POST',
            params: params,
            timeout: 60000,
            success: function (response) {
                var result;

                try {
                    result = Ext.decode(response.responseText);
                } catch (e) {
                    Ext.callback(callback, scope, [false, { message: 'Malformed response from ITIMS proxy' }]);
                    return;
                }

                Ext.callback(callback, scope, [result.success !== false, result]);
            },
            failure: function (response) {
                Ext.callback(callback, scope, [false, {
                    message: 'ITIMS request failed (HTTP ' + response.status + ')'
                }]);
            }
        });
    }
});
