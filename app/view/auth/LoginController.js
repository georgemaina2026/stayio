/**
 * Login form behaviour.
 *
 * Rewritten. The previous version called Stayio.store.Auth (which extended
 * Ext.data.Store while holding no records) and drove navigation by assigning to
 * window.location.hash, bypassing the shell entirely — so the viewport never
 * learned that a user had signed in and kept showing the login card. It now
 * fires an event the shell listens for and leaves routing to the shell.
 */
Ext.define('Stayio.view.auth.LoginController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.authlogin',

    requires: [
        'Stayio.util.Api',
        'Stayio.util.Session'
    ],

    /**
     * Enter anywhere in the form submits, which is what anyone typing a
     * username and password expects.
     */
    /**
     * Drop the hero panel when the window is too narrow to carry both halves.
     *
     * Hidden through Ext rather than a CSS media query: hbox reserves space for
     * a child whose element CSS has hidden, which would leave the card sitting
     * off-centre against an empty gap.
     */
    onSplitResize: function (view, width) {
        var hero = view.down('#loginHero'),
            wide = width >= view.heroMinWidth;

        if (!hero) {
            return;
        }

        // Toggled only on a change, but the width below is reapplied on every
        // resize: bailing out early once hidden left the card at whatever width
        // the window happened to be when it crossed the threshold.
        if (hero.isHidden() !== !wide) {
            hero.setHidden(!wide);
        }

        /*
         * With the hero gone the card's panel has to span the window, or it
         * keeps its 520 and sits against the left edge with the rest blank.
         *
         * Set as an explicit width rather than a flex: setFlex is a Modern
         * setter and does nothing in Classic, so the first version of this left
         * the card pinned left with 360px of empty space beside it.
         */
        var panel = view.down('#loginPanel');

        if (panel) {
            panel.setWidth(wide ? 520 : width);
        }
    },

    /**
     * Show or hide the password.
     *
     * Sets the DOM input type directly: Ext's inputType is a config read at
     * render, so changing it afterwards does nothing to a field already on
     * screen.
     */
    onToggleReveal: function (field) {
        var input = field.inputEl && field.inputEl.dom;

        if (!input) {
            return;
        }

        var hidden = input.type === 'password';

        input.type = hidden ? 'text' : 'password';

        // Swap the Font Awesome class on the trigger so the icon states which
        // way round it currently is: an open eye while the password shows.
        var trigger = field.getTrigger('reveal'),
            el = trigger && trigger.getEl();

        if (el) {
            el.replaceCls(hidden ? 'fa-eye-slash' : 'fa-eye',
                          hidden ? 'fa-eye' : 'fa-eye-slash');
        }
    },

    onFieldSpecialKey: function (field, event) {
        if (event.getKey() === event.ENTER) {
            this.onLoginSubmit();
        }
    },

    onLoginSubmit: function () {
        var me = this,
            form = me.lookupReference('loginForm'),
            button = me.lookupReference('submitButton'),
            values = form.getValues();

        me.hideError();

        if (!values.username || !values.password) {
            me.showError('Enter both your username and password.');
            return;
        }

        // Disabling the button, rather than masking the card, is what actually
        // prevents a double submit — and a mask over a 380px card is heavy.
        button.disable();
        button.setText('SIGNING IN…');

        Stayio.util.Api.login(values.username, values.password).then(
            function (user) {
                me.fireViewEvent('loginsuccess', me.getView(), user);
            },
            function (message) {
                button.enable();
                button.setText('SIGN IN');
                me.showError(message || 'Sign-in failed.');

                // Clear only the password: making someone retype a correct
                // username after mistyping the password is needless friction.
                var password = form.down('textfield[name=password]');

                password.setValue('');
                password.focus();
            }
        );
    },

    /**
     * PIN entry for POS and KDS terminals, where typing a full password on a
     * shared touchscreen is impractical.
     */
    onShowPinPad: function () {
        var me = this;

        Ext.Msg.prompt('Terminal sign-in', 'Enter your PIN:', function (choice, pin) {
            if (choice !== 'ok' || !pin) {
                return;
            }

            Stayio.util.Api.request({
                url: '/auth/pin',
                method: 'POST',
                skipAuth: true,
                raw: true,
                data: { pin: pin, device: 'terminal' }
            }).then(function (payload) {
                var data = payload.data || payload;

                Stayio.util.Session.save({
                    access_token: data.access_token,
                    refresh_token: data.refresh_token,
                    expires_in: data.expires_in
                }, data.user);

                me.fireViewEvent('loginsuccess', me.getView(), data.user);
            }, function (message) {
                me.showError(message || 'PIN not recognised.');
            });
        }, me, false, '');

        // Mask the input: a PIN typed on a wall-mounted kitchen terminal is
        // otherwise visible to the whole room.
        Ext.defer(function () {
            var field = Ext.Msg.textField;

            if (field && field.inputEl) {
                field.inputEl.dom.type = 'password';
                field.inputEl.dom.setAttribute('inputmode', 'numeric');
            }
        }, 50);
    },

    showError: function (message) {
        var banner = this.lookupReference('errorBanner');

        // Encoded because the text can originate from a server response and is
        // rendered as HTML.
        banner.setHtml(Ext.String.htmlEncode(message));
        banner.show();
    },

    hideError: function () {
        this.lookupReference('errorBanner').hide();
    }
});
