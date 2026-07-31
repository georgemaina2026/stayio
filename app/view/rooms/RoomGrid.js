/**
 * Room inventory grid with status summary and status-change actions.
 *
 * Rewritten. Faults in the version this replaces:
 *   - Columns bound to room_type, floor, block and max_occupancy; the API
 *     returns room_type_name, floor_number, wing and max_capacity, so those
 *     four columns rendered blank.
 *   - `renderer: Stayio.util.Formatters.money` was dereferenced while the class
 *     body was being evaluated, which is before the Formatters singleton is
 *     guaranteed to exist — the renderer was frequently undefined. String
 *     renderer names are resolved lazily and against the ViewController, which
 *     is what this uses.
 *   - `renderer: 'renderStatus'` named a method defined on the panel, but Ext
 *     resolves string renderers on the ViewController, so it never bound.
 *   - A pagingtoolbar was docked to a store that does not page.
 *   - None of the toolbar buttons had a handler.
 */
Ext.define('Stayio.view.rooms.RoomGrid', {
    extend: 'Ext.grid.Panel',
    xtype: 'roomgrid',

    requires: [
        'Stayio.view.rooms.RoomGridController',
        'Stayio.store.Rooms',
        'Stayio.util.Formatters',
        'Ext.grid.filters.Filters',
        'Ext.form.field.ComboBox',
        'Ext.toolbar.TextItem'
    ],

    controller: 'roomgrid',

    title: 'Room Inventory',
    cls: 'stayio-grid-header',

    store: { type: 'rooms' },

    columnLines: true,
    plugins: ['gridfilters'],

    selModel: { type: 'rowmodel', mode: 'SINGLE' },

    viewConfig: {
        stripeRows: true,
        // Rooms out of service are visually de-emphasised so the sellable
        // inventory reads at a glance.
        getRowClass: function (record) {
            if (['OOO', 'MAINTENANCE'].indexOf(record.get('status')) !== -1) {
                return 'stayio-row-warning';
            }

            return '';
        }
    },

    columns: [{
        text: 'Room',
        dataIndex: 'room_number',
        width: 90,
        filter: 'string'
    }, {
        text: 'Type',
        dataIndex: 'room_type_name',
        flex: 1,
        minWidth: 130,
        filter: 'list'
    }, {
        text: 'Location',
        dataIndex: 'location_label',
        width: 160,
        // A calculated field is not sortable server-side; sort by the real one.
        sorter: { property: 'floor_number' }
    }, {
        text: 'Wing',
        dataIndex: 'wing',
        width: 80,
        filter: 'list'
    }, {
        text: 'Status',
        dataIndex: 'status',
        width: 130,
        align: 'center',
        renderer: 'renderStatus',
        filter: 'list'
    }, {
        text: 'Housekeeping',
        dataIndex: 'housekeeping_status',
        width: 125,
        align: 'center',
        renderer: 'renderStatus',
        filter: 'list'
    }, {
        text: 'Guest',
        dataIndex: 'guest_name',
        flex: 1,
        minWidth: 150,
        renderer: 'renderGuest'
    }, {
        text: 'Departs',
        dataIndex: 'departure_date',
        width: 100,
        align: 'center',
        renderer: 'renderShortDate'
    }, {
        text: 'Rate',
        dataIndex: 'base_rate',
        width: 110,
        align: 'right',
        tdCls: 'stayio-numeric',
        renderer: 'renderMoney'
    }, {
        text: 'Pax',
        dataIndex: 'max_capacity',
        width: 60,
        align: 'center'
    }],

    tbar: [{
        text: 'Mark Clean',
        itemId: 'markClean',
        iconCls: 'x-fa fa-check',
        disabled: true,
        handler: 'onMarkClean'
    }, {
        text: 'Mark Dirty',
        itemId: 'markDirty',
        iconCls: 'x-fa fa-broom',
        disabled: true,
        handler: 'onMarkDirty'
    }, {
        text: 'Inspected',
        itemId: 'markInspected',
        iconCls: 'x-fa fa-clipboard-check',
        disabled: true,
        handler: 'onMarkInspected'
    },
        '-',
    {
        text: 'Out of Service',
        itemId: 'markOoo',
        iconCls: 'x-fa fa-ban',
        disabled: true,
        handler: 'onMarkOutOfService'
    }, {
        text: 'Return to Service',
        itemId: 'returnToService',
        iconCls: 'x-fa fa-undo',
        disabled: true,
        handler: 'onReturnToService'
    },
        '->',
    {
        xtype: 'combobox',
        itemId: 'statusFilter',
        emptyText: 'All statuses',
        width: 165,
        editable: false,
        queryMode: 'local',
        displayField: 'label',
        valueField: 'value',
        store: {
            fields: ['value', 'label'],
            data: [
                { value: '', label: 'All statuses' },
                { value: 'VACANT_CLEAN', label: 'Vacant Clean' },
                { value: 'VACANT_DIRTY', label: 'Vacant Dirty' },
                { value: 'INSPECTED', label: 'Inspected' },
                { value: 'OCCUPIED', label: 'Occupied' },
                { value: 'OOO', label: 'Out of Order' },
                { value: 'MAINTENANCE', label: 'Maintenance' }
            ]
        },
        listeners: { change: 'onStatusFilterChange' }
    }, {
        xtype: 'textfield',
        itemId: 'searchField',
        emptyText: 'Search room or type…',
        width: 200,
        // Filter as the user types, but not on every keystroke.
        enableKeyEvents: true,
        listeners: {
            change: { fn: 'onSearchChange', buffer: 250 }
        }
    }, {
        xtype: 'button',
        iconCls: 'x-fa fa-sync',
        tooltip: 'Refresh',
        handler: 'onRefresh'
    }],

    // Status tile summary, filled from the X-Room-Stats header.
    bbar: [{
        xtype: 'tbtext',
        itemId: 'statusSummary',
        html: '&nbsp;'
    }]
});
