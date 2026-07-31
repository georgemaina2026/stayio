Ext.define('Stayio.view.frontdesk.CheckInWindow', {
    extend: 'Ext.window.Window',
    xtype: 'checkinwindow',

    requires: ['Stayio.store.AvailableRooms'],

    title: 'Check In',
    modal: true,
    width: 640,
    layout: 'fit',

    // Set by the caller before show()
    config: {
        reservation: null
    },

    items: [{
        xtype: 'form',
        bodyPadding: 12,
        defaults: { labelWidth: 140, anchor: '100%' },
        items: [
            { xtype: 'displayfield', name: 'confirmation_no', fieldLabel: 'Confirmation' },
            { xtype: 'displayfield', name: 'guest_name',      fieldLabel: 'Guest' },
            { xtype: 'displayfield', name: 'stay',            fieldLabel: 'Stay' },
            {
                xtype: 'combobox',
                name: 'room_id',
                fieldLabel: 'Assign Room',
                allowBlank: false,
                displayField: 'room_number',
                valueField: 'room_id',
                queryMode: 'local',
                forceSelection: true,
                store: { type: 'availablerooms' }
            },
            { xtype: 'numberfield', name: 'rate',     fieldLabel: 'Rate', minValue: 0 },
            { xtype: 'numberfield', name: 'deposit',  fieldLabel: 'Deposit Taken', minValue: 0, value: 0 },
            { xtype: 'combobox',    name: 'deposit_method', fieldLabel: 'Deposit Method',
              store: ['CASH', 'CARD', 'MPESA', 'BANK'], queryMode: 'local' },
            { xtype: 'checkbox',    name: 'reg_card_signed', fieldLabel: 'Reg. Card Signed' },
            { xtype: 'textareafield', name: 'notes', fieldLabel: 'Notes', height: 70 }
        ]
    }],

    buttons: [
        { text: 'Cancel',   itemId: 'cancel' },
        { text: 'Check In', itemId: 'checkin', formBind: true }
    ]
});
