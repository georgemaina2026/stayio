/**
 * One order line in the TicketList: qty, name (plus modifiers), amount.
 */
Ext.define('Stayio.view.pos.Components.TicketLineItem', {
    extend: 'Ext.dataview.component.DataItem',
    xtype: 'pos-ticketlineitem',

    requires: ['Stayio.util.Formatters'],

    cls: 'stayio-pos-line',

    layout: {
        type: 'hbox',
        align: 'stretch'
    },

    items: [
        { xtype: 'component', itemId: 'qty',  cls: 'stayio-pos-line-qty',  width: 44 },
        {
            xtype: 'container',
            flex: 1,
            layout: { type: 'vbox', align: 'stretch' },
            items: [
                { xtype: 'component', itemId: 'name',      cls: 'stayio-pos-line-name' },
                { xtype: 'component', itemId: 'modifiers', cls: 'stayio-pos-line-mods', hidden: true }
            ]
        },
        { xtype: 'component', itemId: 'amount', cls: 'stayio-pos-line-amount', width: 90 }
    ],

    updateRecord: function (record) {
        this.callParent(arguments);

        if (!record) {
            return;
        }

        var mods     = record.get('modifiers'),
            discount = record.get('discount');

        this.down('#qty').setHtml(record.get('qty'));
        this.down('#name').setHtml(record.get('name'));
        this.down('#amount').setHtml(Stayio.util.Formatters.money(record.get('amount')));

        this.down('#modifiers')
            .setHidden(Ext.isEmpty(mods))
            .setHtml(Ext.isArray(mods) ? mods.join(', ') : (mods || ''));

        // Sent lines are locked; discounted lines are highlighted for the audit.
        this.toggleCls('stayio-pos-line-sent', !!record.get('sent'));
        this.toggleCls('stayio-pos-line-discounted', !!discount);
    }
});
