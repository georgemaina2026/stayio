/**
 * Stock control behaviour.
 *
 * Every stock change goes through one movement dialog rather than inline
 * editing. Editing a level directly would let stock change with no record of
 * why, which is precisely what the movements ledger exists to prevent.
 */
Ext.define('Stayio.view.inventory.StockGridController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.inventory-main',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'inventory-main #levelsGrid': {
            selectionchange: 'onLevelSelected'
        }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        var me = this;

        // Reference data first: the movement dialogs need items and locations,
        // and offering a dialog that cannot be filled in is worse than a brief
        // wait.
        Ext.Promise.all([
            Stayio.util.Api.get('/inventory/locations'),
            Stayio.util.Api.get('/inventory/items')
        ]).then(function (results) {
            me.locations = results[0] || [];
            me.items = results[1] || [];

            me.getView().down('#locationFilter').getStore().loadData(
                [{ id: '', name: 'All locations' }].concat(me.locations)
            );

            me.loadLevels();
            me.loadMovements();
        }, function (message) {
            Ext.Msg.alert('Could not load inventory', message);
        });
    },

    // -- Loading -------------------------------------------------------------

    loadLevels: function () {
        var me = this,
            view = me.getView(),
            grid = view.down('#levelsGrid'),
            params = {};

        if (view.down('#locationFilter').getValue()) {
            params.location_id = view.down('#locationFilter').getValue();
        }

        if (view.down('#lowOnly').getValue()) {
            params.low_only = '1';
        }

        if (view.down('#searchField').getValue()) {
            params.search = view.down('#searchField').getValue();
        }

        grid.mask('Loading stock…');

        // Raw, so the summary header travels with the rows it describes.
        Stayio.util.Api.request({ url: '/inventory/stock', params: params, raw: true })
            .then(function (payload) {
                grid.unmask();
                grid.getStore().loadData(payload.data || []);
                me.renderSummary(payload.data || []);
            }, function (message) {
                grid.unmask();
                Ext.Msg.alert('Could not load stock', message);
            });
    },

    loadMovements: function (itemId) {
        var grid = this.getView().down('#movementsGrid');

        Stayio.util.Api.get('/inventory/movements', itemId ? { item_id: itemId } : {})
            .then(function (rows) {
                grid.getStore().loadData(rows || []);
            }, Ext.emptyFn);
    },

    /**
     * Derived from the loaded rows rather than fetched separately, so the bar
     * cannot disagree with the grid above it.
     */
    renderSummary: function (rows) {
        var F = Stayio.util.Formatters,
            out = 0,
            low = 0,
            value = 0;

        Ext.each(rows, function (row) {
            var state = Number(row.stock_state);

            if (state === 3) {
                out++;
            } else if (state === 2) {
                low++;
            }

            value += parseFloat(row.value_at_cost || 0);
        });

        this.getView().down('#stockSummary').setHtml(
            '<span class="stayio-pill stayio-status-occupied">Lines: <b>' + rows.length + '</b></span> &nbsp;'
            + '<span class="stayio-pill stayio-status-vacant_dirty">Low: <b>' + low + '</b></span> &nbsp;'
            + '<span class="stayio-pill stayio-status-cancelled">Out: <b>' + out + '</b></span> &nbsp;'
            + '<span class="stayio-muted">Value at cost ' + F.currency(value) + '</span>'
        );
    },

    onRefresh: function () { this.loadLevels(); },
    onRefreshMovements: function () { this.loadMovements(); },
    onFilterChange: function () { this.loadLevels(); },

    // -- Renderers -----------------------------------------------------------

    renderQty: function (value) {
        var n = parseFloat(value || 0);

        // Trailing zeros on a whole count are noise: 24 not 24.00.
        return n % 1 === 0 ? String(n) : Ext.util.Format.number(n, '0,000.00');
    },

    renderReserved: function (value) {
        var n = parseFloat(value || 0);

        return n ? '<span class="stayio-accent">' + this.renderQty(n) + '</span>' : '';
    },

    renderMoney: function (value) {
        return Stayio.util.Formatters.money(value);
    },

    renderCounted: function (value) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-muted">never</span>';
    },

    renderLocation: function (value) {
        return value ? Ext.String.htmlEncode(value) : '<span class="stayio-muted">—</span>';
    },

    renderReference: function (value, meta, record) {
        if (!value || value === 'MANUAL') {
            return '<span class="stayio-muted">manual</span>';
        }

        // MINIBAR movements come from housekeeping posting a guest charge, so
        // the two modules can be traced to each other.
        return '<span class="stayio-pill stayio-status-billed">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>'
            + (record.get('reference_id') ? ' #' + record.get('reference_id') : '');
    },

    renderMovementType: function (value) {
        var tone = {
            RECEIPT: 'clean', RETURN: 'clean',
            ISSUE: 'vacant_dirty', TRANSFER: 'inspected',
            ADJUSTMENT: 'rush', WASTE: 'cancelled'
        }[value] || 'normal';

        return '<span class="stayio-pill stayio-status-' + tone + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    // -- Selection -----------------------------------------------------------

    onLevelSelected: function (grid, selected) {
        var view = this.getView(),
            has = selected && selected.length > 0,
            mayManage = Stayio.util.Session.can('inventory.manage');

        view.down('#adjustBtn').setDisabled(!has || !mayManage);
        view.down('#wasteBtn').setDisabled(!has || !mayManage);
        view.down('#historyBtn').setDisabled(!has);
    },

    selected: function () {
        return this.getView().down('#levelsGrid').getSelection()[0] || null;
    },

    onItemHistory: function () {
        var record = this.selected();

        if (!record) {
            return;
        }

        this.loadMovements(record.get('item_id'));
        this.getView().setActiveTab(1);
    },

    // -- Movements -----------------------------------------------------------

    onReceive: function () {
        this.showMovement('RECEIPT', 'Receive stock', { needsTo: true, needsCost: true });
    },

    onIssue: function () {
        this.showMovement('ISSUE', 'Issue stock', { needsFrom: true });
    },

    onTransfer: function () {
        this.showMovement('TRANSFER', 'Transfer between locations',
            { needsFrom: true, needsTo: true });
    },

    onAdjust: function () {
        var record = this.selected();

        this.showMovement('ADJUSTMENT', 'Adjust counted quantity', {
            needsTo: true,
            requiresNote: true,
            record: record,
            // An adjustment states what was physically counted, not a delta —
            // asking for a difference is how sign errors get in.
            qtyLabel: 'Counted quantity',
            hint: 'Enter the quantity actually counted. The difference is recorded '
                + 'against your name with the reason you give.'
        });
    },

    onWaste: function () {
        var record = this.selected();

        this.showMovement('WASTE', 'Record waste or breakage', {
            needsFrom: true,
            requiresNote: true,
            record: record
        });
    },

    /**
     * One dialog for every movement type, shaped by the options.
     */
    showMovement: function (type, title, options) {
        var me = this,
            record = options.record || me.selected(),
            locationData = Ext.Array.map(me.locations || [], function (l) {
                return { id: l.id, name: l.name + ' (' + l.location_type.toLowerCase() + ')' };
            }),
            items = [];

        if (options.hint) {
            items.push({
                xtype: 'component',
                cls: 'stayio-muted',
                html: Ext.String.htmlEncode(options.hint),
                margin: '0 0 12 0'
            });
        }

        items.push({
            xtype: 'combobox',
            reference: 'item_id',
            fieldLabel: 'Item',
            labelAlign: 'top',
            editable: true,
            anyMatch: true,
            forceSelection: true,
            queryMode: 'local',
            displayField: 'label',
            valueField: 'id',
            allowBlank: false,
            value: record ? record.get('item_id') : null,
            store: {
                fields: ['id', 'label'],
                data: Ext.Array.map(me.items || [], function (i) {
                    return { id: i.id, label: i.sku + ' — ' + i.name };
                })
            }
        });

        if (options.needsFrom) {
            items.push({
                xtype: 'combobox', reference: 'from_location_id',
                fieldLabel: 'From location', labelAlign: 'top',
                editable: false, queryMode: 'local', displayField: 'name', valueField: 'id',
                allowBlank: false,
                value: record ? record.get('location_id') : null,
                store: { fields: ['id', 'name'], data: locationData }
            });
        }

        if (options.needsTo) {
            items.push({
                xtype: 'combobox', reference: 'to_location_id',
                fieldLabel: options.needsFrom ? 'To location' : 'Location', labelAlign: 'top',
                editable: false, queryMode: 'local', displayField: 'name', valueField: 'id',
                allowBlank: false,
                value: record ? record.get('location_id') : null,
                store: { fields: ['id', 'name'], data: locationData }
            });
        }

        items.push({
            xtype: 'numberfield',
            reference: 'qty',
            fieldLabel: options.qtyLabel || 'Quantity',
            labelAlign: 'top',
            minValue: 0,
            decimalPrecision: 2,
            allowBlank: false,
            value: type === 'ADJUSTMENT' && record ? record.get('qty_on_hand') : null
        });

        if (options.needsCost) {
            items.push({
                xtype: 'numberfield', reference: 'unit_cost',
                fieldLabel: 'Unit cost (rolls the weighted average)', labelAlign: 'top',
                minValue: 0, decimalPrecision: 4,
                value: record ? record.get('avg_cost') : null
            });
        }

        items.push({
            xtype: 'textareafield',
            reference: 'notes',
            fieldLabel: options.requiresNote ? 'Reason (required)' : 'Note',
            labelAlign: 'top',
            height: 70,
            allowBlank: !options.requiresNote
        });

        Ext.create('Ext.window.Window', {
            title: title,
            modal: true,
            width: 430,
            bodyPadding: 16,
            referenceHolder: true,
            scrollable: 'y',
            maxHeight: 560,
            layout: { type: 'vbox', align: 'stretch' },
            items: items,
            buttons: [{
                text: 'Record movement',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        body = { movement_type: type };

                    Ext.each(['item_id', 'from_location_id', 'to_location_id',
                              'qty', 'unit_cost', 'notes'], function (field) {
                        var cmp = win.lookup(field);

                        if (!cmp) {
                            return;
                        }

                        var value = cmp.getValue();

                        if (value !== null && value !== '') {
                            body[field] = value;
                        }
                    });

                    if (body.item_id === undefined || body.qty === undefined) {
                        Ext.toast('Choose an item and enter a quantity.');
                        return;
                    }

                    if (options.requiresNote && !body.notes) {
                        Ext.toast('A reason is required.');
                        return;
                    }

                    win.close();

                    Stayio.util.Api.post('/inventory/movements', body).then(function () {
                        Ext.toast({ html: 'Movement recorded.', align: 't' });
                        me.loadLevels();
                        me.loadMovements();
                    }, function (message) {
                        Ext.Msg.alert('Could not record the movement', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    }
});
