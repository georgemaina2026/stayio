/**
 * The guest bill: ledger, running balance, and posting of charges and payments.
 *
 * Reversals are offered rather than edits, because the ledger is append-only —
 * a correction is an equal and opposite entry that leaves the original visible.
 * That is what lets the night audit prove a balance, so the UI must not imply
 * a transaction can be changed after the fact.
 */
Ext.define('Stayio.view.frontdesk.FolioWindow', {
    extend: 'Ext.window.Window',
    xtype: 'foliowindow',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    /** @cfg {Number} folioId Required. */
    folioId: null,

    /** @cfg {String} guestName Shown in the title while the folio loads. */
    guestName: '',

    title: 'Folio',
    modal: true,
    width: 780,
    height: 560,
    layout: 'border',

    /**
     * @event foliochanged
     * Fired after a charge, payment or reversal, so the opener can refresh.
     */

    initComponent: function () {
        var me = this;

        me.title = 'Folio — ' + Ext.String.htmlEncode(me.guestName || '');

        me.items = [{
            region: 'north',
            xtype: 'component',
            itemId: 'folioHeader',
            cls: 'stayio-folio-header',
            padding: 12,
            html: '<span class="stayio-muted">Loading…</span>'
        }, {
            region: 'center',
            xtype: 'grid',
            itemId: 'ledger',
            cls: 'stayio-grid-header',
            store: { fields: [], data: [] },
            columns: [
                { text: 'Date', dataIndex: 'tx_date', width: 140 },
                { text: 'Dept', dataIndex: 'department_code', width: 90 },
                { text: 'Description', dataIndex: 'description', flex: 1, minWidth: 200,
                  renderer: Ext.String.htmlEncode },
                { text: 'Reference', dataIndex: 'reference', width: 130,
                  renderer: Ext.String.htmlEncode },
                { text: 'Charge', dataIndex: 'debit', width: 105, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderAmount' },
                { text: 'Payment', dataIndex: 'credit', width: 105, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderAmount' }
            ],
            viewConfig: {
                getRowClass: function (record) {
                    // A reversal and the row it cancels both stay on the bill;
                    // greying the pair keeps them from reading as real activity.
                    return record.get('reverses_id') ? 'stayio-row-reversed' : '';
                }
            }
        }];

        me.buttons = [{
            text: 'Post Charge',
            iconCls: 'x-fa fa-plus',
            hidden: !Stayio.util.Session.can('folio.post'),
            handler: function () { me.promptCharge(); }
        }, {
            text: 'Take Payment',
            iconCls: 'x-fa fa-money-bill',
            cls: 'stayio-btn-primary',
            hidden: !Stayio.util.Session.can('folio.payment'),
            handler: function () { me.promptPayment(); }
        }, {
            text: 'Reverse Entry',
            iconCls: 'x-fa fa-rotate-left',
            hidden: !Stayio.util.Session.can('folio.adjust'),
            handler: function () { me.promptReversal(); }
        },
            '->',
        {
            text: 'Close',
            handler: function () { me.close(); }
        }];

        me.callParent(arguments);

        me.on('afterrender', me.loadFolio, me);
    },

    // -- Loading -------------------------------------------------------------

    loadFolio: function () {
        var me = this;

        me.mask('Loading folio…');

        Stayio.util.Api.get('/folios/' + me.folioId).then(function (folio) {
            me.unmask();
            me.folio = folio;

            me.down('#ledger').getStore().loadData(folio.transactions || []);
            me.renderHeader(folio);
        }, function (message) {
            me.unmask();
            Ext.Msg.alert('Could not load the folio', message);
        });
    },

    renderHeader: function (folio) {
        var balance = parseFloat(folio.balance || 0),
            F = Stayio.util.Formatters;

        this.down('#folioHeader').setHtml(
            '<div class="stayio-folio-grid">'
            + '<div><span class="stayio-muted">Folio</span><b>'
            + Ext.String.htmlEncode(folio.folio_number || '') + '</b></div>'
            + '<div><span class="stayio-muted">Guest</span><b>'
            + Ext.String.htmlEncode(folio.guest_name || '') + '</b></div>'
            + '<div><span class="stayio-muted">Room</span><b>'
            + Ext.String.htmlEncode(folio.room_numbers || '—') + '</b></div>'
            + '<div><span class="stayio-muted">Reservation</span><b>'
            + Ext.String.htmlEncode(folio.reservation_code || '—') + '</b></div>'
            + '<div><span class="stayio-muted">Status</span>'
            + F.roomStatus(folio.status) + '</div>'
            + '<div><span class="stayio-muted">Balance</span>'
            + '<b class="' + (balance > 0 ? 'stayio-debit-balance' : 'stayio-credit-balance') + '">'
            + F.currency(Math.abs(balance)) + (balance < 0 ? ' CR' : '') + '</b></div>'
            + '</div>'
        );
    },

    renderAmount: function (value) {
        var amount = parseFloat(value || 0);

        return amount ? Stayio.util.Formatters.money(amount) : '';
    },

    // -- Actions -------------------------------------------------------------

    promptCharge: function () {
        var me = this;

        Ext.create('Ext.window.Window', {
            title: 'Post a charge',
            modal: true,
            width: 380,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'combobox',
                reference: 'dept',
                fieldLabel: 'Department',
                labelAlign: 'top',
                value: 'F&B',
                editable: false,
                queryMode: 'local',
                displayField: 'label',
                valueField: 'code',
                store: {
                    fields: ['code', 'label'],
                    data: [
                        { code: 'F&B', label: 'Food & Beverage' },
                        { code: 'ROOM', label: 'Accommodation' },
                        { code: 'LAUNDRY', label: 'Laundry' },
                        { code: 'MINIBAR', label: 'Minibar' },
                        { code: 'CONF', label: 'Conference' },
                        { code: 'MISC', label: 'Miscellaneous' }
                    ]
                }
            }, {
                xtype: 'textfield',
                reference: 'desc',
                fieldLabel: 'Description',
                labelAlign: 'top',
                allowBlank: false
            }, {
                xtype: 'numberfield',
                reference: 'amount',
                fieldLabel: 'Amount',
                labelAlign: 'top',
                minValue: 0.01,
                decimalPrecision: 2,
                allowBlank: false
            }],
            buttons: [{
                text: 'Post',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        amount = win.lookup('amount').getValue(),
                        description = (win.lookup('desc').getValue() || '').trim();

                    if (!description || !amount) {
                        Ext.toast('Enter a description and an amount.');
                        return;
                    }

                    win.close();
                    me.post('/folios/' + me.folioId + '/charges', {
                        department_code: win.lookup('dept').getValue(),
                        description: description,
                        amount: amount
                    }, 'Posting charge…');
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    promptPayment: function () {
        var me = this,
            due = parseFloat((me.folio && me.folio.balance) || 0);

        Ext.create('Ext.window.Window', {
            title: 'Take a payment',
            modal: true,
            width: 380,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'component',
                cls: 'stayio-pay-due',
                html: 'Balance due <b>' + Stayio.util.Formatters.currency(Math.max(due, 0)) + '</b>'
            }, {
                xtype: 'combobox',
                reference: 'method',
                fieldLabel: 'Method',
                labelAlign: 'top',
                value: 'CASH',
                editable: false,
                queryMode: 'local',
                displayField: 'label',
                valueField: 'code',
                store: {
                    fields: ['code', 'label'],
                    data: [
                        { code: 'CASH', label: 'Cash' },
                        { code: 'MOBILE_MONEY', label: 'M-Pesa / mobile money' },
                        { code: 'CREDIT_CARD', label: 'Credit card' },
                        { code: 'DEBIT_CARD', label: 'Debit card' },
                        { code: 'BANK_TRANSFER', label: 'Bank transfer' }
                    ]
                }
            }, {
                xtype: 'numberfield',
                reference: 'amount',
                fieldLabel: 'Amount',
                labelAlign: 'top',
                value: Math.max(due, 0),
                minValue: 0.01,
                decimalPrecision: 2
            }, {
                xtype: 'textfield',
                reference: 'ref',
                fieldLabel: 'Reference (auth code, M-Pesa code)',
                labelAlign: 'top'
            }],
            buttons: [{
                text: 'Take payment',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        amount = win.lookup('amount').getValue();

                    if (!amount) {
                        Ext.toast('Enter an amount.');
                        return;
                    }

                    win.close();
                    me.post('/folios/' + me.folioId + '/payments', {
                        method: win.lookup('method').getValue(),
                        amount: amount,
                        reference: (win.lookup('ref').getValue() || '').trim() || undefined
                    }, 'Posting payment…');
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    promptReversal: function () {
        var me = this,
            record = me.down('#ledger').getSelection()[0];

        if (!record) {
            Ext.toast('Select the entry to reverse.');
            return;
        }

        if (record.get('reverses_id')) {
            Ext.Msg.alert('Already a reversal', 'That entry is itself a reversal.');
            return;
        }

        Ext.Msg.prompt('Reverse entry',
            'Reason for reversing "' + Ext.String.htmlEncode(record.get('description')) + '":',
            function (choice, reason) {
                if (choice !== 'ok' || !reason) {
                    return;
                }

                me.post('/folios/' + me.folioId + '/reverse', {
                    transaction_id: record.get('id'),
                    reason: reason
                }, 'Posting reversal…');
            });
    },

    /**
     * POST, then reload the folio and tell the opener the balance moved.
     * @private
     */
    post: function (url, body, busyText) {
        var me = this;

        me.mask(busyText);

        Stayio.util.Api.post(url, body).then(function () {
            me.unmask();
            me.loadFolio();
            me.fireEvent('foliochanged', me);
        }, function (message) {
            me.unmask();
            Ext.Msg.alert('Could not post that', message);
        });
    }
});
