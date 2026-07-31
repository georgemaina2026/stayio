<?php

class RoomStatusService {
    protected $validTransitions = [
        'OCCUPIED' => ['VACANT_DIRTY', 'MAINTENANCE'],
        'VACANT_DIRTY' => ['CLEANING', 'MAINTENANCE'],
        'CLEANING' => ['VACANT_CLEAN'],
        'VACANT_CLEAN' => ['INSPECTED', 'OCCUPIED', 'MAINTENANCE'],
        'INSPECTED' => ['OCCUPIED', 'VACANT_DIRTY'],
        'MAINTENANCE' => ['VACANT_DIRTY'],
        'OOO' => ['VACANT_DIRTY']
    ];
    
    public function transition(int $roomId, string $newStatus, int $userId, ?string $note = null): bool {
        $room = Room::findOrFail($roomId);
        $current = $room->status;
        
        if (!in_array($newStatus, $this->validTransitions[$current] ?? [])) {
            throw new \Exception("Invalid transition: $current → $newStatus");
        }
        
        DB::transaction(function() use ($room, $newStatus, $userId, $note) {
            $room->update(['status' => $newStatus]);
            
            RoomStatusLog::create([
                'room_id' => $room->id,
                'from_status' => $room->getOriginal('status'),
                'to_status' => $newStatus,
                'changed_by' => $userId,
                'notes' => $note
            ]);
            
            // Auto-create housekeeping task on checkout
            if ($newStatus === 'VACANT_DIRTY') {
                HousekeepingTask::create([
                    'room_id' => $room->id,
                    'task_type' => 'CLEANING',
                    'priority' => 'NORMAL',
                    'status' => 'PENDING'
                ]);
            }
        });
        
        return true;
    }
}