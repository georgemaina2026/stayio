<?php
// app/Services/NightAuditService.php

class NightAuditService {
    
    public function runNightAudit(int $userId): array {
        $businessDate = $this->getCurrentBusinessDate();
        $newBusinessDate = (new DateTime($businessDate))->modify('+1 day')->format('Y-m-d');
        $results = [];
        
        DB::beginTransaction();
        try {
            // STEP 1: Validation
            $check = DB::selectOne('CALL sp_night_audit_check_open_txns(?, @has_errors, @error_msg)', [$businessDate]);
            $errors = DB::selectOne('SELECT @has_errors as has_errors, @error_msg as error_msg');
            
            if ($errors->has_errors) {
                throw new \Exception("Pre-audit errors: " . $errors->error_msg);
            }
            $results['validation'] = 'PASSED';
            
            // STEP 2: Post room charges
            $postResult = DB::selectOne('CALL sp_night_audit_post_room_charges(?, @posted, @revenue)', [$businessDate]);
            $postStats = DB::selectOne('SELECT @posted as posted, @revenue as revenue');
            $results['room_charges'] = [
                'posted' => $postStats->posted,
                'revenue' => $postStats->revenue
            ];
            
            // STEP 3: No-shows
            $nsResult = DB::selectOne('CALL sp_night_audit_process_no_shows(?, @ns_count)', [$businessDate]);
            $nsStats = DB::selectOne('SELECT @ns_count as count');
            $results['no_shows'] = $nsStats->count;
            
            // STEP 4: Roll availability
            DB::statement('CALL sp_night_audit_roll_availability(?)', [$newBusinessDate]);
            $results['availability'] = 'ROLLED';
            
            // STEP 5: Update system business date
            SystemConfig::where('key', 'business_date')->update(['value' => $newBusinessDate]);
            
            // STEP 6: Audit log
            NightAuditLog::create([
                'run_date' => now(),
                'run_by' => $userId,
                'business_date' => $businessDate,
                'new_business_date' => $newBusinessDate,
                'results_json' => json_encode($results),
                'status' => 'COMPLETED'
            ]);
            
            DB::commit();
            
            // STEP 7: Generate reports (async queue)
            dispatch(new GenerateNightAuditReports($businessDate));
            
            return $results;
            
        } catch (\Exception $e) {
            DB::rollBack();
            
            NightAuditLog::create([
                'run_date' => now(),
                'run_by' => $userId,
                'business_date' => $businessDate,
                'results_json' => json_encode(['error' => $e->getMessage()]),
                'status' => 'FAILED'
            ]);
            
            throw $e;
        }
    }
    
    private function getCurrentBusinessDate(): string {
        return SystemConfig::where('key', 'business_date')->value('value') ?? date('Y-m-d');
    }
}
?>