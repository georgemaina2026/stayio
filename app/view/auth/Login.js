/**
 * Sign-in screen.
 *
 * Stayio.view.auth.Login was referenced by view/main/Main.js and by the
 * LoginController's alias, but the class itself was never written — only a
 * controller and a .scss file existed. This supplies it.
 *
 * Property name and address come from GET /api/config, which is public to any
 * authenticated user but not before login; the labels therefore fall back to
 * plain branding until a session exists.
 */
Ext.define('Stayio.view.auth.Login', {
    extend: 'Ext.container.Container',
    xtype: 'auth-login',

    requires: [
        'Stayio.view.auth.LoginController',
        'Ext.form.Panel',
        'Ext.form.field.Text',
        'Ext.layout.container.Center'
    ],

    controller: 'authlogin',

    cls: 'stayio-login-canvas',
    layout: 'center',

    items: [{
        xtype: 'container',
        width: 380,
        cls: 'stayio-login-card',
        padding: '32 34 26 34',
        layout: { type: 'vbox', align: 'stretch' },

        items: [{
            xtype: 'component',
            cls: 'stayio-login-brand',
            html: 'Stay<span class="io">IO</span>'
        }, {
            xtype: 'component',
            cls: 'stayio-login-tagline',
            html: 'Smart Hospitality &middot; Seamless Stays'
        }, {
            xtype: 'component',
            cls: 'stayio-login-property',
            reference: 'propertyName',
            html: 'CHAK Guest House'
        }, {
            // Hidden until there is something to say, so the card does not
            // reserve empty space on first render.
            xtype: 'component',
            reference: 'errorBanner',
            cls: 'stayio-login-error',
            hidden: true,
            margin: '16 0 0 0'
        }, {
            xtype: 'form',
            reference: 'loginForm',
            margin: '18 0 0 0',
            border: false,
            bodyPadding: 0,

            defaults: {
                xtype: 'textfield',
                anchor: '100%',
                labelAlign: 'top',
                allowBlank: false,
                msgTarget: 'none',
                margin: '0 0 12 0'
            },

            items: [{
                name: 'username',
                fieldLabel: 'Username',
                emptyText: 'e.g. fdesk',
                // Browsers and password managers behave far better with the
                // correct autocomplete hints.
                inputAttrTpl: ' autocomplete="username" autocapitalize="none" spellcheck="false" ',
                listeners: { specialkey: 'onFieldSpecialKey' }
            }, {
                name: 'password',
                fieldLabel: 'Password',
                inputType: 'password',
                inputAttrTpl: ' autocomplete="current-password" ',
                listeners: { specialkey: 'onFieldSpecialKey' }
            }]
        }, {
            xtype: 'button',
            reference: 'submitButton',
            text: 'SIGN IN',
            cls: 'stayio-btn-primary',
            height: 40,
            handler: 'onLoginSubmit'
        }, {
            xtype: 'button',
            reference: 'pinButton',
            text: 'Terminal PIN sign-in',
            ui: 'default-toolbar',
            margin: '10 0 0 0',
            handler: 'onShowPinPad'
        }, {
            xtype: 'component',
            cls: 'stayio-login-foot',
            margin: '20 0 0 0',
            html: 'Your Stay. <span class="accent">Our Priority.</span>'
        }]
    }],

    initComponent: function () {
        this.callParent(arguments);

        // Focus the first empty field once the card is on screen.
        this.on('afterrender', function (view) {
            var form = view.lookupReference('loginForm');

            if (form) {
                Ext.defer(function () {
                    var field = form.down('textfield[name=username]');

                    if (field && !field.isDestroyed) {
                        field.focus();
                    }
                }, 120);
            }
        });
    }
});
