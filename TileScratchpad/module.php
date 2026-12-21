<?php

declare(strict_types=1);

require_once __DIR__ . '/../libs/ScratchpadMarkdown.php';

/**
 * Scratchpad: one page of markdown the agent writes (recipes, lists, longer answers) and the
 * user reads on any device. Each SetPage replaces the page. The markdown is kept in instance
 * attributes (settings.json) and rendered server-side on display (ScratchpadMarkdown, safe mode).
 *
 * Functions:
 *   Scratchpad_SetPage(int $id, string $title, string $markdown): bool
 *   Scratchpad_GetPage(int $id): string   JSON {title, markdown, updated (unix time, 0 = never)}
 *   Scratchpad_Clear(int $id): bool
 */
class TileScratchpad extends IPSModule
{
    public const MAX_MARKDOWN_BYTES = 100000;
    public const MAX_TITLE_CHARS    = 120;

    public function Create()
    {
        // Never delete this line!
        parent::Create();

        $this->RegisterAttributeString('Title', '');
        $this->RegisterAttributeString('Markdown', '');
        $this->RegisterAttributeInteger('Updated', 0);
        $this->SetVisualizationType(2);
    }

    public function ApplyChanges()
    {
        parent::ApplyChanges();
    }

    /** Replaces the page and pushes it to open tiles. */
    public function SetPage(string $Title, string $Markdown): bool
    {
        $title = trim(preg_replace('/\s+/u', ' ', mb_scrub($Title, 'UTF-8')) ?? '');
        $markdown = mb_scrub($Markdown, 'UTF-8');
        if (strlen($markdown) > self::MAX_MARKDOWN_BYTES) {
            throw new InvalidArgumentException('markdown is too large (max ' . intdiv(self::MAX_MARKDOWN_BYTES, 1000) . ' KB)');
        }
        if (mb_strlen($title) > self::MAX_TITLE_CHARS) {
            $title = rtrim(mb_substr($title, 0, self::MAX_TITLE_CHARS - 1)) . '…';
        }

        $this->WriteAttributeString('Title', $title);
        $this->WriteAttributeString('Markdown', $markdown);
        $this->WriteAttributeInteger('Updated', trim($markdown) === '' && $title === '' ? 0 : time());
        $this->UpdateVisualizationValue(json_encode($this->payload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return true;
    }

    public function GetPage(): string
    {
        return json_encode([
            'title'    => $this->ReadAttributeString('Title'),
            'markdown' => $this->ReadAttributeString('Markdown'),
            'updated'  => $this->ReadAttributeInteger('Updated'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function Clear(): bool
    {
        return $this->SetPage('', '');
    }

    public function GetVisualizationTile()
    {
        // Initial state is embedded as a JS object literal. The JSON_HEX_* flags keep the content
        // from closing the <script> element (</script>, <!--) whatever the page contains.
        $initial = json_encode(
            $this->payload(),
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return file_get_contents(__DIR__ . '/module.html') . '<script>handleMessage(' . $initial . ');</script>';
    }

    private function payload(): array
    {
        return [
            'title'   => $this->ReadAttributeString('Title'),
            'html'    => \TileAssistant\ScratchpadMarkdown::render($this->ReadAttributeString('Markdown')),
            'updated' => $this->ReadAttributeInteger('Updated'),
        ];
    }
}
