<?php

declare(strict_types=1);

/*
 * REQ-012 My Membership self-service details (0.7a5).
 *
 * A signed-in member may change only the fields listed in HWFC_MEMBER_SELF_SERVICE_FIELDS on
 * their own record, identified by the application UUID that memberAuthCurrent() resolved.
 * Every other request value is ignored, so status, Membership ID, membership dates, name,
 * date of birth, email, notes and audit records cannot be changed from the portal. A save is
 * refused when the record changed after the form was opened (stale edit), and each change is
 * recorded in History as made by the member. History lists which fields changed, never their
 * values, so health and contact details are not copied into the audit log.
 */

require_once __DIR__ . '/memberDb.php';

/** Column => label for the fields a member may change. */
const HWFC_MEMBER_SELF_SERVICE_FIELDS = [
    'preferred_name' => 'Preferred name',
    'address' => 'Home address',
    'postcode' => 'Postcode',
    'phone' => 'Telephone number',
    'preferred_contact' => 'Preferred contact method',
    'emergency_name' => 'Emergency contact name',
    'emergency_relationship' => 'Emergency contact relationship',
    'emergency_phone' => 'Emergency contact telephone number',
    'second_emergency_name' => 'Second emergency contact name',
    'second_emergency_relationship' => 'Second emergency contact relationship',
    'second_emergency_phone' => 'Second emergency contact telephone number',
    'health_relevant' => 'Health information',
    'health_details' => 'Health information details',
    'photo_consent' => 'Photography consent',
];

const HWFC_MEMBER_PREFERRED_CONTACTS = [
    'phone' => 'Phone call',
    'text' => 'Text message',
    'whatsapp' => 'WhatsApp',
    'email' => 'Email',
];

/** Fields a member record needs; blank ones are listed as missing for the member to complete. */
const HWFC_MEMBER_SELF_SERVICE_REQUIRED = [
    'address', 'postcode', 'phone', 'preferred_contact', 'emergency_name', 'emergency_relationship', 'emergency_phone',
];

const HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH = [
    'preferred_name' => 100, 'address' => 300, 'postcode' => 16, 'phone' => 40,
    'emergency_name' => 100, 'emergency_relationship' => 60, 'emergency_phone' => 40,
    'second_emergency_name' => 100, 'second_emergency_relationship' => 60, 'second_emergency_phone' => 40,
    'health_details' => 2000,
];

/** The member's own record: the editable fields plus what the form shows read-only. */
function memberSelfServiceRecord(PDO $db, string $applicationUuid): ?array
{
    $columns = implode(', ', array_keys(HWFC_MEMBER_SELF_SERVICE_FIELDS));
    $query = $db->prepare("SELECT {$columns}, first_name, last_name, date_of_birth, email, membership_id
        FROM membership_applications WHERE application_uuid = ?");
    $query->execute([$applicationUuid]);
    $row = $query->fetch();
    return $row ?: null;
}

/** The editable values as the form shows them: text, with health and photo answers as yes/no. */
function memberSelfServiceFormValues(array $record): array
{
    $values = [];
    foreach (array_keys(HWFC_MEMBER_SELF_SERVICE_FIELDS) as $column) {
        $values[$column] = (string) ($record[$column] ?? '');
    }
    $values['health_relevant'] = (int) ($record['health_relevant'] ?? 0) === 1 ? 'yes' : 'no';
    $values['photo_consent'] = (int) ($record['photo_consent'] ?? 0) === 1 ? 'yes' : 'no';
    return $values;
}

/**
 * A fingerprint of the editable fields as stored. The form carries it, and a save is refused
 * when it no longer matches, so a change made elsewhere (by an administrator, an import or
 * another browser) is never silently overwritten.
 */
function memberSelfServiceVersion(array $record): string
{
    $values = [];
    foreach (array_keys(HWFC_MEMBER_SELF_SERVICE_FIELDS) as $column) {
        $values[$column] = $record[$column] === null ? null : (string) $record[$column];
    }
    return hash('sha256', (string) json_encode($values));
}

/** Labels of fields the record is missing. The date of birth can only be corrected by the club. */
function memberSelfServiceMissing(array $record): array
{
    $missing = [];
    foreach (HWFC_MEMBER_SELF_SERVICE_REQUIRED as $column) {
        $value = trim((string) ($record[$column] ?? ''));
        if ($value === '' || ($column === 'preferred_contact' && !isset(HWFC_MEMBER_PREFERRED_CONTACTS[$value]))) {
            $missing[$column] = HWFC_MEMBER_SELF_SERVICE_FIELDS[$column];
        }
    }
    return $missing;
}

/** Whether the club still needs the member's real date of birth (blank, invalid or the import placeholder). */
function memberSelfServiceDateOfBirthMissing(array $record): bool
{
    $value = trim((string) ($record['date_of_birth'] ?? ''));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $value === '' || $value === '1970-01-01' || !$date || $date->format('Y-m-d') !== $value;
}

/** A submitted text value: single-line values have whitespace runs collapsed; control characters are refused. */
function memberSelfServiceText(mixed $value, bool $multiLine = false): ?string
{
    if (!is_string($value) || preg_match('//u', $value) !== 1) {
        return null;
    }
    $value = str_replace(["\r\n", "\r"], "\n", $value);
    if (preg_match($multiLine ? '/[\x00-\x09\x0B-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/', str_replace("\t", ' ', $value)) === 1) {
        return null;
    }
    if ($multiLine) {
        $lines = array_map(static fn (string $line): string => trim(preg_replace('/[ \t]+/u', ' ', $line) ?? $line), explode("\n", $value));
        return trim(implode("\n", $lines));
    }
    return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
}

/**
 * Validates the submitted form. Returns [values, errors]: values are the columns to store,
 * keyed by column; errors are messages keyed by form field. Only the editable fields are read.
 */
function memberSelfServiceValidate(array $input): array
{
    $values = [];
    $errors = [];
    foreach (array_keys(HWFC_MEMBER_SELF_SERVICE_FIELDS) as $column) {
        $text = memberSelfServiceText($input[$column] ?? '', in_array($column, ['address', 'health_details'], true));
        if ($text === null) {
            $errors[$column] = 'This field contains characters that cannot be saved.';
            $text = '';
        } elseif (isset(HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column]) && preg_match_all('/./su', $text) > HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column]) {
            $errors[$column] = 'Use ' . HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column] . ' characters or fewer.';
        }
        $values[$column] = $text;
    }

    foreach (HWFC_MEMBER_SELF_SERVICE_REQUIRED as $column) {
        if ($values[$column] === '' && !isset($errors[$column])) {
            $errors[$column] = HWFC_MEMBER_SELF_SERVICE_FIELDS[$column] . ' is required.';
        }
    }
    if ($values['preferred_contact'] !== '' && !isset(HWFC_MEMBER_PREFERRED_CONTACTS[$values['preferred_contact']])) {
        $errors['preferred_contact'] = 'Choose a preferred contact method.';
    }

    $second = ['second_emergency_name', 'second_emergency_relationship', 'second_emergency_phone'];
    if (implode('', array_map(static fn (string $c): string => $values[$c], $second)) !== '') {
        foreach ($second as $column) {
            if ($values[$column] === '' && !isset($errors[$column])) {
                $errors[$column] = 'Enter the ' . strtolower(HWFC_MEMBER_SELF_SERVICE_FIELDS[$column]) . ', or leave the whole second contact blank.';
            }
        }
    }

    if (!in_array($values['health_relevant'], ['yes', 'no'], true)) {
        $errors['health_relevant'] = 'Please tell us whether you have relevant health information.';
    } elseif ($values['health_relevant'] === 'yes' && $values['health_details'] === '' && !isset($errors['health_details'])) {
        $errors['health_details'] = 'Please provide the relevant health, medication or participation information.';
    }
    if (!in_array($values['photo_consent'], ['yes', 'no'], true)) {
        $errors['photo_consent'] = 'Please choose Yes or No for photography and publicity.';
    }

    // Stored forms: the address and postcode tidied as on the application form, optional text as NULL when blank.
    $values['postcode'] = $values['postcode'] !== '' ? hwfcMemberPostcodeTidy($values['postcode']) : '';
    $values['address'] = hwfcMemberAddressTidy($values['address'], $values['postcode']);
    if ($values['address'] === '' && !isset($errors['address'])) {
        $errors['address'] = HWFC_MEMBER_SELF_SERVICE_FIELDS['address'] . ' is required.';
    }
    if ($values['health_relevant'] !== 'yes') {
        $values['health_details'] = '';
    }
    $values['health_relevant'] = $values['health_relevant'] === 'yes' ? 1 : 0;
    $values['photo_consent'] = $values['photo_consent'] === 'yes' ? 1 : 0;
    foreach (['preferred_name', 'second_emergency_name', 'second_emergency_relationship', 'second_emergency_phone', 'health_details'] as $column) {
        if ($values[$column] === '') {
            $values[$column] = null;
        }
    }
    return [$values, $errors];
}

/**
 * Saves the member's changes to their own record.
 *
 * Returns ['result' => 'saved' | 'unchanged' | 'stale' | 'invalid', 'errors' => [...],
 * 'changed' => [labels]]. Nothing is written unless the result is 'saved'.
 */
function memberSelfServiceSave(PDO $db, string $applicationUuid, array $input, string $version): array
{
    [$values, $errors] = memberSelfServiceValidate($input);
    if ($errors) {
        return ['result' => 'invalid', 'errors' => $errors, 'changed' => []];
    }

    $db->exec('BEGIN IMMEDIATE');
    try {
        $record = memberSelfServiceRecord($db, $applicationUuid);
        if ($record === null) {
            throw new RuntimeException('Member record not found.');
        }
        if (!hash_equals(memberSelfServiceVersion($record), $version)) {
            $db->exec('COMMIT');
            return ['result' => 'stale', 'errors' => [], 'changed' => []];
        }

        $changes = [];
        foreach ($values as $column => $value) {
            $old = $record[$column] === null ? null : (string) $record[$column];
            if ($old !== ($value === null ? null : (string) $value)) {
                $changes[$column] = $value;
            }
        }
        if (!$changes) {
            $db->exec('COMMIT');
            return ['result' => 'unchanged', 'errors' => [], 'changed' => []];
        }

        $assignments = implode(', ', array_map(static fn (string $c): string => "{$c} = :{$c}", array_keys($changes)));
        $update = $db->prepare("UPDATE membership_applications SET {$assignments}, updated_at = :updatedAt WHERE application_uuid = :uuid");
        $parameters = [':updatedAt' => gmdate('c'), ':uuid' => $applicationUuid];
        foreach ($changes as $column => $value) {
            $parameters[':' . $column] = $value;
        }
        $update->execute($parameters);

        $labels = array_values(array_unique(array_map(
            static fn (string $c): string => $c === 'health_details' ? HWFC_MEMBER_SELF_SERVICE_FIELDS['health_relevant'] : HWFC_MEMBER_SELF_SERVICE_FIELDS[$c],
            array_keys($changes)
        )));
        $details = ['membershipId' => (string) $record['membership_id'], 'changedFields' => implode(', ', $labels)];
        if (array_key_exists('photo_consent', $changes)) {
            $details['fromPhotoConsent'] = (int) $record['photo_consent'] === 1;
            $details['toPhotoConsent'] = $changes['photo_consent'] === 1;
        }
        $details['actor'] = 'member (My Membership)';
        hwfcAudit($db, $applicationUuid, 'member_details_updated', $details);
        $db->exec('COMMIT');
        return ['result' => 'saved', 'errors' => [], 'changed' => $labels];
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}
