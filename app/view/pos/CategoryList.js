/**
 * Horizontally scrolling category chips. Fixed height so it never steals
 * vertical space from the tile grid.
 */
Ext.define('Stayio.view.pos.CategoryList', {
    extend: 'Ext.dataview.List',
    xtype: 'pos-categorylist',
    
    layout: {
        type: 'hbox',
        pack: 'start',
        align: 'center'
    },
    scrollable: {
        direction: 'horizontal',
        indicators: false
    },
    inline: true,
    itemTpl: [
        '<div class="pos-category-item {selected: "selected"}">',
        '   <div class="cat-name">{name}</div>',
        '</div>'
    ],
    itemCls: 'pos-category-tile',

    // Filtered by outlet in the ViewModel.
    bind: {
        store: '{menuCategories}'
    },

    // Touch-optimized selection
    selectOnTap: true,
    deselectOnContainerClick: false,
    
    listeners: {
        select: 'onCategorySelect'  // Controller
    }
});