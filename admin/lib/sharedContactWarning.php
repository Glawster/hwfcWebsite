<?php

declare(strict_types=1);

/*
 * REQ-015 shared telephone and email warnings. Add Contact, Edit Contact Details and Edit Details
 * refuse to save a telephone number or email address another record already holds until the
 * administrator ticks the confirmation. The notice names the other records; each confirmation
 * carries the compared form of the value, so it only applies to the value it was shown for.
 */

require_once __DIR__ . '/../../members/lib/memberDb.php';

const ADMIN_SHARED_CONTACT_TEXT = [
    'phone' => [
        'id' => 'sharedPhoneNotice',
        'what' => 'telephone number',
        'consequence' => '',
        'confirm' => 'confirmSharedPhone',
    ],
    'email' => [
        'id' => 'sharedEmailNotice',
        'what' => 'email address',
        'consequence' => ' While two records share an email address, neither member can sign in to My Membership.',
        'confirm' => 'confirmSharedEmail',
    ],
];

/** The warnings naming the other records, shown above the form: one box for each shared value. */
function adminSharedContactNotice(array $shared): string
{
    $esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $html = '';
    foreach (ADMIN_SHARED_CONTACT_TEXT as $field => $text) {
        if (empty($shared[$field])) {
            continue;
        }
        $matches = $shared[$field]['matches'];
        $items = '';
        foreach ($matches as $match) {
            $url = '/admin/member.php?id=' . rawurlencode((string) $match['applicationUuid']) . '&tab=details';
            $items .= '<li><a class="textLink" href="' . $esc($url) . '" target="_blank" rel="noopener">' . $esc(hwfcMemberPhoneMatchLabel($match)) . '</a></li>';
        }
        $one = count($matches) === 1;
        $html .= '<div class="adminError" role="alert" id="' . $text['id'] . '"><p><strong>Nothing has been saved yet.</strong> This ' . $text['what'] . ' is already held by '
            . ($one ? 'another record' : count($matches) . ' other records') . ':</p><ul>' . $items . '</ul>'
            . '<p>Check ' . ($one ? 'it is' : 'they are') . ' not the same person.' . $text['consequence'] . ' If the ' . $text['what']
            . ' really is shared, for example by a couple, tick the confirmation below the form and save again.</p></div>';
    }
    return $html;
}

/** The confirmation checkboxes, placed inside the form beside the save button. */
function adminSharedContactConfirm(array $shared): string
{
    $html = '';
    foreach (ADMIN_SHARED_CONTACT_TEXT as $field => $text) {
        if (empty($shared[$field])) {
            continue;
        }
        $html .= '<p class="humanCheck"><input type="checkbox" id="' . $text['confirm'] . '" name="' . $text['confirm'] . '" value="'
            . htmlspecialchars((string) $shared[$field]['key'], ENT_QUOTES, 'UTF-8') . '" aria-describedby="' . $text['id'] . '">'
            . '<label for="' . $text['confirm'] . '">I have checked: save this ' . $text['what'] . ' even though another record holds it.</label></p>';
    }
    return $html;
}
