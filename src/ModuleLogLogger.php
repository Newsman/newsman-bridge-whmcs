<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs;

/**
 * Writes what the NewsMAN client logs to the Module Log of WHMCS (logModuleCall(); shown in
 * the admin area when module logging is on). The client never logs the API key or the
 * parameters of a call; the key is also given to WHMCS as a string to hide.
 */
final class ModuleLogLogger
{
    private const QUIET = ['debug' => true, 'info' => true, 'notice' => true];

    /** @var bool */
    private $everyCall;

    /** @var callable */
    private $write;

    /** @var array<int, string> */
    private $hide;

    /**
     * @param bool               $everyCall False keeps the warnings and errors only (the calls that failed)
     * @param callable|null      $write     fn (string $module, string $action, $request, $response, $processed, array $hide);
     *                                      null for logModuleCall()
     * @param array<int, string> $hide      Strings WHMCS must hide in the log
     */
    public function __construct(bool $everyCall = false, ?callable $write = null, array $hide = [])
    {
        $this->everyCall = $everyCall;
        $this->write = $write ?? static function (string $module, string $action, $request, $response, $processed, array $hide): void {
            if (function_exists('logModuleCall')) {
                logModuleCall($module, $action, $request, $response, $processed, $hide);
            }
        };
        $this->hide = array_values(array_filter($hide, static function ($value): bool {
            return is_string($value) && '' !== $value;
        }));
    }

    /**
     * @param mixed                $level
     * @param mixed                $message
     * @param array<string, mixed> $context
     */
    public function log($level, $message, array $context = []): void
    {
        $level = is_scalar($level) ? strtolower((string) $level) : 'error';
        if (!$this->everyCall && isset(self::QUIET[$level])) {
            return;
        }
        $message = is_scalar($message) || (is_object($message) && method_exists($message, '__toString')) ? (string) $message : '';
        $details = [];
        foreach ($context as $key => $value) {
            if (!is_scalar($value) && null !== $value) {
                continue;
            }
            $placeholder = '{' . $key . '}';
            if (false !== strpos($message, $placeholder)) {
                $message = str_replace($placeholder, (string) $value, $message);
            }
            $details[$key] = $value;
        }
        $action = isset($details['operation']) && is_scalar($details['operation']) ? (string) $details['operation'] : $level;
        ($this->write)(AddonSettings::MODULE, $action, $details, $level . ': ' . $message, '', $this->hide);
    }
}
