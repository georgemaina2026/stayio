/**
 * Administration — users, roles and the audit trail.
 *
 * The audit tab is read-only, deliberately and permanently. A trail an
 * administrator can edit is not a trail, so there is no endpoint behind it that
 * writes.
 */
Ext.define('Stayio.view.admin.UserManager', {
    extend: 'Ext.tab.Panel',
    xtype: 'admin-usermanager',

    requires: [
        'Stayio.view.admin.UserManagerController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'admin-usermanager',

    deferredRender: true,

    initComponent: function () {
        // Built per instance: Ext consumes toolbar configs in place, so a
        // class-level array is shared and breaks the second instance.
        this.items = [{
            title: 'Users',
            xtype: 'grid',
            itemId: 'usersGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'username', 'full_name', 'email', 'phone', 'role_id',
                         'role_name', 'department', 'outlet_id', 'outlet_name',
                         'is_active', 'last_login', 'has_pin', 'active_sessions'],
                data: []
            },
            viewConfig: {
                getRowClass: function (record) {
                    return Number(record.get('is_active')) ? '' : 'stayio-row-reversed';
                }
            },
            columns: [
                { text: 'Username', dataIndex: 'username', width: 120 },
                { text: 'Name', dataIndex: 'full_name', flex: 1, minWidth: 160 },
                { text: 'Role', dataIndex: 'role_name', width: 175 },
                { text: 'Department', dataIndex: 'department', width: 135,
                  renderer: 'renderHumanised' },
                { text: 'Outlet', dataIndex: 'outlet_name', width: 130 },
                { text: 'PIN', dataIndex: 'has_pin', width: 60, align: 'center',
                  renderer: 'renderYesNo' },
                { text: 'Sessions', dataIndex: 'active_sessions', width: 80, align: 'center',
                  renderer: 'renderSessions' },
                { text: 'Last login', dataIndex: 'last_login', width: 150,
                  renderer: 'renderNever' },
                { text: 'Active', dataIndex: 'is_active', width: 80, align: 'center',
                  renderer: 'renderActive' }
            ],
            tbar: [
                { text: 'New user', iconCls: 'x-fa fa-user-plus',
                  cls: 'stayio-btn-primary', handler: 'onNewUser' },
                { text: 'Edit', iconCls: 'x-fa fa-pen', itemId: 'editBtn',
                  disabled: true, handler: 'onEditUser' },
                '-',
                { text: 'Reset password', iconCls: 'x-fa fa-key', itemId: 'pwdBtn',
                  disabled: true, handler: 'onResetPassword' },
                { text: 'Sign out everywhere', iconCls: 'x-fa fa-right-from-bracket',
                  itemId: 'revokeBtn', disabled: true, handler: 'onRevokeSessions' },
                '-',
                { text: 'Deactivate', iconCls: 'x-fa fa-user-slash', itemId: 'toggleBtn',
                  disabled: true, handler: 'onToggleActive' },
                '->',
                { xtype: 'checkbox', itemId: 'showInactive', boxLabel: 'Show inactive',
                  listeners: { change: 'onToggleInactive' } },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshUsers' }
            ]
        }, {
            title: 'Roles',
            xtype: 'grid',
            itemId: 'rolesGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'name', 'description', 'permissions', 'user_count', 'is_superuser'],
                data: []
            },
            columns: [
                { text: 'Role', dataIndex: 'name', width: 190 },
                { text: 'Users', dataIndex: 'user_count', width: 70, align: 'center' },
                { text: 'Description', dataIndex: 'description', flex: 1, minWidth: 200,
                  renderer: Ext.String.htmlEncode },
                { text: 'Permissions', dataIndex: 'permissions', flex: 2, minWidth: 260,
                  renderer: 'renderPermissions' }
            ]
        }, {
            title: 'Audit Trail',
            xtype: 'grid',
            itemId: 'auditGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'created_at', 'action', 'entity_type', 'entity_id',
                         'username', 'full_name', 'old_values', 'new_values', 'ip_address'],
                data: []
            },
            columns: [
                { text: 'When', dataIndex: 'created_at', width: 155 },
                { text: 'Who', dataIndex: 'full_name', width: 165,
                  renderer: 'renderActor' },
                { text: 'Action', dataIndex: 'action', width: 200,
                  renderer: 'renderAction' },
                { text: 'Entity', dataIndex: 'entity_type', width: 130,
                  renderer: 'renderEntity' },
                { text: 'Detail', dataIndex: 'new_values', flex: 1, minWidth: 240,
                  renderer: 'renderValues' }
            ],
            tbar: [
                { xtype: 'combobox', itemId: 'entityFilter', width: 190,
                  emptyText: 'All entity types', editable: false, queryMode: 'local',
                  displayField: 'label', valueField: 'value',
                  store: {
                      fields: ['value', 'label'],
                      data: [
                          { value: '', label: 'All entity types' },
                          { value: 'user', label: 'Users' },
                          { value: 'room', label: 'Rooms' },
                          { value: 'reservation', label: 'Reservations' },
                          { value: 'folio', label: 'Folios' },
                          { value: 'fb_order', label: 'F&B orders' },
                          { value: 'housekeeping_task', label: 'Housekeeping' }
                      ]
                  },
                  listeners: { change: 'onAuditFilter' } },
                '->',
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'Read-only. Entries are never edited or removed.' },
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshAudit' }
            ]
        }];

        this.callParent(arguments);
    }
});
