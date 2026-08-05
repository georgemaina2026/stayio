/**
 * Channels behaviour: OTA inbox, mappings, availability preview, ITIMS queue.
 */
Ext.define('Stayio.view.integrations.IntegrationsController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.integrations',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters'],

    control: {
        'integrations-panel #inboxGrid': { selectionchange: 'onInboxSelected' },
        'integrations-panel #itimsGrid': { selectionchange: 'onItimsSelected' }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        this.onRefreshInbox();
        this.onRefreshMappings();
        this.onRefreshPush();
        this.onRefreshItims();
    },

    // -- Renderers -----------------------------------------------------------

    renderChannel: function (value) {
        var label = {
            BOOKINGCOM: 'Booking.com', EXPEDIA: 'Expedia',
            AGODA: 'Agoda', TRIPCOM: 'Trip.com'
        }[value] || value;

        return '<span class="stayio-pill stayio-status-occupied">'
            + Ext.String.htmlEncode(label) + '</span>';
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderHumanised: function (value) {
        return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value));
    },

    renderMoney: function (value) {
        return Stayio.util.Formatters.money(value);
    },

    renderReservation: function (value) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-muted">not imported</span>';
    },

    renderRatePlan: function (value) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-muted">rack rate</span>';
    },

    renderAvailable: function (value, meta, record) {
        var n = Number(value);

        if (Number(record.get('stop_sell'))) {
            return '<span class="stayio-muted">closed</span>';
        }

        return n <= 0
            ? '<span class="stayio-debit-balance">0</span>'
            : '<b>' + n + '</b>';
    },

    renderStopSell: function (value) {
        return Number(value)
            ? '<span class="stayio-pill stayio-status-cancelled">closed</span>'
            : '<span class="stayio-muted">open</span>';
    },

    /**
     * Nationality is mandatory for ITIMS, so a missing one is called out here
     * rather than only failing at submission.
     */
    renderNationality: function (value) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-debit-balance">missing</span>';
    },

    renderNextRetry: function (value, meta, record) {
        if (record.get('sync_status') === 'ACKNOWLEDGED') {
            return '<span class="stayio-muted">—</span>';
        }

        return value ? Ext.String.htmlEncode(value) : '<span class="stayio-muted">—</span>';
    },

    // -- OTA inbox -----------------------------------------------------------

    onRefreshInbox: function () {
        var me = this,
            grid = me.getView().down('#inboxGrid');

        Stayio.util.Api.get('/ota/inbox').then(function (rows) {
            grid.getStore().loadData(rows || []);
        }, Ext.emptyFn);

        Stayio.util.Api.get('/ota/status').then(function (status) {
            var parts = ['<span class="stayio-muted">'
                + (status.mapped || 0) + ' room mappings</span>'];

            Ext.each(status.channels || [], function (c) {
                parts.push('<span class="stayio-pill stayio-status-occupied">'
                    + Ext.String.htmlEncode(c.ota_name) + ': '
                    + (Number(c.imported) || 0) + ' imported'
                    + (Number(c.pending) ? ', ' + c.pending + ' pending' : '')
                    + (Number(c.failed) ? ', ' + c.failed + ' failed' : '')
                    + '</span>');
            });

            grid.down('#otaSummary').setHtml(parts.join(' &nbsp;'));
        }, Ext.emptyFn);
    },

    onInboxSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null;

        view.down('#importBtn').setDisabled(!record || record.get('status') === 'IMPORTED');
        view.down('#payloadBtn').setDisabled(!record);
    },

    onImport: function () {
        var me = this,
            record = me.getView().down('#inboxGrid').getSelection()[0];

        if (!record) {
            return;
        }

        Stayio.util.Api.post('/ota/inbox/' + record.get('id') + '/import', {})
            .then(function (reservation) {
                Ext.toast({
                    html: 'Imported as ' + Ext.String.htmlEncode(reservation.reservation_code),
                    align: 't'
                });

                me.onRefreshInbox();
            }, function (message) {
                // The payload is kept and the reason stored, so this is
                // actionable rather than terminal.
                Ext.Msg.alert('Could not import', message
                    + '<br><br>The booking is kept. Fix the mapping and try again.');

                me.onRefreshInbox();
            });
    },

    onViewPayload: function () {
        var record = this.getView().down('#inboxGrid').getSelection()[0];

        if (!record) {
            return;
        }

        var raw = record.get('raw_payload'),
            pretty = raw;

        try {
            pretty = JSON.stringify(JSON.parse(raw), null, 2);
        } catch (e) {
            // Left as-is: an unparseable payload is exactly what someone
            // debugging an import needs to see verbatim.
        }

        Ext.create('Ext.window.Window', {
            title: 'Payload — ' + record.get('ota_reference'),
            modal: true,
            width: 620,
            height: 480,
            layout: 'fit',
            items: [{
                xtype: 'component',
                scrollable: true,
                padding: 12,
                html: '<pre style="margin:0;font:12px/1.5 Consolas,monospace">'
                    + Ext.String.htmlEncode(pretty) + '</pre>'
            }],
            buttons: [{ text: 'Close', handler: function (b) { b.up('window').close(); } }]
        }).show();
    },

    // -- Mappings ------------------------------------------------------------

    onRefreshMappings: function () {
        var grid = this.getView().down('#mappingGrid');

        Stayio.util.Api.get('/ota/mappings').then(function (rows) {
            grid.getStore().loadData(rows || []);
        }, Ext.emptyFn);
    },

    onAddMapping: function () {
        var me = this;

        Ext.Promise.all([
            Stayio.util.Api.get('/room-types'),
            Stayio.util.Api.get('/rate-plans')
        ]).then(function (results) {
            Ext.create('Ext.window.Window', {
                title: 'Map a channel room to ours',
                modal: true,
                width: 420,
                bodyPadding: 16,
                referenceHolder: true,
                layout: { type: 'vbox', align: 'stretch' },
                defaults: { labelAlign: 'top' },
                items: [
                    { xtype: 'combobox', reference: 'ota_name', fieldLabel: 'Channel',
                      editable: false, queryMode: 'local', displayField: 'label',
                      valueField: 'value', value: 'BOOKINGCOM',
                      store: { fields: ['value', 'label'], data: [
                          { value: 'BOOKINGCOM', label: 'Booking.com' },
                          { value: 'EXPEDIA', label: 'Expedia' },
                          { value: 'AGODA', label: 'Agoda' },
                          { value: 'TRIPCOM', label: 'Trip.com' }
                      ] } },
                    { xtype: 'textfield', reference: 'ota_room_id',
                      fieldLabel: 'Their room identifier', allowBlank: false,
                      emptyText: 'As it appears in their extranet' },
                    { xtype: 'combobox', reference: 'internal_room_type_id',
                      fieldLabel: 'Our room type', editable: false, queryMode: 'local',
                      displayField: 'label', valueField: 'id', allowBlank: false,
                      store: { fields: ['id', 'label'], data: Ext.Array.map(results[0] || [],
                          function (t) { return { id: t.id, label: t.code + ' — ' + t.name }; }) } },
                    { xtype: 'combobox', reference: 'internal_rate_plan_id',
                      fieldLabel: 'Rate plan (blank uses rack)', editable: false,
                      queryMode: 'local', displayField: 'label', valueField: 'id',
                      store: { fields: ['id', 'label'], data: Ext.Array.map(results[1] || [],
                          function (p) { return { id: p.id, label: p.code + ' — ' + (p.name || '') }; }) } }
                ],
                buttons: [{
                    text: 'Save mapping',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window');

                        if (!win.lookup('ota_room_id').getValue()
                            || !win.lookup('internal_room_type_id').getValue()) {
                            Ext.toast('Their room id and our room type are both required.');
                            return;
                        }

                        win.close();

                        Stayio.util.Api.post('/ota/mappings', {
                            ota_name: win.lookup('ota_name').getValue(),
                            ota_room_id: win.lookup('ota_room_id').getValue(),
                            internal_room_type_id: win.lookup('internal_room_type_id').getValue(),
                            internal_rate_plan_id: win.lookup('internal_rate_plan_id').getValue() || undefined
                        }).then(function () {
                            Ext.toast({ html: 'Mapping saved.', align: 't' });
                            me.onRefreshMappings();
                            me.onRefreshPush();
                        }, function (message) {
                            Ext.Msg.alert('Could not save the mapping', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (button) { button.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load room types', message);
        });
    },

    // -- Availability preview ------------------------------------------------

    onRefreshPush: function () {
        var view = this.getView(),
            grid = view.down('#pushGrid'),
            channel = view.down('#pushChannel').getValue();

        if (!channel || !grid) {
            return;
        }

        Stayio.util.Api.get('/ota/availability', { ota_name: channel, days: 30 })
            .then(function (rows) {
                grid.getStore().loadData(rows || []);
            }, Ext.emptyFn);
    },

    // -- ITIMS ---------------------------------------------------------------

    onRefreshItims: function () {
        var me = this,
            view = me.getView(),
            grid = view.down('#itimsGrid');

        Stayio.util.Api.get('/itims/log').then(function (rows) {
            grid.getStore().loadData(rows || []);
        }, Ext.emptyFn);

        Stayio.util.Api.get('/itims/status').then(function (status) {
            var config = status.config || {},
                header = view.down('#itimsHeader');

            header.setHtml(
                (config.is_active
                    ? '<div class="na-ok"><b>Reporting is on.</b> '
                        + Ext.String.htmlEncode(config.api_endpoint || '')
                        + (config.last_sync
                            ? ' · last sync ' + Ext.String.htmlEncode(config.last_sync)
                            : ' · never synced')
                        + '</div>'
                    : '<div class="na-blocked"><b>Reporting is off.</b> Arrivals are still '
                        + 'queued, so nothing is lost — they will send once this is '
                        + 'configured and enabled.</div>')
                + '<div class="na-cards" style="margin-top:12px">'
                + me.card('Pending', status.pending || 0, 'waiting to send')
                + me.card('Acknowledged', status.acknowledged || 0, 'accepted by ITIMS')
                + me.card('Failed', status.failed || 0, 'exhausted their retries')
                + '</div>'
            );
        }, Ext.emptyFn);
    },

    card: function (label, value, sub) {
        return '<div class="na-card"><span class="na-label">' + label + '</span>'
            + '<span class="na-value">' + value + '</span>'
            + '<span class="na-sub">' + sub + '</span></div>';
    },

    onItimsSelected: function (grid, selected) {
        var record = selected && selected.length ? selected[0] : null;

        this.getView().down('#retryBtn').setDisabled(
            !record || record.get('sync_status') === 'ACKNOWLEDGED'
        );
    },

    onFlushItims: function () {
        var me = this,
            view = me.getView();

        view.mask('Sending…');

        Stayio.util.Api.post('/itims/flush', {}).then(function (result) {
            view.unmask();

            Ext.toast({
                html: result.attempted
                    ? result.sent + ' of ' + result.attempted + ' sent'
                        + (result.failed ? ', ' + result.failed + ' failed' : '')
                    : 'Nothing was due.',
                align: 't',
                timeout: 4000
            });

            me.onRefreshItims();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not send', message);
        });
    },

    onRetryItims: function () {
        var me = this,
            record = me.getView().down('#itimsGrid').getSelection()[0];

        if (!record) {
            return;
        }

        Stayio.util.Api.post('/itims/log/' + record.get('id') + '/retry', {})
            .then(function () {
                Ext.toast({ html: 'Accepted by ITIMS.', align: 't' });
                me.onRefreshItims();
            }, function (message) {
                Ext.Msg.alert('Still failing', message
                    + '<br><br>The submission stays queued and will retry automatically.');
                me.onRefreshItims();
            });
    },

    onConfigureItims: function () {
        var me = this;

        Stayio.util.Api.get('/itims/config').then(function (config) {
            config = config || {};

            Ext.create('Ext.window.Window', {
                title: 'ITIMS configuration',
                modal: true,
                width: 460,
                bodyPadding: 16,
                referenceHolder: true,
                layout: { type: 'vbox', align: 'stretch' },
                defaults: { labelAlign: 'top' },
                items: [
                    { xtype: 'textfield', reference: 'api_endpoint', fieldLabel: 'API endpoint',
                      value: config.api_endpoint || '', allowBlank: false },
                    { xtype: 'combobox', reference: 'auth_type', fieldLabel: 'Authentication',
                      editable: false, queryMode: 'local', displayField: 'label',
                      valueField: 'value', value: config.auth_type || 'API_KEY',
                      store: { fields: ['value', 'label'], data: [
                          { value: 'API_KEY', label: 'API key' },
                          { value: 'BASIC', label: 'HTTP basic' },
                          { value: 'OAUTH2', label: 'OAuth 2.0' }
                      ] } },
                    { xtype: 'textfield', reference: 'property_code', fieldLabel: 'Property code',
                      value: config.property_code || '' },
                    { xtype: 'textfield', reference: 'api_key', fieldLabel: 'API key',
                      inputType: 'password',
                      // Never prefilled: the API does not return secrets.
                      emptyText: config.has_api_key ? 'Set — type to replace' : 'Not set' },
                    { xtype: 'textfield', reference: 'client_id', fieldLabel: 'Client id (OAuth/basic)' },
                    { xtype: 'textfield', reference: 'client_secret', fieldLabel: 'Client secret',
                      inputType: 'password',
                      emptyText: config.has_secret ? 'Set — type to replace' : 'Not set' },
                    { xtype: 'checkbox', reference: 'is_active',
                      boxLabel: 'Reporting enabled', checked: !!config.is_active }
                ],
                buttons: [{
                    text: 'Save',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            body = {
                                api_endpoint: win.lookup('api_endpoint').getValue(),
                                auth_type: win.lookup('auth_type').getValue(),
                                property_code: win.lookup('property_code').getValue() || undefined,
                                is_active: win.lookup('is_active').getValue() ? 1 : 0
                            };

                        // Only sent when typed, so saving without retyping a key
                        // does not wipe it.
                        Ext.each(['api_key', 'client_id', 'client_secret'], function (field) {
                            var value = win.lookup(field).getValue();

                            if (value) {
                                body[field] = value;
                            }
                        });

                        win.close();

                        Stayio.util.Api.request({
                            url: '/itims/config', method: 'PUT', data: body
                        }).then(function () {
                            Ext.toast({ html: 'Configuration saved.', align: 't' });
                            me.onRefreshItims();
                        }, function (message) {
                            Ext.Msg.alert('Could not save', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (button) { button.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the configuration', message);
        });
    }
});
