/**
 * Controller for the Products management module.
 */
Ext.define('ProtechPos.view.products.CatalogController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.productscatalog',

    requires: [
        'ProtechPos.store.Units',
        'ProtechPos.store.ItemStatuses',
        'ProtechPos.store.Categories'
    ],

    init: function () {
        this.getView().getStore().load();
    },

    onFilter: function () {
        var store = this.getView().getStore(),
            term = (this.lookup('search').getValue() || '').toLowerCase(),
            cat = this.lookup('catFilter').getValue();
        store.clearFilter(true);
        store.filterBy(function (rec) {
            var okTerm = !term ||
                (rec.get('item_description') || '').toLowerCase().indexOf(term) > -1 ||
                (rec.get('partcode') || '').toLowerCase().indexOf(term) > -1;
            var okCat = !cat || rec.get('category') === cat;
            return okTerm && okCat;
        });
    },
    onClearSearch: function (f) { f.setValue(''); },

    onAdd: function () { this.openForm(null); },
    onEdit: function (grid, rowIndex) { this.openForm(grid.getStore().getAt(rowIndex)); },

    onDelete: function (grid, rowIndex) {
        var me = this, rec = grid.getStore().getAt(rowIndex);
        Ext.Msg.confirm('Delete', 'Delete "' + rec.get('item_description') + '"?', function (btn) {
            if (btn !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/products.php', method: 'POST',
                params: { task: 'deleteProduct', partcode: rec.get('partcode') },
                callback: function () { me.getView().getStore().load(); Ext.toast('Deleted'); }
            });
        });
    },

    openForm: function (rec) {
        var me = this,
            isEdit = !!rec;
        var win = Ext.create('Ext.window.Window', {
            title: isEdit ? 'Edit Product' : 'Add Product',
            modal: true, width: 460, bodyPadding: 16, cls: 'pos-form-win',
            layout: 'anchor',
            defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'item_description', fieldLabel: 'Description', allowBlank: false },
                {
                    xtype: 'combobox', name: 'category', fieldLabel: 'Category',
                    store: { type: 'categories' }, valueField: 'ID', displayField: 'CatName',
                    queryMode: 'local', forceSelection: false
                },
                {
                    xtype: 'combobox', name: 'unit_measure', fieldLabel: 'Unit of measure',
                    store: { type: 'units' }, valueField: 'Name', displayField: 'Name',
                    queryMode: 'local', forceSelection: false
                },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'numberfield', name: 'buying_price', fieldLabel: 'Buying price', minValue: 0, margin: '0 8 0 0' },
                    { xtype: 'numberfield', name: 'selling_price', fieldLabel: 'Selling price', minValue: 0 }
                ] },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'numberfield', name: 'vat', fieldLabel: 'VAT %', minValue: 0, value: 0, margin: '0 8 0 0' },
                    {
                        xtype: 'combobox', name: 'item_status', fieldLabel: 'Status',
                        store: { type: 'itemstatuses' }, valueField: 'ID', displayField: 'Description',
                        queryMode: 'local', value: '1', editable: false
                    }
                ] },
                {
                    xtype: 'button', text: isEdit ? 'SAVE CHANGES' : 'ADD PRODUCT', cls: 'pos-btn-primary',
                    margin: '14 0 0 0',
                    handler: function () {
                        var form = win.items.getRange();
                        var vals = {};
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!vals.item_description) { Ext.toast('Description is required'); return; }
                        vals.task = isEdit ? 'updateProduct' : 'saveProduct';
                        vals.unit_price = vals.selling_price; // keep unit_price aligned to sell
                        if (isEdit) vals.partcode = rec.get('partcode');
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/products.php', method: 'POST', params: vals,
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
