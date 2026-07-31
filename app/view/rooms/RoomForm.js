Ext.define('Stayio.view.rooms.RoomForm', {
    extend: 'Ext.form.Panel',
    xtype: 'roomform',

    requires: ['Stayio.util.Constants'],

    title: 'Room Details',
    bodyPadding: 12,

    defaultType: 'textfield',
    defaults: { anchor: '100%', labelWidth: 130 },

    items: [
        { name: 'room_id', xtype: 'hiddenfield' },
        { name: 'room_number', fieldLabel: 'Room Number', allowBlank: false },
        {
            xtype: 'combobox',
            name: 'room_type_id',
            fieldLabel: 'Room Type',
            displayField: 'name',
            valueField: 'room_type_id',
            queryMode: 'remote',
            forceSelection: true,
            allowBlank: false,
            store: { fields: ['room_type_id', 'name'], proxy: { type: 'ajax', url: 'api/rooms/types.php' } }
        },
        { name: 'floor', xtype: 'numberfield', fieldLabel: 'Floor', minValue: 0 },
        { name: 'block', fieldLabel: 'Block / Wing' },
        {
            xtype: 'combobox',
            name: 'status',
            fieldLabel: 'Status',
            store: Stayio.util.Constants.ROOM_STATUSES,
            queryMode: 'local',
            forceSelection: true
        },
        { name: 'base_rate', xtype: 'numberfield', fieldLabel: 'Base Rate', minValue: 0 },
        { name: 'max_occupancy', xtype: 'numberfield', fieldLabel: 'Max Occupancy', minValue: 1, value: 2 },
        { name: 'active', xtype: 'checkbox', fieldLabel: 'Active', checked: true }
    ],

    buttons: [
        { text: 'Cancel', itemId: 'cancel' },
        { text: 'Save',   itemId: 'save', formBind: true }
    ]
});
