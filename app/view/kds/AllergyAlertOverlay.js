Ext.define('Stayio.view.kds.AllergyAlertOverlay', {
    extend: 'Ext.Container',
    xtype: 'kds-allergy-overlay',
    
    cls: 'allergy-overlay',
    zIndex: 9999,
    hidden: true,
    
    layout: {
        type: 'vbox',
        align: 'center',
        pack: 'center'
    },
    
    items: [{
        xtype: 'component',
        cls: 'allergy-icon',
        html: '⚠️'
    }, {
        xtype: 'component',
        cls: 'allergy-title',
        html: 'ALLERGY ALERT'
    }, {
        xtype: 'component',
        reference: 'allergyDetails',
        cls: 'allergy-details'
    }, {
        xtype: 'container',
        layout: 'hbox',
        defaults: { xtype: 'button', margin: '0 10', height: 60, flex: 1 },
        items: [{
            text: 'ACKNOWLEDGE',
            ui: 'confirm',
            handler: 'onAcknowledgeAlert'
        }, {
            text: 'CALL MANAGER',
            ui: 'decline',
            handler: 'onCallManager'
        }]
    }],
    
    showAlert: function(alertData) {
        var me = this;
        
        me.down('[reference=allergyDetails]').setHtml(
            '<div class="alert-table">Table ' + alertData.table + '</div>' +
            '<div class="alert-items">' +
            Ext.Array.map(alertData.items, function(item) {
                return '<div class="alert-item">' +
                       '<b>' + item.qty + 'x ' + item.item + '</b><br>' +
                       '<span style="color:#ffca28">Note: ' + item.note + '</span><br>' +
                       '<span style="color:#ef5350">Detected: ' + item.keyword + '</span>' +
                       '</div>';
            }).join('') +
            '</div>'
        );
        
        me.show();
        
        // Flashing effect
        me.alertTask = Ext.TaskManager.start({
            run: function() {
                me.setStyle('background', me.getStyle('background') === 'rgba(211,47,47,0.95)' 
                    ? 'rgba(183,28,28,0.98)' 
                    : 'rgba(211,47,47,0.95)');
            },
            interval: 500
        });
        
        // Play alert sound
        var audio = new Audio('/resources/sounds/allergy-alarm.mp3');
        audio.loop = true;
        audio.play();
        me.alertAudio = audio;
    },
    
    hideAlert: function() {
        var me = this;
        me.hide();
        if (me.alertTask) Ext.TaskManager.stop(me.alertTask);
        if (me.alertAudio) {
            me.alertAudio.pause();
            me.alertAudio = null;
        }
    }
});