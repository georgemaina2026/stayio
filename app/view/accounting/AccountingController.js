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

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'accounting-panel #tbGrid': { selectionchange: 'onAccountSelected' },
        'accounting-panel #journalGrid': { selectionchange: 'onJournalSelected' }
    },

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
            me.loadLedger(from, to);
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

    // -- General ledger ------------------------------------------------------

    /**
     * The GL side, loaded for the same range as the operational report so the
     * two always describe the same period.
     */
    loadLedger: function (from, to) {
        var me = this,
            view = me.getView();

        Stayio.util.Api.get('/gl/profit-loss', { from: from, to: to })
            .then(function (pl) { me.renderProfitLoss(pl); }, Ext.emptyFn);

        Stayio.util.Api.get('/gl/trial-balance', { from: from, to: to })
            .then(function (tb) {
                view.down('#tbGrid').getStore().loadData(tb.accounts || []);

                // Debits must equal credits. Stating it beats leaving the reader
                // to add up two columns.
                view.down('#tbBalance').setHtml(tb.balanced
                    ? '<span class="stayio-credit-balance">Balanced — both sides '
                        + Stayio.util.Formatters.money(tb.total_debit) + '</span>'
                    : '<span class="stayio-debit-balance">OUT OF BALANCE by '
                        + Stayio.util.Formatters.money(Math.abs(tb.difference)) + '</span>');
            }, Ext.emptyFn);

        Stayio.util.Api.get('/gl/journals', { from: from, to: to })
            .then(function (rows) {
                view.down('#journalGrid').getStore().loadData(rows || []);
            }, Ext.emptyFn);
    },

    renderProfitLoss: function (pl) {
        var me = this,
            F = Stayio.util.Formatters,
            rows = [];

        function section(title) {
            rows.push('<tr class="dash-th"><td colspan="2">' + title + '</td></tr>');
        }

        function line(label, amount, strong) {
            rows.push('<tr' + (strong ? ' class="dash-tf"' : '') + '><td>'
                + Ext.String.htmlEncode(label) + '</td><td class="na-num">'
                + F.money(amount) + '</td></tr>');
        }

        section('Income');
        Ext.each(pl.income || [], function (i) {
            line(i.code + '  ' + i.name, i.amount);
        });
        line('Total income', pl.total_income, true);

        // Cost of sales is shown apart from operating expense so gross margin is
        // visible. Food cost and an insurance premium are not the same kind of
        // number and averaging them tells you nothing.
        var cos = Ext.Array.filter(pl.expense || [], function (e) {
                return String(e.code).charAt(0) === '5';
            }),
            opex = Ext.Array.filter(pl.expense || [], function (e) {
                return String(e.code).charAt(0) !== '5';
            });

        if (cos.length) {
            section('Cost of sales');
            Ext.each(cos, function (e) { line(e.code + '  ' + e.name, e.amount); });
            line('Total cost of sales', pl.cost_of_sales, true);
            line('Gross profit', pl.gross_profit, true);
        }

        if (opex.length) {
            section('Operating expenses');
            Ext.each(opex, function (e) { line(e.code + '  ' + e.name, e.amount); });
        }

        section('Result');
        line('Total expense', pl.total_expense, true);
        line('Net profit', pl.net_profit, true);

        this.getView().down('#plTab').setHtml(
            '<div class="na-cards" style="margin-bottom:14px">'
            + me.card('Income', F.currency(pl.total_income),
                Ext.String.htmlEncode(pl.from) + ' to ' + Ext.String.htmlEncode(pl.to))
            + me.card('Gross profit', F.currency(pl.gross_profit), 'after cost of sales')
            + me.card('Net profit', F.currency(pl.net_profit), 'margin ' + pl.margin_pct + '%')
            + '</div>'
            + '<table class="na-table" style="max-width:640px">' + rows.join('') + '</table>'
        );
    },

    renderAccountType: function (value) {
        var tone = {
            ASSET: 'inspected', LIABILITY: 'vacant_dirty', EQUITY: 'normal',
            INCOME: 'clean', EXPENSE: 'cancelled'
        }[value] || 'normal';

        return '<span class="stayio-pill stayio-status-' + tone + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    renderSource: function (value) {
        // A hand-keyed journal is worth distinguishing from an automatic one.
        return '<span class="stayio-pill stayio-status-'
            + (value === 'MANUAL' ? 'rush' : 'normal') + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    onAccountSelected: function (grid, selected) {
        this.getView().down('#accountLedgerBtn').setDisabled(!selected || !selected.length);
    },

    onJournalSelected: function (grid, selected) {
        var record = selected && selected.length ? selected[0] : null,
            view = this.getView();

        view.down('#viewJournalBtn').setDisabled(!record);

        // A reversal cannot itself be reversed; that would be an endless chain.
        view.down('#reverseJournalBtn').setDisabled(
            !record || !!record.get('reverses_id') || !Stayio.util.Session.can('gl.post')
        );
    },

    onAccountLedger: function () {
        var me = this,
            record = me.getView().down('#tbGrid').getSelection()[0],
            from = Ext.Date.format(me.getView().down('#fromDate').getValue(), 'Y-m-d'),
            to = Ext.Date.format(me.getView().down('#toDate').getValue(), 'Y-m-d');

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/gl/accounts/' + record.get('id') + '/ledger',
            { from: from, to: to }
        ).then(function (data) {
            var F = Stayio.util.Formatters,
                rows = Ext.Array.map(data.lines || [], function (l) {
                    return '<tr><td>' + Ext.String.htmlEncode(l.journal_date) + '</td>'
                        + '<td>' + Ext.String.htmlEncode(l.journal_number) + '</td>'
                        + '<td>' + Ext.String.htmlEncode(l.memo || l.journal_memo || '') + '</td>'
                        + '<td class="na-num">' + (parseFloat(l.debit) ? F.money(l.debit) : '') + '</td>'
                        + '<td class="na-num">' + (parseFloat(l.credit) ? F.money(l.credit) : '') + '</td>'
                        + '<td class="na-num"><b>' + F.money(l.running_balance) + '</b></td></tr>';
                });

            Ext.create('Ext.window.Window', {
                title: data.account.code + ' — ' + data.account.name,
                modal: true,
                width: 840,
                height: 540,
                scrollable: 'y',
                bodyPadding: 14,
                items: [{
                    xtype: 'component',
                    html: '<div class="na-cards" style="margin-bottom:12px">'
                        + me.card('Opening', F.currency(data.opening_balance), 'brought forward')
                        + me.card('Closing', F.currency(data.closing_balance), 'at period end')
                        + '</div>'
                        + '<table class="na-table"><tr class="dash-th"><td>Date</td>'
                        + '<td>Journal</td><td>Memo</td><td class="na-num">Debit</td>'
                        + '<td class="na-num">Credit</td><td class="na-num">Balance</td></tr>'
                        + (rows.length ? rows.join('')
                            : '<tr><td colspan="6" class="stayio-muted">'
                                + 'No movement in this period.</td></tr>')
                        + '</table>'
                }],
                buttons: [{ text: 'Close', handler: function (b) { b.up('window').close(); } }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the account', message);
        });
    },

    onViewJournal: function () {
        var record = this.getView().down('#journalGrid').getSelection()[0];

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/gl/journals/' + record.get('id')).then(function (j) {
            var F = Stayio.util.Formatters,
                rows = Ext.Array.map(j.lines || [], function (l) {
                    return '<tr><td>' + Ext.String.htmlEncode(l.account_code) + '  '
                        + Ext.String.htmlEncode(l.account_name) + '</td>'
                        + '<td class="na-num">' + (parseFloat(l.debit) ? F.money(l.debit) : '') + '</td>'
                        + '<td class="na-num">' + (parseFloat(l.credit) ? F.money(l.credit) : '')
                        + '</td></tr>';
                });

            Ext.create('Ext.window.Window', {
                title: j.journal_number + ' — ' + j.journal_date,
                modal: true,
                width: 640,
                bodyPadding: 14,
                scrollable: 'y',
                maxHeight: 560,
                items: [{
                    xtype: 'component',
                    html: '<div class="stayio-section-title">'
                        + Ext.String.htmlEncode(j.memo) + '</div>'
                        + '<table class="na-table"><tr class="dash-th"><td>Account</td>'
                        + '<td class="na-num">Debit</td><td class="na-num">Credit</td></tr>'
                        + rows.join('')
                        + '<tr class="dash-tf"><td>Totals</td><td class="na-num">'
                        + F.money(j.total_debit) + '</td><td class="na-num">'
                        + F.money(j.total_credit) + '</td></tr></table>'
                }],
                buttons: [{ text: 'Close', handler: function (b) { b.up('window').close(); } }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the journal', message);
        });
    },

    onReverseJournal: function () {
        var me = this,
            record = me.getView().down('#journalGrid').getSelection()[0];

        if (!record) {
            return;
        }

        Ext.Msg.prompt('Reverse journal',
            'Reason for reversing ' + Ext.String.htmlEncode(record.get('journal_number'))
            + '.<br><br>The original stays on the ledger and an equal, opposite '
            + 'journal is posted alongside it.',
            function (choice, reason) {
                if (choice !== 'ok' || !reason) {
                    return;
                }

                Stayio.util.Api.post('/gl/journals/' + record.get('id') + '/reverse',
                    { reason: reason }
                ).then(function (j) {
                    Ext.toast({ html: 'Posted ' + j.journal_number, align: 't' });
                    me.onApplyRange();
                }, function (message) {
                    Ext.Msg.alert('Could not reverse', message);
                });
            });
    },

    /**
     * Bring the ledger up to date from folio activity. Idempotent per day, so
     * the button says as much rather than making the user wonder.
     */
    onPostDay: function () {
        var me = this,
            view = me.getView(),
            from = Ext.Date.format(view.down('#fromDate').getValue(), 'Y-m-d'),
            to = Ext.Date.format(view.down('#toDate').getValue(), 'Y-m-d');

        view.mask('Posting to the ledger…');

        Stayio.util.Api.post('/gl/post-day', { from: from, to: to }).then(function (r) {
            view.unmask();

            Ext.toast({
                html: r.days + ' day' + (r.days === 1 ? '' : 's')
                    + ' processed. Already-posted days were skipped.',
                align: 't',
                timeout: 4500
            });

            me.onApplyRange();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not post', message);
        });
    },

    onNewJournal: function () {
        var me = this;

        Stayio.util.Api.get('/gl/accounts').then(function (accounts) {
            var accountData = Ext.Array.map(accounts || [], function (a) {
                    return { id: a.id, label: a.code + '  ' + a.name };
                }),
                store = Ext.create('Ext.data.Store', {
                    fields: ['account', 'debit', 'credit', 'memo'],
                    data: [
                        { account: null, debit: 0, credit: 0, memo: '' },
                        { account: null, debit: 0, credit: 0, memo: '' }
                    ]
                });

            function retotal(grid) {
                var debit = 0,
                    credit = 0;

                grid.getStore().each(function (r) {
                    debit += parseFloat(r.get('debit') || 0);
                    credit += parseFloat(r.get('credit') || 0);
                });

                var diff = Math.round((debit - credit) * 100) / 100,
                    label = grid.down('#jlBalance');

                if (label) {
                    label.setHtml(diff === 0 && debit > 0
                        ? '<span class="stayio-credit-balance">Balanced: '
                            + Stayio.util.Formatters.money(debit) + '</span>'
                        : '<span class="stayio-debit-balance">Out by '
                            + Stayio.util.Formatters.money(Math.abs(diff)) + '</span>');
                }
            }

            Ext.create('Ext.window.Window', {
                title: 'New journal entry',
                modal: true,
                width: 780,
                height: 480,
                layout: 'border',
                referenceHolder: true,
                items: [{
                    region: 'north',
                    xtype: 'container',
                    padding: 12,
                    layout: { type: 'hbox', align: 'stretch' },
                    defaults: { labelAlign: 'top', margin: '0 6 0 0' },
                    items: [
                        { xtype: 'textfield', reference: 'memo', fieldLabel: 'Memo',
                          flex: 1, allowBlank: false,
                          emptyText: 'What this entry is for' },
                        { xtype: 'datefield', reference: 'journal_date', fieldLabel: 'Date',
                          format: 'Y-m-d', width: 160, value: new Date() }
                    ]
                }, {
                    region: 'center',
                    xtype: 'grid',
                    itemId: 'jlGrid',
                    store: store,
                    plugins: { cellediting: { clicksToEdit: 1 } },
                    columns: [
                        { text: 'Account', dataIndex: 'account', flex: 1,
                          editor: { xtype: 'combobox', editable: true, anyMatch: true,
                                    forceSelection: true, queryMode: 'local',
                                    displayField: 'label', valueField: 'id',
                                    store: { fields: ['id', 'label'], data: accountData } },
                          renderer: function (v) {
                              var match = Ext.Array.findBy(accountData, function (a) {
                                  return a.id === v;
                              });

                              return match
                                  ? Ext.String.htmlEncode(match.label)
                                  : '<span class="stayio-muted">choose an account…</span>';
                          } },
                        { text: 'Debit', dataIndex: 'debit', width: 130, align: 'right',
                          editor: { xtype: 'numberfield', minValue: 0 },
                          renderer: function (v) {
                              return parseFloat(v) ? Stayio.util.Formatters.money(v) : '';
                          } },
                        { text: 'Credit', dataIndex: 'credit', width: 130, align: 'right',
                          editor: { xtype: 'numberfield', minValue: 0 },
                          renderer: function (v) {
                              return parseFloat(v) ? Stayio.util.Formatters.money(v) : '';
                          } },
                        { text: 'Memo', dataIndex: 'memo', width: 180, editor: {} }
                    ],
                    tbar: [{
                        text: 'Add line', iconCls: 'x-fa fa-plus',
                        handler: function (b) {
                            b.up('grid').getStore().add({
                                account: null, debit: 0, credit: 0, memo: ''
                            });
                        }
                    }, {
                        text: 'Remove', iconCls: 'x-fa fa-minus',
                        handler: function (b) {
                            var grid = b.up('grid'),
                                sel = grid.getSelection()[0];

                            // Two lines is the minimum for double entry.
                            if (sel && grid.getStore().getCount() > 2) {
                                grid.getStore().remove(sel);
                                retotal(grid);
                            }
                        }
                    },
                        '->',
                    {
                        xtype: 'component', itemId: 'jlBalance', cls: 'stayio-muted',
                        html: '<span class="stayio-muted">Enter both sides</span>'
                    }],
                    listeners: {
                        // Live balance, so an unbalanced journal is obvious here
                        // rather than only when the server refuses it.
                        edit: function (editor, context) {
                            retotal(context.grid);
                        }
                    }
                }],
                buttons: [{
                    text: 'Post journal',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            lines = [];

                        win.down('#jlGrid').getStore().each(function (r) {
                            var debit = parseFloat(r.get('debit')) || 0,
                                credit = parseFloat(r.get('credit')) || 0;

                            if (r.get('account') && (debit || credit)) {
                                lines.push({
                                    account: r.get('account'),
                                    debit: debit,
                                    credit: credit,
                                    memo: r.get('memo') || undefined
                                });
                            }
                        });

                        if (lines.length < 2) {
                            Ext.toast('A journal needs at least two completed lines.');
                            return;
                        }

                        if (!win.lookup('memo').getValue()) {
                            Ext.toast('Enter a memo so the entry can be understood later.');
                            return;
                        }

                        win.close();

                        Stayio.util.Api.post('/gl/journals', {
                            memo: win.lookup('memo').getValue(),
                            journal_date: Ext.Date.format(
                                win.lookup('journal_date').getValue(), 'Y-m-d'
                            ),
                            lines: lines
                        }).then(function (j) {
                            Ext.toast({ html: 'Posted ' + j.journal_number, align: 't' });
                            me.onApplyRange();
                        }, function (message) {
                            Ext.Msg.alert('Could not post the journal', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (b) { b.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the chart of accounts', message);
        });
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
