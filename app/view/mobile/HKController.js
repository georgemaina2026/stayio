Ext.define('Stayio.view.mobile.hk.HKController', {
    extend: 'Ext.app.ViewController',
    alias: 'controller.hkapp',
    
    offlineQueueKey: 'hk_offline_queue',
    
    onTaskTap: function(list, index, target, record) {
        this.getViewModel().set('currentTask', record);
        this.getViewModel().set('currentRoom', record.get('room'));
        this.getView().setActiveItem(1);
    },
    
    onSaveTask: function() {
        var me = this,
            vm = me.getViewModel(),
            taskData = {
                task_id: vm.get('currentTask').get('id'),
                status: vm.get('taskStatus'),
                inspection_score: vm.get('inspectionScore'),
                notes: vm.get('taskNotes'),
                timestamp: new Date().toISOString()
            };
        
        if (navigator.onLine) {
            me.submitTaskUpdate(taskData);
        } else {
            me.queueOffline(taskData);
            Ext.toast('Saved offline. Will sync when connected.');
            me.nextTask();
        }
    },
    
    queueOffline: function(data) {
        var queue = JSON.parse(localStorage.getItem(this.offlineQueueKey) || '[]');
        queue.push(data);
        localStorage.setItem(this.offlineQueueKey, JSON.stringify(queue));
    },
    
    syncOfflineQueue: function() {
        var me = this,
            queue = JSON.parse(localStorage.getItem(me.offlineQueueKey) || '[]');
        
        if (queue.length === 0 || !navigator.onLine) return;
        
        Ext.Ajax.request({
            url: '/api/housekeeping/bulk-update',
            method: 'POST',
            jsonData: { updates: queue },
            success: function() {
                localStorage.removeItem(me.offlineQueueKey);
                Ext.toast('Synced ' + queue.length + ' offline tasks');
                me.getViewModel().getStore('housekeepingTasks').load();
            },
            failure: function() {
                Ext.toast('Sync failed. Will retry.');
            }
        });
    },
    
    onTakePhoto: function() {
        var me = this;
        // Use HTML5 File API / Camera capture
        var input = document.createElement('input');
        input.type = 'file';
        input.accept = 'image/*';
        input.capture = 'environment';
        input.onchange = function(e) {
            var file = e.target.files[0];
            var reader = new FileReader();
            reader.onload = function(evt) {
                var base64 = evt.target.result;
                me.getViewModel().set('taskPhoto', base64);
                // Compress and upload or queue
            };
            reader.readAsDataURL(file);
        };
        input.click();
    },
    
    onMinibarRestock: function() {
        // Open modal with minibar items for this room
        var roomId = this.getViewModel().get('currentRoom.id');

        // Was 'Hospitality.view.mobile.hk.MinibarModal' — a namespace no class
        // in this project defines, so this threw on every tap. Required lazily
        // because the modal is only needed when a room actually has a minibar.
        Ext.require('Stayio.view.housekeeping.MinibarModal', function () {
            Ext.create('Stayio.view.housekeeping.MinibarModal', {
                roomId: roomId
            }).show();
        });
    },
    
    nextTask: function() {
        var store = this.getViewModel().getStore('housekeepingTasks');
        store.remove(this.getViewModel().get('currentTask'));
        this.getView().setActiveItem(0);
    }
});