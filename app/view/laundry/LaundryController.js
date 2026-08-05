/**
 * Laundry behaviour.
 *
 * "Advance" moves an order one step rather than offering every status, because
 * the workflow is a sequence — pickup, washing, pressing, ready, delivered — and
 * the server refuses a jump. Delivery is what posts a guest order to the folio,
 * so the button says so before it is pressed.
 */
Ext.define('Stayio.view.laundry.LaundryController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.laundry',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    /** Mirrors the server's workflow so the button can name the next step. */
    NEXT: {
        PICKUP: 'WASHING',
        WASHING: 'PRESSING',
        PRESSING: 'READY',
        READY: 'DELIVERED'
    },

    init: function () {
        this.callParent(arguments);

        this.getView().on('selectionchange', this.onSelected, this);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        var me = this;

        Stayio.util.Api.get('/laundry/items').then(function (items) {
            me.priceList = items || [];
            me.load();
        }, function () {
            me.priceList = [];
            me.load();
        });
    },

    load: function () {
        var me = this,
            view = me.getView(),
            params = {};

        if (view.down('#statusFilter').getValue()) {
            params.status = view.down('#statusFilter').getValue();
        }

        if (view.down('#typeFilter').getValue()) {
            params.type = view.down('#typeFilter').getValue();
        }

        view.mask('Loading orders…');

        Stayio.util.Api.get('/laundry/orders', params).then(function (rows) {
            view.unmask();
            view.getStore().loadData(rows || []);
            me.renderSummary(rows || []);
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not load laundry', message);
        });
    },

    renderSummary: function (rows) {
        var F = Stayio.util.Formatters,
            active = 0,
            late = 0,
            unbilled = 0;

        Ext.each(rows, function (row) {
            if (['DELIVERED', 'CANCELLED'].indexOf(row.status) === -1) {
                active++;

                if (Number(row.hours_remaining) < 0) {
                    late++;
                }
            }

            // A delivered guest order that never reached a folio is lost
            // revenue, so it is counted separately.
            if (row.order_type === 'GUEST' && row.status === 'DELIVERED'
                && !Number(row.posted_to_folio)) {
                unbilled += parseFloat(row.total_amount || 0);
            }
        });

        this.getView().down('#laundrySummary').setHtml(
            '<span class="stayio-pill stayio-status-occupied">In progress: <b>'
            + active + '</b></span> &nbsp;'
            + (late ? '<span class="stayio-pill stayio-status-cancelled">Past promised: <b>'
                + late + '</b></span> &nbsp;' : '')
            + (unbilled ? '<span class="stayio-pill stayio-status-no_show">Unbilled: <b>'
                + F.money(unbilled) + '</b></span>' : '')
        );
    },

    onRefresh: function () { this.load(); },
    onFilterChange: function () { this.load(); },

    // -- Renderers -----------------------------------------------------------

    renderType: function (value, meta, record) {
        var internal = ['HOUSEKEEPING', 'RESTAURANT', 'STAFF'].indexOf(value) !== -1;

        return '<span class="stayio-pill stayio-status-'
            + (internal ? 'normal' : 'confirmed') + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>'
            + (Number(record.get('is_express'))
                ? ' <span class="stayio-pill stayio-status-rush">express</span>' : '');
    },

    renderRoom: function (value) {
        return value ? Ext.String.htmlEncode(value) : '<span class="stayio-muted">—</span>';
    },

    renderGuest: function (value, meta, record) {
        if (value) {
            return Ext.String.htmlEncode(value);
        }

        return '<span class="stayio-muted">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(record.get('order_type')))
            + ' — internal</span>';
    },

    renderPromised: function (value, meta, record) {
        if (!value) {
            return '';
        }

        var hours = Number(record.get('hours_remaining')),
            done = ['DELIVERED', 'CANCELLED'].indexOf(record.get('status')) !== -1;

        if (done) {
            return '<span class="stayio-muted">' + Ext.String.htmlEncode(value) + '</span>';
        }

        if (hours < 0) {
            return '<span class="stayio-debit-balance">' + Ext.String.htmlEncode(value)
                + ' (' + Math.abs(hours) + 'h late)</span>';
        }

        return Ext.String.htmlEncode(value)
            + ' <span class="stayio-muted">' + hours + 'h</span>';
    },

    /**
     * Internal work has no guest price, so showing a money figure there would
     * imply somebody is being charged.
     */
    renderValue: function (value, meta, record) {
        var internal = ['HOUSEKEEPING', 'RESTAURANT', 'STAFF']
            .indexOf(record.get('order_type')) !== -1;

        var n = parseFloat(value || 0);

        if (internal) {
            return '<span class="stayio-muted">' + Stayio.util.Formatters.money(n)
                + ' cost</span>';
        }

        return Stayio.util.Formatters.money(n);
    },

    renderPosted: function (value, meta, record) {
        var internal = ['HOUSEKEEPING', 'RESTAURANT', 'STAFF']
            .indexOf(record.get('order_type')) !== -1;

        if (internal) {
            return '<span class="stayio-muted">n/a</span>';
        }

        if (Number(value)) {
            return '<span class="stayio-pill stayio-status-paid">yes</span>';
        }

        return record.get('status') === 'DELIVERED'
            ? '<span class="stayio-pill stayio-status-no_show">not billed</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    // -- Selection -----------------------------------------------------------

    onSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            status = record ? record.get('status') : null,
            next = record ? this.NEXT[status] : null,
            mayManage = Stayio.util.Session.can('laundry.manage'),
            advance = view.down('#advanceBtn');

        advance.setDisabled(!next || !mayManage);

        if (next) {
            // Naming the consequence, because delivery is what bills the guest.
            advance.setText(next === 'DELIVERED'
                ? 'Deliver & bill'
                : 'Mark ' + Stayio.util.Formatters.humanize(next).toLowerCase());
        } else {
            advance.setText('Advance');
        }

        view.down('#cancelBtn').setDisabled(
            !record || ['DELIVERED', 'CANCELLED'].indexOf(status) !== -1 || !mayManage
        );
    },

    selected: function () {
        return this.getView().getSelection()[0] || null;
    },

    // -- Actions -------------------------------------------------------------

    onAdvance: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        var next = me.NEXT[record.get('status')];

        if (!next) {
            return;
        }

        var isGuest = ['HOUSEKEEPING', 'RESTAURANT', 'STAFF']
            .indexOf(record.get('order_type')) === -1;

        if (next === 'DELIVERED' && isGuest) {
            Ext.Msg.confirm('Deliver and bill',
                'Delivering posts ' + Stayio.util.Formatters.currency(record.get('total_amount'))
                + ' to room ' + Ext.String.htmlEncode(record.get('room_number') || '')
                + '. Continue?',
                function (choice) {
                    if (choice === 'yes') {
                        me.advance(record, next);
                    }
                });

            return;
        }

        me.advance(record, next);
    },

    advance: function (record, status) {
        var me = this,
            view = me.getView();

        view.mask('Updating…');

        Stayio.util.Api.put('/laundry/orders/' + record.get('id') + '/status',
            { status: status }
        ).then(function (order) {
            view.unmask();

            Ext.toast({
                html: status === 'DELIVERED' && Number(order.posted_to_folio)
                    ? 'Delivered and charged to the folio.'
                    : (status === 'DELIVERED'
                        ? 'Delivered. The guest had already departed, so nothing was billed.'
                        : 'Order updated.'),
                align: 't',
                timeout: 4000
            });

            me.load();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not update the order', message);
        });
    },

    onCancelOrder: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.confirm('Cancel order',
            'Cancel ' + Ext.String.htmlEncode(record.get('order_number')) + '?',
            function (choice) {
                if (choice === 'yes') {
                    me.advance(record, 'CANCELLED');
                }
            });
    },

    onNewOrder: function () {
        var me = this,
            store = Ext.create('Ext.data.Store', {
                fields: ['laundry_item_id', 'item_name', 'service_type', 'price_guest',
                         'cost_operation', 'quantity', 'color'],
                data: []
            });

        Ext.create('Ext.window.Window', {
            title: 'New laundry order',
            modal: true,
            width: 680,
            height: 520,
            referenceHolder: true,
            layout: 'border',
            items: [{
                region: 'north',
                xtype: 'container',
                padding: 12,
                layout: { type: 'hbox', align: 'stretch' },
                defaults: { labelAlign: 'top', flex: 1, margin: '0 6 0 0' },
                items: [
                    { xtype: 'combobox', reference: 'order_type', fieldLabel: 'Type',
                      editable: false, queryMode: 'local', displayField: 'label',
                      valueField: 'value', value: 'GUEST',
                      store: { fields: ['value', 'label'], data: [
                          { value: 'GUEST', label: 'Guest' },
                          { value: 'HOUSEKEEPING', label: 'Housekeeping (linen)' },
                          { value: 'RESTAURANT', label: 'Restaurant' },
                          { value: 'STAFF', label: 'Staff uniforms' }
                      ] } },
                    { xtype: 'combobox', reference: 'room_id', fieldLabel: 'Room (guest orders)',
                      editable: true, anyMatch: true, forceSelection: true, queryMode: 'local',
                      displayField: 'label', valueField: 'folio_id',
                      store: { fields: ['folio_id', 'label', 'room_id'], data: [] } },
                    { xtype: 'checkbox', reference: 'is_express', boxLabel: 'Express (half the time, 50% more)',
                      margin: '22 0 0 0' }
                ]
            }, {
                region: 'center',
                xtype: 'grid',
                itemId: 'linesGrid',
                store: store,
                plugins: { cellediting: { clicksToEdit: 1 } },
                columns: [
                    { text: 'Item', dataIndex: 'item_name', flex: 1 },
                    { text: 'Service', dataIndex: 'service_type', width: 120,
                      renderer: function (v) {
                          return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(v));
                      } },
                    { text: 'Guest price', dataIndex: 'price_guest', width: 110, align: 'right',
                      renderer: function (v) { return Stayio.util.Formatters.money(v); } },
                    { text: 'Qty', dataIndex: 'quantity', width: 80, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 1, value: 1 } },
                    { text: 'Colour / notes', dataIndex: 'color', width: 150, editor: {} }
                ],
                tbar: [{
                    xtype: 'combobox', itemId: 'itemPicker', width: 320,
                    emptyText: 'Add an item from the price list…',
                    editable: true, anyMatch: true, forceSelection: true, queryMode: 'local',
                    displayField: 'label', valueField: 'id',
                    store: {
                        fields: ['id', 'label', 'item_name', 'service_type',
                                 'price_guest', 'cost_operation'],
                        data: Ext.Array.map(me.priceList || [], function (i) {
                            return Ext.apply({
                                label: i.item_name + ' — ' + Stayio.util.Formatters.humanize(i.service_type)
                            }, i);
                        })
                    },
                    listeners: {
                        select: function (combo, record) {
                            store.add({
                                laundry_item_id: record.get('id'),
                                item_name: record.get('item_name'),
                                service_type: record.get('service_type'),
                                price_guest: record.get('price_guest'),
                                cost_operation: record.get('cost_operation'),
                                quantity: 1
                            });

                            combo.clearValue();
                        }
                    }
                }, {
                    text: 'Remove', iconCls: 'x-fa fa-minus',
                    handler: function (button) {
                        var grid = button.up('grid'),
                            sel = grid.getSelection()[0];

                        if (sel) {
                            grid.getStore().remove(sel);
                        }
                    }
                }]
            }],
            buttons: [{
                text: 'Take in order',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        type = win.lookup('order_type').getValue(),
                        roomCombo = win.lookup('room_id'),
                        lines = [];

                    win.down('#linesGrid').getStore().each(function (r) {
                        lines.push({
                            laundry_item_id: r.get('laundry_item_id'),
                            quantity: r.get('quantity') || 1,
                            color: r.get('color') || undefined
                        });
                    });

                    if (!lines.length) {
                        Ext.toast('Add at least one item.');
                        return;
                    }

                    var selectedRoom = roomCombo.getSelection();

                    if (type === 'GUEST' && !selectedRoom) {
                        Ext.toast('A guest order needs the room it came from.');
                        return;
                    }

                    win.close();

                    Stayio.util.Api.post('/laundry/orders', {
                        order_type: type,
                        room_id: selectedRoom ? selectedRoom.get('room_id') : undefined,
                        is_express: win.lookup('is_express').getValue() ? 1 : 0,
                        lines: lines
                    }).then(function (order) {
                        Ext.toast({ html: 'Took in ' + order.order_number, align: 't' });
                        me.load();
                    }, function (message) {
                        Ext.Msg.alert('Could not take in the order', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }],

            listeners: {
                afterrender: function (win) {
                    // In-house guests only: a room with nobody in it has no
                    // folio to bill, which the API also refuses.
                    Stayio.util.Api.get('/folios/in-house').then(function (rows) {
                        win.lookup('room_id').getStore().loadData(
                            Ext.Array.map(rows || [], function (r) {
                                return {
                                    folio_id: r.folio_id,
                                    room_id: r.room_id,
                                    label: r.room_number + ' — ' + r.guest_name
                                };
                            })
                        );
                    }, Ext.emptyFn);
                }
            }
        }).show();
    }
});
