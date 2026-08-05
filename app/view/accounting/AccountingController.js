/**
 * Accounting behaviour.
 *
 * Revenue and settlement are kept visually distinct throughout. They are not the
 * same quantity: revenue is what was charged in the period, settlement is what
 * was paid within it, and the two only match when nobody arrives or leaves
 * mid-month. Presenting one as the other is the easiest way to make a set of
 * books look wrong.
 */
Ext.define('Stayio.view.accounting.AccountingController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.accounting',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters'],

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        this.onThisMonth();
    },

    onThisMonth: function () {
        var business = (Stayio.propertySettings || {}).business_date || Ext.Date.format(new Date(), 'Y-m-d'),
            date = new Date(business.replace(' ', 'T'));

        this.setRange(Ext.Date.format(Ext.Date.getFirstDateOfMonth(date), 'Y-m-d'), business);
    },

    onToday: function () {
        var business = (Stayio.propertySettings || {}).business_date || Ext.Date.format(new Date(), 'Y-m-d');

        this.setRange(business, business);
    },

    setRange: function (from, to) {
        var view = this.getView();

        view.down('#fromDate').setValue(from);
        view.down('#toDate').setValue(to);

        this.load(from, to);
    },

    onApplyRange: function () {
        var view = this.getView(),
            from = view.down('#fromDate').getValue(),
            to = view.down('#toDate').getValue();

        if (!from || !to) {
            Ext.toast('Choose both dates.');
            return;
        }

        if (from > to) {
            Ext.toast('The start date is after the end date.');
            return;
        }

        this.load(Ext.Date.format(from, 'Y-m-d'), Ext.Date.format(to, 'Y-m-d'));
    },

    load: function (from, to) {
        var me = this,
            view = me.getView();

        view.mask('Loading the books…');

        Stayio.util.Api.get('/accounting', { from: from, to: to }).then(function (data) {
            view.unmask();
            me.data = data;

            view.down('#dailyGrid').getStore().loadData(data.daily || []);
            view.down('#deptGrid').getStore().loadData(data.departments || []);
            view.down('#ledgerGrid').getStore().loadData(data.guest_ledger || []);

            me.renderSummary(data);
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not load the accounts', message);
        });
    },

    renderSummary: function (d) {
        var F = Stayio.util.Formatters,
            totals = d.totals || {},
            tax = d.tax || {},
            owed = 0;

        Ext.each(d.guest_ledger || [], function (row) {
            owed += parseFloat(row.balance || 0);
        });

        this.getView().down('#acctSummary').setHtml(
            '<div class="na-cards">'
            + this.card('Revenue', F.currency(totals.revenue || 0),
                Ext.String.htmlEncode(d.from) + ' to ' + Ext.String.htmlEncode(d.to))
            + this.card('Settled', F.currency(totals.settled || 0), 'received in the period')
            + this.card(Ext.String.htmlEncode(d.tax_label || 'Tax') + ' collected',
                F.currency(tax.total || 0), (tax.entries || 0) + ' postings')
            + this.card('Outstanding', F.currency(owed),
                (d.guest_ledger || []).length + ' open folios')
            + '</div>'
        );
    },

    card: function (label, value, sub) {
        return '<div class="na-card"><span class="na-label">' + label + '</span>'
            + '<span class="na-value">' + value + '</span>'
            + '<span class="na-sub">' + sub + '</span></div>';
    },

    // -- Renderers -----------------------------------------------------------

    renderMoney: function (value) {
        var n = parseFloat(value || 0);

        return n ? Stayio.util.Formatters.money(n) : '<span class="stayio-muted">—</span>';
    },

    renderStrong: function (value) {
        var n = parseFloat(value || 0);

        return '<b>' + Stayio.util.Formatters.money(n) + '</b>';
    },

    /**
     * Settlement is shown in a different colour from revenue so the two columns
     * are never read as additive.
     */
    renderSettled: function (value) {
        var n = parseFloat(value || 0);

        return n
            ? '<span class="stayio-credit-balance">' + Stayio.util.Formatters.money(n) + '</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderDepartment: function (value, meta, record) {
        var label = Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value));

        return record.get('is_settlement')
            ? label + ' <span class="stayio-pill stayio-status-checked_out">settlement</span>'
            : label;
    },

    renderState: function (value) {
        return value ? Stayio.util.Formatters.roomStatus(value) : '';
    },

    renderAge: function (value, meta, record) {
        if (record.get('reservation_status') === 'CHECKED_IN') {
            return '<span class="stayio-muted">in house</span>';
        }

        var days = parseInt(value, 10);

        if (isNaN(days) || days < 0) {
            return '';
        }

        return days === 0
            ? 'today'
            : '<span class="stayio-debit-balance">' + days + ' day'
                + (days === 1 ? '' : 's') + '</span>';
    },

    renderBalance: function (value) {
        var n = parseFloat(value || 0);

        return '<span class="' + (n > 0 ? 'stayio-debit-balance' : 'stayio-credit-balance') + '">'
            + Stayio.util.Formatters.money(Math.abs(n)) + (n < 0 ? ' CR' : '') + '</span>';
    }
});
