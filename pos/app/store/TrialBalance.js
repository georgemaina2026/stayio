/** Trial balance (aggregated GL, date range). */
Ext.define('ProtechPos.store.TrialBalance', {
    extend: 'Ext.data.Store',
    alias: 'store.trialbalance',
    fields: ['accountcode', 'accountname',
             { name: 'total_debit', type: 'float' },
             { name: 'total_credit', type: 'float' }],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getTrialbalanceData' },
        reader: { type: 'json' }
    }
});
