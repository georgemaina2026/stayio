/**
 * Sign-in screen.
 *
 * A split layout: a hero panel carrying the branding, and a sign-in card.
 *
 * The hero is background-image driven rather than an <img>, so the panel is
 * intact whether or not a photograph has been supplied — see
 * resources/css/stayio-theme.css. Drop a JPEG at
 * resources/images/login-hero.jpg and it appears behind the gradient; until
 * then the gradient alone stands in, and nothing is broken or half-drawn.
 *
 * Below 900px the hero is hidden and the card takes the width. Done with a
 * resize listener rather than a CSS media query because Ext's hbox reserves
 * space for a child whose element CSS has hidden, which would leave the card
 * pushed off to one side.
 */
Ext.define('Stayio.view.auth.Login', {
    extend: 'Ext.container.Container',
    xtype: 'auth-login',

    requires: [
        'Stayio.util.Constants',
        'Stayio.view.auth.LoginController',
        'Ext.form.Panel',
        'Ext.form.field.Text',
        'Ext.layout.container.HBox',
        'Ext.layout.container.VBox'
    ],

    controller: 'authlogin',

    cls: 'stayio-login-split',
    layout: { type: 'hbox', align: 'stretch' },

    /** Below this the hero is dropped and the card gets the whole window. */
    heroMinWidth: 900,

    listeners: {
        resize: 'onSplitResize'
    },

    initComponent: function () {
        this.items = [this.buildHero(), this.buildPanel()];

        this.callParent(arguments);
    },

    /**
     * The left half: brand at the top, capabilities along the bottom.
     */
    buildHero: function () {
        return {
            xtype: 'container',
            itemId: 'loginHero',
            cls: 'stayio-login-hero',
            flex: 1,
            minWidth: 420,
            layout: { type: 'vbox', align: 'stretch' },

            items: [{
                xtype: 'component',
                cls: 'stayio-hero-brand',
                html: '<div class="hero-mark">'
                    + '<i class="x-fa fa-bed"></i>'
                    + '<span>Stay<span class="io">IO</span></span>'
                    + '</div>'
                    + '<div class="hero-tagline">Smart Hospitality &middot; Seamless Stays</div>'
            }, {
                // Pushes the capability strip to the foot of the panel.
                xtype: 'component',
                flex: 1
            }, {
                xtype: 'component',
                cls: 'stayio-hero-features',
                html: [
                    ['fa-bed', 'Room Management'],
                    ['fa-calendar-alt', 'Reservations'],
                    ['fa-credit-card', 'Payments'],
                    ['fa-chart-bar', 'Reports &amp; Analytics']
                ].map(function (f) {
                    return '<div class="hero-feature">'
                        + '<i class="x-fa ' + f[0] + '"></i>'
                        + '<span>' + f[1] + '</span>'
                        + '</div>';
                }).join('')
            }]
        };
    },

    /**
     * The right half: the sign-in card, centred.
     */
    buildPanel: function () {
        return {
            xtype: 'container',
            itemId: 'loginPanel',
            cls: 'stayio-login-panel',
            width: 520,
            scrollable: 'y',
            layout: { type: 'vbox', align: 'center', pack: 'center' },

            items: [{
                xtype: 'container',
                cls: 'stayio-login-card',
                width: 400,
                layout: { type: 'vbox', align: 'stretch' },

                items: [{
                    xtype: 'component',
                    cls: 'stayio-card-brand',
                    html: 'Stay<span class="io">IO</span>'
                }, {
                    xtype: 'component',
                    cls: 'stayio-card-system',
                    html: 'Hotel Management System'
                }, {
                    xtype: 'component',
                    cls: 'stayio-card-heading',
                    html: 'Sign In'
                }, {
                    xtype: 'component',
                    cls: 'stayio-card-welcome',
                    html: 'Welcome back! Please sign in to your account to continue.'
                }, {
                    // Hidden until there is something to say, so the card does
                    // not reserve empty space on first render.
                    xtype: 'component',
                    reference: 'errorBanner',
                    cls: 'stayio-login-error',
                    hidden: true,
                    margin: '0 0 16 0'
                },
                    this.buildForm(),
                {
                    xtype: 'component',
                    cls: 'stayio-login-or',
                    html: '<span>OR</span>'
                }, {
                    xtype: 'button',
                    reference: 'pinButton',
                    cls: 'stayio-btn-secondary',
                    iconCls: 'x-fa fa-keyboard',
                    text: 'Terminal PIN sign-in',
                    height: 40,
                    handler: 'onShowPinPad'
                }, {
                    xtype: 'component',
                    cls: 'stayio-card-help',
                    html: 'Need help? <a href="mailto:info@protechconcepts.co.ke">Contact Support</a>'
                },
                    this.buildVendorFooter()
                ]
            }]
        };
    },

    buildForm: function () {
        return {
            xtype: 'form',
            reference: 'loginForm',
            border: false,
            bodyStyle: 'background:transparent',
            layout: { type: 'vbox', align: 'stretch' },

            defaults: {
                xtype: 'textfield',
                labelAlign: 'top',
                labelSeparator: '',
                cls: 'stayio-login-field',
                height: 62,
                msgTarget: 'none',
                allowBlank: false,
                listeners: { specialkey: 'onFieldSpecialKey' }
            },

            items: [{
                name: 'username',
                fieldLabel: 'Username',
                emptyText: 'Enter your username',
                // The icon is a field trigger rather than decoration in the
                // label, so it sits inside the input like the password one.
                triggers: {
                    user: {
                        cls: 'stayio-trigger stayio-trigger-user x-fa fa-user',
                        // Triggers are clickable by default; this one is not a
                        // control, so swallow the click rather than let it look
                        // like a button that does nothing.
                        handler: Ext.emptyFn
                    }
                }
            }, {
                name: 'password',
                inputType: 'password',
                fieldLabel: 'Password',
                emptyText: 'Enter your password',
                triggers: {
                    reveal: {
                        cls: 'stayio-trigger stayio-trigger-reveal x-fa fa-eye-slash',
                        handler: 'onToggleReveal'
                    }
                }
            }, {
                xtype: 'button',
                reference: 'submitButton',
                cls: 'stayio-btn-primary',
                text: 'SIGN IN',
                iconCls: 'x-fa fa-arrow-right',
                iconAlign: 'right',
                height: 44,
                margin: '6 0 0 0',
                handler: 'onLoginSubmit'
            }]
        };
    },

    /**
     * Vendor attribution.
     *
     * Not the property's own details -- those live in system_config and appear
     * on folios and receipts. This says who wrote the software, which is why it
     * is hardcoded rather than read from the database.
     */
    buildVendorFooter: function () {
        return {
            xtype: 'component',
            cls: 'stayio-login-vendor',
            html: [
                '<div class="vendor-company">&copy; 2026 Protech Concepts Limited</div>',
                '<div>Pride Tower, Woodvale Groove, Westlands, Nairobi</div>',
                '<div>+254 722 361 118 &middot; info@protechconcepts.co.ke</div>',
                '<div class="vendor-links">',
                // Joined with spaces, not concatenated flush: without
                // whitespace the line has no break opportunity and runs past
                // the card instead of wrapping.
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
        };
    }
});
