<?php

declare(strict_types=1);

namespace TileAssistant;

require_once __DIR__ . '/parsedown/Parsedown.php';

/**
 * Markdown → HTML for the scratchpad tile. The output goes straight into the tile's DOM, so:
 *
 *  - safe mode: raw HTML in the markdown is escaped (shown as text), on* attributes dropped,
 *    attribute values escaped
 *  - images are never rendered (they would load automatically — and relative URLs would hit
 *    the Symcon server through the visualization's <base href>); they become plain links
 *  - links only for LINK_SCHEMES, opened in a new tab without opener/referrer; anything else
 *    (relative URLs, javascript:, data:, …) is shown as plain text
 *  - GitHub-style task lists (- [ ] / - [x]) become read-only checkboxes
 */
final class ScratchpadMarkdown extends Vendor\Parsedown
{
    private const LINK_SCHEMES = ['https://', 'http://', 'mailto:', 'tel:'];

    public static function render(string $markdown): string
    {
        $parser = new self();
        $parser->setSafeMode(true);
        $parser->setBreaksEnabled(true);
        $html = $parser->text($markdown);

        // Task lists. Runs on Parsedown's (already escaped) output, so "[ ]" can only be list text.
        return (string)preg_replace_callback(
            '#<li>(<p>)?\[([ xX])\][ \t]+#',
            static fn (array $m): string => '<li class="task">' . $m[1]
                . '<input type="checkbox" disabled' . ($m[2] === ' ' ? '' : ' checked') . '> ',
            $html
        );
    }

    public static function isAllowedLink(string $url): bool
    {
        foreach (self::LINK_SCHEMES as $scheme) {
            if (strncasecmp($url, $scheme, strlen($scheme)) === 0) {
                return true;
            }
        }
        return false;
    }

    /** ![alt](src) → a link to src labelled with alt (subject to the same link rules). */
    protected function inlineImage($Excerpt)
    {
        $inline = parent::inlineImage($Excerpt);
        if (!is_array($inline)) {
            return null;
        }
        $src = (string)($inline['element']['attributes']['src'] ?? '');
        $alt = trim((string)($inline['element']['attributes']['alt'] ?? ''));
        $inline['element'] = [
            'name'       => 'a',
            'text'       => $alt !== '' ? $alt : $src,
            'attributes' => ['href' => $src],
        ];
        return $inline;
    }

    protected function element(array $Element)
    {
        if (($Element['name'] ?? null) === 'a') {
            if (self::isAllowedLink((string)($Element['attributes']['href'] ?? ''))) {
                $Element['attributes']['target'] = '_blank';
                $Element['attributes']['rel'] = 'noopener noreferrer';
            } else {
                // keep the link text, drop the link
                unset($Element['name'], $Element['attributes']);
            }
        }
        return parent::element($Element);
    }
}
