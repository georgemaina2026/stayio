/** Controller for the Accounting module. */
Ext.define('ProtechPos.view.accounting.AccountingController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.accountingmain',

    requires: ['ProtechPos.store.ChartMaster'],

    init: function () {
        this.lookup('coaGrid').getStore().load();
        this.lookup('jeGrid').getStore().load();
        this.lookup('agingGrid').getStore().load();
        this.onRunTrialBalance();
        this.onRunPL();
        this.onRunBS();
        this.onRunLedger();
        // setup reference grids
        ['groupsGrid', 'sectionsGrid', 'termsGrid', 'transNosGrid'].forEach(function (ref) {
            var g = this.lookup(ref); if (g) g.getStore().load();
        }, this);
    },

    rangeLoad: function (gridRef, task, startRef, endRef) {
        var store = this.lookup(gridRef).getStore(),
            s = this.lookup(startRef).getValue(),
            e = this.lookup(endRef).getValue();
        store.getProxy().setExtraParams({
            task: task,
            startDate: s ? Ext.Date.format(s, 'Y-m-d') : '',
            endDate: e ? Ext.Date.format(e, 'Y-m-d') : ''
        });
        store.load();
    },

    onRunPL: function () { this.rangeLoad('plGrid', 'getProfitLoss', 'plStart', 'plEnd'); },
    onRunBS: function () { this.rangeLoad('bsGrid', 'getBalanceSheet', 'bsStart', 'bsEnd'); },
    onRunLedger: function () { this.rangeLoad('ledgerGrid', 'getGlLedgerTransactions', 'lgStart', 'lgEnd'); },

    onRunTrialBalance: function () {
        var store = this.lookup('tbGrid').getStore(),
            s = this.lookup('tbStart').getValue(),
            e = this.lookup('tbEnd').getValue();
        store.getProxy().setExtraParams({
            task: 'getTrialbalanceData',
            startDate: s ? Ext.Date.format(s, 'Y-m-d') : '',
            endDate: e ? Ext.Date.format(e, 'Y-m-d') : ''
        });
        store.load();
    },

    // ---- New GL account ----
    onNewAccount: function () {
        var me = this;
        var win = Ext.create('Ext.window.Window', {
            title: 'New GL Account', modal: true, width: 420, bodyPadding: 16, cls: 'pos-form-win',
            layout: 'anchor', defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'accountcode', fieldLabel: 'Account code', allowBlank: false },
                { xtype: 'textfield', name: 'accountname', fieldLabel: 'Account name', allowBlank: false },
                { xtype: 'textfield', name: 'groupname', fieldLabel: 'Group name' },
                {
                    xtype: 'combobox', name: 'acttype', fieldLabel: 'Type', editable: false,
                    store: ['Balance Sheet', 'Profit and Loss'], value: 'Balance Sheet'
                },
                {
                    xtype: 'button', text: 'ADD ACCOUNT', cls: 'pos-btn-primary', margin: '14 0 0 0',
                    handler: function () {
                        var vals = { task: 'saveGlAccount', formStatus: 'insert' };
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!vals.accountcode || !vals.accountname) { Ext.toast('Code and name required'); return; }
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/getAccountingFunctions.php', method: 'POST', params: vals,
                            callback: function (o, ok, resp) {
                                win.unmask();
                                var ok2 = /success/i.test(resp.responseText);
                                if (ok2) { win.close(); me.lookup('coaGrid').getStore().load(); Ext.toast('Account added'); }
                                else { Ext.Msg.alert('Error', 'Could not add account. It may already exist.'); }
                            }
                        });
                    }
                }
            ]
        });
        win.show();
    },

    // ---- New journal (double entry) ----
    onNewJournal: function () {
        var me = this;
        var lineStore = Ext.create('Ext.data.Store', {
            fields: ['accountcode', 'accountName', 'description',
                     { name: 'debit', type: 'float' }, { name: 'credit', type: 'float' }]
        });
        var refreshTotals = function () {
            var d = 0, c = 0;
            lineStore.each(function (r) { d += r.get('debit') || 0; c += r.get('credit') || 0; });
            var bal = Math.round((d - c) * 100) / 100;
            win.lookup('totals').setHtml(
                'Debits: <b>' + Ext.util.Format.number(d, '0,000.00') + '</b> &nbsp; ' +
                'Credits: <b>' + Ext.util.Format.number(c, '0,000.00') + '</b> &nbsp; ' +
                (bal === 0 && d > 0 ? '<span style="color:#14B8A6;font-weight:800;">BALANCED ✔</span>'
                                    : '<span style="color:#DC2626;font-weight:800;">Out of balance: ' + Ext.util.Format.number(bal, '0,000.00') + '</span>')
            );
        };
        lineStore.on('datachanged', refreshTotals);
        lineStore.on('update', refreshTotals);

        var win = Ext.create('Ext.window.Window', {
            title: 'New Journal Entry', modal: true, width: 720, height: 520, layout: 'border', cls: 'pos-form-win',
            referenceHolder: true,
            items: [
                {
                    xtype: 'form', region: 'north', bodyPadding: 12, border: false, layout: 'hbox',
                    defaults: { labelAlign: 'top', cls: 'pos-field', margin: '0 8 0 0' },
                    items: [
                        { xtype: 'textfield', reference: 'ref', fieldLabel: 'Reference', flex: 1 },
                        { xtype: 'datefield', reference: 'jdate', fieldLabel: 'Date', format: 'Y-m-d', value: new Date(), width: 150 }
                    ]
                },
                {
                    xtype: 'grid', region: 'center', reference: 'lines', store: lineStore, border: false,
                    tbar: [
                        {
                            xtype: 'combobox', reference: 'acct', emptyText: 'Account…', flex: 1,
                            store: { type: 'chartmaster', autoLoad: true }, valueField: 'accountcode', displayField: 'accountname',
                            queryMode: 'local', minChars: 1, typeAhead: true
                        },
                        { xtype: 'numberfield', reference: 'dr', emptyText: 'Debit', width: 100, minValue: 0 },
                        { xtype: 'numberfield', reference: 'cr', emptyText: 'Credit', width: 100, minValue: 0 },
                        {
                            xtype: 'button', text: 'Add', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini',
                            handler: function () {
                                var a = win.lookup('acct').getSelection();
                                if (!a) { Ext.toast('Pick an account'); return; }
                                var dr = win.lookup('dr').getValue() || 0, cr = win.lookup('cr').getValue() || 0;
                                if (dr <= 0 && cr <= 0) { Ext.toast('Enter a debit or credit'); return; }
                                lineStore.add({ accountcode: a.get('accountcode'), accountName: a.get('accountname'), description: win.lookup('ref') ? win.lookup('ref').getValue() : '', debit: dr, credit: cr });
                                win.lookup('acct').clearValue(); win.lookup('dr').setValue(null); win.lookup('cr').setValue(null);
                            }
                        }
                    ],
                    columns: [
                        { text: 'Code', dataIndex: 'accountcode', width: 90 },
                        { text: 'Account', dataIndex: 'accountName', flex: 1 },
                        { text: 'Debit', dataIndex: 'debit', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                        { text: 'Credit', dataIndex: 'credit', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                        { xtype: 'actioncolumn', width: 40, items: [{ iconCls: 'x-fa fa-trash', handler: function (g, r) { lineStore.removeAt(r); } }] }
                    ]
                },
                {
                    xtype: 'toolbar', region: 'south', ui: 'footer',
                    items: [
                        { xtype: 'component', reference: 'totals', html: 'Debits: 0.00 &nbsp; Credits: 0.00' },
                        '->',
                        { xtype: 'button', text: 'POST JOURNAL', cls: 'pos-btn-primary', handler: function () { me.postJournal(win, lineStore); } }
                    ]
                }
            ]
        });
        win.show();
        refreshTotals();
    },

    postJournal: function (win, lineStore) {
        var me = this;
        var d = 0, c = 0;
        lineStore.each(function (r) { d += r.get('debit') || 0; c += r.get('credit') || 0; });
        d = Math.round(d * 100) / 100; c = Math.round(c * 100) / 100;
        if (lineStore.getCount() < 2) { Ext.toast('A journal needs at least two lines'); return; }
        if (d <= 0 || d !== c) { Ext.Msg.alert('Not balanced', 'Debits must equal credits before posting.'); return; }

        var ref = win.lookup('ref').getValue() || '',
            jdate = Ext.Date.format(win.lookup('jdate').getValue() || new Date(), 'Y-m-d');
        var lines = [];
        lineStore.each(function (r) { lines.push(r.getData()); });

        win.mask('Posting…');
        // Save each line to the staging table, then process (which validates
        // balance, posts to account_journals + cashbook, and clears staging).
        var saveLine = function (i) {
            if (i >= lines.length) {
                Ext.Ajax.request({
                    url: 'pos/api/getAccountingFunctions.php', method: 'POST',
                    params: { task: 'processJournal', inputUser: localStorage.getItem('pos_UserName') || 'system' },
                    callback: function (o, ok, resp) {
                        win.unmask();
                        var r; try { r = Ext.decode(resp.responseText); } catch (e) { r = null; }
                        if (r && r.success) { win.close(); me.lookup('jeGrid').getStore().load(); Ext.toast('✅ Journal posted'); }
                        else { Ext.Msg.alert('Error', (r && r.msg) || 'Posting failed'); }
                    }
                });
                return;
            }
            var ln = lines[i];
            Ext.Ajax.request({
                url: 'pos/api/getAccountingFunctions.php', method: 'POST',
                params: {
                    task: 'saveJournalEntry',
                    accountcode: ln.accountcode, accountName: ln.accountName,
                    description: ln.description || ref, refrence: ref, inputDate: jdate,
                    type: '', bank_account: '', debit: ln.debit || 0, credit: ln.credit || 0
                },
                callback: function () { saveLine(i + 1); }
            });
        };
        saveLine(0);
    }
});
