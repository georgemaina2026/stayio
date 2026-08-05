/**
 * Credit customers — the city ledger.
 *
 * Corporates, travel agents, NGOs and event clients who are invoiced rather than
 * settling at the desk. Moved out of the POS because a company booking twenty
 * room-nights is not a till transaction.
 *
 * Distinct from guests on purpose: a guest is the person in the room, a customer
 * is the organisation that pays, and the same stay routinely involves both.
 */
Ext.define('Stayio.view.customers.CustomersPanel', {
    extend: 'Ext.tab.Panel',
    xtype: 'customers-panel',

    requires: [
        'Stayio.view.customers.CustomersController',
        'Stayio.util.Formatters',
        'Ext.grid.Panel'
    ],

    controller: 'customers',

    deferredRender: true,

    initComponent: function () {
        this.items = [this.buildAccountsTab(), this.buildAgingTab()];

        this.callParent(arguments);
    },

    buildAccountsTab: function () {
        return {
            title: 'Accounts',
            xtype: 'panel',
            layout: 'border',
            items: [{
                region: 'center',
                xtype: 'grid',
                itemId: 'customerGrid',
                cls: 'stayio-grid-header',
                store: {
                    fields: ['id', 'code', 'name', 'customer_type', 'contact_person',
                             'email', 'phone', 'kra_pin', 'credit_limit',
                             'payment_terms_days', 'rate_plan_code', 'discount_percent',
                             'is_active', 'balance', 'overdue', 'credit_available'],
                    data: []
                },
                viewConfig: {
                    stripeRows: true,
                    getRowClass: function (record) {
                        if (parseFloat(record.get('overdue')) > 0) {
                            return 'stayio-row-critical';
                        }

                        // At or over the agreed limit.
                        if (parseFloat(record.get('credit_available')) <= 0
                            && parseFloat(record.get('credit_limit')) > 0) {
                            return 'stayio-row-warning';
                        }

                        return Number(record.get('is_active')) ? '' : 'stayio-row-reversed';
                    }
                },
                columns: [
                    { text: 'Code', dataIndex: 'code', width: 110 },
                    { text: 'Account', dataIndex: 'name', flex: 1, minWidth: 200 },
                    { text: 'Type', dataIndex: 'customer_type', width: 130, align: 'center',
                      renderer: 'renderType' },
                    { text: 'Contact', dataIndex: 'contact_person', width: 150 },
                    { text: 'Terms', dataIndex: 'payment_terms_days', width: 80, align: 'center',
                      renderer: 'renderTerms' },
                    { text: 'Discount', dataIndex: 'discount_percent', width: 90, align: 'center',
                      renderer: 'renderDiscount' },
                    { text: 'Limit', dataIndex: 'credit_limit', width: 130, align: 'right',
                      tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                    { text: 'Balance', dataIndex: 'balance', width: 140, align: 'right',
                      tdCls: 'stayio-numeric', renderer: 'renderBalance' },
                    { text: 'Available', dataIndex: 'credit_available', width: 140, align: 'right',
                      tdCls: 'stayio-numeric', renderer: 'renderAvailable' }
                ],
                tbar: [
                    { text: 'New account', iconCls: 'x-fa fa-building-user',
                      cls: 'stayio-btn-primary', handler: 'onNewCustomer' },
                    { text: 'Edit', iconCls: 'x-fa fa-pen',
                      itemId: 'editBtn', disabled: true, handler: 'onEditCustomer' },
                    '-',
                    { text: 'Raise invoice', iconCls: 'x-fa fa-file-invoice',
                      itemId: 'invoiceBtn', disabled: true, handler: 'onInvoice' },
                    { text: 'Receive payment', iconCls: 'x-fa fa-money-bill',
                      itemId: 'paymentBtn', disabled: true, handler: 'onPayment' },
                    '-',
                    { text: 'Bill a folio', iconCls: 'x-fa fa-right-left',
                      itemId: 'transferBtn', disabled: true, handler: 'onTransferFolio',
                      tooltip: 'Move an in-house guest\'s bill onto this account' },
                    '->',
                    { xtype: 'textfield', itemId: 'searchField', width: 190,
                      emptyText: 'Search accounts…',
                      listeners: { change: { fn: 'onSearchChange', buffer: 300 } } },
                    { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefresh' }
                ],
                bbar: [{ xtype: 'tbtext', itemId: 'customerSummary', html: '&nbsp;' }]
            }, {
                region: 'east',
                xtype: 'panel',
                itemId: 'statementPanel',
                title: 'Statement',
                width: 430,
                split: true,
                collapsible: true,
                scrollable: 'y',
                bodyPadding: 12,
                html: '<div class="stayio-muted">Select an account.</div>'
            }]
        };
    },

    buildAgingTab: function () {
        return {
            title: 'Aged Receivables',
            xtype: 'grid',
            itemId: 'agingGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'code', 'name', 'customer_type', 'payment_terms_days',
                         'balance', 'current_due', 'days_1_30', 'days_31_60', 'days_60_plus'],
                data: []
            },
            viewConfig: {
                getRowClass: function (record) {
                    return parseFloat(record.get('days_60_plus')) > 0
                        ? 'stayio-row-critical' : '';
                }
            },
            columns: [
                { text: 'Account', dataIndex: 'name', flex: 1, minWidth: 200 },
                { text: 'Type', dataIndex: 'customer_type', width: 125, align: 'center',
                  renderer: 'renderType' },
                { text: 'Not yet due', dataIndex: 'current_due', width: 135, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: '1–30 days', dataIndex: 'days_1_30', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderAging' },
                { text: '31–60 days', dataIndex: 'days_31_60', width: 130, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderAging' },
                { text: 'Over 60 days', dataIndex: 'days_60_plus', width: 140, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderAgingBad' },
                { text: 'Total owed', dataIndex: 'balance', width: 145, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderStrong' }
            ],
            tbar: [
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'Aged from each invoice\'s due date, which follows the account\'s terms.' },
                '->',
                { iconCls: 'x-fa fa-sync', tooltip: 'Refresh', handler: 'onRefreshAging' }
            ],
            bbar: [{ xtype: 'tbtext', itemId: 'agingSummary', html: '&nbsp;' }]
        };
    }
});
