/**
 * Lines on the ticket currently being built. Memory-backed: the POS controller
 * posts the whole ticket on Send / Pay rather than syncing line by line.
 */
Ext.define('Stayio.store.TicketLines', {
    extend: 'Ext.data.Store',
    alias: 'store.ticketlines',

    model: 'Stayio.model.TicketLine',

    proxy: { type: 'memory' },

    /**
     * Add an item, or bump the quantity if an identical unsent line is already
     * on the ticket. Lines with instructions or modifiers are never merged —
     * the kitchen needs them as separate dockets.
     *
     * @param {Stayio.model.MenuItem} menuItem
     * @param {Number} [quantity=1]
     * @return {Stayio.model.TicketLine}
     */
    addMenuItem: function (menuItem, quantity) {
        var qty = quantity || 1,
            existing = this.findBy(function (line) {
                return line.get('menu_item_id') === menuItem.get('menu_item_id') &&
                       !line.get('sent') &&
                       !line.get('voided') &&
                       Ext.isEmpty(line.get('special_instructions')) &&
                       Ext.isEmpty(line.get('modifiers'));
            });

        if (existing !== -1) {
            var line = this.getAt(existing);
            line.set('quantity', line.get('quantity') + qty);
            return line;
        }

        return this.add({
            menu_item_id: menuItem.get('menu_item_id'),
            menu_item_name: menuItem.get('name'),
            quantity: qty,
            unit_price: menuItem.get('price'),
            kitchen_printer: menuItem.get('kitchen_printer')
        })[0];
    },

    /**
     * @return {Number} Sum of live (non-voided) lines.
     */
    getSubtotal: function () {
        var total = 0;

        this.each(function (line) {
            if (!line.get('voided')) {
                total += line.get('line_total');
            }
        });

        return total;
    },

    /**
     * @return {Boolean} True when there is at least one line not yet sent.
     */
    hasUnsentLines: function () {
        return this.findBy(function (line) {
            return !line.get('sent') && !line.get('voided');
        }) !== -1;
    }
});
