<?php

declare(strict_types=1);

/*
 * REQ-015 contact-only records and the phone contacts export (0.7a9).
 *
 * Add Contact (criterion 2): the club runs sessions through WhatsApp groups, and many players
 * are known only by a name and a telephone number. An administrator can add such a person as a
 * Pending record holding just those details; every other detail is left blank, Code of Conduct
 * is not accepted and no email is sent. History records who added it and where the details came
 * from, but not the telephone number. The record is completed later with Edit Contact Details,
 * by the member through My Membership, or with Edit Details.
 *
 * Contacts export (criterion 5): a vCard file of Pending and Active records, imported into the
 * organiser's phone so WhatsApp shows the names the attendance tool records. Lapsed and Rejected
 * records are left out, and so are records without a telephone number.
 */

require_once __DIR__ . '/memberContactEdit.php';

/** History event for a record added with Add Contact. Also marks it as an existing club member. */
const HWFC_MEMBER_CONTACT_CREATED_EVENT = 'member_contact_created';

/** History events of records created from somewhere other than the website application form. */
const HWFC_MEMBER_OTHER_SOURCE_EVENTS = ['member_imported', 'conduct_pending_member_created', HWFC_MEMBER_CONTACT_CREATED_EVENT];

const HWFC_MEMBER_CONTACT_SOURCE_MAX_LENGTH = 100;

/** Organisation written on every exported contact: people can belong to both HWFC and HWWFC. */
const HWFC_MEMBER_CONTACTS_ORGANISATION = 'HWFC';

## add contact

/**
 * Validates the Add Contact form. Returns [values, source, errors]: values keyed by column, as
 * Edit Contact Details stores them, the trimmed source, and errors keyed by field.
 */
function memberContactAddValidate(array $input): array
{
    [$values, $errors] = memberContactEditValidate($input);
    if ($values['phone'] === '' && !isset($errors['phone'])) {
        $errors['phone'] = 'Telephone number is required.';
    }
    $source = memberSelfServiceText($input['source'] ?? '');
    if ($source === null) {
        $errors['source'] = 'This field contains characters that cannot be saved.';
        $source = '';
    } elseif ($source === '') {
        $errors['source'] = 'Say where these details came from.';
    } elseif (preg_match_all('/./su', $source) > HWFC_MEMBER_CONTACT_SOURCE_MAX_LENGTH) {
        $errors['source'] = 'Use ' . HWFC_MEMBER_CONTACT_SOURCE_MAX_LENGTH . ' characters or fewer.';
    }
    return [$values, $source, $errors];
}

/**
 * Adds a contact-only Pending record. Returns ['result' => 'created' | 'invalid' | 'sharedContact', 'uuid' => ...,
 * 'errors' => [...]], plus 'phone' and 'email' for 'sharedContact' (see hwfcMemberSharedContactCheck()). Nothing is written unless the result is 'created'.
 */
function memberContactAdd(PDO $db, array $input, string $adminActor): array
{
    [$values, $source, $errors] = memberContactAddValidate($input);
    if ($errors) {
        return ['result' => 'invalid', 'uuid' => null, 'errors' => $errors];
    }

    $uuid = bin2hex(random_bytes(16));
    $now = gmdate('c');
    $db->exec('BEGIN IMMEDIATE');
    try {
        // A telephone number or email address already held by another record needs the administrator's confirmation.
        $shared = hwfcMemberSharedContactCheck($db, $input, ['phone' => $values['phone'], 'email' => $values['email']], [], null);
        if ($shared !== null) {
            $db->exec('COMMIT');
            return $shared + ['uuid' => null];
        }
        // Every other detail is blank and Code of Conduct is not accepted. The privacy notice
        // version stays blank: the person has not been shown the notice through the website.
        $insert = $db->prepare(<<<'SQL'
            INSERT INTO membership_applications (application_uuid, first_name, last_name, preferred_name, email, phone,
                date_of_birth, address, postcode, preferred_contact, emergency_name, emergency_relationship, emergency_phone,
                privacy_version, submitted_at, updated_at, status, admin_notes)
            VALUES (:uuid, :first, :last, :preferred, :email, :phone, '', '', '', '', '', '', '', '', :now, :now, 'Pending', :notes)
            SQL);
        $insert->execute([
            ':uuid' => $uuid,
            ':first' => $values['first_name'],
            ':last' => $values['last_name'],
            ':preferred' => $values['preferred_name'],
            ':email' => $values['email'],
            ':phone' => $values['phone'],
            ':now' => $now,
            ':notes' => 'Added with Add Contact from: ' . $source . '. Membership details, health information and photography preferences have not been supplied.',
        ]);
        hwfcAudit($db, $uuid, HWFC_MEMBER_CONTACT_CREATED_EVENT, ['source' => $source, 'actor' => $adminActor]);
        $db->exec('COMMIT');
    } catch (Throwable $e) {
        $db->exec('ROLLBACK');
        throw $e;
    }
    return ['result' => 'created', 'uuid' => $uuid, 'errors' => []];
}

/** Whether the record was created from somewhere other than the website application form. */
function memberRecordFromOtherSource(PDO $db, string $applicationUuid): bool
{
    $placeholders = implode(', ', array_fill(0, count(HWFC_MEMBER_OTHER_SOURCE_EVENTS), '?'));
    $query = $db->prepare("SELECT 1 FROM membership_audit WHERE application_uuid = ? AND event_type IN ({$placeholders}) LIMIT 1");
    $query->execute(array_merge([$applicationUuid], HWFC_MEMBER_OTHER_SOURCE_EVENTS));
    return $query->fetchColumn() !== false;
}

## contacts export

/**
 * The records for the phone contacts export: Pending and Active, oldest first.
 * Returns ['contacts' => rows with a telephone number, 'withoutPhone' => how many were left out].
 */
function memberContactsExportRecords(PDO $db): array
{
    $rows = $db->query(<<<'SQL'
        SELECT application_uuid, first_name, last_name, preferred_name, email, phone, status,
               emergency_name, emergency_relationship, emergency_phone,
               second_emergency_name, second_emergency_relationship, second_emergency_phone
        FROM membership_applications
        WHERE status IN ('Pending', 'Active')
        ORDER BY lower(trim(first_name)), lower(trim(last_name)), id
        SQL)->fetchAll();
    $contacts = [];
    $withoutPhone = 0;
    foreach ($rows as $row) {
        if (trim((string) $row['phone']) === '') {
            $withoutPhone++;
            continue;
        }
        $contacts[] = $row;
    }
    return ['contacts' => $contacts, 'withoutPhone' => $withoutPhone];
}

/** Escapes a vCard text value (RFC 6350 section 3.4). */
function memberContactsVcardText(string $value): string
{
    $value = trim(preg_replace('/\s*\R\s*/u', ' ', $value) ?? $value);
    return strtr($value, ['\\' => '\\\\', ',' => '\\,', ';' => '\\;']);
}

/** Folds a content line at 75 octets without splitting a UTF-8 character (RFC 6350 section 3.2). */
function memberContactsVcardFold(string $line): string
{
    $folded = '';
    $length = 0;
    foreach (preg_split('//u', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $character) {
        $size = strlen($character);
        if ($length + $size > 75) {
            $folded .= "\r\n ";
            $length = 1;
        }
        $folded .= $character;
        $length += $size;
    }
    return $folded . "\r\n";
}

/** One vCard 3.0 entry: full name, telephone number, email where held and the HWFC organisation. */
function memberContactsVcard(array $record): string
{
    $first = memberContactsVcardText((string) $record['first_name']);
    $last = memberContactsVcardText((string) $record['last_name']);
    $lines = [
        'BEGIN:VCARD',
        'VERSION:3.0',
        'N:' . $last . ';' . $first . ';;;',
        'FN:' . memberContactsVcardText(trim($record['first_name'] . ' ' . $record['last_name'])),
    ];
    $preferred = trim((string) ($record['preferred_name'] ?? ''));
    if ($preferred !== '') {
        $lines[] = 'NICKNAME:' . memberContactsVcardText($preferred);
    }
    $lines[] = 'ORG:' . HWFC_MEMBER_CONTACTS_ORGANISATION;
    $lines[] = 'TEL;TYPE=CELL:' . memberContactsVcardText((string) $record['phone']);
    $email = trim((string) $record['email']);
    if ($email !== '') {
        $lines[] = 'EMAIL;TYPE=INTERNET:' . memberContactsVcardText($email);
    }
    $note = memberContactsEmergencyNote($record);
    if ($note !== '') {
        $lines[] = 'NOTE:' . $note;
    }
    // A stable identifier, so a phone can recognise a contact imported again from a later export.
    $lines[] = 'UID:urn:uuid:' . preg_replace('/^(.{8})(.{4})(.{4})(.{4})(.{12})$/', '$1-$2-$3-$4-$5', (string) $record['application_uuid']);
    $lines[] = 'END:VCARD';
    return implode('', array_map('memberContactsVcardFold', $lines));
}

/**
 * The person's emergency contacts for the vCard NOTE, one per line (an escaped \n), such as
 * "Emergency contact: Jo Example (Wife) 07700 900002". Blank when none is recorded.
 */
function memberContactsEmergencyNote(array $record): string
{
    $notes = [];
    foreach (['' => 'Emergency contact', 'second_' => 'Second emergency contact'] as $prefix => $label) {
        $name = trim((string) ($record[$prefix . 'emergency_name'] ?? ''));
        $relationship = trim((string) ($record[$prefix . 'emergency_relationship'] ?? ''));
        $phone = trim((string) ($record[$prefix . 'emergency_phone'] ?? ''));
        if ($name === '' && $phone === '') {
            continue;
        }
        $text = $label . ': ' . ($name !== '' ? $name : 'Name not supplied');
        if ($relationship !== '') {
            $text .= ' (' . $relationship . ')';
        }
        if ($phone !== '') {
            $text .= ' ' . $phone;
        }
        $notes[] = memberContactsVcardText($text);
    }
    return implode('\\n', $notes);
}

/** The whole contacts file. */
function memberContactsVcardFile(array $contacts): string
{
    return implode('', array_map('memberContactsVcard', $contacts));
}
