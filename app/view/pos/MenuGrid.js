/**
 * Tile grid of menu items. Uses MenuTile as the item component so each tile can
 * carry its own availability / price state without a full re-render.
 */
Ext.define('Stayio.view.pos.MenuGrid', {
    extend: 'Ext.dataview.DataView',
    xtype: 'pos-menugrid',
    
    layout: {
        type: 'flow',  // Wraps to next row automatically
        pack: 'start'
    },
    
    // Critical for touch: large tiles
    itemTpl: [
        '<div class="pos-menu-tile">',
        '   <div class="menu-img" style="background-image: url({image_url})"></div>',
        '   <div class="menu-info">',
        '       <div class="menu-name">{name}</div>',
        '       <div class="menu-price">${price:number("0.00")}</div>',
        '       <tpl if="is_available === false">',
        '           <div class="sold-out">SOLD OUT</div>',
        '       </tpl>',
        '   </div>',
        '</div>'
    ],
    
    itemCls: 'pos-menu-tile-wrap',
    
    // Touch events
    listeners: {
        itemsingletap: 'onMenuItemTap',      // Quick add (1 qty)
        itemdoubletap: 'onMenuItemDoubleTap', // Open modifier/options
        itemlongpress: 'onMenuItemLongPress'  // Show details/options
    },
    
    // The store lives in POSViewModel: `{...}` in a plain inline store config is
    // passed through as a literal string, so the outlet/category filters only
    // actually bind when the store is declared in the ViewModel.
    bind: {
        store: '{menuItems}'
    }
});