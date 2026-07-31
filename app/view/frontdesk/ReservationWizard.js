Ext.define('Stayio.view.frontdesk.ReservationWizard', {
    extend: 'Ext.window.Window',
    xtype: 'reservationwizard',

    requires: ['Stayio.store.AvailableRooms'],

    title: 'New Reservation',
    modal: true,
    width: 780,
    height: 560,
    layout: 'card',

    items: [
        // Step 1 — stay dates and occupancy
        {
            xtype: 'form',
            itemId: 'stepStay',
            title: 'Stay',
            bodyPadding: 12,
            defaults: { labelWidth: 120, width: 320 },
            items: [
                { xtype: 'datefield',   name: 'arrival',   fieldLabel: 'Arrival',   allowBlank: false, format: 'd/m/Y' },
                { xtype: 'datefield',   name: 'departure', fieldLabel: 'Departure', allowBlank: false, format: 'd/m/Y' },
                { xtype: 'numberfield', name: 'adults',    fieldLabel: 'Adults',    value: 1, minValue: 1 },
                { xtype: 'numberfield', name: 'children',  fieldLabel: 'Children',  value: 0, minValue: 0 },
                { xtype: 'combobox',    name: 'room_type_id', fieldLabel: 'Room Type',
                  displayField: 'name', valueField: 'room_type_id',
                  store: { fields: ['room_type_id', 'name'], proxy: { type: 'ajax', url: 'api/rooms/types.php' } } }
            ]
        },
        // Step 2 — pick from what is actually free for those dates
        {
            xtype: 'grid',
            itemId: 'stepRoom',
            title: 'Room',
            store: { type: 'availablerooms' },
            columns: [
                { text: 'Room', dataIndex: 'room_number', width: 100 },
                { text: 'Type', dataIndex: 'room_type',   flex: 1 },
                { text: 'Floor', dataIndex: 'floor',      width: 80 },
                { text: 'Rate', dataIndex: 'base_rate',   width: 120, align: 'right' }
            ]
        },
        // Step 3 — guest
        {
            xtype: 'form',
            itemId: 'stepGuest',
            title: 'Guest',
            bodyPadding: 12,
            defaults: { labelWidth: 120, width: 360 },
            items: [
                { xtype: 'textfield', name: 'first_name',  fieldLabel: 'First Name', allowBlank: false },
                { xtype: 'textfield', name: 'last_name',   fieldLabel: 'Last Name',  allowBlank: false },
                { xtype: 'combobox',  name: 'id_type',     fieldLabel: 'ID Type',
                  store: ['NATIONAL_ID', 'PASSPORT', 'MILITARY_ID', 'ALIEN_ID'], queryMode: 'local' },
                { xtype: 'textfield', name: 'id_number',   fieldLabel: 'ID Number' },
                { xtype: 'textfield', name: 'nationality', fieldLabel: 'Nationality' },
                { xtype: 'textfield', name: 'phone',       fieldLabel: 'Phone' },
                { xtype: 'textfield', name: 'email',       fieldLabel: 'Email', vtype: 'email' }
            ]
        },
        // Step 4 — confirm
        {
            xtype: 'panel',
            itemId: 'stepConfirm',
            title: 'Confirm',
            bodyPadding: 12,
            tpl: [
                '<h3>{guest_name}</h3>',
                '<p>Room {room_number} ({room_type})</p>',
                '<p>{arrival} &rarr; {departure} ({nights} night(s))</p>',
                '<p>Rate: {rate}</p>'
            ]
        }
    ],

    buttons: [
        { text: 'Back',   itemId: 'back', disabled: true },
        { text: 'Next',   itemId: 'next' },
        { text: 'Finish', itemId: 'finish', disabled: true },
        { text: 'Cancel', itemId: 'cancel' }
    ]
});
