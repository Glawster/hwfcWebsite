<?php

declare(strict_types=1);

/*
 * REQ-015 identity-only administrator edit (0.7a9).
 *
 * Records created from a Code of Conduct declaration or a club contact list often hold little
 * more than a name and a telephone number. The full Edit Details form requires every contact,
 * emergency, health and photography answer, so an administrator could not add a surname or an
 * email address on its own. This edit changes only the fields in
 * HWFC_MEMBER_CONTACT_EDIT_FIELDS, and only on a Pending record that is still missing details;
 * complete records and accepted members keep using Edit Details.
 *
 * Like the other member edits it refuses a stale save, made after the record changed elsewhere.
 * History records each changed field's old and new value, as Edit Details does.
 */

require_once __DIR__ . '/memberSelfService.php';

/** Column => label of the fields this edit may change. First name is the only required one. */
const HWFC_MEMBER_CONTACT_EDIT_FIELDS = [
    'first_name' => 'First name',
    'last_name' => 'Last name',
    'preferred_name' => 'Preferred name',
    'email' => 'Email address',
    'phone' => 'Telephone number',
];

## record

/** The record with the columns needed to decide eligibility, or null when there is none. */
function memberContactEditRecord(PDO $db, string $applicationUuid): ?array
{
    $columns = implode(', ', array_unique(array_merge(
        array_keys(HWFC_MEMBER_CONTACT_EDIT_FIELDS),
        HWFC_MEMBER_SELF_SERVICE_REQUIRED,
        ['date_of_birth', 'status', 'membership_id']
    )));
    $query = $db->prepare("SELECT {$columns} FROM membership_applications WHERE application_uuid = ?");
    $query->execute([$applicationUuid]);
    $row = $query->fetch();
    return $row ?: null;
}

/** Whether the record may use this edit: Pending, with no Membership ID, and still missing details. */
function memberContactEditEligible(array $record): bool
{
    if ($record['status'] !== 'Pending' || trim((string) ($record['membership_id'] ?? '')) !== '') {
        return false;
    }
    foreach (['last_name', 'email'] as $column) {
        if (trim((string) ($record[$column] ?? '')) === '') {
            return true;
        }
    }
    return memberSelfServiceMissing($record) !== [] || memberSelfServiceDateOfBirthMissing($record);
}

/** The editable values as stored, as the form shows them. */
function memberContactEditFormValues(array $record): array
{
    $values = [];
    foreach (array_keys(HWFC_MEMBER_CONTACT_EDIT_FIELDS) as $column) {
        $values[$column] = (string) ($record[$column] ?? '');
    }
    return $values;
}

/** A fingerprint of the editable fields as stored; a save is refused when it no longer matches. */
function memberContactEditVersion(array $record): string
{
    return hash('sha256', (string) json_encode(memberContactEditFormValues($record)));
}

## save

/**
 * Validates the submitted fields. Returns [values, errors]: values keyed by column, ready to
 * store (blank optional values as '' or, for the preferred name, null); errors keyed by field.
 */
function memberContactEditValidate(array $input): array
{
    $values = [];
    $errors = [];
    foreach (array_keys(HWFC_MEMBER_CONTACT_EDIT_FIELDS) as $column) {
        $text = memberSelfServiceText($input[$column] ?? '');
        if ($text === null) {
            $errors[$column] = 'This field contains characters that cannot be saved.';
            $text = '';
        } elseif (preg_match_all('/./su', $text) > HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column]) {
            $errors[$column] = 'Use ' . HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column] . ' characters or fewer.';
        }
        $values[$column] = $text;
    }
    if ($values['first_name'] === '' && !isset($errors['first_name'])) {
        $errors['first_name'] = 'First name is required.';
    }
    // Email addresses cannot contain whitespace; stored in lower case as on the application form.
    $values['email'] = strtolower(preg_replace('/\s+/u', '', $values['email']) ?? $values['email']);
    if ($values['email'] !== '' && !isset($errors['email']) && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Enter a valid email address.';
    }
    if ($values['preferred_name'] === '') {
        $values['preferred_name'] = null;
    }
    return [$values, $errors];
}

/**
 * Saves an administrator's identity-only changes.
 *
 * Returns ['result' => 'saved' | 'unchanged' | 'stale' | 'invalid' | 'ineligible' | 'sharedPhone', 'errors' => [...],
 * 'changed' => [labels]], plus 'matches' and 'phoneKey' for 'sharedPhone'. Nothing is written unless the result is 'saved'.
 */
function memberContactEditSave(PDO $db, string $applicationUuid, array $input, string $version, string $adminActor): array
{
    [$values, $errors] = memberContactEditValidate($input);
    if ($errors) {
        return ['result' => 'invalid', 'errors' => $errors, 'changed' => []];
    }

    $db->exec('BEGIN IMMEDIATE');
    try {
        // Recheck under the write lock: an acceptance, rejection or another edit since the form
        // was opened must not be overwritten.
        $record = memberContactEditRecord($db, $applicationUuid);
        if ($record === null) {
            throw new RuntimeException('Member record not found.');
        }
        if (!hash_equals(memberContactEditVersion($record), $version)) {
            $db->exec('COMMIT');
            return ['result' => 'stale', 'errors' => [], 'changed' => []];
        }
        if (!memberContactEditEligible($record)) {
            $db->exec('COMMIT');
            return ['result' => 'ineligible', 'errors' => [], 'changed' => []];
        }

        $changes = [];
        foreach ($values as $column => $value) {
            $old = $record[$column] === null ? null : (string) $record[$column];
            if ($column === 'email' && strtolower(trim((string) $old)) === $value) {
                continue; // Only case or surrounding spaces differ; keep the stored address.
            }
            if ($old !== $value) {
                $changes[$column] = $value;
            }
        }
        if (!$changes) {
            $db->exec('COMMIT');
            return ['result' => 'unchanged', 'errors' => [], 'changed' => []];
        }

        // REQ-015: a new telephone number already held by another record needs the administrator's confirmation.
        if (array_key_exists('phone', $changes) && hwfcMemberPhoneKey((string) $changes['phone']) !== hwfcMemberPhoneKey((string) $record['phone'])
            && !hwfcMemberSharedPhoneConfirmed($input, (string) $changes['phone'])) {
            $matches = hwfcMemberPhoneMatches($db, (string) $changes['phone'], $applicationUuid);
            if ($matches) {
                $db->exec('COMMIT');
                return ['result' => 'sharedPhone', 'errors' => [], 'changed' => [], 'matches' => $matches, 'phoneKey' => hwfcMemberPhoneKey((string) $changes['phone'])];
            }
        }

        $assignments = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($changes)));
        $update = $db->prepare("UPDATE membership_applications SET {$assignments}, updated_at = :updatedAt WHERE application_uuid = :uuid");
        $parameters = [':updatedAt' => gmdate('c'), ':uuid' => $applicationUuid];
        foreach ($changes as $column => $value) {
            $parameters[':' . $column] = $value;
        }
        $update->execute($parameters);

        $labels = array_values(array_map(static fn (string $c): string => HWFC_MEMBER_CONTACT_EDIT_FIELDS[$c], array_keys($changes)));
        // The same History entry as Edit Details: old and new value per field, so the History tab lines them up.
        $details = ['membershipId' => (string) ($record['membership_id'] ?? '')];
        $details += memberDetailsChangeValues($record, $changes);
        $details['actor'] = $adminActor;
        hwfcAudit($db, $applicationUuid, 'member_details_updated', $details);
        $db->exec('COMMIT');
        return ['result' => 'saved', 'errors' => [], 'changed' => $labels];
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}
