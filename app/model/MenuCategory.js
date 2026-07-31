Ext.define('Stayio.model.MenuCategory', {
    extend: 'Stayio.model.Base',

    idProperty: 'category_id',

    fields: [
        { name: 'category_id', type: 'int' },
        { name: 'name',        type: 'string' },
        { name: 'outlet_id',   type: 'int' },
        { name: 'sort_order',  type: 'int' },
        { name: 'colour',      type: 'string' },
        { name: 'is_active',   type: 'boolean', defaultValue: true }
    ]
});
