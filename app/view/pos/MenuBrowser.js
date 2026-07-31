/**
 * Category strip above a tiled menu grid.
 */
Ext.define('Stayio.view.pos.MenuBrowser', {
    extend: 'Ext.Container',
    xtype: 'pos-menubrowser',

    requires: [
        'Stayio.view.pos.CategoryList',
        'Stayio.view.pos.MenuGrid'
    ],

    cls: 'stayio-pos-menubrowser',

    layout: {
        type: 'vbox',
        align: 'stretch'
    },

    flex: 5,

    items: [
        {
            xtype: 'searchfield',
            itemId: 'menuSearch',
            cls: 'stayio-pos-search',
            placeholder: 'Search menu…',
            margin: '8 8 4 8'
        },
        { xtype: 'pos-categorylist' },
        { xtype: 'pos-menugrid', flex: 1 }
    ]
});
