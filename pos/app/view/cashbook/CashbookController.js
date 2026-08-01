/** Controller for the Cashbook module. */
Ext.define('ProtechPos.view.cashbook.CashbookController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.cashbookmain',

    init: function () {
        this.lookup('bankGrid').getStore().load();
        this.onRun();
    },

    onRun: function () {
        var store = this.lookup('txnGrid').getStore(),
            s = this.lookup('txStart').getValue(),
            e = this.lookup('txEnd').getValue();
        store.getProxy().setExtraParams({
            task: 'getBankTransactions',
            startDate: s ? Ext.Date.format(s, 'Y-m-d') : '',
            endDate: e ? Ext.Date.format(e, 'Y-m-d') : ''
        });
        store.load();
    }
});
