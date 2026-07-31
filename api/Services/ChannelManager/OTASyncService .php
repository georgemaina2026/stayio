<?php

class OTASyncService {
    
    public function syncAll(): void {
        $this->syncBookingCom();
        $this->syncExpedia();
        $this->pushAvailabilityToAll();
    }
    
    public function syncBookingCom(): void {
        $service = new BookingComService();
        $reservations = $service->fetchReservations();
        
        foreach ($reservations as $res) {
            // Deduplicate
            if (OTAReservation::where('ota_reference', $res['ota_reference'])->exists()) {
                continue;
            }
            
            // Map room type
            $mapping = OTAMapping::where('ota_name', 'BOOKINGCOM')
                ->where('ota_room_id', $res['room_type_id'])
                ->first();
            
            if (!$mapping) {
                OTAReservation::create([
                    'ota_name' => 'BOOKINGCOM',
                    'ota_reference' => $res['ota_reference'],
                    'raw_xml' => json_encode($res),
                    'status' => 'FAILED'
                ]);
                continue;
            }
            
            // Create internal reservation
            $internalRes = $this->createInternalReservation($res, $mapping);
            
            OTAReservation::create([
                'ota_name' => 'BOOKINGCOM',
                'ota_reference' => $res['ota_reference'],
                'internal_reservation_id' => $internalRes->id,
                'raw_xml' => json_encode($res),
                'status' => 'IMPORTED',
                'imported_at' => now()
            ]);
        }
    }
    
    private function createInternalReservation(array $otaRes, OTAMapping $mapping): Reservation {
        $guest = Guest::firstOrCreate(
            ['email' => $otaRes['guest_email']],
            [
                'first_name' => explode(' ', $otaRes['guest_name'])[0],
                'last_name' => explode(' ', $otaRes['guest_name'])[1] ?? '',
                'phone' => $otaRes['guest_phone']
            ]
        );
        
        $res = Reservation::create([
            'guest_id' => $guest->id,
            'booking_source' => 'OTA',
            'ota_reference' => $otaRes['ota_reference'],
            'check_in' => $otaRes['check_in'],
            'check_out' => $otaRes['check_out'],
            'status' => 'CONFIRMED',
            'num_adults' => $otaRes['guest_count'],
            'special_requests' => $otaRes['special_requests']
        ]);
        
        ReservationRoom::create([
            'reservation_id' => $res->id,
            'room_type_id' => $mapping->internal_room_type_id,
            'rate_plan_id' => $mapping->internal_rate_plan_id,
            'room_rate' => $otaRes['total_price'] / ((strtotime($otaRes['check_out']) - strtotime($otaRes['check_in'])) / 86400)
        ]);
        
        // Auto-assign room if available
        $this->autoAssignRoom($res, $mapping->internal_room_type_id);
        
        return $res;
    }
    
    public function pushAvailabilityToAll(): void {
        $roomTypes = RoomType::where('is_active', true)->get();
        $businessDate = SystemConfig::getBusinessDate();
        
        foreach ($roomTypes as $rt) {
            $availData = [];
            for ($i = 0; $i < 365; $i++) {
                $date = (new DateTime($businessDate))->modify("+$i days")->format('Y-m-d');
                $control = AvailabilityControl::where('room_type_id', $rt->id)
                    ->where('control_date', $date)
                    ->first();
                
                if ($control) {
                    $availData[] = [
                        'ota_room_id' => $rt->otaMappings->firstWhere('ota_name', 'BOOKINGCOM')->ota_room_id ?? null,
                        'date' => $date,
                        'rate' => $control->rate_override ?? $rt->base_rate,
                        'rooms_to_sell' => max(0, $control->total_rooms - $control->sold_rooms),
                        'min_stay' => $control->min_stay_override ?? 1,
                        'closed' => $control->stop_sell
                    ];
                }
            }
            
            // Push to Booking.com in batches of 31 days
            foreach (array_chunk($availData, 31) as $chunk) {
                $service = new BookingComService();
                $service->pushAvailability($chunk);
            }
        }
    }
}