<?php

declare(strict_types=1);
require_once __DIR__ . '/kitConfig.php';
require_once __DIR__ . '/kitValidation.php';
require_once __DIR__ . '/kitMail.php';

/** A resend the order's state does not allow; the message is safe to show to an administrator. */
class KitResendRefused extends RuntimeException
{
}

function kitReferenceSurname(string $name): string
{
    $parts = preg_split('/\s+/u', trim($name)) ?: [];
    $surname = $parts ? (string) end($parts) : 'MEMBER';
    $surname = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $surname));
    return $surname !== '' ? substr($surname, 0, 8) : 'MEMBER';
}

/** Generate an 18-character maximum YYMMDD-SURNAME-NN payment reference under a storage lock. */
function kitReference(DateTimeImmutable $now, string $memberName, array $c): string
{
    $date = $now->setTimezone(new DateTimeZone('Europe/London'))->format('ymd');
    $surname = kitReferenceSurname($memberName);
    $lockPath = $c['storageDir'] . '/.reference-' . $date . '.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0o600) || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Could not allocate an order reference.');
    }
    try {
        $highest = 0;
        foreach (glob($c['storageDir'] . '/' . $date . '-*-*.json') ?: [] as $path) {
            if (preg_match('/-(\d{2})\.json$/', $path, $matches)) {
                $highest = max($highest, (int) $matches[1]);
            }
        }
        if ($highest >= 99) {
            throw new RuntimeException('Order reference sequence exhausted for today.');
        }
        return sprintf('%s-%s-%02d', $date, $surname, $highest + 1);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function kitEncodeOrder(array $order): string
{
    return json_encode($order, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
}

/** Exclusive creation prevents collisions and repeat acceptance of the same reviewed order. */
function kitStoreOrder(array $order, array $c): void
{
    $path = $c['storageDir'] . '/' . $order['reference'] . '.json';
    $handle = @fopen($path, 'x');
    if (!$handle) {
        throw new RuntimeException('Could not save this order.');
    }
    try {
        if (!chmod($path, 0o600)) {
            throw new RuntimeException('Could not protect this order.');
        }
        $json = kitEncodeOrder($order);
        if (fwrite($handle, $json) !== strlen($json) || !fflush($handle)) {
            throw new RuntimeException('Could not save this order.');
        }
        if (function_exists('fsync') && !fsync($handle)) {
            throw new RuntimeException('Could not flush this order.');
        }
    } catch (Throwable $e) {
        fclose($handle);
        unlink($path);
        throw $e;
    }
    fclose($handle);
}

function kitUpdateOrder(array $order, array $c): void
{
    $tmp = tempnam($c['storageDir'], '.order-');
    if (!$tmp) {
        throw new RuntimeException('Could not update this order.');
    }
    try {
        $json = kitEncodeOrder($order);
        if (!chmod($tmp, 0o600) || file_put_contents($tmp, $json) !== strlen($json) || !rename($tmp, $c['storageDir'] . '/' . $order['reference'] . '.json')) {
            throw new RuntimeException('Could not update this order.');
        }
    } finally {
        if (is_file($tmp)) {
            unlink($tmp);
        }
    }
}

function kitValidReference(string $reference): bool
{
    return (bool) preg_match('/^\d{6}-[A-Z0-9]{1,8}-\d{2}$/', $reference);
}

/** Run $work with the per-order lock held, passing the stored order. Shared by notification retries and admin tracking. */
function kitWithOrderLock(string $reference, array $c, callable $work): mixed
{
    if (!kitValidReference($reference)) {
        throw new RuntimeException('Invalid order reference.');
    }
    $path = $c['storageDir'] . '/' . $reference . '.json';
    if (!is_file($path)) {
        throw new RuntimeException('Order not found.');
    }
    $lockPath = $c['storageDir'] . '/' . $reference . '.lock';
    $lock = fopen($lockPath, 'c');
    if (!$lock || !chmod($lockPath, 0o600) || !flock($lock, LOCK_EX)) {
        throw new RuntimeException('Could not lock the order.');
    }
    try {
        $o = json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
        return $work($o);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/** Send one notification and keep an exact copy of what was handed to the mail service, whether or not it was accepted. */
function kitSendRecorded(array &$o, string $recipient, string $to, string $subject, string $body, array $headers, callable $mail, array $extra = []): bool
{
    try {
        $sent = (bool) $mail($to, $subject, $body, $headers);
    } catch (Throwable $e) {
        $sent = false;
    }
    $o['emails'][] = [
        'recipient' => $recipient,
        'to' => $to,
        'subject' => $subject,
        'headers' => array_values(array_filter($headers, fn ($h) => !str_starts_with($h, 'Content-Type:'))),
        'body' => $body,
        'attemptedAt' => (new DateTimeImmutable())->format(DateTimeInterface::ATOM),
        'result' => $sent ? 'sent' : 'failed',
    ] + $extra;
    return $sent;
}

function kitMailHeaders(array $c): array
{
    return ['From: HWFC Website <' . $c['fromEmail'] . '>', 'Content-Type: text/plain; charset=UTF-8'];
}

function kitManagerSubject(array $o): string
{
    return 'HWFC Kit Order ' . $o['reference'] . ' – ' . $o['member']['name'];
}

function kitManagerHeaders(array $o, array $c): array
{
    return array_merge(kitMailHeaders($c), ['Reply-To: ' . $o['member']['email']]);
}

/** Only the external mail boundary is substituted by tests. Locks prevent concurrent retries. */
function kitNotify(string $reference, array $c, ?callable $mail = null): array
{
    return kitWithOrderLock($reference, $c, function (array $o) use ($reference, $c, $mail): array {
        $mail ??= 'kitNativeMail';
        $headers = kitMailHeaders($c);
        $o['emails'] ??= [];
        if ($o['managerMail'] !== 'sent') {
            $sent = kitSendRecorded($o, 'manager', $c['managerEmail'], kitManagerSubject($o), kitManagerSummary($o), kitManagerHeaders($o, $c), $mail);
            $o['managerMail'] = $sent ? 'sent' : 'failed';
            $o['managerAttempts']++;
            $o['lastAttemptAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
            kitUpdateOrder($o, $c);
            if (!$sent) {
                error_log('HWFC kit manager notification failed: ' . $reference);
            }
        }
        if ($o['managerMail'] === 'sent' && $o['memberMail'] !== 'sent') {
            $sent = kitSendRecorded($o, 'member', $o['member']['email'], 'Your HWFC Kit Order ' . $reference, kitMemberSummary($o) . kitBankInstructions($o, $c, (string) ($o['status'] ?? 'Payment Pending')), $headers, $mail);
            $o['memberMail'] = $sent ? 'sent' : 'failed';
            kitUpdateOrder($o, $c);
        }
        return $o;
    });
}

/**
 * Send the kit manager notification again to the currently configured address, for example
 * after the address was wrong. The copy is recorded as resent with who resent it. A successful
 * resend also marks an unsent manager notification as sent so the member confirmation can follow.
 */
function kitResendManager(string $reference, array $c, string $actor, ?callable $mail = null): array
{
    return kitWithOrderLock($reference, $c, function (array $o) use ($c, $actor, $mail): array {
        $o['emails'] ??= [];
        $status = (string) ($o['status'] ?? 'Payment Pending');
        $intro = 'This kit order notification is being sent again. The order was submitted on ' . kitDate($o['submittedAt'])
            . " and its current status is {$status}. The summary below is as submitted, so its status line shows the status at that time.\n\n";
        $sent = kitSendRecorded($o, 'manager', $c['managerEmail'], kitManagerSubject($o) . ' (resent)', $intro . kitManagerSummary($o), kitManagerHeaders($o, $c), $mail ?? 'kitNativeMail', ['resent' => true, 'actor' => $actor]);
        if ($sent && ($o['managerMail'] ?? '') !== 'sent') {
            $o['managerMail'] = 'sent';
        }
        kitUpdateOrder($o, $c);
        if (!$sent) {
            error_log('HWFC kit manager resend failed: ' . $o['reference']);
        }
        return ['order' => $o, 'sent' => $sent];
    });
}

/**
 * Send the member's order confirmation again to the email address on the order, for example
 * when the member did not receive it. The copy is recorded as resent with who resent it, and
 * a successful resend marks an unsent member confirmation as sent. Like the first confirmation,
 * it is only sent once the kit manager email has been accepted, so a member is never asked to
 * pay for an order the kit manager has no record of.
 */
function kitResendMember(string $reference, array $c, string $actor, ?callable $mail = null): array
{
    return kitWithOrderLock($reference, $c, function (array $o) use ($c, $actor, $mail): array {
        if (($o['managerMail'] ?? '') !== 'sent') {
            throw new KitResendRefused('The kit manager email has not been sent yet. Resend it to the kit manager first.');
        }
        $o['emails'] ??= [];
        $status = (string) ($o['status'] ?? 'Payment Pending');
        $intro = 'This is a copy of your HWFC kit order confirmation, sent again at your request or because the original may not have reached you. '
            . 'Your order was placed on ' . kitDate($o['submittedAt']) . " and its current status is {$status}."
            . (!in_array($status, ['Payment Pending', 'Complete', 'Cancelled'], true) ? ' If you have already paid, you do not need to pay again.' : '')
            . "\n\n";
        $sent = kitSendRecorded($o, 'member', $o['member']['email'], 'Your HWFC Kit Order ' . $o['reference'] . ' (resent)', $intro . kitMemberSummary($o) . kitBankInstructions($o, $c, $status), kitMailHeaders($c), $mail ?? 'kitNativeMail', ['resent' => true, 'actor' => $actor]);
        if ($sent && ($o['memberMail'] ?? '') !== 'sent') {
            $o['memberMail'] = 'sent';
        }
        kitUpdateOrder($o, $c);
        if (!$sent) {
            error_log('HWFC kit member resend failed: ' . $o['reference']);
        }
        return ['order' => $o, 'sent' => $sent];
    });
}

function kitAcceptOrder(array $input, array $c, DateTimeImmutable $now): array
{
    $result = kitValidateOrder($input, $c, $now);
    if ($result['errors']) {
        throw new InvalidArgumentException(implode(' ', $result['errors']));
    }
    $o = $result['order'];
    $window = kitWindowConfigured($c) ? $c['window'] : null;
    $o += [
        'reference' => kitReference($now, $o['member']['name'], $c),
        'batchId' => $window['id'] ?? 'continuous',
        'batchName' => $window['name'] ?? ($window['id'] ?? 'Continuous Ordering'),
        'submittedAt' => $now->format(DateTimeInterface::ATOM),
        'status' => 'Payment Pending',
        'managerMail' => 'pending',
        'memberMail' => 'pending',
        'managerAttempts' => 0,
        'statusHistory' => [['status' => 'Payment Pending', 'date' => $now->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d'), 'recordedAt' => $now->format(DateTimeInterface::ATOM), 'note' => 'Order received from the website.', 'actor' => 'website']],
        'emails' => [],
    ];
    kitStoreOrder($o, $c);
    return $o;
}
