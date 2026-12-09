<?php

declare(strict_types=1);

namespace Newsman\Bridge\Whmcs\Mail;

use Newsman\Sdk\Exception\InvalidArgumentException;
use Newsman\Sdk\Message\Email;

/**
 * Copies the message WHMCS hands to a mail provider into the email of the SDK. It calls the
 * methods the WHMCS documentation uses in its sample provider: getFromName(), getFromEmail(),
 * getSubject(), getRecipients('to' | 'cc' | 'bcc') (each [email, name]), getReplyTo()
 * (email, name), getBody(), getPlainText(), getAttachments() (filename + data or filepath).
 *
 * NewsMAN sends one message to each recipient. With one recipient the people in Cc are a real Cc;
 * with several they are recipients too, so that nobody gets the message twice.
 */
final class MessageConverter
{
    /**
     * @param object $message A WHMCS\Mail\Message
     *
     * @throws InvalidArgumentException When the message has no sender or no recipient
     */
    public static function toEmail(object $message): Email
    {
        $from = trim((string) $message->getFromEmail());
        if ('' === $from) {
            throw new InvalidArgumentException('The message has no sender.');
        }
        $email = Email::create()->from($from, trim((string) $message->getFromName()))->subject((string) $message->getSubject());
        $people = ['to' => [], 'cc' => []];
        foreach (['to', 'cc'] as $kind) {
            foreach ((array) $message->getRecipients($kind) as $recipient) {
                $recipient = array_values((array) $recipient);
                if ('' !== trim((string) ($recipient[0] ?? ''))) {
                    $people[$kind][] = [trim((string) $recipient[0]), trim((string) ($recipient[1] ?? ''))];
                }
            }
        }
        if ([] === $people['to'] && [] === $people['cc']) {
            throw new InvalidArgumentException('The message has no recipient.');
        }
        // With one recipient the people in Cc are a real Cc; with several they are recipients
        // too, so that nobody gets the message twice.
        $email->toAndCc($people['to'], $people['cc']);
        $bcc = [];
        foreach ((array) $message->getRecipients('bcc') as $recipient) {
            $recipient = array_values((array) $recipient);
            if ('' !== trim((string) ($recipient[0] ?? ''))) {
                $bcc[] = trim((string) $recipient[0]);
            }
        }
        if ([] !== $bcc) {
            $email->bcc(...$bcc);
        }
        $replyTo = $message->getReplyTo();
        if (is_array($replyTo) && '' !== trim((string) ($replyTo['email'] ?? ''))) {
            $email->replyTo(trim((string) $replyTo['email']), trim((string) ($replyTo['name'] ?? '')));
        }
        $html = (string) $message->getBody();
        if ('' !== $html) {
            $email->html($html);
        }
        $text = (string) $message->getPlainText();
        if ('' !== $text) {
            $email->text($text);
        }
        foreach ((array) $message->getAttachments() as $attachment) {
            $attachment = (array) $attachment;
            $name = (string) ($attachment['filename'] ?? 'attachment');
            if (isset($attachment['data'])) {
                $email->attach($name, (string) $attachment['data'], 'application/octet-stream');
            } elseif (isset($attachment['filepath']) && is_file((string) $attachment['filepath'])) {
                $email->attach($name, (string) file_get_contents((string) $attachment['filepath']), 'application/octet-stream');
            }
        }

        return $email;
    }
}
