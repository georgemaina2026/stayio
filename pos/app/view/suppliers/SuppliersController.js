/** Controller for the Suppliers module. */
Ext.define('ProtechPos.view.suppliers.SuppliersController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.supplierslist',

    init: function () { this.getView().getStore().load(); },
    onClearSearch: function (f) { f.setValue(''); },

    onFilter: function (field, value) {
        var store = this.getView().getStore(), t = (value || '').toLowerCase();
        store.clearFilter(true);
        if (!t) { store.clearFilter(); return; }
        store.filterBy(function (r) {
            return (r.get('supplier') || '').toLowerCase().indexOf(t) > -1 ||
                   (r.get('supplierno') || '').toLowerCase().indexOf(t) > -1 ||
                   (String(r.get('mobile')) || '').indexOf(t) > -1;
        });
    },

    onAdd: function () { this.openForm(null); },
    onEdit: function (grid, i) { this.openForm(grid.getStore().getAt(i)); },

    onDelete: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        Ext.Msg.confirm('Delete', 'Delete supplier "' + rec.get('supplier') + '"?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/purchases.php', method: 'POST',
                params: { task: 'deleteSupplier', supplierno: rec.get('supplierno') },
                callback: function () { me.getView().getStore().load(); Ext.toast('Deleted'); }
            });
        });
    },

    openForm: function (rec) {
        var me = this, isEdit = !!rec;
        var win = Ext.create('Ext.window.Window', {
            title: isEdit ? 'Edit Supplier' : 'Add Supplier',
            modal: true, width: 460, bodyPadding: 16, cls: 'pos-form-win',
            layout: 'anchor', defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'supplier', fieldLabel: 'Supplier name', allowBlank: false },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'textfield', name: 'mobile', fieldLabel: 'Mobile', margin: '0 8 0 0' },
                    { xtype: 'textfield', name: 'telephone', fieldLabel: 'Telephone' }
                ] },
                { xtype: 'textfield', name: 'email', fieldLabel: 'Email', vtype: 'email' },
                { xtype: 'textfield', name: 'address', fieldLabel: 'Address' },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'textfield', name: 'city', fieldLabel: 'City', margin: '0 8 0 0' },
                    { xtype: 'textfield', name: 'country', fieldLabel: 'Country' }
                ] },
                { xtype: 'textfield', name: 'paymentterms', fieldLabel: 'Payment terms (days)' },
                {
                    xtype: 'button', text: isEdit ? 'SAVE CHANGES' : 'ADD SUPPLIER', cls: 'pos-btn-primary', margin: '14 0 0 0',
                    handler: function () {
                        var vals = {};
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!vals.supplier) { Ext.toast('Supplier name is required'); return; }
                        vals.task = isEdit ? 'updateSupplier' : 'saveSupplier';
                        if (isEdit) vals.supplierno = rec.get('supplierno');
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/purchases.php', method: 'POST', params: vals,
                            callback: function (o, ok, resp) {
                                win.unmask();
                                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                                if (d && d.success) { win.close(); me.getView().getStore().load(); Ext.toast(d.msg || 'Saved'); }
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
    }
});
