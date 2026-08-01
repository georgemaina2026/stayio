/**
 * Protech POS — main shell / module launcher.
 * A colorful top bar plus large touch tiles for each module. Tiles are
 * data-driven so modules can be added as later phases land.
 */
Ext.define('ProtechPos.view.Main', {
    extend: 'Ext.container.Container',
    xtype: 'posmain-shell',

    requires: [
        'ProtechPos.view.MainController',
        'ProtechPos.view.pos.Sale',
        'ProtechPos.view.products.Catalog',
        'ProtechPos.view.inventory.Inventory',
        'ProtechPos.view.purchases.PurchaseOrders',
        'ProtechPos.view.suppliers.Suppliers',
        'ProtechPos.view.cashbook.Cashbook',
        'ProtechPos.view.accounting.Accounting',
        'ProtechPos.view.reports.Reports',
        'ProtechPos.view.admin.Admin',
        'ProtechPos.view.orders.Orders',
        'ProtechPos.view.customers.Customers',
        'ProtechPos.view.dashboard.Home'
    ],
    controller: 'posmain-shell',

    cls: 'pos-shell',
    layout: 'border',

    items: [
        {
            xtype: 'toolbar',
            region: 'north',
            cls: 'pos-topbar',
            height: 62,
            padding: '0 16',
            items: [
                {
                    xtype: 'button',
                    reference: 'homeBtn',
                    text: 'Menu',
                    iconCls: 'x-fa fa-th-large',
                    cls: 'pos-btn-top',
                    hidden: true,
                    handler: 'onHome'
                },
                { xtype: 'component', html: '<span class="pos-topbar-title">🛒 Protech POS</span>' },
                '->',
                {
                    xtype: 'component',
                    reference: 'userLabel',
                    style: 'color:#fff;font-weight:600;margin-right:14px;'
                },
                {
                    xtype: 'button',
                    text: 'Logout',
                    iconCls: 'x-fa fa-sign-out-alt',
                    cls: 'pos-btn-logout',
                    handler: 'onLogout'
                }
            ]
        },
        {
            xtype: 'container',
            region: 'center',
            reference: 'moduleArea',
            layout: 'card',
            activeItem: 0,
            items: [
                {
                xtype: 'panel',
                border: false,
                bodyCls: 'pos-shell',
                scrollable: true,
                layout: 'fit',
                items: [
                {
                    xtype: 'dataview',
                    reference: 'moduleTiles',
                    cls: 'pos-tiles',
                    itemSelector: 'div.pos-tile',
                    store: {
                        fields: ['key', 'label', 'desc', 'icon', 'cls'],
                        data: [
                            { key: 'home',       label: 'Home',           desc: 'Business overview',      icon: '🏠', cls: 'pos-tile-home' },
                            { key: 'sales',      label: 'Point of Sale',  desc: 'Take orders & payments', icon: '🧾', cls: 'pos-tile-sales' },
                            { key: 'orders',     label: 'Orders',         desc: 'Pay-later & receipts',   icon: '📋', cls: 'pos-tile-orders' },
                            { key: 'customers',  label: 'Customers',      desc: 'Credit customers',       icon: '🤝', cls: 'pos-tile-customers' },
                            { key: 'products',   label: 'Products',       desc: 'Menu & item catalog',    icon: '🍔', cls: 'pos-tile-products' },
                            { key: 'inventory',  label: 'Inventory',      desc: 'Stock levels & counts',  icon: '📦', cls: 'pos-tile-inventory' },
                            { key: 'purchases',  label: 'Purchases',      desc: 'Orders & receiving',     icon: '🛍️', cls: 'pos-tile-purchases' },
                            { key: 'suppliers',  label: 'Suppliers',      desc: 'Vendors & statements',   icon: '🚚', cls: 'pos-tile-suppliers' },
                            { key: 'cashbook',   label: 'Cashbook',       desc: 'Sales & banking',        icon: '💵', cls: 'pos-tile-cashbook' },
                            { key: 'accounting', label: 'Accounting',     desc: 'Ledger & journals',      icon: '📊', cls: 'pos-tile-accounting' },
                            { key: 'reports',    label: 'Reports',        desc: 'Dashboards & exports',   icon: '📈', cls: 'pos-tile-reports' },
                            { key: 'admin',      label: 'Admin',          desc: 'Users, PINs & sessions', icon: '⚙️', cls: 'pos-tile-admin' }
                        ]
                    },
                    tpl: [
                        '<div class="pos-tiles-grid" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:18px;">',
                        '<tpl for=".">',
                            '<div class="pos-tile {cls}" style="height:150px;">',
                                '<div class="pos-tile-inner">',
                                    '<div class="pos-tile-icon">{icon}</div>',
                                    '<div>',
                                        '<div class="pos-tile-label">{label}</div>',
                                        '<div class="pos-tile-desc">{desc}</div>',
                                    '</div>',
                                '</div>',
                            '</div>',
                        '</tpl>',
                        '</div>'
                    ],
                    listeners: { itemclick: 'onTileClick' }
                }
                ]
                }
            ]
        }
    ]
});
