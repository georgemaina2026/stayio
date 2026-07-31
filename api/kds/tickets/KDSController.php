<?php

// KDSController.php
public function expoIndex(Request $request) {
    $tickets = DB::table('kds_expo_view')
        ->whereIn('ticket_status', ['NEW', 'PREPARING', 'READY'])
        ->get()
        ->map(function($ticket) {
            $ticket->all_items = json_decode($ticket->all_items_json);
            $ticket->progress_pct = $ticket->total_items > 0 
                ? round(($ticket->ready_items / $ticket->total_items) * 100) 
                : 0;
            $ticket->is_complete = $ticket->ready_items === $ticket->total_items;
            return $ticket;
        });
    
    return response()->json([
        'tickets' => $tickets,
        'stats' => [
            'total_active' => $tickets->count(),
            'ready_to_serve' => $tickets->where('is_complete', true)->count(),
            'avg_wait' => $tickets->avg('elapsed_minutes')
        ]
    ]);
}

public function expoServe($fbOrderId) {
    // Marks entire order as served across all stations
    DB::transaction(function() use ($fbOrderId) {
        KDSTicket::where('fb_order_id', $fbOrderId)
            ->update(['status' => 'SERVED', 'served_at' => now()]);
        
        FBOrder::where('id', $fbOrderId)
            ->update(['status' => 'SERVED']);
    });
    
    return response()->json(['message' => 'Order served']);
}