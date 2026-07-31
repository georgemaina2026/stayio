<?php

class FBOrderController extends Controller {
    
    public function sendToKitchen($orderId) {
        DB::beginTransaction();
        try {
            $order = FBOrder::with('items.menuItem')->findOrFail($orderId);
            
            if ($order->status !== 'OPEN') {
                return response()->json(['error' => 'Order already sent'], 422);
            }
            
            // Group items by station based on menu item category/station mapping
            $itemsByStation = [];
            foreach ($order->items as $item) {
                $stationId = $item->menuItem->station_id; // Each menu item maps to a station
                $itemsByStation[$stationId][] = $item;
            }
            
            foreach ($itemsByStation as $stationId => $items) {
                $ticketNumber = $this->generateTicketNumber($stationId);
                
                $ticket = KDSTicket::create([
                    'fb_order_id' => $orderId,
                    'station_id' => $stationId,
                    'ticket_number' => $ticketNumber,
                    'source_type' => $order->order_type,
                    'table_number' => $order->table_number,
                    'room_number' => $order->room ? $order->room->room_number : null,
                    'guest_name' => $order->guest_name,
                    'server_name' => auth()->user()->name,
                    'priority' => $this->calculatePriority($order),
                    'status' => 'NEW',
                    'item_count' => count($items),
                    'created_at' => now()
                ]);
                
                foreach ($items as $item) {
                    KDSTicketItem::create([
                        'kds_ticket_id' => $ticket->id,
                        'fb_order_item_id' => $item->id,
                        'menu_item_name' => $item->menuItem->name,
                        'quantity' => $item->quantity,
                        'special_instructions' => $item->special_instructions,
                        'course' => $item->menuItem->course,
                        'status' => 'PENDING'
                    ]);
                }
                
                // Print chit ticket on kitchen printer (optional)
                $this->printKitchenChit($ticket);
                
                // Log audit
                KDSAuditLog::create([
                    'kds_ticket_id' => $ticket->id,
                    'action' => 'CREATED',
                    'action_by' => auth()->user()->name
                ]);
            }
            
            $order->update(['status' => 'PREPARING']);
            // ALLERGY SCAN — must happen after tickets created
        $allergyService = new AllergyAlertService();
        $alerts = $allergyService->scanOrder($order);
        
        DB::commit();
        
        return response()->json([
            'message' => 'Sent to kitchen',
            'tickets' => count($itemsByStation),
            'allergy_alerts' => count($alerts),
            'alert_ids' => array_column($alerts, 'id')
        ]);
                    
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }
    
    private function calculatePriority($order) {
        if (str_contains(strtolower($order->special_requests ?? ''), 'allergy')) return 'ALLERGY';
        if ($order->order_type === 'ROOM_SERVICE') return 'RUSH';
        return 'NORMAL';
    }
}