/**
 * Administration behaviour.
 *
 * The destructive actions here — resetting a password, changing a role,
 * deactivating an account — all end other people's sessions, so each one says
 * so before it happens rather than surprising an administrator afterwards.
 */
Ext.define('Stayio.view.admin.UserManagerController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.admin-usermanager',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters', 'Stayio.util.Session'],

    control: {
        'admin-usermanager #usersGrid': {
            selectionchange: 'onUserSelected'
        }
    },

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onReady, this, { single: true });
    },

    onReady: function () {
        this.loadUsers();
        this.loadRoles();
        this.loadAudit();
    },

    // -- Loading -------------------------------------------------------------

    loadUsers: function () {
        var me = this,
            grid = me.getView().down('#usersGrid'),
            showInactive = me.getView().down('#showInactive').getValue();

        grid.mask('Loading users…');

        Stayio.util.Api.get('/users', showInactive ? { include_inactive: '1' } : {})
            .then(function (rows) {
                grid.unmask();
                grid.getStore().loadData(rows || []);
            }, function (message) {
                grid.unmask();
                Ext.Msg.alert('Could not load users', message);
            });
    },

    loadRoles: function () {
        var me = this,
            grid = me.getView().down('#rolesGrid');

        Stayio.util.Api.get('/roles').then(function (rows) {
            grid.getStore().loadData(rows || []);
            me.roles = rows || [];
        }, Ext.emptyFn);
    },

    loadAudit: function () {
        var grid = this.getView().down('#auditGrid'),
            filter = this.getView().down('#entityFilter').getValue(),
            params = { limit: 200 };

        if (filter) {
            params.entity_type = filter;
        }

        Stayio.util.Api.get('/audit-logs', params).then(function (rows) {
            grid.getStore().loadData(rows || []);
        }, Ext.emptyFn);
    },

    onRefreshUsers: function () { this.loadUsers(); },
    onRefreshAudit: function () { this.loadAudit(); },
    onToggleInactive: function () { this.loadUsers(); },
    onAuditFilter: function () { this.loadAudit(); },

    // -- Renderers -----------------------------------------------------------

    renderHumanised: function (value) {
        return Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value));
    },

    renderYesNo: function (value) {
        return Number(value)
            ? '<span class="stayio-pill stayio-status-clean">Yes</span>'
            : '<span class="stayio-muted">—</span>';
    },

    renderSessions: function (value) {
        var count = Number(value) || 0;

        return count
            ? '<span class="stayio-pill stayio-status-occupied">' + count + '</span>'
            : '<span class="stayio-muted">0</span>';
    },

    renderNever: function (value) {
        return value ? Ext.String.htmlEncode(value) : '<span class="stayio-muted">never</span>';
    },

    renderActive: function (value) {
        return Number(value)
            ? '<span class="stayio-pill stayio-status-confirmed">Active</span>'
            : '<span class="stayio-pill stayio-status-cancelled">Disabled</span>';
    },

    renderPermissions: function (value, meta, record) {
        if (record.get('is_superuser')) {
            return '<span class="stayio-pill stayio-status-allergy">All permissions</span>';
        }

        var list = value || [];

        // The full set is unreadable in a cell; show the first few and the
        // count, with everything on hover.
        var shown = Ext.Array.map(list.slice(0, 4), function (p) {
            return '<span class="stayio-pill stayio-status-normal">'
                + Ext.String.htmlEncode(p) + '</span>';
        }).join(' ');

        if (list.length > 4) {
            shown += ' <span class="stayio-muted">+' + (list.length - 4) + ' more</span>';
        }

        meta.tdAttr = 'data-qtip="' + Ext.String.htmlEncode(list.join(', ')) + '"';

        return shown;
    },

    renderActor: function (value, meta, record) {
        return value
            ? Ext.String.htmlEncode(value)
            : '<span class="stayio-muted">'
                + Ext.String.htmlEncode(record.get('username') || 'system') + '</span>';
    },

    renderAction: function (value) {
        var critical = ['LOGIN_FAILED', 'USER_UPDATED', 'USER_CREATED',
                        'FOLIO_REVERSAL', 'NIGHT_AUDIT_RUN', 'USER_SESSIONS_REVOKED'];

        return '<span class="stayio-pill stayio-status-'
            + (Ext.Array.contains(critical, value) ? 'rush' : 'normal') + '">'
            + Ext.String.htmlEncode(Stayio.util.Formatters.humanize(value)) + '</span>';
    },

    renderEntity: function (value, meta, record) {
        if (!value) {
            return '';
        }

        return Ext.String.htmlEncode(value)
            + (record.get('entity_id') ? ' #' + record.get('entity_id') : '');
    },

    renderValues: function (value) {
        if (!value) {
            return '';
        }

        var parts = [];

        Ext.Object.each(value, function (key, v) {
            parts.push(Ext.String.htmlEncode(key) + ': <b>'
                + Ext.String.htmlEncode(Ext.isObject(v) || Ext.isArray(v)
                    ? Ext.encode(v) : String(v)) + '</b>');
        });

        return parts.join(' &middot; ');
    },

    // -- Selection -----------------------------------------------------------

    onUserSelected: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            isSelf = record && record.get('id') === (Stayio.util.Session.getUser() || {}).id,
            toggle = view.down('#toggleBtn');

        view.down('#editBtn').setDisabled(!record);
        view.down('#pwdBtn').setDisabled(!record);
        view.down('#revokeBtn').setDisabled(!record || !record.get('active_sessions'));

        // Deactivating yourself is refused by the API; disabling the button
        // says so before the click rather than after.
        toggle.setDisabled(!record || isSelf);

        if (record) {
            toggle.setText(Number(record.get('is_active')) ? 'Deactivate' : 'Reactivate');
        }
    },

    selected: function () {
        return this.getView().down('#usersGrid').getSelection()[0] || null;
    },

    // -- Actions -------------------------------------------------------------

    onNewUser: function () {
        this.showUserForm(null);
    },

    onEditUser: function () {
        var record = this.selected();

        if (record) {
            this.showUserForm(record);
        }
    },

    showUserForm: function (record) {
        var me = this,
            isNew = !record;

        Ext.create('Ext.window.Window', {
            title: isNew ? 'New user' : 'Edit ' + record.get('username'),
            modal: true,
            width: 460,
            bodyPadding: 16,
            referenceHolder: true,
            scrollable: 'y',
            maxHeight: 560,
            layout: { type: 'vbox', align: 'stretch' },
            defaults: { labelAlign: 'top' },
            items: [{
                xtype: 'textfield',
                reference: 'username',
                fieldLabel: 'Username',
                value: record ? record.get('username') : '',
                // Changing a username breaks the audit trail's readability and
                // any terminal someone has memorised; create a new account.
                disabled: !isNew,
                allowBlank: false
            }, {
                xtype: 'textfield',
                reference: 'full_name',
                fieldLabel: 'Full name',
                value: record ? record.get('full_name') : '',
                allowBlank: false
            }, {
                xtype: 'textfield',
                reference: 'email',
                fieldLabel: 'Email',
                value: record ? record.get('email') : ''
            }, {
                xtype: 'textfield',
                reference: 'phone',
                fieldLabel: 'Phone',
                value: record ? record.get('phone') : ''
            }, {
                xtype: 'combobox',
                reference: 'role_id',
                fieldLabel: 'Role',
                editable: false,
                queryMode: 'local',
                displayField: 'name',
                valueField: 'id',
                value: record ? record.get('role_id') : null,
                allowBlank: false,
                store: { fields: ['id', 'name'], data: me.roles || [] }
            }, {
                xtype: 'combobox',
                reference: 'department',
                fieldLabel: 'Department',
                editable: false,
                queryMode: 'local',
                displayField: 'label',
                valueField: 'value',
                value: record ? record.get('department') : 'FRONT_OFFICE',
                store: {
                    fields: ['value', 'label'],
                    data: [
                        { value: 'FRONT_OFFICE', label: 'Front Office' },
                        { value: 'HOUSEKEEPING', label: 'Housekeeping' },
                        { value: 'F&B', label: 'Food & Beverage' },
                        { value: 'ACCOUNTING', label: 'Accounting' },
                        { value: 'MANAGEMENT', label: 'Management' },
                        { value: 'IT', label: 'IT' }
                    ]
                }
            }, {
                xtype: 'textfield',
                reference: 'password',
                fieldLabel: isNew ? 'Password' : 'New password (leave blank to keep)',
                inputType: 'password',
                allowBlank: !isNew,
                // Stated up front rather than after a rejected save.
                emptyText: 'At least 12 characters'
            }, {
                xtype: 'textfield',
                reference: 'pin',
                fieldLabel: 'Terminal PIN (optional)',
                inputType: 'password',
                inputAttrTpl: ' inputmode="numeric" ',
                emptyText: record && record.get('has_pin') ? 'PIN set — type to replace' : '4 digits'
            }],
            buttons: [{
                text: isNew ? 'Create user' : 'Save changes',
                cls: 'stayio-btn-primary',
                handler: function (button) {
                    var win = button.up('window'),
                        body = {};

                    Ext.each(['username', 'full_name', 'email', 'phone', 'role_id',
                              'department', 'password', 'pin'], function (field) {
                        var value = win.lookup(field).getValue();

                        if (value !== null && value !== '') {
                            body[field] = value;
                        }
                    });

                    if (!isNew) {
                        delete body.username;
                    }

                    win.close();

                    var request = isNew
                        ? Stayio.util.Api.post('/users', body)
                        : Stayio.util.Api.put('/users/' + record.get('id'), body);

                    request.then(function () {
                        Ext.toast({
                            html: isNew ? 'User created.' : 'Changes saved.',
                            align: 't'
                        });

                        me.loadUsers();
                        me.loadAudit();
                    }, function (message) {
                        Ext.Msg.alert('Could not save', message);
                    });
                }
            }, {
                text: 'Cancel',
                handler: function (button) { button.up('window').close(); }
            }]
        }).show();
    },

    onResetPassword: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.prompt('Reset password',
            'New password for ' + Ext.String.htmlEncode(record.get('username'))
            + ' (at least 12 characters).<br><br>This signs them out everywhere.',
            function (choice, password) {
                if (choice !== 'ok' || !password) {
                    return;
                }

                Stayio.util.Api.put('/users/' + record.get('id'), { password: password })
                    .then(function () {
                        Ext.toast({ html: 'Password reset and sessions ended.', align: 't' });
                        me.loadUsers();
                        me.loadAudit();
                    }, function (message) {
                        Ext.Msg.alert('Could not reset the password', message);
                    });
            });
    },

    onRevokeSessions: function () {
        var me = this,
            record = me.selected();

        if (!record) {
            return;
        }

        Ext.Msg.confirm('Sign out everywhere',
            'End all ' + record.get('active_sessions') + ' session(s) for '
            + Ext.String.htmlEncode(record.get('username')) + '?',
            function (choice) {
                if (choice !== 'yes') {
                    return;
                }

                Stayio.util.Api.post('/users/' + record.get('id') + '/revoke-sessions', {})
                    .then(function () {
                        Ext.toast({ html: 'Sessions ended.', align: 't' });
                        me.loadUsers();
                        me.loadAudit();
                    }, function (message) {
                        Ext.Msg.alert('Could not end the sessions', message);
                    });
            });
    },

    onToggleActive: function () {
        var me = this,
            record = me.selected(),
            active = record && Number(record.get('is_active'));

        if (!record) {
            return;
        }

        Ext.Msg.confirm(active ? 'Deactivate account' : 'Reactivate account',
            active
                ? Ext.String.htmlEncode(record.get('full_name'))
                    + ' will be signed out everywhere and unable to sign in again.'
                : 'Allow ' + Ext.String.htmlEncode(record.get('full_name')) + ' to sign in again?',
            function (choice) {
                if (choice !== 'yes') {
                    return;
                }

                Stayio.util.Api.put('/users/' + record.get('id'), { is_active: active ? 0 : 1 })
                    .then(function () {
                        me.loadUsers();
                        me.loadAudit();
                    }, function (message) {
                        Ext.Msg.alert('Could not change the account', message);
                    });
            });
    }
});
