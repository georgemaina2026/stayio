/**
 * Protech POS — Cashbook module. Bank accounts and period transactions.
 */
Ext.define('ProtechPos.view.cashbook.Cashbook', {
    extend: 'Ext.tab.Panel',
    xtype: 'cashbookmain',

    requires: [
        'ProtechPos.view.cashbook.CashbookController',
        'ProtechPos.store.BankAccounts', 'ProtechPos.store.BankTransactions'
    ],
    controller: 'cashbookmain',
    cls: 'pos-tabs',

    items: [
        {
            title: 'Bank Accounts', xtype: 'grid', reference: 'bankGrid', cls: 'pos-grid',
            store: { type: 'bankaccounts' },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">🏦 Bank Accounts</b>' } ],
            columns: [
                { text: 'Code', dataIndex: 'bankaccountcode', width: 110 },
                { text: 'Account Name', dataIndex: 'bankaccountname', flex: 1 },
                { text: 'Account No.', dataIndex: 'bankaccountnumber', width: 160 },
                { text: 'Currency', dataIndex: 'currcode', width: 90 },
                { text: 'GL Account', dataIndex: 'glAccount', width: 110 }
            ]
        },
        {
            title: 'Transactions', xtype: 'grid', reference: 'txnGrid', cls: 'pos-grid',
            store: { type: 'banktransactions' },
            tbar: [
                { xtype: 'component', html: '<b style="color:#1F2937;">💵 Cashbook Transactions</b>' }, '->',
                { xtype: 'datefield', reference: 'txStart', fieldLabel: 'From', labelWidth: 34, width: 170, format: 'Y-m-d', value: Ext.Date.getFirstDateOfMonth(new Date()) },
                { xtype: 'datefield', reference: 'txEnd', fieldLabel: 'To', labelWidth: 24, width: 160, format: 'Y-m-d', value: new Date() },
                { xtype: 'button', text: 'Run', cls: 'pos-btn-mini', handler: 'onRun' }
            ],
            features: [{ ftype: 'summary' }],
            columns: [
                { text: 'Journal #', dataIndex: 'journalNo', width: 110, summaryRenderer: function () { return 'TOTAL'; } },
                { text: 'Date', dataIndex: 'journalDate', width: 110 },
                { text: 'Description', dataIndex: 'description', flex: 1 },
                { text: 'Reference', dataIndex: 'reference', width: 140 },
                { text: 'Debit', dataIndex: 'debit', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                { text: 'Credit', dataIndex: 'credit', width: 120, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') }
            ]
        }
    ]
});
