<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs;

use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Remarketing\Order;

/**
 * Copies a WHMCS invoice into the order of the SDK, for NewsMAN remarketing. It takes what
 * the documented API gives:
 *
 *     $invoice = localAPI('GetInvoice', ['invoiceid' => $vars['invoiceid']]);
 *     $client = localAPI('GetClientsDetails', ['clientid' => $invoice['userid']]);
 *     $order = (new InvoiceMapper())->toOrder($invoice, $client);
 *
 * - A line of the invoice is one product, quantity 1 (an invoice has no quantities).
 * - Lines with a negative amount (a promotion) are the discount.
 * - Amounts are sent with tax: when the lines add up to the subtotal they are without tax,
 *   and the tax rate of the invoice is added to the taxed ones.
 * - The total is the total of the invoice plus the credit used: credit is a way of paying.
 * - GetInvoice has no currency: it comes from the client ("currency_code"), or give one.
 */
final class InvoiceMapper
{
    /** @var callable|null */
    private $productId;

    /**
     * @param callable|null $productId fn (array $item): string, the product id of an invoice line.
     *                                 Without it the id is the type and the id of what the line bills
     *                                 ("Hosting-12": the service, not the product of your catalogue),
     *                                 so give one that looks up your product ids.
     */
    public function __construct(?callable $productId = null)
    {
        $this->productId = $productId;
    }

    /**
     * @param array<string, mixed> $invoice  The result of the API command GetInvoice
     * @param array<string, mixed> $client   The result of GetClientsDetails (its "client" part, or the whole of it)
     * @param string|null          $currency The currency code, when the client data has none
     *
     * @throws InvalidArgumentException When the array is not an invoice
     */
    public function toOrder(array $invoice, array $client = [], ?string $currency = null): Order
    {
        if (!isset($invoice['invoiceid']) || !array_key_exists('total', $invoice)) {
            throw new InvalidArgumentException('The array is not a WHMCS invoice: pass the result of the API command GetInvoice.');
        }
        $client = isset($client['client']) && is_array($client['client']) ? $client['client'] : $client;
        $items = $invoice['items']['item'] ?? [];
        $items = is_array($items) ? (isset($items['amount']) ? [$items] : array_values($items)) : [];

        $sum = 0.0;
        foreach ($items as $item) {
            $sum += (float) ($item['amount'] ?? 0);
        }
        $tax = (float) ($invoice['tax'] ?? 0) + (float) ($invoice['tax2'] ?? 0);
        $rate = ((float) ($invoice['taxrate'] ?? 0) + (float) ($invoice['taxrate2'] ?? 0)) / 100;
        // Lines without tax add up to the subtotal; lines with tax to the subtotal plus the tax.
        $linesHaveTax = $tax <= 0 || abs($sum - ((float) ($invoice['subtotal'] ?? 0) + $tax)) < abs($sum - (float) ($invoice['subtotal'] ?? 0));

        $discount = 0.0;
        $products = [];
        foreach ($items as $item) {
            $amount = (float) ($item['amount'] ?? 0);
            if (!$linesHaveTax && !empty($item['taxed'])) {
                $amount *= 1 + $rate;
            }
            if ($amount < 0) {
                $discount += -$amount;
            } else {
                $products[] = [$this->id($item), round($amount, 2)];
            }
        }

        $number = trim((string) ($invoice['invoicenum'] ?? ''));
        $code = strtoupper(trim((string) ($currency ?? $client['currency_code'] ?? '')));
        $order = Order::create('' !== $number ? $number : (string) $invoice['invoiceid'])
            ->customer(
                trim((string) ($client['email'] ?? '')),
                trim((string) ($client['firstname'] ?? '')),
                trim((string) ($client['lastname'] ?? '')),
                trim((string) ($client['phonenumber'] ?? ''))
            )
            ->total(round((float) $invoice['total'] + (float) ($invoice['credit'] ?? 0), 2), $code);
        if ($discount >= 0.005) {
            $order->discount(round($discount, 2));
        }
        if ('' !== trim((string) ($invoice['status'] ?? ''))) {
            $order->status(strtolower(trim((string) $invoice['status'])));
        }
        foreach (['datepaid', 'date'] as $field) {
            $date = trim((string) ($invoice[$field] ?? ''));
            if ('' !== $date && '0000' !== substr($date, 0, 4)) {
                // The invoice date is a day; the date paid has the time too.
                $order->createdAt(1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date . ' 00:00:00' : $date);
                break;
            }
        }
        foreach ($products as [$id, $price]) {
            $order->addProduct($id, 1, $price);
        }

        return $order;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function id(array $item): string
    {
        if (null !== $this->productId) {
            $id = ($this->productId)($item);
            if (is_scalar($id) && '' !== trim((string) $id)) {
                return trim((string) $id);
            }
        }
        $type = trim((string) ($item['type'] ?? ''));
        $relid = (int) ($item['relid'] ?? 0);

        return $relid > 0 ? ('' !== $type ? $type : 'Item') . '-' . $relid : 'Line-' . (string) ($item['id'] ?? '0');
    }
}
