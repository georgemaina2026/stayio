/** Bank/GL transactions for a period (account_journals). */
Ext.define('ProtechPos.store.BankTransactions', {
    extend: 'Ext.data.Store',
    alias: 'store.banktransactions',
    fields: ['journalNo', 'journalDate', 'description', 'reference', 'type', 'status', 'voucherNo', 'inputuser',
             { name: 'debit', type: 'float' }, { name: 'credit', type: 'float' }],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getBankTransactions' },
        reader: { type: 'json' }
    }
});
