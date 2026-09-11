/**
 * Application shell: a two-card viewport holding the login screen and, once
 * authenticated, the module workspace.
 *
 * Rewritten. The previous version could not run:
 *   - It called Hospitality.store.Auth in checkAuthState and applyPermissions,
 *     a namespace no class in this project defines.
 *   - It required Stayio.view.auth.Login, which had never been written.
 *   - It mixed toolkits: `initialize` and `docked` are Modern, while it
 *     extended the Classic Ext.container.Viewport.
 *   - Its nav buttons carried a custom `route`/`permission` config and were
 *     read with btn.getRoute(), which only exists for declared configs.
 */
Ext.define('Stayio.view.main.Main', {
    extend: 'Ext.container.Viewport',
    xtype: 'app-main',

    requires: [
        'Stayio.view.main.MainController',
        'Stayio.view.auth.Login',
        'Stayio.util.Session',
        'Ext.layout.container.Card',
        'Ext.toolbar.Toolbar'
    ],

    /*
     * Every module view, listed so the production build contains them.
     *
     * They are opened with Ext.require at first navigation, from the `modules`
     * array below. Sencha Cmd cannot see through that: the class names are
     * strings in a data structure, not a declared dependency, so it compiled a
     * bundle without a single module in it. At runtime Ext.Loader then tried to
     * fetch the .js files, which do not exist in a build, and the server
     * answered with index.html — "Uncaught SyntaxError: Unexpected token '<'",
     * on a page that otherwise looked fine until you clicked something.
     *
     * `uses` rather than `requires` so the class graph stays acyclic and the
     * shell can still be created before the modules resolve.
     */
    uses: [
        'Stayio.view.dashboard.Dashboard',
        'Stayio.view.frontdesk.FrontDeskPanel',
        'Stayio.view.rooms.RoomGrid',
        'Stayio.view.pos.PosWorkspace',
        'Stayio.view.kds.KdsBoard',
        'Stayio.view.housekeeping.TaskBoard',
        'Stayio.view.inventory.StockGrid',
        'Stayio.view.accounting.AccountingPanel',
        'Stayio.view.purchasing.PurchasingPanel',
        'Stayio.view.customers.CustomersPanel',
        'Stayio.view.events.EventsPanel',
        'Stayio.view.laundry.LaundryPanel',
        'Stayio.view.integrations.IntegrationsPanel',
        'Stayio.view.nightaudit.NightAuditPanel',
        'Stayio.view.audit.AuditTrail',
        'Stayio.view.admin.UserManager'
    ],

    controller: 'main',

    layout: 'card',

    // The controller decides which card to show, but only once the viewport is
    // rendered — before that, lookupReference and child queries are unsafe.
    listeners: {
        afterrender: 'onAfterRender'
    },

    items: [{
        // Card 0 — login
        xtype: 'auth-login',
        itemId: 'loginCard',
        listeners: { loginsuccess: 'onLoginSuccess' }
    }, {
        // Card 1 — the authenticated workspace
        xtype: 'container',
        itemId: 'workspaceCard',
        layout: 'border',

        items: [{
            /*
             * Top bar: identity on the left, who is signed in on the right.
             *
             * The module buttons used to live here. Sixteen of them overflowed
             * the toolbar, and Ext's overflow handling squeezed the brand until
             * its first characters were clipped -- the header read "tayIO /
             * OSPITALITY". Moving navigation into a sidebar gives the brand
             * room and gives the modules somewhere they can all be seen.
             */
            xtype: 'toolbar',
            region: 'north',
            cls: 'stayio-appheader',
            height: 54,
            padding: '0 14 0 0',

            items: [{
                xtype: 'component',
                cls: 'stayio-brand',
                width: 220,
                html: '<i class="x-fa fa-bed"></i>'
                    + '<span class="brand-word">Stay<span class="io">IO</span></span>'
            }, {
                xtype: 'component',
                cls: 'stayio-appname',
                itemId: 'appTitle',
                html: 'Hotel Management'
            },
                '->',
            {
                xtype: 'component',
                itemId: 'userLabel',
                cls: 'stayio-user'
            }, {
                xtype: 'button',
                itemId: 'signOutButton',
                cls: 'stayio-signout',
                iconCls: 'x-fa fa-sign-out-alt',
                text: 'Log out',
                handler: 'onSignOut'
            }]
        }, {
            /*
             * Sidebar. Scrollable because sixteen modules do not fit a laptop
             * screen, which is the whole reason the horizontal bar failed.
             */
            xtype: 'container',
            region: 'west',
            itemId: 'moduleNav',
            cls: 'stayio-sidebar',
            width: 220,
            scrollable: 'y',
            layout: { type: 'vbox', align: 'stretch' }
        }, {
            // Module views are added here on first navigation and kept, so
            // returning to a module preserves its state.
            xtype: 'container',
            region: 'center',
            itemId: 'moduleHost',
            layout: 'card',
            cls: 'stayio-modulehost'
        }]
    }],

    /**
     * Modules the shell can show.
     *
     * `permission` decides whether the button appears at all. `view` is required
     * lazily on first navigation, so opening Front Desk does not also download
     * the POS and kitchen modules.
     *
     * `built` records whether the view class actually exists yet. It has to be
     * declared rather than detected: Ext.Loader gives no usable failure signal
     * for a class whose file 404s — Ext.require's fourth argument is `excludes`,
     * not an error handler — so without this flag an unbuilt module leaves the
     * loading mask up indefinitely and reads as a hung application.
     *
     * Set built: true in the same commit that adds the view.
     */
    modules: [
        {
            route: 'dashboard', icon: 'fa-tachometer-alt', text: 'Dashboard', permission: 'report.view',
            view: 'Stayio.view.dashboard.Dashboard', built: true
        },
        {
            route: 'frontdesk', icon: 'fa-concierge-bell', text: 'Front Desk', permission: 'reservation.view',
            view: 'Stayio.view.frontdesk.FrontDeskPanel', built: true
        },
        {
            route: 'rooms', icon: 'fa-bed', text: 'Rooms', permission: 'room.view',
            view: 'Stayio.view.rooms.RoomGrid', built: true
        },
        {
            // The Protech POS subsystem, mounted whole: till, orders, credit
            // customers, products, stock, purchases, suppliers, cashbook,
            // accounting, reports, sales dashboard and POS admin.
            route: 'pos', icon: 'fa-cash-register', text: 'POS', permission: 'pos.order',
            view: 'Stayio.view.pos.PosWorkspace', built: true
        },
        {
            route: 'kds', icon: 'fa-utensils', text: 'Kitchen', permission: 'kds.view',
            view: 'Stayio.view.kds.KdsBoard', built: true
        },
        {
            route: 'housekeeping', icon: 'fa-broom', text: 'Housekeeping', permission: 'housekeeping.view',
            view: 'Stayio.view.housekeeping.TaskBoard', built: true
        },
        {
            // Property-wide stock, promoted out of the POS so there is one
            // ledger rather than two.
            route: 'inventory', icon: 'fa-boxes', text: 'Inventory', permission: 'inventory.view',
            view: 'Stayio.view.inventory.StockGrid', built: true
        },
        {
            // System-wide books, not POS-only: room revenue, F&B, events,
            // laundry and settlements all read from folio_transactions, and the
            // general ledger tracks income and expense across the business.
            route: 'accounting', icon: 'fa-book', text: 'Accounting', permission: 'report.financial',
            view: 'Stayio.view.accounting.AccountingPanel', built: true
        },
        {
            // Property-wide purchasing, promoted out of the POS — a hotel buys
            // linen and amenities as well as bar stock.
            route: 'purchasing', icon: 'fa-shopping-cart', text: 'Purchasing', permission: 'purchase.view',
            view: 'Stayio.view.purchasing.PurchasingPanel', built: true
        },
        {
            // The city ledger: corporates, agents and event clients invoiced on
            // account rather than settling at the desk.
            route: 'customers', icon: 'fa-address-book', text: 'Customers', permission: 'customer.view',
            view: 'Stayio.view.customers.CustomersPanel', built: true
        },
        {
            route: 'events', icon: 'fa-calendar-check', text: 'Events', permission: 'event.view',
            view: 'Stayio.view.events.EventsPanel', built: true
        },
        {
            route: 'laundry', icon: 'fa-tshirt', text: 'Laundry', permission: 'laundry.view',
            view: 'Stayio.view.laundry.LaundryPanel', built: true
        },
        {
            route: 'channels', icon: 'fa-broadcast-tower', text: 'Channels', permission: 'ota.manage',
            view: 'Stayio.view.integrations.IntegrationsPanel', built: true
        },
        {
            route: 'nightaudit', icon: 'fa-moon', text: 'Night Audit', permission: 'audit.view',
            view: 'Stayio.view.nightaudit.NightAuditPanel', built: true
        },
        {
            // The trail is its own module as well as an Admin tab: an auditor
            // needs it without also being given user administration.
            route: 'audit', icon: 'fa-clipboard-list', text: 'Audit Trail', permission: 'audit.view',
            view: 'Stayio.view.audit.AuditTrail', built: true
        },
        {
            route: 'admin', icon: 'fa-users-cog', text: 'Admin', permission: 'user.manage',
            view: 'Stayio.view.admin.UserManager', built: true
        }
    ]
});
