<?php

declare(strict_types=1);

/*
 * REQ-015 shared-telephone warning (0.7a9). Add Contact, Edit Contact Details and Edit Details
 * refuse to save a telephone number another record already holds until the administrator ticks
 * the confirmation. The notice names the other records; the confirmation carries the compared
 * form of the number, so it only applies to the number it was shown for.
 */

require_once __DIR__ . '/../../members/lib/memberDb.php';

/** The warning naming the other records, shown above the form. */
function adminSharedPhoneNotice(array $matches): string
{
    $esc = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    $items = '';
    foreach ($matches as $match) {
        $url = '/admin/member.php?id=' . rawurlencode((string) $match['applicationUuid']) . '&tab=details';
        $items .= '<li><a class="textLink" href="' . $esc($url) . '" target="_blank" rel="noopener">' . $esc(hwfcMemberPhoneMatchLabel($match)) . '</a></li>';
    }
    $one = count($matches) === 1;
    return '<div class="adminError" role="alert" id="sharedPhoneNotice"><p><strong>Nothing has been saved yet.</strong> This telephone number is already held by '
        . ($one ? 'another record' : count($matches) . ' other records') . ':</p><ul>' . $items . '</ul>'
        . '<p>Check ' . ($one ? 'it is' : 'they are') . ' not the same person. If the number really is shared, for example by a couple, tick the confirmation below the form and save again.</p></div>';
}

/** The confirmation checkbox, placed inside the form beside the save button. */
function adminSharedPhoneConfirm(string $phoneKey): string
{
    return '<p class="humanCheck"><input type="checkbox" id="confirmSharedPhone" name="confirmSharedPhone" value="'
        . htmlspecialchars($phoneKey, ENT_QUOTES, 'UTF-8') . '" aria-describedby="sharedPhoneNotice">'
        . '<label for="confirmSharedPhone">I have checked: save this telephone number even though another record holds it.</label></p>';
}
