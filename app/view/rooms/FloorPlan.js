Ext.define('Stayio.view.rooms.FloorPlan', {
    extend: 'Ext.panel.Panel',
    xtype: 'floorplan',

    requires: ['Stayio.store.Rooms', 'Stayio.util.Constants'],

    title: 'Floor Plan',
    scrollable: true,
    bodyPadding: 8,
    cls: 'stayio-floorplan',

    tbar: [
        { xtype: 'combobox', itemId: 'floorFilter', emptyText: 'All floors', width: 140,
          queryMode: 'local', store: { fields: ['floor'], data: [] } },
        '-',
        { text: 'Refresh', itemId: 'refresh', iconCls: 'x-fa fa-refresh' },
        '->',
        { xtype: 'component', itemId: 'legend', html: Stayio.util.Constants.FLOORPLAN_LEGEND }
    ],

    // One tile per room; the controller binds clicks to reservation / housekeeping
    // actions. Kept as a dataview so status changes repaint a single tile.
    items: [{
        xtype: 'dataview',
        itemId: 'tiles',
        store: { type: 'rooms' },
        itemSelector: '.stayio-room-tile',
        emptyText: '<div class="stayio-empty">No rooms configured</div>',
        tpl: [
            '<tpl for=".">',
                '<div class="stayio-room-tile stayio-status-{status:lowercase}" data-roomid="{room_id}">',
                    '<div class="stayio-room-no">{room_number}</div>',
                    '<div class="stayio-room-type">{room_type}</div>',
                '</div>',
            '</tpl>'
        ]
    }]
});
