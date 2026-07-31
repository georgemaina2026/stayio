<?php 

public function generateDepositSchedule(int $eventId): void {
    $event = Event::findOrFail($eventId);
    
    $schedule = [
        ['description' => 'Initial Deposit', 'percent' => 30, 'days_before' => 90],
        ['description' => '2nd Deposit', 'percent' => 40, 'days_before' => 30],
        ['description' => 'Final Payment', 'percent' => 30, 'days_before' => 7]
    ];
    
    foreach ($schedule as $i => $dep) {
        EventDeposit::create([
            'event_id' => $eventId,
            'deposit_number' => $i + 1,
            'description' => $dep['description'],
            'percent_due' => $dep['percent'],
            'amount_due' => $event->total_value * ($dep['percent'] / 100),
            'due_date' => (new DateTime($event->event_start))->modify("-{$dep['days_before']} days")
        ]);
    }
}