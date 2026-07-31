/**
 * A money/quantity field type.
 *
 * MySQL DECIMAL is returned by PDO as a string, deliberately: no PHP float can
 * represent every DECIMAL(12,2) exactly, so keeping it textual in transit avoids
 * a rounding error before the value even reaches the client. This converts at
 * the model boundary so views, renderers and totals all work with numbers.
 *
 * Registered as a field type rather than exposed as a static helper, because a
 * helper would have to be called while the owning model's class-body literal is
 * being built — which happens before Ext has resolved `extend` and therefore
 * before the base class exists. Declaring `type: 'stayio-decimal'` is resolved
 * lazily and has no such ordering trap.
 *
 *     fields: [{ name: 'base_rate', type: 'stayio-decimal' }]
 */
Ext.define('Stayio.field.Decimal', {
    extend: 'Ext.data.field.Number',

    alias: 'data.field.stayio-decimal',

    // Money columns are nullable: an empty cell must read as blank, not 0.00.
    allowNull: true,

    convert: function (value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }

        if (typeof value === 'number') {
            return isFinite(value) ? value : null;
        }

        var parsed = parseFloat(value);

        return isNaN(parsed) ? null : parsed;
    }
});
