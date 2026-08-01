/** Controller for the Customers module. */
Ext.define('ProtechPos.view.customers.CustomersController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.customerslist',

    init: function () { this.getView().getStore().load(); },
    onClearSearch: function (f) { f.setValue(''); },

    onFilter: function (field, value) {
        var store = this.getView().getStore(), t = (value || '').toLowerCase();
        store.clearFilter(true);
        if (!t) { store.clearFilter(); return; }
        store.filterBy(function (r) {
            return (r.get('customer_name') || '').toLowerCase().indexOf(t) > -1 ||
                   (String(r.get('phone')) || '').indexOf(t) > -1;
        });
    },

    onAdd: function () { this.openForm(null); },
    onEdit: function (grid, i) { this.openForm(grid.getStore().getAt(i)); },

    onDelete: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        if (rec.get('outstanding') > 0) { Ext.Msg.alert('Blocked', 'Customer has an outstanding balance — clear it first.'); return; }
        Ext.Msg.confirm('Remove', 'Remove customer "' + rec.get('customer_name') + '"?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/customers.php', method: 'POST', params: { task: 'deleteCustomer', id: rec.get('id') },
                callback: function () { me.getView().getStore().load(); Ext.toast('Removed'); }
            });
        });
    },

    openForm: function (rec) {
        var me = this, isEdit = !!rec;
        var win = Ext.create('Ext.window.Window', {
            title: isEdit ? 'Edit Customer' : 'Add Customer', modal: true, width: 420, bodyPadding: 16,
            cls: 'pos-form-win', layout: 'anchor',
            defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'customer_name', fieldLabel: 'Customer name', allowBlank: false },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'textfield', name: 'phone', fieldLabel: 'Phone', margin: '0 8 0 0' },
                    { xtype: 'textfield', name: 'id_number', fieldLabel: 'ID number' }
                ] },
                { xtype: 'numberfield', name: 'credit_limit', fieldLabel: 'Credit limit (KES)', minValue: 0, value: 0 },
                {
                    xtype: 'combobox', name: 'served_by', fieldLabel: 'Served by (service person)',
                    store: {
                        fields: ['username'],
                        proxy: { type: 'ajax', url: 'pos/api/sessions.php', extraParams: { task: 'listPinUsers' }, reader: { type: 'json' } },
                        autoLoad: true
                    },
                    valueField: 'username', displayField: 'username', queryMode: 'local', forceSelection: false
                },
                {
                    xtype: 'button', text: isEdit ? 'SAVE CHANGES' : 'ADD CUSTOMER', cls: 'pos-btn-primary', margin: '14 0 0 0',
                    handler: function () {
                        var vals = { task: 'saveCustomer' };
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!vals.customer_name) { Ext.toast('Customer name required'); return; }
                        if (isEdit) vals.id = rec.get('id');
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/customers.php', method: 'POST', params: vals,
                            callback: function (o, ok, resp) {
                                win.unmask();
                                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                                if (d && d.success) { win.close(); me.getView().getStore().load(); Ext.toast('Saved'); }
                                else { Ext.Msg.alert('Error', (d && d.msg) || 'Save failed'); }
                            }
                        });
                    }
                }
            ]
        });
        win.show();
        if (isEdit) {
            win.query('field').forEach(function (f) {
                if (f.name && rec.get(f.name) !== undefined) f.setValue(rec.get(f.name));
            });
        }
    },

    onStatement: function (grid, i) {
        var rec = grid.getStore().getAt(i);
        var win = Ext.create('Ext.window.Window', {
            title: '📄 Statement — ' + rec.get('customer_name'), modal: true, width: 680, height: 460,
            layout: 'fit', cls: 'pos-form-win',
            items: [{
                xtype: 'grid',
                store: {
                    fields: ['bill_number', 'date', 'paymentStatus', 'servedBy',
                             { name: 'total', type: 'float' }, { name: 'total_paid', type: 'float' }, { name: 'balance', type: 'float' }],
                    proxy: {
                        type: 'ajax', url: 'pos/api/customers.php',
                        extraParams: { task: 'customerStatement', customer_name: rec.get('customer_name') },
                        reader: { type: 'json', rootProperty: 'bills' }
                    },
                    autoLoad: true
                },
                features: [{ ftype: 'summary' }],
                columns: [
                    { text: 'Bill #', dataIndex: 'bill_number', width: 90, summaryRenderer: function () { return 'TOTAL'; } },
                    { text: 'Date', dataIndex: 'date', width: 150 },
                    { text: 'Served By', dataIndex: 'servedBy', width: 110 },
                    { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                    { text: 'Paid', dataIndex: 'total_paid', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00'), summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                    { text: 'Balance', dataIndex: 'balance', width: 100, align: 'right',
                      renderer: function (v) { return '<b style="color:' + (v > 0 ? '#DC2626' : '#14B8A6') + '">' + Ext.util.Format.number(v, '0,000.00') + '</b>'; },
                      summaryType: 'sum', summaryRenderer: Ext.util.Format.numberRenderer('0,000.00') },
                    { text: 'Status', dataIndex: 'paymentStatus', width: 90 }
                ]
            }]
        });
        win.show();
    }
});
