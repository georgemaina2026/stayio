Ext.define('Stayio.view.frontdesk.FolioPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'foliopanel',

    requires: ['Stayio.util.Formatters'],

    title: 'Guest Folio',
    layout: 'border',

    items: [{
        region: 'north',
        xtype: 'form',
        itemId: 'folioHeader',
        bodyPadding: 8,
        layout: 'column',
        defaults: { xtype: 'displayfield', columnWidth: 0.25, labelWidth: 90 },
        items: [
            { name: 'folio_no',    fieldLabel: 'Folio' },
            { name: 'guest_name',  fieldLabel: 'Guest' },
            { name: 'room_number', fieldLabel: 'Room' },
            { name: 'status',      fieldLabel: 'Status' }
        ]
    }, {
        region: 'center',
        xtype: 'grid',
        itemId: 'folioLines',
        store: {
            fields: ['line_id', 'posted_on', 'department', 'description', 'reference', 'debit', 'credit'],
            proxy: { type: 'ajax', url: 'api/folio/lines.php', reader: { type: 'json', rootProperty: 'data' } }
        },
        columns: [
            { text: 'Date',        dataIndex: 'posted_on',   width: 140, xtype: 'datecolumn', format: 'd/m/Y H:i' },
            { text: 'Department',  dataIndex: 'department',  width: 130 },
            { text: 'Description', dataIndex: 'description', flex: 1 },
            { text: 'Reference',   dataIndex: 'reference',   width: 130 },
            { text: 'Charge',      dataIndex: 'debit',  width: 120, align: 'right', renderer: Stayio.util.Formatters.money },
            { text: 'Payment',     dataIndex: 'credit', width: 120, align: 'right', renderer: Stayio.util.Formatters.money }
        ],
        tbar: [
            { text: 'Post Charge',  itemId: 'postCharge',  iconCls: 'x-fa fa-plus' },
            { text: 'Post Payment', itemId: 'postPayment', iconCls: 'x-fa fa-money-bill' },
            '-',
            { text: 'Split Folio',  itemId: 'splitFolio' },
            { text: 'Transfer',     itemId: 'transferLine' },
            '->',
            { text: 'Print Folio',  itemId: 'printFolio',  iconCls: 'x-fa fa-print' },
            { text: 'Check Out',    itemId: 'checkout',    iconCls: 'x-fa fa-sign-out-alt' }
        ]
    }, {
        region: 'south',
        xtype: 'container',
        itemId: 'folioTotals',
        padding: 8,
        layout: 'hbox',
        defaults: { xtype: 'displayfield', labelWidth: 80, flex: 1 },
        items: [
            { name: 'charges',  fieldLabel: 'Charges' },
            { name: 'tax',      fieldLabel: 'Tax' },
            { name: 'payments', fieldLabel: 'Payments' },
            { name: 'balance',  fieldLabel: 'Balance' }
        ]
    }]
});
