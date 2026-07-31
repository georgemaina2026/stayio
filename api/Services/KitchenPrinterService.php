<?php
// app/Services/KitchenPrinterService.php

class KitchenPrinterService {
    
    private $printerIp;
    private $printerPort;
    private $paperWidth;  // 48 chars for 80mm, 32 for 58mm
    
    public function __construct(string $ip, int $port = 9100, string $type = 'THERMAL_80MM') {
        $this->printerIp = $ip;
        $this->printerPort = $port;
        $this->paperWidth = $type === 'THERMAL_80MM' ? 48 : 32;
    }
    
    public function printTicket(KDSTicket $ticket): bool {
        $esc = $this->buildEscPosData($ticket);
        
        // Try direct print first
        $sent = $this->sendRaw($esc);
        
        if (!$sent) {
            // Queue for retry
            DB::table('kds_print_queue')->insert([
                'kds_ticket_id' => $ticket->id,
                'station_id' => $ticket->station_id,
                'print_data' => $esc,
                'status' => 'PENDING'
            ]);
            return false;
        }
        
        return true;
    }
    
    private function buildEscPosData(KDSTicket $ticket): string {
        $w = $this->paperWidth;
        $esc = "";
        
        // ESC/POS Commands
        $ESC = "\x1b";
        $GS = "\x1d";
        $INIT = $ESC . "@";           // Initialize
        $BOLD_ON = $ESC . "E\x01";    // Bold on
        $BOLD_OFF = $ESC . "E\x00";   // Bold off
        $CENTER = $ESC . "a\x01";     // Center align
        $LEFT = $ESC . "a\x00";       // Left align
        $DOUBLE_ON = $GS . "!\x11";   // Double width+height
        $DOUBLE_OFF = $GS . "!\x00";
        $CUT = $GS . "V\x01";         // Partial cut
        $LINE = str_repeat("-", $w) . "\n";
        
        $esc .= $INIT;
        $esc .= $CENTER;
        $esc .= $BOLD_ON . $DOUBLE_ON;
        $esc .= "KITCHEN ORDER\n";
        $esc .= $DOUBLE_OFF . $BOLD_OFF;
        
        $esc .= $LEFT;
        $esc .= $LINE;
        
        // Ticket header
        $esc .= $BOLD_ON . "TICKET: #" . $ticket->ticket_number . $BOLD_OFF . "\n";
        $esc .= "Time: " . $ticket->created_at->format('H:i:s') . "\n";
        
        if ($ticket->priority !== 'NORMAL') {
            $esc .= $BOLD_ON . $DOUBLE_ON;
            $esc .= "!!! " . $ticket->priority . " !!!\n";
            $esc .= $DOUBLE_OFF . $BOLD_OFF;
        }
        
        if ($ticket->table_number) {
            $esc .= "Table: " . $ticket->table_number . "\n";
        }
        if ($ticket->room_number) {
            $esc .= "Room: " . $ticket->room_number . "\n";
        }
        $esc .= "Server: " . $ticket->server_name . "\n";
        $esc .= $LINE;
        
        // Items
        foreach ($ticket->items as $item) {
            $esc .= $BOLD_ON;
            $esc .= $this->padRight($item->quantity . "x " . $item->menu_item_name, $w) . "\n";
            $esc .= $BOLD_OFF;
            
            if ($item->special_instructions) {
                $esc .= "  > " . $item->special_instructions . "\n";
            }
            $esc .= "\n";
        }
        
        $esc .= $LINE;
        $esc .= "Total Items: " . $ticket->item_count . "\n";
        $esc .= "\n\n\n";  // Feed lines
        $esc .= $CUT;
        
        return $esc;
    }
    
    private function sendRaw(string $data): bool {
        $socket = @fsockopen($this->printerIp, $this->printerPort, $errno, $errstr, 5);
        if (!$socket) return false;
        
        fwrite($socket, $data);
        fclose($socket);
        return true;
    }
    
    private function padRight(string $text, int $width): string {
        $len = mb_strlen($text);
        return $len >= $width ? $text : $text . str_repeat(" ", $width - $len);
    }
    
    // Cron job: retry failed prints every 30 seconds
    public static function processQueue(): void {
        $pending = DB::table('kds_print_queue')
            ->where('status', 'PENDING')
            ->where('retry_count', '<', 5)
            ->get();
        
        foreach ($pending as $job) {
            $station = KDSStation::find($job->station_id);
            $service = new self($station->printer_ip, $station->printer_port, $station->printer_type);
            
            $sent = $service->sendRaw($job->print_data);
            
            DB::table('kds_print_queue')
                ->where('id', $job->id)
                ->update([
                    'status' => $sent ? 'SENT' : 'PENDING',
                    'retry_count' => $job->retry_count + 1,
                    'sent_at' => $sent ? now() : null
                ]);
        }
    }
}
?>