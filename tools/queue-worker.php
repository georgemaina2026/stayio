<?php
/**
 * Background work, for cron.
 *
 *     php tools/queue-worker.php itims
 *     php tools/queue-worker.php ota
 *     php tools/queue-worker.php housekeeping
 *
 * Deliberately a CLI entry point rather than a cron job that curls an API
 * endpoint. Those endpoints require a bearer token, which would mean storing a
 * long-lived credential in a crontab and keeping it valid; calling the services
 * directly avoids inventing a second authentication path for the machine's own
 * scheduled work.
 *
 * Each task is independent and safe to re-run: nothing here assumes it is the
 * first attempt, because on shared hosting a run can be killed mid-way by
 * max_execution_time and the next tick has to be able to pick up.
 *
 * Exit codes: 0 did something or had nothing to do, 1 failed.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/api/bootstrap.php';

use Stayio\Core\DB;
use Stayio\Models\SystemConfig;
use Stayio\Services\ChannelManager\OTAService;
use Stayio\Services\HousekeepingService;
use Stayio\Services\ITIMSService;

$task = $argv[1] ?? '';

/**
 * Timestamped line to stdout, which cron mails or logs.
 */
function say(string $message): void
{
    fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . '] ' . $message . PHP_EOL);
}

/**
 * The system user, for anything that records who acted.
 *
 * Scheduled work has no signed-in operator, and attributing it to whoever
 * happened to configure the cron would be misleading in the audit trail.
 */
function systemUserId(): int
{
    $row = DB::selectOne("SELECT id FROM users WHERE username = 'admin' ORDER BY id LIMIT 1");

    return (int) ($row['id'] ?? 1);
}

try {
    switch ($task) {
        case 'itims':
            $result = (new ITIMSService())->flush();

            say(sprintf(
                'ITIMS: %d due, %d sent, %d failed.',
                $result['attempted'],
                $result['sent'],
                $result['failed']
            ));

            // A failure here is expected and already recorded with a backoff on
            // each row, so it is not a worker failure.
            break;

        case 'ota':
            $ota = new OTAService();

            // Import anything the channels have posted but that has not been
            // mapped onto a reservation yet.
            $pending = $ota->inbox('PENDING');
            $imported = 0;
            $failed = 0;

            foreach ($pending as $row) {
                try {
                    $ota->import((int) $row['id'], systemUserId());
                    $imported++;
                } catch (Throwable $e) {
                    // The payload is kept and the reason stored on the row, so
                    // a mapping that is not set up yet can be retried later.
                    $failed++;
                    say('  ' . $row['ota_reference'] . ': ' . $e->getMessage());
                }
            }

            say(sprintf(
                'OTA: %d pending, %d imported, %d need attention.',
                count($pending),
                $imported,
                $failed
            ));
            break;

        case 'housekeeping':
            // Builds the day's task list if the night audit has not already.
            $result = (new HousekeepingService())
                ->generateForDate(SystemConfig::businessDate(), systemUserId());

            say(sprintf('Housekeeping: %d task(s) created.', $result['created']));
            break;

        default:
            fwrite(STDERR, "Usage: php tools/queue-worker.php <itims|ota|housekeeping>\n");
            exit(1);
    }

    exit(0);
} catch (Throwable $e) {
    // Rolled back explicitly: a worker killed by max_execution_time mid-write
    // would otherwise leave a transaction open until the connection drops.
    DB::rollBack();

    fwrite(STDERR, '[' . date('Y-m-d H:i:s') . '] ' . $task . ' failed: '
        . $e->getMessage() . PHP_EOL);

    exit(1);
}
