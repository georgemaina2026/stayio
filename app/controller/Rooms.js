Ext.define('Stayio.controller.Rooms', {
    extend: 'Ext.app.Controller',

    stores: ['Rooms'],
    models: ['Room'],
    views: [
        'Stayio.view.rooms.RoomGrid',
        'Stayio.view.rooms.RoomForm',
        'Stayio.view.rooms.FloorPlan'
    ],

    init: function () {
        this.control({
            'roomgrid': {
                selectionchange: 'onRoomSelectionChange',
                itemdblclick: 'onEditRoom'
            },
            'roomgrid #addRoom':   { click: 'onAddRoom' },
            'roomgrid #editRoom':  { click: 'onEditRoom' },
            'roomgrid #markOoo':   { click: 'onMarkOutOfOrder' },
            'roomgrid #searchField': { change: { fn: 'onSearch', buffer: 300 } },

            'roomform #save':   { click: 'onSaveRoom' },
            'roomform #cancel': { click: 'onCancelRoomForm' },

            'floorplan #refresh':     { click: 'onRefreshFloorPlan' },
            'floorplan #floorFilter': { change: 'onFloorFilterChange' },
            'floorplan #tiles':       { itemclick: 'onRoomTileClick' }
        });
    },

    onRoomSelectionChange: function (sm, records) {
        var has = records.length > 0,
            grid = sm.view.up('roomgrid');

        grid.down('#editRoom').setDisabled(!has);
        grid.down('#markOoo').setDisabled(!has);
    },

    onAddRoom: function () {
        // TODO: open roomform in a window bound to a new Room record
    },

    onEditRoom: function () {
        // TODO: open roomform bound to the selected Room record
    },

    onMarkOutOfOrder: function () {
        // TODO: prompt for reason + expected return date, then POST
    },

    onSearch: function (field, value) {
        var store = field.up('roomgrid').getStore();

        store.clearFilter(true);
        if (value) {
            store.filter('search', value);
        } else {
            store.load();
        }
    },

    onSaveRoom: function () {
        // TODO: validate + save the bound Room record
    },

    onCancelRoomForm: function (btn) {
        var win = btn.up('window');
        if (win) {
            win.close();
        }
    },

    onRefreshFloorPlan: function (btn) {
        btn.up('floorplan').down('#tiles').getStore().reload();
    },

    onFloorFilterChange: function (combo, value) {
        var store = combo.up('floorplan').down('#tiles').getStore();

        store.clearFilter(true);
        if (Ext.isEmpty(value)) {
            store.load();
        } else {
            store.filter('floor', value);
        }
    },

    onRoomTileClick: function (view, record) {
        // TODO: context menu — check in, housekeeping status, block room
    }
});
