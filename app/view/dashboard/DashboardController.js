/**
 * Dashboard rendering and charts.
 *
 * Chart instances are tracked and destroyed before each repaint. Chart.js binds
 * to a canvas and keeps its own animation loop, so re-rendering the HTML without
 * destroying the old chart leaks the instance and leaves a second chart drawing
 * over the first — visible as flickering numbers on a refresh.
 */
Ext.define('Stayio.view.dashboard.DashboardController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.stayio-dashboard',

    requires: ['Stayio.util.Api', 'Stayio.util.Formatters'],

    /** Live Chart.js instances, by canvas id. */
    charts: null,

    init: function () {
        this.callParent(arguments);
        this.charts = {};
        this.getView().on('afterrender', this.onReady, this, { single: true });
        this.getView().on('destroy', this.destroyCharts, this);
    },

    onReady: function () {
        this.applyTheme(this.storedTheme());
        this.load();
    },

    // -- Theme ---------------------------------------------------------------

    /**
     * The dashboard's own theme preference.
     *
     * Default is dark: this is a screen that gets watched rather than filled
     * in, which is the same reason the kitchen board is dark. Every other
     * module keeps the default light theme.
     */
    storedTheme: function () {
        try {
            var stored = window.localStorage.getItem('stayio.dashboardTheme');

            return stored === 'light' ? 'light' : 'dark';
        } catch (e) {
            // Private browsing throws on localStorage; the default still works.
            return 'dark';
        }
    },

    applyTheme: function (theme) {
        var view = this.getView(),
            button = view.down('#dashThemeToggle'),
            dark = theme === 'dark';

        // The class goes on this panel, not the document, so the treatment
        // cannot leak into the grids and forms of other modules.
        view[dark ? 'addCls' : 'removeCls']('dash-dark');

        if (button) {
            // Labelled with what pressing it does, not the current state.
            button.setIconCls(dark ? 'x-fa fa-sun' : 'x-fa fa-moon');
            button.setTooltip(dark ? 'Use the default light theme' : 'Use the dark theme');
        }
    },

    onToggleDashTheme: function () {
        var next = this.getView().hasCls('dash-dark') ? 'light' : 'dark';

        try {
            window.localStorage.setItem('stayio.dashboardTheme', next);
        } catch (e) {
            // Not remembered, but still applied for this session.
        }

        this.applyTheme(next);

        // Charts paint to a canvas and keep the old palette until redrawn, so
        // the switch has to re-render them; the cards restyle themselves.
        this.render(this.data || {});
    },

    onRefresh: function () {
        this.load();
    },

    load: function () {
        var me = this,
            view = me.getView();

        view.mask('Loading…');

        Stayio.util.Api.get('/dashboard').then(function (data) {
            view.unmask();
            me.data = data;
            me.render(data);
        }, function (message) {
            view.unmask();
            view.down('#dashBody').setHtml(
                '<div class="stayio-login-error">' + Ext.String.htmlEncode(message) + '</div>'
            );
        });
    },

    destroyCharts: function () {
        Ext.Object.each(this.charts, function (id, chart) {
            if (chart && chart.destroy) {
                chart.destroy();
            }
        });

        this.charts = {};
    },

    // -- Render --------------------------------------------------------------

    render: function (d) {
        var me = this,
            F = Stayio.util.Formatters,
            view = me.getView(),
            rooms = d.rooms || {},
            today = d.today || {},
            hk = d.housekeeping || {},
            kitchen = d.kitchen || {},
            fb = d.fb || {},
            stock = d.stock || {},
            ledger = d.ledger || {};

        me.destroyCharts();

        view.down('#dashTitle').setHtml(
            'Dashboard &nbsp;<span class="stayio-muted">business date '
            + Ext.String.htmlEncode(d.business_date) + '</span>'
        );

        view.down('#dashUpdated').setHtml(
            'updated ' + Ext.Date.format(new Date(), 'H:i:s')
        );

        // Revenue excludes settlement lines: PAYMENT is money arriving against
        // charges already counted, so including it would net the day to zero.
        var revenueToday = 0;

        Ext.each(d.revenue || [], function (line) {
            if (!line.is_settlement) {
                revenueToday += parseFloat(line.net || 0);
            }
        });

        view.down('#dashBody').setHtml(
            '<div class="dash-grid">'
            + me.kpi('Occupancy', rooms.occupancy_pct + '%',
                (rooms.mix ? rooms.mix.OCCUPIED : 0) + ' of ' + rooms.sellable + ' sellable',
                rooms.occupancy_pct >= 70 ? 'good' : (rooms.occupancy_pct >= 40 ? 'warn' : 'bad'))
            + me.kpi('Revenue today', F.currency(revenueToday), 'excluding settlements', 'good')
            + me.kpi('In house', today.in_house || 0,
                (today.arrivals || 0) + ' arriving · ' + (today.departures || 0) + ' leaving', 'info')
            + me.kpi('Owed by guests', F.currency(ledger.in_house || 0),
                (ledger.open_folios || 0) + ' open folios'
                + (ledger.departed ? ' · ' + F.currency(ledger.departed) + ' departed' : ''),
                ledger.departed > 0 ? 'bad' : 'info')
            + me.kpi('Housekeeping', (hk.done_pct || 0) + '%',
                (hk.pending || 0) + ' to do · ' + (hk.in_progress || 0) + ' in progress',
                (hk.done_pct || 0) >= 80 ? 'good' : 'warn')
            + me.kpi('Kitchen', kitchen.active || 0,
                (kitchen.overdue || 0) + ' past target',
                (kitchen.overdue || 0) > 0 ? 'bad' : 'good')
            + '</div>'

            + '<div class="dash-grid dash-charts">'
            + me.card('Revenue, last 14 days', '<canvas id="dashRevenue" height="230"></canvas>', 'wide')
            + me.card('Rooms sold', '<canvas id="dashOccupancy" height="230"></canvas>', 'wide')
            + me.card('Revenue by department', '<canvas id="dashDept" height="230"></canvas>')
            + me.card('Room status', '<canvas id="dashRooms" height="230"></canvas>')
            + me.card('How guests paid', '<canvas id="dashSettle" height="230"></canvas>')
            + me.card('Kitchen load by station', '<canvas id="dashKitchen" height="230"></canvas>')
            + '</div>'

            + '<div class="dash-grid">'
            + me.card('Food &amp; beverage today', me.fbTable(fb))
            + me.card('Stock needing attention', me.stockTable(stock))
            + '</div>'
        );

        /*
         * Deferred so the canvases exist in the DOM before Chart.js binds — but
         * any draw still pending from a previous render is cancelled first.
         *
         * Without that, two renders inside the 40ms window (a double-click on
         * the theme toggle will do it) leave two draws queued: the first claims
         * the canvases, the second fails with "Canvas is already in use", and
         * the board is left half-drawn.
         */
        if (me.drawTask) {
            Ext.undefer(me.drawTask);
        }

        me.drawTask = Ext.defer(function () {
            me.drawTask = null;

            if (view.destroyed) {
                return;
            }

            me.drawCharts(d);
        }, 40);
    },

    kpi: function (label, value, sub, tone) {
        return '<div class="dash-kpi dash-' + tone + '">'
            + '<span class="dash-kpi-label">' + label + '</span>'
            + '<span class="dash-kpi-value">' + value + '</span>'
            + '<span class="dash-kpi-sub">' + sub + '</span>'
            + '</div>';
    },

    card: function (title, body, cls) {
        return '<div class="dash-card ' + (cls || '') + '">'
            + '<div class="dash-card-title">' + title + '</div>'
            + '<div class="dash-card-body">' + body + '</div>'
            + '</div>';
    },

    fbTable: function (fb) {
        if (!fb.orders) {
            return '<div class="stayio-muted">No orders yet today.</div>';
        }

        var F = Stayio.util.Formatters,
            rows = Ext.Array.map(fb.by_outlet || [], function (o) {
                return '<tr><td>' + Ext.String.htmlEncode(o.outlet) + '</td>'
                    + '<td class="na-num">' + o.orders + '</td>'
                    + '<td class="na-num">' + F.money(o.total) + '</td></tr>';
            });

        return '<table class="na-table"><tr class="dash-th"><td>Outlet</td>'
            + '<td class="na-num">Orders</td><td class="na-num">Sales</td></tr>'
            + rows.join('')
            + '<tr class="dash-tf"><td>' + fb.covers + ' covers · avg '
            + F.money(fb.average_check) + '</td><td class="na-num">' + fb.orders
            + '</td><td class="na-num">' + F.money(fb.total) + '</td></tr></table>';
    },

    stockTable: function (stock) {
        if (!stock.items || !stock.items.length) {
            return '<div class="stayio-muted">Everything is above its reorder level.</div>';
        }

        var rows = Ext.Array.map(stock.items, function (i) {
            var out = parseFloat(i.on_hand) <= 0;

            return '<tr><td>' + Ext.String.htmlEncode(i.name) + '</td>'
                + '<td>' + Ext.String.htmlEncode(i.location) + '</td>'
                + '<td class="na-num ' + (out ? 'stayio-debit-balance' : 'stayio-accent') + '">'
                + parseFloat(i.on_hand) + ' / ' + parseFloat(i.reorder_level) + '</td></tr>';
        });

        return '<table class="na-table"><tr class="dash-th"><td>Item</td><td>Location</td>'
            + '<td class="na-num">On hand / reorder</td></tr>' + rows.join('') + '</table>';
    },

    // -- Charts --------------------------------------------------------------

    drawCharts: function (d) {
        var me = this,
            F = Stayio.util.Formatters;

        if (typeof window.Chart === 'undefined') {
            return;
        }

        /*
         * Chart colours follow the panel's theme.
         *
         * Canvas cannot inherit CSS, so these are read here rather than set in
         * the stylesheet — a chart drawn in the light palette on the dark
         * ground is the one part of the switch that would not correct itself.
         * Navy lightens on dark for the same reason it does in the CSS: at its
         * light value it disappears into the ground.
         */
        var dark = me.getView().hasCls('dash-dark'),
            grid = dark ? 'rgba(220,229,238,.12)' : 'rgba(27,58,92,.08)',
            navy = dark ? '#6FA8D6' : '#1B3A5C',
            orange = '#F5A03C',
            tick = dark ? '#8CA1B6' : '#6B7C8F',
            mid = dark ? '#3E6E96' : mid;

        // Applied globally for this draw so axis labels and legends are legible
        // on whichever ground they land on.
        if (window.Chart && window.Chart.defaults) {
            window.Chart.defaults.color = tick;
            window.Chart.defaults.borderColor = grid;
        }

        var money = function (value) { return F.money(value); };

        // Revenue, stacked so the department mix is visible as well as the total.
        me.chart('dashRevenue', {
            type: 'bar',
            data: {
                labels: Ext.Array.map(d.trend || [], function (t) { return t.day; }),
                datasets: [
                    { label: 'Rooms', data: Ext.Array.map(d.trend || [], function (t) { return t.rooms; }),
                      backgroundColor: navy },
                    { label: 'F&B', data: Ext.Array.map(d.trend || [], function (t) { return t.fb; }),
                      backgroundColor: orange },
                    { label: 'Other', data: Ext.Array.map(d.trend || [], function (t) { return t.other; }),
                      backgroundColor: mid }
                ]
            },
            options: me.baseOptions(grid, { stacked: true, moneyAxis: true, money: money })
        });

        // Rooms sold against sellable, so a full house is obvious.
        me.chart('dashOccupancy', {
            type: 'line',
            data: {
                labels: Ext.Array.map(d.occupancy || [], function (o) { return o.day; }),
                datasets: [
                    { label: 'Rooms sold',
                      data: Ext.Array.map(d.occupancy || [], function (o) { return o.rooms_sold; }),
                      borderColor: navy, backgroundColor: 'rgba(27,58,92,.12)',
                      fill: true, tension: .3, pointRadius: 2 },
                    { label: 'Sellable',
                      data: Ext.Array.map(d.occupancy || [], function (o) { return o.sellable; }),
                      borderColor: orange, borderDash: [5, 4], fill: false,
                      tension: 0, pointRadius: 0 }
                ]
            },
            options: me.baseOptions(grid, {})
        });

        // Settlements excluded — they are not revenue.
        var depts = Ext.Array.filter(d.revenue || [], function (r) { return !r.is_settlement; });

        me.chart('dashDept', {
            type: 'doughnut',
            data: {
                labels: Ext.Array.map(depts, function (r) {
                    return F.humanize(r.department_code);
                }),
                datasets: [{
                    data: Ext.Array.map(depts, function (r) { return Math.abs(r.net); }),
                    backgroundColor: ['#1B3A5C', '#F5A03C', '#2E7D4F', '#7B1FA2', '#2A6F97', '#C4362F']
                }]
            },
            options: me.doughnutOptions(money)
        }, 'No revenue posted yet today.');

        var mix = d.rooms && d.rooms.mix ? d.rooms.mix : {};

        me.chart('dashRooms', {
            type: 'doughnut',
            data: {
                labels: ['Vacant clean', 'Vacant dirty', 'Inspected', 'Occupied',
                         'Out of order', 'Maintenance'],
                datasets: [{
                    data: [mix.VACANT_CLEAN || 0, mix.VACANT_DIRTY || 0, mix.INSPECTED || 0,
                           mix.OCCUPIED || 0, mix.OOO || 0, mix.MAINTENANCE || 0],
                    backgroundColor: ['#2E7D4F', '#E08A26', '#2A6F97', '#1B3A5C',
                                      '#C4362F', '#5B3E86']
                }]
            },
            options: me.doughnutOptions(function (v) { return v + ' rooms'; })
        }, 'No rooms configured.');

        me.chart('dashSettle', {
            type: 'doughnut',
            data: {
                labels: Ext.Array.map(d.settlement || [], function (s) {
                    return F.humanize(s.method);
                }),
                datasets: [{
                    data: Ext.Array.map(d.settlement || [], function (s) { return s.total; }),
                    backgroundColor: ['#2E7D4F', '#F5A03C', '#1B3A5C', '#2A6F97', '#7B1FA2']
                }]
            },
            options: me.doughnutOptions(money)
        }, 'No payments received yet today.');

        me.chart('dashKitchen', {
            type: 'bar',
            data: {
                labels: Ext.Array.map(d.kitchen && d.kitchen.stations || [], function (s) {
                    return s.name;
                }),
                datasets: [
                    { label: 'New', backgroundColor: '#C4362F',
                      data: Ext.Array.map(d.kitchen && d.kitchen.stations || [],
                          function (s) { return Number(s.new_tickets) || 0; }) },
                    { label: 'Preparing', backgroundColor: '#F5A03C',
                      data: Ext.Array.map(d.kitchen && d.kitchen.stations || [],
                          function (s) { return Number(s.preparing) || 0; }) },
                    { label: 'Ready', backgroundColor: '#2E7D4F',
                      data: Ext.Array.map(d.kitchen && d.kitchen.stations || [],
                          function (s) { return Number(s.ready) || 0; }) }
                ]
            },
            options: me.baseOptions(grid, { stacked: true })
        });
    },

    /**
     * @param {String} grid Grid line colour.
     * @param {Object} opts stacked, moneyAxis, money
     */
    baseOptions: function (grid, opts) {
        var money = opts.money;

        return {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                tooltip: money ? {
                    callbacks: {
                        label: function (ctx) {
                            return ctx.dataset.label + ': ' + money(ctx.parsed.y);
                        }
                    }
                } : undefined
            },
            scales: {
                x: { stacked: !!opts.stacked, grid: { display: false },
                     ticks: { font: { size: 10 } } },
                y: { stacked: !!opts.stacked, beginAtZero: true,
                     grid: { color: grid },
                     ticks: {
                         font: { size: 10 },
                         callback: opts.moneyAxis
                             // Thousands, so a busy axis stays readable.
                             ? function (v) { return v >= 1000 ? (v / 1000) + 'k' : v; }
                             : undefined
                     } }
            }
        };
    },

    doughnutOptions: function (formatter) {
        return {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '58%',
            plugins: {
                legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                tooltip: {
                    callbacks: {
                        label: function (ctx) {
                            return ctx.label + ': ' + formatter(ctx.parsed);
                        }
                    }
                }
            }
        };
    },

    /**
     * @param {String} canvasId
     * @param {Object} config Chart.js configuration.
     * @param {String} [emptyText] Shown in place of the chart when the
     * series carries no data.
     */
    chart: function (canvasId, config, emptyText) {
        var el = document.getElementById(canvasId);

        if (!el) {
            return;
        }

        /*
         * Chart.js keeps its own registry keyed on the canvas, so an instance
         * this controller has lost track of still holds the element. Asking it
         * directly and destroying what it reports is the only reliable way to
         * free the canvas — clearing our own map is not enough.
         */
        if (window.Chart.getChart) {
            var existing = window.Chart.getChart(el);

            if (existing) {
                existing.destroy();
            }
        }

        /*
         * An empty series is not a chart. A doughnut with no slices draws
         * nothing at all and a bar chart draws bare axes, both of which read as
         * a widget that failed rather than as "this has not happened yet" —
         * which is the truthful reading on a quiet business date, before any
         * revenue or settlement has been posted. Say it in words, the way the
         * F&B panel already does.
         */
        var points = 0,
            total = 0;

        Ext.each((config.data || {}).datasets || [], function (ds) {
            Ext.each(ds.data || [], function (v) {
                points++;
                total += Math.abs(parseFloat(v) || 0);
            });
        });

        if (!points || total === 0) {
            el.insertAdjacentHTML('afterend',
                '<div class="stayio-muted dash-empty">'
                + Ext.String.htmlEncode(emptyText || 'Nothing to show yet.')
                + '</div>');

            // Removing the canvas is safe: render() rewrites the whole card
            // markup before drawing, so it comes back on the next refresh.
            el.parentNode.removeChild(el);

            return;
        }

        this.charts[canvasId] = new window.Chart(el.getContext('2d'), config);
    }
});
