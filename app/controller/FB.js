/**
 * F&B controller.
 *
 * The design diagram labels this file "F&B.js". An ampersand cannot appear in an
 * Ext class name, and Ext's loader maps class name to file path one-for-one, so
 * the file is named FB.js to keep Stayio.controller.FB resolvable.
 */
Ext.define('Stayio.controller.FB', {
    extend: 'Ext.app.Controller',

    models: ['MenuItem', 'FBOrder'],
    views: [
        'Stayio.view.fb.POSInterface',
        'Stayio.view.fb.KDSPanel'
    ],

    // Order currently being built in the POS
    currentOrder: null,

    init: function () {
        this.control({
            'posinterface #categories':  { toggle: 'onCategoryToggle' },
            'posinterface #menuItems':   { itemclick: 'onMenuItemClick' },
            'posinterface #orderLines':  { selectionchange: 'onOrderLineSelect' },
            'posinterface #voidLine':    { click: 'onVoidLine' },
            'posinterface #sendOrder':   { click: 'onSendOrder' },
            'posinterface #roomCharge':  { click: 'onRoomCharge' },
            'posinterface #settle':      { click: 'onSettle' },

            'kdspanel': {
                afterrender: 'onKdsRender',
                beforedestroy: 'onKdsDestroy'
            },
            'kdspanel #toggleAutoRefresh': { toggle: 'onToggleAutoRefresh' },
            'kdspanel #stationFilter':     { change: 'onStationFilterChange' }
        });
    },

    // --- POS ----------------------------------------------------------------

    onCategoryToggle: function (segmented, btn, pressed) {
        if (!pressed) {
            return;
        }

        var store = segmented.up('posinterface').down('#menuItems').getStore();
        store.clearFilter(true);
        store.filter('category_id', btn.categoryId);
    },

    onMenuItemClick: function (view, record) {
        var grid  = view.up('posinterface').down('#orderLines'),
            store = grid.getStore(),
            line  = store.findRecord('menu_item_id', record.get('menu_item_id'));

        if (line) {
            line.set('qty', line.get('qty') + 1);
        } else {
            store.add({
                menu_item_id: record.get('menu_item_id'),
                name: record.get('name'),
                qty: 1,
                price: record.get('price')
            });
        }

        this.recalcOrder(grid);
    },

    recalcOrder: function (grid) {
        var total = 0;

        grid.getStore().each(function (line) {
            var amount = line.get('qty') * line.get('price');
            line.set('amount', amount);
            total += amount;
        });

        grid.down('#orderTotal').setValue(Ext.util.Format.number(total, '0,000.00'));
    },

    onOrderLineSelect: function (sm, records) {
        sm.view.up('posinterface').down('#voidLine').setDisabled(!records.length);
    },

    onVoidLine:   function () { /* TODO: void with reason + audit trail */ },
    onSendOrder:  function () { /* TODO: POST lines to kitchen, mark SENT */ },
    onRoomCharge: function () { /* TODO: pick in-house folio, post charge */ },
    onSettle:     function () { /* TODO: tender window — cash/card/mpesa */ },

    // --- KDS ----------------------------------------------------------------

    onKdsRender: function (panel) {
        this.kdsTask = Ext.TaskManager.start({
            run: function () {
                panel.down('#tickets').getStore().reload();
            },
            interval: panel.getRefreshInterval()
        });
    },

    onKdsDestroy: function () {
        if (this.kdsTask) {
            Ext.TaskManager.stop(this.kdsTask);
            this.kdsTask = null;
        }
    },

    onToggleAutoRefresh: function (btn, pressed) {
        var panel = btn.up('kdspanel');

        if (pressed) {
            this.onKdsRender(panel);
        } else {
            this.onKdsDestroy();
        }
    },

    onStationFilterChange: function (combo, value) {
        var store = combo.up('kdspanel').down('#tickets').getStore();

        store.clearFilter(true);
        if (!Ext.isEmpty(value)) {
            store.filter('station', value);
        }
    }
});
