/**
 * HOSPITALITY MANAGEMENT SYSTEM — EXTJS APPLICATION BOOTSTRAP
 * Sencha ExtJS 7.x Modern Toolkit
 * Architecture: Lazy-loaded modules, JWT auth, route guards, responsive viewport
 */

Ext.Loader.setConfig({
    enabled: true,
    paths: {
        'Hospitality': './app'
    }
});

Ext.application({
    name: 'Hospitality',
    namespace: 'Hospitality',

    requires: [
        // Core utilities (loaded immediately)
        'Hospitality.util.AuthInterceptor',
        'Hospitality.util.ApiClient',
        'Hospitality.util.Constants',
        'Hospitality.util.Formatters',

        // Auth store (singleton, must be ready before routing)
        'Hospitality.store.Auth'
    ],

    // ============================================================
    // LAZY-LOADED MODULES — Only loaded when route is activated
    // ============================================================

    controllers: [], // No eager controllers — all lazy via routes

    views: [
        // Only the shell is eager — everything else is on-demand
        'Hospitality.view.main.Main'
    ],

    // ============================================================
    // ROUTER CONFIGURATION
    // ============================================================

    defaultToken: 'login',

    listen: {
        controller: {
            '#': {
                unmatchedroute: 'onUnmatchedRoute'
            }
        }
    },

    launch: function() {
        var me = this;

        // Initialize auth interceptor before anything else
        Hospitality.util.AuthInterceptor.init();

        // Check for existing session
        var authStore = Hospitality.store.Auth;
        var savedToken = localStorage.getItem('hms_access_token');

        if (savedToken && authStore.isAuthenticated) {
            // Validate token with server before showing app
            me.validateSession(function(valid) {
                if (valid) {
                    me.createViewport();
                    me.routeByDepartment(authStore.user.department);
                } else {
                    authStore.clearStorage();
                    me.createViewport();
                    Ext.util.History.add('login');
                }
            });
        } else {
            me.createViewport();
            Ext.util.History.add('login');
        }
    },

    createViewport: function() {
        Ext.Viewport.add({
            xtype: 'app-main'
        });
    },

    validateSession: function(callback) {
        Ext.Ajax.request({
            url: '/api/auth/validate',
            method: 'GET',
            success: function() {
                callback(true);
            },
            failure: function() {
                callback(false);
            }
        });
    },

    routeByDepartment: function(department) {
        var routes = {
            'FRONT_OFFICE': 'frontdesk',
            'HOUSEKEEPING': 'housekeeping',
            'F&B': 'pos',
            'ACCOUNTING': 'nightaudit',
            'MANAGEMENT': 'dashboard',
            'IT': 'admin'
        };
        Ext.util.History.add(routes[department] || 'dashboard');
    },

    onUnmatchedRoute: function(hash) {
        console.warn('Unmatched route:', hash);
        Ext.Msg.alert('Page Not Found', 'The page "' + hash + '" does not exist.');
        Ext.util.History.add('dashboard');
    }
});

// ============================================================
// ROUTE DEFINITIONS — Lazy Load Modules
// ============================================================

Ext.define('Hospitality.route.Router', {
    extend: 'Ext.app.Controller',

    config: {
        routes: {
            // Auth
            'login': 'showLogin',

            // Front Office
            'frontdesk': { action: 'showFrontDesk', before: 'requireAuth' },
            'reservations': { action: 'showReservations', before: 'requireAuth' },
            'reservation/:id': { action: 'showReservationDetail', before: 'requireAuth' },
            'guests': { action: 'showGuests', before: 'requireAuth' },
            'rooms': { action: 'showRooms', before: 'requireAuth' },
            'folios': { action: 'showFolios', before: 'requireAuth' },
            'checkin': { action: 'showCheckIn', before: 'requireAuth' },

            // F&B / POS
            'pos': { action: 'showPOS', before: 'requireAuth' },
            'pos/:outletId': { action: 'showPOSOutlet', before: 'requireAuth' },
            'kds': { action: 'showKDS', before: 'requireAuth' },
            'kds/:stationId': { action: 'showKDSStation', before: 'requireAuth' },
            'expo': { action: 'showExpo', before: 'requireAuth' },

            // Inventory
            'inventory': { action: 'showInventory', before: 'requireAuth' },
            'inventory/stock': { action: 'showStock', before: 'requireAuth' },
            'inventory/po': { action: 'showPurchaseOrders', before: 'requireAuth' },
            'inventory/movements': { action: 'showMovements', before: 'requireAuth' },

            // Events
            'events': { action: 'showEvents', before: 'requireAuth' },
            'event/:id': { action: 'showEventDetail', before: 'requireAuth' },
            'venues': { action: 'showVenues', before: 'requireAuth' },
            'beo/:id': { action: 'showBEO', before: 'requireAuth' },

            // Housekeeping
            'housekeeping': { action: 'showHousekeeping', before: 'requireAuth' },
            'housekeeping/tasks': { action: 'showHkTasks', before: 'requireAuth' },
            'housekeeping/inspection': { action: 'showHkInspection', before: 'requireAuth' },

            // Laundry
            'laundry': { action: 'showLaundry', before: 'requireAuth' },

            // Night Audit
            'nightaudit': { action: 'showNightAudit', before: 'requireAuth' },

            // Reports
            'reports': { action: 'showReports', before: 'requireAuth' },
            'reports/:type': { action: 'showReportType', before: 'requireAuth' },

            // Admin
            'admin': { action: 'showAdmin', before: 'requireAuth' },
            'admin/users': { action: 'showUsers', before: 'requireAuth' },
            'admin/roles': { action: 'showRoles', before: 'requireAuth' },
            'admin/audit': { action: 'showAuditLogs', before: 'requireAuth' },
            'admin/ota': { action: 'showOTAMappings', before: 'requireAuth' },
            'admin/itims': { action: 'showITIMSConfig', before: 'requireAuth' },

            // Dashboard (default landing)
            'dashboard': { action: 'showDashboard', before: 'requireAuth' }
        }
    },

    // ============================================================
    // ROUTE GUARDS
    // ============================================================

    requireAuth: function(action) {
        var authStore = Hospitality.store.Auth;

        if (!authStore.isAuthenticated) {
            Ext.Msg.alert('Session Expired', 'Please log in to continue.', function() {
                Ext.util.History.add('login');
            });
            action.stop();
            return;
        }

        action.resume();
    },

    requirePermission: function(permission, action) {
        var authStore = Hospitality.store.Auth;

        if (!authStore.hasPermission(permission)) {
            Ext.Msg.alert('Access Denied', 'You do not have permission to access this module.');
            action.stop();
            return;
        }

        action.resume();
    },

    // ============================================================
    // AUTH ROUTES
    // ============================================================

    showLogin: function() {
        var main = Ext.ComponentQuery.query('app-main')[0];
        if (main) {
            main.setActiveItem(0); // Show login card
        }
    },

    // ============================================================
    // FRONT OFFICE ROUTES
    // ============================================================

    showFrontDesk: function() {
        this.loadModule('Hospitality.view.frontdesk.FrontDeskModule', 'frontdesk');
    },

    showReservations: function() {
        this.loadModule('Hospitality.view.frontdesk.ReservationGrid', 'reservations');
    },

    showReservationDetail: function(id) {
        this.loadModule('Hospitality.view.frontdesk.ReservationDetail', 'reservation-detail', { reservationId: id });
    },

    showGuests: function() {
        this.loadModule('Hospitality.view.frontdesk.GuestManager', 'guests');
    },

    showRooms: function() {
        this.loadModule('Hospitality.view.rooms.RoomGrid', 'rooms');
    },

    showFolios: function() {
        this.loadModule('Hospitality.view.folio.FolioManager', 'folios');
    },

    showCheckIn: function() {
        this.loadModule('Hospitality.view.frontdesk.CheckInWizard', 'checkin');
    },

    // ============================================================
    // F&B / POS / KDS ROUTES
    // ============================================================

    showPOS: function() {
        this.loadModule('Hospitality.view.pos.POSViewport', 'pos');
    },

    showPOSOutlet: function(outletId) {
        this.loadModule('Hospitality.view.pos.POSViewport', 'pos-outlet', { outletId: outletId });
    },

    showKDS: function() {
        this.loadModule('Hospitality.view.kds.KDSViewport', 'kds');
    },

    showKDSStation: function(stationId) {
        this.loadModule('Hospitality.view.kds.KDSViewport', 'kds-station', { stationId: stationId });
    },

    showExpo: function() {
        this.loadModule('Hospitality.view.kds.expo.ExpoViewport', 'expo');
    },

    // ============================================================
    // INVENTORY ROUTES
    // ============================================================

    showInventory: function() {
        this.loadModule('Hospitality.view.inventory.InventoryDashboard', 'inventory');
    },

    showStock: function() {
        this.loadModule('Hospitality.view.inventory.StockGrid', 'inventory-stock');
    },

    showPurchaseOrders: function() {
        this.loadModule('Hospitality.view.inventory.POGrid', 'inventory-po');
    },

    showMovements: function() {
        this.loadModule('Hospitality.view.inventory.MovementGrid', 'inventory-movements');
    },

    // ============================================================
    // EVENTS ROUTES
    // ============================================================

    showEvents: function() {
        this.loadModule('Hospitality.view.events.EventCalendar', 'events');
    },

    showEventDetail: function(id) {
        this.loadModule('Hospitality.view.events.EventDetail', 'event-detail', { eventId: id });
    },

    showVenues: function() {
        this.loadModule('Hospitality.view.events.VenueManager', 'venues');
    },

    showBEO: function(id) {
        this.loadModule('Hospitality.view.events.BEOEditor', 'beo', { beoId: id });
    },

    // ============================================================
    // HOUSEKEEPING ROUTES
    // ============================================================

    showHousekeeping: function() {
        this.loadModule('Hospitality.view.housekeeping.HKDashboard', 'housekeeping');
    },

    showHkTasks: function() {
        this.loadModule('Hospitality.view.housekeeping.TaskBoard', 'hk-tasks');
    },

    showHkInspection: function() {
        this.loadModule('Hospitality.view.housekeeping.InspectionQueue', 'hk-inspection');
    },

    // ============================================================
    // LAUNDRY ROUTES
    // ============================================================

    showLaundry: function() {
        this.loadModule('Hospitality.view.laundry.LaundryManager', 'laundry');
    },

    // ============================================================
    // NIGHT AUDIT ROUTES
    // ============================================================

    showNightAudit: function() {
        this.loadModule('Hospitality.view.nightaudit.NightAuditPanel', 'nightaudit');
    },

    // ============================================================
    // REPORTS ROUTES
    // ============================================================

    showReports: function() {
        this.loadModule('Hospitality.view.reports.ReportDashboard', 'reports');
    },

    showReportType: function(type) {
        this.loadModule('Hospitality.view.reports.ReportViewer', 'report-viewer', { reportType: type });
    },

    // ============================================================
    // ADMIN ROUTES
    // ============================================================

    showAdmin: function() {
        this.loadModule('Hospitality.view.admin.AdminDashboard', 'admin');
    },

    showUsers: function() {
        this.loadModule('Hospitality.view.admin.UserManager', 'admin-users');
    },

    showRoles: function() {
        this.loadModule('Hospitality.view.admin.RoleManager', 'admin-roles');
    },

    showAuditLogs: function() {
        this.loadModule('Hospitality.view.admin.AuditLogViewer', 'admin-audit');
    },

    showOTAMappings: function() {
        this.loadModule('Hospitality.view.admin.OTAMappingManager', 'admin-ota');
    },

    showITIMSConfig: function() {
        this.loadModule('Hospitality.view.admin.ITIMSConfig', 'admin-itims');
    },

    // ============================================================
    // DASHBOARD
    // ============================================================

    showDashboard: function() {
        this.loadModule('Hospitality.view.dashboard.ManagementDashboard', 'dashboard');
    },

    // ============================================================
    // LAZY LOADING ENGINE
    // ============================================================

    loadedModules: {},

    loadModule: function(className, routeToken, params) {
        var me = this,
            main = Ext.ComponentQuery.query('app-main')[0],
            contentArea = main ? main.lookupReference('contentArea') : null;

        if (!contentArea) {
            console.error('Content area not found');
            return;
        }

        // Switch to app view (hide login)
        main.setActiveItem(1);

        // Check if already loaded
        if (me.loadedModules[routeToken]) {
            var existing = me.loadedModules[routeToken];
            if (params && existing.setRouteParams) {
                existing.setRouteParams(params);
            }
            contentArea.setActiveItem(existing);
            return;
        }

        // Show loading mask
        contentArea.mask('Loading module...');

        // Dynamic require
        Ext.require(className, function() {
            var cmp = Ext.create(className, {
                routeToken: routeToken
            });

            if (params && cmp.setRouteParams) {
                cmp.setRouteParams(params);
            }

            contentArea.add(cmp);
            contentArea.setActiveItem(cmp);
            me.loadedModules[routeToken] = cmp;

            contentArea.unmask();

            // Update browser title
            document.title = 'HMS — ' + routeToken;
        }, function() {
            contentArea.unmask();
            Ext.Msg.alert('Error', 'Failed to load module: ' + className);
        });
    }
});

// ============================================================
// API CLIENT UTILITY
// ============================================================

Ext.define('Hospitality.util.ApiClient', {
    singleton: true,

    baseUrl: '',

    request: function(config) {
        var authStore = Hospitality.store.Auth;

        config.headers = config.headers || {};

        if (authStore.isAuthenticated && authStore.accessToken) {
            config.headers['Authorization'] = 'Bearer ' + authStore.accessToken;
        }

        config.url = this.baseUrl + config.url;

        return Ext.Ajax.request(config);
    },

    get: function(url, params, success, failure) {
        return this.request({
            url: url,
            method: 'GET',
            params: params,
            success: success,
            failure: failure
        });
    },

    post: function(url, data, success, failure) {
        return this.request({
            url: url,
            method: 'POST',
            jsonData: data,
            success: success,
            failure: failure
        });
    },

    put: function(url, data, success, failure) {
        return this.request({
            url: url,
            method: 'PUT',
            jsonData: data,
            success: success,
            failure: failure
        });
    },

    del: function(url, success, failure) {
        return this.request({
            url: url,
            method: 'DELETE',
            success: success,
            failure: failure
        });
    }
});

// ============================================================
// CONSTANTS
// ============================================================

Ext.define('Hospitality.util.Constants', {
    singleton: true,

    ROOM_STATUSES: {
        'VACANT_CLEAN': { label: 'Vacant Clean', color: '#4caf50' },
        'VACANT_DIRTY': { label: 'Vacant Dirty', color: '#ff9800' },
        'INSPECTED': { label: 'Inspected', color: '#2196f3' },
        'OCCUPIED': { label: 'Occupied', color: '#f44336' },
        'OOO': { label: 'Out of Order', color: '#9e9e9e' },
        'MAINTENANCE': { label: 'Maintenance', color: '#795548' }
    },

    RESERVATION_STATUSES: {
        'CONFIRMED': { label: 'Confirmed', color: '#4caf50' },
        'CHECKED_IN': { label: 'Checked In', color: '#2196f3' },
        'CHECKED_OUT': { label: 'Checked Out', color: '#9e9e9e' },
        'CANCELLED': { label: 'Cancelled', color: '#f44336' },
        'NO_SHOW': { label: 'No Show', color: '#ff9800' }
    },

    DEPARTMENTS: {
        'FRONT_OFFICE': 'Front Office',
        'HOUSEKEEPING': 'Housekeeping',
        'F&B': 'Food & Beverage',
        'ACCOUNTING': 'Accounting',
        'MANAGEMENT': 'Management',
        'IT': 'IT'
    },

    KDS_STATION_COLORS: {
        'HOT_KITCHEN': '#ef5350',
        'COLD_KITCHEN': '#42a5f5',
        'PASTRY': '#ab47bc',
        'BAR': '#ffca28',
        'EXPO': '#66bb6a'
    }
});

// ============================================================
// FORMATTERS
// ============================================================

Ext.define('Hospitality.util.Formatters', {
    singleton: true,

    currency: function(value) {
        return Ext.util.Format.currency(value, '$', 2);
    },

    dateTime: function(value) {
        return Ext.util.Format.date(value, 'Y-m-d H:i');
    },

    date: function(value) {
        return Ext.util.Format.date(value, 'Y-m-d');
    },

    time: function(value) {
        return Ext.util.Format.date(value, 'H:i');
    },

    phone: function(value) {
        if (!value) return '';
        return value.replace(/(\d{3})(\d{3})(\d{4})/, '($1) $2-$3');
    },

    elapsedTime: function(minutes) {
        if (minutes < 60) return minutes + 'm';
        var h = Math.floor(minutes / 60);
        var m = minutes % 60;
        return h + 'h ' + m + 'm';
    }
});
