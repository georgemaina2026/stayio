<?php
use Mike42\Escpos\Printer;
use Mike42\Escpos\EscposImage;
use Mike42\Escpos\PrintConnectors\NetworkPrintConnector;

class KitchenPrinterService {
    
    public function printTicket(KDSTicket $ticket): bool {
        try {
            $station = $ticket->station;
            $connector = new NetworkPrintConnector($station->printer_ip, $station->printer_port);
            $printer = new Printer($connector);
            
            // Header
            $printer->setJustification(Printer::JUSTIFY_CENTER);
            $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH | Printer::MODE_DOUBLE_HEIGHT);
            $printer->text("KITCHEN ORDER\n");
            $printer->selectPrintMode();
            $printer->setEmphasis(true);
            $printer->text("Ticket #" . $ticket->ticket_number . "\n");
            $printer->setEmphasis(false);
            
            if ($ticket->priority !== 'NORMAL') {
                $printer->selectPrintMode(Printer::MODE_DOUBLE_WIDTH);
                $printer->text("!!! " . $ticket->priority . " !!!\n");
                $printer->selectPrintMode();
            }
            
            // Info block
            $printer->setJustification(Printer::JUSTIFY_LEFT);
            $printer->text(str_repeat("-", 48) . "\n");
            $printer->text("Time: " . $ticket->created_at->format('H:i:s d/m/Y') . "\n");
            $printer->text("Station: " . $station->name . "\n");
            if ($ticket->table_number) $printer->text("Table: " . $ticket->table_number . "\n");
            if ($ticket->room_number) $printer->text("Room: " . $ticket->room_number . "\n");
            $printer->text("Server: " . $ticket->server_name . "\n");
            $printer->text(str_repeat("-", 48) . "\n");
            
            // Items with barcode for scanning
            foreach ($ticket->items as $item) {
                $printer->setEmphasis(true);
                $printer->setTextSize(2, 2);
                $printer->text($item->quantity . "x " . $item->menu_item_name . "\n");
                $printer->setTextSize(1, 1);
                $printer->setEmphasis(false);
                
                if ($item->special_instructions) {
                    $printer->text("   > " . $item->special_instructions . "\n");
                }
                
                // Small barcode for item ID (kitchen can scan to mark ready)
                $printer->setBarcodeHeight(40);
                $printer->barcode("I" . $item->id, Printer::BARCODE_CODE39);
                $printer->feed(1);
            }
            
            $printer->text(str_repeat("-", 48) . "\n");
            $printer->text("Items: " . $ticket->item_count . " | ");
            $printer->text("Course: " . ($ticket->items->first()->course ?? 'MAIN') . "\n");
            $printer->feed(3);
            $printer->cut();
            
            $printer->close();
            return true;
            
        } catch (\Exception $e) {
            Log::error('Printer failed: ' . $e->getMessage());
            return false;
        }
    }
}
?>