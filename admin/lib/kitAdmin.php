<?php

declare(strict_types=1);

require_once __DIR__ . '/adminDevAccess.php';
require_once __DIR__ . '/../../kit/lib/kitTracking.php';

function adminEsc(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function adminDate(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    try {
        return (new DateTimeImmutable($iso))->setTimezone(new DateTimeZone('Europe/London'))->format('d M Y H:i');
    } catch (Throwable) {
        return $iso;
    }
}

function adminDay(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    try {
        return (new DateTimeImmutable($date))->format('d M Y');
    } catch (Throwable) {
        return $date;
    }
}

function adminKitStatusSince(array $order): string
{
    $history = kitStatusHistory($order);
    return (string) (end($history)['date'] ?? '');
}

function adminKitItemCount(array $order): int
{
    return array_sum(array_map(fn($line) => (int) $line['quantity'], $order['lines'] ?? []));
}

function adminKitOrderUrl(string $reference, string $tab = 'details'): string
{
    return '/admin/kitOrder.php?ref=' . rawurlencode($reference) . '&tab=' . rawurlencode($tab);
}

function adminKitMailLabel(string $state): string
{
    return match ($state) {
        'sent' => 'Sent',
        'failed' => 'Failed',
        default => 'Not Sent',
    };
}
