/**
 * Kitchen Display board — the wall screen.
 *
 * Three columns, NEW / PREPARING / READY, for one station. Written for the
 * Classic toolkit; the nine files previously under app/view/kds all extended
 * Modern classes (Ext.Container, Ext.dataview.DataView) that do not exist in
 * Classic, so none of them could ever have been instantiated by this app.
 *
 * Deliberately large type, high contrast and big hit targets: this is read from
 * across a hot kitchen and operated with the side of a hand.
 *
 * Refresh is by polling rather than the SSE endpoint at api/Stream/kds.php.
 * PHP's built-in development server is single-threaded, so one held-open SSE
 * connection blocks every other request — including the ones this board makes.
 * Behind Apache or Nginx, set useSse: true to switch over; the endpoint is
 * already there and the payload shape is identical.
 */
Ext.define('Stayio.view.kds.KdsBoard', {
    extend: 'Ext.panel.Panel',
    xtype: 'kdsboard',

    requires: [
        'Stayio.view.kds.KdsBoardController',
        'Ext.form.field.ComboBox'
    ],

    controller: 'kdsboard',

    cls: 'kds-board',
    layout: { type: 'hbox', align: 'stretch' },

    /** @cfg {Boolean} Use the SSE stream instead of polling. See the note above. */
    useSse: false,

    /** @cfg {Number} Poll interval in milliseconds. */
    pollInterval: 5000,

    dockedItems: [{
        xtype: 'toolbar',
        dock: 'top',
        cls: 'kds-toolbar',
        height: 54,
        items: [{
            xtype: 'combobox',
            itemId: 'stationPicker',
            width: 220,
            editable: false,
            queryMode: 'local',
            displayField: 'label',
            valueField: 'id',
            emptyText: 'Choose a station…',
            store: { fields: ['id', 'label', 'code', 'station_type'], data: [] },
            listeners: { change: 'onStationChange' }
        },
            '-',
        {
            xtype: 'component',
            itemId: 'stationStats',
            cls: 'kds-stats',
            html: ''
        },
            '->',
        {
            xtype: 'component',
            itemId: 'clock',
            cls: 'kds-clock',
            html: ''
        },
            '-',
        {
            xtype: 'button',
            itemId: 'expoToggle',
            text: 'Expo View',
            enableToggle: true,
            iconCls: 'x-fa fa-layer-group',
            toggleHandler: 'onToggleExpo'
        }, {
            xtype: 'button',
            iconCls: 'x-fa fa-sync',
            tooltip: 'Refresh now',
            handler: 'onRefresh'
        }]
    }, {
        // Allergy banner. Hidden until something is active, because a banner
        // that is always present stops being read.
        xtype: 'component',
        dock: 'top',
        itemId: 'allergyBanner',
        cls: 'kds-allergy-banner',
        hidden: true,
        html: ''
    }],

    items: [{
        xtype: 'panel',
        itemId: 'colNew',
        flex: 1,
        title: 'NEW',
        cls: 'kds-col kds-col-new',
        scrollable: 'y',
        bodyCls: 'kds-col-body'
    }, {
        xtype: 'panel',
        itemId: 'colPreparing',
        flex: 1,
        title: 'PREPARING',
        cls: 'kds-col kds-col-prep',
        scrollable: 'y',
        bodyCls: 'kds-col-body'
    }, {
        xtype: 'panel',
        itemId: 'colReady',
        flex: 1,
        title: 'READY',
        cls: 'kds-col kds-col-ready',
        scrollable: 'y',
        bodyCls: 'kds-col-body'
    }]
});
