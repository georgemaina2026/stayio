Ext.define('Stayio.model.Reservation', {
    extend: 'Stayio.model.Base',

    idProperty: 'reservation_id',

    fields: [
        { name: 'reservation_id', type: 'int' },
        { name: 'confirmation_no', type: 'string' },
        { name: 'guest_id',       type: 'int' },
        { name: 'guest_name',     type: 'string' },
        { name: 'room_id',        type: 'int' },
        { name: 'room_number',    type: 'string' },
        { name: 'room_type_id',   type: 'int' },
        { name: 'arrival',        type: 'date', dateFormat: 'Y-m-d' },
        { name: 'departure',      type: 'date', dateFormat: 'Y-m-d' },
        { name: 'nights',         type: 'int' },
        { name: 'adults',         type: 'int', defaultValue: 1 },
        { name: 'children',       type: 'int', defaultValue: 0 },
        { name: 'rate_plan_id',   type: 'int' },
        { name: 'rate',           type: 'number' },
        // TENTATIVE | CONFIRMED | IN_HOUSE | CHECKED_OUT | CANCELLED | NO_SHOW
        { name: 'status',         type: 'string' },
        { name: 'source',         type: 'string' },
        { name: 'folio_id',       type: 'int' },
        { name: 'created_on',     type: 'date', dateFormat: 'Y-m-d H:i:s' }
    ]
});
