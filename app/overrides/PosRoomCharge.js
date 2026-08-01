/**
 * Adds a ROOM CHARGE tab to the POS payment window.
 *
 * This is the join between the two halves of the system: a bar or restaurant
 * bill charged to an in-house guest's room rather than settled at the till.
 *
 * Written as an override rather than an edit to
 * ProtechPos.view.pos.SaleController because tools/sync-pos.sh replaces the POS
 * tree wholesale when re-syncing from upstream. Anything edited in place there
 * would be silently lost on the next sync; an override in Stayio's own tree
 * survives.
 *
 * Ordering, and why:
 *
 *   1. The POS bill is created first, through the untouched generateOrder path,
 *      which yields the receipt number.
 *   2. The folio charge is posted second, keyed on that receipt number.
 *
 * The two writes are in different databases and generateOrder manages its own
 * transaction, so they cannot be made atomic. Charging the folio first would
 * risk billing a guest for a sale that then failed to record. This way the
 * worst case is a recorded sale whose folio post failed — which is visible, and
 * which the cashier is told about and can retry. The retry is safe because
 * POST /api/folios/{id}/charges treats `reference` as an idempotency key and
 * returns the original transaction instead of charging twice.
 */
Ext.define('Stayio.overrides.PosRoomCharge', {
    override: 'ProtechPos.view.pos.SaleController',

    /**
     * Append the Room Charge tab after the POS has built its payment window.
     */
    openPaymentWindow: function (total) {
        var me = this,
            win;

        me.callParent(arguments);

        // callParent creates and shows the window synchronously, so the newest
        // visible pos-pay-win is the one just opened.
        win = Ext.ComponentQuery.query('window[cls~=pos-pay-win]').pop();

        if (!win) {
            return;
        }

        var tabs = win.down('tabpanel');

        if (!tabs) {
            return;
        }

        tabs.add(me.buildRoomChargeTab(win, total));
    },

    /**
     * @private
     */
    buildRoomChargeTab: function (win, total) {
        var me = this;

        return {
            title: '🏨 Room',
            bodyPadding: 18,
            layout: { type: 'vbox', align: 'stretch' },
            items: [{
                xtype: 'component',
                html: '<div class="pos-pay-total">Charge to room<br><b>KES '
                    + Ext.util.Format.number(total, '0,000.00') + '</b></div>'
            }, {
                xtype: 'combobox',
                reference: 'roomFolio',
                fieldLabel: 'In-house guest',
                labelAlign: 'top',
                cls: 'pos-field',
                emptyText: 'Search room number or guest name…',
                displayField: 'label',
                valueField: 'folio_id',
                queryMode: 'local',
                anyMatch: true,
                forceSelection: true,
                minChars: 0,
                triggerAction: 'all',
                store: {
                    fields: ['folio_id', 'label', 'room_number', 'guest_name', 'balance', 'folio_number'],
                    data: []
                },
                listConfig: {
                    itemTpl: '<div class="pos-room-opt"><b>{room_number}</b> &middot; {guest_name}'
                        + '<span class="pos-room-bal">Balance KES {balance:number("0,000.00")}</span></div>'
                },
                listeners: {
                    select: function (combo, record) {
                        win.lookup('roomInfo').setHtml(
                            'Folio <b>' + Ext.String.htmlEncode(record.get('folio_number')) + '</b>'
                            + ' &middot; current balance KES '
                            + Ext.util.Format.number(record.get('balance') || 0, '0,000.00')
                        );
                    }
                }
            }, {
                xtype: 'component',
                reference: 'roomInfo',
                margin: '4 0 0 0',
                html: '<span class="pos-muted">Loading in-house guests…</span>'
            }, {
                xtype: 'button',
                text: 'CHARGE TO ROOM',
                cls: 'pos-btn-primary',
                margin: '14 0 0 0',
                handler: function () {
                    var combo = win.lookup('roomFolio'),
                        record = combo.getSelection();

                    if (!record) {
                        Ext.toast({ html: 'Choose the guest to charge.', align: 't' });
                        return;
                    }

                    win.close();
                    me.chargeToRoom(total, record);
                }
            }],

            listeners: {
                activate: function () {
                    me.loadInHouseGuests(win);
                }
            }
        };
    },

    /**
     * Fetch guests in house from Stayio. Uses Stayio's API and JWT, not the POS
     * backend — the hotel side owns this data, and posting through its API
     * means the charge is validated, audited and attributed to the signed-in
     * user rather than written behind its back.
     * @private
     */
    loadInHouseGuests: function (win) {
        var combo = win.lookup('roomFolio'),
            info = win.lookup('roomInfo');

        if (!combo || combo._loaded) {
            return;
        }

        combo._loaded = true;

        Stayio.util.Api.get('/folios/in-house').then(function (rows) {
            var data = Ext.Array.map(rows || [], function (row) {
                return Ext.apply({
                    label: row.room_number + ' · ' + row.guest_name
                }, row);
            });

            combo.getStore().loadData(data);

            info.setHtml(data.length
                ? '<span class="pos-muted">' + data.length + ' guest'
                    + (data.length === 1 ? '' : 's') + ' in house</span>'
                : '<span class="pos-muted">No guests are currently in house.</span>');
        }, function (message) {
            combo._loaded = false;
            info.setHtml('<span class="pos-error">' + Ext.String.htmlEncode(message) + '</span>');
        });
    },

    /**
     * Create the bill, then post the folio charge keyed on its receipt number.
     * @private
     */
    chargeToRoom: function (total, folioRecord) {
        var me = this;

        // finalizeSale settles the POS side. ROOM_CHARGE is recorded as the
        // method and the guest's room travels with the bill, so the POS
        // reports and the hotel's folio agree on what happened.
        me._pendingRoomCharge = {
            folioId: folioRecord.get('folio_id'),
            roomNumber: folioRecord.get('room_number'),
            guestName: folioRecord.get('guest_name'),
            amount: total
        };

        me.finalizeSale(total, {
            method: 'Room Charge',
            cashPaid: 0,
            mpesaPaid: 0,
            visaPaid: 0,
            change: 0,
            paymentStatus: 'paid',
            customerName: folioRecord.get('guest_name'),
            payRef: 'ROOM ' + folioRecord.get('room_number')
        });
    },

    /**
     * finalizeSale reaches showSaleComplete once the bill exists and the
     * receipt number is known. That is the point at which the folio can be
     * charged with a stable idempotency key.
     */
    showSaleComplete: function (receiptNo, change, payment) {
        var me = this,
            pending = me._pendingRoomCharge;

        me._pendingRoomCharge = null;

        if (!pending) {
            me.callParent(arguments);
            return;
        }

        me.postFolioCharge(pending, receiptNo, function () {
            me.callParent([receiptNo, change, payment]);
        });
    },

    /**
     * @private
     */
    postFolioCharge: function (pending, receiptNo, done) {
        var me = this,
            view = me.getView(),
            reference = 'POS-' + receiptNo;

        view.mask('Charging room ' + pending.roomNumber + '…');

        Stayio.util.Api.post('/folios/' + pending.folioId + '/charges', {
            department_code: 'F&B',
            description: 'Bar & Restaurant - receipt ' + receiptNo,
            amount: pending.amount,
            reference: reference
        }).then(function (result) {
            view.unmask();

            Ext.toast({
                html: 'Charged to room ' + pending.roomNumber
                    + (result && result.duplicate ? ' (already posted)' : ''),
                align: 't',
                timeout: 3000
            });

            done();
        }, function (message) {
            view.unmask();

            // The sale is recorded but the guest's folio is not charged. Say so
            // plainly — silently continuing here would lose the revenue.
            Ext.Msg.show({
                title: 'Room not charged',
                message: 'Receipt ' + receiptNo + ' was saved, but charging room '
                    + Ext.String.htmlEncode(pending.roomNumber) + ' failed:<br><br><i>'
                    + Ext.String.htmlEncode(message) + '</i><br><br>'
                    + 'Retry is safe — it will not charge the guest twice.',
                buttons: Ext.Msg.YESNO,
                buttonText: { yes: 'Retry charge', no: 'Leave it' },
                icon: Ext.Msg.WARNING,
                fn: function (choice) {
                    if (choice === 'yes') {
                        me.postFolioCharge(pending, receiptNo, done);
                    } else {
                        done();
                    }
                }
            });
        });
    }
});
