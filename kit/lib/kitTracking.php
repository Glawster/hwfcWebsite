<?php

declare(strict_types=1);
require_once __DIR__ . '/kitOrder.php';

/**
 * REQ-002 kit order tracking. Tracking state lives in the same private order record
 * created by REQ-001 (see ADR-002), so there is no second copy of kit-order data.
 */

/** Ordered lifecycle from REQ-001, with Goods Received added for REQ-002 supplier receipt. */
function kitOrderStatuses(): array
{
    return [
        'Payment Pending' => 'Awaiting the member\'s bank transfer.',
        'Paid' => 'Payment has been matched to the order reference.',
        'Ordered' => 'The order has been placed with the supplier.',
        'Goods Received' => 'The kit has arrived from the supplier.',
        'Ready For Collection' => 'The member has been told the kit is ready to collect.',
        'Dispatched' => 'The kit has been posted or delivered to the member.',
        'Complete' => 'The member has the kit; nothing further is needed.',
        'Cancelled' => 'The order will not be fulfilled.',
    ];
}

/** Statuses an administrator can choose for this order; collection and delivery orders have different hand-over steps. */
function kitStatusesFor(array $o): array
{
    $skip = ($o['fulfilment'] ?? '') === 'delivery' ? 'Ready For Collection' : 'Dispatched';
    return array_values(array_filter(array_keys(kitOrderStatuses()), fn ($s) => $s !== $skip));
}

/** Orders still needing club action. */
function kitStatusIsOpen(string $status): bool
{
    return !in_array($status, ['Complete', 'Cancelled'], true);
}

/** Status history, including a derived first entry for orders accepted before history was recorded. */
function kitStatusHistory(array $o): array
{
    $history = $o['statusHistory'] ?? [];
    if (!$history) {
        $date = isset($o['submittedAt']) ? (new DateTimeImmutable($o['submittedAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d') : '';
        $history[] = ['status' => 'Payment Pending', 'date' => $date, 'recordedAt' => $o['submittedAt'] ?? '', 'note' => 'Order received from the website.', 'actor' => 'website'];
    }
    return $history;
}

function kitLoadOrder(string $reference, array $c): array
{
    if (!kitValidReference($reference)) {
        throw new RuntimeException('Order not found.');
    }
    $path = $c['storageDir'] . '/' . $reference . '.json';
    if (!is_file($path)) {
        throw new RuntimeException('Order not found.');
    }
    return json_decode((string) file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
}

/** All readable order records, newest first. Unreadable records are logged and skipped so one bad file cannot hide the rest. */
function kitListOrders(array $c): array
{
    $orders = [];
    foreach (glob($c['storageDir'] . '/*.json') ?: [] as $path) {
        $reference = basename($path, '.json');
        if (!kitValidReference($reference)) {
            continue;
        }
        try {
            $orders[] = kitLoadOrder($reference, $c);
        } catch (Throwable $e) {
            error_log('HWFC kit order could not be read: ' . $reference);
        }
    }
    usort($orders, fn ($a, $b) => [$b['submittedAt'] ?? '', $b['reference']] <=> [$a['submittedAt'] ?? '', $a['reference']]);
    return $orders;
}

/**
 * Record a status change against the stored order. The date is when it happened
 * (which may be earlier than when it was recorded) and must not be in the future.
 */
function kitRecordStatus(string $reference, array $c, string $status, string $date, string $note, string $actor, DateTimeImmutable $now): array
{
    $note = trim($note);
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $note)) {
        throw new InvalidArgumentException('The note contains unsupported characters.');
    }
    if ((function_exists('mb_strlen') ? mb_strlen($note) : strlen($note)) > 1000) {
        throw new InvalidArgumentException('Notes must be 1,000 characters or fewer.');
    }
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('Europe/London'));
    if (!$day || $day->format('Y-m-d') !== $date) {
        throw new InvalidArgumentException('Enter a valid date.');
    }
    if ($day > $now->setTimezone(new DateTimeZone('Europe/London'))) {
        throw new InvalidArgumentException('The date cannot be in the future.');
    }

    return kitWithOrderLock($reference, $c, function (array $o) use ($c, $status, $date, $note, $actor, $now): array {
        if (!in_array($status, kitStatusesFor($o), true)) {
            throw new InvalidArgumentException('Choose a valid status for this order.');
        }
        $received = (new DateTimeImmutable($o['submittedAt']))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d');
        if ($date < $received) {
            throw new InvalidArgumentException('The date cannot be before the order was received.');
        }
        if ($status === ($o['status'] ?? '') && $note === '') {
            throw new InvalidArgumentException('The order is already ' . $status . '. Add a note to record an update without changing status.');
        }
        $o['statusHistory'] = kitStatusHistory($o);
        $o['statusHistory'][] = ['status' => $status, 'from' => $o['status'] ?? '', 'date' => $date, 'recordedAt' => $now->format(DateTimeInterface::ATOM), 'note' => $note, 'actor' => $actor];
        $o['status'] = $status;
        kitUpdateOrder($o, $c);
        return $o;
    });
}

/**
 * Email copies for display, oldest first. Orders accepted before copies were stored get a
 * reconstruction of their original notifications from the stored order, each flagged so
 * administrators know it is not the exact message sent; any later resends follow as stored.
 */
function kitEmailCopies(array $o, array $c): array
{
    $stored = $o['emails'] ?? [];
    $hasOriginals = (bool) array_filter($stored, fn ($e) => empty($e['resent']));
    $emails = [];
    if (!$hasOriginals) {
        if (($o['managerMail'] ?? 'pending') !== 'pending') {
            $emails[] = ['recipient' => 'manager', 'to' => $c['managerEmail'], 'subject' => kitManagerSubject($o), 'headers' => [], 'body' => kitManagerSummary($o), 'attemptedAt' => $o['lastAttemptAt'] ?? null, 'result' => $o['managerMail'], 'reconstructed' => true];
        }
        if (($o['memberMail'] ?? 'pending') !== 'pending') {
            $emails[] = ['recipient' => 'member', 'to' => $o['member']['email'], 'subject' => 'Your HWFC Kit Order ' . $o['reference'], 'headers' => [], 'body' => kitMemberSummary($o) . kitBankInstructions($o, $c), 'attemptedAt' => null, 'result' => $o['memberMail'], 'reconstructed' => true];
        }
    }
    $emails = array_merge($emails, $stored);
    return ['reconstructed' => !$hasOriginals && $emails !== $stored, 'emails' => $emails];
}
