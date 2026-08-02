/**
 * Kitchen board behaviour: polling, ticket rendering and the state transitions.
 *
 * Tickets are rendered as raw HTML into each column rather than as nested Ext
 * components, with a single delegated click handler per board. A kitchen screen
 * repaints every few seconds; rebuilding a component tree of that size on each
 * cycle is what makes a KDS feel sluggish, and the cards need no behaviour of
 * their own beyond the three buttons.
 */
Ext.define('Stayio.view.kds.KdsBoardController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.kdsboard',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters'],

    /** Currently selected station id. */
    stationId: null,

    /** True while the expo (whole-order) view is showing. */
    expoMode: false,

    init: function () {
        this.callParent(arguments);
        this.getView().on('afterrender', this.onBoardReady, this, { single: true });
        this.getView().on('destroy', this.stopPolling, this);
    },

    onBoardReady: function () {
        var me = this;

        me.startClock();
        me.bindColumnClicks();

        Stayio.util.Api.get('/kds/stations').then(function (stations) {
            var picker = me.getView().down('#stationPicker'),
                prep = Ext.Array.filter(stations || [], function (s) {
                    return s.station_type !== 'EXPO';
                });

            picker.getStore().loadData(Ext.Array.map(prep, function (s) {
                return Ext.apply({ label: s.name }, s);
            }));

            if (prep.length) {
                // Open on the busiest station: that is the one someone walking
                // up to the screen most likely needs.
                var busiest = Ext.Array.max(prep, function (a, b) {
                    return (a.active_tickets || 0) - (b.active_tickets || 0);
                });

                picker.setValue(busiest.id);
            }
        }, function (message) {
            Ext.Msg.alert('Cannot reach the kitchen service', message);
        });
    },

    onStationChange: function (field, value) {
        this.stationId = value;
        this.refresh();
        this.startPolling();
    },

    // -- Polling -------------------------------------------------------------

    startPolling: function () {
        var me = this;

        me.stopPolling();

        me.pollTask = Ext.TaskManager.start({
            run: function () { me.refresh(true); },
            interval: me.getView().pollInterval || 5000
        });
    },

    stopPolling: function () {
        if (this.pollTask) {
            Ext.TaskManager.stop(this.pollTask);
            this.pollTask = null;
        }

        if (this.clockTask) {
            Ext.TaskManager.stop(this.clockTask);
            this.clockTask = null;
        }
    },

    /**
     * The wall clock, and the reason elapsed times stay honest between polls:
     * the cards re-render their own timers each second without a round trip.
     */
    startClock: function () {
        var me = this;

        me.clockTask = Ext.TaskManager.start({
            run: function () {
                var clock = me.getView().down('#clock');

                if (clock && clock.el) {
                    clock.setHtml(Ext.Date.format(new Date(), 'H:i:s'));
                }

                me.tickElapsed();
            },
            interval: 1000
        });
    },

    onRefresh: function () {
        this.refresh();
    },

    /**
     * @param {Boolean} [quiet] Suppress the mask, for background polls.
     */
    refresh: function (quiet) {
        var me = this,
            view = me.getView();

        if (me.expoMode) {
            me.refreshExpo(quiet);
            return;
        }

        if (!me.stationId) {
            return;
        }

        if (!quiet) {
            view.mask('Loading tickets…');
        }

        Stayio.util.Api.get('/kds/tickets', { station: me.stationId }).then(function (tickets) {
            if (!quiet) {
                view.unmask();
            }

            me.lastTickets = tickets || [];
            me.renderColumns(me.lastTickets);
            me.renderStats(me.lastTickets);
            me.renderAllergies(me.lastTickets);
        }, function (message) {
            if (!quiet) {
                view.unmask();
                Ext.Msg.alert('Could not load tickets', message);
            }
            // A failed background poll is left silent: the kitchen does not
            // need a dialog every five seconds if the network blips.
        });
    },

    refreshExpo: function (quiet) {
        var me = this,
            view = me.getView();

        if (!quiet) {
            view.mask('Loading the pass…');
        }

        Stayio.util.Api.get('/kds/expo').then(function (orders) {
            if (!quiet) {
                view.unmask();
            }

            me.renderExpo(orders || []);
        }, function () {
            if (!quiet) {
                view.unmask();
            }
        });
    },

    // -- Rendering -----------------------------------------------------------

    renderColumns: function (tickets) {
        var me = this,
            buckets = { NEW: [], PREPARING: [], READY: [] };

        Ext.each(tickets, function (ticket) {
            if (buckets[ticket.status]) {
                buckets[ticket.status].push(ticket);
            }
        });

        me.paint('#colNew', buckets.NEW, 'start', 'START');
        me.paint('#colPreparing', buckets.PREPARING, 'ready', 'READY');
        me.paint('#colReady', buckets.READY, 'bump', 'BUMP');
    },

    paint: function (selector, tickets, action, actionLabel) {
        var panel = this.getView().down(selector),
            html = [];

        if (!panel) {
            return;
        }

        panel.setTitle(panel.initialConfig.title + ' · ' + tickets.length);

        if (!tickets.length) {
            panel.update('<div class="kds-empty">Nothing here</div>');
            return;
        }

        Ext.each(tickets, function (ticket) {
            html.push(this.ticketCard(ticket, action, actionLabel));
        }, this);

        panel.update(html.join(''));
    },

    /**
     * One ticket card.
     *
     * Every guest-supplied string is escaped: instructions come from a server
     * typing free text at the till and are rendered here as HTML.
     */
    ticketCard: function (ticket, action, actionLabel) {
        var E = Ext.String.htmlEncode,
            elapsed = ticket.elapsed_minutes || 0,
            urgency = this.urgencyClass(ticket, elapsed),
            where = ticket.table_number
                ? 'Table ' + E(ticket.table_number)
                : (ticket.room_number ? 'Room ' + E(ticket.room_number) : E(ticket.source_type || '')),
            items = [];

        Ext.each(ticket.items || [], function (item) {
            if (item.status === 'VOIDED') {
                return;
            }

            items.push(
                '<li class="kds-item' + (item.status === 'READY' ? ' kds-item-ready' : '') + '">'
                + '<span class="kds-qty">' + E(String(item.quantity)) + '</span>'
                + '<span class="kds-name">' + E(item.menu_item_name || item.name || '') + '</span>'
                + (item.special_instructions
                    ? '<span class="kds-note">' + E(item.special_instructions) + '</span>'
                    : '')
                + '</li>'
            );
        });

        return '<div class="kds-ticket ' + urgency
            + (ticket.priority === 'ALLERGY' ? ' kds-ticket-allergy' : '') + '"'
            + ' data-ticket="' + ticket.id + '">'
            + '<div class="kds-ticket-head">'
            +   '<span class="kds-num">' + E(ticket.ticket_number || '') + '</span>'
            +   '<span class="kds-where">' + where + '</span>'
            +   '<span class="kds-elapsed" data-created="' + E(String(ticket.created_at || ''))
            +     '">' + elapsed + 'm</span>'
            + '</div>'
            + (ticket.priority && ticket.priority !== 'NORMAL'
                ? '<div class="kds-priority kds-priority-' + E(ticket.priority.toLowerCase()) + '">'
                    + E(ticket.priority) + '</div>'
                : '')
            + '<ul class="kds-items">' + items.join('') + '</ul>'
            + '<div class="kds-actions">'
            +   '<button class="kds-btn kds-btn-primary" data-action="' + action + '">'
            +     actionLabel + '</button>'
            +   (action !== 'start'
                    ? '<button class="kds-btn kds-btn-ghost" data-action="recall">RECALL</button>'
                    : '')
            + '</div>'
            + '</div>';
    },

    /**
     * Colour a card by how long it has been waiting, against the station's own
     * thresholds — a bar drink is late after 8 minutes, a steak is not.
     */
    urgencyClass: function (ticket, elapsed) {
        var critical = ticket.critical_minutes || 30,
            warning = ticket.warning_minutes || 20;

        if (elapsed >= critical) {
            return 'kds-critical';
        }

        if (elapsed >= warning) {
            return 'kds-warning';
        }

        return '';
    },

    /**
     * Advance the on-card timers between polls, so the clock never appears
     * frozen for five seconds at a time.
     */
    tickElapsed: function () {
        var view = this.getView();

        if (!view.rendered) {
            return;
        }

        Ext.each(view.el.query('.kds-elapsed'), function (node) {
            var created = node.getAttribute('data-created');

            if (!created) {
                return;
            }

            // MySQL DATETIME is space-separated; Safari and Firefox will not
            // parse that without the T.
            var started = new Date(created.replace(' ', 'T')).getTime();

            if (isNaN(started)) {
                return;
            }

            node.innerHTML = Math.max(0, Math.floor((Date.now() - started) / 60000)) + 'm';
        });
    },

    renderStats: function (tickets) {
        var counts = { NEW: 0, PREPARING: 0, READY: 0 },
            stats = this.getView().down('#stationStats');

        Ext.each(tickets, function (t) {
            if (counts[t.status] !== undefined) {
                counts[t.status]++;
            }
        });

        stats.setHtml(
            '<span class="kds-stat kds-stat-new">NEW ' + counts.NEW + '</span>'
            + '<span class="kds-stat kds-stat-prep">PREP ' + counts.PREPARING + '</span>'
            + '<span class="kds-stat kds-stat-ready">READY ' + counts.READY + '</span>'
        );
    },

    renderAllergies: function (tickets) {
        var banner = this.getView().down('#allergyBanner'),
            flagged = Ext.Array.filter(tickets, function (t) {
                return t.priority === 'ALLERGY';
            });

        if (!flagged.length) {
            banner.hide();
            return;
        }

        banner.setHtml(
            '<span class="kds-allergy-icon">&#9888;</span> ALLERGY on '
            + Ext.Array.map(flagged, function (t) {
                return Ext.String.htmlEncode(t.ticket_number);
            }).join(', ')
            + ' — check every instruction before plating.'
        );

        banner.show();
    },

    renderExpo: function (orders) {
        var view = this.getView(),
            E = Ext.String.htmlEncode,
            columns = ['#colNew', '#colPreparing', '#colReady'],
            html = [];

        Ext.each(orders, function (order) {
            var where = order.table_number
                ? 'Table ' + E(order.table_number)
                : (order.room_number ? 'Room ' + E(order.room_number) : E(order.source_type || ''));

            html.push(
                '<div class="kds-ticket' + (order.is_complete ? ' kds-expo-complete' : '')
                + (order.priority === 'ALLERGY' ? ' kds-ticket-allergy' : '') + '">'
                + '<div class="kds-ticket-head">'
                +   '<span class="kds-num">#' + order.fb_order_id + '</span>'
                +   '<span class="kds-where">' + where + '</span>'
                +   '<span class="kds-elapsed">' + (order.elapsed_minutes || 0) + 'm</span>'
                + '</div>'
                + '<div class="kds-progress"><div class="kds-progress-bar" style="width:'
                +   order.progress_pct + '%"></div><span>' + order.ready_items + '/'
                +   order.total_items + ' ready</span></div>'
                + '<ul class="kds-items">'
                + Ext.Array.map(order.stations, function (s) {
                    return '<li class="kds-item"><span class="kds-name">' + E(s.station_name)
                        + '</span><span class="kds-note">' + s.ready_items + '/' + s.total_items
                        + ' · ' + E(s.status) + '</span></li>';
                }).join('')
                + '</ul>'
                + '</div>'
            );
        });

        // The pass is one list, not three states, so the board collapses to a
        // single column while it is showing.
        view.down('#colNew').setTitle('THE PASS · ' + orders.length);
        view.down('#colNew').update(html.join('') || '<div class="kds-empty">Nothing at the pass</div>');

        Ext.each(columns.slice(1), function (selector) {
            view.down(selector).update('');
            view.down(selector).setTitle('');
        });
    },

    onToggleExpo: function (button, pressed) {
        this.expoMode = pressed;

        this.getView().down('#stationPicker').setDisabled(pressed);

        if (!pressed) {
            this.getView().down('#colPreparing').setTitle('PREPARING');
            this.getView().down('#colReady').setTitle('READY');
        }

        this.refresh();
    },

    // -- Actions -------------------------------------------------------------

    /**
     * One delegated listener for every card button on the board, rather than a
     * handler per rendered ticket.
     */
    bindColumnClicks: function () {
        var me = this,
            view = me.getView();

        view.el.on('click', function (event, target) {
            var button = Ext.fly(target).up('[data-action]') || Ext.fly(target),
                action = button && button.dom ? button.dom.getAttribute('data-action') : null,
                card = button ? button.up('.kds-ticket') : null;

            if (!action || !card) {
                return;
            }

            me.transition(card.dom.getAttribute('data-ticket'), action);
        }, null, { delegate: '.kds-btn' });
    },

    transition: function (ticketId, action) {
        var me = this;

        if (!ticketId) {
            return;
        }

        Stayio.util.Api.put('/kds/tickets/' + ticketId + '/' + action, {}).then(function () {
            me.refresh(true);
        }, function (message) {
            Ext.Msg.alert('Cannot update that ticket', message);
            me.refresh(true);
        });
    }
});
