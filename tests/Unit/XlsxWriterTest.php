<?php

namespace Tests\Unit;

use App\Support\Spreadsheet\XlsxSheet;
use App\Support\Spreadsheet\XlsxWriter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class XlsxWriterTest extends TestCase
{
    public function test_columns_are_named_as_excel_names_them(): void
    {
        $this->assertSame(['A', 'Z', 'AA', 'AZ', 'BA', 'ZZ', 'AAA'], array_map(XlsxSheet::column(...), [0, 25, 26, 51, 52, 701, 702]));
    }

    public function test_numbers_stay_numbers_blanks_stay_empty_and_text_is_only_text(): void
    {
        $xml = $this->sheetXml(function (XlsxSheet $sheet) {
            $sheet->row(['حمص & <طحينة>', 0.0, null]);
            $sheet->row(['=1+1', 1.25, "سطر\x07 أول\nسطر ثانٍ"]);
        });

        $sheet = simplexml_load_string($xml);
        $this->assertNotFalse($sheet, 'the sheet is valid XML');
        $rows = $sheet->sheetData->row;
        $this->assertCount(3, $rows);
        $this->assertSame('حمص & <طحينة>', (string) $rows[1]->c[0]->is->t);
        $this->assertSame('0', (string) $rows[1]->c[1]->v);
        $this->assertCount(2, $rows[1]->c, 'an unknown figure has no cell at all, so it never reads as zero');
        $this->assertSame('inlineStr', (string) $rows[2]->c[0]['t']);
        $this->assertStringNotContainsString('<f>', $xml);
        $this->assertSame('1.25', (string) $rows[2]->c[1]->v);
        $this->assertSame("سطر أول\nسطر ثانٍ", (string) $rows[2]->c[2]->is->t);
        $this->assertSame('1', (string) $sheet->sheetViews->sheetView['rightToLeft']);
        $this->assertSame('A1:C3', (string) $sheet->autoFilter['ref']);
    }

    public function test_a_row_of_the_wrong_width_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new XlsxWriter)->sheet('ورقة', ['أ' => 10, 'ب' => 10])->row(['واحد']);
    }

    private function sheetXml(callable $fill): string
    {
        $path = tempnam(sys_get_temp_dir(), 'test');
        $writer = new XlsxWriter;
        $fill($writer->sheet('ورقة', ['الاسم' => 20, 'القيمة' => 10, 'ملاحظة' => 30], 1));
        $writer->save($path);

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($path);

        return $xml;
    }
}
