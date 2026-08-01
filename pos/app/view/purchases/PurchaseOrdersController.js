/** Controller for the Purchases module. */
Ext.define('ProtechPos.view.purchases.PurchaseOrdersController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.purchaseorders',

    requires: ['ProtechPos.store.ProductsAdmin', 'ProtechPos.store.Suppliers'],

    init: function () { this.getView().getStore().load(); },
    onClearSearch: function (f) { f.setValue(''); },

    onFilter: function (field, value) {
        var store = this.getView().getStore(), t = (value || '').toLowerCase();
        store.clearFilter(true);
        if (!t) { store.clearFilter(); return; }
        store.filterBy(function (r) {
            return String(r.get('orderno')).indexOf(t) > -1 ||
                   (r.get('supplier') || '').toLowerCase().indexOf(t) > -1;
        });
    },

    // ---- view items ----
    onView: function (grid, i) {
        var rec = grid.getStore().getAt(i);
        var win = Ext.create('Ext.window.Window', {
            title: 'PO #' + rec.get('orderno') + ' — ' + rec.get('supplier'),
            modal: true, width: 640, height: 460, layout: 'fit', cls: 'pos-form-win',
            items: [{
                xtype: 'grid',
                store: {
                    fields: ['itemcode', 'itemdescription', { name: 'quantityord', type: 'float' },
                             { name: 'unitprice', type: 'float' }, { name: 'quantityrecd', type: 'float' },
                             { name: 'total', type: 'float' }],
                    proxy: {
                        type: 'ajax', url: 'pos/api/purchases.php',
                        extraParams: { task: 'getOrderItems', orderno: rec.get('orderno') },
                        reader: { type: 'json' }
                    },
                    autoLoad: true
                },
                columns: [
                    { text: 'Code', dataIndex: 'itemcode', width: 90 },
                    { text: 'Item', dataIndex: 'itemdescription', flex: 1 },
                    { text: 'Ordered', dataIndex: 'quantityord', width: 80, align: 'right' },
                    { text: 'Received', dataIndex: 'quantityrecd', width: 80, align: 'right' },
                    { text: 'Price', dataIndex: 'unitprice', width: 90, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                    { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') }
                ]
            }]
        });
        win.show();
    },

    // ---- receive goods ----
    onReceive: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        if (rec.get('status') === 'Completed' || rec.get('status') === 'Received') {
            Ext.toast('This order is already fully received.');
            return;
        }
        Ext.Msg.confirm('Receive goods', 'Receive all outstanding items on PO #' + rec.get('orderno') + ' into stock?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/purchases.php', method: 'POST',
                params: { task: 'receivePurchaseOrder', orderno: rec.get('orderno') },
                callback: function (o, ok, resp) {
                    var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                    if (d && d.success) { me.getView().getStore().load(); Ext.toast('✅ ' + d.msg); }
                    else { Ext.Msg.alert('Error', (d && d.msg) || 'Receive failed'); }
                }
            });
        });
    },

    // ---- create new PO ----
    onNew: function () {
        var me = this;
        var itemStore = Ext.create('Ext.data.Store', {
            fields: ['itemcode', 'itemdescription', { name: 'quantityord', type: 'float' },
                     { name: 'unitprice', type: 'float' },
                     { name: 'total', type: 'float', calculate: function (d) { return (d.quantityord || 0) * (d.unitprice || 0); } }]
        });
        var win = Ext.create('Ext.window.Window', {
            title: 'New Purchase Order', modal: true, width: 720, height: 560, layout: 'border', cls: 'pos-form-win',
            items: [
                {
                    xtype: 'form', region: 'north', bodyPadding: 14, border: false,
                    layout: 'hbox', defaults: { labelAlign: 'top', cls: 'pos-field', margin: '0 8 0 0' },
                    items: [
                        {
                            xtype: 'combobox', reference: 'supplier', fieldLabel: 'Supplier', flex: 1, allowBlank: false,
                            store: { type: 'suppliers', autoLoad: true }, valueField: 'supplierno', displayField: 'supplier',
                            queryMode: 'local', forceSelection: true, emptyText: 'Select supplier'
                        },
                        { xtype: 'textfield', reference: 'terms', fieldLabel: 'Payment terms (days)', width: 160 }
                    ]
                },
                {
                    xtype: 'form', region: 'center', bodyPadding: '0 14', border: false, layout: 'fit',
                    tbar: [
                        {
                            xtype: 'combobox', reference: 'prodPick', emptyText: 'Search product to add…', flex: 1,
                            store: { type: 'productsadmin', autoLoad: true }, valueField: 'partcode', displayField: 'item_description',
                            queryMode: 'local', minChars: 1, typeAhead: true
                        },
                        { xtype: 'numberfield', reference: 'qty', emptyText: 'Qty', width: 80, minValue: 1, value: 1 },
                        { xtype: 'numberfield', reference: 'price', emptyText: 'Buy price', width: 100, minValue: 0 },
                        {
                            xtype: 'button', text: 'Add', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini',
                            handler: function () {
                                var pick = win.lookup('prodPick'), rec = pick.getSelection();
                                if (!rec) { Ext.toast('Pick a product'); return; }
                                itemStore.add({
                                    itemcode: rec.get('partcode'),
                                    itemdescription: rec.get('item_description'),
                                    quantityord: win.lookup('qty').getValue() || 1,
                                    unitprice: win.lookup('price').getValue() || rec.get('buying_price') || 0
                                });
                                pick.clearValue(); win.lookup('qty').setValue(1); win.lookup('price').setValue(null);
                            }
                        }
                    ],
                    items: [{
                        xtype: 'grid', store: itemStore, emptyText: 'Add items to this order…',
                        columns: [
                            { text: 'Code', dataIndex: 'itemcode', width: 90 },
                            { text: 'Item', dataIndex: 'itemdescription', flex: 1 },
                            { text: 'Qty', dataIndex: 'quantityord', width: 70, align: 'right', editor: { xtype: 'numberfield', minValue: 1 } },
                            { text: 'Buy Price', dataIndex: 'unitprice', width: 100, align: 'right', editor: { xtype: 'numberfield', minValue: 0 }, renderer: Ext.util.Format.numberRenderer('0,000.00') },
                            { text: 'Total', dataIndex: 'total', width: 100, align: 'right', renderer: Ext.util.Format.numberRenderer('0,000.00') },
                            { xtype: 'actioncolumn', width: 40, items: [{ iconCls: 'x-fa fa-trash', handler: function (g, r) { itemStore.removeAt(r); } }] }
                        ],
                        plugins: { cellediting: { clicksToEdit: 1 } }
                    }]
                },
                {
                    xtype: 'toolbar', region: 'south', ui: 'footer',
                    items: ['->', {
                        xtype: 'button', text: 'CREATE ORDER', cls: 'pos-btn-primary',
                        handler: function () {
                            var supplierno = win.lookup('supplier').getValue();
                            if (!supplierno) { Ext.toast('Select a supplier'); return; }
                            if (!itemStore.getCount()) { Ext.toast('Add at least one item'); return; }
                            var items = [];
                            itemStore.each(function (r) { items.push({ itemcode: r.get('itemcode'), itemdescription: r.get('itemdescription'), quantityord: r.get('quantityord'), unitprice: r.get('unitprice') }); });
                            win.mask('Creating…');
                            Ext.Ajax.request({
                                url: 'pos/api/purchases.php?task=createPurchaseOrder', method: 'POST',
                                jsonData: { supplierno: supplierno, paymentterms: win.lookup('terms').getValue(), items: items },
                                callback: function (o, ok, resp) {
                                    win.unmask();
                                    var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                                    if (d && d.success) { win.close(); me.getView().getStore().load(); Ext.toast('✅ PO #' + d.orderno + ' created'); }
                                    else { Ext.Msg.alert('Error', (d && d.msg) || 'Create failed'); }
                                }
                            });
                        }
                    }]
                }
            ]
        });
        win.show();
    }
});
