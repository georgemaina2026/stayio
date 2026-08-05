/**
 * Channels — OTA distribution and ITIMS government reporting.
 *
 * Both are integrations that can only be finished with real credentials, so this
 * screen is built to make their state legible rather than to hide it: what is
 * mapped, what would be pushed, what arrived, what failed and why, and when the
 * next retry is due.
 */
Ext.define('Stayio.view.integrations.IntegrationsPanel', {
    extend: 'Ext.tab.Panel',
    xtype: 'integrations-panel',

    requires: [
        'Stayio.view.integrations.IntegrationsController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'integrations',

    deferredRender: true,

    initComponent: function () {
        this.items = [
            this.buildInboxTab(),
            this.buildMappingTab(),
            this.buildPushTab(),
            this.buildItimsTab()
        ];

        this.callParent(arguments);
    },

    buildInboxTab: function () {
        return {
            title: 'OTA Bookings',
            xtype: 'grid',
            itemId: 'inboxGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'ota_name', 'ota_reference', 'status', 'created_at',
                         'imported_at', 'internal_reservation_id', 'reservation_code',
                         'error_message', 'raw_payload'],
                data: []
            },
            viewConfig: {
                getRowClass: function (record) {
                    return record.get('status') === 'FAILED' ? 'stayio-row-critical' : '';
                }
            },
            columns: [
                { text: 'Channel', dataIndex: 'ota_name', width: 130,
                  renderer: 'renderChannel' },
                { text: 'Their reference', dataIndex: 'ota_reference', width: 180 },
                { text: 'Received', dataIndex: 'created_at', width: 150 },
                { text: 'Status', dataIndex: 'status', width: 115, align: 'center',
                  renderer: 'renderStatus' },
                { text: 'Our reservation', dataIndex: 'reservation_code', width: 140,
                  renderer: 'renderReservation' },
                { text: 'Why it failed', dataIndex: 'error_message', flex: 1,
                  renderer: Ext.String.htmlEncode }
            ],
            tbar: [
                { text: 'Import', iconCls: 'x-fa fa-file-import', cls: 'stayio-btn-primary',
                  itemId: 'importBtn', disabled: true, handler: 'onImport' },
                { text: 'View payload', iconCls: 'x-fa fa-code',
                  itemId: 'payloadBtn', disabled: true, handler: 'onViewPayload' },
                '->',
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'A failed import keeps its payload — fix the mapping and retry.' },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshInbox' }
            ],
            bbar: [{ xtype: 'tbtext', itemId: 'otaSummary', html: '&nbsp;' }]
        };
    },

    buildMappingTab: function () {
        return {
            title: 'Room Mappings',
            xtype: 'grid',
            itemId: 'mappingGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'ota_name', 'ota_room_id', 'internal_room_type_id',
                         'room_type_code', 'room_type_name', 'rate_plan_code', 'is_active'],
                data: []
            },
            columns: [
                { text: 'Channel', dataIndex: 'ota_name', width: 130,
                  renderer: 'renderChannel' },
                { text: 'Their room id', dataIndex: 'ota_room_id', width: 180 },
                { text: 'Our room type', dataIndex: 'room_type_name', flex: 1 },
                { text: 'Code', dataIndex: 'room_type_code', width: 90 },
                { text: 'Rate plan', dataIndex: 'rate_plan_code', width: 140,
                  renderer: 'renderRatePlan' }
            ],
            tbar: [
                { text: 'Add mapping', iconCls: 'x-fa fa-link', cls: 'stayio-btn-primary',
                  handler: 'onAddMapping' },
                '->',
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'A booking for an unmapped room cannot be imported.' },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshMappings' }
            ]
        };
    },

    buildPushTab: function () {
        return {
            title: 'Availability Push',
            xtype: 'grid',
            itemId: 'pushGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['ota_room_id', 'room_type_code', 'control_date', 'available',
                         'stop_sell', 'rate', 'min_stay'],
                data: []
            },
            columns: [
                { text: 'Their room id', dataIndex: 'ota_room_id', width: 170 },
                { text: 'Room type', dataIndex: 'room_type_code', width: 110 },
                { text: 'Date', dataIndex: 'control_date', width: 120 },
                { text: 'Available', dataIndex: 'available', width: 100, align: 'center',
                  renderer: 'renderAvailable' },
                { text: 'Rate', dataIndex: 'rate', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Min stay', dataIndex: 'min_stay', width: 90, align: 'center' },
                { text: 'Stop sell', dataIndex: 'stop_sell', width: 100, align: 'center',
                  renderer: 'renderStopSell' }
            ],
            tbar: [
                { xtype: 'combobox', itemId: 'pushChannel', width: 190,
                  emptyText: 'Choose a channel…', editable: false, queryMode: 'local',
                  displayField: 'label', valueField: 'value', value: 'BOOKINGCOM',
                  store: { fields: ['value', 'label'], data: [
                      { value: 'BOOKINGCOM', label: 'Booking.com' },
                      { value: 'EXPEDIA', label: 'Expedia' },
                      { value: 'AGODA', label: 'Agoda' },
                      { value: 'TRIPCOM', label: 'Trip.com' }
                  ] },
                  listeners: { change: 'onRefreshPush' } },
                '->',
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'Exactly what would be sent. Verify the mapping before connecting a channel.' }
            ]
        };
    },

    buildItimsTab: function () {
        return {
            title: 'ITIMS Reporting',
            xtype: 'panel',
            itemId: 'itimsTab',
            layout: 'border',
            items: [{
                region: 'north',
                xtype: 'container',
                itemId: 'itimsHeader',
                padding: 12,
                html: '<span class="stayio-muted">Loading…</span>'
            }, {
                region: 'center',
                xtype: 'grid',
                itemId: 'itimsGrid',
                cls: 'stayio-grid-header',
                store: {
                    fields: ['id', 'reservation_id', 'reservation_code', 'guest_name',
                             'nationality', 'payload_type', 'sync_status', 'retry_count',
                             'next_retry_at', 'sent_at', 'response_status', 'response_body',
                             'created_at'],
                    data: []
                },
                viewConfig: {
                    getRowClass: function (record) {
                        return record.get('sync_status') === 'FAILED'
                            ? 'stayio-row-critical' : '';
                    }
                },
                columns: [
                    { text: 'Reservation', dataIndex: 'reservation_code', width: 130 },
                    { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 150 },
                    { text: 'Nationality', dataIndex: 'nationality', width: 120,
                      renderer: 'renderNationality' },
                    { text: 'Report', dataIndex: 'payload_type', width: 110, align: 'center',
                      renderer: 'renderHumanised' },
                    { text: 'Status', dataIndex: 'sync_status', width: 130, align: 'center',
                      renderer: 'renderStatus' },
                    { text: 'Attempts', dataIndex: 'retry_count', width: 85, align: 'center' },
                    { text: 'Next retry', dataIndex: 'next_retry_at', width: 150,
                      renderer: 'renderNextRetry' },
                    { text: 'Response', dataIndex: 'response_body', flex: 1,
                      renderer: Ext.String.htmlEncode }
                ],
                tbar: [
                    { text: 'Send everything due', iconCls: 'x-fa fa-paper-plane',
                      cls: 'stayio-btn-primary', handler: 'onFlushItims' },
                    { text: 'Retry selected', iconCls: 'x-fa fa-rotate-right',
                      itemId: 'retryBtn', disabled: true, handler: 'onRetryItims' },
                    '-',
                    { text: 'Configure', iconCls: 'x-fa fa-gear', handler: 'onConfigureItims' },
                    '->',
                    { xtype: 'component', cls: 'stayio-muted',
                      html: 'Check-in is never blocked on this. Failures retry with backoff.' },
                    { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshItims' }
                ]
            }]
        };
    }
});
