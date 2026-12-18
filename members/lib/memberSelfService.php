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
 *
 * Administrators use the same validation and stale-edit check through admin/memberEdit.php,
 * with the identity fields in HWFC_MEMBER_ADMIN_IDENTITY_FIELDS added. Their History entry
 * records each changed field's old and new value (health details only as "changed").
 */

require_once __DIR__ . '/memberDb.php';
require_once __DIR__ . '/memberAuth.php';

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

/** Column => label for the identity fields only an administrator may change. */
const HWFC_MEMBER_ADMIN_IDENTITY_FIELDS = [
    'first_name' => 'First name',
    'last_name' => 'Last name',
    'date_of_birth' => 'Date of birth',
    'email' => 'Email address',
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
    'first_name' => 100, 'last_name' => 100, 'email' => 254,
];

/** Column => label of the fields a form may change: the member's own, or with $admin the identity fields too. */
function memberDetailsFields(bool $admin = false): array
{
    return $admin ? HWFC_MEMBER_ADMIN_IDENTITY_FIELDS + HWFC_MEMBER_SELF_SERVICE_FIELDS : HWFC_MEMBER_SELF_SERVICE_FIELDS;
}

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
function memberSelfServiceFormValues(array $record, bool $admin = false): array
{
    $values = [];
    foreach (array_keys(memberDetailsFields($admin)) as $column) {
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
function memberSelfServiceVersion(array $record, bool $admin = false): string
{
    $values = [];
    foreach (array_keys(memberDetailsFields($admin)) as $column) {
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
function memberSelfServiceValidate(array $input, bool $admin = false): array
{
    $values = [];
    $errors = [];
    foreach (array_keys(memberDetailsFields($admin)) as $column) {
        $text = memberSelfServiceText($input[$column] ?? '', in_array($column, ['address', 'health_details'], true));
        if ($text === null) {
            $errors[$column] = 'This field contains characters that cannot be saved.';
            $text = '';
        } elseif (isset(HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column]) && preg_match_all('/./su', $text) > HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column]) {
            $errors[$column] = 'Use ' . HWFC_MEMBER_SELF_SERVICE_MAX_LENGTH[$column] . ' characters or fewer.';
        }
        $values[$column] = $text;
    }

    $required = $admin ? array_merge(array_keys(HWFC_MEMBER_ADMIN_IDENTITY_FIELDS), HWFC_MEMBER_SELF_SERVICE_REQUIRED) : HWFC_MEMBER_SELF_SERVICE_REQUIRED;
    foreach ($required as $column) {
        if ($values[$column] === '' && !isset($errors[$column])) {
            $errors[$column] = memberDetailsFields($admin)[$column] . ' is required.';
        }
    }
    if ($admin) {
        // Email addresses cannot contain whitespace; stored in lower case as on the application form.
        $values['email'] = strtolower(preg_replace('/\s+/u', '', $values['email']) ?? $values['email']);
        if ($values['email'] !== '' && !isset($errors['email']) && !filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Enter a valid email address.';
        }
        $birth = DateTimeImmutable::createFromFormat('!Y-m-d', $values['date_of_birth']);
        if ($values['date_of_birth'] !== '' && !isset($errors['date_of_birth'])
            && (!$birth || $birth->format('Y-m-d') !== $values['date_of_birth'] || $values['date_of_birth'] < '1900-01-01'
                || $values['date_of_birth'] > (new DateTimeImmutable('today', new DateTimeZone('Europe/London')))->format('Y-m-d'))) {
            $errors['date_of_birth'] = 'Enter a real date of birth, not in the future.';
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
 * Returns ['result' => 'saved' | 'unchanged' | 'stale' | 'invalid' | 'forbidden' | 'sharedPhone', 'errors' => [...],
 * 'changed' => [labels]], plus 'matches' and 'phoneKey' for 'sharedPhone' (administrator edits only).
 * Nothing is written unless the result is 'saved'.
 */
function memberSelfServiceSave(PDO $db, string $applicationUuid, array $input, string $version, ?string $adminActor = null): array
{
    $admin = $adminActor !== null;
    [$values, $errors] = memberSelfServiceValidate($input, $admin);
    if ($errors) {
        return ['result' => 'invalid', 'errors' => $errors, 'changed' => []];
    }

    $db->exec('BEGIN IMMEDIATE');
    try {
        if (!$admin) {
            // Recheck ownership after acquiring the write lock: a concurrent
            // rejection, email correction or approval must not permit a stale save.
            $identity = memberAuthCurrent($db);
            if ($identity === null || $identity['application_uuid'] !== $applicationUuid) {
                $db->exec('COMMIT');
                return ['result' => 'forbidden', 'errors' => [], 'changed' => []];
            }
        }
        $record = memberSelfServiceRecord($db, $applicationUuid);
        if ($record === null) {
            throw new RuntimeException('Member record not found.');
        }
        if (!hash_equals(memberSelfServiceVersion($record, $admin), $version)) {
            $db->exec('COMMIT');
            return ['result' => 'stale', 'errors' => [], 'changed' => []];
        }

        $changes = [];
        foreach ($values as $column => $value) {
            $old = $record[$column] === null ? null : (string) $record[$column];
            if ($column === 'email' && strtolower(trim((string) $old)) === $value) {
                continue; // Only case or surrounding spaces differ; keep the stored address.
            }
            if ($old !== ($value === null ? null : (string) $value)) {
                $changes[$column] = $value;
            }
        }
        if (!$changes) {
            $db->exec('COMMIT');
            return ['result' => 'unchanged', 'errors' => [], 'changed' => []];
        }

        // REQ-015: a new telephone number already held by another record needs the administrator's confirmation.
        // Members are never told about other records.
        if ($admin && array_key_exists('phone', $changes) && hwfcMemberPhoneKey((string) $changes['phone']) !== hwfcMemberPhoneKey((string) $record['phone'])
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

        $fields = memberDetailsFields($admin);
        $labels = array_values(array_unique(array_map(
            static fn (string $c): string => $c === 'health_details' ? $fields['health_relevant'] : $fields[$c],
            array_keys($changes)
        )));
        $details = ['membershipId' => (string) $record['membership_id']];
        if ($admin) {
            $details += memberDetailsChangeValues($record, $changes);
            $details['actor'] = $adminActor;
        } else {
            $details['changedFields'] = implode(', ', $labels);
            if (array_key_exists('photo_consent', $changes)) {
                $details['fromPhotoConsent'] = (int) $record['photo_consent'] === 1;
                $details['toPhotoConsent'] = $changes['photo_consent'] === 1;
            }
            $details['actor'] = 'member (My Membership)';
        }
        hwfcAudit($db, $applicationUuid, 'member_details_updated', $details);
        $db->exec('COMMIT');
        return ['result' => 'saved', 'errors' => [], 'changed' => $labels];
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
}

/**
 * History values for an administrator's edit: fromX/toX pairs per changed field, keyed by the
 * field label so the History tab lines them up. Health details are recorded only as changed.
 */
function memberDetailsChangeValues(array $record, array $changes): array
{
    $display = static function (string $column, mixed $value): mixed {
        if ($value === null || $value === '') {
            return null;
        }
        return match ($column) {
            'health_relevant', 'photo_consent' => (int) $value === 1,
            'preferred_contact' => HWFC_MEMBER_PREFERRED_CONTACTS[(string) $value] ?? (string) $value,
            default => (string) $value,
        };
    };
    $fields = memberDetailsFields(true);
    $details = [];
    foreach ($changes as $column => $value) {
        $key = str_replace(' ', '', ucwords($fields[$column]));
        if ($column === 'health_details') {
            $details['healthDetails'] = 'Changed';
            continue;
        }
        $details['from' . $key] = $display($column, $record[$column]);
        $details['to' . $key] = $display($column, $value);
    }
    return $details;
}
