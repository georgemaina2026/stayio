Ext.define('Stayio.view.inventory.MovementForm', {
    extend: 'Ext.form.Panel',
    xtype: 'movementform',

    requires: ['Stayio.util.Constants'],

    title: 'Stock Movement',
    bodyPadding: 12,

    items: [{
        xtype: 'container',
        layout: 'column',
        defaults: { columnWidth: 0.33, labelWidth: 110, padding: '0 8 0 0' },
        items: [
            { xtype: 'combobox', name: 'movement_type', fieldLabel: 'Type', allowBlank: false,
              store: Stayio.util.Constants.MOVEMENT_TYPES, queryMode: 'local', forceSelection: true },
            { xtype: 'datefield', name: 'movement_date', fieldLabel: 'Date', value: new Date(), format: 'd/m/Y' },
            { xtype: 'textfield', name: 'reference', fieldLabel: 'Reference' },
            { xtype: 'combobox', name: 'from_store_id', fieldLabel: 'From Store',
              displayField: 'name', valueField: 'store_id', queryMode: 'local',
              store: { fields: ['store_id', 'name'], proxy: { type: 'ajax', url: 'api/inventory/stores.php' } } },
            { xtype: 'combobox', name: 'to_store_id', fieldLabel: 'To Store',
              displayField: 'name', valueField: 'store_id', queryMode: 'local',
              store: { fields: ['store_id', 'name'], proxy: { type: 'ajax', url: 'api/inventory/stores.php' } } },
            { xtype: 'textfield', name: 'remarks', fieldLabel: 'Remarks' }
        ]
    }, {
        xtype: 'grid',
        itemId: 'movementLines',
        title: 'Lines',
        height: 320,
        plugins: { cellediting: { clicksToEdit: 1 } },
        store: { fields: ['item_id', 'item_code', 'description', 'uom', 'qty', 'unit_cost', 'amount'], data: [] },
        columns: [
            { text: 'Item', dataIndex: 'item_code', width: 140,
              editor: { xtype: 'combobox', displayField: 'item_code', valueField: 'item_id',
                        queryMode: 'remote', minChars: 2,
                        store: { model: 'Stayio.model.InventoryItem',
                                 proxy: { type: 'ajax', url: 'api/inventory/search.php',
                                          reader: { type: 'json', rootProperty: 'data' } } } } },
            { text: 'Description', dataIndex: 'description', flex: 1 },
            { text: 'UoM',  dataIndex: 'uom',  width: 80 },
            { text: 'Qty',  dataIndex: 'qty',  width: 100, align: 'right', editor: { xtype: 'numberfield', minValue: 0 } },
            { text: 'Unit Cost', dataIndex: 'unit_cost', width: 110, align: 'right', editor: { xtype: 'numberfield', minValue: 0 } },
            { text: 'Amount', dataIndex: 'amount', width: 120, align: 'right' }
        ],
        tbar: [
            { text: 'Add Line',    itemId: 'addLine',    iconCls: 'x-fa fa-plus' },
            { text: 'Remove Line', itemId: 'removeLine', iconCls: 'x-fa fa-minus', disabled: true }
        ]
    }],

    buttons: [
        { text: 'Cancel', itemId: 'cancel' },
        { text: 'Post',   itemId: 'post', formBind: true }
    ]
});
