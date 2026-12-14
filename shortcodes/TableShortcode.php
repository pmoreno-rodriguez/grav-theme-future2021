<?php

/**
* @author Pedro Moreno https://pmdesign.dev
* @license Public Domain
* @url https://github.com/pmoreno-rodriguez/grav-theme-future2021
*/

namespace Grav\Plugin\Shortcodes;

use Thunder\Shortcode\Shortcode\ShortcodeInterface;

class TableShortcode extends Shortcode
{
    public function init(): void
    {
        $handler = function (ShortcodeInterface $shortcode) {
            $tableClass = trim((string) $shortcode->getParameter('class', ''));
            $wrapperClass = trim((string) $shortcode->getParameter('wrapper-class', 'responsive'));
            $caption = trim((string) $shortcode->getParameter('caption', ''));
            $hasHeader = $this->toBool($shortcode->getParameter('header', true));
            $rawContent = trim((string) $shortcode->getContent());

            $rows = $this->parseRows($rawContent);
            $headerCells = [];
            $bodyRows = [];

            if (empty($rows)) {
                if ($rawContent === '' || stripos($rawContent, '<table') === false) {
                    return '';
                }

                $tableData = $this->parseHtmlTable($rawContent);
                $headerCells = $tableData['header'];
                $bodyRows = $tableData['rows'];

                if ($hasHeader) {
                    if (empty($headerCells) && !empty($bodyRows)) {
                        $headerCells = array_shift($bodyRows);
                    }
                } else {
                    if (!empty($headerCells)) {
                        array_unshift($bodyRows, $headerCells);
                        $headerCells = [];
                    }
                }

                if (empty($headerCells) && empty($bodyRows)) {
                    return '';
                }
            } else {
                $startIndex = 0;
                if ($hasHeader) {
                    if (count($rows) >= 2 && $this->isSeparatorRow($rows[1])) {
                        $headerCells = $rows[0];
                        $startIndex = 2;
                    } else {
                        $headerCells = $rows[0];
                        $startIndex = 1;
                    }
                }

                for ($index = $startIndex; $index < count($rows); $index++) {
                    if ($this->isSeparatorRow($rows[$index])) {
                        continue;
                    }
                    $bodyRows[] = $rows[$index];
                }
            }

            return $this->grav['twig']->processTemplate(
                'partials/shortcodes/table.html.twig',
                [
                    'shortcode' => $shortcode,
                    'table_class' => $tableClass,
                    'wrapper_class' => $wrapperClass,
                    'caption' => $caption,
                    'header_cells' => $headerCells,
                    'body_rows' => $bodyRows,
                ]
            );
        };

        $this->shortcode->getHandlers()->add('sc-table', $handler);
    }

    private function parseHtmlTable(string $html): array
    {
        $header = [];
        $rows = [];

        if (!class_exists(\DOMDocument::class)) {
            $this->grav['log']->warning('Future2021 Theme: DOMDocument is required to parse HTML in sc-table');
            return ['header' => $header, 'rows' => $rows];
        }

        $document = new \DOMDocument();
        $previousInternalErrors = libxml_use_internal_errors(true);

        try {
            if (!$document->loadHTML('<?xml encoding="utf-8" ?>' . $html, LIBXML_NONET)) {
                return ['header' => $header, 'rows' => $rows];
            }

            $table = $document->getElementsByTagName('table')->item(0);
            if (!$table) {
                return ['header' => $header, 'rows' => $rows];
            }

            $thead = $table->getElementsByTagName('thead')->item(0);
            if ($thead) {
                $theadRow = $thead->getElementsByTagName('tr')->item(0);
                if ($theadRow) {
                    $header = $this->extractCellsFromRow($theadRow);
                }
            }

            $rowNodes = $table->getElementsByTagName('tr');
            foreach ($rowNodes as $rowNode) {
                if ($rowNode->parentNode && strtolower($rowNode->parentNode->nodeName) === 'thead') {
                    continue;
                }

                $cells = $this->extractCellsFromRow($rowNode);
                if (!empty($cells)) {
                    $rows[] = $cells;
                }
            }

            return ['header' => $header, 'rows' => $rows];
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousInternalErrors);
        }
    }

    private function extractCellsFromRow(\DOMElement $rowNode): array
    {
        $cells = [];

        foreach ($rowNode->childNodes as $child) {
            if (!($child instanceof \DOMElement)) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if ($tag !== 'th' && $tag !== 'td') {
                continue;
            }

            $value = trim(html_entity_decode($child->textContent ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $cells[] = $value;
        }

        return $cells;
    }

    private function parseRows(string $content): array
    {
        $lines = preg_split('/\R/u', $content) ?: [];
        $rows = [];

        foreach ($lines as $line) {
            $trimmed = trim($line);
            $trimmed = preg_replace('/^\s*<p>\s*/i', '', $trimmed) ?? $trimmed;
            $trimmed = preg_replace('/\s*<\/p>\s*$/i', '', $trimmed) ?? $trimmed;
            $trimmed = preg_replace('/\s*<br\s*\/?>\s*$/i', '', $trimmed) ?? $trimmed;
            if ($trimmed === '' || strpos($trimmed, '|') === false) {
                continue;
            }

            $cells = $this->splitRow($trimmed);
            if (reset($cells) === '') {
                array_shift($cells);
            }
            if (end($cells) === '') {
                array_pop($cells);
            }

            if (!empty($cells)) {
                $rows[] = $cells;
            }
        }

        return $rows;
    }

    private function splitRow(string $row): array
    {
        $cells = [];
        $cell = '';
        $length = strlen($row);

        for ($index = 0; $index < $length; $index++) {
            $character = $row[$index];

            if ($character === '\\' && $index + 1 < $length && $row[$index + 1] === '|') {
                $cell .= '|';
                $index++;
                continue;
            }

            if ($character === '|') {
                $cells[] = trim($cell);
                $cell = '';
                continue;
            }

            $cell .= $character;
        }

        $cells[] = trim($cell);

        return $cells;
    }

    private function isSeparatorRow(array $cells): bool
    {
        if (empty($cells)) {
            return false;
        }

        foreach ($cells as $cell) {
            if (!preg_match('/^:?-{3,}:?$/', str_replace(' ', '', $cell))) {
                return false;
            }
        }

        return true;
    }

    private function toBool($value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_numeric($value)) {
            return (int) $value !== 0;
        }

        $normalized = strtolower(trim((string) $value));
        return in_array($normalized, ['1', 'true', 'yes', 'on'], true);
    }
}
