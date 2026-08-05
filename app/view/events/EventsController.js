/**
 * Events behaviour.
 *
 * The order of operations is enforced by the API and reflected here: price a BEO
 * before generating a deposit schedule, and receive the first deposit before an
 * event can be confirmed. Offering the buttons out of order would only produce
 * a 409 the coordinator has to interpret.
 */
Ext.define('Stayio.view.events.EventsController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.events',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'events-panel #eventsGrid': { selectionchange: 'onEventSelected' }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        var me = this;

        Stayio.util.Api.get('/venues').then(function (venues) {
            me.venues = venues || [];
            me.load();
        }, function () {
            me.venues = [];
            me.load();
        });
    },

    load: function () {
        var me = this,
            grid = me.getView().down('#eventsGrid'),
            status = me.getView().down('#statusFilter').getValue();

        grid.mask('Loading events…');

        Stayio.util.Api.get('/events', status ? { status: status } : {}).then(function (rows) {
            grid.unmask();
            grid.getStore().loadData(rows || []);
        }, function (message) {
            grid.unmask();
            Ext.Msg.alert('Could not load events', message);
        });
    },

    onRefresh: function () { this.load(); },
    onFilterChange: function () { this.load(); },

    // -- Renderers -----------------------------------------------------------

    renderHumanised: function (value) {
        return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value));
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderMoney: function (value) {
        var n = parseFloat(value || 0);

        return n ? Stayio.util.Formatters.money(n)
            : '<span class="stayio-muted">not priced</span>';
    },

    /**
     * Guaranteed pax is what the event is billed on, so it is what is shown;
     * expected is only an estimate.
     */
    renderPax: function (value, meta, record) {
        var guaranteed = parseInt(value, 10),
            expected = parseInt(record.get('expected_pax'), 10);

        if (!isNaN(guaranteed) && guaranteed > 0) {
            return '<b>' + guaranteed + '</b>';
        }

        return !isNaN(expected) && expected > 0
            ? '<span class="stayio-muted">~' + expected + '</span>'
            : '';
    },

    renderDeposits: function (value, meta, record) {
        var paid = parseFloat(value || 0),
            due = parseFloat(record.get('deposits_due') || 0),
            F = Stayio.util.Formatters;

        if (!due) {
            return '<span class="stayio-muted">no schedule</span>';
        }

        var settled = paid + 0.01 >= due,
            overdue = Number(record.get('deposits_overdue')) > 0;

        return '<span class="' + (settled ? 'stayio-credit-balance'
            : (overdue ? 'stayio-debit-balance' : '')) + '">'
            + F.money(paid) + ' / ' + F.money(due) + '</span>'
            + (overdue ? ' <span class="stayio-pill stayio-status-no_show">overdue</span>' : '');
    },

    // -- Selection -----------------------------------------------------------

    onEventSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            session = Stayio.util.Session,
            priced = record && parseFloat(record.get('total_value') || 0) > 0,
            hasSchedule = record && parseFloat(record.get('deposits_due') || 0) > 0,
            status = record ? record.get('status') : null;

        view.down('#beoBtn').setDisabled(!record || !session.can('beo.manage'));

        // A schedule is a percentage of the event value, so the BEO has to be
        // priced first.
        view.down('#depositBtn').setDisabled(!priced || !session.can('event.manage'));

        view.down('#confirmBtn').setDisabled(
            !hasSchedule
            || ['CONFIRMED', 'COMPLETED', 'CANCELLED'].indexOf(status) !== -1
            || !session.can('event.manage')
        );

        view.down('#chargeBtn').setDisabled(!priced || !session.can('folio.post'));

        if (record) {
            this.showDetail(record.get('id'));
        } else {
            view.down('#eventDetail').setHtml('<div class="stayio-muted">Select an event.</div>');
        }
    },

    selected: function () {
        return this.getView().down('#eventsGrid').getSelection()[0] || null;
    },

    showDetail: function (eventId) {
        var me = this,
            panel = me.getView().down('#eventDetail'),
            F = Stayio.util.Formatters;

        Stayio.util.Api.get('/events/' + eventId).then(function (e) {
            var html = ['<div class="stayio-section-title">'
                + Ext.String.htmlEncode(e.event_name) + '</div>'];

            html.push('<div class="na-cards" style="margin-bottom:12px">'
                + '<div class="na-card"><span class="na-label">Value</span>'
                + '<span class="na-value" style="font-size:19px">'
                + F.currency(e.total_value || 0) + '</span></div>'
                + '<div class="na-card"><span class="na-label">Folio</span>'
                + '<span class="na-value" style="font-size:19px">'
                + F.currency(e.folio_balance || 0) + '</span>'
                + '<span class="na-sub">' + Ext.String.htmlEncode(e.folio_number || 'not opened')
                + '</span></div></div>');

            if ((e.venues || []).length) {
                html.push('<div class="stayio-section-title">Venues</div><table class="na-table">');

                Ext.each(e.venues, function (v) {
                    html.push('<tr><td>' + Ext.String.htmlEncode(v.venue_name)
                        + (v.layout_name ? ' <span class="stayio-muted">'
                            + Ext.String.htmlEncode(v.layout_name) + '</span>' : '')
                        + '</td><td>' + Ext.String.htmlEncode(v.usage_date) + ' '
                        + String(v.start_time).substring(0, 5) + '–'
                        + String(v.end_time).substring(0, 5) + '</td></tr>');
                });

                html.push('</table>');
            }

            if ((e.beos || []).length) {
                var beo = e.beos[0];

                html.push('<div class="stayio-section-title" style="margin-top:14px">'
                    + 'BEO ' + Ext.String.htmlEncode(beo.beo_number)
                    + ' <span class="stayio-muted">revision ' + beo.revision
                    + ' of ' + e.beos.length + '</span></div>');

                html.push('<table class="na-table">');

                Ext.each(beo.lines || [], function (line) {
                    html.push('<tr><td>' + Ext.String.htmlEncode(line.description)
                        + '<br><span class="stayio-muted">'
                        + Ext.String.htmlEncode(F.humanize(line.line_type))
                        + ' · ' + parseFloat(line.quantity) + ' '
                        + Ext.String.htmlEncode(line.uom || '')
                        + (line.timing ? ' · ' + String(line.timing).substring(0, 5) : '')
                        + '</span></td><td class="na-num">'
                        + F.money(line.total_price) + '</td></tr>');
                });

                var t = beo.totals || {};

                html.push('<tr><td>Subtotal</td><td class="na-num">'
                    + F.money(t.subtotal) + '</td></tr>'
                    + '<tr><td>Service charge</td><td class="na-num">'
                    + F.money(t.service_charge) + '</td></tr>'
                    + '<tr><td>Tax</td><td class="na-num">' + F.money(t.tax) + '</td></tr>'
                    + '<tr class="dash-tf"><td>Grand total</td><td class="na-num">'
                    + F.money(t.grand_total) + '</td></tr></table>');
            }

            if ((e.deposits || []).length) {
                html.push('<div class="stayio-section-title" style="margin-top:14px">'
                    + 'Deposit schedule</div><table class="na-table">');

                Ext.each(e.deposits, function (dep) {
                    var overdue = dep.status !== 'PAID' && dep.due_date < Ext.Date.format(new Date(), 'Y-m-d');

                    html.push('<tr><td>' + Ext.String.htmlEncode(dep.description)
                        + '<br><span class="' + (overdue ? 'stayio-debit-balance' : 'stayio-muted')
                        + '">due ' + Ext.String.htmlEncode(dep.due_date)
                        + (overdue ? ' — overdue' : '') + '</span></td>'
                        + '<td class="na-num">' + F.money(dep.paid_amount) + ' / '
                        + F.money(dep.amount_due)
                        + '<br>' + F.roomStatus(dep.status) + '</td>'
                        + '<td>' + (dep.status !== 'PAID'
                            ? '<button class="kds-btn kds-btn-primary" style="min-height:28px;font-size:11px" '
                                + 'data-deposit="' + dep.id + '" data-due="'
                                + (parseFloat(dep.amount_due) - parseFloat(dep.paid_amount))
                                + '">PAY</button>'
                            : '') + '</td></tr>');
                });

                html.push('</table>');
            }

            panel.setHtml(html.join(''));

            // Delegated once per render, so the PAY buttons inside the HTML work
            // without a component per row.
            if (panel.el && !panel._payBound) {
                panel._payBound = true;

                panel.el.on('click', function (event, target) {
                    var id = target.getAttribute('data-deposit'),
                        due = parseFloat(target.getAttribute('data-due'));

                    if (id) {
                        me.payDeposit(parseInt(id, 10), due);
                    }
                }, null, { delegate: '[data-deposit]' });
            }
        }, function (message) {
            panel.setHtml('<div class="stayio-login-error">'
                + Ext.String.htmlEncode(message) + '</div>');
        });
    },

    // -- Actions -------------------------------------------------------------

    onNewEvent: function () {
        var me = this;

        Ext.create('Ext.window.Window', {
            title: 'New event',
            modal: true,
            width: 460,
            bodyPadding: 16,
            referenceHolder: true,
            scrollable: 'y',
            maxHeight: 580,
            layout: { type: 'vbox', align: 'stretch' },
            defaults: { labelAlign: 'top' },
            items: [
                { xtype: 'textfield', reference: 'event_name', fieldLabel: 'Event name',
                  allowBlank: false },
                { xtype: 'combobox', reference: 'event_type', fieldLabel: 'Type',
                  editable: false, queryMode: 'local', displayField: 'label', valueField: 'value',
                  value: 'CONFERENCE', store: { fields: ['value', 'label'], data: [
                      { value: 'CONFERENCE', label: 'Conference' },
                      { value: 'WEDDING', label: 'Wedding' },
                      { value: 'BANQUET', label: 'Banquet' },
                      { value: 'MEETING', label: 'Meeting' },
                      { value: 'EXHIBITION', label: 'Exhibition' }
                  ] } },
                { xtype: 'combobox', reference: 'venue_id', fieldLabel: 'Venue',
                  editable: false, queryMode: 'local', displayField: 'label', valueField: 'id',
                  allowBlank: false,
                  store: { fields: ['id', 'label'], data: Ext.Array.map(me.venues || [], function (v) {
                      return { id: v.id, label: v.name + ' (' + (v.capacity_banquet || v.capacity_theater || '?') + ' pax)' };
                  }) } },
                { xtype: 'datefield', reference: 'usage_date', fieldLabel: 'Date',
                  format: 'Y-m-d', allowBlank: false, value: new Date() },
                { xtype: 'container', layout: 'hbox', items: [
                    { xtype: 'timefield', reference: 'start_time', fieldLabel: 'From',
                      labelAlign: 'top', format: 'H:i', value: '09:00', flex: 1, margin: '0 6 0 0' },
                    { xtype: 'timefield', reference: 'end_time', fieldLabel: 'To',
                      labelAlign: 'top', format: 'H:i', value: '17:00', flex: 1 }
                ] },
                { xtype: 'numberfield', reference: 'expected_pax', fieldLabel: 'Expected pax',
                  minValue: 1, value: 50 },
                { xtype: 'numberfield', reference: 'guaranteed_pax',
                  fieldLabel: 'Guaranteed pax (what is billed)', minValue: 0 }
            ],
            buttons: [{
                text: 'Create',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        date = Ext.Date.format(win.lookup('usage_date').getValue(), 'Y-m-d'),
                        start = Ext.Date.format(win.lookup('start_time').getValue(), 'H:i:s'),
                        end = Ext.Date.format(win.lookup('end_time').getValue(), 'H:i:s');

                    if (!win.lookup('event_name').getValue() || !win.lookup('venue_id').getValue()) {
                        Ext.toast('Name and venue are required.');
                        return;
                    }

                    if (start >= end) {
                        Ext.toast('The end time must be after the start.');
                        return;
                    }

                    win.close();

                    Stayio.util.Api.post('/events', {
                        event_name: win.lookup('event_name').getValue(),
                        event_type: win.lookup('event_type').getValue(),
                        event_start: date + ' ' + start,
                        event_end: date + ' ' + end,
                        expected_pax: win.lookup('expected_pax').getValue(),
                        guaranteed_pax: win.lookup('guaranteed_pax').getValue() || undefined,
                        venues: [{
                            venue_id: win.lookup('venue_id').getValue(),
                            usage_date: date,
                            start_time: start,
                            end_time: end
                        }]
                    }).then(function (e) {
                        Ext.toast({ html: 'Created ' + e.event_code, align: 't' });
                        me.load();
                    }, function (message) {
                        Ext.Msg.alert('Could not create the event', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    onCheckVenue: function () {
        var me = this;

        Ext.create('Ext.window.Window', {
            title: 'Is a venue free?',
            modal: true,
            width: 400,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            defaults: { labelAlign: 'top' },
            items: [
                { xtype: 'combobox', reference: 'venue_id', fieldLabel: 'Venue',
                  editable: false, queryMode: 'local', displayField: 'name', valueField: 'id',
                  store: { fields: ['id', 'name'], data: me.venues || [] } },
                { xtype: 'datefield', reference: 'date', fieldLabel: 'Date',
                  format: 'Y-m-d', value: new Date() },
                { xtype: 'container', layout: 'hbox', items: [
                    { xtype: 'timefield', reference: 'start', fieldLabel: 'From',
                      labelAlign: 'top', format: 'H:i', value: '09:00', flex: 1, margin: '0 6 0 0' },
                    { xtype: 'timefield', reference: 'end', fieldLabel: 'To',
                      labelAlign: 'top', format: 'H:i', value: '17:00', flex: 1 }
                ] },
                { xtype: 'component', reference: 'result', margin: '12 0 0 0', html: '' }
            ],
            buttons: [{
                text: 'Check',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window');

                    Stayio.util.Api.get('/venues/availability', {
                        venue_id: win.lookup('venue_id').getValue(),
                        date: Ext.Date.format(win.lookup('date').getValue(), 'Y-m-d'),
                        start: Ext.Date.format(win.lookup('start').getValue(), 'H:i:s'),
                        end: Ext.Date.format(win.lookup('end').getValue(), 'H:i:s')
                    }).then(function (r) {
                        win.lookup('result').setHtml(r.available
                            ? '<div class="na-ok"><b>Free.</b> Nothing is booked in that window.</div>'
                            : '<div class="na-blocked"><b>Already held</b> by '
                                + Ext.String.htmlEncode(r.conflict.event_name) + ' ('
                                + Ext.String.htmlEncode(r.conflict.event_code) + ') '
                                + String(r.conflict.start_time).substring(0, 5) + '–'
                                + String(r.conflict.end_time).substring(0, 5) + '.</div>');
                    }, function (message) {
                        win.lookup('result').setHtml('<div class="stayio-login-error">'
                            + Ext.String.htmlEncode(message) + '</div>');
                    });
                }
            }, {
                text: 'Close',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    /**
     * A minimal BEO builder: enough lines to price an event, which is what the
     * deposit schedule and the folio charge both depend on.
     */
    onBuildBeo: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        var store = Ext.create('Ext.data.Store', {
            fields: ['line_type', 'description', 'quantity', 'uom', 'unit_price',
                     'service_charge_percent'],
            data: [{
                line_type: 'FOOD', description: 'Conference package',
                quantity: record.get('guaranteed_pax') || record.get('expected_pax') || 1,
                uom: 'person', unit_price: 0, service_charge_percent: 10
            }]
        });

        Ext.create('Ext.window.Window', {
            title: 'BEO — ' + record.get('event_name'),
            modal: true,
            width: 720,
            height: 460,
            layout: 'fit',
            items: [{
                xtype: 'grid',
                itemId: 'beoGrid',
                store: store,
                plugins: { cellediting: { clicksToEdit: 1 } },
                columns: [
                    { text: 'Type', dataIndex: 'line_type', width: 140,
                      editor: { xtype: 'combobox', editable: false, queryMode: 'local',
                                displayField: 'label', valueField: 'value',
                                store: { fields: ['value', 'label'], data: [
                                    { value: 'FOOD', label: 'Food' },
                                    { value: 'BEVERAGE', label: 'Beverage' },
                                    { value: 'ROOM_RENTAL', label: 'Room rental' },
                                    { value: 'AV_EQUIPMENT', label: 'AV equipment' },
                                    { value: 'STAFFING', label: 'Staffing' },
                                    { value: 'DECORATION', label: 'Decoration' },
                                    { value: 'MISCELLANEOUS', label: 'Miscellaneous' }
                                ] } },
                      renderer: function (v) {
                          return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(v));
                      } },
                    { text: 'Description', dataIndex: 'description', flex: 1,
                      editor: { allowBlank: false } },
                    { text: 'Qty', dataIndex: 'quantity', width: 80, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 0 } },
                    { text: 'UoM', dataIndex: 'uom', width: 90, editor: {} },
                    { text: 'Unit price', dataIndex: 'unit_price', width: 110, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 0 },
                      renderer: function (v) { return Stayio.util.Formatters.money(v); } },
                    { text: 'Svc %', dataIndex: 'service_charge_percent', width: 80, align: 'right',
                      editor: { xtype: 'numberfield', minValue: 0, maxValue: 100 } },
                    { text: 'Line', width: 120, align: 'right',
                      renderer: function (v, meta, r) {
                          return '<b>' + Stayio.util.Formatters.money(
                              (r.get('quantity') || 0) * (r.get('unit_price') || 0)) + '</b>';
                      } }
                ],
                tbar: [{
                    text: 'Add line', iconCls: 'x-fa fa-plus',
                    handler: function (button) {
                        button.up('grid').getStore().add({
                            line_type: 'MISCELLANEOUS', description: '', quantity: 1,
                            uom: 'unit', unit_price: 0, service_charge_percent: 10
                        });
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
                text: 'Save BEO revision',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        lines = [];

                    win.down('#beoGrid').getStore().each(function (r) {
                        if (r.get('description')) {
                            lines.push(r.getData());
                        }
                    });

                    if (!lines.length) {
                        Ext.toast('Add at least one described line.');
                        return;
                    }

                    win.close();

                    Stayio.util.Api.post('/events/' + record.get('id') + '/beo', { lines: lines })
                        .then(function () {
                            Ext.toast({ html: 'BEO saved.', align: 't' });
                            me.load();
                            me.showDetail(record.get('id'));
                        }, function (message) {
                            Ext.Msg.alert('Could not save the BEO', message);
                        });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    onGenerateDeposits: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.post('/events/' + record.get('id') + '/deposits', {})
            .then(function () {
                Ext.toast({ html: 'Deposit schedule created.', align: 't' });
                me.load();
                me.showDetail(record.get('id'));
            }, function (message) {
                Ext.Msg.alert('Could not create the schedule', message);
            });
    },

    payDeposit: function (depositId, due) {
        var me = this,
            record = me.selected();

        Ext.create('Ext.window.Window', {
            title: 'Record a deposit payment',
            modal: true,
            width: 360,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [
                { xtype: 'numberfield', reference: 'amount', fieldLabel: 'Amount',
                  labelAlign: 'top', value: due, minValue: 0.01, decimalPrecision: 2 },
                { xtype: 'combobox', reference: 'method', fieldLabel: 'Method',
                  labelAlign: 'top', editable: false, queryMode: 'local',
                  displayField: 'label', valueField: 'value', value: 'BANK_TRANSFER',
                  store: { fields: ['value', 'label'], data: [
                      { value: 'BANK_TRANSFER', label: 'Bank transfer' },
                      { value: 'MOBILE_MONEY', label: 'M-Pesa / mobile money' },
                      { value: 'CASH', label: 'Cash' },
                      { value: 'CREDIT_CARD', label: 'Credit card' }
                  ] } }
            ],
            buttons: [{
                text: 'Record',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window');

                    win.close();

                    Stayio.util.Api.post('/events/deposits/' + depositId + '/pay', {
                        amount: win.lookup('amount').getValue(),
                        method: win.lookup('method').getValue()
                    }).then(function () {
                        Ext.toast({ html: 'Deposit recorded.', align: 't' });
                        me.load();

                        if (record) {
                            me.showDetail(record.get('id'));
                        }
                    }, function (message) {
                        Ext.Msg.alert('Could not record the deposit', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    onConfirm: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.put('/events/' + record.get('id') + '/confirm', {})
            .then(function () {
                Ext.toast({ html: 'Event confirmed.', align: 't' });
                me.load();
            }, function (message) {
                Ext.Msg.alert('Cannot confirm yet', message);
            });
    },

    onCharge: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.confirm('Charge to folio',
            'Post ' + Stayio.util.Formatters.currency(record.get('total_value'))
            + ' to this event\'s folio? Repeating this will not double-charge.',
            function (choice) {
                if (choice !== 'yes') {
                    return;
                }

                Stayio.util.Api.post('/events/' + record.get('id') + '/charge', {})
                    .then(function () {
                        Ext.toast({ html: 'Charged to the event folio.', align: 't' });
                        me.load();
                        me.showDetail(record.get('id'));
                    }, function (message) {
                        Ext.Msg.alert('Could not charge the event', message);
                    });
            });
    }
});
