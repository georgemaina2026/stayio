Ext.define('Stayio.model.Guest', {
    extend: 'Stayio.model.Base',

    idProperty: 'guest_id',

    fields: [
        { name: 'guest_id',    type: 'int' },
        { name: 'first_name',  type: 'string' },
        { name: 'last_name',   type: 'string' },
        { name: 'full_name',   type: 'string', persist: false,
          calculate: function (d) {
              return Ext.String.trim((d.first_name || '') + ' ' + (d.last_name || ''));
          }
        },
        { name: 'id_type',     type: 'string' },
        { name: 'id_number',   type: 'string' },
        { name: 'nationality', type: 'string' },
        { name: 'phone',       type: 'string' },
        { name: 'email',       type: 'string' },
        { name: 'address',     type: 'string' },
        { name: 'vip',         type: 'boolean', defaultValue: false },
        { name: 'notes',       type: 'string' }
    ]
});
