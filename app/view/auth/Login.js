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
        'Stayio.util.Constants',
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
            // Static: this renders before sign-in, when there is no token
            // to read system_config with. After sign-in the header uses
            // property_name from the database instead.
            html: 'Hotel Protech'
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
        }, {
            /*
             * Vendor attribution, not the property's own details -- those live
             * in system_config and appear on folios and receipts. This block
             * says who wrote the software, which is why it is hardcoded here
             * rather than read from the database.
             */
            xtype: 'component',
            cls: 'stayio-login-vendor',
            html: [
                '<div class="vendor-company">&copy; 2026 Protech Concepts Limited</div>',
                '<div>Innovative Smart Solutions</div>',
                '<div>Pride Tower, Woodvale Groove, Westlands, Nairobi</div>',
                '<div>P.O. Box 50728-00100, GPO Nairobi</div>',
                '<div>+254 722 361 118 &middot; +254 720 692 433</div>',
                '<div>info@protechconcepts.co.ke</div>',
                '<div class="vendor-links">',
                // Joined with spaces, not concatenated flush. Without
                // whitespace between these elements the line has no break
                // opportunity, so instead of wrapping it ran past the card and
                // the last link was clipped mid-word.
                //
                // rel=noopener: without it the opened page can reach back
                // through window.opener and navigate this one.
                '<a href="https://protechconcepts.co.ke" target="_blank" rel="noopener noreferrer">protechconcepts.co.ke</a>'
                    + ' <span class="sep">&middot;</span> '
                    + '<span class="nowrap">Version ' + Stayio.util.Constants.version() + '</span>'
                    + ' <span class="sep">&middot;</span> '
                    + '<a href="https://pos.protechconcepts.co.ke" target="_blank" rel="noopener noreferrer">pos.protechconcepts.co.ke</a>',
                '</div>'
            ].join('')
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
