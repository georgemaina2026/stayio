/**
 * Night audit behaviour.
 *
 * The close button stays disabled until pre-flight has run, so the auditor
 * cannot commit a day they have not looked at. When pre-flight finds problems
 * the button is still offered, but relabelled and the confirmation says exactly
 * what is being overridden — the API records `forced` on the log row either way.
 */
Ext.define('Stayio.view.nightaudit.NightAuditController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.nightaudit',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        this.onPreflight();
        this.loadHistory();
    },

    // -- Pre-flight ----------------------------------------------------------

    onPreflight: function () {
        var me = this,
            view = me.getView();

        view.mask('Running pre-flight checks…');

        Stayio.util.Api.get('/night-audit/preflight').then(function (data) {
            view.unmask();
            me.preflight = data;

            me.renderPreflight(data);
            me.renderSnapshot(data.snapshot || {});

            view.down('#auditTitle').setHtml(
                'Night Audit &nbsp;<span class="stayio-muted">closing business date '
                + Ext.String.htmlEncode(data.business_date) + '</span>'
            );

            var button = view.down('#runBtn');

            button.enable();
            button.setText(data.has_errors ? 'Close anyway' : 'Close the day');
        }, function (message) {
            view.unmask();
            view.down('#preflightPanel').setHtml(
                '<div class="stayio-login-error">' + Ext.String.htmlEncode(message) + '</div>'
            );
        });
    },

    renderPreflight: function (data) {
        var panel = this.getView().down('#preflightPanel'),
            html;

        if (!data.has_errors) {
            html = '<div class="na-ok"><b>&#10003; Pre-flight passed.</b> '
                + 'Nothing is blocking the close.</div>';
        } else {
            html = '<div class="na-blocked"><b>&#9888; '
                + data.issues.length + ' issue'
                + (data.issues.length === 1 ? '' : 's') + ' found</b><ul>'
                + Ext.Array.map(data.issues, function (issue) {
                    return '<li>' + Ext.String.htmlEncode(issue) + '</li>';
                }).join('')
                + '</ul><span class="stayio-muted">Closing over these is recorded '
                + 'against your name on the audit log.</span></div>';
        }

        panel.setHtml(html);
    },

    renderSnapshot: function (snapshot) {
        var F = Stayio.util.Formatters,
            panel = this.getView().down('#snapshotPanel'),
            revenue = snapshot.revenue || [],
            rows = [];

        Ext.each(revenue, function (line) {
            // Payments are a credit against what was charged, not revenue;
            // showing them in the same column would double-count the night.
            var isPayment = line.department_code === 'PAYMENT';

            rows.push('<tr><td>' + Ext.String.htmlEncode(F.humanize(line.department_code))
                + (isPayment ? ' <span class="stayio-muted">(settlement)</span>' : '')
                + '</td><td class="na-num">' + F.money(Math.abs(line.net)) + '</td></tr>');
        });

        panel.setHtml(
            '<div class="na-cards">'
            + me_card('Occupancy', snapshot.occupancy_pct + '%',
                (snapshot.occupied_rooms || 0) + ' of ' + (snapshot.sellable_rooms || 0) + ' sellable')
            + me_card('Average daily rate', F.currency(snapshot.adr || 0), 'per occupied room')
            + me_card('Revenue tonight', F.currency(snapshot.total_revenue || 0), 'excluding settlements')
            + '</div>'
            + (rows.length
                ? '<div class="stayio-section-title" style="margin-top:16px">Revenue by department</div>'
                    + '<table class="na-table">' + rows.join('') + '</table>'
                : '<div class="stayio-muted" style="margin-top:16px">Nothing posted for this date yet.</div>')
        );

        function me_card(label, value, sub) {
            return '<div class="na-card"><span class="na-label">' + label + '</span>'
                + '<span class="na-value">' + value + '</span>'
                + '<span class="na-sub">' + sub + '</span></div>';
        }
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    // -- Running -------------------------------------------------------------

    onRun: function () {
        var me = this,
            blocked = me.preflight && me.preflight.has_errors,
            message = blocked
                ? 'Pre-flight found ' + me.preflight.issues.length + ' issue'
                    + (me.preflight.issues.length === 1 ? '' : 's')
                    + '.<br><br>Closing the day will post room revenue to every in-house '
                    + 'folio and advance the business date. This cannot be undone here, '
                    + 'and the override is recorded against your name.<br><br>Continue?'
                : 'This posts room revenue and tax to every in-house folio, charges '
                    + 'no-shows, and advances the business date to '
                    + Ext.String.htmlEncode(me.nextDate()) + '.<br><br>Continue?';

        Ext.Msg.show({
            title: blocked ? 'Close over open issues?' : 'Close the business day',
            message: message,
            buttons: Ext.Msg.YESNO,
            buttonText: { yes: blocked ? 'Close anyway' : 'Close the day', no: 'Cancel' },
            icon: blocked ? Ext.Msg.WARNING : Ext.Msg.QUESTION,
            fn: function (choice) {
                if (choice === 'yes') {
                    me.doRun(!!blocked);
                }
            }
        });
    },

    nextDate: function () {
        if (!this.preflight) {
            return '';
        }

        var d = new Date(this.preflight.business_date.replace(' ', 'T'));

        return Ext.Date.format(Ext.Date.add(d, Ext.Date.DAY, 1), 'Y-m-d');
    },

    doRun: function (force) {
        var me = this,
            view = me.getView();

        view.mask('Closing the day. Do not navigate away…');

        Stayio.util.Api.post('/night-audit/run', { force: force }).then(function (result) {
            view.unmask();
            me.showResult(result);
            me.onPreflight();
            me.loadHistory();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('The audit did not complete', message);
            me.loadHistory();
        });
    },

    showResult: function (result) {
        var rows = Ext.Array.map(result.steps || [], function (step) {
            var detail = [];

            Ext.Object.each(step, function (key, value) {
                if (key !== 'step') {
                    detail.push(Ext.String.htmlEncode(key.replace(/_/g, ' ')) + ': <b>'
                        + Ext.String.htmlEncode(String(value)) + '</b>');
                }
            });

            return '<tr><td>' + Ext.String.htmlEncode(step.step) + '</td><td>'
                + detail.join(' &middot; ') + '</td></tr>';
        });

        Ext.Msg.show({
            title: 'Day closed',
            message: '<b>' + Ext.String.htmlEncode(result.business_date) + '</b> is closed. '
                + 'The property is now trading on <b>'
                + Ext.String.htmlEncode(result.new_business_date) + '</b>.'
                + '<table class="na-table" style="margin-top:12px">' + rows.join('') + '</table>',
            buttons: Ext.Msg.OK,
            icon: Ext.Msg.INFO,
            maxWidth: 520
        });
    },

    loadHistory: function () {
        var grid = this.getView().down('#historyGrid');

        Stayio.util.Api.get('/night-audit/history').then(function (rows) {
            grid.getStore().loadData(rows || []);
        }, Ext.emptyFn);
    }
});
