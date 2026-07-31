/**
 * One line on the open POS check.
 *
 * Held client-side until the ticket is sent, so `line_id` is only populated
 * once the server has accepted it.
 */
Ext.define('Stayio.model.TicketLine', {
    extend: 'Stayio.model.Base',

    idProperty: 'line_id',

    fields: [
        { name: 'line_id',        type: 'int' },
        { name: 'order_id',       type: 'int' },
        { name: 'menu_item_id',   type: 'int' },
        { name: 'menu_item_name', type: 'string' },
        { name: 'quantity',       type: 'number', defaultValue: 1 },
        { name: 'unit_price',     type: 'number', defaultValue: 0 },
        { name: 'discount',       type: 'number', defaultValue: 0 },
        { name: 'special_instructions', type: 'string' },
        { name: 'modifiers',      type: 'auto' },
        { name: 'seat',           type: 'int' },
        { name: 'course',         type: 'int' },
        { name: 'kitchen_printer', type: 'string' },
        // Sent lines are locked — void requires a supervisor, not an edit.
        { name: 'sent',           type: 'boolean', defaultValue: false },
        { name: 'voided',         type: 'boolean', defaultValue: false },

        {
            name: 'line_total',
            type: 'number',
            persist: false,
            depends: ['quantity', 'unit_price', 'discount'],
            calculate: function (d) {
                return (d.quantity || 0) * (d.unit_price || 0) - (d.discount || 0);
            }
        }
    ]
});
