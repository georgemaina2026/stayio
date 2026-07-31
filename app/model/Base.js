/**
 * Base model for every Stayio entity.
 *
 * Centralises the proxy so an envelope or URL change is made in one place.
 *
 * Two corrections from the version this replaces:
 *   - It pointed at '{prefix}/{entityName:uncapitalize}.php', a one-PHP-file-per
 *     -entity convention. The API is a single front controller with REST routes
 *     (/api/rooms, /api/reservations), so none of those URLs existed.
 *   - Its writer used rootProperty:'data' with encode:true, which sends the
 *     record as a urlencoded `data=` parameter. Core\Request decodes a JSON
 *     body, so writes arrived empty.
 */
Ext.define('Stayio.model.Base', {
    extend: 'Ext.data.Model',

    requires: [
        'Ext.data.proxy.Rest',
        'Ext.data.identifier.Negative',
        // Registers the 'stayio-decimal' field type used by every model that
        // carries money or quantities.
        'Stayio.field.Decimal'
    ],

    // Unsaved records get temporary negative ids, so a new row is never
    // mistaken for a real id 1.
    identifier: 'negative',

    schema: {
        namespace: 'Stayio.model',

        proxy: {
            type: 'rest',
            url: '/api/{entityName:uncapitalize}',
            appendId: true,

            reader: {
                type: 'json',
                rootProperty: 'data',
                totalProperty: 'total',
                // The API reports business failures as success:false. Without
                // this a store treats such a response as a successful empty
                // load, and the grid silently shows nothing.
                successProperty: 'success',
                messageProperty: 'error'
            },

            writer: {
                type: 'json',
                writeAllFields: false,
                // A bare JSON object, which is what Core\Request expects.
                allowSingle: true,
                encode: false
            }
        }
    },

    /*
     * Money and quantity columns should be declared as:
     *
     *     { name: 'base_rate', type: 'stayio-decimal' }
     *
     * See Stayio.field.Decimal for why this is a field type and not a static
     * helper on this class.
     */
});
