Ext.define('Stayio.util.Formatters', {
    singleton: true,
    alternateClassName: ['Stayio.Formatters'],

    requires: ['Stayio.util.Constants'],

    /**
     * Money with thousands separators and two decimals. Blank for null so empty
     * grid cells do not read as 0.00.
     */
    money: function (v) {
        if (v === null || v === undefined || v === '') {
            return '';
        }
        return Ext.util.Format.number(v, '0,000.00');
    },

    /**
     * Money prefixed with the property currency.
     */
    currency: function (v) {
        if (v === null || v === undefined || v === '') {
            return '';
        }
        return Stayio.util.Constants.CURRENCY + ' ' + Ext.util.Format.number(v, '0,000.00');
    },

    /**
     * Negative balances (credit on the folio) render red.
     */
    balance: function (v, meta) {
        if (meta && v < 0) {
            meta.tdCls = 'stayio-credit-balance';
        }
        return Stayio.util.Formatters.money(v);
    },

    shortDate: function (v) {
        return v ? Ext.Date.format(v, Stayio.util.Constants.DATE_FORMAT) : '';
    },

    dateTime: function (v) {
        return v ? Ext.Date.format(v, Stayio.util.Constants.DATETIME_FORMAT) : '';
    },

    /**
     * VACANT_CLEAN -> "Vacant Clean", wrapped in a status pill.
     */
    roomStatus: function (v) {
        if (!v) {
            return '';
        }
        return Ext.String.format(
            '<span class="stayio-pill stayio-status-{0}">{1}</span>',
            String(v).toLowerCase(),
            Stayio.util.Formatters.humanize(v)
        );
    },

    /**
     * Labels that title-casing gets wrong.
     *
     * Acronyms and initialisms in the schema's ENUMs would otherwise render as
     * "Ooo", "Vip" and "F&b". Anything absent here falls through to humanize().
     */
    LABELS: {
        OOO: 'Out of Order',
        VIP: 'VIP',
        OTA: 'OTA',
        IT: 'IT',
        KDS: 'KDS',
        POS: 'POS',
        BEO: 'BEO',
        VAT: 'VAT',
        'F&B': 'F&B',
        NO_SHOW: 'No Show',
        VACANT_CLEAN: 'Vacant Clean',
        VACANT_DIRTY: 'Vacant Dirty',
        CHECKED_IN: 'Checked In',
        CHECKED_OUT: 'Checked Out',
        ROOM_SERVICE: 'Room Service',
        DINE_IN: 'Dine In',
        MOBILE_MONEY: 'Mobile Money',
        BANK_TRANSFER: 'Bank Transfer',
        ROOM_CHARGE: 'Room Charge',
        FRONT_OFFICE: 'Front Office'
    },

    /**
     * SNAKE_CASE constant -> Title Case label, with acronyms preserved.
     */
    humanize: function (v) {
        if (!v) {
            return '';
        }

        var key = String(v).toUpperCase(),
            override = Stayio.util.Formatters.LABELS[key];

        if (override) {
            return override;
        }

        return String(v).toLowerCase().split('_').map(function (word) {
            return Ext.String.capitalize(word);
        }).join(' ');
    },

    /**
     * Whole nights between two dates.
     */
    nights: function (arrival, departure) {
        if (!arrival || !departure) {
            return 0;
        }
        return Ext.Date.diff(arrival, departure, Ext.Date.DAY);
    }
});
