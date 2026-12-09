<?php

namespace WHMCS\Module\Mail;

use Newsman\Bridge\Whmcs\ClientProvider;
use Newsman\Bridge\Whmcs\Mail\MessageConverter;
use Newsman\Sdk\Exception\NewsmanException;
use Newsman\Sdk\Message\TransactionalMailer;
use WHMCS\Module\Contracts\SenderModuleInterface;
use WHMCS\Module\MailSender\DescriptionTrait;

if (!defined('WHMCS')) {
    exit('This file cannot be accessed directly');
}

/**
 * A mail provider of WHMCS (Configuration > System Settings > General Settings > Mail > Mail
 * Provider) that sends the mail of WHMCS through the transactional API of NewsMAN.
 *
 * Written from the public WHMCS developer documentation; not run in WHMCS.
 */
class NewsmanSdk implements SenderModuleInterface
{
    use DescriptionTrait;

    /** @var \Newsman\Sdk\Http\TransportInterface|null Replaces the HTTP transport, for tests */
    public static $transport;

    /**
     * @return array<string, array<string, string>>
     */
    public function settings()
    {
        return [
            'user_id' => [
                'FriendlyName' => 'User ID',
                'Type' => 'text',
                'Description' => 'Your NewsMAN user ID (NewsMAN > Settings > API).',
            ],
            'api_key' => [
                'FriendlyName' => 'API key',
                'Type' => 'password',
                'Description' => 'Your NewsMAN API key.',
            ],
            'list_id' => [
                'FriendlyName' => 'List',
                'Type' => 'text',
                'Description' => 'The ID of the NewsMAN list the mail is sent through.',
            ],
            'account_id' => [
                'FriendlyName' => 'SMTP account',
                'Type' => 'text',
                'Description' => 'The SMTP account of that list. Only needed when the list has several.',
            ],
        ];
    }

    /**
     * @return string
     */
    public function getName()
    {
        return 'NewsmanSdk';
    }

    /**
     * @return string
     */
    public function getDisplayName()
    {
        return 'NewsMAN';
    }

    /**
     * Checks the account and that the list is one of its lists. No message is sent.
     *
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     *
     * @throws \Exception When NewsMAN refuses the account or does not have the list
     */
    public function testConnection(array $settings)
    {
        try {
            $this->mailer($settings);
            $found = false;
            foreach ($this->provider($settings)->get()->list()->all() as $list) {
                $id = is_object($list) && method_exists($list, 'getListId') ? $list->getListId() : (((array) $list)['list_id'] ?? null);
                $found = $found || (string) $id === trim((string) ($settings['list_id'] ?? ''));
            }
        } catch (NewsmanException $exception) {
            throw new \Exception('NewsMAN did not accept the settings: ' . $exception->getMessage(), 0, $exception);
        }
        if (!$found) {
            throw new \Exception('The NewsMAN account has no list with the ID ' . trim((string) ($settings['list_id'] ?? '')) . '.');
        }

        return [];
    }

    /**
     * @param array<string, mixed> $settings
     * @param \WHMCS\Mail\Message  $message
     *
     * @throws \Exception When NewsMAN refuses the message
     */
    public function send(array $settings, $message)
    {
        try {
            $this->mailer($settings)->send(MessageConverter::toEmail($message));
        } catch (NewsmanException $exception) {
            throw new \Exception('NewsMAN did not accept the message: ' . $exception->getMessage(), 0, $exception);
        }
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function provider(array $settings): ClientProvider
    {
        if (false === (require __DIR__ . '/../../addons/newsman_sdk/autoload.php')) {
            throw new \Exception('The packages of the NewsMAN SDK addon are not installed: run "composer install" in modules/addons/newsman_sdk.');
        }

        return ClientProvider::fromArray($settings + ['user_agent_suffix' => 'whmcs-mail'], null, self::$transport);
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function mailer(array $settings): TransactionalMailer
    {
        $listId = trim((string) ($settings['list_id'] ?? ''));
        if ('' === $listId) {
            throw new \Exception('No list is set for NewsMAN mail: fill in "List" in the settings of the mail provider.');
        }
        $accountId = trim((string) ($settings['account_id'] ?? ''));

        return new TransactionalMailer($this->provider($settings)->get(), $listId, '' === $accountId ? null : $accountId);
    }
}
