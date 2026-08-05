/**
 * Accounting — the property's books.
 *
 * Promoted out of the POS, where it only ever saw till sales. Everything here
 * reads folio_transactions, the one append-only ledger every module posts into:
 * room revenue from the night audit, F&B from both the POS and the restaurant,
 * minibar from housekeeping, laundry, conference. That is what makes a single
 * set of books possible rather than each module reporting its own numbers.
 */
Ext.define('Stayio.view.accounting.AccountingPanel', {
    extend: 'Ext.panel.Panel',
    xtype: 'accounting-panel',

    requires: [
        'Stayio.view.accounting.AccountingController',
        'Stayio.util.Formatters',
        'Ext.form.field.Date',
        'Ext.grid.Panel'
    ],

    controller: 'accounting',

    layout: 'border',

    initComponent: function () {
        this.dockedItems = [{
            xtype: 'toolbar',
            dock: 'top',
            items: [
                { xtype: 'component', cls: 'stayio-section-title', html: 'Accounting' },
                '->',
                { xtype: 'datefield', itemId: 'fromDate', fieldLabel: 'From',
                  labelWidth: 40, width: 175, format: 'Y-m-d' },
                { xtype: 'datefield', itemId: 'toDate', fieldLabel: 'To',
                  labelWidth: 24, width: 160, format: 'Y-m-d' },
                { text: 'Apply', cls: 'stayio-btn-primary', handler: 'onApplyRange' },
                '-',
                { text: 'This month', handler: 'onThisMonth' },
                { text: 'Today', handler: 'onToday' }
            ]
        }];

        this.items = [{
            region: 'north',
            xtype: 'container',
            itemId: 'acctSummary',
            padding: 12,
            html: '<span class="stayio-muted">Loading…</span>'
        }, {
            region: 'center',
            xtype: 'tabpanel',
            deferredRender: true,
            items: [
                this.buildDailyTab(),
                this.buildDepartmentTab(),
                this.buildLedgerTab(),
                this.buildProfitLossTab(),
                this.buildTrialBalanceTab(),
                this.buildJournalsTab()
            ]
        }];

        this.callParent(arguments);
    },

    /**
     * Profit and loss from the general ledger.
     *
     * Distinct from the department report above it: that shows what was charged
     * to guests, this shows what the business earned and spent. A pallet of
     * linen appears here and nowhere on a folio.
     */
    buildProfitLossTab: function () {
        return {
            title: 'Profit & Loss',
            xtype: 'container',
            itemId: 'plTab',
            scrollable: 'y',
            padding: 14,
            html: '<div class="stayio-muted">Loading…</div>'
        };
    },

    buildTrialBalanceTab: function () {
        return {
            title: 'Trial Balance',
            xtype: 'grid',
            itemId: 'tbGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'code', 'name', 'account_type', 'normal_balance',
                         'debit', 'credit', 'balance'],
                data: []
            },
            columns: [
                { text: 'Code', dataIndex: 'code', width: 90 },
                { text: 'Account', dataIndex: 'name', flex: 1, minWidth: 190 },
                { text: 'Type', dataIndex: 'account_type', width: 115, align: 'center',
                  renderer: 'renderAccountType' },
                { text: 'Debit', dataIndex: 'debit', width: 140, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Credit', dataIndex: 'credit', width: 140, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Balance', dataIndex: 'balance', width: 150, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderStrong' }
            ],
            tbar: [
                { text: 'Account ledger', iconCls: 'x-fa fa-list',
                  itemId: 'accountLedgerBtn', disabled: true, handler: 'onAccountLedger' },
                '->',
                { xtype: 'component', itemId: 'tbBalance', cls: 'stayio-muted', html: '' }
            ]
        };
    },

    buildJournalsTab: function () {
        return {
            title: 'Journals',
            xtype: 'grid',
            itemId: 'journalGrid',
            cls: 'stayio-grid-header',
            store: {
                fields: ['id', 'journal_number', 'journal_date', 'source', 'source_type',
                         'memo', 'total_debit', 'total_credit', 'line_count',
                         'posted_by_name', 'reverses_id', 'reverses_number'],
                data: []
            },
            viewConfig: {
                getRowClass: function (record) {
                    return record.get('reverses_id') ? 'stayio-row-reversed' : '';
                }
            },
            columns: [
                { text: 'Number', dataIndex: 'journal_number', width: 120 },
                { text: 'Date', dataIndex: 'journal_date', width: 110 },
                { text: 'Source', dataIndex: 'source', width: 120, align: 'center',
                  renderer: 'renderSource' },
                { text: 'Memo', dataIndex: 'memo', flex: 1, minWidth: 220,
                  renderer: Ext.String.htmlEncode },
                { text: 'Lines', dataIndex: 'line_count', width: 70, align: 'center' },
                { text: 'Amount', dataIndex: 'total_debit', width: 145, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'By', dataIndex: 'posted_by_name', width: 150 }
            ],
            tbar: [
                { text: 'New journal', iconCls: 'x-fa fa-plus', cls: 'stayio-btn-primary',
                  handler: 'onNewJournal' },
                { text: 'View', iconCls: 'x-fa fa-magnifying-glass',
                  itemId: 'viewJournalBtn', disabled: true, handler: 'onViewJournal' },
                { text: 'Reverse', iconCls: 'x-fa fa-rotate-left',
                  itemId: 'reverseJournalBtn', disabled: true, handler: 'onReverseJournal' },
                '-',
                { text: 'Post from folios', iconCls: 'x-fa fa-wand-magic-sparkles',
                  itemId: 'postDayBtn', handler: 'onPostDay',
                  tooltip: 'Bring the ledger up to date from folio activity. Safe to repeat.' },
                '->',
                { xtype: 'component', cls: 'stayio-muted',
                  html: 'Journals are never edited. A mistake is reversed.' }
            ]
        };
    },

    buildDailyTab: function () {
        return {
            title: 'Daily Summary',
            xtype: 'grid',
            itemId: 'dailyGrid',
            cls: 'stayio-grid-header',
            store: { fields: ['day', 'rooms', 'fb', 'tax', 'other', 'revenue', 'settled'], data: [] },
            columns: [
                { text: 'Date', dataIndex: 'day', width: 115 },
                { text: 'Rooms', dataIndex: 'rooms', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'F&B', dataIndex: 'fb', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Other', dataIndex: 'other', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Tax', dataIndex: 'tax', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Revenue', dataIndex: 'revenue', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderStrong' },
                { text: 'Settled', dataIndex: 'settled', flex: 1, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderSettled' }
            ]
        };
    },

    buildDepartmentTab: function () {
        return {
            title: 'By Department',
            xtype: 'grid',
            itemId: 'deptGrid',
            cls: 'stayio-grid-header',
            store: { fields: ['department_code', 'charges', 'credits', 'net', 'entries',
                              'is_settlement'], data: [] },
            columns: [
                { text: 'Department', dataIndex: 'department_code', flex: 1,
                  renderer: 'renderDepartment' },
                { text: 'Entries', dataIndex: 'entries', width: 90, align: 'center' },
                { text: 'Charges', dataIndex: 'charges', width: 150, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Credits', dataIndex: 'credits', width: 150, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderMoney' },
                { text: 'Net', dataIndex: 'net', width: 160, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderStrong' }
            ]
        };
    },

    buildLedgerTab: function () {
        return {
            title: 'Guest Ledger',
            xtype: 'grid',
            itemId: 'ledgerGrid',
            cls: 'stayio-grid-header',
            store: { fields: ['folio_id', 'folio_number', 'balance', 'status', 'reservation_code',
                              'reservation_status', 'check_out', 'guest_name', 'rooms',
                              'days_since_departure'], data: [] },
            viewConfig: {
                getRowClass: function (record) {
                    // A departed guest with a balance is a collection problem,
                    // not a bill in progress.
                    return record.get('reservation_status') &&
                        record.get('reservation_status') !== 'CHECKED_IN'
                        ? 'stayio-row-critical' : '';
                }
            },
            columns: [
                { text: 'Folio', dataIndex: 'folio_number', width: 130 },
                { text: 'Guest', dataIndex: 'guest_name', flex: 1, minWidth: 160 },
                { text: 'Room', dataIndex: 'rooms', width: 90 },
                { text: 'Reservation', dataIndex: 'reservation_code', width: 130 },
                { text: 'State', dataIndex: 'reservation_status', width: 125, align: 'center',
                  renderer: 'renderState' },
                { text: 'Departed', dataIndex: 'days_since_departure', width: 110, align: 'center',
                  renderer: 'renderAge' },
                { text: 'Balance', dataIndex: 'balance', width: 150, align: 'right',
                  tdCls: 'stayio-numeric', renderer: 'renderBalance' }
            ],
            tbar: [{
                xtype: 'component', cls: 'stayio-muted',
                html: 'Open folios carrying a balance. Rows in red have already departed.'
            }]
        };
    }
});
