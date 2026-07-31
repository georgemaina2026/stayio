<?php
/**
 * HOSPITALITY MANAGEMENT SYSTEM — BACKGROUND JOB QUEUE
 * MySQL-based job queue with retry logic, priority, and workers
 * 
 * Usage:
 *   php cron.php --queue=default --worker=worker-1
 *   php cron.php --queue=ota --worker=worker-2 --max-jobs=10
 */

// ============================================================
// 1. JOB QUEUE SERVICE
// ============================================================

class JobQueueService {

    private PDO $db;
    private string $workerId;
    private int $maxAttempts;
    private int $retryDelaySeconds;

    public function __construct(PDO $db, string $workerId = 'default-worker') {
        $this->db = $db;
        $this->workerId = $workerId;
        $this->maxAttempts = 3;
        $this->retryDelaySeconds = 60;
    }

    /**
     * Dispatch a new job to the queue
     */
    public function dispatch(string $jobClass, array $payload = [], string $queue = 'default', int $priority = 5, int $delaySeconds = 0): int {
        $availableAt = date('Y-m-d H:i:s', time() + $delaySeconds);

        $stmt = $this->db->prepare("
            INSERT INTO job_queue (queue, job_class, job_payload, priority, max_attempts, available_at)
            VALUES (:queue, :job_class, :payload, :priority, :max_attempts, :available_at)
        ");

        $stmt->execute([
            ':queue' => $queue,
            ':job_class' => $jobClass,
            ':payload' => json_encode($payload),
            ':priority' => max(1, min(10, $priority)),
            ':max_attempts' => $this->maxAttempts,
            ':available_at' => $availableAt
        ]);

        return (int)$this->db->lastInsertId();
    }

    /**
     * Reserve the next available job
     */
    public function reserve(string $queue = 'default'): ?array {
        $this->db->beginTransaction();

        try {
            // Use SELECT FOR UPDATE to prevent race conditions between workers
            $stmt = $this->db->prepare("
                SELECT * FROM job_queue
                WHERE queue = :queue
                AND reserved_at IS NULL
                AND available_at <= NOW()
                AND failed_at IS NULL
                AND attempts < max_attempts
                ORDER BY priority ASC, id ASC
                LIMIT 1
                FOR UPDATE SKIP LOCKED
            ");

            $stmt->execute([':queue' => $queue]);
            $job = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$job) {
                $this->db->rollBack();
                return null;
            }

            // Mark as reserved
            $update = $this->db->prepare("
                UPDATE job_queue 
                SET reserved_at = NOW(), reserved_by = :worker, attempts = attempts + 1
                WHERE id = :id AND reserved_at IS NULL
            ");

            $update->execute([':worker' => $this->workerId, ':id' => $job['id']]);

            if ($update->rowCount() === 0) {
                // Another worker grabbed it
                $this->db->rollBack();
                return null;
            }

            $this->db->commit();
            $job['job_payload'] = json_decode($job['job_payload'], true);
            return $job;

        } catch (\Exception $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Mark job as completed
     */
    public function complete(int $jobId): void {
        $stmt = $this->db->prepare("
            UPDATE job_queue 
            SET completed_at = NOW(), reserved_at = NULL, reserved_by = NULL
            WHERE id = :id
        ");
        $stmt->execute([':id' => $jobId]);
    }

    /**
     * Mark job as failed — will retry or move to dead letter queue
     */
    public function fail(int $jobId, string $errorMessage): void {
        $stmt = $this->db->prepare("SELECT * FROM job_queue WHERE id = :id");
        $stmt->execute([':id' => $jobId]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$job) return;

        $attempts = (int)$job['attempts'];
        $maxAttempts = (int)$job['max_attempts'];

        if ($attempts >= $maxAttempts) {
            // Move to failed jobs table
            $this->moveToFailed($job, $errorMessage);

            // Delete from main queue
            $del = $this->db->prepare("DELETE FROM job_queue WHERE id = :id");
            $del->execute([':id' => $jobId]);
        } else {
            // Release back to queue with exponential backoff
            $delay = $this->retryDelaySeconds * pow(2, $attempts - 1);
            $availableAt = date('Y-m-d H:i:s', time() + $delay);

            $upd = $this->db->prepare("
                UPDATE job_queue 
                SET reserved_at = NULL, reserved_by = NULL, available_at = :available_at, error_message = :error
                WHERE id = :id
            ");
            $upd->execute([
                ':available_at' => $availableAt,
                ':error' => $errorMessage,
                ':id' => $jobId
            ]);
        }
    }

    private function moveToFailed(array $job, string $errorMessage): void {
        $stmt = $this->db->prepare("
            INSERT INTO job_queue_failed (queue, job_class, job_payload, attempts, error_message)
            VALUES (:queue, :job_class, :payload, :attempts, :error)
        ");
        $stmt->execute([
            ':queue' => $job['queue'],
            ':job_class' => $job['job_class'],
            ':payload' => $job['job_payload'],
            ':attempts' => $job['attempts'],
            ':error' => $errorMessage
        ]);
    }

    /**
     * Retry a failed job manually
     */
    public function retryFailed(int $failedJobId): ?int {
        $stmt = $this->db->prepare("SELECT * FROM job_queue_failed WHERE id = :id");
        $stmt->execute([':id' => $failedJobId]);
        $job = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$job) return null;

        $newId = $this->dispatch(
            $job['job_class'],
            json_decode($job['job_payload'], true),
            $job['queue'],
            1 // High priority for retries
        );

        // Remove from failed
        $del = $this->db->prepare("DELETE FROM job_queue_failed WHERE id = :id");
        $del->execute([':id' => $failedJobId]);

        return $newId;
    }

    /**
     * Get queue statistics
     */
    public function stats(string $queue = 'default'): array {
        $stats = $this->db->prepare("
            SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN reserved_at IS NULL AND available_at <= NOW() THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN available_at > NOW() THEN 1 ELSE 0 END) as delayed
            FROM job_queue
            WHERE queue = :queue
        ");
        $stats->execute([':queue' => $queue]);

        $failed = $this->db->prepare("SELECT COUNT(*) as count FROM job_queue_failed WHERE queue = :queue");
        $failed->execute([':queue' => $queue]);

        return [
            'queue' => $queue,
            'total' => (int)$stats->fetchColumn(),
            'processing' => (int)$stats->fetchColumn(1),
            'pending' => (int)$stats->fetchColumn(2),
            'delayed' => (int)$stats->fetchColumn(3),
            'failed' => (int)$failed->fetchColumn()
        ];
    }

    /**
     * Prune completed jobs older than N days
     */
    public function prune(int $days = 7): int {
        $stmt = $this->db->prepare("
            DELETE FROM job_queue 
            WHERE completed_at IS NOT NULL 
            AND completed_at < DATE_SUB(NOW(), INTERVAL :days DAY)
        ");
        $stmt->execute([':days' => $days]);
        return $stmt->rowCount();
    }
}

// ============================================================
// 2. BASE JOB CLASS
// ============================================================

abstract class Job {
    protected array $payload;
    protected PDO $db;
    protected JobQueueService $queue;

    public function __construct(array $payload, PDO $db, JobQueueService $queue) {
        $this->payload = $payload;
        $this->db = $db;
        $this->queue = $queue;
    }

    abstract public function handle(): void;

    public function getPayload(): array {
        return $this->payload;
    }
}

// ============================================================
// 3. CONCRETE JOB IMPLEMENTATIONS
// ============================================================

/**
 * Sync OTA availability and fetch reservations
 */
class OTASyncJob extends Job {
    public function handle(): void {
        $otaName = $this->payload['ota'] ?? 'all';

        $syncService = new OTASyncService($this->db);

        if ($otaName === 'all' || $otaName === 'bookingcom') {
            $syncService->syncBookingCom();
            $syncService->pushAvailabilityToAll();
        }

        if ($otaName === 'all' || $otaName === 'expedia') {
            $syncService->syncExpedia();
        }

        // Log success
        error_log("[Job] OTA sync completed for: $otaName");
    }
}

/**
 * Send guest data to ITIMS (government tourism system)
 */
class ITIMSSyncJob extends Job {
    public function handle(): void {
        $logId = $this->payload['log_id'] ?? null;
        $reservationId = $this->payload['reservation_id'] ?? null;

        $itimsService = new ITIMSService($this->db);

        if ($logId) {
            // Retry specific failed log
            $itimsService->retryLog($logId);
        } elseif ($reservationId) {
            // Submit specific reservation
            $reservation = Reservation::find($reservationId);
            if ($reservation) {
                $itimsService->submitGuest($reservation);
            }
        } else {
            // Bulk sync all pending
            $itimsService->syncPending();
        }

        error_log("[Job] ITIMS sync completed");
    }
}

/**
 * Generate night audit reports (PDF/Excel)
 */
class NightAuditReportJob extends Job {
    public function handle(): void {
        $businessDate = $this->payload['business_date'];
        $reportTypes = $this->payload['reports'] ?? ['revenue', 'occupancy', 'folio_summary'];

        $reportService = new ReportService($this->db);

        foreach ($reportTypes as $type) {
            $filePath = $reportService->generate($type, $businessDate);

            // Store report reference for download
            $stmt = $this->db->prepare("
                INSERT INTO generated_reports (type, business_date, file_path, generated_at)
                VALUES (:type, :date, :path, NOW())
            ");
            $stmt->execute([
                ':type' => $type,
                ':date' => $businessDate,
                ':path' => $filePath
            ]);
        }

        error_log("[Job] Night audit reports generated for $businessDate");
    }
}

/**
 * Retry failed KDS printer jobs
 */
class KDSPrintJob extends Job {
    public function handle(): void {
        $printerService = new KitchenPrinterService();
        $printerService->processQueue();
        error_log("[Job] KDS print queue processed");
    }
}

/**
 * Send email/SMS notifications
 */
class NotificationJob extends Job {
    public function handle(): void {
        $type = $this->payload['type']; // email, sms, push
        $recipient = $this->payload['recipient'];
        $message = $this->payload['message'];

        switch ($type) {
            case 'email':
                // Use PHPMailer or similar
                mail($recipient, $this->payload['subject'] ?? 'Notification', $message);
                break;
            case 'sms':
                // Integrate with Twilio or local SMS gateway
                // SMSService::send($recipient, $message);
                break;
            case 'push':
                // Web push notification via SSE
                KDSSSEService::broadcastToUser($recipient, $message);
                break;
        }

        error_log("[Job] Notification sent to $recipient");
    }
}

/**
 * Auto-cancel unpaid tentative event bookings
 */
class EventCleanupJob extends Job {
    public function handle(): void {
        $days = $this->payload['days_before'] ?? 30;

        $stmt = $this->db->prepare("
            SELECT e.id FROM events e
            LEFT JOIN event_deposits ed ON ed.event_id = e.id AND ed.status = 'PAID'
            WHERE e.status = 'TENTATIVE'
            AND e.event_start <= DATE_ADD(NOW(), INTERVAL :days DAY)
            AND ed.id IS NULL
        ");
        $stmt->execute([':days' => $days]);

        $cancelled = 0;
        while ($event = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $upd = $this->db->prepare("
                UPDATE events SET status = 'CANCELLED', updated_at = NOW() WHERE id = :id
            ");
            $upd->execute([':id' => $event['id']]);
            $cancelled++;
        }

        error_log("[Job] Auto-cancelled $cancelled tentative events");
    }
}

// ============================================================
// 4. WORKER / CRON RUNNER
// ============================================================

class QueueWorker {

    private JobQueueService $queue;
    private PDO $db;
    private string $queueName;
    private int $maxJobs;
    private int $timeout;
    private bool $shouldStop = false;

    public function __construct(PDO $db, string $workerId, string $queueName = 'default', int $maxJobs = 0, int $timeout = 60) {
        $this->db = $db;
        $this->queue = new JobQueueService($db, $workerId);
        $this->queueName = $queueName;
        $this->maxJobs = $maxJobs;
        $this->timeout = $timeout;
    }

    public function run(): void {
        $processed = 0;
        $startTime = time();

        echo "[Worker] Started on queue: {$this->queueName}\n";

        while (!$this->shouldStop) {
            // Check timeout
            if ((time() - $startTime) >= $this->timeout) {
                echo "[Worker] Timeout reached. Stopping.\n";
                break;
            }

            // Check max jobs
            if ($this->maxJobs > 0 && $processed >= $this->maxJobs) {
                echo "[Worker] Max jobs ($processed) reached. Stopping.\n";
                break;
            }

            $job = $this->queue->reserve($this->queueName);

            if (!$job) {
                // No jobs available, sleep briefly
                sleep(2);
                continue;
            }

            echo "[Worker] Processing job #{$job['id']}: {$job['job_class']}\n";

            try {
                $jobInstance = $this->resolveJob($job);
                $jobInstance->handle();

                $this->queue->complete((int)$job['id']);
                $processed++;
                echo "[Worker] Job #{$job['id']} completed\n";

            } catch (\Exception $e) {
                echo "[Worker] Job #{$job['id']} failed: " . $e->getMessage() . "\n";
                $this->queue->fail((int)$job['id'], $e->getMessage());
            }
        }

        echo "[Worker] Stopped. Processed $processed jobs.\n";
    }

    private function resolveJob(array $job): Job {
        $className = $job['job_class'];
        $payload = $job['job_payload'];

        if (!class_exists($className)) {
            throw new \Exception("Job class not found: $className");
        }

        return new $className($payload, $this->db, $this->queue);
    }

    public function stop(): void {
        $this->shouldStop = true;
    }
}

// ============================================================
// 5. CLI ENTRY POINT (cron.php)
// ============================================================

if (php_sapi_name() === 'cli') {
    // Parse CLI arguments
    $options = getopt('', ['queue:', 'worker:', 'max-jobs:', 'timeout:']);

    $queue = $options['queue'] ?? 'default';
    $workerId = $options['worker'] ?? gethostname() . '-' . getmypid();
    $maxJobs = (int)($options['max-jobs'] ?? 0);
    $timeout = (int)($options['timeout'] ?? 60);

    // Database connection
    $db = new PDO(
        'mysql:host=localhost;dbname=hospitality_db;charset=utf8mb4',
        'db_user',
        'db_password',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $worker = new QueueWorker($db, $workerId, $queue, $maxJobs, $timeout);

    // Graceful shutdown on SIGTERM/SIGINT
    if (function_exists('pcntl_signal')) {
        pcntl_signal(SIGTERM, function() use ($worker) { $worker->stop(); });
        pcntl_signal(SIGINT, function() use ($worker) { $worker->stop(); });
    }

    $worker->run();
}

// ============================================================
// 6. HELPER: DISPATCH FROM APPLICATION CODE
// ============================================================

/**
 * Example usage in controllers:
 * 
 * // After night audit completes
 * JobDispatcher::dispatch(new NightAuditReportJob([
 *     'business_date' => '2026-07-26',
 *     'reports' => ['revenue', 'occupancy']
 * ]), 'reports', 1);
 * 
 * // When reservation is created
 * JobDispatcher::dispatch(new ITIMSSyncJob([
 *     'reservation_id' => $reservation->id
 * ]), 'itims', 2);
 * 
 * // Scheduled OTA sync every 5 minutes
 * JobDispatcher::dispatch(new OTASyncJob(['ota' => 'all']), 'ota', 3);
 */

class JobDispatcher {

    private static ?JobQueueService $queue = null;

    public static function init(PDO $db): void {
        self::$queue = new JobQueueService($db, 'app-dispatcher');
    }

    public static function dispatch(Job $job, string $queue = 'default', int $priority = 5, int $delay = 0): int {
        if (!self::$queue) {
            throw new \Exception('JobDispatcher not initialized. Call init() first.');
        }

        return self::$queue->dispatch(
            get_class($job),
            $job->getPayload(),
            $queue,
            $priority,
            $delay
        );
    }
}

// ============================================================
// 7. CRONTAB SCHEDULE RECOMMENDATIONS
// ============================================================

/*
# /etc/crontab or crontab -e

# OTA sync every 5 minutes
*/5 * * * * /usr/bin/php /var/www/hospitality/cron.php --queue=ota --worker=ota-1 --max-jobs=5 --timeout=240 >> /var/log/hms/ota.log 2>&1

# ITIMS sync every 15 minutes
*/15 * * * * /usr/bin/php /var/www/hospitality/cron.php --queue=itims --worker=itims-1 --max-jobs=20 --timeout=300 >> /var/log/hms/itims.log 2>&1

# KDS print queue every 30 seconds (use a loop script or systemd timer)
* * * * * /usr/bin/php /var/www/hospitality/cron.php --queue=kds-print --worker=printer-1 --max-jobs=50 --timeout=55 >> /var/log/hms/kds-print.log 2>&1

# Night audit reports (triggered after audit run, but worker always ready)
0 3 * * * /usr/bin/php /var/www/hospitality/cron.php --queue=reports --worker=reports-1 --max-jobs=10 --timeout=600 >> /var/log/hms/reports.log 2>&1

# Event cleanup daily
0 2 * * * /usr/bin/php /var/www/hospitality/cron.php --queue=events --worker=events-1 --max-jobs=5 --timeout=120 >> /var/log/hms/events.log 2>&1

# Prune old completed jobs weekly
0 4 * * 0 /usr/bin/php -r "require '/var/www/hospitality/config/database.php'; \$q = new JobQueueService(\$db, 'pruner'); echo 'Pruned ' . \$q->prune(7) . ' jobs\n';" >> /var/log/hms/prune.log 2>&1

*/

// ============================================================
// 8. SYSTEMD SERVICE EXAMPLE (for always-on workers)
// ============================================================

/*
# /etc/systemd/system/hms-worker@.service
[Unit]
Description=HMS Queue Worker %i
After=mysql.service

[Service]
Type=simple
User=www-data
Group=www-data
WorkingDirectory=/var/www/hospitality
ExecStart=/usr/bin/php cron.php --queue=%i --worker=%i-1 --timeout=0
Restart=always
RestartSec=5

[Install]
WantedBy=multi-user.target

# Enable:
# systemctl enable hms-worker@default
# systemctl enable hms-worker@ota
# systemctl enable hms-worker@itims
# systemctl start hms-worker@default
*/
