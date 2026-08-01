/**
 * Protech POS — the till / point-of-sale screen.
 * Left: searchable product catalog as touch tiles. Right: the running bill
 * (cart) with quantity controls, totals, and a Pay button.
 */
Ext.define('ProtechPos.view.pos.Sale', {
    extend: 'Ext.panel.Panel',
    xtype: 'possale',

    requires: [
        'ProtechPos.view.pos.SaleController',
        'ProtechPos.view.pos.PinPad',
        'ProtechPos.store.PosProducts',
        'ProtechPos.store.Categories'
    ],
    controller: 'possale',

    layout: 'border',
    border: false,
    bodyCls: 'pos-shell',

    tbar: {
        cls: 'pos-shiftbar', height: 46,
        items: [
            { xtype: 'component', reference: 'shiftPill', cls: 'pos-shift-pill', html: 'No shift' },
            { xtype: 'component', reference: 'serverPill', cls: 'pos-server-pill', margin: '0 0 0 8', html: 'Locked' },
            '->',
            // shown while LOCKED (no active service person)
            { xtype: 'button', reference: 'btnStart', text: 'Start Session', iconCls: 'x-fa fa-unlock', cls: 'pos-btn-mini', hidden: true, handler: 'onStartSession' },
            { xtype: 'button', reference: 'btnResume', text: 'Resume Session', iconCls: 'x-fa fa-sync', cls: 'pos-btn-mini', margin: '0 0 0 6', hidden: true, handler: 'onResumeSession' },
            // shown while a session is ACTIVE
            { xtype: 'button', reference: 'btnLock', text: 'Lock', iconCls: 'x-fa fa-lock', cls: 'pos-btn-mini', hidden: true, handler: 'onLock' },
            { xtype: 'button', reference: 'btnEnd', text: 'End Session', cls: 'pos-btn-mini', margin: '0 0 0 6', hidden: true, handler: 'onCloseSession' },
            // always available (cashier)
            { xtype: 'button', text: 'Shift', iconCls: 'x-fa fa-cash-register', cls: 'pos-btn-mini', margin: '0 0 0 6', handler: 'onShiftMenu' }
        ]
    },

    items: [
        // ---------------- Catalog ----------------
        {
            xtype: 'panel',
            region: 'center',
            border: false,
            bodyCls: 'pos-shell',
            tbar: {
                cls: 'pos-catalog-bar',
                items: [
                    {
                        xtype: 'textfield',
                        reference: 'searchField',
                        flex: 1,
                        emptyText: 'Search or scan product…',
                        triggers: {
                            clear: { cls: 'x-form-clear-trigger', handler: 'onClearSearch' }
                        },
                        listeners: {
                            change: { fn: 'onSearch', buffer: 250 },
                            specialkey: 'onSearchEnter'   // hardware barcode/QR scanners type + Enter
                        }
                    },
                    {
                        xtype: 'combobox', reference: 'catFilter', emptyText: 'All categories', width: 180,
                        store: { type: 'categories' }, valueField: 'CatName', displayField: 'CatName',
                        queryMode: 'local', editable: false, clearable: true,
                        listeners: { change: 'onCatFilter' }
                    },
                    {
                        xtype: 'button', text: 'Scan', iconCls: 'x-fa fa-qrcode', cls: 'pos-btn-mini',
                        handler: 'onScanClick'
                    },
                    {
                        xtype: 'component',
                        reference: 'shiftInfo',
                        margin: '0 0 0 12',
                        style: 'color:#6B7280;font-size:12px;'
                    }
                ]
            },
            layout: 'fit',
            items: [{
                xtype: 'dataview',
                reference: 'catalog',
                scrollable: true,
                cls: 'pos-catalog',
                store: { type: 'posproducts' },
                itemSelector: 'div.pos-prod',
                emptyText: '<div style="padding:24px;color:#6B7280;">No products found.</div>',
                tpl: [
                    '<div class="pos-prod-grid">',
                    '<tpl for=".">',
                        '<div class="pos-prod">',
                            '<div class="pos-prod-top"><span class="pos-prod-emoji">{imageUrl}</span>' +
                                '<span class="pos-prod-stock">{quantity:number("0,0")}</span></div>',
                            '<div class="pos-prod-name">{item_description}</div>',
                            '<div class="pos-prod-meta">{unit_measure}</div>',
                            '<div class="pos-prod-price">KES {price:number("0,000")}</div>',
                        '</div>',
                    '</tpl>',
                    '</div>'
                ],
                listeners: { itemclick: 'onProductClick' }
            }]
        },
        // ---------------- Cart / bill ----------------
        {
            xtype: 'panel',
            region: 'east',
            width: 380,
            minWidth: 320,
            split: true,
            collapsible: false,
            cls: 'pos-cart',
            layout: 'border',
            title: false,
            header: false,
            items: [
                {
                    xtype: 'component',
                    region: 'north',
                    cls: 'pos-cart-head',
                    html: '<span>🧾 Current Bill</span>'
                },
                {
                    xtype: 'grid',
                    region: 'center',
                    reference: 'cartGrid',
                    border: false,
                    hideHeaders: false,
                    store: {
                        fields: [
                            'partcode', 'itemName',
                            { name: 'price', type: 'float' },
                            { name: 'quantity', type: 'float', defaultValue: 1 },
                            { name: 'total', type: 'float', calculate: function (d) { return (d.price || 0) * (d.quantity || 0); } }
                        ],
                        data: []
                    },
                    columns: [
                        { text: 'Item', dataIndex: 'itemName', flex: 1 },
                        {
                            xtype: 'widgetcolumn', text: 'Qty', width: 108, align: 'center',
                            widget: {
                                xtype: 'container', layout: 'hbox',
                                items: [
                                    { xtype: 'button', text: '−', width: 28, handler: 'onQtyMinus' },
                                    { xtype: 'component', width: 32, style: 'text-align:center;line-height:24px;' },
                                    { xtype: 'button', text: '+', width: 28, handler: 'onQtyPlus' }
                                ]
                            },
                            onWidgetAttach: 'onQtyWidgetAttach'
                        },
                        { text: 'Total', dataIndex: 'total', width: 90, align: 'right', renderer: function (v) { return Ext.util.Format.number(v, '0,000.00'); } },
                        {
                            xtype: 'actioncolumn', width: 40,
                            items: [{ iconCls: 'x-fa fa-trash', tooltip: 'Remove', handler: 'onRemoveItem' }]
                        }
                    ]
                },
                {
                    xtype: 'container',
                    region: 'south',
                    cls: 'pos-cart-foot',
                    padding: 14,
                    items: [
                        {
                            xtype: 'component', reference: 'totalDisplay', cls: 'pos-total-display',
                            html: '<div class="pos-total-row"><span>Total</span><span class="pos-total-amt">KES 0.00</span></div>'
                        },
                        {
                            xtype: 'container', layout: { type: 'hbox' }, margin: '12 0 0 0',
                            defaults: { flex: 1 },
                            items: [
                                { xtype: 'button', text: 'Clear', cls: 'pos-btn-ghost', margin: '0 4 0 0', handler: 'onClearCart' },
                                { xtype: 'button', text: 'ORDER', cls: 'pos-btn-order', margin: '0 4 0 4', handler: 'onSaveOrder' },
                                { xtype: 'button', text: 'PAY', cls: 'pos-btn-primary', margin: '0 0 0 4', handler: 'onPay' }
                            ]
                        }
                    ]
                }
            ]
        }
    ]
});
