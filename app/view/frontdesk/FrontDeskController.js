/**
 * Front desk behaviour: loading the day sheet, and the check-in / check-out /
 * folio actions.
 *
 * Buttons are enabled from the selected reservation's state, which keeps the
 * obvious mistakes off the wire. The server remains the authority — it is what
 * refuses a check-in with an unassigned room, or a check-out with money owing.
 */
Ext.define('Stayio.view.frontdesk.FrontDeskController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.frontdesk',

    requires: [
        'Stayio.util.Api',
        'Stayio.util.Formatters',
        'Stayio.util.Session',
        'Stayio.view.frontdesk.FolioWindow'
    ],

    /**
     * One listener for all three grids, so the enable/disable rules live in a
     * single place rather than being repeated per tab.
     */
    control: {
        'frontdeskpanel grid': {
            selectionchange: 'onGridSelectionChange'
        },
        'frontdeskpanel #deskTabs': {
            // Switching tabs leaves the previous tab's selection behind, so the
            // buttons would otherwise stay enabled for a row that is no longer
            // visible.
            tabchange: 'onTabChange'
        }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.loadDaySheet, this, { single: true });
    },

    onTabChange: function (tabPanel, newTab) {
        this.onGridSelectionChange(newTab, newTab.getSelection ? newTab.getSelection() : []);
    },

    // -- Loading -------------------------------------------------------------

    loadDaySheet: function () {
        var me = this,
            view = me.getView();

        view.mask('Loading the day sheet…');

        Stayio.util.Api.get('/frontdesk/summary').then(function (data) {
            view.unmask();
            me.daySheet = data;

            me.fill('#arrivalsTab', (data.arrivals || []).concat(data.overdue_arrivals || []));
            me.fill('#departuresTab', (data.departures || []).concat(data.overdue_departures || []));
            me.fill('#inHouseTab', data.in_house || []);

            me.renderStats(data);

            view.down('#dateLabel').setHtml(
                'Front Desk &nbsp;<span class="stayio-muted">business date '
                + Ext.String.htmlEncode(data.business_date) + '</span>'
            );
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not load the day sheet', message);
        });
    },

    /**
     * Load rows into one of the three grids.
     *
     * The stores are declared without fields so Ext infers them from the first
     * record; the API shape is the contract here rather than a model.
     */
    fill: function (selector, rows) {
        var grid = this.getView().down(selector);

        if (grid) {
            grid.getStore().loadData(rows || []);
            grid.setTitle(grid.initialConfig.title + ' (' + (rows || []).length + ')');
        }
    },

    renderStats: function (data) {
        var stats = data.stats || {},
            bar = this.getView().down('#statsBar'),
            tiles = [];

        function tile(label, value, cls) {
            tiles.push('<span class="stayio-pill ' + (cls || '') + '">'
                + label + ': <b>' + (value || 0) + '</b></span>');
        }

        tile('Arrivals', stats.arrivals, 'stayio-status-confirmed');
        tile('Departures', stats.departures, 'stayio-status-checked_out');
        tile('In house', stats.in_house, 'stayio-status-occupied');

        // Only shown when they are non-zero: an always-visible zero trains
        // people to stop reading the row.
        if (stats.overdue_arrivals) {
            tile('Overdue arrivals', stats.overdue_arrivals, 'stayio-status-no_show');
        }

        if (stats.overdue_departures) {
            tile('Overdue departures', stats.overdue_departures, 'stayio-status-cancelled');
        }

        bar.setHtml(tiles.join(' &nbsp;'));
    },

    onRefresh: function () {
        this.loadDaySheet();
    },

    // -- Renderers -----------------------------------------------------------

    renderGuest: function (value, meta, record) {
        var vip = record.get('vip_level'),
            html = Ext.String.htmlEncode(value || '');

        if (vip && vip !== 'NONE') {
            html += ' <span class="stayio-pill stayio-status-vip">'
                + Ext.String.htmlEncode(vip) + '</span>';
        }

        return html;
    },

    renderRooms: function (value, meta, record) {
        if (!value) {
            // An unassigned booking is the single most actionable thing on the
            // arrivals list, so it is called out rather than left blank.
            return '<span class="stayio-pill stayio-status-vacant_dirty">Unassigned</span>';
        }

        return Ext.String.htmlEncode(value);
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderHumanised: function (value) {
        return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value));
    },

    renderMoney: function (value) {
        return Stayio.util.Formatters.money(value);
    },

    /**
     * A folio balance. Zero is shown in grey rather than as a figure, so the
     * eye goes to the rooms that still owe something.
     */
    renderBalance: function (value) {
        var amount = parseFloat(value || 0);

        if (!amount) {
            return '<span class="stayio-muted">settled</span>';
        }

        return '<span class="' + (amount > 0 ? 'stayio-debit-balance' : 'stayio-credit-balance') + '">'
            + Stayio.util.Formatters.money(Math.abs(amount))
            + (amount < 0 ? ' CR' : '') + '</span>';
    },

    // -- Selection -----------------------------------------------------------

    /**
     * Enable the actions that make sense for what is selected.
     *
     * Wired from the panel's grids via a single listener rather than three, so
     * the rules live in one place.
     */
    onGridSelectionChange: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            status = record ? record.get('status') : null,
            assigned = record ? !!record.get('room_numbers') : false,
            session = Stayio.util.Session;

        function set(itemId, enabled) {
            var button = view.down('#' + itemId);

            if (button) {
                button.setDisabled(!enabled);
            }
        }

        set('checkInBtn', !!record && ['CONFIRMED', 'TENTATIVE'].indexOf(status) !== -1
            && assigned && session.can('reservation.checkin'));
        set('assignBtn', !!record && ['CONFIRMED', 'TENTATIVE'].indexOf(status) !== -1
            && session.can('reservation.update'));
        set('cancelBtn', !!record && ['CONFIRMED', 'TENTATIVE'].indexOf(status) !== -1
            && session.can('reservation.cancel'));

        set('checkOutBtn', !!record && status === 'CHECKED_IN' && session.can('reservation.checkout'));
        set('checkOutBtn2', !!record && status === 'CHECKED_IN' && session.can('reservation.checkout'));

        set('folioBtn', !!(record && record.get('folio_id')) && session.can('folio.view'));
        set('folioBtn2', !!(record && record.get('folio_id')) && session.can('folio.view'));
    },

    selected: function () {
        var tab = this.getView().down('#deskTabs').getActiveTab();

        return tab && tab.getSelection ? (tab.getSelection()[0] || null) : null;
    },

    // -- Actions -------------------------------------------------------------

    onCheckIn: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        me.act('/reservations/' + record.getId() + '/checkin', null,
            'Checking in ' + record.get('guest_name') + '…',
            function (updated) {
                Ext.toast({
                    html: Ext.String.htmlEncode(record.get('guest_name'))
                        + ' checked into room ' + Ext.String.htmlEncode(updated.room_numbers || ''),
                    align: 't',
                    timeout: 3500
                });
            });
    },

    onCheckOut: function () {
        var me = this,
            record = me.selected(),
            balance = record ? parseFloat(record.get('folio_balance') || 0) : 0;

        if (!record) {
            return;
        }

        // The server refuses a check-out with a balance unless told otherwise.
        // Asking here rather than letting it fail means the clerk makes the
        // decision knowingly, and it is recorded on the audit entry.
        if (Math.abs(balance) > 0.01) {
            Ext.Msg.show({
                title: 'Balance outstanding',
                message: Ext.String.htmlEncode(record.get('guest_name')) + ' still owes '
                    + Stayio.util.Formatters.currency(balance)
                    + '.<br><br>Check out anyway and leave the folio open?',
                buttons: Ext.Msg.YESNO,
                buttonText: { yes: 'Check out anyway', no: 'Settle first' },
                icon: Ext.Msg.WARNING,
                fn: function (choice) {
                    if (choice === 'yes') {
                        me.doCheckOut(record, true);
                    } else {
                        me.onOpenFolio();
                    }
                }
            });

            return;
        }

        me.doCheckOut(record, false);
    },

    doCheckOut: function (record, allowOutstanding) {
        this.act(
            '/reservations/' + record.getId() + '/checkout',
            { allow_outstanding: !!allowOutstanding },
            'Checking out ' + record.get('guest_name') + '…',
            function (updated) {
                Ext.toast({
                    html: Ext.String.htmlEncode(record.get('guest_name'))
                        + ' checked out. Room '
                        + Ext.String.htmlEncode(updated.room_numbers || '')
                        + ' is now vacant dirty.',
                    align: 't',
                    timeout: 3500
                });
            }
        );
    },

    onCancel: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.prompt('Cancel booking',
            'Reason for cancelling ' + record.get('reservation_code') + ':',
            function (choice, reason) {
                if (choice !== 'ok' || !reason) {
                    return;
                }

                me.act('/reservations/' + record.getId() + '/cancel', { reason: reason },
                    'Cancelling…',
                    function () {
                        Ext.toast({ html: 'Booking cancelled.', align: 't' });
                    });
            });
    },

    onAssignRoom: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/reservations/' + record.getId()).then(function (reservation) {
            var line = Ext.Array.findBy(reservation.rooms || [], function (r) {
                return !r.room_id;
            }) || (reservation.rooms || [])[0];

            if (!line) {
                Ext.Msg.alert('Nothing to assign', 'This booking has no room lines.');
                return;
            }

            me.showRoomPicker(record, line);
        }, function (message) {
            Ext.Msg.alert('Could not load the booking', message);
        });
    },

    showRoomPicker: function (record, line) {
        var me = this;

        Stayio.util.Api.get('/reservations/' + record.getId() + '/assignable',
            { room_type_id: line.room_type_id }
        ).then(function (rooms) {
            if (!rooms || !rooms.length) {
                Ext.Msg.alert('No rooms free',
                    'No ' + Ext.String.htmlEncode(line.room_type_name)
                    + ' is free for these dates.');
                return;
            }

            Ext.create('Ext.window.Window', {
                title: 'Assign a room — ' + record.get('reservation_code'),
                modal: true,
                width: 420,
                height: 420,
                layout: 'fit',
                items: [{
                    xtype: 'grid',
                    itemId: 'roomPickerGrid',
                    store: { fields: ['id', 'room_number', 'status', 'housekeeping_status', 'floor_name'], data: rooms },
                    columns: [
                        { text: 'Room', dataIndex: 'room_number', width: 90 },
                        { text: 'Floor', dataIndex: 'floor_name', flex: 1 },
                        { text: 'Status', dataIndex: 'status', width: 130, align: 'center',
                          renderer: function (v) { return Stayio.util.Formatters.roomStatus(v); } }
                    ],
                    listeners: {
                        itemdblclick: function (grid, rec) {
                            grid.up('window').close();
                            me.assign(record, line, rec);
                        }
                    }
                }],
                buttons: [{
                    text: 'Assign',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            rec = win.down('#roomPickerGrid').getSelection()[0];

                        if (!rec) {
                            Ext.toast('Choose a room.');
                            return;
                        }

                        win.close();
                        me.assign(record, line, rec);
                    }
                }, {
                    text: 'Cancel',
                    handler: function (button) { button.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not list rooms', message);
        });
    },

    assign: function (record, line, roomRecord) {
        this.act('/reservations/' + record.getId() + '/assign', {
            reservation_room_id: line.id,
            room_id: roomRecord.get('id')
        }, 'Assigning room…', function () {
            Ext.toast({
                html: 'Room ' + Ext.String.htmlEncode(roomRecord.get('room_number')) + ' assigned.',
                align: 't'
            });
        });
    },

    onOpenFolio: function () {
        var record = this.selected();

        if (!record || !record.get('folio_id')) {
            return;
        }

        Ext.create('Stayio.view.frontdesk.FolioWindow', {
            folioId: record.get('folio_id'),
            guestName: record.get('guest_name'),
            listeners: {
                // Charges and payments move the balance, so the day sheet is
                // stale once the folio window has been used.
                foliochanged: this.loadDaySheet,
                scope: this
            }
        }).show();
    },

    /**
     * Run a PUT action, then reload the day sheet.
     * @private
     */
    act: function (url, body, busyText, onDone) {
        var me = this,
            view = me.getView();

        view.mask(busyText);

        Stayio.util.Api.put(url, body || {}).then(function (result) {
            view.unmask();

            if (onDone) {
                onDone(result || {});
            }

            me.loadDaySheet();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Cannot complete that', message);
        });
    }
});
