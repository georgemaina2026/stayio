/**
 * Conference and banqueting.
 *
 * Two panes: the event list, and the selected event's detail — venues, BEO
 * revisions and the deposit schedule. BEOs are revisions rather than edits, so
 * the pane shows the history and not just the latest, because a kitchen working
 * from revision 2 still needs to see what revision 1 said.
 */
Ext.define('Stayio.view.events.EventsPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'events-panel',

    requires: [
        'Stayio.view.events.EventsController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'events',

    layout: 'border',

    initComponent: function () {
        this.items = [{
            region: 'center',
            xtype: 'grid',
            itemId: 'eventsGrid',
            title: 'Events',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'event_code', 'event_name', 'event_type', 'status',
                         'event_start', 'event_end', 'venue_name', 'client_name',
                         'expected_pax', 'guaranteed_pax', 'total_value',
                         'deposit_paid', 'deposits_due', 'deposits_overdue',
                         'beo_count', 'folio_balance'],
                data: []
            },
            viewConfig: {
                getRowClass: function (record) {
                    return Number(record.get('deposits_overdue')) > 0
                        ? 'stayio-row-warning' : '';
                }
            },
            columns: [
                { text: 'Code', dataIndex: 'event_code', width: 110 },
                { text: 'Event', dataIndex: 'event_name', flex: 1, minWidth: 180 },
                { text: 'Type', dataIndex: 'event_type', width: 115, align: 'center',
                  renderer: 'renderHumanised' },
                { text: 'Starts', dataIndex: 'event_start', width: 145 },
                { text: 'Venue', dataIndex: 'venue_name', width: 140 },
                { text: 'Pax', dataIndex: 'guaranteed_pax', width: 80, align: 'center',
                  renderer: 'renderPax' },
                { text: 'Value', dataIndex: 'total_value', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Deposits', dataIndex: 'deposit_paid', width: 150, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderDeposits' },
                { text: 'Status', dataIndex: 'status', width: 125, align: 'center',
                  renderer: 'renderStatus' }
            ],
            tbar: [
                { text: 'New event', iconCls: 'x-fa fa-calendar-plus',
                  cls: 'stayio-btn-primary', handler: 'onNewEvent' },
                { text: 'Check venue', iconCls: 'x-fa fa-magnifying-glass-location',
                  handler: 'onCheckVenue' },
                '-',
                { text: 'Build BEO', iconCls: 'x-fa fa-file-lines',
                  itemId: 'beoBtn', disabled: true, handler: 'onBuildBeo' },
                { text: 'Deposit schedule', iconCls: 'x-fa fa-calendar-days',
                  itemId: 'depositBtn', disabled: true, handler: 'onGenerateDeposits' },
                '-',
                { text: 'Confirm', iconCls: 'x-fa fa-check',
                  itemId: 'confirmBtn', disabled: true, handler: 'onConfirm' },
                { text: 'Charge to folio', iconCls: 'x-fa fa-file-invoice-dollar',
                  itemId: 'chargeBtn', disabled: true, handler: 'onCharge' },
                '->',
                { xtype: 'combobox', itemId: 'statusFilter', width: 165,
                  emptyText: 'All statuses', editable: false, queryMode: 'local',
                  displayField: 'label', valueField: 'value',
                  store: { fields: ['value', 'label'], data: [
                      { value: '', label: 'All statuses' },
                      { value: 'ENQUIRY', label: 'Enquiry' },
                      { value: 'TENTATIVE', label: 'Tentative' },
                      { value: 'CONFIRMED', label: 'Confirmed' },
                      { value: 'IN_PROGRESS', label: 'In progress' },
                      { value: 'COMPLETED', label: 'Completed' },
                      { value: 'CANCELLED', label: 'Cancelled' }
                  ] },
                  listeners: { change: 'onFilterChange' } },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
            ]
        }, {
            region: 'east',
            xtype: 'panel',
            itemId: 'eventDetail',
            title: 'Details',
            width: 400,
            split: true,
            collapsible: true,
            scrollable: 'y',
            bodyPadding: 12,
            html: '<div class="stayio-muted">Select an event.</div>'
        }];

        this.callParent(arguments);
    }
});
