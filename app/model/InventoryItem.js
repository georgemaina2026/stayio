Ext.define('Stayio.model.InventoryItem', {
    extend: 'Stayio.model.Base',

    idProperty: 'item_id',

    fields: [
        { name: 'item_id',      type: 'int' },
        { name: 'item_code',    type: 'string' },
        { name: 'description',  type: 'string' },
        { name: 'category',     type: 'string' },
        { name: 'store_id',     type: 'int' },
        { name: 'uom',          type: 'string' },
        { name: 'qty_on_hand',  type: 'number' },
        { name: 'reorder_level', type: 'number' },
        { name: 'unit_cost',    type: 'number' },
        { name: 'value',        type: 'number', persist: false,
          calculate: function (d) {
              return (d.qty_on_hand || 0) * (d.unit_cost || 0);
          }
        },
        { name: 'active',       type: 'boolean', defaultValue: true }
    ]
});
