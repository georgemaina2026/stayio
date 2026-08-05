/**
 * Laundry.
 *
 * Guest orders and the property's own linen sit in one list but are priced
 * differently: a guest order is revenue and posts to their folio on delivery, an
 * internal one is a cost tracked against the department. The Type column is
 * therefore not decoration — it decides whether anybody gets billed.
 */
Ext.define('Stayio.view.laundry.LaundryPanel', {
    extend: 'Ext.grid.Panel',
    xtype: 'laundry-panel',

    requires: [
        'Stayio.view.laundry.LaundryController',
        'Stayio.util.Formatters'
    ],

    controller: 'laundry',

    title: 'Laundry',
    cls: 'stayio-grid-header',

    store: {
        fields: ['id', 'order_number', 'order_type', 'room_id', 'room_number', 'guest_name',
                 'status', 'is_express', 'pickup_time', 'promised_time', 'delivery_time',
                 'total_amount', 'posted_to_folio', 'line_count', 'piece_count',
                 'hours_remaining'],
        data: []
    },

    viewConfig: {
        stripeRows: true,
        getRowClass: function (record) {
            // Past its promised time and not yet delivered.
            if (Number(record.get('hours_remaining')) < 0
                && ['DELIVERED', 'CANCELLED'].indexOf(record.get('status')) === -1) {
                return 'stayio-row-critical';
            }

            return record.get('is_express') ? 'stayio-row-warning' : '';
        }
    },

    initComponent: function () {
        this.columns = [
            { text: 'Order', dataIndex: 'order_number', width: 125 },
            { text: 'Type', dataIndex: 'order_type', width: 130, align: 'center',
              renderer: 'renderType' },
            { text: 'Room', dataIndex: 'room_number', width: 80,
              renderer: 'renderRoom' },
            { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 150,
              renderer: 'renderGuest' },
            { text: 'Pieces', dataIndex: 'piece_count', width: 75, align: 'center' },
            { text: 'Promised', dataIndex: 'promised_time', width: 150,
              renderer: 'renderPromised' },
            { text: 'Value', dataIndex: 'total_amount', width: 115, align: 'right',
              tdCls: 'stayio-numeric', renderer: 'renderValue' },
            { text: 'Billed', dataIndex: 'posted_to_folio', width: 80, align: 'center',
              renderer: 'renderPosted' },
            { text: 'Status', dataIndex: 'status', width: 120, align: 'center',
              renderer: 'renderStatus' }
        ];

        this.tbar = [
            { text: 'New order', iconCls: 'x-fa fa-plus', cls: 'stayio-btn-primary',
              handler: 'onNewOrder' },
            '-',
            { text: 'Advance', iconCls: 'x-fa fa-forward', itemId: 'advanceBtn',
              disabled: true, handler: 'onAdvance' },
            { text: 'Cancel order', iconCls: 'x-fa fa-ban', itemId: 'cancelBtn',
              disabled: true, handler: 'onCancelOrder' },
            '->',
            { xtype: 'combobox', itemId: 'statusFilter', width: 150,
              emptyText: 'All statuses', editable: false, queryMode: 'local',
              displayField: 'label', valueField: 'value',
              store: { fields: ['value', 'label'], data: [
                  { value: '', label: 'All statuses' },
                  { value: 'PICKUP', label: 'Picked up' },
                  { value: 'WASHING', label: 'Washing' },
                  { value: 'PRESSING', label: 'Pressing' },
                  { value: 'READY', label: 'Ready' },
                  { value: 'DELIVERED', label: 'Delivered' }
              ] },
              listeners: { change: 'onFilterChange' } },
            { xtype: 'combobox', itemId: 'typeFilter', width: 150,
              emptyText: 'All types', editable: false, queryMode: 'local',
              displayField: 'label', valueField: 'value',
              store: { fields: ['value', 'label'], data: [
                  { value: '', label: 'All types' },
                  { value: 'GUEST', label: 'Guest' },
                  { value: 'HOUSEKEEPING', label: 'Housekeeping' },
                  { value: 'RESTAURANT', label: 'Restaurant' },
                  { value: 'STAFF', label: 'Staff' }
              ] },
              listeners: { change: 'onFilterChange' } },
            { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
        ];

        this.bbar = [{ xtype: 'tbtext', itemId: 'laundrySummary', html: '&nbsp;' }];

        this.callParent(arguments);
    }
});
