/**
 * Root POS shell. Fills the screen: top bar, then the menu/ticket split.
 */
Ext.define('Stayio.view.pos.POSViewport', {
    extend: 'Ext.Container',
    xtype: 'pos-viewport',
    
    requires: [
        'Stayio.view.pos.TopBar',
        'Stayio.view.pos.MainContainer',
        'Stayio.view.pos.POSViewController',
        'Stayio.view.pos.POSViewModel'
    ],

    // Owns the shared state and every string handler used below this point.
    controller: 'pos',
    viewModel: { type: 'pos' },

    layout: 'vbox',
    
    items: [{
        xtype: 'pos-topbar',
        height: 56
    }, {
        xtype: 'pos-maincontainer',
        flex: 1
    }],
    
    // Prevent browser zooming on double-tap
    initialize: function() {
        this.callParent();
        document.addEventListener('touchmove', function(e) {
            if (e.scale !== 1) e.preventDefault();
        }, { passive: false });
    }
});