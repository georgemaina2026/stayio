/**
 * Protech POS — login screen.
 * Rendered as ONE raw-HTML block (flexbox split: form left, photo right) so
 * Ext's nested layouts can't distort it. Footer lines each stand alone.
 */
Ext.define('ProtechPos.view.Login', {
    extend: 'Ext.container.Viewport',
    xtype: 'poslogin',

    requires: ['ProtechPos.view.LoginController'],
    controller: 'poslogin',

    layout: 'fit',

    items: [{
        xtype: 'component',
        cls: 'pos-login-root',
        html:
            '<div class="pos-login-wrap">' +
                '<div class="pos-login-left">' +
                    '<div class="pos-login-form">' +
                        '<div class="pos-login-logo">🛒</div>' +
                        '<div class="pos-brand-title">Protech POS</div>' +
                        '<div class="pos-brand-sub">Bars &middot; Restaurants &middot; Butchery</div>' +
                        '<div class="pos-login-welcome">Welcome back! Sign in to your till.</div>' +
                        '<label class="pos-login-label">Username</label>' +
                        '<input type="text" id="pos-login-user" class="pos-login-input" placeholder="Enter username" autocomplete="username">' +
                        '<label class="pos-login-label">Password</label>' +
                        '<input type="password" id="pos-login-pass" class="pos-login-input" placeholder="Enter password" autocomplete="current-password">' +
                        '<div class="pos-login-err" data-ref="err"></div>' +
                        '<div class="pos-login-btn" data-ref="signin">SIGN IN</div>' +
                    '</div>' +
                    '<div class="pos-login-footer">' +
                        '<div class="pos-login-copy">&copy; ' + (new Date()).getFullYear() + ' <b>Protech Concepts Limited</b></div>' +
                        '<div class="pos-login-addr">Innovative Smart Solutions</div>' +
                        '<div class="pos-login-addr">Pride Tower, Woodvale Groove, Westlands, Nairobi</div>' +
                        '<div class="pos-login-addr">P.O. Box 50728-00100, GPO Nairobi</div>' +
                        '<div class="pos-login-addr">+254 722 361 118 &middot; +254 720 692 433</div>' +
                        '<div class="pos-login-addr">info@protechconcepts.co.ke</div>' +
                        '<div class="pos-login-links">' +
                            '<a href="https://protechconcepts.co.ke" target="_blank" rel="noopener">protechconcepts.co.ke</a>' +
                            '<span class="dot">&middot;</span><span>Version 1.0.0</span>' +
                            '<span class="dot">&middot;</span><a href="https://pos.protechconcepts.co.ke" target="_blank" rel="noopener">pos.protechconcepts.co.ke</a>' +
                        '</div>' +
                    '</div>' +
                '</div>' +
                '<div class="pos-login-art"></div>' +
            '</div>',
        listeners: {
            afterrender: 'onLoginRender'
        }
    }]
});
