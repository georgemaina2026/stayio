Ext.define('Stayio.model.MenuItem', {
    extend: 'Stayio.model.Base',

    idProperty: 'menu_item_id',

    fields: [
        { name: 'menu_item_id', type: 'int' },
        { name: 'code',         type: 'string' },
        { name: 'name',         type: 'string' },
        { name: 'category_id',  type: 'int' },
        { name: 'category',     type: 'string' },
        { name: 'outlet_id',    type: 'int' },
        { name: 'price',        type: 'number' },
        { name: 'tax_code',     type: 'string' },
        { name: 'kitchen_printer', type: 'string' },
        { name: 'recipe_id',    type: 'int' },
        { name: 'image_url',    type: 'string' },
        { name: 'sort_order',   type: 'int' },
        // False = "86'd": still listed on the grid, but greyed out and unsellable.
        { name: 'is_available', type: 'boolean', defaultValue: true }
    ]
});
