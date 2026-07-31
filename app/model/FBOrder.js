Ext.define('Stayio.model.FBOrder', {
    extend: 'Stayio.model.Base',

    idProperty: 'order_id',

    fields: [
        { name: 'order_id',    type: 'int' },
        { name: 'order_no',    type: 'string' },
        { name: 'outlet_id',   type: 'int' },
        { name: 'outlet',      type: 'string' },
        { name: 'table_no',    type: 'string' },
        { name: 'covers',      type: 'int' },
        { name: 'waiter_id',   type: 'int' },
        { name: 'waiter',      type: 'string' },
        // OPEN | SENT | SERVED | BILLED | PAID | VOID
        { name: 'status',      type: 'string' },
        // CASH | ROOM_CHARGE | CARD | MPESA
        { name: 'settlement',  type: 'string' },
        { name: 'folio_id',    type: 'int' },
        { name: 'subtotal',    type: 'number' },
        { name: 'tax',         type: 'number' },
        { name: 'service_charge', type: 'number' },
        { name: 'total',       type: 'number' },
        { name: 'opened_on',   type: 'date', dateFormat: 'Y-m-d H:i:s' }
    ]
});
