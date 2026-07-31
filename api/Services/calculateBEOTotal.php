<?php
public function calculateBEOTotal(int $beoId): array {
    $items = BEOLineItem::where('beo_id', $beoId)->get();
    
    $subtotal = 0;
    $serviceCharge = 0;
    $tax = 0;
    
    foreach ($items as $item) {
        $lineTotal = $item->quantity * $item->unit_price;
        $lineService = $lineTotal * ($item->service_charge_percent / 100);
        $lineTax = ($lineTotal + $lineService) * ($item->tax_percent / 100);
        
        $subtotal += $lineTotal;
        $serviceCharge += $lineService;
        $tax += $lineTax;
    }
    
    $grandTotal = $subtotal + $serviceCharge + $tax;
    
    return [
        'subtotal' => round($subtotal, 2),
        'service_charge' => round($serviceCharge, 2),
        'tax' => round($tax, 2),
        'grand_total' => round($grandTotal, 2)
    ];
}