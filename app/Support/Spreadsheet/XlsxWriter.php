<?php

namespace App\Support\Spreadsheet;

use RuntimeException;
use ZipArchive;

/**
 * Writes an Excel file (.xlsx): several sheets, right to left, with a fixed header row and a
 * filter on every column. An .xlsx is XML files in a zip, so this needs no library (openspout
 * is kept out on purpose, see composer.json); it only writes, it never reads a file.
 *
 * Rows go to disk as they come, so several sheets can be filled in one pass over the database
 * and a long export does not fill the memory.
 */
final class XlsxWriter
{
    /** @var list<XlsxSheet> */
    private array $sheets = [];

    public static function isAvailable(): bool
    {
        return extension_loaded('zip') && extension_loaded('xmlwriter');
    }

    /**
     * @param  array<string, int>  $columns  the width of each column by its header
     * @param  int  $frozenColumns  how many first columns stay in view while scrolling sideways
     */
    public function sheet(string $name, array $columns, int $frozenColumns = 0): XlsxSheet
    {
        return $this->sheets[] = new XlsxSheet($name, $columns, $frozenColumns);
    }

    public function save(string $path): void
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException("Cannot write the Excel file at {$path}.");
        }

        $types = $links = $list = '';
        foreach ($this->sheets as $i => $sheet) {
            $n = $i + 1;
            $zip->addFile($sheet->finish(), "xl/worksheets/sheet{$n}.xml");
            $types .= "<Override PartName=\"/xl/worksheets/sheet{$n}.xml\" ContentType=\"application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml\"/>";
            $links .= "<Relationship Id=\"rId{$n}\" Type=\"http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet\" Target=\"worksheets/sheet{$n}.xml\"/>";
            $list .= '<sheet name="'.htmlspecialchars($sheet->name, ENT_XML1 | ENT_QUOTES)."\" sheetId=\"{$n}\" r:id=\"rId{$n}\"/>";
        }

        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'."\n";
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$types.'</Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            ."<sheets>{$list}</sheets></workbook>");
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .$links.'<Relationship Id="rIdStyles" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $head.self::STYLES);

        // The zip is written here, from the sheets' temporary files; only then may they go.
        if (! $zip->close()) {
            throw new RuntimeException("Cannot write the Excel file at {$path}.");
        }
        $this->sheets = [];
    }

    /** Style 0: a plain cell. Style 1: a header cell, white on the platform's pine green. */
    private const STYLES = '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        .'<fonts count="2"><font><sz val="11"/><name val="Arial"/></font><font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Arial"/></font></fonts>'
        .'<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill>'
        .'<fill><patternFill patternType="solid"><fgColor rgb="FF0F3D32"/><bgColor indexed="64"/></patternFill></fill></fills>'
        .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
        .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        .'<cellXfs count="2"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf></cellXfs>'
        .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles></styleSheet>';
}
