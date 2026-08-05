/**
 * Audit trail behaviour.
 *
 * Before/after are shown side by side rather than as one merged blob, because
 * the question being asked of an audit trail is almost always "what changed",
 * and a single column of new values does not answer it.
 */
Ext.define('Stayio.view.audit.AuditTrailController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.audit-trail',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters'],

    /** Actions worth highlighting: money, access, or an override. */
    NOTABLE: [
        'LOGIN_FAILED', 'USER_CREATED', 'USER_UPDATED', 'USER_SESSIONS_REVOKED',
        'FOLIO_REVERSAL', 'FOLIO_CHARGE', 'FOLIO_PAYMENT',
        'NIGHT_AUDIT_RUN', 'STOCK_ADJUSTMENT', 'STOCK_WASTE',
        'RESERVATION_CANCELLED', 'ITIMS_CONFIG_SAVED', 'OTA_MAPPING_SAVED'
    ],

    init: function () {
        this.callParent(arguments);

        this.getView().on('selectionchange', this.onSelected, this);
        this.getView().on('afterrender', this.load, this, { single: true });
    },

    load: function () {
        var me = this,
            view = me.getView(),
            params = { limit: 200 },
            entity = view.down('#entityFilter').getValue(),
            id = view.down('#entityId').getValue();

        if (entity) {
            params.entity_type = entity;
        }

        if (id) {
            params.entity_id = id;
        }

        view.mask('Loading the trail…');

        Stayio.util.Api.request({ url: '/audit-logs', params: params, raw: true })
            .then(function (payload) {
                view.unmask();
                view.getStore().loadData(payload.data || []);

                view.down('#auditSummary').setHtml(
                    '<span class="stayio-muted">Showing '
                    + (payload.data || []).length + ' of ' + (payload.total || 0)
                    + ' entries</span>'
                );
            }, function (message) {
                view.unmask();
                Ext.Msg.alert('Could not load the audit trail', message);
            });
    },

    onRefresh: function () { this.load(); },
    onFilterChange: function () { this.load(); },

    // -- Renderers -----------------------------------------------------------

    renderActor: function (value, meta, record) {
        if (value) {
            return Ext.String.htmlEncode(value);
        }

        // Trigger-written rows carry no user; saying so beats a blank cell.
        return '<span class="stayio-muted">'
            + Ext.String.htmlEncode(record.get('username') || 'system') + '</span>';
    },

    renderAction: function (value) {
        var notable = Ext.Array.contains(this.NOTABLE, value);

        return '<span class="stayio-pill stayio-status-'
            + (notable ? 'rush' : 'normal') + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    renderEntity: function (value, meta, record) {
        if (!value) {
            return '<span class="stayio-muted">—</span>';
        }

        return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value))
            + (record.get('entity_id') ? ' <b>#' + record.get('entity_id') + '</b>' : '');
    },

    renderValues: function (value, meta) {
        if (!value || Ext.Object.isEmpty(value)) {
            return '<span class="stayio-muted">—</span>';
        }

        var parts = [];

        Ext.Object.each(value, function (key, v) {
            var text = Ext.isObject(v) || Ext.isArray(v) ? Ext.encode(v) : String(v);

            parts.push(Ext.String.htmlEncode(key.replace(/_/g, ' ')) + ': <b>'
                + Ext.String.htmlEncode(text) + '</b>');
        });

        var html = parts.join(' · ');

        // The full value on hover, since a cell truncates.
        meta.tdAttr = 'data-qtip="' + Ext.String.htmlEncode(html.replace(/<\/?b>/g, '')) + '"';

        return html;
    },

    renderIp: function (value) {
        return value ? Ext.String.htmlEncode(value) : '<span class="stayio-muted">—</span>';
    },

    // -- Detail --------------------------------------------------------------

    onSelected: function (grid, selected) {
        this.getView().down('#detailBtn').setDisabled(!selected || !selected.length);
    },

    onShowDetail: function () {
        var record = this.getView().getSelection()[0];

        if (!record) {
            return;
        }

        var F = Stayio.util.Formatters,
            rows = [];

        function row(label, value) {
            rows.push('<tr><td>' + label + '</td><td>' + value + '</td></tr>');
        }

        row('When', Ext.String.htmlEncode(record.get('created_at')));
        row('Who', Ext.String.htmlEncode(record.get('full_name')
            || record.get('username') || 'system'));
        row('Action', Ext.String.htmlEncode(F.humanize(record.get('action'))));
        row('Entity', Ext.String.htmlEncode(F.humanize(record.get('entity_type') || '—'))
            + (record.get('entity_id') ? ' #' + record.get('entity_id') : ''));
        row('From', Ext.String.htmlEncode(record.get('ip_address') || '—'));
        row('Client', '<span style="font:11px/1.4 Consolas,monospace">'
            + Ext.String.htmlEncode(record.get('user_agent') || '—') + '</span>');

        function block(title, value) {
            return '<div class="stayio-section-title" style="margin-top:12px">' + title + '</div>'
                + '<pre style="margin:0;font:12px/1.5 Consolas,monospace;'
                + 'background:#F4F6F9;padding:10px;border-radius:4px">'
                + Ext.String.htmlEncode(value ? JSON.stringify(value, null, 2) : '—')
                + '</pre>';
        }

        Ext.create('Ext.window.Window', {
            title: 'Audit entry #' + record.get('id'),
            modal: true,
            width: 560,
            maxHeight: 620,
            scrollable: 'y',
            bodyPadding: 14,
            items: [{
                xtype: 'component',
                html: '<table class="na-table">' + rows.join('') + '</table>'
                    + block('Before', record.get('old_values'))
                    + block('After', record.get('new_values'))
            }],
            buttons: [{ text: 'Close', handler: function (b) { b.up('window').close(); } }]
        }).show();
    }
});
