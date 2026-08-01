/** Controller for the Orders module. */
Ext.define('ProtechPos.view.orders.OrdersController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.ordersmain',

    init: function () { this.onRefresh(); },

    onRefresh: function () {
        this.lookup('openGrid').getStore().load();
        this.lookup('allGrid').getStore().load();
        this.lookup('mpesaGrid').getStore().load();
    },

    onSearchOpen: function (field, value) {
        var store = this.lookup('openGrid').getStore();
        store.getProxy().setExtraParams({ task: 'listOrders', status: 'open', search: value || '' });
        store.load();
    },

    onViewItems: function (grid, i) {
        var rec = grid.getStore().getAt(i);
        Ext.create('Ext.window.Window', {
            title: 'Order #' + rec.get('bill_number') + ' — ' + (rec.get('customer_name') || 'Walk-in'),
            modal: true, width: 520, height: 380, layout: 'fit', cls: 'pos-form-win',
            items: [{
                xtype: 'grid',
                store: {
                    fields: ['Description', { name: 'quantity', type: 'float' }, { name: 'price', type: 'float' }, { name: 'total', type: 'float' }],
                    proxy: { type: 'ajax', url: 'pos/api/orders.php', extraParams: { task: 'orderItems', bill_number: rec.get('bill_number') }, reader: { type: 'json' } },
                    autoLoad: true
                },
                columns: [
                    { text: 'Item', dataIndex: 'Description', flex: 1 },
                    { text: 'Qty', dataIndex: 'quantity', width: 70, align: 'right' },
                    { text: 'Price', dataIndex: 'price', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                    { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') }
                ]
            }]
        }).show();
    },

    onPrintOrder: function (grid, i) {
        var rec = grid.getStore().getAt(i);
        // Reuse the till's receipt printer.
        var sale = Ext.ComponentQuery.query('possale')[0];
        if (sale) { sale.getController().printReceipt(rec.get('bill_number')); return; }
        // Fallback: create a detached sale controller just for printing.
        var vc = Ext.create('ProtechPos.view.pos.SaleController');
        vc.printReceipt(rec.get('bill_number'));
    },

    onReceive: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        var balance = rec.get('balance');
        if (balance <= 0) { Ext.toast('This order is fully paid.'); return; }

        var win = Ext.create('Ext.window.Window', {
            title: 'Receive Payment · Order #' + rec.get('bill_number'),
            modal: true, width: 420, cls: 'pos-pay-win', referenceHolder: true, layout: 'fit',
            items: [{
                xtype: 'tabpanel', cls: 'pos-tabs',
                items: [
                    {
                        title: '💵 Cash', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Balance due<br><b>KES ' + Ext.util.Format.number(balance, '0,000.00') + '</b></div>' },
                            { xtype: 'numberfield', reference: 'cashAmt', fieldLabel: 'Amount received', labelAlign: 'top', cls: 'pos-field', value: balance, minValue: 1, maxValue: balance, hideTrigger: true },
                            { xtype: 'button', text: 'CONFIRM CASH', cls: 'pos-btn-primary', margin: '14 0 0 0',
                              handler: function () { me.postPayment(win, rec, 'Cash', win.lookup('cashAmt').getValue(), ''); } }
                        ]
                    },
                    {
                        title: '📱 M-Pesa', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Balance due<br><b>KES ' + Ext.util.Format.number(balance, '0,000.00') + '</b></div>' },
                            { xtype: 'numberfield', reference: 'mpAmt', fieldLabel: 'Amount received', labelAlign: 'top', cls: 'pos-field', value: balance, minValue: 1, maxValue: balance, hideTrigger: true },
                            { xtype: 'textfield', reference: 'mpRef', fieldLabel: 'M-Pesa code (from customer message)', labelAlign: 'top', cls: 'pos-field', emptyText: 'e.g. SGR4X8K2LM' },
                            { xtype: 'button', text: 'CONFIRM M-PESA', cls: 'pos-btn-primary', margin: '14 0 0 0',
                              handler: function () { me.postPayment(win, rec, 'Mpesa', win.lookup('mpAmt').getValue(), win.lookup('mpRef').getValue()); } }
                        ]
                    },
                    {
                        title: '💳 Visa', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Balance due<br><b>KES ' + Ext.util.Format.number(balance, '0,000.00') + '</b></div>' },
                            { xtype: 'numberfield', reference: 'visaAmt', fieldLabel: 'Amount charged', labelAlign: 'top', cls: 'pos-field', value: balance, minValue: 1, maxValue: balance, hideTrigger: true },
                            { xtype: 'textfield', reference: 'visaRef', fieldLabel: 'Swipe receipt No. (from card device)', labelAlign: 'top', cls: 'pos-field', allowBlank: false, emptyText: 'Receipt number on the slip' },
                            { xtype: 'button', text: 'CONFIRM VISA', cls: 'pos-btn-primary', margin: '14 0 0 0',
                              handler: function () {
                                  var ref = win.lookup('visaRef').getValue();
                                  if (!ref) { Ext.toast('Enter the swipe receipt number'); return; }
                                  me.postPayment(win, rec, 'Visa', win.lookup('visaAmt').getValue(), ref);
                              } }
                        ]
                    }
                ]
            }]
        });
        win.show();
    },

    postPayment: function (win, rec, method, amount, reference) {
        var me = this;
        if (!amount || amount <= 0) { Ext.toast('Enter a valid amount'); return; }
        win.mask('Posting payment…');
        Ext.Ajax.request({
            url: 'pos/api/orders.php', method: 'POST',
            params: {
                task: 'receivePayment', bill_number: rec.get('bill_number'),
                method: method, amount: amount, reference: reference || '',
                received_by: localStorage.getItem('pos_UserName') || 'cashier'
            },
            callback: function (o, ok, resp) {
                win.unmask();
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (d && d.success) {
                    win.close();
                    me.onRefresh();
                    Ext.toast('✅ ' + method + ' payment received · ' +
                        (d.newStatus === 'paid' ? 'Order fully paid' : 'Balance: KES ' + Ext.util.Format.number(d.balance, '0,000.00')));
                } else {
                    Ext.Msg.alert('Error', (d && d.msg) || 'Payment failed');
                }
            }
        });
    }
});
