/**
 * Audit trail, as a module in its own right.
 *
 * It is also a tab inside Admin, but an auditor needs the trail without being
 * given user administration — those are different jobs, and bundling them means
 * granting more than the work requires.
 *
 * Read-only by construction: no endpoint behind this writes, updates or deletes.
 * A trail an administrator can edit is not a trail.
 */
Ext.define('Stayio.view.audit.AuditTrail', {
    extend: 'Ext.grid.Panel',
    xtype: 'audit-trail',

    requires: [
        'Stayio.view.audit.AuditTrailController',
        'Stayio.util.Formatters'
    ],

    controller: 'audit-trail',

    title: 'Audit Trail',
    cls: 'stayio-grid-header',

    store: {
        fields: ['id', 'created_at', 'action', 'entity_type', 'entity_id',
                 'user_id', 'username', 'full_name', 'old_values', 'new_values',
                 'ip_address', 'user_agent'],
        data: []
    },

    initComponent: function () {
        this.columns = [
            { text: 'When', dataIndex: 'created_at', width: 155 },
            { text: 'Who', dataIndex: 'full_name', width: 165, renderer: 'renderActor' },
            { text: 'Action', dataIndex: 'action', width: 210, renderer: 'renderAction' },
            { text: 'Entity', dataIndex: 'entity_type', width: 145, renderer: 'renderEntity' },
            { text: 'Before', dataIndex: 'old_values', flex: 1, minWidth: 170,
              renderer: 'renderValues' },
            { text: 'After', dataIndex: 'new_values', flex: 1, minWidth: 200,
              renderer: 'renderValues' },
            { text: 'From', dataIndex: 'ip_address', width: 125,
              renderer: 'renderIp' }
        ];

        this.tbar = [
            { xtype: 'combobox', itemId: 'entityFilter', width: 185,
              emptyText: 'All entity types', editable: false, queryMode: 'local',
              displayField: 'label', valueField: 'value',
              store: { fields: ['value', 'label'], data: [
                  { value: '', label: 'All entity types' },
                  { value: 'user', label: 'Users' },
                  { value: 'room', label: 'Rooms' },
                  { value: 'reservation', label: 'Reservations' },
                  { value: 'folio', label: 'Folios' },
                  { value: 'fb_order', label: 'F&B orders' },
                  { value: 'housekeeping_task', label: 'Housekeeping' },
                  { value: 'inventory_item', label: 'Inventory' },
                  { value: 'event', label: 'Events' },
                  { value: 'laundry_order', label: 'Laundry' }
              ] },
              listeners: { change: 'onFilterChange' } },
            { xtype: 'textfield', itemId: 'entityId', width: 130,
              emptyText: 'Entity id…',
              listeners: { change: { fn: 'onFilterChange', buffer: 350 } } },
            '-',
            { text: 'Detail', iconCls: 'x-fa fa-magnifying-glass',
              itemId: 'detailBtn', disabled: true, handler: 'onShowDetail' },
            '->',
            { xtype: 'component', cls: 'stayio-muted',
              html: 'Append-only. Entries are never edited or removed.' },
            { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
        ];

        this.bbar = [{ xtype: 'tbtext', itemId: 'auditSummary', html: '&nbsp;' }];

        this.callParent(arguments);
    }
});
