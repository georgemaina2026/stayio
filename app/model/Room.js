Ext.define('Stayio.model.Room', {
    extend: 'Stayio.model.Base',

    idProperty: 'room_id',

    fields: [
        { name: 'room_id',      type: 'int' },
        { name: 'room_number',  type: 'string' },
        { name: 'room_type_id', type: 'int' },
        { name: 'room_type',    type: 'string' },
        { name: 'floor',        type: 'int' },
        { name: 'block',        type: 'string' },
        // VACANT_CLEAN | VACANT_DIRTY | OCCUPIED | OUT_OF_ORDER
        { name: 'status',       type: 'string' },
        { name: 'housekeeping_status', type: 'string' },
        { name: 'base_rate',    type: 'number' },
        { name: 'max_occupancy', type: 'int' },
        { name: 'active',       type: 'boolean', defaultValue: true }
    ]
});
