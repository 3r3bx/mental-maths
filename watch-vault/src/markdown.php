<?php
declare(strict_types=1);
defined('WV') or exit;

/*
 * A small, safe subset of Markdown for the long-text fields:
 * blank line = new paragraph, "# " / "## " headings, "- " lists,
 * **bold**, *italic*, [text](https://link) and bare https:// links.
 * Everything is HTML-escaped first, so nothing typed can inject markup.
 */
function md(?string $s): string
{
    $s = trim(str_replace("\r\n", "\n", (string)$s));
    if ($s === '') {
        return '';
    }
    $html = '';
    foreach (preg_split("/\n\s*\n/", $s) as $block) {
        $lines = explode("\n", $block);
        if (preg_match('/^(#{1,3})\s+(.*)$/', $lines[0], $m) && count($lines) === 1) {
            $level = strlen($m[1]) + 2; // # -> h3
            $html .= "<h$level>" . md_inline($m[2]) . "</h$level>";
            continue;
        }
        $isList = true;
        foreach ($lines as $l) {
            if (!preg_match('/^\s*[-*•]\s+/', $l)) {
                $isList = false;
                break;
            }
        }
        if ($isList) {
            $html .= '<ul>';
            foreach ($lines as $l) {
                $html .= '<li>' . md_inline(preg_replace('/^\s*[-*•]\s+/', '', $l)) . '</li>';
            }
            $html .= '</ul>';
            continue;
        }
        $html .= '<p>' . implode('<br>', array_map('md_inline', $lines)) . '</p>';
    }
    return $html;
}

function md_inline(string $s): string
{
    $s = h($s);
    $s = preg_replace_callback(
        '~\[([^\]]+)\]\((https?://[^\s)]+)\)|(https?://[^\s<]+[^\s<.,;:!?)\'"])~',
        function ($m) {
            $url = $m[2] !== '' ? $m[2] : $m[3];
            $text = $m[2] !== '' ? $m[1] : $m[3];
            return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $text . '</a>';
        },
        $s
    );
    $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<![*\w])\*(?!\s)(.+?)(?<!\s)\*(?![*\w])/', '<em>$1</em>', $s);
    return $s;
}
