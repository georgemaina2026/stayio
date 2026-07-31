/**
 * State for the whole POS shell.
 *
 * `subtotal` and `discountTotal` are pushed by the ViewController whenever the
 * ticket store changes — a formula cannot see individual record edits inside a
 * store, so deriving them reactively would silently miss quantity changes.
 * Everything downstream of them (tax, service charge, total) is a formula.
 */
Ext.define('Stayio.view.pos.POSViewModel', {
    extend: 'Ext.app.ViewModel',
    alias: 'viewmodel.pos',

    requires: [
        'Stayio.store.MenuItems',
        'Stayio.store.MenuCategories',
        'Stayio.store.TicketLines'
    ],

    data: {
        // Context
        selectedOutletId: null,
        selectedCategoryId: null,
        shift: null,
        cashier: null,

        // Current ticket
        order: null,
        tableNo: null,
        covers: null,

        // Pushed by POSViewController.syncTotals()
        subtotal: 0,
        discountTotal: 0,

        // Property rules — loaded from outlet config at startup
        taxRate: 16,
        serviceChargeRate: 0,
        serviceChargeApplies: false
    },

    stores: {
        menuCategories: {
            type: 'menucategories',
            filters: [{
                property: 'outlet_id',
                value: '{selectedOutletId}'
            }]
        },

        // Only the outlet filter is bound here. The category filter is applied
        // by POSViewController, because a bound filter with a null value would
        // match nothing — "no category chosen" has to mean "show everything".
        menuItems: {
            type: 'menuitems',
            filters: [{
                id: 'byOutlet',
                property: 'outlet_id',
                value: '{selectedOutletId}'
            }]
        },

        ticketLines: {
            type: 'ticketlines'
        }
    },

    formulas: {
        netAmount: function (get) {
            return get('subtotal') - get('discountTotal');
        },

        serviceCharge: function (get) {
            if (!get('serviceChargeApplies')) {
                return 0;
            }
            return get('netAmount') * (get('serviceChargeRate') / 100);
        },

        // VAT is charged on the net plus service charge.
        taxAmount: function (get) {
            return (get('netAmount') + get('serviceCharge')) * (get('taxRate') / 100);
        },

        total: function (get) {
            return get('netAmount') + get('serviceCharge') + get('taxAmount');
        },

        hasLines: function (get) {
            return get('subtotal') > 0;
        },

        canSend: function (get) {
            return get('hasLines') && !!get('selectedOutletId');
        },

        canPay: function (get) {
            return get('total') > 0;
        }
    }
});
