<?php

declare(strict_types=1);

/*
 * Admin Guides: selected Markdown files from documentation/ shown to signed-in administrators.
 * The guides have one source (the Markdown file); this renders the subset they use
 * (headings, paragraphs, lists, tables, fenced code, bold, italic, inline code and links)
 * with every piece of text escaped, so no HTML from a file reaches the page.
 */

const HWFC_ADMIN_GUIDE_GROUPS = [
    'For Club Officers' => [
        'adminUser' => ['adminUserGuide.md', 'Using The Admin Area', 'Signing in, passwords, the dashboard and the audit trail. Start here.'],
        'membershipSecretary' => ['membershipSecretaryGuide.md', 'Membership Secretary', 'New applications, member details, notes, consent and privacy requests.'],
        'kitManager' => ['kitManagerGuide.md', 'Kit Manager', 'Processing kit orders from payment to hand-over.'],
    ],
    'For The Website Administrator' => [
        'adminAccess' => ['adminAccessOperations.md', 'Admin Access Operations', 'Administrator accounts, server settings, deployment and the acceptance check.'],
        'kitOperations' => ['kitOrderOperations.md', 'Kit Ordering Operations', 'Kit configuration, email recovery, resending to the kit manager and staging copies.'],
        'membershipOperations' => ['membershipOperations.md', 'Membership Operations', 'Member database setup, import and export, and member data commands.'],
    ],
];

/** key => [file, title, summary] for every guide. */
function hwfcAdminGuides(): array
{
    return array_merge(...array_values(HWFC_ADMIN_GUIDE_GROUPS));
}

function hwfcAdminGuidePath(string $file): string
{
    return dirname(__DIR__, 2) . '/documentation/' . $file;
}

function hwfcAdminGuideSlug(string $text): string
{
    $slug = strtolower(trim($text));
    $slug = preg_replace('/[^a-z0-9 _-]/', '', $slug);
    return str_replace(' ', '-', (string) $slug);
}

/** Inline Markdown on one escaped line of text. */
function hwfcAdminGuideInline(string $text): string
{
    $esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $guideFiles = [];
    foreach (hwfcAdminGuides() as $key => [$file]) {
        $guideFiles[$file] = $key;
    }
    // Swap code spans for placeholders so their contents are left alone, while bold and
    // link markup around them still works; restore them at the end.
    $codes = [];
    $text = preg_replace_callback('/`([^`]+)`/', function (array $m) use (&$codes, $esc): string {
        $codes[] = '<code>' . $esc($m[1]) . '</code>';
        return "\x00" . (count($codes) - 1) . "\x00";
    }, $text);
    $part = $esc($text);
    $part = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', function (array $m) use ($guideFiles): string {
        $label = $m[1];
        $target = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
        [$path, $anchor] = array_pad(explode('#', $target, 2), 2, '');
        $file = basename($path);
        if (isset($guideFiles[$file]) && !str_contains($path, '://')) {
            $href = '/admin/guides.php?guide=' . $guideFiles[$file] . ($anchor !== '' ? '#' . rawurlencode($anchor) : '');
        } elseif ($path === '' && $anchor !== '') {
            $href = '#' . rawurlencode($anchor);
        } elseif (preg_match('#^(https://|/(?!/))#', $target)) {
            $href = $target;
        } else {
            return $label; // repository-only links (requirements, ADRs) are shown as text
        }
        return '<a class="textLink" href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '">' . $label . '</a>';
    }, $part);
    $part = preg_replace_callback('/&lt;(https:\/\/[^\s&]+)&gt;/', fn (array $m) => '<a class="textLink" href="' . $m[1] . '">' . $m[1] . '</a>', $part);
    $part = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $part);
    $part = preg_replace('/(?<![\w*])\*(?!\s)(.+?)(?<!\s)\*(?![\w*])/', '<em>$1</em>', $part);
    $out = preg_replace_callback('/\x00(\d+)\x00/', fn (array $m) => $codes[(int) $m[1]], $part);
    return $out;
}

/** Render guide Markdown to HTML; returns [title, html]. */
function hwfcAdminGuideRender(string $markdown): array
{
    $esc = fn (string $v) => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
    $lines = preg_split('/\r?\n/', $markdown);
    $html = '';
    $title = '';
    $paragraph = [];
    $list = null; // 'ul' or 'ol'
    $item = null; // HTML of the open list item
    $flushParagraph = function () use (&$paragraph, &$html): void {
        if ($paragraph) {
            $html .= '<p>' . hwfcAdminGuideInline(implode(' ', $paragraph)) . "</p>\n";
            $paragraph = [];
        }
    };
    $closeList = function () use (&$list, &$item, &$html): void {
        if ($item !== null) {
            $html .= '<li>' . $item . "</li>\n";
            $item = null;
        }
        if ($list !== null) {
            $html .= "</{$list}>\n";
            $list = null;
        }
    };
    for ($i = 0, $n = count($lines); $i < $n; $i++) {
        $line = $lines[$i];
        $trimmed = trim($line);
        if (preg_match('/^(\s*)```/', $line, $fence)) {
            $indent = strlen($fence[1]);
            $code = [];
            for ($i++; $i < $n && !preg_match('/^\s*```\s*$/', $lines[$i]); $i++) {
                $code[] = substr($lines[$i], min($indent, strlen($lines[$i]) - strlen(ltrim($lines[$i]))));
            }
            $block = '<pre class="adminGuideCode"><code>' . $esc(implode("\n", $code)) . '</code></pre>';
            if ($item !== null && $indent > 0) {
                $item .= $block;
            } else {
                $flushParagraph();
                $closeList();
                $html .= $block . "\n";
            }
            continue;
        }
        if ($trimmed === '') {
            $flushParagraph();
            if ($list !== null) {
                // A list continues across blank lines if the next text is another item or indented continuation.
                $next = $lines[$i + 1] ?? '';
                if (!preg_match('/^(\s+\S|\s*([-*]|\d+\.)\s)/', $next)) {
                    $closeList();
                }
            }
            continue;
        }
        if (preg_match('/^(#{1,4})\s+(.*)$/', $trimmed, $m)) {
            $flushParagraph();
            $closeList();
            $level = strlen($m[1]);
            if ($level === 1 && $title === '') {
                $title = $m[2];
                continue;
            }
            $html .= sprintf("<h%d id=\"%s\">%s</h%d>\n", $level, $esc(hwfcAdminGuideSlug($m[2])), hwfcAdminGuideInline($m[2]), $level);
            continue;
        }
        if (str_starts_with($trimmed, '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|[\s:|-]+\|\s*$/', $lines[$i + 1])) {
            $flushParagraph();
            $closeList();
            $cells = fn (string $row) => array_map('trim', explode('|', trim(trim($row), '|')));
            $html .= '<div class="adminTableWrap"><table class="adminTable"><thead><tr>';
            foreach ($cells($line) as $cell) {
                $html .= '<th scope="col">' . hwfcAdminGuideInline($cell) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            for ($i += 2; $i < $n && str_starts_with(trim($lines[$i]), '|'); $i++) {
                $html .= '<tr>';
                foreach ($cells($lines[$i]) as $cell) {
                    $html .= '<td>' . hwfcAdminGuideInline($cell) . '</td>';
                }
                $html .= '</tr>';
            }
            $i--;
            $html .= "</tbody></table></div>\n";
            continue;
        }
        if (preg_match('/^\s{0,3}([-*]|\d+\.)\s+(.*)$/', $line, $m)) {
            $flushParagraph();
            $type = ctype_digit($m[1][0]) ? 'ol' : 'ul';
            if ($list !== $type) {
                $closeList();
                $html .= "<{$type}>\n";
                $list = $type;
            } elseif ($item !== null) {
                $html .= '<li>' . $item . "</li>\n";
            }
            $item = hwfcAdminGuideInline($m[2]);
            continue;
        }
        if ($item !== null && preg_match('/^\s+\S/', $line)) {
            $item .= ' ' . hwfcAdminGuideInline($trimmed);
            continue;
        }
        $closeList();
        $paragraph[] = $trimmed;
    }
    $flushParagraph();
    $closeList();
    return [$title, $html];
}
