Ext.define('Stayio.model.Base', {
    extend: 'Ext.data.Model',

    schema: {
        namespace: 'Stayio.model',
        urlPrefix: 'api',
        proxy: {
            type: 'ajax',
            url: '{prefix}/{entityName:uncapitalize}.php',
            reader: {
                type: 'json',
                rootProperty: 'data',
                totalProperty: 'total'
            },
            writer: {
                type: 'json',
                writeAllFields: true,
                rootProperty: 'data',
                encode: true
            }
        }
    },

    identifier: 'negative'
});
