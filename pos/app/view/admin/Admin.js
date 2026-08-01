/**
 * Protech POS — System Admin module.
 * Tabs: Login Users (user_list), PIN Users (posUsers), Shifts & Sessions.
 */
Ext.define('ProtechPos.view.admin.Admin', {
    extend: 'Ext.tab.Panel',
    xtype: 'adminmain',

    requires: ['ProtechPos.view.admin.AdminController'],
    controller: 'adminmain',
    cls: 'pos-tabs',

    items: [
        // ---- Login users ----
        {
            title: 'Login Users', xtype: 'grid', reference: 'usersGrid', cls: 'pos-grid',
            store: {
                fields: ['ID', 'username', 'fullname', 'FirstName', 'lastName', 'UserGroup', 'Email', 'loginStatus', 'lastLoginDate', 'locked_until'],
                proxy: { type: 'ajax', url: 'pos/api/admin.php', extraParams: { task: 'getUsers' }, reader: { type: 'json' } }, autoLoad: false
            },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">👤 Login Users</b>' }, '->',
                { xtype: 'button', text: 'Add User', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onAddUser' } ],
            columns: [
                { text: 'Username', dataIndex: 'username', width: 140 },
                { text: 'Name', dataIndex: 'fullname', flex: 1 },
                { text: 'Group', dataIndex: 'UserGroup', width: 120 },
                { text: 'Email', dataIndex: 'Email', width: 200 },
                { text: 'Last Login', dataIndex: 'lastLoginDate', width: 160 },
                { text: 'Locked', dataIndex: 'locked_until', width: 90, renderer: function (v) { return v ? '🔒' : ''; } },
                { xtype: 'actioncolumn', width: 110, text: 'Actions', items: [
                    { iconCls: 'x-fa fa-edit', tooltip: 'Edit', handler: 'onEditUser' },
                    { iconCls: 'x-fa fa-unlock', tooltip: 'Reset password', handler: 'onResetPassword' },
                    { iconCls: 'x-fa fa-trash', tooltip: 'Deactivate', handler: 'onDeleteUser' }
                ] }
            ]
        },
        // ---- PIN users ----
        {
            title: 'PIN Users', xtype: 'grid', reference: 'pinGrid', cls: 'pos-grid',
            store: {
                fields: ['id', 'username', 'pin', 'createdby', 'dateCreated'],
                proxy: { type: 'ajax', url: 'pos/api/sessions.php', extraParams: { task: 'listPinUsers' }, reader: { type: 'json' } }, autoLoad: false
            },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">🔢 PIN Users (service people)</b>' }, '->',
                { xtype: 'button', text: 'Add PIN User', iconCls: 'x-fa fa-plus', cls: 'pos-btn-mini', handler: 'onAddPin' } ],
            columns: [
                { text: 'Service Person', dataIndex: 'username', flex: 1 },
                { text: 'PIN', dataIndex: 'pin', width: 100, renderer: function () { return '••••'; } },
                { text: 'Created By', dataIndex: 'createdby', width: 140 },
                { text: 'Created', dataIndex: 'dateCreated', width: 160 },
                { xtype: 'actioncolumn', width: 80, items: [
                    { iconCls: 'x-fa fa-edit', tooltip: 'Change PIN', handler: 'onEditPin' },
                    { iconCls: 'x-fa fa-trash', tooltip: 'Remove', handler: 'onDeletePin' }
                ] }
            ]
        },
        // ---- Sessions ----
        {
            title: 'Shifts & Sessions', xtype: 'grid', reference: 'sessGrid', cls: 'pos-grid',
            store: {
                fields: ['sessionID', 'rec_type', 'shift_no', 'openBy', 'pointSale', 'openingDate', 'openingtime', 'closing_date', 'status', 'shiftDayStatus'],
                proxy: { type: 'ajax', url: 'pos/api/admin.php', extraParams: { task: 'getSessions' }, reader: { type: 'json' } }, autoLoad: false
            },
            tbar: [ { xtype: 'component', html: '<b style="color:#1F2937;">🕐 Shifts & Sessions</b>' }, '->',
                { xtype: 'button', text: 'Refresh', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', handler: 'onRefreshSessions' } ],
            columns: [
                { text: 'ID', dataIndex: 'sessionID', width: 70 },
                { text: 'Type', dataIndex: 'rec_type', width: 90, renderer: function (v) { return v === 'shift' ? '🧾 Shift' : '👤 Session'; } },
                { text: 'Shift #', dataIndex: 'shift_no', width: 80, renderer: function (v) { return v || '—'; } },
                { text: 'Opened By', dataIndex: 'openBy', flex: 1 },
                { text: 'Point', dataIndex: 'pointSale', width: 100 },
                { text: 'Date', dataIndex: 'openingDate', width: 110 },
                { text: 'Time', dataIndex: 'openingtime', width: 90 },
                { text: 'Closed', dataIndex: 'closing_date', width: 150 },
                { text: 'Status', dataIndex: 'status', width: 90, renderer: function (v) {
                    var c = v === 'active' ? '#14B8A6' : '#9AA1AE';
                    return '<span style="color:#fff;background:' + c + ';padding:2px 8px;border-radius:8px;font-size:11px">' + v + '</span>'; } },
                { xtype: 'actioncolumn', width: 60, items: [{ iconCls: 'x-fa fa-lock', tooltip: 'Force close', handler: 'onForceClose' }] }
            ]
        }
    ]
});
