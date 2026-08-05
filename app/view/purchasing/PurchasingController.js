/**
 * Purchasing behaviour.
 *
 * Receiving is the consequential action here — it moves stock and posts a
 * payable — so it opens a dialog showing what is still outstanding per line and
 * defaults to the full quantity, rather than asking someone to type totals from
 * memory against a delivery note.
 */
Ext.define('Stayio.view.purchasing.PurchasingController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.purchasing',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'purchasing-panel #poGrid': { selectionchange: 'onOrderSelected' },
        'purchasing-panel #vendorGrid': { selectionchange: 'onVendorSelected' }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        var me = this;

        // Reference data first: the order dialog needs both, and offering a form
        // that cannot be filled in is worse than a brief wait.
        Ext.Promise.all([
            Stayio.util.Api.get('/vendors'),
            Stayio.util.Api.get('/inventory/items'),
            Stayio.util.Api.get('/inventory/locations')
        ]).then(function (results) {
            me.vendors = results[0] || [];
            me.items = results[1] || [];
            me.locations = results[2] || [];

            me.getView().down('#vendorGrid').getStore().loadData(me.vendors);
            me.loadOrders();
        }, function (message) {
            Ext.Msg.alert('Could not load purchasing data', message);
        });
    },

    // -- Loading -------------------------------------------------------------

    loadOrders: function () {
        var me = this,
            grid = me.getView().down('#poGrid'),
            status = me.getView().down('#poStatusFilter').getValue();

        grid.mask('Loading orders…');

        Stayio.util.Api.get('/purchase-orders', status ? { status: status } : {})
            .then(function (rows) {
                grid.unmask();
                grid.getStore().loadData(rows || []);
                me.renderSummary(rows || []);
            }, function (message) {
                grid.unmask();
                Ext.Msg.alert('Could not load orders', message);
            });
    },

    loadVendors: function () {
        var me = this;

        Stayio.util.Api.get('/vendors').then(function (rows) {
            me.vendors = rows || [];
            me.getView().down('#vendorGrid').getStore().loadData(me.vendors);
        }, Ext.emptyFn);
    },

    renderSummary: function (rows) {
        var F = Stayio.util.Formatters,
            onOrder = 0,
            outstanding = 0;

        Ext.each(rows, function (row) {
            if (['SENT', 'PARTIAL'].indexOf(row.status) !== -1) {
                onOrder += parseFloat(row.total || 0);
                outstanding++;
            }
        });

        this.getView().down('#poSummary').setHtml(
            '<span class="stayio-pill stayio-status-occupied">Open orders: <b>'
            + outstanding + '</b></span> &nbsp;'
            + '<span class="stayio-muted">Committed ' + F.currency(onOrder) + '</span>'
        );
    },

    onRefreshOrders: function () { this.loadOrders(); },
    onRefreshVendors: function () { this.loadVendors(); },
    onPoFilterChange: function () { this.loadOrders(); },

    // -- Renderers -----------------------------------------------------------

    renderMoney: function (value) {
        var n = parseFloat(value || 0);

        return n ? Stayio.util.Formatters.money(n) : '<span class="stayio-muted">—</span>';
    },

    renderStrong: function (value) {
        return '<b>' + Stayio.util.Formatters.money(parseFloat(value || 0)) + '</b>';
    },

    renderOnOrder: function (value) {
        var n = parseFloat(value || 0);

        return n
            ? '<span class="stayio-accent">' + Stayio.util.Formatters.money(n) + '</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderExpected: function (value, meta, record) {
        if (!value) {
            return '<span class="stayio-muted">—</span>';
        }

        var late = value < Ext.Date.format(new Date(), 'Y-m-d')
            && Number(record.get('outstanding_lines')) > 0
            && ['SENT', 'PARTIAL'].indexOf(record.get('status')) !== -1;

        return late
            ? '<span class="stayio-debit-balance">' + Ext.String.htmlEncode(value) + '</span>'
            : Ext.String.htmlEncode(value);
    },

    /**
     * Lines received against lines ordered — the thing someone chasing a
     * delivery actually wants to see.
     */
    renderLines: function (value, meta, record) {
        var total = Number(value) || 0,
            outstanding = Number(record.get('outstanding_lines')) || 0;

        if (!outstanding) {
            return '<span class="stayio-credit-balance">' + total + '/' + total + '</span>';
        }

        return '<span class="stayio-accent">' + (total - outstanding) + '/' + total + '</span>';
    },

    // -- Selection -----------------------------------------------------------

    onOrderSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            status = record ? record.get('status') : null,
            session = Stayio.util.Session;

        view.down('#viewPoBtn').setDisabled(!record);
        view.down('#sendPoBtn').setDisabled(
            status !== 'DRAFT' || !session.can('purchase.create')
        );
        view.down('#receivePoBtn').setDisabled(
            ['SENT', 'PARTIAL'].indexOf(status) === -1 || !session.can('purchase.receive')
        );
    },

    onVendorSelected: function (grid, selected) {
        this.getView().down('#editVendorBtn').setDisabled(
            !selected || !selected.length || !Stayio.util.Session.can('purchase.create')
        );
    },

    selectedOrder: function () {
        return this.getView().down('#poGrid').getSelection()[0] || null;
    },

    // -- Orders --------------------------------------------------------------

    onNewOrder: function () {
        var me = this,
            store = Ext.create('Ext.data.Store', {
                fields: ['item_id', 'item_name', 'sku', 'uom_purchase', 'qty_ordered',
                         'unit_price'],
                data: []
            });

        Ext.create('Ext.window.Window', {
            title: 'New purchase order',
            modal: true,
            width: 780,
            height: 520,
            layout: 'border',
            referenceHolder: true,
            items: [{
                region: 'north',
                xtype: 'container',
                padding: 12,
                layout: { type: 'hbox', align: 'stretch' },
                defaults: { labelAlign: 'top', margin: '0 6 0 0' },
                items: [
                    { xtype: 'combobox', reference: 'vendor_id', fieldLabel: 'Supplier',
                      flex: 2, editable: true, anyMatch: true, forceSelection: true,
                      queryMode: 'local', displayField: 'name', valueField: 'id',
                      allowBlank: false,
                      store: { fields: ['id', 'name'], data: me.vendors || [] } },
                    { xtype: 'combobox', reference: 'location_id', fieldLabel: 'Deliver to',
                      flex: 1, editable: false, queryMode: 'local',
                      displayField: 'name', valueField: 'id',
                      store: { fields: ['id', 'name'], data: me.locations || [] } },
                    { xtype: 'datefield', reference: 'expected_delivery',
                      fieldLabel: 'Expected', format: 'Y-m-d', width: 150 }
                ]
            }, {
                region: 'center',
                xtype: 'grid',
                itemId: 'poLines',
                store: store,
                plugins: { cellediting: { clicksToEdit: 1 } },
                columns: [
                    { text: 'Item', dataIndex: 'item_name', flex: 1 },
                    { text: 'SKU', dataIndex: 'sku', width: 120 },
                    { text: 'Unit', dataIndex: 'uom_purchase', width: 80 },
                    { text: 'Qty', dataIndex: 'qty_ordered', width: 90, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 0.01, value: 1 } },
                    { text: 'Unit price', dataIndex: 'unit_price', width: 120, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 0 },
                      renderer: function (v) { return Stayio.util.Formatters.money(v); } },
                    { text: 'Line total', width: 130, align: 'right',
                      renderer: function (v, meta, r) {
                          return '<b>' + Stayio.util.Formatters.money(
                              (r.get('qty_ordered') || 0) * (r.get('unit_price') || 0)) + '</b>';
                      } }
                ],
                tbar: [{
                    xtype: 'combobox', itemId: 'itemPicker', width: 340,
                    emptyText: 'Add an item…',
                    editable: true, anyMatch: true, forceSelection: true, queryMode: 'local',
                    displayField: 'label', valueField: 'id',
                    store: {
                        fields: ['id', 'label', 'name', 'sku', 'uom_purchase', 'avg_cost'],
                        data: Ext.Array.map(me.items || [], function (i) {
                            return Ext.apply({ label: i.sku + ' — ' + i.name }, i);
                        })
                    },
                    listeners: {
                        select: function (combo, record) {
                            store.add({
                                item_id: record.get('id'),
                                item_name: record.get('name'),
                                sku: record.get('sku'),
                                uom_purchase: record.get('uom_purchase'),
                                qty_ordered: 1,
                                // Last known cost as the starting point; it is
                                // editable because prices move.
                                unit_price: parseFloat(record.get('avg_cost')) || 0
                            });

                            combo.clearValue();
                        }
                    }
                }, {
                    text: 'Remove', iconCls: 'x-fa fa-minus',
                    handler: function (b) {
                        var grid = b.up('grid'),
                            sel = grid.getSelection()[0];

                        if (sel) {
                            grid.getStore().remove(sel);
                        }
                    }
                }]
            }],
            buttons: [{
                text: 'Create order',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        lines = [];

                    win.down('#poLines').getStore().each(function (r) {
                        if (r.get('item_id') && r.get('qty_ordered') > 0) {
                            lines.push({
                                item_id: r.get('item_id'),
                                qty_ordered: r.get('qty_ordered'),
                                unit_price: r.get('unit_price') || 0
                            });
                        }
                    });

                    if (!win.lookup('vendor_id').getValue()) {
                        Ext.toast('Choose a supplier.');
                        return;
                    }

                    if (!lines.length) {
                        Ext.toast('Add at least one line.');
                        return;
                    }

                    var due = win.lookup('expected_delivery').getValue();

                    win.close();

                    Stayio.util.Api.post('/purchase-orders', {
                        vendor_id: win.lookup('vendor_id').getValue(),
                        location_id: win.lookup('location_id').getValue() || undefined,
                        expected_delivery: due ? Ext.Date.format(due, 'Y-m-d') : undefined,
                        lines: lines
                    }).then(function (po) {
                        Ext.toast({ html: 'Created ' + po.po_number, align: 't' });
                        me.loadOrders();
                    }, function (message) {
                        Ext.Msg.alert('Could not create the order', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (b) { b.up('window').close(); }
            }]
        }).show();
    },

    onViewOrder: function () {
        var record = this.selectedOrder();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/purchase-orders/' + record.get('id')).then(function (po) {
            var F = Stayio.util.Formatters,
                rows = Ext.Array.map(po.items || [], function (i) {
                    var outstanding = parseFloat(i.qty_outstanding);

                    return '<tr><td>' + Ext.String.htmlEncode(i.item_name)
                        + '<br><span class="stayio-muted">'
                        + Ext.String.htmlEncode(i.sku) + '</span></td>'
                        + '<td class="na-num">' + parseFloat(i.qty_ordered) + '</td>'
                        + '<td class="na-num">' + parseFloat(i.qty_received) + '</td>'
                        + '<td class="na-num">' + (outstanding > 0
                            ? '<span class="stayio-accent">' + outstanding + '</span>'
                            : '<span class="stayio-credit-balance">0</span>') + '</td>'
                        + '<td class="na-num">' + F.money(i.line_total) + '</td></tr>';
                });

            Ext.create('Ext.window.Window', {
                title: po.po_number + ' — ' + po.vendor_name,
                modal: true,
                width: 700,
                scrollable: 'y',
                maxHeight: 580,
                bodyPadding: 14,
                items: [{
                    xtype: 'component',
                    html: '<div class="na-cards" style="margin-bottom:12px">'
                        + '<div class="na-card"><span class="na-label">Net</span>'
                        + '<span class="na-value" style="font-size:18px">'
                        + F.currency(po.subtotal) + '</span></div>'
                        + '<div class="na-card"><span class="na-label">Tax</span>'
                        + '<span class="na-value" style="font-size:18px">'
                        + F.currency(po.tax_total) + '</span></div>'
                        + '<div class="na-card"><span class="na-label">Total</span>'
                        + '<span class="na-value" style="font-size:18px">'
                        + F.currency(po.total) + '</span></div></div>'
                        + '<table class="na-table"><tr class="dash-th"><td>Item</td>'
                        + '<td class="na-num">Ordered</td><td class="na-num">Received</td>'
                        + '<td class="na-num">Outstanding</td><td class="na-num">Value</td></tr>'
                        + rows.join('') + '</table>'
                }],
                buttons: [{ text: 'Close', handler: function (b) { b.up('window').close(); } }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the order', message);
        });
    },

    onSendOrder: function () {
        var me = this,
            record = me.selectedOrder();

        if (!record) {
            return;
        }

        Stayio.util.Api.request({
            url: '/purchase-orders/' + record.get('id') + '/send',
            method: 'PUT',
            data: {}
        }).then(function () {
            Ext.toast({ html: 'Order sent.', align: 't' });
            me.loadOrders();
        }, function (message) {
            Ext.Msg.alert('Could not send the order', message);
        });
    },

    /**
     * Receiving. Defaults each line to what is still outstanding, so the common
     * case — a complete delivery — is one click, and a short delivery is an edit
     * rather than a calculation.
     */
    onReceiveOrder: function () {
        var me = this,
            record = me.selectedOrder();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/purchase-orders/' + record.get('id')).then(function (po) {
            var outstanding = Ext.Array.filter(po.items || [], function (i) {
                return parseFloat(i.qty_outstanding) > 0;
            });

            if (!outstanding.length) {
                Ext.Msg.alert('Nothing outstanding', 'Every line on this order has been received.');
                return;
            }

            var store = Ext.create('Ext.data.Store', {
                fields: ['po_item_id', 'item_name', 'sku', 'qty_outstanding', 'qty',
                         'unit_price'],
                data: Ext.Array.map(outstanding, function (i) {
                    return {
                        po_item_id: i.id,
                        item_name: i.item_name,
                        sku: i.sku,
                        qty_outstanding: parseFloat(i.qty_outstanding),
                        qty: parseFloat(i.qty_outstanding),
                        unit_price: parseFloat(i.unit_price)
                    };
                })
            });

            Ext.create('Ext.window.Window', {
                title: 'Receive goods — ' + po.po_number,
                modal: true,
                width: 700,
                height: 460,
                layout: 'border',
                items: [{
                    region: 'north',
                    xtype: 'component',
                    padding: 12,
                    cls: 'stayio-muted',
                    html: 'Confirm what actually arrived. This moves the stock into '
                        + Ext.String.htmlEncode(po.location_name || 'the main store')
                        + ' and posts the payable to the ledger.'
                }, {
                    region: 'center',
                    xtype: 'grid',
                    itemId: 'receiveLines',
                    store: store,
                    plugins: { cellediting: { clicksToEdit: 1 } },
                    columns: [
                        { text: 'Item', dataIndex: 'item_name', flex: 1 },
                        { text: 'SKU', dataIndex: 'sku', width: 130 },
                        { text: 'Outstanding', dataIndex: 'qty_outstanding', width: 110,
                          align: 'right' },
                        { text: 'Received now', dataIndex: 'qty', width: 130, align: 'right',
                          editor: { xtype: 'numberfield', minValue: 0 },
                          renderer: function (v, meta, r) {
                              var short = parseFloat(v) < parseFloat(r.get('qty_outstanding'));

                              return short
                                  ? '<span class="stayio-accent">' + parseFloat(v) + '</span>'
                                  : '<b>' + parseFloat(v) + '</b>';
                          } },
                        { text: 'Value', width: 130, align: 'right',
                          renderer: function (v, meta, r) {
                              return Stayio.util.Formatters.money(
                                  (r.get('qty') || 0) * (r.get('unit_price') || 0));
                          } }
                    ]
                }],
                buttons: [{
                    text: 'Confirm receipt',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            received = [];

                        win.down('#receiveLines').getStore().each(function (r) {
                            if (parseFloat(r.get('qty')) > 0) {
                                received.push({
                                    po_item_id: r.get('po_item_id'),
                                    qty: parseFloat(r.get('qty'))
                                });
                            }
                        });

                        if (!received.length) {
                            Ext.toast('Enter what was received.');
                            return;
                        }

                        win.close();

                        Stayio.util.Api.post(
                            '/purchase-orders/' + record.get('id') + '/receive',
                            { received: received }
                        ).then(function (result) {
                            Ext.toast({
                                html: 'Received. Order is now '
                                    + Stayio.util.Formatters.humanize(result.status).toLowerCase()
                                    + (result.journal && result.journal.journal_number
                                        ? ', posted as ' + result.journal.journal_number
                                        : '') + '.',
                                align: 't',
                                timeout: 4500
                            });

                            me.loadOrders();
                        }, function (message) {
                            Ext.Msg.alert('Could not receive the goods', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (b) { b.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load the order', message);
        });
    },

    // -- Suppliers -----------------------------------------------------------

    onNewVendor: function () {
        this.showVendorForm(null);
    },

    onEditVendor: function () {
        var record = this.getView().down('#vendorGrid').getSelection()[0];

        if (record) {
            this.showVendorForm(record);
        }
    },

    showVendorForm: function (record) {
        var me = this,
            isNew = !record;

        Ext.create('Ext.window.Window', {
            title: isNew ? 'New supplier' : 'Edit ' + record.get('name'),
            modal: true,
            width: 440,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            defaults: { labelAlign: 'top' },
            items: [
                { xtype: 'textfield', reference: 'name', fieldLabel: 'Supplier name',
                  value: record ? record.get('name') : '', allowBlank: false },
                { xtype: 'textfield', reference: 'contact_person', fieldLabel: 'Contact person',
                  value: record ? record.get('contact_person') : '' },
                { xtype: 'textfield', reference: 'phone', fieldLabel: 'Phone',
                  value: record ? record.get('phone') : '' },
                { xtype: 'textfield', reference: 'email', fieldLabel: 'Email',
                  value: record ? record.get('email') : '' },
                { xtype: 'textareafield', reference: 'address', fieldLabel: 'Address',
                  height: 60, value: record ? record.get('address') : '' },
                { xtype: 'textfield', reference: 'payment_terms', fieldLabel: 'Payment terms',
                  emptyText: 'e.g. 30 days',
                  value: record ? record.get('payment_terms') : '' },
                { xtype: 'textfield', reference: 'kra_pin', fieldLabel: 'KRA PIN',
                  value: record ? record.get('kra_pin') : '' }
            ],
            buttons: [{
                text: isNew ? 'Create supplier' : 'Save changes',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        body = {};

                    Ext.each(['name', 'contact_person', 'phone', 'email', 'address',
                              'payment_terms', 'kra_pin'], function (field) {
                        var value = win.lookup(field).getValue();

                        if (value !== null && value !== '') {
                            body[field] = value;
                        }
                    });

                    if (!body.name) {
                        Ext.toast('A name is required.');
                        return;
                    }

                    win.close();

                    var request = isNew
                        ? Stayio.util.Api.post('/vendors', body)
                        : Stayio.util.Api.put('/vendors/' + record.get('id'), body);

                    request.then(function () {
                        Ext.toast({ html: isNew ? 'Supplier created.' : 'Saved.', align: 't' });
                        me.loadVendors();
                    }, function (message) {
                        Ext.Msg.alert('Could not save', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (b) { b.up('window').close(); }
            }]
        }).show();
    }
});
