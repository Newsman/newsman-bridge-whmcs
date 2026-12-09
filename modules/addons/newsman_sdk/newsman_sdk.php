<?php

/**
 * NewsMAN SDK: an addon module of WHMCS that holds the NewsMAN account and gives the API
 * client of the NewsMAN PHP SDK to your hooks and modules.
 *
 * Written from the public WHMCS developer documentation; not run in WHMCS.
 */
if (!defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

/**
 * @return array<string, mixed>
 */
function newsman_sdk_config()
{
    return [
        'name' => 'NewsMAN SDK',
        'description' => 'The NewsMAN account for your hooks and modules: the API client of the NewsMAN PHP SDK.',
        'version' => '1.0.0',
        'author' => 'NewsMAN',
        'fields' => [
            'user_id' => [
                'FriendlyName' => 'User ID',
                'Type' => 'text',
                'Size' => '25',
                'Description' => 'Your NewsMAN user ID (NewsMAN > Settings > API).',
            ],
            'api_key' => [
                'FriendlyName' => 'API key',
                'Type' => 'password',
                'Size' => '50',
                'Description' => 'Your NewsMAN API key.',
            ],
            'user_agent_suffix' => [
                'FriendlyName' => 'Name in the calls',
                'Type' => 'text',
                'Size' => '25',
                'Default' => 'whmcs',
                'Description' => 'Names this installation in the calls to NewsMAN, for example my-company/1.0.',
            ],
            'log_calls' => [
                'FriendlyName' => 'Log every call',
                'Type' => 'yesno',
                'Description' => 'Off: only the calls that failed are written to the Module Log.',
            ],
        ],
    ];
}

/**
 * @return array<string, string>
 */
function newsman_sdk_activate()
{
    return ['status' => 'success', 'description' => 'NewsMAN SDK is active. Set the user ID and the API key in its configuration.'];
}

/**
 * @return array<string, string>
 */
function newsman_sdk_deactivate()
{
    return ['status' => 'success', 'description' => 'NewsMAN SDK is not active any more. Nothing was changed in NewsMAN.'];
}

/**
 * The page of the addon in the admin area: whether the account is set, and a connection test.
 *
 * @param array<string, mixed> $vars The settings of the addon and "modulelink"
 */
function newsman_sdk_output($vars)
{
    $escape = static function ($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    };
    if (false === (require __DIR__ . '/autoload.php')) {
        echo '<p>The packages of the addon are not installed: run <code>composer install</code> in <code>modules/addons/newsman_sdk</code>.</p>';

        return;
    }
    $provider = Newsman\Bridge\Whmcs\ClientProvider::fromArray((array) $vars);
    if (!$provider->isConfigured()) {
        echo '<p>The NewsMAN account is not set: fill in the user ID and the API key in the configuration of the addon.</p>';

        return;
    }
    echo '<p>The NewsMAN account is set (user ID ' . $escape($vars['user_id'] ?? '') . ').</p>';
    if (empty($_GET['newsman_test'])) {
        echo '<p><a class="btn btn-default" href="' . $escape(($vars['modulelink'] ?? '') . '&newsman_test=1') . '">Test the connection</a></p>';

        return;
    }
    try {
        $lists = $provider->get()->list()->all();
        echo '<p>NewsMAN answered: the account has ' . count($lists) . ' list(s).</p>';
    } catch (Newsman\Sdk\Exception\NewsmanException $exception) {
        echo '<p>NewsMAN did not accept the call: ' . $escape($exception->getMessage()) . '</p>';
    }
}
