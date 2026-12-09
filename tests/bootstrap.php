<?php

declare(strict_types=1);

// Stand-ins for the parts of WHMCS the module files name. WHMCS is closed software and is not
// here: these let the files load, they cannot tell whether WHMCS really behaves that way.

namespace WHMCS\Module\Contracts {
    interface SenderModuleInterface {}
}

namespace WHMCS\Module\MailSender {
    trait DescriptionTrait {}
}

namespace {
    require dirname(__DIR__) . '/vendor/autoload.php';

    define('WHMCS', true);

    /** @var array<int, array<int, mixed>> */
    $GLOBALS['newsman_test_module_log'] = [];

    function logModuleCall($module, $action, $request, $response, $processed = '', $hide = [])
    {
        $GLOBALS['newsman_test_module_log'][] = [$module, $action, $request, $response, $processed, $hide];
    }

    require dirname(__DIR__) . '/modules/addons/newsman_sdk/newsman_sdk.php';
    require dirname(__DIR__) . '/modules/mail/NewsmanSdk/NewsmanSdk.php';
}
