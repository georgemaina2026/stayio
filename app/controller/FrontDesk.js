Ext.define('Stayio.controller.FrontDesk', {
    extend: 'Ext.app.Controller',

    stores: ['Reservations', 'AvailableRooms'],
    models: ['Reservation', 'Guest', 'Folio'],
    views: [
        'Stayio.view.frontdesk.ReservationWizard',
        'Stayio.view.frontdesk.CheckInWindow',
        'Stayio.view.frontdesk.FolioPanel'
    ],

    init: function () {
        this.control({
            'reservationwizard #next':   { click: 'onWizardNext' },
            'reservationwizard #back':   { click: 'onWizardBack' },
            'reservationwizard #finish': { click: 'onWizardFinish' },
            'reservationwizard #cancel': { click: 'onCloseWindow' },

            'checkinwindow #checkin': { click: 'onCheckIn' },
            'checkinwindow #cancel':  { click: 'onCloseWindow' },

            'foliopanel #postCharge':   { click: 'onPostCharge' },
            'foliopanel #postPayment':  { click: 'onPostPayment' },
            'foliopanel #splitFolio':   { click: 'onSplitFolio' },
            'foliopanel #transferLine': { click: 'onTransferLine' },
            'foliopanel #printFolio':   { click: 'onPrintFolio' },
            'foliopanel #checkout':     { click: 'onCheckOut' }
        });
    },

    // --- Reservation wizard -------------------------------------------------

    onWizardNext: function (btn) {
        var win    = btn.up('reservationwizard'),
            layout = win.getLayout(),
            step   = layout.getActiveItem();

        if (step.isXType('form') && !step.isValid()) {
            return;
        }

        // Leaving the stay step reloads availability for the chosen dates.
        if (step.getItemId() === 'stepStay') {
            this.loadAvailability(win, step.getForm().getValues());
        }

        layout.next();
        this.syncWizardButtons(win);
    },

    onWizardBack: function (btn) {
        var win = btn.up('reservationwizard');
        win.getLayout().prev();
        this.syncWizardButtons(win);
    },

    syncWizardButtons: function (win) {
        var items  = win.items,
            active = win.getLayout().getActiveItem(),
            idx    = items.indexOf(active),
            last   = items.getCount() - 1;

        win.down('#back').setDisabled(idx === 0);
        win.down('#next').setDisabled(idx === last);
        win.down('#finish').setDisabled(idx !== last);
    },

    loadAvailability: function (win, values) {
        win.down('#stepRoom').getStore().loadForStay(
            Ext.Date.parse(values.arrival, 'd/m/Y'),
            Ext.Date.parse(values.departure, 'd/m/Y'),
            values.room_type_id
        );
    },

    onWizardFinish: function () {
        // TODO: assemble Reservation + Guest and save
    },

    // --- Check in / out -----------------------------------------------------

    onCheckIn: function () {
        // TODO: assign room, open folio, post deposit, set status IN_HOUSE
    },

    onCheckOut: function () {
        // TODO: block if folio balance <> 0, then close folio and set VACANT_DIRTY
    },

    // --- Folio --------------------------------------------------------------

    onPostCharge:   function () { /* TODO */ },
    onPostPayment:  function () { /* TODO */ },
    onSplitFolio:   function () { /* TODO */ },
    onTransferLine: function () { /* TODO */ },
    onPrintFolio:   function () { /* TODO */ },

    onCloseWindow: function (btn) {
        btn.up('window').close();
    }
});
