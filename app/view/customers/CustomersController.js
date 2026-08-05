/**
 * Credit customer behaviour.
 *
 * The credit limit is enforced server-side, but it is surfaced here too — an
 * "Available" column and a warning row colour — because discovering the limit
 * only when an invoice is refused wastes everyone's time.
 */
Ext.define('Stayio.view.customers.CustomersController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.customers',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'customers-panel #customerGrid': { selectionchange: 'onSelected' }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
        this.getView().on('tabchange', this.onTabChange, this);
    },

    onReady: function () {
        this.load();
    },

    onTabChange: function (tabs, newTab) {
        if (newTab.getItemId() === 'agingGrid') {
            this.onRefreshAging();
        }
    },

    // -- Loading -------------------------------------------------------------

    load: function () {
        var me = this,
            grid = me.getView().down('#customerGrid'),
            search = me.getView().down('#searchField').getValue();

        grid.mask('Loading accounts…');

        Stayio.util.Api.get('/customers', search ? { search: search } : {})
            .then(function (rows) {
                grid.unmask();
                grid.getStore().loadData(rows || []);
                me.renderSummary(rows || []);
            }, function (message) {
                grid.unmask();
                Ext.Msg.alert('Could not load accounts', message);
            });
    },

    renderSummary: function (rows) {
        var F = Stayio.util.Formatters,
            owed = 0,
            overdue = 0,
            atLimit = 0;

        Ext.each(rows, function (row) {
            owed += parseFloat(row.balance || 0);
            overdue += parseFloat(row.overdue || 0);

            if (parseFloat(row.credit_limit) > 0
                && parseFloat(row.credit_available) <= 0) {
                atLimit++;
            }
        });

        this.getView().down('#customerSummary').setHtml(
            '<span class="stayio-pill stayio-status-occupied">Accounts: <b>'
            + rows.length + '</b></span> &nbsp;'
            + '<span class="stayio-muted">Owed ' + F.currency(owed) + '</span>'
            + (overdue > 0
                ? ' &nbsp;<span class="stayio-pill stayio-status-no_show">Overdue: <b>'
                    + F.money(overdue) + '</b></span>' : '')
            + (atLimit > 0
                ? ' &nbsp;<span class="stayio-pill stayio-status-vacant_dirty">At limit: <b>'
                    + atLimit + '</b></span>' : '')
        );
    },

    onRefresh: function () { this.load(); },
    onSearchChange: function () { this.load(); },

    onRefreshAging: function () {
        var me = this,
            grid = me.getView().down('#agingGrid');

        Stayio.util.Api.get('/customers/aging').then(function (data) {
            grid.getStore().loadData(data.customers || []);

            var F = Stayio.util.Formatters,
                t = data.totals || {};

            grid.down('#agingSummary').setHtml(
                '<span class="stayio-muted">Not yet due ' + F.money(t.current_due || 0)
                + '</span> &nbsp;'
                + '<span class="stayio-accent">1–30: ' + F.money(t.days_1_30 || 0) + '</span> &nbsp;'
                + '<span class="stayio-accent">31–60: ' + F.money(t.days_31_60 || 0) + '</span> &nbsp;'
                + '<span class="stayio-debit-balance">Over 60: '
                + F.money(t.days_60_plus || 0) + '</span> &nbsp;'
                + '<b>Total ' + F.currency(t.balance || 0) + '</b>'
            );
        }, Ext.emptyFn);
    },

    // -- Renderers -----------------------------------------------------------

    renderType: function (value) {
        var tone = {
            NGO: 'clean', GOVERNMENT: 'inspected', TRAVEL_AGENT: 'occupied',
            CORPORATE: 'normal', EVENT_CLIENT: 'rush', INDIVIDUAL: 'normal'
        }[value] || 'normal';

        return '<span class="stayio-pill stayio-status-' + tone + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    renderTerms: function (value) {
        var days = parseInt(value, 10);

        return isNaN(days) ? '' : days + 'd';
    },

    renderDiscount: function (value) {
        var n = parseFloat(value || 0);

        return n ? '<span class="stayio-accent">' + n + '%</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderMoney: function (value) {
        var n = parseFloat(value || 0);

        return n ? Stayio.util.Formatters.money(n) : '<span class="stayio-muted">—</span>';
    },

    renderStrong: function (value) {
        return '<b>' + Stayio.util.Formatters.money(parseFloat(value || 0)) + '</b>';
    },

    renderBalance: function (value, meta, record) {
        var n = parseFloat(value || 0),
            overdue = parseFloat(record.get('overdue') || 0);

        if (!n) {
            return '<span class="stayio-muted">settled</span>';
        }

        return '<span class="' + (overdue > 0 ? 'stayio-debit-balance' : '') + '">'
            + Stayio.util.Formatters.money(n) + '</span>';
    },

    /**
     * Headroom against the agreed limit. Zero is called out, because that is
     * when the next invoice will be refused.
     */
    renderAvailable: function (value, meta, record) {
        var limit = parseFloat(record.get('credit_limit') || 0),
            available = parseFloat(value || 0);

        if (limit <= 0) {
            return '<span class="stayio-pill stayio-status-cancelled">cash only</span>';
        }

        return available <= 0
            ? '<span class="stayio-debit-balance">at limit</span>'
            : Stayio.util.Formatters.money(available);
    },

    renderAging: function (value) {
        var n = parseFloat(value || 0);

        return n ? '<span class="stayio-accent">' + Stayio.util.Formatters.money(n) + '</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderAgingBad: function (value) {
        var n = parseFloat(value || 0);

        return n
            ? '<span class="stayio-debit-balance"><b>'
                + Stayio.util.Formatters.money(n) + '</b></span>'
            : '<span class="stayio-muted">—</span>';
    },

    // -- Selection -----------------------------------------------------------

    onSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            session = Stayio.util.Session;

        view.down('#editBtn').setDisabled(!record || !session.can('customer.manage'));
        view.down('#invoiceBtn').setDisabled(!record || !session.can('customer.invoice'));
        view.down('#paymentBtn').setDisabled(!record || !session.can('folio.payment'));
        view.down('#transferBtn').setDisabled(!record || !session.can('customer.invoice'));

        if (record) {
            this.showStatement(record.get('id'));
        } else {
            view.down('#statementPanel').setHtml(
                '<div class="stayio-muted">Select an account.</div>'
            );
        }
    },

    selected: function () {
        return this.getView().down('#customerGrid').getSelection()[0] || null;
    },

    showStatement: function (customerId) {
        var panel = this.getView().down('#statementPanel'),
            F = Stayio.util.Formatters;

        Stayio.util.Api.get('/customers/' + customerId).then(function (c) {
            var rows = Ext.Array.map(c.transactions || [], function (t) {
                var overdue = Number(t.days_overdue) > 0;

                return '<tr><td>' + Ext.String.htmlEncode(t.tx_date)
                    + '<br><span class="stayio-muted">'
                    + Ext.String.htmlEncode(t.reference || '') + '</span></td>'
                    + '<td>' + Ext.String.htmlEncode(t.description)
                    + (t.due_date
                        ? '<br><span class="' + (overdue ? 'stayio-debit-balance' : 'stayio-muted')
                            + '">due ' + Ext.String.htmlEncode(t.due_date)
                            + (overdue ? ' — ' + t.days_overdue + 'd late' : '') + '</span>'
                        : '') + '</td>'
                    + '<td class="na-num">'
                    + (parseFloat(t.debit) ? F.money(t.debit) : '') + '</td>'
                    + '<td class="na-num">'
                    + (parseFloat(t.credit)
                        ? '<span class="stayio-credit-balance">' + F.money(t.credit) + '</span>'
                        : '') + '</td>'
                    + '<td class="na-num"><b>' + F.money(t.running_balance) + '</b></td></tr>';
            });

            panel.setHtml(
                '<div class="stayio-section-title">' + Ext.String.htmlEncode(c.name) + '</div>'
                + '<div class="stayio-folio-grid" style="margin-bottom:12px">'
                + '<div><span>Code</span><b>' + Ext.String.htmlEncode(c.code) + '</b></div>'
                + '<div><span>Balance</span><b>' + F.currency(c.balance) + '</b></div>'
                + '<div><span>Limit</span><b>' + F.currency(c.credit_limit) + '</b></div>'
                + '<div><span>Terms</span><b>' + c.payment_terms_days + ' days</b></div>'
                + (c.rate_plan_code
                    ? '<div><span>Rate plan</span><b>'
                        + Ext.String.htmlEncode(c.rate_plan_code) + '</b></div>' : '')
                + (parseFloat(c.discount_percent)
                    ? '<div><span>Discount</span><b>' + c.discount_percent + '%</b></div>' : '')
                + '</div>'
                + (rows.length
                    ? '<table class="na-table"><tr class="dash-th"><td>Date</td><td>Detail</td>'
                        + '<td class="na-num">Charge</td><td class="na-num">Paid</td>'
                        + '<td class="na-num">Balance</td></tr>' + rows.join('') + '</table>'
                    : '<div class="stayio-muted">No activity on this account yet.</div>')
            );
        }, function (message) {
            panel.setHtml('<div class="stayio-login-error">'
                + Ext.String.htmlEncode(message) + '</div>');
        });
    },

    // -- Actions -------------------------------------------------------------

    onNewCustomer: function () { this.showForm(null); },

    onEditCustomer: function () {
        var record = this.selected();

        if (record) {
            this.showForm(record);
        }
    },

    showForm: function (record) {
        var me = this,
            isNew = !record;

        Ext.create('Ext.window.Window', {
            title: isNew ? 'New credit account' : 'Edit ' + record.get('name'),
            modal: true,
            width: 460,
            bodyPadding: 16,
            referenceHolder: true,
            scrollable: 'y',
            maxHeight: 580,
            layout: { type: 'vbox', align: 'stretch' },
            defaults: { labelAlign: 'top' },
            items: [
                { xtype: 'textfield', reference: 'name', fieldLabel: 'Account name',
                  value: record ? record.get('name') : '', allowBlank: false },
                { xtype: 'combobox', reference: 'customer_type', fieldLabel: 'Type',
                  editable: false, queryMode: 'local', displayField: 'label',
                  valueField: 'value',
                  value: record ? record.get('customer_type') : 'CORPORATE',
                  store: { fields: ['value', 'label'], data: [
                      { value: 'CORPORATE', label: 'Corporate' },
                      { value: 'TRAVEL_AGENT', label: 'Travel agent' },
                      { value: 'NGO', label: 'NGO' },
                      { value: 'GOVERNMENT', label: 'Government' },
                      { value: 'EVENT_CLIENT', label: 'Event client' },
                      { value: 'INDIVIDUAL', label: 'Individual' }
                  ] } },
                { xtype: 'textfield', reference: 'contact_person', fieldLabel: 'Contact person',
                  value: record ? record.get('contact_person') : '' },
                { xtype: 'textfield', reference: 'email', fieldLabel: 'Email',
                  value: record ? record.get('email') : '' },
                { xtype: 'textfield', reference: 'phone', fieldLabel: 'Phone',
                  value: record ? record.get('phone') : '' },
                { xtype: 'textfield', reference: 'kra_pin', fieldLabel: 'KRA PIN',
                  value: record ? record.get('kra_pin') : '' },
                { xtype: 'numberfield', reference: 'credit_limit',
                  fieldLabel: 'Credit limit (zero means cash only)',
                  minValue: 0, decimalPrecision: 2,
                  value: record ? record.get('credit_limit') : 0 },
                { xtype: 'numberfield', reference: 'payment_terms_days',
                  fieldLabel: 'Payment terms (days)', minValue: 0,
                  value: record ? record.get('payment_terms_days') : 30 },
                { xtype: 'numberfield', reference: 'discount_percent',
                  fieldLabel: 'Negotiated discount (%)', minValue: 0, maxValue: 100,
                  value: record ? record.get('discount_percent') : 0 }
            ],
            buttons: [{
                text: isNew ? 'Create account' : 'Save changes',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        body = {};

                    Ext.each(['name', 'customer_type', 'contact_person', 'email', 'phone',
                              'kra_pin', 'credit_limit', 'payment_terms_days',
                              'discount_percent'], function (field) {
                        var value = win.lookup(field).getValue();

                        if (value !== null && value !== '') {
                            body[field] = value;
                        }
                    });

                    if (!body.name) {
                        Ext.toast('A name is required.');
                        return;
                    }

                    win.close();

                    var request = isNew
                        ? Stayio.util.Api.post('/customers', body)
                        : Stayio.util.Api.put('/customers/' + record.get('id'), body);

                    request.then(function () {
                        Ext.toast({ html: isNew ? 'Account created.' : 'Saved.', align: 't' });
                        me.load();
                    }, function (message) {
                        Ext.Msg.alert('Could not save', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (b) { b.up('window').close(); }
            }]
        }).show();
    },

    onInvoice: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        var available = parseFloat(record.get('credit_available') || 0);

        Ext.create('Ext.window.Window', {
            title: 'Raise an invoice — ' + record.get('name'),
            modal: true,
            width: 400,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'component',
                cls: 'stayio-pay-due',
                html: 'Credit available <b>' + Stayio.util.Formatters.currency(available)
                    + '</b> of ' + Stayio.util.Formatters.currency(record.get('credit_limit'))
            }, {
                xtype: 'numberfield', reference: 'amount', fieldLabel: 'Amount',
                labelAlign: 'top', minValue: 0.01, decimalPrecision: 2, allowBlank: false
            }, {
                xtype: 'textfield', reference: 'description', fieldLabel: 'Description',
                labelAlign: 'top', allowBlank: false,
                emptyText: 'What is being invoiced'
            }],
            buttons: [{
                text: 'Raise invoice',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        amount = win.lookup('amount').getValue();

                    if (!amount || !win.lookup('description').getValue()) {
                        Ext.toast('Enter an amount and a description.');
                        return;
                    }

                    win.close();

                    Stayio.util.Api.post('/customers/' + record.get('id') + '/invoice', {
                        amount: amount,
                        description: win.lookup('description').getValue()
                    }).then(function () {
                        Ext.toast({ html: 'Invoice raised.', align: 't' });
                        me.load();
                        me.showStatement(record.get('id'));
                    }, function (message) {
                        Ext.Msg.alert('Could not raise the invoice', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (b) { b.up('window').close(); }
            }]
        }).show();
    },

    onPayment: function () {
        var me = this,
            record = me.selected(),
            owed = record ? parseFloat(record.get('balance') || 0) : 0;

        if (!record) {
            return;
        }

        Ext.create('Ext.window.Window', {
            title: 'Receive payment — ' + record.get('name'),
            modal: true,
            width: 390,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'component', cls: 'stayio-pay-due',
                html: 'Outstanding <b>' + Stayio.util.Formatters.currency(owed) + '</b>'
            }, {
                xtype: 'numberfield', reference: 'amount', fieldLabel: 'Amount',
                labelAlign: 'top', value: Math.max(owed, 0), minValue: 0.01,
                decimalPrecision: 2
            }, {
                xtype: 'combobox', reference: 'method', fieldLabel: 'Method',
                labelAlign: 'top', editable: false, queryMode: 'local',
                displayField: 'label', valueField: 'value', value: 'BANK_TRANSFER',
                store: { fields: ['value', 'label'], data: [
                    { value: 'BANK_TRANSFER', label: 'Bank transfer' },
                    { value: 'MOBILE_MONEY', label: 'M-Pesa / mobile money' },
                    { value: 'CHEQUE', label: 'Cheque' },
                    { value: 'CASH', label: 'Cash' },
                    { value: 'CARD', label: 'Card' }
                ] }
            }, {
                xtype: 'textfield', reference: 'reference',
                fieldLabel: 'Reference (transfer or cheque number)', labelAlign: 'top'
            }],
            buttons: [{
                text: 'Record payment',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        method = win.lookup('method').getValue();

                    win.close();

                    Stayio.util.Api.post('/customers/' + record.get('id') + '/payment', {
                        amount: win.lookup('amount').getValue(),
                        // CHEQUE settles into the bank account like a transfer;
                        // the API accepts the four it posts against.
                        method: method === 'CHEQUE' ? 'BANK_TRANSFER' : method,
                        reference: win.lookup('reference').getValue() || undefined
                    }).then(function () {
                        Ext.toast({ html: 'Payment recorded.', align: 't' });
                        me.load();
                        me.showStatement(record.get('id'));
                    }, function (message) {
                        Ext.Msg.alert('Could not record the payment', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (b) { b.up('window').close(); }
            }]
        }).show();
    },

    /**
     * Move an in-house guest's folio onto this account.
     *
     * This is how a corporate stay is settled: the guest checks out at zero
     * because the balance becomes the company's, invoiced on terms.
     */
    onTransferFolio: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/folios/in-house').then(function (folios) {
            var withBalance = Ext.Array.filter(folios || [], function (f) {
                return parseFloat(f.balance) > 0;
            });

            if (!withBalance.length) {
                Ext.Msg.alert('Nothing to transfer',
                    'No in-house guest currently has an outstanding balance.');
                return;
            }

            Ext.create('Ext.window.Window', {
                title: 'Bill a folio to ' + record.get('name'),
                modal: true,
                width: 470,
                bodyPadding: 16,
                referenceHolder: true,
                layout: { type: 'vbox', align: 'stretch' },
                items: [{
                    xtype: 'component', cls: 'stayio-muted',
                    html: 'The guest checks out at zero and this account is invoiced on '
                        + record.get('payment_terms_days') + '-day terms.',
                    margin: '0 0 12 0'
                }, {
                    xtype: 'combobox', reference: 'folio', fieldLabel: 'In-house folio',
                    labelAlign: 'top', editable: false, queryMode: 'local',
                    displayField: 'label', valueField: 'folio_id', allowBlank: false,
                    store: {
                        fields: ['folio_id', 'label', 'balance'],
                        data: Ext.Array.map(withBalance, function (f) {
                            return {
                                folio_id: f.folio_id,
                                balance: f.balance,
                                label: f.room_number + ' — ' + f.guest_name + '  ('
                                    + Stayio.util.Formatters.currency(f.balance) + ')'
                            };
                        })
                    },
                    listeners: {
                        select: function (combo, rec) {
                            combo.up('window').lookup('amount').setValue(rec.get('balance'));
                        }
                    }
                }, {
                    xtype: 'numberfield', reference: 'amount', fieldLabel: 'Amount to transfer',
                    labelAlign: 'top', minValue: 0.01, decimalPrecision: 2
                }],
                buttons: [{
                    text: 'Transfer',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            folio = win.lookup('folio').getSelection();

                        if (!folio) {
                            Ext.toast('Choose a folio.');
                            return;
                        }

                        win.close();

                        Stayio.util.Api.post('/customers/' + record.get('id') + '/invoice', {
                            amount: win.lookup('amount').getValue(),
                            folio_id: folio.get('folio_id'),
                            description: 'Folio transferred — ' + folio.get('label')
                        }).then(function () {
                            Ext.toast({
                                html: 'Transferred. The guest folio is now settled.',
                                align: 't'
                            });
                            me.load();
                            me.showStatement(record.get('id'));
                        }, function (message) {
                            Ext.Msg.alert('Could not transfer', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (b) { b.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load in-house folios', message);
        });
    }
});
