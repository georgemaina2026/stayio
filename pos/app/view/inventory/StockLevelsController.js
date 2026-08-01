/** Controller for the Inventory / Stock Levels module. */
Ext.define('ProtechPos.view.inventory.StockLevelsController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.stocklevels',

    init: function () { this.getView().getStore().load(); },
    onRefresh: function () { this.getView().getStore().load(); },
    onClearSearch: function (f) { f.setValue(''); },

    onFilter: function (field, value) {
        var store = this.getView().getStore(),
            t = (value || '').toLowerCase();
        store.clearFilter(true);
        if (!t) { store.clearFilter(); return; }
        store.filterBy(function (rec) {
            return (rec.get('Item_Description') || '').toLowerCase().indexOf(t) > -1 ||
                   (rec.get('Store') || '').toLowerCase().indexOf(t) > -1 ||
                   (rec.get('PartCode') || '').toLowerCase().indexOf(t) > -1;
        });
    }
});
