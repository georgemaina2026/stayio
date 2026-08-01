/** Controller for the tabbed Inventory module. */
Ext.define('ProtechPos.view.inventory.InventoryController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.inventorymain',

    init: function () { this.onRefresh(); },

    onRefresh: function () {
        this.lookup('reqGrid').getStore().load();
        this.lookup('adjGrid').getStore().load();
        this.lookup('moveGrid').getStore().load();
    },

    storeLocations: [['MAIN', 'MAIN STORE'], ['BAR', 'BAR COUNTER'], ['DISPENS', 'PHARMACY']],

    // Shared item+location+qty form window.
    itemMoveWindow: function (title, btnText, showFromTo, submit) {
        var win = Ext.create('Ext.window.Window', {
            title: title, modal: true, width: 420, bodyPadding: 16, cls: 'pos-form-win',
            referenceHolder: true, layout: 'anchor',
            defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                {
                    xtype: 'combobox', reference: 'item', fieldLabel: 'Item',
                    store: { type: 'productsadmin', autoLoad: true },
                    valueField: 'partcode', displayField: 'item_description',
                    queryMode: 'local', typeAhead: true, forceSelection: true, allowBlank: false
                },
                { xtype: 'container', layout: 'hbox', hidden: !showFromTo, defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'combobox', reference: 'from', fieldLabel: 'From store', store: this.storeLocations, value: 'MAIN', editable: false, margin: '0 8 0 0' },
                    { xtype: 'combobox', reference: 'to', fieldLabel: 'To counter', store: this.storeLocations, value: 'BAR', editable: false }
                ] },
                { xtype: 'combobox', reference: 'loc', fieldLabel: 'Location', store: this.storeLocations, value: 'BAR', editable: false, hidden: showFromTo },
                { xtype: 'numberfield', reference: 'qty', fieldLabel: showFromTo ? 'Quantity to move' : 'NEW quantity on hand', minValue: 0, allowBlank: false },
                { xtype: 'textfield', reference: 'reason', fieldLabel: 'Reason', hidden: showFromTo, emptyText: 'e.g. Breakages, Expiry, Count correction' },
                { xtype: 'button', text: btnText, cls: 'pos-btn-primary', margin: '14 0 0 0', handler: function () { submit(win); } }
            ]
        });
        win.show();
        return win;
    },

    onNewRequest: function () {
        var me = this;
        me.itemMoveWindow('Request Items from Store', 'SEND REQUEST', true, function (win) {
            var item = win.lookup('item').getSelection();
            if (!item) { Ext.toast('Pick an item'); return; }
            me.post(win, 'api/inventory.php', {
                task: 'createRequest', partcode: item.get('partcode'), item_description: item.get('item_description'),
                from_loc: win.lookup('from').getValue(), to_loc: win.lookup('to').getValue(),
                qty: win.lookup('qty').getValue() || 0
            });
        });
    },

    onDirectTransfer: function () {
        var me = this;
        me.itemMoveWindow('Direct Transfer (in-charge)', 'TRANSFER NOW', true, function (win) {
            var item = win.lookup('item').getSelection();
            if (!item) { Ext.toast('Pick an item'); return; }
            me.post(win, 'api/inventory.php', {
                task: 'directTransfer', partcode: item.get('partcode'),
                from_loc: win.lookup('from').getValue(), to_loc: win.lookup('to').getValue(),
                qty: win.lookup('qty').getValue() || 0
            });
        });
    },

    onNewAdjustment: function () {
        var me = this;
        if (localStorage.getItem('pos_UserGroup') !== '1') {
            Ext.Msg.alert('Admin only', 'Stock adjustments require an administrator login.');
            return;
        }
        me.itemMoveWindow('Stock Adjustment (admin)', 'ADJUST STOCK', false, function (win) {
            var item = win.lookup('item').getSelection();
            if (!item) { Ext.toast('Pick an item'); return; }
            var reason = (win.lookup('reason').getValue() || '').trim();
            if (!reason) { Ext.toast('A reason is required — it is logged'); return; }
            me.post(win, 'api/inventory.php', {
                task: 'adjustStock', partcode: item.get('partcode'),
                loccode: win.lookup('loc').getValue(),
                new_qty: win.lookup('qty').getValue(), reason: reason
            });
        });
    },

    onApproveRequest: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        if (rec.get('status') !== 'pending') { Ext.toast('Already actioned'); return; }
        Ext.Msg.confirm('Transfer', 'Transfer ' + rec.get('qty') + ' × ' + rec.get('item_description') + ' from ' + rec.get('from_loc') + ' to ' + rec.get('to_loc') + '?', function (b) {
            if (b !== 'yes') return;
            me.post(null, 'api/inventory.php', { task: 'actionRequest', id: rec.get('id'), action: 'transfer' });
        });
    },

    onRejectRequest: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        if (rec.get('status') !== 'pending') { Ext.toast('Already actioned'); return; }
        me.post(null, 'api/inventory.php', { task: 'actionRequest', id: rec.get('id'), action: 'reject' });
    },

    post: function (win, url, params) {
        var me = this;
        if (win) win.mask('Working…');
        Ext.Ajax.request({
            url: url, method: 'POST', params: params,
            callback: function (o, ok, resp) {
                if (win) win.unmask();
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (d && d.success) {
                    if (win) win.close();
                    me.onRefresh();
                    // also refresh the stock-levels tab if present
                    var sl = me.getView().down('stocklevels');
                    if (sl) sl.getStore().load();
                    Ext.toast('✅ Done');
                } else {
                    Ext.Msg.alert('Error', (d && d.msg) || 'Operation failed');
                }
            }
        });
    }
});
