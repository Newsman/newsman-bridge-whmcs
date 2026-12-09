<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs;

use Newsman\Sdk\Exception\InvalidArgumentException;

/**
 * Copies a WHMCS client into a subscriber row for NewsMAN: the email and the names, nothing
 * else.
 *
 *     $row = (new ClientMapper())->toSubscriber(localAPI('GetClientsDetails', ['clientid' => $id]));
 */
final class ClientMapper
{
    /**
     * @param array<string, mixed>|object $client The result of GetClientsDetails (its "client" part or the
     *                                            whole of it), or anything else with email, firstname, lastname
     *
     * @return array{email: string, firstname: string, lastname: string}
     *
     * @throws InvalidArgumentException When there is no email address
     */
    public function toSubscriber($client): array
    {
        $client = is_object($client) ? (method_exists($client, 'toArray') ? (array) $client->toArray() : get_object_vars($client)) : (array) $client;
        if (isset($client['client']) && is_array($client['client'])) {
            $client = $client['client'];
        }
        $email = trim((string) ($client['email'] ?? ''));
        if ('' === $email) {
            throw new InvalidArgumentException('The client has no email address.');
        }

        return [
            'email' => $email,
            'firstname' => trim((string) ($client['firstname'] ?? '')),
            'lastname' => trim((string) ($client['lastname'] ?? '')),
        ];
    }
}
