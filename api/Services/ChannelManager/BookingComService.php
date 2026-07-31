<?php

// app/Services/ChannelManager/BookingComService.php

class BookingComService {
    
    private $endpoint = 'https://supply-xml.booking.com/hotels/xml/availability';
    private $username;
    private $password;
    private $hotelId;
    
    public function __construct() {
        $this->username = config('bookingcom.username');
        $this->password = config('bookingcom.password');
        $this->hotelId = config('bookingcom.hotel_id');
    }
    
    public function pushAvailability(array $roomTypeAvailabilities): bool {
        $xml = new SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><request></request>');
        $xml->addAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $xml->addAttribute('xsi:noNamespaceSchemaLocation', 'https://supply-xml.booking.com/hotels/xml/availability.xsd');
        
        $xml->addChild('username', $this->username);
        $xml->addChild('password', $this->password);
        $xml->addChild('hotel_id', $this->hotelId);
        
        foreach ($roomTypeAvailabilities as $avail) {
            $roomNode = $xml->addChild('room');
            $roomNode->addChild('id', $avail['ota_room_id']); // Booking.com room ID
            $roomNode->addChild('date', $avail['date']);
            $roomNode->addChild('rate', $avail['rate']);
            $roomNode->addChild('roomstosell', $avail['rooms_to_sell']);
            $roomNode->addChild('minimumstay', $avail['min_stay'] ?? 1);
            $roomNode->addChild('closed', $avail['closed'] ? 1 : 0);
        }
        
        $response = $this->postXml($this->endpoint, $xml->asXML());
        return $this->parseResponse($response);
    }
    
    public function fetchReservations(): array {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
        <request>
            <username>' . $this->username . '</username>
            <password>' . $this->password . '</password>
            <hotel_id>' . $this->hotelId . '</hotel_id>
        </request>';
        
        $response = $this->postXml('https://supply-xml.booking.com/hotels/xml/reservations', $xml);
        return $this->parseReservations($response);
    }
    
    private function postXml(string $url, string $xml): string {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/xml']);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        return $response;
    }
    
    private function parseReservations(string $xmlString): array {
        $xml = simplexml_load_string($xmlString);
        $reservations = [];
        
        foreach ($xml->reservation as $res) {
            $reservations[] = [
                'ota_reference' => (string)$res->id,
                'hotel_id' => (string)$res->hotel_id,
                'status' => (string)$res->status, // new, modified, cancelled
                'guest_name' => (string)$res->customer->first_name . ' ' . (string)$res->customer->last_name,
                'guest_email' => (string)$res->customer->email,
                'guest_phone' => (string)$res->customer->telephone,
                'check_in' => (string)$res->date,
                'check_out' => (string)$res->end_date,
                'room_type_id' => (string)$res->room->id,
                'room_type_name' => (string)$res->room->name,
                'guest_count' => (int)$res->numberofguests,
                'total_price' => (float)$res->totalprice,
                'currency' => (string)$res->totalprice['currency'],
                'booked_date' => (string)$res->booked_at,
                'special_requests' => (string)$res->remarks,
                'rate_plan_code' => (string)$res->room->rate_plan_code
            ];
        }
        
        return $reservations;
    }
}
?>