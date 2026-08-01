/** Bank accounts (account_banks). */
Ext.define('ProtechPos.store.BankAccounts', {
    extend: 'Ext.data.Store',
    alias: 'store.bankaccounts',
    fields: ['ID', 'currcode', 'bankaccountcode', 'bankaccountname', 'bankaccountnumber',
             'glAccount', 'bankaddress', 'branch'],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getBankAccounts' },
        reader: { type: 'json' }
    }
});
