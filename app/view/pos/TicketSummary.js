/**
 * Totals block. Values are pushed by the POS controller after every line change
 * rather than bound to a store aggregate — service charge and tax are
 * server-derived rules, not simple sums.
 */
Ext.define('Stayio.view.pos.TicketSummary', {
    extend: 'Ext.Container',
    xtype: 'pos-ticketsummary',
    
    height: 140,
    cls: 'ticket-summary',
    
    // ViewModel formulas for reactive updates
    bind: {
        html: '<div class="summary-row">' +
              '   <span>Subtotal</span><span>${subtotal:number("0.00")}</span>' +
              '</div>' +
              '<div class="summary-row">' +
              '   <span>Tax ({taxRate}%)</span><span>${taxAmount:number("0.00")}</span>' +
              '</div>' +
              '<div class="summary-row total">' +
              '   <span>TOTAL</span><span>${total:number("0.00")}</span>' +
              '</div>'
    }
});