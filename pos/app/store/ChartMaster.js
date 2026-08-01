/** Chart of accounts (account_chartmaster). */
Ext.define('ProtechPos.store.ChartMaster', {
    extend: 'Ext.data.Store',
    alias: 'store.chartmaster',
    fields: ['accountcode', 'accountname', 'groupname', 'acttype'],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getChartMaster' },
        reader: { type: 'json' }
    }
});
