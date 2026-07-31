Ext.define('Stayio.view.rooms.RoomGrid', {
    extend: 'Ext.grid.Panel',
    xtype: 'roomgrid',

    requires: ['Stayio.store.Rooms', 'Stayio.util.Formatters'],

    title: 'Rooms',
    store: { type: 'rooms' },

    columns: [
        { text: 'Room',     dataIndex: 'room_number', width: 90 },
        { text: 'Type',     dataIndex: 'room_type',   flex: 1 },
        { text: 'Floor',    dataIndex: 'floor',       width: 70, align: 'center' },
        { text: 'Block',    dataIndex: 'block',       width: 90 },
        { text: 'Status',   dataIndex: 'status',      width: 130,
          renderer: 'renderStatus' },
        { text: 'Housekeeping', dataIndex: 'housekeeping_status', width: 130 },
        { text: 'Rate',     dataIndex: 'base_rate',   width: 110, align: 'right',
          renderer: Stayio.util.Formatters.money },
        { text: 'Max Pax',  dataIndex: 'max_occupancy', width: 90, align: 'center' }
    ],

    tbar: [
        { text: 'New Room',  itemId: 'addRoom',   iconCls: 'x-fa fa-plus' },
        { text: 'Edit',      itemId: 'editRoom',  iconCls: 'x-fa fa-pencil', disabled: true },
        '-',
        { text: 'Out of Order', itemId: 'markOoo', disabled: true },
        '->',
        { xtype: 'textfield', itemId: 'searchField', emptyText: 'Search rooms…', width: 220 }
    ],

    bbar: { xtype: 'pagingtoolbar', displayInfo: true },

    renderStatus: function (v) {
        return Stayio.util.Formatters.roomStatus(v);
    }
});
