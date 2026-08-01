/**
 * Protech POS — Accounting module (GL / AP).
 * Tabs: Chart of Accounts, Trial Balance, Journal Entries, Supplier Aging.
 * Patient/consultant AR from the hospital system is intentionally excluded.
 */
Ext.define('ProtechPos.view.accounting.Accounting', {
    extend: 'Ext.tab.Panel',
    xtype: 'accountingmain',

    requires: [
        'ProtechPos.view.accounting.AccountingController',
        'ProtechPos.store.ChartMaster', 'ProtechPos.store.TrialBalance',
        'ProtechPos.store.JournalEntries', 'ProtechPos.store.SupplierAging'
    ],
    controller: 'accountingmain',
    cls: 'pos-tabs',
    tabBarPosition: 'top',

    items: [
        // ---- Chart of Accounts ----
        {
            title: 'Chart of Accounts', xtype: 'grid', reference: 'coaGrid', cls: 'pos-grid',
            store: { type: 'chartmaster' },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">📊 Chart of Accounts</b>' }, '->',
                { xtype: 'button', text: 'New Account', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onNewAccount' } ],
            columns: [
                { text: 'Code', dataIndex: 'accountcode', width: 110 },
                { text: 'Account Name', dataIndex: 'accountname', flex: 1 },
                { text: 'Group', dataIndex: 'groupname', width: 240 },
                { text: 'Type', dataIndex: 'acttype', width: 140 }
            ]
        },
        // ---- Trial Balance ----
        {
            title: 'Trial Balance', xtype: 'grid', reference: 'tbGrid', cls: 'pos-grid',
            store: { type: 'trialbalance' },
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">⚖️ Trial Balance</b>' }, '->',
                { xtype: 'datefield', reference: 'tbStart', fieldLabel: 'From', labelWidth: 34, width: 170, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
                { xtype: 'datefield', reference: 'tbEnd', fieldLabel: 'To', labelWidth: 24, width: 160, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunTrialBalance' }
            ],
            features: [{ ftype: 'summary' }],
            columns: [
                { text: 'Code', dataIndex: 'accountcode', width: 110, summaryRenderer: function () { return 'TOTAL'; } },
                { text: 'Account Name', dataIndex: 'accountname', flex: 1 },
                { text: 'Debit', dataIndex: 'total_debit', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'total_credit', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- Journal Entries ----
        {
            title: 'Journal Entries', xtype: 'grid', reference: 'jeGrid', cls: 'pos-grid',
            store: { type: 'journalentries' },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">📒 Journal Entries</b>' }, '->',
                { xtype: 'button', text: 'New Journal', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onNewJournal' } ],
            columns: [
                { text: 'Journal #', dataIndex: 'journalNo', width: 110 },
                { text: 'Date', dataIndex: 'journalDate', width: 120 },
                { text: 'Account', dataIndex: 'accountcode', width: 100 },
                { text: 'Description', dataIndex: 'description', flex: 1 },
                { text: 'Reference', dataIndex: 'reference', width: 140 },
                { text: 'Debit', dataIndex: 'debit', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'credit', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- Profit & Loss ----
        {
            title: 'Profit & Loss', xtype: 'grid', reference: 'plGrid', cls: 'pos-grid',
            store: {
                fields: ['group_name', 'account_name', 'account_type',
                         { name: 'total_debit', type: 'float' }, { name: 'total_credit', type: 'float' }, { name: 'balance', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getProfitLoss' }, reader: { type: 'json' } },
                groupField: 'group_name', autoLoad: false
            },
            features: [{ ftype: 'grouping', groupHeaderTpl: '{name}' }, { ftype: 'summary' }],
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">📉 Profit & Loss</b>' }, '->',
                { xtype: 'datefield', reference: 'plStart', fieldLabel: 'From', labelWidth: 34, width: 170, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
                { xtype: 'datefield', reference: 'plEnd', fieldLabel: 'To', labelWidth: 24, width: 160, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunPL' }
            ],
            columns: [
                { text: 'Account', dataIndex: 'account_name', flex: 1, renderer: function (v) { return v || '—'; } },
                { text: 'Debit', dataIndex: 'total_debit', width: 140, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'total_credit', width: 140, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Balance', dataIndex: 'balance', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- Balance Sheet ----
        {
            title: 'Balance Sheet', xtype: 'grid', reference: 'bsGrid', cls: 'pos-grid',
            store: {
                fields: ['group_name', 'account_name', 'account_type',
                         { name: 'total_debit', type: 'float' }, { name: 'total_credit', type: 'float' }, { name: 'balance', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getBalanceSheet' }, reader: { type: 'json' } },
                groupField: 'group_name', autoLoad: false
            },
            features: [{ ftype: 'grouping', groupHeaderTpl: '{name}' }],
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">🏛 Balance Sheet</b>' }, '->',
                { xtype: 'datefield', reference: 'bsStart', fieldLabel: 'From', labelWidth: 34, width: 170, format: 'Y-m-d', value: Ext.Date.getFirstDateOfYear ? Ext.Date.getFirstDateOfYear(new Date()) : new Date(new Date().getFullYear(), 0, 1) },
                { xtype: 'datefield', reference: 'bsEnd', fieldLabel: 'To', labelWidth: 24, width: 160, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunBS' }
            ],
            columns: [
                { text: 'Account', dataIndex: 'account_name', flex: 1, renderer: function (v) { return v || '—'; } },
                { text: 'Debit', dataIndex: 'total_debit', width: 140, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'total_credit', width: 140, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Balance', dataIndex: 'balance', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- GL Ledger summary ----
        {
            title: 'GL Ledger', xtype: 'grid', reference: 'ledgerGrid', cls: 'pos-grid',
            store: {
                fields: ['groupname', 'account', 'accountname',
                         { name: 'debit', type: 'float' }, { name: 'credit', type: 'float' }],
                proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getGlLedgerTransactions' }, reader: {
                    type: 'json',
                    transform: function (data) { return Ext.isArray(data) ? data.filter(function (r) { return r && r.accountname; }) : data; }
                } },
                groupField: 'groupname', autoLoad: false
            },
            features: [{ ftype: 'grouping', groupHeaderTpl: '{name}' }, { ftype: 'summary' }],
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">📚 GL Ledger balances</b>' }, '->',
                { xtype: 'datefield', reference: 'lgStart', fieldLabel: 'From', labelWidth: 34, width: 170, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
                { xtype: 'datefield', reference: 'lgEnd', fieldLabel: 'To', labelWidth: 24, width: 160, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRunLedger' }
            ],
            columns: [
                { text: 'Account', dataIndex: 'account', width: 100 },
                { text: 'Account Name', dataIndex: 'accountname', flex: 1 },
                { text: 'Debit', dataIndex: 'debit', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'credit', width: 150, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- Supplier Aging ----
        {
            title: 'Supplier Aging', xtype: 'grid', reference: 'agingGrid', cls: 'pos-grid',
            store: { type: 'supplieraging' },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">⏳ Supplier Aging (AP)</b>' } ],
            columns: [
                { text: 'Supplier', dataIndex: 'supplier', flex: 1 },
                { text: 'Trans Date', dataIndex: 'transDate', width: 110 },
                { text: 'Due Date', dataIndex: 'duedate', width: 110 },
                { text: 'Current', dataIndex: 'debit', width: 110, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: '30d', dataIndex: '_30', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: '60d', dataIndex: '_60', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: '90d', dataIndex: '_90', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: '90d+', dataIndex: 'Above90', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        },
        // ---- Setup (reference data) ----
        {
            title: 'Setup', xtype: 'tabpanel', reference: 'setupTabs', cls: 'pos-tabs', tabPosition: 'left', tabRotation: 0,
            items: [
                {
                    title: 'Account Groups', xtype: 'grid', reference: 'groupsGrid', cls: 'pos-grid',
                    store: { fields: ['groupname', 'sectioninaccounts', 'pandl', 'sequenceintb', 'parentgroupname'],
                        proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getAccountGroups' }, reader: { type: 'json' } }, autoLoad: false },
                    columns: [
                        { text: 'Group', dataIndex: 'groupname', flex: 1 },
                        { text: 'Section', dataIndex: 'sectioninaccounts', width: 90, align: 'center' },
                        { text: 'P&L?', dataIndex: 'pandl', width: 70, align: 'center', renderer: function (v) { return v == 1 ? '✔' : ''; } },
                        { text: 'TB Seq', dataIndex: 'sequenceintb', width: 90, align: 'right' },
                        { text: 'Parent', dataIndex: 'parentgroupname', width: 180 }
                    ]
                },
                {
                    title: 'Account Sections', xtype: 'grid', reference: 'sectionsGrid', cls: 'pos-grid',
                    store: { fields: ['ID', 'sectionname', 'section_group'],
                        proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getAccountSection' }, reader: { type: 'json' } }, autoLoad: false },
                    columns: [
                        { text: 'ID', dataIndex: 'ID', width: 70 },
                        { text: 'Section', dataIndex: 'sectionname', flex: 1 },
                        { text: 'Group', dataIndex: 'section_group', width: 180 }
                    ]
                },
                {
                    title: 'Payment Terms', xtype: 'grid', reference: 'termsGrid', cls: 'pos-grid',
                    store: { fields: ['ID', 'terms', 'daysbeforedue', 'dayinfollowingmonth'],
                        proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getPaymentTerms' }, reader: { type: 'json' } }, autoLoad: false },
                    columns: [
                        { text: 'ID', dataIndex: 'ID', width: 70 },
                        { text: 'Terms', dataIndex: 'terms', flex: 1 },
                        { text: 'Days Before Due', dataIndex: 'daysbeforedue', width: 130, align: 'right' },
                        { text: 'Day of Following Month', dataIndex: 'dayinfollowingmonth', width: 170, align: 'right' }
                    ]
                },
                {
                    title: 'Transaction Numbers', xtype: 'grid', reference: 'transNosGrid', cls: 'pos-grid',
                    store: { fields: ['typeID', 'typeName', 'prefix', 'transNo', 'type'],
                        proxy: { type: 'ajax', url: 'pos/api/getAccountingFunctions.php', extraParams: { task: 'getTransNumbers' }, reader: { type: 'json' } }, autoLoad: false },
                    columns: [
                        { text: 'ID', dataIndex: 'typeID', width: 70 },
                        { text: 'Type', dataIndex: 'typeName', flex: 1 },
                        { text: 'Prefix', dataIndex: 'prefix', width: 90 },
                        { text: 'Next No.', dataIndex: 'transNo', width: 110, align: 'right' }
                    ]
                }
            ]
        }
    ]
});
