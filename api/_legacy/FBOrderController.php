<?php
// FBOrderController.php
public function addItem($orderId, Request $request) {
    DB::beginTransaction();
    try {
        $order = FBOrder::findOrFail($orderId);
        
        // Prevent modification if already sent to kitchen
        if ($order->status !== 'OPEN') {
            return response()->json(['error' => 'Order locked'], 422);
        }
        
        $item = FBOrderItem::create([
            'order_id' => $orderId,
            'menu_item_id' => $request->menu_item_id,
            'quantity' => $request->quantity,
            'unit_price' => MenuItem::find($request->menu_item_id)->price,
            'special_instructions' => $request->instructions
        ]);
        
        // Deduct inventory if linked to recipe
        $this->inventoryService->deductForSale($request->menu_item_id, $request->quantity);
        
        $order->recalculateTotals();
        DB::commit();
        
        return response()->json([
            'order' => $order,
            'item' => $item
        ]);
    } catch (\Exception $e) {
        DB::rollBack();
        return response()->json(['error' => $e->getMessage()], 500);
    }
}