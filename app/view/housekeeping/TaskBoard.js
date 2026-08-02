/**
 * Housekeeping board.
 *
 * Serves two people with one screen. A supervisor sees every room and can
 * allocate and inspect; an attendant sees their own list and can only start and
 * finish. Which one you get follows from permissions, not a separate app —
 * housekeeping.assign and housekeeping.verify are what a supervisor holds.
 */
Ext.define('Stayio.view.housekeeping.TaskBoard', {
    extend: 'Ext.grid.Panel',
    xtype: 'hk-taskboard',

    requires: [
        'Stayio.view.housekeeping.TaskBoardController',
        'Stayio.util.Formatters',
        'Stayio.util.Session',
        'Ext.grid.filters.Filters'
    ],

    controller: 'hk-taskboard',

    title: 'Housekeeping',
    cls: 'stayio-grid-header',

    /*
     * Fields are declared rather than inferred from the first record.
     *
     * The gridfilters plugin resolves each column's `filter` against the
     * store's model when the grid lays out — which is before any data has
     * arrived. With an inferred (and therefore empty) model, a
     * `filter: 'list'` column throws during layout, and the module then fails
     * to open at all.
     */
    store: {
        fields: [
            'id', 'room_id', 'task_type', 'priority', 'assigned_to', 'status',
            'estimated_minutes', 'actual_minutes', 'inspection_score',
            'task_date', 'started_at', 'completed_at', 'verified_by', 'notes',
            'room_number', 'room_status', 'housekeeping_status', 'wing',
            'floor_number', 'floor_name', 'room_type_name',
            'assigned_name', 'verified_name',
            'minutes_elapsed', 'is_departure', 'is_occupied', 'minibar_lines'
        ],
        data: []
    },

    columnLines: true,
    plugins: ['gridfilters'],
    selModel: { type: 'rowmodel', mode: 'SINGLE' },

    viewConfig: {
        stripeRows: true,
        getRowClass: function (record) {
            if (record.get('priority') === 'URGENT') {
                return 'stayio-row-critical';
            }

            if (record.get('priority') === 'HIGH') {
                return 'stayio-row-warning';
            }

            return '';
        }
    },

    columns: [{
        text: 'Room',
        dataIndex: 'room_number',
        width: 85,
        filter: 'string'
    }, {
        text: 'Location',
        dataIndex: 'floor_name',
        width: 130
    }, {
        text: 'Type',
        dataIndex: 'room_type_name',
        width: 120
    }, {
        text: 'Job',
        dataIndex: 'task_type',
        width: 105,
        align: 'center',
        renderer: 'renderTaskType',
        filter: 'list'
    }, {
        // Whether the guest has gone changes the work entirely, so it is a
        // column rather than something to infer from the job type.
        text: 'Occupancy',
        dataIndex: 'is_occupied',
        width: 115,
        align: 'center',
        renderer: 'renderOccupancy'
    }, {
        text: 'Priority',
        dataIndex: 'priority',
        width: 90,
        align: 'center',
        renderer: 'renderPriority',
        filter: 'list'
    }, {
        text: 'Attendant',
        dataIndex: 'assigned_name',
        flex: 1,
        minWidth: 130,
        renderer: 'renderAttendant'
    }, {
        text: 'Status',
        dataIndex: 'status',
        width: 120,
        align: 'center',
        renderer: 'renderStatus',
        filter: 'list'
    }, {
        text: 'Mins',
        dataIndex: 'actual_minutes',
        width: 65,
        align: 'center',
        renderer: 'renderMinutes'
    }, {
        text: 'Score',
        dataIndex: 'inspection_score',
        width: 80,
        align: 'center',
        renderer: 'renderScore'
    }, {
        text: 'Minibar',
        dataIndex: 'minibar_lines',
        width: 75,
        align: 'center',
        renderer: 'renderMinibar'
    }],

    /*
     * The toolbars are built per instance rather than declared on the class.
     *
     * Ext resolves the '-' and '->' shorthands into real components in place —
     * mutating the array it was given. On a class-level tbar that array lives
     * on the prototype, so it is shared: once the first instance is destroyed
     * its toolbar components go with it, and the next instance is handed
     * destroyed components, failing with "Invalid domNode reference". Returning
     * fresh arrays from initComponent gives every instance its own.
     */
    initComponent: function () {
        this.tbar = this.buildToolbar();
        this.bbar = [{ xtype: 'tbtext', itemId: 'hkSummary', html: '&nbsp;' }];

        this.callParent(arguments);
    },

    buildToolbar: function () {
        return [{
        text: 'Start',
        iconCls: 'x-fa fa-play',
        itemId: 'startBtn',
        cls: 'stayio-btn-primary',
        disabled: true,
        handler: 'onStart'
    }, {
        text: 'Complete',
        iconCls: 'x-fa fa-check',
        itemId: 'completeBtn',
        disabled: true,
        handler: 'onComplete'
    },
        '-',
    {
        text: 'Inspect',
        iconCls: 'x-fa fa-clipboard-check',
        itemId: 'verifyBtn',
        disabled: true,
        handler: 'onVerify'
    }, {
        text: 'Assign',
        iconCls: 'x-fa fa-user-plus',
        itemId: 'assignBtn',
        disabled: true,
        handler: 'onAssign'
    },
        '-',
    {
        text: 'Post Minibar',
        iconCls: 'x-fa fa-wine-bottle',
        itemId: 'minibarBtn',
        disabled: true,
        handler: 'onMinibar'
    },
        '->',
    {
        /*
         * A combobox, not a segmentedbutton.
         *
         * Classic's Ext.button.Segmented applies a configured `value` by
         * pressing the matching child button during construction — before the
         * toolbar has rendered — so the child has no element yet and rendering
         * fails with "Invalid domNode reference". That took the whole module
         * down, since the exception escapes while the grid is being added.
         */
        xtype: 'combobox',
        itemId: 'scopeToggle',
        width: 130,
        editable: false,
        queryMode: 'local',
        displayField: 'label',
        valueField: 'value',
        value: 'all',
        store: {
            fields: ['value', 'label'],
            data: [
                { value: 'all', label: 'All rooms' },
                { value: 'mine', label: 'My rooms' }
            ]
        },
        listeners: { change: 'onScopeChange' }
    }, {
        text: 'Generate Day',
        iconCls: 'x-fa fa-wand-magic-sparkles',
        itemId: 'generateBtn',
        tooltip: 'Build today\'s list from the state of the rooms',
        handler: 'onGenerate'
    }, {
        iconCls: 'x-fa fa-sync',
        tooltip: 'Refresh',
        handler: 'onRefresh'
        }];
    }
});
