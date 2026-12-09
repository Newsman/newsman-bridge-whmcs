# NewsMAN SDK for WHMCS

Makes the [NewsMAN PHP SDK](https://github.com/Newsman/newsman-sdk-php) at home
in WHMCS:

- an addon module that holds the NewsMAN account and tests the connection;
- the API client for your hooks and modules;
- the calls in the Module Log of WHMCS;
- a mail provider: the mail of WHMCS through the transactional API of NewsMAN;
- an invoice in the shape NewsMAN remarketing takes, and a client as a subscriber.

It holds no API logic of its own: everything NewsMAN can do is in the SDK. It does not
subscribe anyone or send invoices by itself: it gives your hooks the pieces. PHP 7.4 and
above.

> **Not yet tested in WHMCS.** The package follows the public WHMCS developer documentation
> (developers.whmcs.com) and its tests run against stand-ins made from that documentation.
> Try it on a development installation before a live one, and see "What to check first"
> below.

## Install

1. Copy the folders of `modules/` into the `modules/` folder of WHMCS:
   `modules/addons/newsman_sdk` and `modules/mail/NewsmanSdk`.
2. In `modules/addons/newsman_sdk` run `composer install` (it brings the SDK and the classes
   of this package into `modules/addons/newsman_sdk/vendor`).
3. Addon Modules: activate "NewsMAN SDK" and configure it: the user ID and the API key.
4. Addons > NewsMAN SDK: "Test the connection".

## The client, in a hook

```php
// includes/hooks/newsman.php
require_once __DIR__ . '/../../modules/addons/newsman_sdk/autoload.php';

add_hook('ClientAdd', 1, function ($vars) {
    try {
        $client = newsman_sdk_client();
        $row = (new \Newsman\Bridge\Whmcs\ClientMapper())->toSubscriber(
            localAPI('GetClientsDetails', ['clientid' => $vars['client_id'] ?? $vars['userid']])
        );
        $client->subscriber()->saveSubscribe($listId, $row['email'], $row['firstname'], $row['lastname'], '');
    } catch (\Newsman\Sdk\Exception\NewsmanException $exception) {
        // The reason is in the Module Log.
    }
});
```

`newsman_sdk_client()` is the SDK's `Newsman\Sdk\Client` with the account of the addon; it
throws `Newsman\Sdk\Exception\InvalidArgumentException` when the account is not set.
`newsman_sdk_provider()` gives the object behind it (`isConfigured()`, `get()`), which
implements `Newsman\Sdk\ClientProviderInterface`, the interface the bridges of the other
platforms share.

## Mail through NewsMAN

Configuration > System Settings > General Settings > Mail > Mail Provider: "NewsMAN", with the
user ID, the API key and the list. Every mail WHMCS sends then goes through the transactional
API of NewsMAN.

- The sender must be an address the SMTP account of the list may send from.
- Attachments (the invoice PDF) are sent. NewsMAN sends one message to each recipient. With
  one recipient the people in Cc are a real Cc (shown in the Cc header, with a copy of their
  own); with several recipients they are recipients too, so that nobody gets the message
  twice. Bcc and Reply-To are kept.
- "Test connection" checks the account and that the list is one of its lists; it sends no
  message.
- The mail provider has its own settings: it does not need the addon to be active, only its
  folder with the installed packages.

## The log

Failed calls are written to the Module Log of WHMCS (module `newsman_sdk`), when module
logging is on; "Log every call" adds the calls that worked. The API key is never logged, and
it is also given to WHMCS as a string to hide.

## Invoices and clients for NewsMAN

```php
add_hook('InvoicePaid', 1, function ($vars) use ($listId) {
    $invoice = localAPI('GetInvoice', ['invoiceid' => $vars['invoiceid']]);
    $client = localAPI('GetClientsDetails', ['clientid' => $invoice['userid']]);
    $order = (new \Newsman\Bridge\Whmcs\InvoiceMapper())->toOrder($invoice, $client);
    (new \Newsman\Sdk\Helper\OrderSync(newsman_sdk_client()))->saveOrder($listId, $order);
});
```

What `InvoiceMapper` sends:

| NewsMAN      | WHMCS                                                                           |
|--------------|---------------------------------------------------------------------------------|
| order number | `invoicenum`, else `invoiceid`                                                  |
| customer     | `email`, `firstname`, `lastname`, `phonenumber` of the client                   |
| products     | one per invoice line, quantity 1, the amount with tax                           |
| product id   | the type and the id of what the line bills (`Hosting-12`: the service of the client, not a product of your catalogue). Give the mapper a function that returns your product ids: `new InvoiceMapper(fn (array $item) => ...)` |
| discount     | the lines with a negative amount (promotions), with tax                         |
| total        | `total` plus `credit`: credit is a way of paying, not a discount                |
| currency     | `currency_code` of the client (GetInvoice has none), or the third argument      |
| status       | `status`, lower case                                                            |
| date         | `datepaid`, else `date`                                                         |

Tax: when the lines add up to the subtotal they are without tax, and the tax rates of the
invoice are added to the taxed lines; when they add up to the subtotal plus the tax, they are
left alone.

## What to check first

These are the places where the public documentation says little, so the package had to
choose:

1. **Settings read in hooks.** WHMCS documents that the settings of an addon are handed to
   its output function; it does not document how a hook reads them. `AddonSettings` reads the
   table `tbladdonmodules` (columns `module`, `setting`, `value`) through the documented
   database layer. If your version keeps them differently (or keeps the password field
   encoded), give your own source: `new ClientProvider(fn () => ['user_id' => ..., 'api_key' => ...])`.
2. **The mail provider.** The documentation shows a sample class and names the interface
   (`WHMCS\Module\Contracts\SenderModuleInterface`) but not its exact method signatures, what
   `testConnection()` must return, or which exception `send()` should throw. This provider
   follows the sample: plain `\Exception` on failure, an empty array from `testConnection()`.
3. **Tax on invoice lines**, as described above, is worked out from the totals.
4. **`ClientAdd` hook variables** in the example above are not from the pages read: check the
   hook reference for the name of the client id variable.

## Working on this package

```bash
composer install
composer check        # coding standard, then the tests
```
