/** Controller for the System Admin module. */
Ext.define('ProtechPos.view.admin.AdminController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.adminmain',

    init: function () {
        this.lookup('usersGrid').getStore().load();
        this.lookup('pinGrid').getStore().load();
        this.lookup('sessGrid').getStore().load();
    },

    // ---------- login users ----------
    onAddUser: function () { this.openUserForm(null); },
    onEditUser: function (grid, i) { this.openUserForm(grid.getStore().getAt(i)); },

    openUserForm: function (rec) {
        var me = this, isEdit = !!rec;
        var win = Ext.create('Ext.window.Window', {
            title: isEdit ? 'Edit User' : 'Add User', modal: true, width: 420, bodyPadding: 16,
            cls: 'pos-form-win', layout: 'anchor',
            defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'username', fieldLabel: 'Username', allowBlank: false },
                { xtype: 'container', layout: 'hbox', defaults: { flex: 1, labelAlign: 'top', cls: 'pos-field' }, items: [
                    { xtype: 'textfield', name: 'FirstName', fieldLabel: 'First name', margin: '0 8 0 0' },
                    { xtype: 'textfield', name: 'lastName', fieldLabel: 'Last name' }
                ] },
                { xtype: 'textfield', name: 'Email', fieldLabel: 'Email', vtype: 'email' },
                {
                    xtype: 'combobox', name: 'UserGroup', fieldLabel: 'User group', editable: false,
                    store: [['1', 'Administrators'], ['2', 'Cashiers'], ['3', 'Managers']], value: '2'
                },
                { xtype: 'textfield', name: 'password', inputType: 'password',
                  fieldLabel: isEdit ? 'New password (leave blank to keep)' : 'Password' },
                {
                    xtype: 'button', text: isEdit ? 'SAVE CHANGES' : 'ADD USER', cls: 'pos-btn-primary', margin: '14 0 0 0',
                    handler: function () {
                        var vals = { task: 'saveUser' };
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!vals.username) { Ext.toast('Username required'); return; }
                        if (!isEdit && !vals.password) { Ext.toast('Password required for a new user'); return; }
                        if (isEdit) vals.ID = rec.get('ID');
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/admin.php', method: 'POST', params: vals,
                            callback: function (o, ok, resp) {
                                win.unmask();
                                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                                if (d && d.success) { win.close(); me.lookup('usersGrid').getStore().load(); Ext.toast('Saved'); }
                                else { Ext.Msg.alert('Error', (d && d.msg) || 'Save failed'); }
                            }
                        });
                    }
                }
            ]
        });
        win.show();
        if (isEdit) {
            win.query('field').forEach(function (f) {
                if (f.name && f.name !== 'password' && rec.get(f.name) !== undefined) { f.setValue(String(rec.get(f.name))); }
            });
        }
    },

    onResetPassword: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        Ext.Msg.prompt('Reset Password', 'New password for ' + rec.get('username') + ' (also unlocks the account):', function (btn, val) {
            if (btn !== 'ok' || !val) return;
            Ext.Ajax.request({
                url: 'pos/api/admin.php', method: 'POST',
                params: { task: 'resetPassword', ID: rec.get('ID'), password: val },
                callback: function () { Ext.toast('Password reset'); me.lookup('usersGrid').getStore().load(); }
            });
        });
    },

    onDeleteUser: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        Ext.Msg.confirm('Deactivate', 'Deactivate user "' + rec.get('username') + '"?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/admin.php', method: 'POST', params: { task: 'deleteUser', ID: rec.get('ID') },
                callback: function () { me.lookup('usersGrid').getStore().load(); Ext.toast('Deactivated'); }
            });
        });
    },

    // ---------- PIN users ----------
    onAddPin: function () { this.openPinForm(null); },
    onEditPin: function (grid, i) { this.openPinForm(grid.getStore().getAt(i)); },

    openPinForm: function (rec) {
        var me = this, isEdit = !!rec;
        var win = Ext.create('Ext.window.Window', {
            title: isEdit ? 'Change PIN' : 'Add PIN User', modal: true, width: 360, bodyPadding: 16,
            cls: 'pos-form-win', layout: 'anchor',
            defaults: { anchor: '100%', labelAlign: 'top', cls: 'pos-field' },
            items: [
                { xtype: 'textfield', name: 'username', fieldLabel: 'Service person name', allowBlank: false },
                { xtype: 'textfield', name: 'pin', fieldLabel: '4-digit PIN', maxLength: 4, enforceMaxLength: true,
                  maskRe: /\d/, allowBlank: false },
                {
                    xtype: 'button', text: 'SAVE', cls: 'pos-btn-primary', margin: '14 0 0 0',
                    handler: function () {
                        var vals = { task: 'savePinUser' };
                        win.query('field').forEach(function (f) { if (f.name) vals[f.name] = f.getValue(); });
                        if (!/^\d{4}$/.test(vals.pin || '')) { Ext.toast('PIN must be exactly 4 digits'); return; }
                        if (isEdit) vals.id = rec.get('id');
                        win.mask('Saving…');
                        Ext.Ajax.request({
                            url: 'pos/api/sessions.php', method: 'POST', params: vals,
                            callback: function (o, ok, resp) {
                                win.unmask();
                                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                                if (d && d.success) { win.close(); me.lookup('pinGrid').getStore().load(); Ext.toast('Saved'); }
                                else { Ext.Msg.alert('Error', (d && d.msg) || 'Save failed'); }
                            }
                        });
                    }
                }
            ]
        });
        win.show();
        if (isEdit) {
            win.down('[name=username]').setValue(rec.get('username'));
            win.down('[name=pin]').setValue(String(rec.get('pin')));
        }
    },

    onDeletePin: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        Ext.Msg.confirm('Remove', 'Remove PIN user "' + rec.get('username') + '"?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/sessions.php', method: 'POST', params: { task: 'deletePinUser', id: rec.get('id') },
                callback: function () { me.lookup('pinGrid').getStore().load(); Ext.toast('Removed'); }
            });
        });
    },

    // ---------- sessions ----------
    onRefreshSessions: function () { this.lookup('sessGrid').getStore().load(); },

    onForceClose: function (grid, i) {
        var me = this, rec = grid.getStore().getAt(i);
        if (rec.get('status') !== 'active') { Ext.toast('Already closed'); return; }
        Ext.Msg.confirm('Force close', 'Force-close ' + rec.get('rec_type') + ' #' + rec.get('sessionID') + ' (' + rec.get('openBy') + ')?', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/admin.php', method: 'POST', params: { task: 'forceClose', sessionID: rec.get('sessionID') },
                callback: function () { me.lookup('sessGrid').getStore().load(); Ext.toast('Closed'); }
            });
        });
    }
});
