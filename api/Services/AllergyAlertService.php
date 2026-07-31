<?php
// app/Services/AllergyAlertService.php

class AllergyAlertService {
    
    public function scanOrder(FBOrder $order): array {
        $alerts = [];
        $keywords = AllergyKeyword::all();
        
        foreach ($order->items as $item) {
            $instructions = strtolower($item->special_instructions ?? '');
            
            foreach ($keywords as $keyword) {
                if (str_contains($instructions, strtolower($keyword->keyword))) {
                    $alerts[] = $this->createAlert($item, $keyword);
                }
            }
        }
        
        if (!empty($alerts)) {
            $this->escalateToManager($order, $alerts);
            $this->pushKDSAlert($order, $alerts);
        }
        
        return $alerts;
    }
    
    private function createAlert($item, $keyword): KDSAllergyAlert {
        $ticket = KDSTicket::where('fb_order_id', $item->order_id)->first();
        
        $alert = KDSAllergyAlert::create([
            'kds_ticket_id' => $ticket->id,
            'fb_order_item_id' => $item->id,
            'detected_keyword' => $keyword->keyword,
            'severity' => $keyword->severity,
            'alert_status' => 'ACTIVE'
        ]);
        
        // Also flag the ticket
        $ticket->update(['priority' => 'ALLERGY']);
        
        return $alert;
    }
    
    private function escalateToManager(FBOrder $order, array $alerts): void {
        $managers = User::where('role_id', Role::MANAGER)->get();
        
        foreach ($managers as $manager) {
            // Push notification via SSE to manager dashboard
            NotificationService::pushToUser($manager->id, [
                'type' => 'ALLERGY_ALERT',
                'title' => '🚨 ALLERGY ALERT',
                'message' => 'Order #' . $order->id . ' contains allergy note: ' . 
                             $alerts[0]->detected_keyword,
                'order_id' => $order->id,
                'severity' => 'CRITICAL',
                'timestamp' => now()->toIso8601String()
            ]);
            
            // SMS/Email fallback
            if ($manager->phone) {
                SMSService::send($manager->phone, 
                    'ALLERGY ALERT: Order #' . $order->id . 
                    ' Table ' . $order->table_number . 
                    ' - Check KDS immediately.');
            }
        }
    }
    
    private function pushKDSAlert(FBOrder $order, array $alerts): void {
        // Broadcast to ALL KDS stations via SSE
        $payload = [
            'type' => 'ALLERGY_ALERT',
            'order_id' => $order->id,
            'table' => $order->table_number,
            'items' => array_map(fn($a) => [
                'item' => $a->fbOrderItem->menuItem->name,
                'keyword' => $a->detected_keyword,
                'note' => $a->fbOrderItem->special_instructions
            ], $alerts)
        ];
        
        KDSSSEService::broadcastToAllStations($payload);
    }
    
    public function acknowledge(int $alertId, int $userId): void {
        KDSAllergyAlert::where('id', $alertId)->update([
            'alert_status' => 'ACKNOWLEDGED',
            'acknowledged_by' => $userId,
            'acknowledged_at' => now()
        ]);
    }
}
?>