<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs;

use Newsman\Sdk\Client;
use Newsman\Sdk\ClientProviderInterface;
use Newsman\Sdk\Config;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Http\TransportInterface;

/**
 * Builds the NewsMAN API client from the settings of the addon: "user_id", "api_key",
 * "user_agent_suffix", "log_calls".
 *
 *     // from the values WHMCS hands to the addon (documented):
 *     $client = ClientProvider::fromArray($vars)->get();
 *     // in a hook, read from where WHMCS saved them (see AddonSettings):
 *     $client = (new ClientProvider())->get();
 *
 * A WHMCS installation has one account: the argument of get() and isConfigured() is not used.
 * It implements the interface the bridges of the other platforms share.
 */
final class ClientProvider implements ClientProviderInterface
{
    /** @var callable(): array<string, mixed> */
    private $settings;

    /** @var object|null */
    private $logger;

    /** @var TransportInterface|null */
    private $transport;

    /** @var array<string, Client> */
    private $clients = [];

    /**
     * @param callable|null           $settings  Returns the settings; null reads the ones WHMCS saved
     * @param object|null             $logger    Any object with a log($level, $message, array $context)
     *                                           method; null for the Module Log of WHMCS
     * @param TransportInterface|null $transport Sends the calls; null for the cURL of the SDK
     */
    public function __construct(?callable $settings = null, ?object $logger = null, ?TransportInterface $transport = null)
    {
        $this->settings = $settings ?? static function (): array {
            return AddonSettings::load();
        };
        $this->logger = $logger;
        $this->transport = $transport;
    }

    /**
     * @param array<string, mixed> $settings For example the $vars of the output function of the addon
     */
    public static function fromArray(array $settings, ?object $logger = null, ?TransportInterface $transport = null): self
    {
        return new self(static function () use ($settings): array {
            return $settings;
        }, $logger, $transport);
    }

    public function isConfigured($scope = null): bool
    {
        return '' !== $this->value('user_id') && '' !== $this->value('api_key');
    }

    /**
     * @throws InvalidArgumentException When the account is missing or malformed. It is a
     *                                  NewsmanException, so one catch covers it and the API errors.
     */
    public function get($scope = null): Client
    {
        $userId = $this->value('user_id');
        $apiKey = $this->value('api_key');
        if ('' === $userId || '' === $apiKey) {
            throw new InvalidArgumentException('NewsMAN is not configured: set the user ID and the API key of the "NewsMAN SDK" addon (Addon Modules > Configure).');
        }
        $config = Config::fromCredentials($userId, $apiKey);
        $suffix = $this->value('user_agent_suffix');
        if ('' !== $suffix) {
            $config = $config->withUserAgentSuffix($suffix);
        }
        $everyCall = in_array(strtolower($this->value('log_calls')), ['on', '1', 'yes', 'true'], true);
        $key = hash('sha256', $config->getToken() . '|' . $suffix . '|' . (int) $everyCall);
        if (!isset($this->clients[$key])) {
            $this->clients[$key] = new Client($config, $this->transport, $this->logger ?? new ModuleLogLogger($everyCall, null, [$apiKey]));
        }

        return $this->clients[$key];
    }

    private function value(string $name): string
    {
        $settings = ($this->settings)();
        $value = is_array($settings) ? ($settings[$name] ?? '') : '';

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
