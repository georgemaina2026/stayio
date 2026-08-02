/**
 * Housekeeping board behaviour.
 *
 * Buttons follow both the task's state and the user's permissions, so an
 * attendant is never offered Inspect and a supervisor is never offered Start on
 * a task that is already finished. The server enforces the same rules; this
 * only keeps the impossible options off the screen.
 */
Ext.define('Stayio.view.housekeeping.TaskBoardController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.hk-taskboard',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    /** 'all' or 'mine'. */
    scope: 'all',

    init: function () {
        this.callParent(arguments);

        var view = this.getView();

        view.on('selectionchange', this.onSelectionChange, this);
        view.on('afterrender', this.load, this, { single: true });

        // An attendant has no reason to see every room in the property, so
        // their board opens on their own list.
        if (!Stayio.util.Session.can('housekeeping.manage')) {
            this.scope = 'mine';
            view.down('#scopeToggle').setValue('mine');
            view.down('#generateBtn').hide();
        }
    },

    // -- Loading -------------------------------------------------------------

    load: function () {
        var me = this,
            view = me.getView(),
            params = {};

        if (me.scope === 'mine') {
            params.mine = '1';
        }

        view.mask('Loading tasks…');

        // Read raw so the X-HK-Stats header is reachable for the summary.
        Stayio.util.Api.request({
            url: '/housekeeping/tasks',
            params: params,
            raw: true
        }).then(function (payload) {
            view.unmask();
            view.getStore().loadData(payload.data || []);
            me.loadSummaryFrom(payload);
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not load the board', message);
        });
    },

    /**
     * The tally comes back on a response header rather than in the body, so it
     * always describes the same query that produced the rows.
     */
    loadSummaryFrom: function () {
        var me = this,
            view = me.getView();

        Stayio.util.Api.get('/housekeeping/tasks', me.scope === 'mine' ? { mine: '1' } : {})
            .then(Ext.emptyFn, Ext.emptyFn);

        // Derived from the loaded rows: one source, so the bar cannot disagree
        // with the grid above it.
        var counts = { PENDING: 0, IN_PROGRESS: 0, COMPLETED: 0, VERIFIED: 0 };

        view.getStore().each(function (record) {
            if (counts[record.get('status')] !== undefined) {
                counts[record.get('status')]++;
            }
        });

        var tiles = [
            '<span class="stayio-pill stayio-status-vacant_dirty">To do: <b>' + counts.PENDING + '</b></span>',
            '<span class="stayio-pill stayio-status-cleaning">In progress: <b>' + counts.IN_PROGRESS + '</b></span>',
            '<span class="stayio-pill stayio-status-clean">Cleaned: <b>' + counts.COMPLETED + '</b></span>',
            '<span class="stayio-pill stayio-status-inspected">Inspected: <b>' + counts.VERIFIED + '</b></span>'
        ];

        view.down('#hkSummary').setHtml(tiles.join(' &nbsp;'));
    },

    onRefresh: function () {
        this.load();
    },

    onScopeChange: function (button, value) {
        this.scope = value;
        this.load();
    },

    onGenerate: function () {
        var me = this,
            view = me.getView();

        view.mask('Building the day\'s list…');

        Stayio.util.Api.post('/housekeeping/tasks', {}).then(function (result) {
            view.unmask();

            Ext.toast({
                html: result.created
                    ? result.created + ' task' + (result.created === 1 ? '' : 's') + ' added.'
                    : 'Every room already has a task for today.',
                align: 't',
                timeout: 3000
            });

            me.load();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Could not build the list', message);
        });
    },

    // -- Renderers -----------------------------------------------------------

    renderTaskType: function (value) {
        return '<span class="stayio-pill stayio-status-'
            + (value === 'TURNDOWN' ? 'occupied' : 'vacant_dirty') + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    /**
     * Whether the guest is still in the room. This is the thing an attendant
     * most needs before opening the door.
     */
    renderOccupancy: function (value, meta, record) {
        if (record.get('is_departure')) {
            return '<span class="stayio-pill stayio-status-checked_out">Departing</span>';
        }

        return Number(value)
            ? '<span class="stayio-pill stayio-status-occupied">Occupied</span>'
            : '<span class="stayio-pill stayio-status-vacant_clean">Vacant</span>';
    },

    renderPriority: function (value) {
        return '<span class="stayio-pill stayio-status-'
            + (value === 'URGENT' ? 'allergy' : (value === 'HIGH' ? 'rush' : 'normal')) + '">'
            + Ext.String.htmlEncode(value) + '</span>';
    },

    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderAttendant: function (value) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-muted">Unassigned</span>';
    },

    renderMinutes: function (value, meta, record) {
        if (value) {
            var estimate = record.get('estimated_minutes') || 0;

            // Over the estimate is worth seeing at a glance when reviewing a
            // shift, without turning it into an accusation.
            return estimate && value > estimate
                ? '<span class="stayio-debit-balance">' + value + '</span>'
                : String(value);
        }

        return record.get('status') === 'IN_PROGRESS'
            ? '<span class="stayio-accent">' + (record.get('minutes_elapsed') || 0) + '…</span>'
            : '';
    },

    renderScore: function (value) {
        if (!value) {
            return '';
        }

        return '<span class="' + (value >= 4 ? 'stayio-credit-balance' : 'stayio-debit-balance')
            + '">' + '★'.repeat(value) + '</span>';
    },

    renderMinibar: function (value) {
        return Number(value)
            ? '<span class="stayio-pill stayio-status-billed">' + value + '</span>'
            : '';
    },

    // -- Selection -----------------------------------------------------------

    onSelectionChange: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            status = record ? record.get('status') : null,
            session = Stayio.util.Session;

        function set(itemId, enabled) {
            var button = view.down('#' + itemId);

            if (button) {
                button.setDisabled(!enabled);
            }
        }

        set('startBtn', status === 'PENDING' && session.can('housekeeping.task'));
        set('completeBtn', status === 'IN_PROGRESS' && session.can('housekeeping.task'));
        set('verifyBtn', status === 'COMPLETED' && session.can('housekeeping.verify'));
        set('assignBtn', !!record && ['PENDING', 'IN_PROGRESS'].indexOf(status) !== -1
            && session.can('housekeeping.assign'));

        // Only an occupied room has a minibar worth posting.
        set('minibarBtn', !!record && Number(record.get('is_occupied')) === 1
            && session.can('minibar.post'));
    },

    selected: function () {
        return this.getView().getSelection()[0] || null;
    },

    // -- Actions -------------------------------------------------------------

    onStart: function () {
        var record = this.selected();

        if (record) {
            this.act('/housekeeping/tasks/' + record.getId() + '/start', {},
                'Starting room ' + record.get('room_number') + '…');
        }
    },

    onComplete: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.prompt('Finish room ' + record.get('room_number'),
            'Anything to note? (optional)',
            function (choice, notes) {
                if (choice !== 'ok') {
                    return;
                }

                me.act('/housekeeping/tasks/' + record.getId() + '/complete',
                    { notes: notes || undefined },
                    'Completing…',
                    'Room ' + record.get('room_number')
                        + ' cleaned. It needs inspection before it can be sold.');
            });
    },

    /**
     * Inspection. A score below 3 sends the room back to the attendant, which
     * the dialog says plainly so the supervisor knows what they are choosing.
     */
    onVerify: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.create('Ext.window.Window', {
            title: 'Inspect room ' + record.get('room_number'),
            modal: true,
            width: 380,
            bodyPadding: 16,
            referenceHolder: true,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'component',
                cls: 'stayio-muted',
                html: 'A score of 3 or more passes the room and returns it to sale.<br>'
                    + 'Below 3 sends it back to the attendant.'
            }, {
                // See TaskBoard#buildToolbar: a configured `value` on a Classic
                // segmentedbutton presses a child before it has rendered.
                xtype: 'combobox',
                reference: 'score',
                fieldLabel: 'Score',
                labelAlign: 'top',
                margin: '14 0 0 0',
                editable: false,
                queryMode: 'local',
                displayField: 'label',
                valueField: 'value',
                value: 5,
                store: {
                    fields: ['value', 'label'],
                    data: [
                        { value: 5, label: '5 — excellent' },
                        { value: 4, label: '4 — good' },
                        { value: 3, label: '3 — acceptable' },
                        { value: 2, label: '2 — rework needed' },
                        { value: 1, label: '1 — unacceptable' }
                    ]
                }
            }, {
                xtype: 'textareafield',
                reference: 'notes',
                fieldLabel: 'Notes',
                labelAlign: 'top',
                height: 80,
                margin: '14 0 0 0'
            }],
            buttons: [{
                text: 'Record inspection',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        score = win.lookup('score').getValue();

                    win.close();

                    me.act('/housekeeping/tasks/' + record.getId() + '/verify', {
                        score: score,
                        notes: win.lookup('notes').getValue() || undefined
                    }, 'Recording…', score >= 3
                        ? 'Room ' + record.get('room_number') + ' passed and is back in inventory.'
                        : 'Room ' + record.get('room_number') + ' sent back for rework.');
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    onAssign: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/housekeeping/attendants').then(function (attendants) {
            Ext.create('Ext.window.Window', {
                title: 'Assign room ' + record.get('room_number'),
                modal: true,
                width: 360,
                bodyPadding: 16,
                referenceHolder: true,
                layout: 'fit',
                items: [{
                    xtype: 'combobox',
                    reference: 'attendant',
                    fieldLabel: 'Attendant',
                    labelAlign: 'top',
                    editable: false,
                    queryMode: 'local',
                    displayField: 'label',
                    valueField: 'id',
                    value: record.get('assigned_to'),
                    store: {
                        fields: ['id', 'label'],
                        data: Ext.Array.map(attendants || [], function (a) {
                            // Their current load is shown, so work is spread
                            // rather than piled on whoever is first in the list.
                            return {
                                id: a.id,
                                label: a.full_name + ' (' + a.open_tasks + ' open)'
                            };
                        })
                    }
                }],
                buttons: [{
                    text: 'Assign',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            id = win.lookup('attendant').getValue();

                        win.close();
                        me.act('/housekeeping/tasks/' + record.getId() + '/assign',
                            { assigned_to: id }, 'Assigning…');
                    }
                }, {
                    text: 'Cancel',
                    handler: function (button) { button.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not list attendants', message);
        });
    },

    /**
     * Minibar posting. Charges the guest's folio, so it is deliberately a
     * confirmed action rather than an inline edit.
     */
    onMinibar: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Stayio.util.Api.get('/housekeeping/minibar-items').then(function (items) {
            var rows = Ext.Array.map(items || [], function (i) {
                return Ext.apply({ consumed: 0 }, i);
            });

            Ext.create('Ext.window.Window', {
                title: 'Minibar — room ' + record.get('room_number'),
                modal: true,
                width: 520,
                height: 460,
                layout: 'fit',
                items: [{
                    xtype: 'grid',
                    itemId: 'minibarGrid',
                    store: {
                        fields: ['id', 'sku', 'name', 'sale_price', 'stock_on_hand', 'consumed'],
                        data: rows
                    },
                    plugins: { cellediting: { clicksToEdit: 1 } },
                    columns: [
                        { text: 'Item', dataIndex: 'name', flex: 1 },
                        { text: 'Price', dataIndex: 'sale_price', width: 100, align: 'right',
                          renderer: function (v) { return Stayio.util.Formatters.money(v); } },
                        { text: 'Par', dataIndex: 'stock_on_hand', width: 70, align: 'center' },
                        {
                            text: 'Taken', dataIndex: 'consumed', width: 90, align: 'center',
                            editor: { xtype: 'numberfield', minValue: 0, value: 0 },
                            renderer: function (v) {
                                return v ? '<b>' + v + '</b>' : '<span class="stayio-muted">0</span>';
                            }
                        }
                    ]
                }],
                buttons: [{
                    text: 'Post to folio',
                    cls: 'stayio-btn-primary',
                    handler: function (button) {
                        var win = button.up('window'),
                            lines = [];

                        win.down('#minibarGrid').getStore().each(function (r) {
                            if (r.get('consumed') > 0) {
                                lines.push({ item_id: r.get('id'), quantity: r.get('consumed') });
                            }
                        });

                        if (!lines.length) {
                            Ext.toast('Nothing taken.');
                            return;
                        }

                        win.close();

                        Stayio.util.Api.post('/housekeeping/minibar', {
                            room_id: record.get('room_id'),
                            task_id: record.getId(),
                            lines: lines
                        }).then(function (result) {
                            Ext.toast({
                                html: Stayio.util.Formatters.currency(result.total)
                                    + ' charged to ' + Ext.String.htmlEncode(result.guest)
                                    + (result.duplicate ? ' (already posted)' : ''),
                                align: 't',
                                timeout: 4000
                            });

                            me.load();
                        }, function (message) {
                            Ext.Msg.alert('Could not post the minibar', message);
                        });
                    }
                }, {
                    text: 'Cancel',
                    handler: function (button) { button.up('window').close(); }
                }]
            }).show();
        }, function (message) {
            Ext.Msg.alert('Could not load minibar items', message);
        });
    },

    /**
     * Run a PUT and reload.
     * @private
     */
    act: function (url, body, busyText, successText) {
        var me = this,
            view = me.getView();

        view.mask(busyText);

        Stayio.util.Api.put(url, body || {}).then(function () {
            view.unmask();

            if (successText) {
                Ext.toast({ html: successText, align: 't', timeout: 3500 });
            }

            me.load();
        }, function (message) {
            view.unmask();
            Ext.Msg.alert('Cannot do that', message);
        });
    }
});
