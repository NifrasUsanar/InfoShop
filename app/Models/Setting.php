<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Class Settings
 * @package App\Models
 */

class Setting extends Model
{
    use HasFactory;

    protected $fillable = ['meta_key', 'meta_value'];

    public static function getMiscSettings()
    {
        $setting = self::where('meta_key', 'misc_settings')->first();
        if ($setting) {
            $decodedValue = json_decode($setting->meta_value, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decodedValue;
            }
        }
        return null;
    }

    /**
     * The public address of the shop - the one the setup codes carry.
     *
     * Null when the shop owner has not set one, so the launcher's local
     * address is used.
     */
    public static function getShopUrl(): ?string
    {
        $value = self::where('meta_key', 'shop_url')->value('meta_value');
        $value = is_string($value) ? trim($value) : '';

        return $value !== '' ? rtrim($value, '/') : null;
    }

    /**
     * Saves the public address of the shop. An empty address clears it.
     */
    public static function setShopUrl(?string $url): void
    {
        $url = $url !== null ? rtrim(trim($url), '/') : '';

        if ($url === '') {
            self::where('meta_key', 'shop_url')->delete();

            return;
        }

        self::updateOrCreate(
            ['meta_key' => 'shop_url'],
            ['meta_value' => $url]
        );
    }

    /**
     * The token the external scheduler (cron.org, cron) uses to run a backup.
     *
     * Made from the admin panel, not the .env, so the shop owner can rotate it
     * without a deployment. It is kept encrypted at rest.
     */
    public static function getBackupToken(): ?string
    {
        $value = self::where('meta_key', 'backup_token')->value('meta_value');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $token = Crypt::decryptString($value);
        } catch (\Throwable $e) {
            // A changed APP_KEY makes the old token unreadable. The admin panel
            // shows no token and the scheduler's old URL is refused until a
            // fresh one is generated.
            return null;
        }

        $token = trim($token);

        return $token !== '' ? $token : null;
    }

    /**
     * Saves a new backup automation token, or clears it when null/empty.
     */
    public static function setBackupToken(?string $token): void
    {
        $token = $token !== null ? trim($token) : '';

        if ($token === '') {
            self::where('meta_key', 'backup_token')->delete();

            return;
        }

        self::updateOrCreate(
            ['meta_key' => 'backup_token'],
            ['meta_value' => Crypt::encryptString($token)]
        );
    }

    /**
     * Retrieve modules as an array by splitting the comma-separated string
     *
     * @return array
     */
    public static function getModules()
    {
        $setting = self::where('meta_key', 'modules')->first();
        if ($setting) {
            return explode(',', $setting->meta_value);
        }
        return [];
    }
}
