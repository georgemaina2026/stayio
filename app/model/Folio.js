Ext.define('Stayio.model.Folio', {
    extend: 'Stayio.model.Base',

    idProperty: 'folio_id',

    fields: [
        { name: 'folio_id',       type: 'int' },
        { name: 'folio_no',       type: 'string' },
        { name: 'reservation_id', type: 'int' },
        { name: 'guest_id',       type: 'int' },
        { name: 'guest_name',     type: 'string' },
        { name: 'room_number',    type: 'string' },
        // OPEN | CLOSED | TRANSFERRED
        { name: 'status',         type: 'string' },
        { name: 'charges',        type: 'number' },
        { name: 'payments',       type: 'number' },
        { name: 'tax',            type: 'number' },
        { name: 'balance',        type: 'number' },
        { name: 'currency',       type: 'string', defaultValue: 'KES' },
        { name: 'opened_on',      type: 'date', dateFormat: 'Y-m-d H:i:s' },
        { name: 'closed_on',      type: 'date', dateFormat: 'Y-m-d H:i:s' }
    ]
});
