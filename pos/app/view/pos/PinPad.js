/**
 * Protech POS — 4-digit PIN pad.
 * A modal numeric keypad used to identify/unlock a service person.
 * The pad is rendered as one raw-HTML block (not nested Ext components) so
 * the 3×4 key grid lays out correctly. Supports touch and keyboard input.
 * Config: onSuccess(fn(username, id)), pinTitle, pinSub, allowClose.
 */
Ext.define('ProtechPos.view.pos.PinPad', {
    extend: 'Ext.window.Window',
    xtype: 'pospinpad',

    modal: true,
    closable: false,
    resizable: false,
    draggable: false,
    width: 340,
    cls: 'pos-pinpad-win',
    bodyPadding: 0,
    title: false,
    header: false,
    onSuccess: Ext.emptyFn,

    initComponent: function () {
        var me = this;
        me._pin = '';
        me.items = [{
            xtype: 'component',
            cls: 'pos-pinpad',
            html:
                '<div class="pos-pin-title">' + (me.pinTitle || '🔒 Enter your PIN') + '</div>' +
                '<div class="pos-pin-sub">' + (me.pinSub || 'Service person sign-in') + '</div>' +
                '<div class="pos-pin-dots" data-ref="dots">' + me.dotsHtml('') + '</div>' +
                '<div class="pos-pin-err" data-ref="err"></div>' +
                '<div class="pos-pin-grid">' +
                    ['1','2','3','4','5','6','7','8','9','C','0','⌫'].map(function (k) {
                        return '<div class="pos-pin-key' + ((k === 'C' || k === '⌫') ? ' pos-pin-key-fn' : '') + '" data-key="' + k + '">' + k + '</div>';
                    }).join('') +
                '</div>' +
                '<div class="pos-pin-confirm" data-key="OK">CONFIRM</div>' +
                (me.allowClose ? '<div class="pos-pin-cancel" data-key="CANCEL">Cancel</div>' : ''),
            listeners: {
                afterrender: function (cmp) {
                    // one delegated listener for every key
                    cmp.getEl().on('click', function (e, t) {
                        var key = t.getAttribute('data-key');
                        if (key) { me.press(key); }
                    }, null, { delegate: '[data-key]' });
                }
            }
        }];
        me.callParent();

        // physical keyboard support (barmaids on till PCs)
        me.on('show', function () {
            me._keyNav = Ext.getBody().on('keydown', function (e) {
                var k = e.getKey();
                if (k >= 48 && k <= 57) { me.press(String(k - 48)); }
                else if (k >= 96 && k <= 105) { me.press(String(k - 96)); }
                else if (k === e.BACKSPACE) { me.press('⌫'); e.stopEvent(); }
                else if (k === e.ESC && me.allowClose) { me.close(); }
                else if (k === e.ENTER) { me.press('OK'); }
            }, me, { destroyable: true });
        });
        me.on('close', function () { if (me._keyNav) { me._keyNav.destroy(); } });
    },

    el$: function (ref) {
        return this.getEl() ? this.getEl().down('[data-ref=' + ref + ']') : null;
    },

    dotsHtml: function (pin) {
        var s = '';
        for (var i = 0; i < 4; i++) { s += '<span class="pos-pin-dot' + (i < pin.length ? ' on' : '') + '"></span>'; }
        return s;
    },

    press: function (k) {
        var me = this,
            err = me.el$('err');
        if (err) { err.setHtml(''); }
        if (k === 'CANCEL') { me.close(); return; }
        if (k === 'C') { me._pin = ''; }
        else if (k === '⌫') { me._pin = me._pin.slice(0, -1); }
        else if (k === 'OK') { if (me._pin.length === 4) { me.submit(); } else if (err) { err.setHtml('Enter all 4 digits.'); } return; }
        else if (me._pin.length < 4) { me._pin += k; }
        var dots = me.el$('dots');
        if (dots) { dots.setHtml(me.dotsHtml(me._pin)); }
        if (me._pin.length === 4) { me.submit(); }
    },

    submit: function () {
        var me = this, pin = me._pin,
            err = me.el$('err');
        if (me._busy) { return; }
        me._busy = true;
        if (err) { err.setHtml('Checking…'); }
        Ext.Ajax.request({
            url: 'pos/api/sessions.php', method: 'POST', params: { task: 'validatePin', pin: pin },
            callback: function (o, ok, resp) {
                me._busy = false;
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (d && d.success) {
                    var cb = me.onSuccess; me.close(); cb(d.username, d.id);
                } else {
                    me._pin = '';
                    var dots = me.el$('dots');
                    if (dots) { dots.setHtml(me.dotsHtml('')); }
                    if (err) { err.setHtml('Incorrect PIN. Try again.'); }
                    // shake feedback
                    var pad = me.getEl() && me.getEl().down('.pos-pinpad');
                    if (pad) { pad.addCls('pos-pin-shake'); setTimeout(function () { pad.removeCls('pos-pin-shake'); }, 450); }
                }
            }
        });
    }
});
