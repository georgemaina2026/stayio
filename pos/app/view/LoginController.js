/**
 * Controller for the Protech POS login screen (raw-HTML version).
 * Reads the native inputs, posts to api/auth.php, and swaps in the shell.
 */
Ext.define('ProtechPos.view.LoginController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.poslogin',

    onLoginRender: function (cmp) {
        var me = this,
            el = cmp.getEl();
        el.on('click', function () { me.onLogin(); }, null, { delegate: '[data-ref=signin]' });
        el.on('keydown', function (e) {
            if (e.getKey() === e.ENTER) { me.onLogin(); }
        }, null, { delegate: '.pos-login-input' });
        // focus username
        setTimeout(function () {
            var u = document.getElementById('pos-login-user');
            if (u) { u.focus(); }
        }, 150);
    },

    err: function (msg) {
        var e = document.querySelector('.pos-login-err');
        if (e) { e.textContent = msg || ''; }
    },

    onLogin: function () {
        var me = this,
            u = (document.getElementById('pos-login-user') || {}).value || '',
            p = (document.getElementById('pos-login-pass') || {}).value || '';

        if (!u.trim() || !p) { me.err('Please enter username and password.'); return; }
        me.err('Signing in…');

        Ext.Ajax.request({
            url: 'pos/api/auth.php',
            method: 'POST',
            params: { task: 'login', username: u.trim(), password: p },
            callback: function (opts, success, response) {
                var data;
                try { data = Ext.decode(response.responseText); } catch (e) { data = null; }

                if (success && data && data.success) {
                    localStorage.setItem('pos_LoggedIn', 'true');
                    localStorage.setItem('pos_UserName', data.username || '');
                    localStorage.setItem('pos_EmpName', data.empName || '');
                    localStorage.setItem('pos_UserGroup', data.userGroup || '');
                    me.getView().destroy();
                    Ext.create('ProtechPos.view.Main');
                } else {
                    me.err((data && (data.Error || data.error)) || 'Login failed. Please try again.');
                }
            }
        });
    }
});
