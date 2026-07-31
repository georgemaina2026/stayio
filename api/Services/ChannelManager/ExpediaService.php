<?php

class ExpediaService {
    
    private $endpoint = 'https://services.expediapartnercentral.com/eqc/report';
    private $username;
    private $password;
    private $hotelId;
    
    public function fetchReservations(): array {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
        <BookingRetrievalRQ xmlns="http://www.expediaconnect.com/EQC/BR/2014/01">
            <Authentication username="' . $this->username . '" password="' . $this->password . '"/>
            <Hotel id="' . $this->hotelId . '"/>
        </BookingRetrievalRQ>';
        
        $response = $this->postXml($this->endpoint, $xml);
        return $this->parseExpediaReservations($response);
    }
    
    public function confirmBooking(string $bookingId): bool {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>
        <BookingConfirmRQ xmlns="http://www.expediaconnect.com/EQC/BC/2007/09">
            <Authentication username="' . $this->username . '" password="' . $this->password . '"/>
            <Hotel id="' . $this->hotelId . '"/>
            <BookingConfirmNumbers>
                <BookingConfirmNumber bookingID="' . $bookingId . '" bookingType="Book" confirmNumber="' . uniqid('CONF-') . '"/>
            </BookingConfirmNumbers>
        </BookingConfirmRQ>';
        
        $response = $this->postXml($this->endpoint, $xml);
        return strpos($response, 'success="true"') !== false;
    }
}