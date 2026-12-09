<?php

/**
 * Loads the packages of the addon (run "composer install" in this folder) and gives the code
 * of your WHMCS two functions:
 *
 *     newsman_sdk_provider()   the object that builds the client (isConfigured(), get())
 *     newsman_sdk_client()     the NewsMAN API client with the account of the addon
 *
 * Returns false when the packages are not installed.
 */
if (!defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

if (!class_exists('Newsman\Bridge\Whmcs\ClientProvider')) {
    if (!is_file(__DIR__ . '/vendor/autoload.php')) {
        return false;
    }
    require_once __DIR__ . '/vendor/autoload.php';
}

if (!function_exists('newsman_sdk_provider')) {
    /**
     * @return Newsman\Bridge\Whmcs\ClientProvider
     */
    function newsman_sdk_provider()
    {
        static $provider = null;
        if (null === $provider) {
            $provider = new Newsman\Bridge\Whmcs\ClientProvider();
        }

        return $provider;
    }

    /**
     * @return Newsman\Sdk\Client
     *
     * @throws Newsman\Sdk\Exception\InvalidArgumentException When the account is not set
     */
    function newsman_sdk_client()
    {
        return newsman_sdk_provider()->get();
    }
}

return true;
