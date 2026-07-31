Ext.define('Stayio.view.itims.SyncMonitor', {
    extend: 'Ext.grid.Panel',
    xtype: 'syncmonitor',

    requires: ['Stayio.util.ITIMSClient'],

    title: 'ITIMS Sync Monitor',

    store: {
        fields: [
            'log_id', 'reservation_id', 'confirmation_no', 'guest_name',
            { name: 'submitted_on', type: 'date', dateFormat: 'Y-m-d H:i:s' },
            'payload_type',      // ARRIVAL | DEPARTURE | AMENDMENT
            'status',            // PENDING | SENT | ACKNOWLEDGED | FAILED
            'itims_reference', 'attempts', 'error_message'
        ],
        remoteSort: true,
        pageSize: 100,
        proxy: {
            type: 'ajax',
            url: 'api/itims/synclog.php',
            reader: { type: 'json', rootProperty: 'data', totalProperty: 'total' }
        },
        sorters: [{ property: 'submitted_on', direction: 'DESC' }]
    },

    columns: [
        { text: 'Submitted',   dataIndex: 'submitted_on', width: 150, xtype: 'datecolumn', format: 'd/m/Y H:i:s' },
        { text: 'Type',        dataIndex: 'payload_type', width: 110 },
        { text: 'Confirmation', dataIndex: 'confirmation_no', width: 140 },
        { text: 'Guest',       dataIndex: 'guest_name',   flex: 1 },
        { text: 'Status',      dataIndex: 'status',       width: 130, renderer: 'renderStatus' },
        { text: 'ITIMS Ref',   dataIndex: 'itims_reference', width: 160 },
        { text: 'Attempts',    dataIndex: 'attempts',     width: 90, align: 'center' },
        { text: 'Error',       dataIndex: 'error_message', flex: 1, cellWrap: true }
    ],

    tbar: [
        { xtype: 'combobox', itemId: 'statusFilter', emptyText: 'All statuses', width: 160,
          queryMode: 'local', store: ['PENDING', 'SENT', 'ACKNOWLEDGED', 'FAILED'] },
        { xtype: 'datefield', itemId: 'fromDate', emptyText: 'From', width: 120, format: 'd/m/Y' },
        { xtype: 'datefield', itemId: 'toDate',   emptyText: 'To',   width: 120, format: 'd/m/Y' },
        '-',
        { text: 'Retry Selected', itemId: 'retrySelected', disabled: true, iconCls: 'x-fa fa-repeat' },
        { text: 'Retry All Failed', itemId: 'retryFailed' },
        '->',
        { text: 'View Payload', itemId: 'viewPayload', disabled: true },
        { text: 'Refresh', itemId: 'refresh', iconCls: 'x-fa fa-refresh' }
    ],

    bbar: { xtype: 'pagingtoolbar', displayInfo: true },

    renderStatus: function (v, meta) {
        meta.tdCls = 'stayio-sync-' + String(v).toLowerCase();
        return v;
    }
});
