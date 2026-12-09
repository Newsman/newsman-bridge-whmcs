<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs;

/**
 * Reads the settings of the addon as WHMCS saved them.
 *
 * NOT IN THE DEVELOPER DOCUMENTATION: WHMCS documents that the settings are handed to the
 * output function of an addon, not how other code (a hook) reads them. This class reads the
 * table WHMCS keeps them in, "tbladdonmodules" (columns module, setting, value), through the
 * documented database layer (WHMCS\Database\Capsule). Check it on your WHMCS version; if it
 * does not hold, give ClientProvider your own function that returns the settings.
 */
final class AddonSettings
{
    public const MODULE = 'newsman_sdk';

    /**
     * @return array<string, string> Setting => value; empty when the table cannot be read
     */
    public static function load(string $module = self::MODULE): array
    {
        if (!class_exists('WHMCS\Database\Capsule')) {
            return [];
        }
        $settings = [];
        try {
            foreach (\WHMCS\Database\Capsule::table('tbladdonmodules')->where('module', $module)->get() as $row) {
                $row = (array) $row;
                if (isset($row['setting'])) {
                    $settings[(string) $row['setting']] = (string) ($row['value'] ?? '');
                }
            }
        } catch (\Throwable $exception) {
            return [];
        }

        return $settings;
    }
}
