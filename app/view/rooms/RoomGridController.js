/**
 * Room grid behaviour: loading, filtering, and status transitions.
 *
 * Status changes go through PUT /api/rooms/{id}/status so the server's
 * transition rules apply. The buttons are enabled from the selected room's
 * current status, which keeps the obvious mistakes off the wire, but the server
 * is the authority — it is what refuses to take an occupied room out of service.
 */
Ext.define('Stayio.view.rooms.RoomGridController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.roomgrid',

    requires: [
        'Stayio.util.Api',
        'Stayio.util.Formatters',
        'Stayio.util.Session'
    ],

    init: function () {
        var me = this,
            store = me.getView().getStore();

        store.on('statscounted', me.renderSummary, me);
        me.getView().on('selectionchange', me.onSelectionChange, me);

        store.load();

        me.callParent(arguments);
    },

    // -- Renderers -----------------------------------------------------------

    /**
     * Status pill. Handles both status columns: the CSS class is derived from
     * the value, so a new ENUM member only needs a colour in the stylesheet.
     */
    renderStatus: function (value) {
        return Stayio.util.Formatters.roomStatus(value);
    },

    renderMoney: function (value) {
        return Stayio.util.Formatters.money(value);
    },

    renderShortDate: function (value) {
        return Stayio.util.Formatters.shortDate(value);
    },

    /**
     * Guest name, with a VIP marker where it applies. Encoded because a guest
     * name is user-supplied data being rendered as HTML.
     */
    renderGuest: function (value, meta, record) {
        var vip = record.get('vip_level');

        if (!value) {
            return '';
        }

        var html = Ext.String.htmlEncode(value);

        if (vip && vip !== 'NONE') {
            html += ' <span class="stayio-pill stayio-status-vip">'
                + Ext.String.htmlEncode(vip) + '</span>';
        }

        return html;
    },

    // -- Summary -------------------------------------------------------------

    /**
     * Render the status tiles from the counts the store read off the response
     * header.
     */
    renderSummary: function (store, counts) {
        var summary = this.getView().down('#statusSummary'),
            tiles = [];

        if (!summary || !counts) {
            return;
        }

        function tile(label, value, cls) {
            tiles.push('<span class="stayio-pill ' + cls + '">'
                + label + ': <b>' + value + '</b></span>');
        }

        tile('Vacant clean', counts.VACANT_CLEAN || 0, 'stayio-status-vacant_clean');
        tile('Vacant dirty', counts.VACANT_DIRTY || 0, 'stayio-status-vacant_dirty');
        tile('Inspected', counts.INSPECTED || 0, 'stayio-status-inspected');
        tile('Occupied', counts.OCCUPIED || 0, 'stayio-status-occupied');
        tile('Out of order', counts.OOO || 0, 'stayio-status-ooo');
        tile('Maintenance', counts.MAINTENANCE || 0, 'stayio-status-maintenance');

        summary.setHtml(
            tiles.join(' &nbsp;')
            + ' &nbsp;&nbsp;<span class="stayio-muted">'
            + (counts.TOTAL || 0) + ' rooms &middot; '
            + (counts.OCCUPANCY_PCT || 0) + '% occupancy</span>'
        );
    },

    // -- Selection -----------------------------------------------------------

    /**
     * Enable only the transitions that are legal from the selected room's
     * status, and only if the user holds room.status.
     */
    onSelectionChange: function (grid, selected) {
        var view = this.getView(),
            record = selected && selected.length ? selected[0] : null,
            status = record ? record.get('status') : null,
            mayChange = Stayio.util.Session.can('room.status'),
            outOfService = ['OOO', 'MAINTENANCE'].indexOf(status) !== -1,
            occupied = status === 'OCCUPIED',
            vacant = ['VACANT_CLEAN', 'VACANT_DIRTY', 'INSPECTED'].indexOf(status) !== -1;

        function set(itemId, enabled) {
            var button = view.down('#' + itemId);

            if (button) {
                button.setDisabled(!(mayChange && enabled));
            }
        }

        set('markClean', vacant && status !== 'VACANT_CLEAN');
        set('markDirty', vacant && status !== 'VACANT_DIRTY');
        set('markInspected', vacant && status !== 'INSPECTED');

        // An occupied room cannot be taken out of service until the guest has
        // departed; the server enforces this too.
        set('markOoo', vacant && !occupied);
        set('returnToService', outOfService);
    },

    // -- Actions -------------------------------------------------------------

    onMarkClean: function () {
        this.changeHousekeeping('CLEAN');
    },

    onMarkDirty: function () {
        this.changeHousekeeping('DIRTY');
    },

    onMarkInspected: function () {
        this.changeHousekeeping('INSPECTED');
    },

    onMarkOutOfService: function () {
        var me = this,
            record = me.selectedRoom();

        if (!record) {
            return;
        }

        Ext.Msg.prompt(
            'Out of service',
            'Reason for taking room ' + record.get('room_number') + ' out of service:',
            function (choice, reason) {
                if (choice === 'ok') {
                    me.changeStatus('OOO', reason);
                }
            },
            me,
            false
        );
    },

    onReturnToService: function () {
        // Returning to service leaves the room dirty: it needs servicing before
        // it can be sold, and claiming otherwise would put a guest in an
        // unchecked room.
        this.changeStatus('VACANT_DIRTY');
    },

    changeStatus: function (status, notes) {
        this.submitStatus({ status: status, notes: notes || undefined });
    },

    changeHousekeeping: function (housekeepingStatus) {
        this.submitStatus({ housekeeping_status: housekeepingStatus });
    },

    /**
     * Send a status change and refresh the affected row in place.
     */
    submitStatus: function (payload) {
        var me = this,
            view = me.getView(),
            record = me.selectedRoom();

        if (!record) {
            return;
        }

        view.mask('Updating room ' + record.get('room_number') + '…');

        Stayio.util.Api.put('/rooms/' + record.getId() + '/status', payload).then(
            function (updated) {
                view.unmask();

                if (updated) {
                    // Update in place rather than reloading, so the user's
                    // scroll position and selection survive.
                    record.set(updated);
                    record.commit();
                    me.onSelectionChange(view, [record]);
                }

                // Reload for fresh tile counts, which are computed server-side.
                view.getStore().load();

                Ext.toast({
                    html: 'Room ' + record.get('room_number') + ' updated.',
                    align: 't',
                    timeout: 2200
                });
            },
            function (message) {
                view.unmask();
                Ext.Msg.alert('Cannot update room', message);
            }
        );
    },

    selectedRoom: function () {
        return this.getView().getSelection()[0] || null;
    },

    // -- Filtering -----------------------------------------------------------

    onStatusFilterChange: function (field, value) {
        var store = this.getView().getStore();

        store.removeFilter('statusFilter');

        if (value) {
            store.addFilter({
                id: 'statusFilter',
                property: 'status',
                value: value,
                exactMatch: true
            });
        }
    },

    onSearchChange: function (field, value) {
        var store = this.getView().getStore(),
            term = (value || '').toLowerCase();

        store.removeFilter('searchFilter');

        if (term) {
            store.addFilter({
                id: 'searchFilter',
                filterFn: function (record) {
                    return String(record.get('room_number')).toLowerCase().indexOf(term) !== -1
                        || String(record.get('room_type_name') || '').toLowerCase().indexOf(term) !== -1
                        || String(record.get('guest_name') || '').toLowerCase().indexOf(term) !== -1;
                }
            });
        }
    },

    onRefresh: function () {
        this.getView().getStore().load();
    }
});
