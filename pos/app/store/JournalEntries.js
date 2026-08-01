/** Posted GL journal lines (account_journals). Filters the legacy trailing null. */
Ext.define('ProtechPos.store.JournalEntries', {
    extend: 'Ext.data.Store',
    alias: 'store.journalentries',
    fields: ['journalNo', 'journalDate', 'accountcode', 'description', 'reference', 'type',
             { name: 'debit', type: 'float' }, { name: 'credit', type: 'float' }, 'inputuser'],
    autoLoad: false,
    proxy: {
        type: 'ajax', url: 'pos/api/getAccountingFunctions.php',
        extraParams: { task: 'getJournalEntries' },
        reader: {
            type: 'json',
            transform: function (data) {
                // legacy endpoint appends a trailing null element
                return Ext.isArray(data) ? data.filter(function (r) { return r && r.journalNo; }) : data;
            }
        }
    }
});
