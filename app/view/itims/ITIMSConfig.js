Ext.define('Stayio.view.itims.ITIMSConfig', {
    extend: 'Ext.form.Panel',
    xtype: 'itimsconfig',

    requires: ['Stayio.util.ITIMSClient'],

    title: 'ITIMS Configuration',
    bodyPadding: 12,
    scrollable: true,

    defaults: { labelWidth: 190, width: 560 },

    items: [
        { xtype: 'fieldset', title: 'Establishment', width: 700, defaults: { labelWidth: 190, width: 560 }, items: [
            { xtype: 'textfield', name: 'establishment_name', fieldLabel: 'Establishment Name', allowBlank: false },
            { xtype: 'textfield', name: 'establishment_code', fieldLabel: 'ITIMS Establishment Code', allowBlank: false },
            { xtype: 'textfield', name: 'licence_no',         fieldLabel: 'Licence Number' },
            { xtype: 'combobox',  name: 'county',             fieldLabel: 'County', queryMode: 'local',
              store: { fields: ['code', 'name'], proxy: { type: 'ajax', url: 'api/itims/counties.php' } },
              displayField: 'name', valueField: 'code' },
            { xtype: 'textfield', name: 'kra_pin',            fieldLabel: 'KRA PIN' }
        ]},
        { xtype: 'fieldset', title: 'Endpoint', width: 700, defaults: { labelWidth: 190, width: 560 }, items: [
            { xtype: 'combobox',  name: 'environment', fieldLabel: 'Environment',
              store: ['SANDBOX', 'PRODUCTION'], queryMode: 'local', value: 'SANDBOX' },
            { xtype: 'textfield', name: 'base_url',    fieldLabel: 'Base URL', allowBlank: false },
            { xtype: 'textfield', name: 'client_id',   fieldLabel: 'Client ID' },
            // Secret is write-only: the API returns a masked placeholder, and an
            // unchanged placeholder is not re-submitted.
            { xtype: 'textfield', name: 'client_secret', fieldLabel: 'Client Secret', inputType: 'password' },
            { xtype: 'numberfield', name: 'timeout_seconds', fieldLabel: 'Timeout (s)', value: 30, minValue: 5 }
        ]},
        { xtype: 'fieldset', title: 'Submission', width: 700, defaults: { labelWidth: 190, width: 560 }, items: [
            { xtype: 'checkbox', name: 'auto_submit',     fieldLabel: 'Auto-submit on check-in' },
            { xtype: 'checkbox', name: 'submit_departures', fieldLabel: 'Submit departures' },
            { xtype: 'timefield', name: 'nightly_batch_time', fieldLabel: 'Nightly Batch At', format: 'H:i' },
            { xtype: 'numberfield', name: 'retry_attempts', fieldLabel: 'Retry Attempts', value: 3, minValue: 0 }
        ]}
    ],

    buttons: [
        { text: 'Test Connection', itemId: 'testConnection' },
        '->',
        { text: 'Reload', itemId: 'reload' },
        { text: 'Save',   itemId: 'save', formBind: true }
    ]
});
