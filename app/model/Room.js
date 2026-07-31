/**
 * A physical room.
 *
 * Field names match what GET /api/rooms actually returns. The version this
 * replaces did not: it used room_id, room_type, floor, block, max_occupancy and
 * active, against an API returning id, room_type_name, floor_id/floor_number,
 * wing, max_capacity and is_active — so every column in the grid bound to
 * undefined. Its status comment also listed OUT_OF_ORDER, where the schema ENUM
 * is OOO.
 */
Ext.define('Stayio.model.Room', {
    extend: 'Stayio.model.Base',

    idProperty: 'id',

    fields: [
        { name: 'id', type: 'int' },
        { name: 'room_number', type: 'string' },

        { name: 'room_type_id', type: 'int' },
        { name: 'room_type_code', type: 'string' },
        { name: 'room_type_name', type: 'string' },
        { name: 'max_capacity', type: 'int' },

        { name: 'floor_id', type: 'int', allowNull: true },
        { name: 'floor_number', type: 'int', allowNull: true },
        { name: 'floor_name', type: 'string' },
        { name: 'building_name', type: 'string' },
        { name: 'wing', type: 'string' },

        // VACANT_CLEAN | VACANT_DIRTY | INSPECTED | OCCUPIED | OOO | MAINTENANCE
        { name: 'status', type: 'string' },
        // CLEAN | DIRTY | INSPECTED | CLEANING
        { name: 'housekeeping_status', type: 'string' },

        { name: 'is_smoking', type: 'boolean' },
        { name: 'is_virtual', type: 'boolean' },
        { name: 'is_active', type: 'boolean', defaultValue: true },
        { name: 'day_use_max_hours', type: 'int', allowNull: true },

        { name: 'adjoining_room_id', type: 'int', allowNull: true },
        { name: 'adjoining_room_number', type: 'string' },

        { name: 'notes', type: 'string' },

        // Present only when a guest is in house on the business date.
        { name: 'reservation_id', type: 'int', allowNull: true },
        { name: 'reservation_code', type: 'string' },
        { name: 'guest_name', type: 'string' },
        { name: 'vip_level', type: 'string' },
        { name: 'departure_date', type: 'date', dateFormat: 'Y-m-d', allowNull: true },

        { name: 'base_rate', type: 'stayio-decimal' },

        /**
         * True when the room may be sold. Dirty rooms are still sellable —
         * housekeeping only has to reach them before arrival — but out-of-order
         * and maintenance rooms are not.
         */
        {
            name: 'is_sellable',
            persist: false,
            calculate: function (data) {
                return ['VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED'].indexOf(data.status) !== -1;
            }
        },

        /**
         * Convenience label for the floor plan and grid: "Main Wing · Floor 1".
         */
        {
            name: 'location_label',
            persist: false,
            calculate: function (data) {
                var parts = [];

                if (data.building_name) {
                    parts.push(data.building_name);
                }

                if (data.floor_name) {
                    parts.push(data.floor_name);
                } else if (data.floor_number !== null && data.floor_number !== undefined) {
                    parts.push('Floor ' + data.floor_number);
                }

                return parts.join(' · ');
            }
        }
    ]
});
