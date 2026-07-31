/**
 * Behaviour for the POS shell. Owns every string handler referenced by the
 * views in this package.
 */
Ext.define('Stayio.view.pos.POSViewController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.pos',

    requires: [
        'Stayio.view.pos.Modals.QuantityPad',
        'Stayio.view.pos.Modals.PaymentModal',
        'Stayio.view.pos.Modals.RoomLookupModal',
        'Stayio.view.pos.Modals.DiscountModal'
    ],

    control: {
        'pos-topbar #outletSelect': { change: 'onOutletChange' },
        'pos-topbar #closeShift':   { click: 'onCloseShift' },
        'pos-topbar #openOrders':   { tap: 'onOpenOrders' },

        'pos-actionbar #holdOrder':  { tap: 'onHoldOrder' },
        'pos-actionbar #discount':   { tap: 'onOrderDiscount' },
        'pos-actionbar #voidOrder':  { tap: 'onVoidOrder' },
        'pos-actionbar #sendOrder':  { tap: 'onSendOrder' },
        'pos-actionbar #roomCharge': { tap: 'onRoomCharge' },
        'pos-actionbar #payOrder':   { tap: 'onPayOrder' }
    },

    init: function () {
        var lines = this.getViewModel().getStore('ticketLines');

        // Any shape of change to the ticket re-derives the totals.
        lines.on({
            scope: this,
            datachanged: 'syncTotals',
            update: 'syncTotals'
        });
    },

    // --- Totals -------------------------------------------------------------

    /**
     * Push store-derived amounts into the ViewModel. Everything else in the
     * summary is a formula hanging off these two values.
     */
    syncTotals: function () {
        var vm = this.getViewModel(),
            lines = vm.getStore('ticketLines'),
            discount = 0;

        lines.each(function (line) {
            if (!line.get('voided')) {
                discount += line.get('discount') || 0;
            }
        });

        vm.set({
            subtotal: lines.getSubtotal() + discount,
            discountTotal: discount
        });
    },

    // --- Menu browsing ------------------------------------------------------

    onOutletChange: function (field, value) {
        var vm = this.getViewModel();

        vm.set('selectedOutletId', value);
        vm.set('selectedCategoryId', null);
        this.applyCategoryFilter(null);
    },

    onCategorySelect: function (list, record) {
        var categoryId = record.get('category_id');

        this.getViewModel().set('selectedCategoryId', categoryId);
        this.applyCategoryFilter(categoryId);
    },

    /**
     * @param {Number} categoryId Null clears the filter and shows the full menu.
     */
    applyCategoryFilter: function (categoryId) {
        var store = this.getViewModel().getStore('menuItems');

        store.removeFilter('byCategory');

        if (categoryId) {
            store.addFilter({
                id: 'byCategory',
                property: 'category_id',
                value: categoryId
            });
        }
    },

    /**
     * Single tap adds one of the item.
     */
    onMenuItemTap: function (dataview, index, target, record) {
        if (!this.assertAvailable(record)) {
            return;
        }

        this.getViewModel().getStore('ticketLines').addMenuItem(record, 1);
    },

    /**
     * Double tap adds the item then opens the quantity pad on that line.
     */
    onMenuItemDoubleTap: function (dataview, index, target, record) {
        if (!this.assertAvailable(record)) {
            return;
        }

        var line = this.getViewModel().getStore('ticketLines').addMenuItem(record, 1);
        this.showQuantityPad(line);
    },

    /**
     * Long press shows item detail — allergens, recipe notes, 86 toggle.
     */
    onMenuItemLongPress: function (dataview, index, target, record) {
        Ext.toast(record.get('name') + ' — ' +
                  (record.get('is_available') ? 'available' : 'sold out'));
        // TODO: replace with an item-detail sheet once the content is specced
    },

    assertAvailable: function (record) {
        if (record.get('is_available') === false) {
            Ext.toast(record.get('name') + ' is sold out');
            return false;
        }
        return true;
    },

    // --- Ticket lines -------------------------------------------------------

    onTicketLineTap: function (list, index, target, record) {
        this.showQuantityPad(record);
    },

    onEditLine: function (list, info) {
        this.showQuantityPad(info.record);
    },

    onVoidLine: function (list, info) {
        var record = info.record;

        // A line the kitchen has already seen cannot just disappear.
        if (record.get('sent')) {
            this.confirmSupervisor('Void a sent item?', function () {
                record.set('voided', true);
            });
            return;
        }

        this.getViewModel().getStore('ticketLines').remove(record);
    },

    showQuantityPad: function (line) {
        var pad = this.quantityPad;

        if (!pad) {
            pad = this.quantityPad = Ext.create('Stayio.view.pos.Modals.QuantityPad', {
                ownerCmp: this.getView(),
                listeners: {
                    scope: this,
                    quantityset: 'onQuantitySet'
                }
            });
        }

        pad.setLine(line);
        pad.show();
    },

    onQuantitySet: function (pad, line, quantity) {
        if (quantity <= 0) {
            this.getViewModel().getStore('ticketLines').remove(line);
        } else {
            line.set('quantity', quantity);
        }

        pad.hide();
    },

    // --- Action bar ---------------------------------------------------------

    onHoldOrder: function () {
        // TODO: persist the ticket as HELD and clear the screen
    },

    onOrderDiscount: function () {
        this.showDiscount('ORDER', null, this.getViewModel().get('netAmount'));
    },

    showDiscount: function (scope, line, baseAmount) {
        Ext.create('Stayio.view.pos.Modals.DiscountModal', {
            ownerCmp: this.getView(),
            scope: scope,
            line: line,
            baseAmount: baseAmount,
            listeners: {
                scope: this,
                discountapplied: 'onDiscountApplied'
            }
        }).show();
    },

    onDiscountApplied: function (modal, discount) {
        // TODO: apply to the line or spread across the ticket, then syncTotals()
        modal.close();
    },

    onVoidOrder: function () {
        var lines = this.getViewModel().getStore('ticketLines');

        this.confirmSupervisor('Void the entire ticket?', function () {
            lines.removeAll();
        });
    },

    onSendOrder: function () {
        var lines = this.getViewModel().getStore('ticketLines');

        if (!lines.hasUnsentLines()) {
            Ext.toast('Nothing new to send');
            return;
        }

        // TODO: POST unsent lines to api/fb/send.php, then mark them sent
    },

    onRoomCharge: function () {
        Ext.create('Stayio.view.pos.Modals.RoomLookupModal', {
            ownerCmp: this.getView(),
            amount: this.getViewModel().get('total'),
            listeners: {
                scope: this,
                roomselected: 'onRoomSelected'
            }
        }).show();
    },

    onRoomSelected: function (modal, folio) {
        // TODO: post the ticket total to the folio, then close the ticket
        modal.close();
    },

    onPayOrder: function () {
        Ext.create('Stayio.view.pos.Modals.PaymentModal', {
            ownerCmp: this.getView(),
            amountDue: this.getViewModel().get('total'),
            listeners: {
                scope: this,
                paymentcomplete: 'onPaymentComplete'
            }
        }).show();
    },

    onPaymentComplete: function (modal, tenders) {
        // TODO: settle the order, print the receipt, clear the ticket
        modal.close();
    },

    // --- Shift / misc -------------------------------------------------------

    onOpenOrders: function () {
        // TODO: sheet listing HELD and SENT orders for this outlet
    },

    onCloseShift: function () {
        // TODO: Z report + cash declaration
    },

    /**
     * Gate a destructive action behind a supervisor PIN.
     * @param {String} message
     * @param {Function} onApproved
     */
    confirmSupervisor: function (message, onApproved) {
        Ext.Msg.prompt('Supervisor Approval', message + '\nEnter supervisor PIN:',
            function (btn, pin) {
                if (btn !== 'ok' || !pin) {
                    return;
                }

                Ext.Ajax.request({
                    url: 'api/fb/supervisor.php',
                    method: 'POST',
                    params: { pin: pin },
                    success: function (response) {
                        var result = Ext.decode(response.responseText, true);

                        if (result && result.success) {
                            onApproved();
                        } else {
                            Ext.toast('Approval refused');
                        }
                    },
                    failure: function () {
                        Ext.toast('Could not verify supervisor PIN');
                    }
                });
            }, this, false, '', { inputType: 'password' });
    }
});
