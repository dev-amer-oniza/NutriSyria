<?php

namespace App\Support\Spreadsheet;

use InvalidArgumentException;
use RuntimeException;
use XMLWriter;

/**
 * One sheet of an XlsxWriter file. A number stays a number, null is an empty cell, and every
 * string is stored as text: a name starting with "=" is never run as a formula.
 */
final class XlsxSheet
{
    /** The longest text one Excel cell takes. */
    private const MAX_TEXT = 32767;

    private const FLUSH_EVERY = 500;

    private readonly XMLWriter $xml;

    private readonly string $file;

    private readonly int $width;

    private int $rows = 0;

    /** @param  array<string, int>  $columns  the width of each column by its header */
    public function __construct(public readonly string $name, array $columns, int $frozenColumns = 0)
    {
        if ($columns === [] || mb_strlen($name) > 31 || preg_match('#[\[\]:*?/\\\\]#u', $name)) {
            throw new InvalidArgumentException("Not a valid sheet: {$name}");
        }
        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        if ($file === false) {
            throw new RuntimeException('Cannot create a temporary file for the Excel sheet.');
        }
        $this->file = $file;
        $this->width = count($columns);

        $this->xml = new XMLWriter;
        $this->xml->openUri($file);
        $this->xml->startDocument('1.0', 'UTF-8', 'yes');
        $this->xml->startElement('worksheet');
        $this->xml->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $this->view($frozenColumns);

        $this->xml->startElement('cols');
        foreach (array_values($columns) as $i => $width) {
            $this->xml->startElement('col');
            $this->xml->writeAttribute('min', (string) ($i + 1));
            $this->xml->writeAttribute('max', (string) ($i + 1));
            $this->xml->writeAttribute('width', (string) $width);
            $this->xml->writeAttribute('customWidth', '1');
            $this->xml->endElement();
        }
        $this->xml->endElement();

        $this->xml->startElement('sheetData');
        $this->write(array_keys($columns), 1);
    }

    /** The sheet's temporary file goes with it, also when the export stopped half way. */
    public function __destruct()
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }

    /** @param  list<string|int|float|null>  $cells  one for each column */
    public function row(array $cells): void
    {
        if (count($cells) !== $this->width) {
            throw new InvalidArgumentException(sprintf('Sheet "%s" has %d columns, a row came with %d.', $this->name, $this->width, count($cells)));
        }
        $this->write($cells);
    }

    /** Closes the sheet and returns its XML file. */
    public function finish(): string
    {
        $this->xml->endElement();
        $this->xml->startElement('autoFilter');
        $this->xml->writeAttribute('ref', 'A1:'.self::column($this->width - 1).$this->rows);
        $this->xml->endElement();
        $this->xml->endElement();
        $this->xml->endDocument();
        $this->xml->flush();

        return $this->file;
    }

    /** 0 is A, 25 is Z, 26 is AA. */
    public static function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** Right to left, with the header row (and the first columns) always in view. */
    private function view(int $frozenColumns): void
    {
        $this->xml->startElement('sheetViews');
        $this->xml->startElement('sheetView');
        $this->xml->writeAttribute('rightToLeft', '1');
        $this->xml->writeAttribute('workbookViewId', '0');
        $this->xml->startElement('pane');
        if ($frozenColumns > 0) {
            $this->xml->writeAttribute('xSplit', (string) $frozenColumns);
        }
        $this->xml->writeAttribute('ySplit', '1');
        $this->xml->writeAttribute('topLeftCell', self::column($frozenColumns).'2');
        $this->xml->writeAttribute('activePane', $frozenColumns > 0 ? 'bottomRight' : 'bottomLeft');
        $this->xml->writeAttribute('state', 'frozen');
        $this->xml->endElement();
        $this->xml->endElement();
        $this->xml->endElement();
    }

    /** @param  list<string|int|float|null>  $cells */
    private function write(array $cells, int $style = 0): void
    {
        $this->rows++;
        $this->xml->startElement('row');
        $this->xml->writeAttribute('r', (string) $this->rows);
        foreach ($cells as $i => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $this->xml->startElement('c');
            $this->xml->writeAttribute('r', self::column($i).$this->rows);
            if ($style > 0) {
                $this->xml->writeAttribute('s', (string) $style);
            }
            if (is_string($value)) {
                $this->xml->writeAttribute('t', 'inlineStr');
                $this->xml->startElement('is');
                $this->xml->startElement('t');
                $this->xml->writeAttribute('xml:space', 'preserve');
                $this->xml->text(self::clean($value));
                $this->xml->endElement();
                $this->xml->endElement();
            } else {
                $this->xml->writeElement('v', (string) $value);
            }
            $this->xml->endElement();
        }
        $this->xml->endElement();

        if ($this->rows % self::FLUSH_EVERY === 0) {
            $this->xml->flush();
        }
    }

    /** Without the control characters XML does not allow: one of them and Excel refuses the file. */
    private static function clean(string $text): string
    {
        $text = mb_scrub($text, 'UTF-8');

        return mb_substr((string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text), 0, self::MAX_TEXT);
    }
}
