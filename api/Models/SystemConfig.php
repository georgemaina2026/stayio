<?php

declare(strict_types=1);

namespace Stayio\Models;

use Stayio\Core\DB;
use Stayio\Core\Model;

/**
 * Runtime property settings.
 *
 * `business_date` deserves particular care: it is the property's operating date
 * and is advanced only by the night audit, never from the wall clock. A guest
 * checking in at 01:00 belongs to the previous business date, and room charges
 * must post against that, so anything date-sensitive reads it from here rather
 * than calling CURDATE().
 */
final class SystemConfig extends Model
{
    protected static string $table = 'system_config';

    /** Request-scoped cache: these values are read many times per request. */
    private static ?array $cache = null;

    /**
     * @return array<string, string>
     */
    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $rows = DB::select('SELECT config_key, config_value FROM system_config');
        $map  = [];

        foreach ($rows as $row) {
            $map[(string) $row['config_key']] = (string) $row['config_value'];
        }

        return self::$cache = $map;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, string $value): void
    {
        DB::statement(
            'INSERT INTO system_config (config_key, config_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)',
            [$key, $value]
        );

        self::$cache = null;
    }

    /**
     * The property's current operating date as Y-m-d.
     *
     * Falls back to today only if the row is missing, which would mean the seed
     * never ran; that is preferable to returning null and having callers post
     * transactions with no date.
     */
    public static function businessDate(): string
    {
        $value = self::get('business_date');

        return $value !== null && $value !== '' ? substr($value, 0, 10) : date('Y-m-d');
    }

    public static function taxRate(): float
    {
        return (float) (self::get('tax_rate', '0') ?? '0');
    }

    public static function currency(): string
    {
        return self::get('property_currency', 'KES') ?? 'KES';
    }

    /**
     * The settings the client needs to render money, dates and labels
     * consistently with the server. Credentials are never included: the ITIMS
     * and OTA secrets live in their own tables for exactly that reason.
     *
     * @return array<string, mixed>
     */
    public static function clientSettings(): array
    {
        $all = self::all();

        $keys = [
            'property_name', 'property_code', 'property_address', 'property_phone',
            'property_email', 'property_website', 'property_currency', 'currency_symbol',
            'tax_rate', 'tax_label', 'service_charge_rate', 'business_date',
            'check_in_time', 'check_out_time', 'invoice_footer',
        ];

        $settings = [];

        foreach ($keys as $key) {
            $settings[$key] = $all[$key] ?? null;
        }

        // Numeric where the client will do arithmetic, so it never has to guess
        // whether it received "16.00" or 16.
        $settings['tax_rate']            = (float) ($settings['tax_rate'] ?? 0);
        $settings['service_charge_rate'] = (float) ($settings['service_charge_rate'] ?? 0);
        $settings['business_date']       = self::businessDate();

        return $settings;
    }
}
