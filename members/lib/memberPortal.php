<?php

declare(strict_types=1);

/*
 * REQ-012 read-only My Membership dashboard and virtual card (0.7a4).
 *
 * Reads only the signed-in member's own record, identified by the application UUID that
 * memberAuthCurrent() resolved, and never writes to it: viewing the portal does not lapse,
 * activate or renew a membership. Status and card validity follow REQ-010: expiry is the
 * last valid day (Europe/London), and a missing or unreadable expiry never counts as valid.
 */

require_once __DIR__ . '/memberDb.php';

/** The fields the portal may show; nothing else (health, notes, contacts) is read. */
function memberPortalRecord(PDO $db, string $applicationUuid): ?array
{
    $query = $db->prepare('SELECT first_name, last_name, preferred_name, membership_id, status,
            member_since_date, membership_start_date, membership_expiry_date
        FROM membership_applications WHERE application_uuid = ?');
    $query->execute([$applicationUuid]);
    $row = $query->fetch();
    return $row ?: null;
}

function memberPortalToday(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
}

/** A stored Y-m-d date, or null when it is missing or not a real calendar date. */
function memberPortalDateParse(?string $value): ?DateTimeImmutable
{
    $value = trim((string) $value);
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('Europe/London'));
    return $date && $date->format('Y-m-d') === $value ? $date : null;
}

/** A stored date for display, such as "10 December 2027", or null when not recorded. */
function memberPortalDateFormat(?string $value): ?string
{
    return memberPortalDateParse($value)?->format('j F Y');
}

/**
 * The member's standing for display: the status to show, whether the virtual card is valid,
 * and a sentence explaining it. Only an Active record with a Membership ID and a recorded
 * expiry date of today or later has a valid card.
 */
function memberPortalStandingDescribe(array $record, string $today): array
{
    $status = (string) ($record['status'] ?? '');
    $expiry = memberPortalDateParse($record['membership_expiry_date'] ?? null);
    $expiryText = $expiry?->format('j F Y');
    $hasId = trim((string) ($record['membership_id'] ?? '')) !== '';

    if ($status === 'Active' && $hasId && $expiry !== null && $expiry->format('Y-m-d') >= $today) {
        return ['status' => 'Active', 'cardValid' => true, 'message' => "Your membership is active until {$expiryText}."];
    }
    if ($status === 'Active' && $expiry !== null && $expiry->format('Y-m-d') < $today) {
        return ['status' => 'Expired', 'cardValid' => false, 'message' => "Your membership expired on {$expiryText}. Please contact the membership secretary to renew."];
    }
    if ($status === 'Active') {
        return ['status' => 'Active', 'cardValid' => false, 'message' => 'Your membership expiry date has not been recorded yet, so your virtual card is not available. Please contact the membership secretary.'];
    }
    if ($status === 'Pending') {
        return ['status' => 'Pending', 'cardValid' => false, 'message' => 'Your application is awaiting approval. Please complete your details. Signing in does not make you an approved member.'];
    }
    if ($status === 'Lapsed') {
        $when = $expiryText !== null ? " on {$expiryText}" : '';
        return ['status' => 'Lapsed', 'cardValid' => false, 'message' => "Your membership lapsed{$when}. Please contact the membership secretary to renew."];
    }
    return ['status' => $status, 'cardValid' => false, 'message' => 'Your virtual card is not available. Please contact the membership secretary.'];
}

/** Everything the dashboard shows, already derived; dates are display text or null when not recorded. */
function memberPortalSummary(PDO $db, string $applicationUuid, ?string $today = null): ?array
{
    $record = memberPortalRecord($db, $applicationUuid);
    if ($record === null) {
        return null;
    }
    $first = trim((string) $record['first_name']);
    $preferred = trim((string) ($record['preferred_name'] ?? ''));
    return [
        'greetingName' => $preferred !== '' ? $preferred : $first,
        'cardName' => trim($first . ' ' . trim((string) $record['last_name'])),
        'membershipId' => trim((string) $record['membership_id']),
        'memberSince' => memberPortalDateFormat($record['member_since_date'] ?? null),
        'startDate' => memberPortalDateFormat($record['membership_start_date'] ?? null),
        'expiryDate' => memberPortalDateFormat($record['membership_expiry_date'] ?? null),
    ] + memberPortalStandingDescribe($record, $today ?? memberPortalToday());
}
