/**
 * Controller for the Protech POS till.
 * Manages the cashier shift, the catalog search, the cart, and checkout
 * against getPosFunctions.php (getNextReceiptNumber + generateOrder).
 */
Ext.define('ProtechPos.view.pos.SaleController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.possale',

    shiftNo: null,
    pointSale: 'MAIN',
    user: null,

    pointSale: 'MAIN',
    activeServer: null,
    activeShiftId: null,
    activeSessionId: null,

    init: function () {
        var me = this;
        me.user = localStorage.getItem('pos_UserName') || 'cashier';
        me.lookup('catalog').getStore().load();
        // re-apply the lock mask once the view is actually rendered
        me.getView().on('afterrender', function () {
            if (!me.activeServer) { me.lock(); }
        }, me, { single: true });
        me.ensureShiftAndLock();
    },

    // ---- Shift + session + PIN lock -------------------------------------
    ensureShiftAndLock: function () {
        var me = this;
        Ext.Ajax.request({
            url: 'pos/api/sessions.php', method: 'GET', params: { task: 'currentShift', pointSale: me.pointSale },
            callback: function (o, ok, resp) {
                var d = me.safeDecode(resp);
                if (d && d.success) { me.activeShiftId = d.shiftId; me.updateShiftInfo(); me.lock(); }
                else { me.promptOpenShift(); }
            }
        });
    },

    promptOpenShift: function () {
        var me = this;
        Ext.Msg.prompt('Open Shift', 'No open shift for ' + me.pointSale + '. Enter opening cash float to open the counter shift:', function (btn, val) {
            if (btn !== 'ok') { me.updateShiftInfo(); me.lock(); return; }
            Ext.Ajax.request({
                url: 'pos/api/sessions.php', method: 'POST',
                params: { task: 'openShift', openBy: me.user, pointSale: me.pointSale, opening_balance: parseFloat(val) || 0 },
                callback: function (o, ok, resp) {
                    var d = me.safeDecode(resp);
                    if (d && d.success) { me.activeShiftId = d.shiftId; me.updateShiftInfo(); me.lock(); }
                    else { Ext.Msg.alert('Error', 'Could not open shift.'); }
                }
            });
        }, this, false, '0');
    },

    // Lock the till: mask the work area; Start/Resume Session buttons unlock.
    lock: function () {
        var me = this,
            view = me.getView();
        me.activeServer = null; me.activeSessionId = null;
        me.updateShiftInfo();
        if (view.rendered && view.body) {
            view.body.mask(me.activeShiftId
                ? '🔒 Locked — Start or Resume a session to serve'
                : '🔒 No open shift — cashier must open the shift');
        }
    },

    unlockTill: function () {
        var view = this.getView();
        if (view.rendered && view.body) { view.body.unmask(); }
    },

    onLock: function () { this.lock(); },

    // Service person starts (or resumes) their session with a PIN.
    onStartSession: function () { this.sessionViaPin('Start your session'); },
    onResumeSession: function () { this.sessionViaPin('Resume your session'); },

    sessionViaPin: function (subtitle) {
        var me = this;
        if (!me.activeShiftId) { Ext.toast('No open shift — open the shift first (Shift menu).'); return; }
        Ext.create('ProtechPos.view.pos.PinPad', {
            pinTitle: '🔒 Enter your PIN',
            pinSub: 'Shift #' + me.activeShiftId + ' · ' + subtitle,
            allowClose: true,
            onSuccess: function (username) {
                Ext.Ajax.request({
                    url: 'pos/api/sessions.php', method: 'POST',
                    params: { task: 'openSession', openBy: username, shiftId: me.activeShiftId, pointSale: me.pointSale },
                    callback: function (o, ok, resp) {
                        var d = me.safeDecode(resp);
                        me.activeServer = username;
                        me.activeSessionId = d && d.sessionId;
                        me.unlockTill();
                        me.updateShiftInfo();
                        Ext.toast((d && d.reused ? '▶ Session resumed — karibu tena, ' : '👋 Session started — welcome, ') + username);
                    }
                });
            }
        }).show();
    },

    onCloseSession: function () {
        var me = this;
        if (!me.activeSessionId) { me.lock(); return; }
        Ext.Ajax.request({
            url: 'pos/api/sessions.php', method: 'POST', params: { task: 'closeSession', sessionId: me.activeSessionId },
            callback: function (o, ok, resp) {
                var d = me.safeDecode(resp);
                var s = (d && d.summary) || { transactions: 0, total: 0, cash: 0, mpesa: 0 };
                Ext.Msg.alert('Session closed — ' + me.activeServer,
                    'Transactions: <b>' + s.transactions + '</b><br>' +
                    'Cash: <b>KES ' + Ext.util.Format.number(s.cash, '0,000.00') + '</b><br>' +
                    'M-Pesa: <b>KES ' + Ext.util.Format.number(s.mpesa, '0,000.00') + '</b><br>' +
                    'Visa: <b>KES ' + Ext.util.Format.number(s.visa || 0, '0,000.00') + '</b><br>' +
                    'Total: <b>KES ' + Ext.util.Format.number(s.total, '0,000.00') + '</b>');
                me.lock();
            }
        });
    },

    onShiftMenu: function (btn) {
        var me = this;
        Ext.create('Ext.menu.Menu', {
            items: [
                { text: 'Shift Z-Report', iconCls: 'x-fa fa-file-invoice', handler: function () { me.showShiftReport(); } },
                { text: 'Close Shift (end day)', iconCls: 'x-fa fa-cash-register', handler: function () { me.closeShift(); } }
            ]
        }).showBy(btn);
    },

    showShiftReport: function () {
        var me = this;
        if (!me.activeShiftId) { Ext.toast('No open shift'); return; }
        Ext.Ajax.request({
            url: 'pos/api/sessions.php', method: 'GET', params: { task: 'shiftSummary', shiftId: me.activeShiftId },
            callback: function (o, ok, resp) {
                var s = me.safeDecode(resp) || {};
                var byServer = (s.byServer || []).map(function (r) { return r.servedBy + ': ' + r.c + ' txns / KES ' + Ext.util.Format.number(r.t, '0,000'); }).join('<br>');
                Ext.Msg.alert('Shift #' + me.activeShiftId + ' Z-Report',
                    'Transactions: <b>' + (s.transactions || 0) + '</b><br>' +
                    'Cash: <b>KES ' + Ext.util.Format.number(s.cash || 0, '0,000.00') + '</b><br>' +
                    'M-Pesa: <b>KES ' + Ext.util.Format.number(s.mpesa || 0, '0,000.00') + '</b><br>' +
                    'Visa: <b>KES ' + Ext.util.Format.number(s.visa || 0, '0,000.00') + '</b><br>' +
                    'Total: <b>KES ' + Ext.util.Format.number(s.total || 0, '0,000.00') + '</b>' +
                    (byServer ? '<hr>' + byServer : ''));
            }
        });
    },

    closeShift: function () {
        var me = this;
        Ext.Msg.confirm('Close Shift', 'Close the counter shift for the day? All sessions will be closed.', function (b) {
            if (b !== 'yes') return;
            Ext.Ajax.request({
                url: 'pos/api/sessions.php', method: 'POST', params: { task: 'closeShift', shiftId: me.activeShiftId },
                callback: function (o, ok, resp) {
                    var d = me.safeDecode(resp) || {}; var s = d.summary || {};
                    Ext.Msg.alert('Shift closed',
                        'Day total: <b>KES ' + Ext.util.Format.number(s.total || 0, '0,000.00') + '</b> over ' + (s.transactions || 0) + ' transactions.');
                    me.activeShiftId = null; me.activeServer = null; me.activeSessionId = null;
                    me.ensureShiftAndLock();
                }
            });
        });
    },

    updateShiftInfo: function () {
        var me = this,
            sp = me.lookup('shiftPill'), sv = me.lookup('serverPill'),
            active = !!me.activeServer;
        if (sp) sp.setHtml(me.activeShiftId ? ('🧾 Shift #' + me.activeShiftId + ' · ' + me.pointSale) : 'No shift');
        if (sv) sv.setHtml(active ? ('👤 ' + me.activeServer) : '🔒 Locked');
        // toggle flow buttons: Start/Resume while locked, Lock/End while serving
        var vis = {
            btnStart: !active, btnResume: !active,
            btnLock: active, btnEnd: active
        };
        Ext.Object.each(vis, function (ref, show) {
            var b = me.lookup(ref);
            if (b) b.setVisible(show);
        });
    },

    // ---- Catalog search --------------------------------------------------
    onSearch: function () { this.applyCatalogFilter(); },
    onCatFilter: function () { this.applyCatalogFilter(); },
    onClearSearch: function (field) { field.setValue(''); },

    applyCatalogFilter: function () {
        var store = this.lookup('catalog').getStore(),
            term = (this.lookup('searchField').getValue() || '').toLowerCase(),
            cat = this.lookup('catFilter') ? this.lookup('catFilter').getValue() : null;
        store.clearFilter(true);
        if (!term && !cat) { store.clearFilter(); return; }
        store.filterBy(function (rec) {
            var okTerm = !term || (rec.get('item_description') || '').toLowerCase().indexOf(term) > -1;
            var okCat = !cat || rec.get('category') === cat;
            return okTerm && okCat;
        });
    },

    // Hardware barcode/QR scanners behave like a keyboard: they type the code
    // then press Enter. Add the matching product and clear the field.
    onSearchEnter: function (field, e) {
        if (e.getKey() !== e.ENTER) return;
        var code = (field.getValue() || '').trim();
        if (!code) return;
        if (this.addByCode(code)) { field.setValue(''); }
    },

    // Look up a product by exact partcode, else by exact description, else the
    // single visible search result; add it to the cart.
    addByCode: function (code) {
        var store = this.lookup('catalog').getStore(),
            lc = code.toLowerCase(),
            rec = store.findRecord('partcode', code, 0, false, true, true);
        if (!rec) {
            rec = store.findBy(function (r) { return (r.get('item_description') || '').toLowerCase() === lc; });
            rec = (rec > -1) ? store.getAt(rec) : null;
        }
        if (!rec && store.getCount() === 1) { rec = store.getAt(0); }
        if (rec) { this.onProductClick(this.lookup('catalog'), rec); return true; }
        Ext.toast('No product for code: ' + code);
        return false;
    },

    // Camera QR/barcode scan using Chrome's native BarcodeDetector (no library).
    onScanClick: function () {
        var me = this;
        if (typeof window.BarcodeDetector === 'undefined') {
            Ext.Msg.alert('Scanner', 'Camera scanning needs a Chromium browser with BarcodeDetector. You can still use a hardware scanner into the search box.');
            return;
        }
        var detector = new window.BarcodeDetector({ formats: ['qr_code', 'ean_13', 'ean_8', 'code_128', 'code_39', 'upc_a', 'upc_e'] });
        var video = document.createElement('video');
        video.setAttribute('playsinline', '');
        video.style.cssText = 'width:100%;border-radius:12px;background:#000';
        var win = Ext.create('Ext.window.Window', {
            title: '📷 Scan product', modal: true, width: 380, bodyPadding: 12, cls: 'pos-form-win',
            items: [{ xtype: 'component', contentEl: undefined }],
            listeners: {
                render: function (w) { w.body.dom.appendChild(video); },
                close: function () { me._stopScan(); }
            }
        });
        win.show();
        me._scanWin = win;

        navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } })
            .then(function (stream) {
                me._scanStream = stream;
                video.srcObject = stream; video.play();
                me._scanTimer = setInterval(function () {
                    detector.detect(video).then(function (codes) {
                        if (codes && codes.length) {
                            var val = codes[0].rawValue;
                            me._stopScan(); win.close();
                            me.addByCode(String(val).trim());
                        }
                    }).catch(function () {});
                }, 500);
            })
            .catch(function () { Ext.Msg.alert('Camera', 'Could not access the camera.'); win.close(); });
    },

    _stopScan: function () {
        if (this._scanTimer) { clearInterval(this._scanTimer); this._scanTimer = null; }
        if (this._scanStream) { this._scanStream.getTracks().forEach(function (t) { t.stop(); }); this._scanStream = null; }
    },

    // ---- Cart ------------------------------------------------------------
    onProductClick: function (view, record) {
        var store = this.lookup('cartGrid').getStore(),
            existing = store.findRecord('partcode', record.get('partcode'), 0, false, true, true);
        if (existing) {
            existing.set('quantity', existing.get('quantity') + 1);
        } else {
            store.add({
                partcode: record.get('partcode'),
                itemName: record.get('item_description'),
                price: record.get('price') || 0,
                quantity: 1
            });
        }
        this.recompute();
    },

    onQtyWidgetAttach: function (column, container, record) {
        container._rec = record;
        var txt = container.items.getAt(1);
        if (txt) txt.setHtml(record.get('quantity'));
    },
    onQtyPlus: function (btn) {
        var c = btn.up('container'), rec = c._rec;
        rec.set('quantity', rec.get('quantity') + 1);
        c.items.getAt(1).setHtml(rec.get('quantity'));
        this.recompute();
    },
    onQtyMinus: function (btn) {
        var c = btn.up('container'), rec = c._rec, q = rec.get('quantity') - 1;
        if (q <= 0) {
            this.lookup('cartGrid').getStore().remove(rec);
        } else {
            rec.set('quantity', q);
            c.items.getAt(1).setHtml(q);
        }
        this.recompute();
    },
    onRemoveItem: function (grid, rowIndex) {
        grid.getStore().removeAt(rowIndex);
        this.recompute();
    },
    onClearCart: function () {
        this.lookup('cartGrid').getStore().removeAll();
        this.recompute();
    },

    recompute: function () {
        var store = this.lookup('cartGrid').getStore(),
            total = 0;
        store.each(function (r) { total += r.get('total') || 0; });
        this._total = total;
        this.lookup('totalDisplay').setHtml(
            '<div class="pos-total-row"><span>Total</span>' +
            '<span class="pos-total-amt">KES ' + Ext.util.Format.number(total, '0,000.00') + '</span></div>'
        );
    },

    // ---- Checkout --------------------------------------------------------
    onPay: function () {
        var me = this,
            store = this.lookup('cartGrid').getStore();
        if (!store.getCount()) {
            Ext.toast({ html: 'Cart is empty.', align: 't' });
            return;
        }
        if (!me.activeServer) { Ext.toast('Start a session with your PIN first.'); me.sessionViaPin('Start your session'); return; }
        me.openPaymentWindow(me._total || 0);
    },

    openPaymentWindow: function (total) {
        var me = this;
        var win = Ext.create('Ext.window.Window', {
            title: 'Payment · KES ' + Ext.util.Format.number(total, '0,000.00'),
            modal: true, width: 400, cls: 'pos-pay-win', referenceHolder: true,
            layout: 'fit',
            items: [{
                xtype: 'tabpanel', cls: 'pos-tabs',
                items: [
                    // ---------- Cash ----------
                    {
                        title: '💵 Cash', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Amount due<br><b>KES ' + Ext.util.Format.number(total, '0,000.00') + '</b></div>' },
                            {
                                xtype: 'numberfield', reference: 'cash', fieldLabel: 'Cash received', labelAlign: 'top',
                                value: total, minValue: 0, hideTrigger: true, cls: 'pos-field',
                                listeners: { change: function (f, v) { win.lookup('change').setHtml('Change: <b>KES ' + Ext.util.Format.number(Math.max(0, (v || 0) - total), '0,000.00') + '</b>'); } }
                            },
                            { xtype: 'container', layout: 'hbox', defaults: { flex: 1, margin: 3 }, items: [
                                { xtype: 'button', text: 'Exact', handler: function () { win.lookup('cash').setValue(total); } },
                                { xtype: 'button', text: '+500', handler: function () { win.lookup('cash').setValue((win.lookup('cash').getValue() || 0) + 500); } },
                                { xtype: 'button', text: '+1000', handler: function () { win.lookup('cash').setValue((win.lookup('cash').getValue() || 0) + 1000); } }
                            ] },
                            { xtype: 'component', reference: 'change', margin: '8 0 0 0', html: 'Change: <b>KES 0.00</b>' },
                            {
                                xtype: 'button', text: 'CONFIRM CASH', cls: 'pos-btn-primary', margin: '14 0 0 0',
                                handler: function () {
                                    var cash = win.lookup('cash').getValue() || 0;
                                    if (cash < total) { Ext.toast({ html: 'Cash received is less than total.', align: 't' }); return; }
                                    win.close();
                                    me.finalizeSale(total, { method: 'Cash', cashPaid: cash, mpesaPaid: 0, change: Math.max(0, cash - total) });
                                }
                            }
                        ]
                    },
                    // ---------- M-Pesa ----------
                    {
                        title: '📱 M-Pesa', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Request<br><b>KES ' + Ext.util.Format.number(total, '0,000.00') + '</b></div>' },
                            { xtype: 'textfield', reference: 'phone', fieldLabel: 'Customer phone (07…)', labelAlign: 'top', cls: 'pos-field', emptyText: '0712345678' },
                            { xtype: 'component', reference: 'mpStatus', margin: '10 0 0 0', html: '' },
                            {
                                xtype: 'button', reference: 'stkBtn', text: 'SEND STK PUSH', cls: 'pos-btn-primary', margin: '14 0 0 0',
                                handler: function () { me.sendStkPush(win, total); }
                            },
                            {
                                xtype: 'button', text: 'Mark as received (manual)', cls: 'pos-btn-ghost', margin: '8 0 0 0',
                                handler: function () {
                                    Ext.Msg.prompt('M-Pesa code', 'Enter the M-Pesa confirmation code from the customer\'s message:', function (btn, code) {
                                        if (btn !== 'ok') return;
                                        win.close();
                                        me.finalizeSale(total, { method: 'Mpesa', cashPaid: 0, mpesaPaid: total, change: 0,
                                            payRef: (code || '').trim(), darajaMsg: code ? 'Manual M-Pesa · code ' + code.trim() : 'Manual M-Pesa (no code)' });
                                    });
                                }
                            }
                        ]
                    },
                    // ---------- Visa ----------
                    {
                        title: '💳 Visa', bodyPadding: 18, layout: { type: 'vbox', align: 'stretch' },
                        items: [
                            { xtype: 'component', html: '<div class="pos-pay-total">Charge<br><b>KES ' + Ext.util.Format.number(total, '0,000.00') + '</b></div>' },
                            { xtype: 'textfield', reference: 'visaRef', fieldLabel: 'Swipe receipt No. (from card device)', labelAlign: 'top', cls: 'pos-field', emptyText: 'Receipt number on the slip', allowBlank: false },
                            {
                                xtype: 'button', text: 'CONFIRM VISA', cls: 'pos-btn-primary', margin: '14 0 0 0',
                                handler: function () {
                                    var ref = (win.lookup('visaRef').getValue() || '').trim();
                                    if (!ref) { Ext.toast('Enter the swipe receipt number'); return; }
                                    win.close();
                                    me.finalizeSale(total, { method: 'Visa', cashPaid: 0, mpesaPaid: 0, visaPaid: total, change: 0, payRef: ref });
                                }
                            }
                        ]
                    }
                ]
            }]
        });
        win.show();
    },

    sendStkPush: function (win, total) {
        var me = this,
            phone = (win.lookup('phone').getValue() || '').trim();
        if (!/^07\d{8}$|^2547\d{8}$/.test(phone)) { Ext.toast('Enter a valid phone (07XXXXXXXX)'); return; }
        var status = win.lookup('mpStatus'), btn = win.lookup('stkBtn');
        btn.disable(); status.setHtml('📲 Sending prompt to ' + phone + '…');

        Ext.Ajax.request({
            url: 'pos/api/getPosFunctions.php', method: 'POST',
            params: { task: 'stkPush', mpesaNo: phone, amount: Math.round(total), accountNo: 'POS' + Date.now() },
            callback: function (o, ok, resp) {
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (d && d.CheckoutRequestID) {
                    // Show exactly what Daraja returned for the STK push.
                    status.setHtml('⏳ Waiting for customer PIN…<br>' +
                        '<span class="pos-daraja-msg">📱 Daraja: ' + (d.CustomerMessage || d.ResponseDescription || 'Request accepted') +
                        '<br>ID: ' + d.CheckoutRequestID + '</span>');
                    me.pollMpesa(win, total, d.CheckoutRequestID, 0);
                } else {
                    btn.enable();
                    status.setHtml('<span style="color:#DC2626">📱 Daraja: ' + ((d && (d.errorMessage || d.message || d.ResponseDescription)) || 'Could not reach M-Pesa. Check credentials / network, or use manual.') + '</span>');
                }
            }
        });
    },

    pollMpesa: function (win, total, checkoutId, tries) {
        var me = this, status = win.lookup('mpStatus'), btn = win.lookup('stkBtn');
        if (win.destroyed) return;
        if (tries > 20) { btn.enable(); status.setHtml('<span style="color:#F59E0B">Timed out waiting for confirmation. Use manual if paid.</span>'); return; }
        Ext.Ajax.request({
            url: 'pos/api/getPosFunctions.php', method: 'POST',
            params: { task: 'check_payment_status', transactionID: checkoutId },
            callback: function (o, ok, resp) {
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                var st = d && (d.status || d.paymentStatus);
                if (st === 'success') {
                    win.close();
                    me.finalizeSale(total, { method: 'Mpesa', cashPaid: 0, mpesaPaid: total, change: 0,
                        payRef: (d && (d.mpesaReceiptNumber || d.transactionID)) || checkoutId,
                        darajaMsg: 'Daraja: ' + ((d && d.message) || 'Payment received') +
                                   ((d && d.mpesaReceiptNumber) ? ' · Receipt ' + d.mpesaReceiptNumber : '') });
                } else if (st === 'failed') {
                    btn.enable();
                    status.setHtml('<span style="color:#DC2626">📱 Daraja: ' + ((d && d.message) || 'Payment failed or cancelled.') + '</span>');
                } else {
                    Ext.defer(function () { me.pollMpesa(win, total, checkoutId, tries + 1); }, 3000);
                }
            }
        });
    },

    // payment = { method, cashPaid, mpesaPaid, visaPaid, change, payRef, customerName, paymentStatus }
    finalizeSale: function (total, payment) {
        var me = this,
            store = this.lookup('cartGrid').getStore(),
            change = payment.change || 0;

        me.getView().mask('Processing sale…');

        // 1) reserve a receipt number
        Ext.Ajax.request({
            url: 'pos/api/getPosFunctions.php',
            method: 'POST',
            params: { task: 'getNextReceiptNumber' },
            callback: function (o, ok, resp) {
                var d = me.safeDecode(resp);
                if (!d || !d.success) { me.getView().unmask(); Ext.Msg.alert('Error', 'Could not get receipt number.'); return; }
                var receiptNo = d.receiptNo;

                var items = [];
                store.each(function (r) {
                    items.push({ itemName: r.get('itemName'), quantity: r.get('quantity'), price: r.get('price'), total: r.get('total') });
                });

                // 2) create the bill + items + payment
                Ext.Ajax.request({
                    url: 'pos/api/getPosFunctions.php?task=generateOrder',
                    method: 'POST',
                    jsonData: {
                        receiptNo: receiptNo,
                        customerName: payment.customerName || 'Walk-in',
                        customerType: payment.customerName ? 'credit' : 'cash',
                        ShiftNo: me.activeShiftId,
                        pointSale: me.pointSale,
                        server: me.activeServer || me.user,
                        // local wall-clock time — must match pos_sessions times
                        // (CURTIME()) so sales attribute to the right session
                        date: Ext.Date.format(new Date(), 'Y-m-d H:i:s'),
                        subtotal: total, discount: 0, tax: 0, total: total,
                        cashPaid: payment.cashPaid || 0, mpesaPaid: payment.mpesaPaid || 0,
                        visaPaid: payment.visaPaid || 0, payRef: payment.payRef || '',
                        balance: payment.paymentStatus === 'unpaid' ? total : 0, change: change,
                        paymentMethod: payment.method || 'Cash', paymentStatus: payment.paymentStatus || 'paid',
                        items: items
                    },
                    callback: function (o2, ok2, resp2) {
                        me.getView().unmask();
                        var r = me.safeDecode(resp2);
                        if (r && r.success) {
                            me.onClearCart();
                            me.showSaleComplete(receiptNo, change, payment);
                        } else {
                            Ext.Msg.alert('Error', (r && r.msg) || 'Sale failed.');
                        }
                    }
                });
            }
        });
    },

    showSaleComplete: function (receiptNo, change, payment) {
        var me = this,
            isOrder = payment && payment.paymentStatus === 'unpaid';
        var win = Ext.create('Ext.window.Window', {
            title: false, header: false, modal: true, width: 320, bodyPadding: 24, cls: 'pos-done-win',
            layout: { type: 'vbox', align: 'stretch' },
            items: [
                { xtype: 'component', html: '<div style="text-align:center"><div style="font-size:48px">' + (isOrder ? '🧾' : '✅') + '</div>' +
                    '<div style="font-size:20px;font-weight:800;color:' + (isOrder ? '#F59E0B' : '#14B8A6') + ';margin-top:6px">' + (isOrder ? 'Order Saved' : 'Sale Complete') + '</div>' +
                    '<div style="color:#6B7280;margin-top:6px">' + (isOrder ? 'Order' : 'Receipt') + ' #' + receiptNo +
                    (isOrder && payment.customerName ? ' · ' + payment.customerName : '') + '</div>' +
                    (isOrder
                        ? '<div style="font-size:15px;color:#6B7280;margin-top:10px">Pay later — find it in <b>Orders</b>.</div>'
                        : '<div style="font-size:22px;font-weight:900;color:#1F2937;margin-top:10px">Change: KES ' + Ext.util.Format.number(change, '0,000.00') + '</div>') +
                    (payment && payment.darajaMsg ? '<div style="font-size:12px;color:#0E9F8E;background:#E6FBF7;border-radius:8px;padding:6px;margin-top:10px">📱 ' + payment.darajaMsg + '</div>' : '') +
                    '</div>' },
                { xtype: 'button', text: '🖨  Print ' + (isOrder ? 'Order' : 'Receipt'), cls: 'pos-btn-primary', margin: '18 0 0 0', handler: function () { me.printReceipt(receiptNo); } },
                { xtype: 'button', text: 'New Sale', cls: 'pos-btn-ghost', margin: '8 0 0 0', handler: function () { win.close(); } }
            ]
        });
        win.show();
    },

    // ---- pay-later order: pick the credit customer, save unpaid ----
    onSaveOrder: function () {
        var me = this,
            store = this.lookup('cartGrid').getStore();
        if (!store.getCount()) { Ext.toast('Cart is empty.'); return; }
        if (!me.activeServer) { Ext.toast('Start a session with your PIN first.'); me.sessionViaPin('Start your session'); return; }

        var win = Ext.create('Ext.window.Window', {
            title: 'Save Order (pay later)', modal: true, width: 380, bodyPadding: 18,
            cls: 'pos-form-win', referenceHolder: true, layout: { type: 'vbox', align: 'stretch' },
            items: [
                { xtype: 'component', html: '<div class="pos-pay-total">Order total<br><b>KES ' + Ext.util.Format.number(me._total || 0, '0,000.00') + '</b></div>' },
                {
                    xtype: 'combobox', reference: 'orderCust', fieldLabel: 'Credit customer', labelAlign: 'top', cls: 'pos-field',
                    store: {
                        fields: ['id', 'customer_name', 'served_by', { name: 'credit_limit', type: 'float' }, { name: 'outstanding', type: 'float' }],
                        proxy: { type: 'ajax', url: 'pos/api/customers.php', extraParams: { task: 'getCustomers' }, reader: { type: 'json' } },
                        autoLoad: true
                    },
                    valueField: 'customer_name', displayField: 'customer_name',
                    queryMode: 'local', typeAhead: true, emptyText: 'Select or type customer…', allowBlank: false
                },
                {
                    xtype: 'button', text: 'SAVE ORDER', cls: 'pos-btn-order', margin: '14 0 0 0',
                    handler: function () {
                        var combo = win.lookup('orderCust'),
                            name = (combo.getValue() || '').trim();
                        if (!name) { Ext.toast('Select a customer'); return; }
                        var rec = combo.getSelection();
                        if (rec) {
                            var limit = rec.get('credit_limit'), out = rec.get('outstanding');
                            if (limit > 0 && (out + (me._total || 0)) > limit) {
                                Ext.Msg.alert('Credit limit', name + ' would exceed their credit limit of KES ' +
                                    Ext.util.Format.number(limit, '0,000.00') + ' (outstanding: KES ' + Ext.util.Format.number(out, '0,000.00') + ').');
                                return;
                            }
                        }
                        win.close();
                        me.finalizeSale(me._total || 0, {
                            method: 'order', cashPaid: 0, mpesaPaid: 0, visaPaid: 0, change: 0,
                            customerName: name, paymentStatus: 'unpaid'
                        });
                    }
                }
            ]
        });
        win.show();
    },

    printReceipt: function (billNumber) {
        Ext.Ajax.request({
            url: 'pos/api/receipt.php', method: 'GET', params: { bill_number: billNumber },
            callback: function (o, ok, resp) {
                var d; try { d = Ext.decode(resp.responseText); } catch (e) { d = null; }
                if (!d || !d.success) { Ext.Msg.alert('Error', 'Could not load receipt.'); return; }
                var c = d.company || {}, b = d.bill || {}, items = d.items || [], app = d.app || {};
                var money = function (v) { return Ext.util.Format.number(v || 0, '0,000.00'); };
                var isUnpaid = (b.paymentStatus || '') !== 'paid';
                var balance = Math.max(0, (b.total || 0) - (b.total_paid || 0));
                // The QR encodes the hosted receipt URL (like Toast); the image
                // itself is generated locally by api/qr.php so it always prints.
                var qrTarget = app.receipt_url || (location.origin + location.pathname.replace(/[^/]*$/, '') + 'api/viewReceipt.php?bill=' + billNumber);
                var qrImg = 'api/qr.php?size=4&data=' + encodeURIComponent(qrTarget);
                var website = (app.website || '').replace(/^https?:\/\//, '');
                var rows = items.map(function (it) {
                    return '<tr><td>' + it.Description + '</td><td class="q">' + it.quantity + '</td>' +
                           '<td class="r">' + money(it.price) + '</td><td class="r">' + money(it.total) + '</td></tr>';
                }).join('');
                var html =
                    '<html><head><title>Receipt ' + billNumber + '</title><style>' +
                    '*{font-family:"Courier New",monospace;font-size:12px;color:#000}' +
                    'body{width:280px;margin:0 auto;padding:8px}' +
                    'h2{text-align:center;margin:2px 0;font-size:15px}' +
                    '.c{text-align:center;margin:1px 0}' +
                    '.dash{border-top:1px dashed #000;margin:7px 0}' +
                    '.scan{text-align:center;font-weight:bold;font-size:14px;margin:2px 0}' +
                    '.scansub{text-align:center;font-size:11px;margin-bottom:4px}' +
                    '.qr{text-align:center;margin:4px 0}' +
                    '.qr img{width:150px;height:150px}' +
                    '.meta{width:100%;font-size:11.5px}.meta td{padding:1px 0}.meta .r{text-align:right}' +
                    'table.items{width:100%;border-collapse:collapse;margin-top:4px}' +
                    'table.items td{padding:2px 0;vertical-align:top}.q{text-align:center;width:26px}.r{text-align:right;width:64px}' +
                    'table.items thead td{border-bottom:1px dashed #000;font-weight:bold}' +
                    '.tot div{display:flex;justify-content:space-between}.tot .g{font-weight:bold;font-size:14px}' +
                    '.f{text-align:center}' +
                    '.small{font-size:10.5px;text-align:center}' +
                    '</style></head><body>' +

                    // company header
                    '<h2>' + (c.CompanyName || app.company || 'Protech POS') + '</h2>' +
                    '<div class="c">' + (c.PhysicalAddress || '') + (c.Town ? ', ' + c.Town : '') + '</div>' +
                    (c.Address ? '<div class="c">' + c.Address + '</div>' : '') +
                    '<div class="c">Tel: ' + (c.Tel || '') + '</div>' +
                    (c.Email ? '<div class="c">' + c.Email + '</div>' : '') +
                    '<div class="dash"></div>' +

                    // QR block (Toast style)
                    '<div class="scan">' + (isUnpaid ? 'View order and pay' : 'View your receipt') + '</div>' +
                    '<div class="scansub">Scan with phone camera</div>' +
                    '<div class="qr"><img src="' + qrImg + '" alt="QR"></div>' +
                    '<div class="dash"></div>' +

                    // meta block
                    '<table class="meta">' +
                    '<tr><td>Served by: ' + (b.servedBy || '') + '</td><td class="r">' + (isUnpaid ? 'Order' : 'Receipt') + ' #' + (b.bill_number || billNumber) + '</td></tr>' +
                    '<tr><td>Point: ' + (b.point_sale || '') + '</td><td class="r">Shift #' + (b.shift_no || '—') + '</td></tr>' +
                    '<tr><td>Customer: ' + (b.customer_name || 'Walk-in') + '</td><td class="r">' + (b.date || '') + '</td></tr>' +
                    '</table>' +

                    // items
                    '<table class="items"><thead><tr><td>Item</td><td class="q">Qty</td><td class="r">Price</td><td class="r">Total</td></tr></thead>' +
                    '<tbody>' + rows + '</tbody></table>' +
                    '<div class="dash"></div>' +

                    // totals
                    '<div class="tot">' +
                    '<div><span>Subtotal</span><span>' + money(b.subtotal || b.total) + '</span></div>' +
                    ((b.tax || 0) > 0 ? '<div><span>VAT</span><span>' + money(b.tax) + '</span></div>' : '') +
                    '<div class="g"><span>TOTAL</span><span>KES ' + money(b.total) + '</span></div>' +
                    (isUnpaid
                        ? '<div><span>Paid so far</span><span>' + money(b.total_paid) + '</span></div>' +
                          '<div class="g"><span>BALANCE DUE</span><span>KES ' + money(balance) + '</span></div>'
                        : '<div><span>Paid (' + (b.payment_method || '') + ')</span><span>' + money(b.total_paid) + '</span></div>' +
                          '<div><span>Change</span><span>' + money(b.change_due) + '</span></div>') +
                    '</div>' +
                    '<div class="dash"></div>' +

                    // footer
                    '<div class="f">' + (c.Thank_note || 'Thank you!') + '<br>' + (c.Footer_text || '') + '</div>' +
                    '<div class="small" style="margin-top:6px">' + (website ? 'Order online!<br>' + website + '<br>' : '') +
                    (app.copyright || '') + '<br>Powered by ' + (app.company || 'Protech Concepts Limited') +
                    (app.tagline ? ' — ' + app.tagline : '') + '<br>' +
                    (app.address || '') + '<br>' +
                    (app.phone ? app.phone + ' &middot; ' : '') + (app.email || '') +
                    ' &middot; v' + (app.version || '1.0.0') + '</div>' +
                    '</body></html>';
                var w = window.open('', '_blank', 'width=320,height=640');
                if (!w) { Ext.Msg.alert('Popup blocked', 'Allow pop-ups to print receipts.'); return; }
                w.document.write(html); w.document.close();
                w.focus(); setTimeout(function () { w.print(); }, 400);
            }
        });
    },

    safeDecode: function (resp) {
        try { return Ext.decode(resp.responseText); } catch (e) { return null; }
    }
});
