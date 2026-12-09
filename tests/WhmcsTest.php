<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs\Tests;

use Newsman\Bridge\Whmcs\AddonSettings;
use Newsman\Bridge\Whmcs\ClientMapper;
use Newsman\Bridge\Whmcs\ClientProvider;
use Newsman\Bridge\Whmcs\InvoiceMapper;
use Newsman\Bridge\Whmcs\Mail\MessageConverter;
use Newsman\Sdk\ClientProviderInterface;
use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Exception\NewsmanException;
use Newsman\Sdk\Testing\MockTransport;
use PHPUnit\Framework\TestCase;
use WHMCS\Module\Mail\NewsmanSdk;

/**
 * WHMCS is not here: these tests run the package against stand-ins made from the public WHMCS
 * developer documentation (the shapes of GetInvoice, GetClientsDetails, the mail message).
 */
final class WhmcsTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['newsman_test_module_log'] = [];
        NewsmanSdk::$transport = null;
        unset($_GET['newsman_test']);
    }

    public function testTheProviderBuildsTheClientFromTheSettingsOfTheAddon(): void
    {
        $provider = ClientProvider::fromArray(['user_id' => ' 10001 ', 'api_key' => 'abc', 'user_agent_suffix' => 'my-company/1.0', 'modulelink' => 'addonmodules.php?module=newsman_sdk'], null, new MockTransport());

        self::assertInstanceOf(ClientProviderInterface::class, $provider);
        self::assertTrue($provider->isConfigured());
        self::assertSame('10001', $provider->get()->getConfig()->getUserId());
        self::assertStringEndsWith(' my-company/1.0', $provider->get()->getConfig()->getUserAgent());
        self::assertSame($provider->get(), $provider->get());
        // Without WHMCS there is nothing saved to read.
        self::assertSame([], AddonSettings::load());
        self::assertFalse((new ClientProvider())->isConfigured());

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"NewsMAN SDK" addon');
        (new ClientProvider())->get();
    }

    public function testFailedCallsGoToTheModuleLogWithTheKeyToHide(): void
    {
        foreach ([['', 1], ['on', 2]] as [$logCalls, $expected]) {
            $GLOBALS['newsman_test_module_log'] = [];
            $transport = new MockTransport();
            $transport->queueResult([]);
            $transport->queueError(101, 'Not allowed');
            $client = ClientProvider::fromArray(['user_id' => '1', 'api_key' => 'secretkey', 'log_calls' => $logCalls], null, $transport)->get();

            $client->list()->all();
            try {
                $client->list()->all();
            } catch (NewsmanException $exception) {
            }

            self::assertCount($expected, $GLOBALS['newsman_test_module_log']);
            $last = end($GLOBALS['newsman_test_module_log']);
            self::assertSame('newsman_sdk', $last[0]);
            self::assertStringContainsString('failed with code 101', $last[3]);
            self::assertSame(['secretkey'], $last[5]);
            self::assertStringNotContainsString('secretkey', json_encode([$last[1], $last[2], $last[3]]) ?: '');
        }
    }

    /**
     * The shape of the documented GetInvoice response.
     *
     * @return array<string, mixed>
     */
    private static function invoice(): array
    {
        return [
            'result' => 'success', 'invoiceid' => 15, 'invoicenum' => '', 'userid' => 3, 'date' => '2026-12-01', 'duedate' => '2026-12-08', 'datepaid' => '2026-12-02 10:15:00',
            'subtotal' => '36.00', 'credit' => '5.00', 'tax' => '7.20', 'tax2' => '0.00', 'total' => '38.20', 'taxrate' => '20.00', 'taxrate2' => '0.00', 'status' => 'Paid',
            'items' => ['item' => [
                ['id' => 31, 'type' => 'Hosting', 'relid' => 12, 'description' => 'Web hosting (01/12/2026 - 31/12/2026)', 'amount' => '30.00', 'taxed' => 1],
                ['id' => 32, 'type' => 'Domain', 'relid' => 7, 'description' => 'Domain registration', 'amount' => '10.00', 'taxed' => 1],
                ['id' => 33, 'type' => 'PromoHosting', 'relid' => 12, 'description' => 'Promo SDK10', 'amount' => '-4.00', 'taxed' => 1],
            ]],
        ];
    }

    public function testAnInvoiceBecomesAnOrderWithTaxAsTheClientPaidIt(): void
    {
        $client = ['result' => 'success', 'client' => ['firstname' => 'Ana', 'lastname' => 'Pop', 'email' => 'ana@x.ro', 'phonenumber' => '0700000000', 'currency' => 1, 'currency_code' => 'eur']];

        $row = (new InvoiceMapper())->toOrder(self::invoice(), $client)->toArray();

        self::assertSame([
            'order_no' => '15',
            'email' => 'ana@x.ro',
            'firstname' => 'Ana',
            'lastname' => 'Pop',
            'phone' => '0700000000',
            // The promotion line, with its tax.
            'discount' => 4.8,
            'status' => 'paid',
            'created_at' => '2026-12-02 10:15:00',
            'shipping' => 0,
            'fees' => 0,
            // What was invoiced plus the credit used to pay it.
            'total' => 43.2,
            'currency' => 'EUR',
            'products' => [
                ['id' => 'Hosting-12', 'quantity' => 1, 'price' => 36.0, 'variation_code' => ''],
                ['id' => 'Domain-7', 'quantity' => 1, 'price' => 12.0, 'variation_code' => ''],
            ],
        ], $row);
        self::assertEqualsWithDelta($row['total'], 36.0 + 12.0 - 4.8, 0.001);
    }

    public function testLinesThatAlreadyHaveTaxAndProductIdsOfYourOwn(): void
    {
        $invoice = ['invoiceid' => 16, 'invoicenum' => 'INV-16', 'date' => '2026-12-01', 'datepaid' => '0000-00-00 00:00:00', 'subtotal' => '25.00', 'tax' => '5.00', 'total' => '30.00', 'taxrate' => '20.00', 'status' => 'Unpaid',
            'items' => ['item' => ['id' => 40, 'type' => '', 'relid' => 0, 'description' => 'Setup', 'amount' => '30.00', 'taxed' => 1]]];
        $mapper = new InvoiceMapper(static function (array $item): string {
            return 'Setup' === $item['description'] ? 'setup-fee' : '';
        });

        $row = $mapper->toOrder($invoice, ['email' => 'ana@x.ro'], 'RON')->toArray();

        self::assertSame('INV-16', $row['order_no']);
        self::assertSame('2026-12-01 00:00:00', $row['created_at']);
        self::assertSame('RON', $row['currency']);
        self::assertSame([['id' => 'setup-fee', 'quantity' => 1, 'price' => 30.0, 'variation_code' => '']], $row['products']);
        self::assertSame('Line-40', (new InvoiceMapper())->toOrder($invoice, ['email' => 'ana@x.ro'], 'RON')->toArray()['products'][0]['id']);

        $this->expectException(InvalidArgumentException::class);
        (new InvoiceMapper())->toOrder(['result' => 'error']);
    }

    public function testAClientIsTheEmailAndTheNames(): void
    {
        $mapper = new ClientMapper();

        self::assertSame(['email' => 'ana@x.ro', 'firstname' => 'Ana', 'lastname' => 'Pop'], $mapper->toSubscriber(['client' => ['email' => ' ana@x.ro ', 'firstname' => 'Ana', 'lastname' => 'Pop', 'phonenumber' => '07']]));
        self::assertSame(['email' => 'dan@x.ro', 'firstname' => 'Dan', 'lastname' => ''], $mapper->toSubscriber((object) ['email' => 'dan@x.ro', 'firstname' => 'Dan']));

        $this->expectException(InvalidArgumentException::class);
        $mapper->toSubscriber(['firstname' => 'Nobody']);
    }

    private static function message(): object
    {
        return new class {
            public function getFromName(): string
            {
                return 'My company';
            }

            public function getFromEmail(): string
            {
                return 'billing@x.ro';
            }

            public function getSubject(): string
            {
                return 'Invoice payment confirmation';
            }

            /**
             * @return array<int, array<int, string>>
             */
            public function getRecipients(string $kind): array
            {
                return ['to' => [['ana@x.ro', 'Ana Pop']], 'cc' => [['boss@x.ro', '']], 'bcc' => [['archive@x.ro', 'Archive']]][$kind] ?? [];
            }

            /**
             * @return array<string, string>
             */
            public function getReplyTo(): array
            {
                return ['name' => 'Help', 'email' => 'help@x.ro'];
            }

            public function getBody(): string
            {
                return '<p>Thank you</p>';
            }

            public function getPlainText(): string
            {
                return 'Thank you';
            }

            /**
             * @return array<int, array<string, string>>
             */
            public function getAttachments(): array
            {
                return [['filename' => 'invoice-15.pdf', 'data' => '%PDF-1.4']];
            }
        };
    }

    public function testTheMailProviderSendsTheMessageOfWhmcsThroughTheTransactionalApi(): void
    {
        $mock = new MockTransport();
        $mock->queueResult([['send_id' => 's1', 'email' => 'ana@x.ro', 'status' => 'queued']]);
        NewsmanSdk::$transport = $mock;
        $provider = new NewsmanSdk();
        $settings = ['user_id' => '1', 'api_key' => 'a', 'list_id' => '1234', 'account_id' => 'acc1'];

        self::assertSame('NewsmanSdk', $provider->getName());
        self::assertSame(['user_id', 'api_key', 'list_id', 'account_id'], array_keys($provider->settings()));
        self::assertSame('password', $provider->settings()['api_key']['Type']);
        $provider->send($settings, self::message());

        self::assertStringContainsString('/transactional/messageSend', (string) $mock->getLastRequest()->getUrl());
        $params = $mock->getLastParams();
        self::assertSame('1234', (string) $params['list_id']);
        self::assertSame('acc1', $params['account_id']);
        $json = json_encode($params, JSON_UNESCAPED_SLASHES) ?: '';
        foreach (['billing@x.ro', 'My company', 'Invoice payment confirmation', 'ana@x.ro', 'Ana Pop', 'boss@x.ro', 'archive@x.ro', 'help@x.ro', '<p>Thank you</p>', 'invoice-15.pdf', base64_encode('%PDF-1.4')] as $part) {
            self::assertStringContainsString($part, $json);
        }
        // One recipient: the person in Cc is a real Cc, and the reply-to keeps its name.
        $email = MessageConverter::toEmail(self::message());
        self::assertSame(['ana@x.ro'], array_column($email->toRecipients(), 'email'));
        self::assertSame([['email' => 'boss@x.ro', 'name' => '']], $email->toMessage()['cc']);
        self::assertSame('Help', $email->toMessage()['replyto_name']);
    }

    public function testTheMailProviderReportsARefusalAndChecksItsSettings(): void
    {
        $mock = new MockTransport();
        NewsmanSdk::$transport = $mock;
        $provider = new NewsmanSdk();
        $settings = ['user_id' => '1', 'api_key' => 'a', 'list_id' => '1234'];

        $mock->queueResult([['list_id' => '1234', 'list_name' => 'x'], ['list_id' => '2', 'list_name' => 'y']]);
        self::assertSame([], $provider->testConnection($settings));

        $mock->queueResult([['list_id' => '2', 'list_name' => 'y']]);
        try {
            $provider->testConnection($settings);
            self::fail('A list the account does not have must be refused.');
        } catch (\Exception $exception) {
            self::assertStringContainsString('no list with the ID 1234', $exception->getMessage());
        }
        try {
            $provider->send(['user_id' => '1', 'api_key' => 'a'], self::message());
            self::fail('Sending without a list must be refused.');
        } catch (\Exception $exception) {
            self::assertStringContainsString('No list is set', $exception->getMessage());
        }

        $mock->queueError(101, 'Not allowed for list_id = 1234');
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('NewsMAN did not accept the message: Not allowed for list_id = 1234');
        $provider->send($settings, self::message());
    }

    public function testTheAddonDescribesItselfAndShowsItsState(): void
    {
        $config = newsman_sdk_config();
        self::assertSame(['name', 'description', 'version', 'author', 'fields'], array_keys($config));
        self::assertSame(['user_id', 'api_key', 'user_agent_suffix', 'log_calls'], array_keys($config['fields']));
        self::assertSame('password', $config['fields']['api_key']['Type']);
        self::assertSame('yesno', $config['fields']['log_calls']['Type']);
        self::assertSame('success', newsman_sdk_activate()['status']);
        self::assertSame('success', newsman_sdk_deactivate()['status']);

        ob_start();
        newsman_sdk_output(['modulelink' => 'addonmodules.php?module=newsman_sdk']);
        self::assertStringContainsString('account is not set', (string) ob_get_clean());

        ob_start();
        newsman_sdk_output(['modulelink' => 'addonmodules.php?module=newsman_sdk', 'user_id' => '10001<b>', 'api_key' => 'secretkey']);
        $html = (string) ob_get_clean();
        self::assertStringContainsString('user ID 10001&lt;b&gt;', $html);
        self::assertStringContainsString('addonmodules.php?module=newsman_sdk&amp;newsman_test=1', $html);
        self::assertStringNotContainsString('secretkey', $html);

        self::assertTrue(function_exists('newsman_sdk_client'));
        self::assertFalse(newsman_sdk_provider()->isConfigured());
    }
}
