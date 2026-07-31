Ext.define('Stayio.view.pos.QuantityPad', {
    extend: 'Ext.Sheet',
    xtype: 'pos-quantitypad',
    
    layout: 'vbox',
    centered: false,
    bottom: 0,
    left: 0,
    right: 0,
    height: 400,
    padding: 16,
    cls: 'pos-numpad-sheet',
    
    // Slide up animation
    showAnimation: {
        type: 'slideIn',
        direction: 'up'
    },
    
    items: [{
        xtype: 'component',
        cls: 'numpad-display',
        bind: { html: '{numpadValue}' },
        height: 60
    }, {
        xtype: 'container',
        flex: 1,
        layout: {
            type: 'table',
            columns: 3,
            tableAttrs: {
                style: { width: '100%', height: '100%' }
            }
        },
        defaults: {
            xtype: 'button',
            flex: 1,
            height: 60,
            margin: 4,
            ui: 'large'
        },
        items: [
            { text: '1', handler: 'onNumTap' },
            { text: '2', handler: 'onNumTap' },
            { text: '3', handler: 'onNumTap' },
            { text: '4', handler: 'onNumTap' },
            { text: '5', handler: 'onNumTap' },
            { text: '6', handler: 'onNumTap' },
            { text: '7', handler: 'onNumTap' },
            { text: '8', handler: 'onNumTap' },
            { text: '9', handler: 'onNumTap' },
            { text: 'C', handler: 'onClear', ui: 'decline' },
            { text: '0', handler: 'onNumTap' },
            { text: '✓', handler: 'onConfirm', ui: 'confirm' }
        ]
    }]
});