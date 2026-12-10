<?php

namespace App\Services;

use RuntimeException;
use XMLWriter;
use ZipArchive;

/**
 * Escritor nativo de libros Microsoft Excel (.xlsx / OOXML SpreadsheetML)
 * sin dependencias externas. Soporta múltiples hojas, estilos tipográficos,
 * formato moneda/decimal/entero, encabezados congelados, autofiltro y anchos automáticos.
 */
class XlsxWorkbookWriter
{
    public const STYLE_DEFAULT = 0;

    public const STYLE_HEADER = 1;

    public const STYLE_TITLE = 2;

    public const STYLE_SUBTITLE = 3;

    public const STYLE_CURRENCY = 4;

    public const STYLE_DECIMAL4 = 5;

    public const STYLE_INTEGER = 6;

    public const STYLE_TOTAL_LABEL = 7;

    public const STYLE_TOTAL_CURRENCY = 8;

    public const STYLE_TOTAL_DECIMAL4 = 9;

    public const STYLE_TOTAL_INTEGER = 10;

    public const STYLE_STATUS_OK = 11;

    public const STYLE_STATUS_VOID = 12;

    public const STYLE_SECTION = 13;

    public const STYLE_ZEBRA = 14;

    public const STYLE_ZEBRA_CURRENCY = 15;

    public const STYLE_ZEBRA_DECIMAL4 = 16;

    public const STYLE_CENTER = 17;

    public const STYLE_ZEBRA_CENTER = 18;

    /**
     * @var array<int, array{
     *   name: string,
     *   rows: array<int, array<int, array{value: string|int|float|null, type: string, style: int}>>,
     *   freeze_row: int,
     *   auto_filter: ?array{row: int, from_col: int, to_col: int, to_row?: int},
     *   col_widths: array<int, float>,
     *   merges: array<int, string>
     * }>
     */
    private array $sheets = [];

    /**
     * @param  array<int, array<int, array{value: string|int|float|null, type?: string, style?: int}|string|int|float|null>>  $rows
     * @param  array<int, float>  $colWidths
     * @param  array<int, string>  $merges
     */
    public function addSheet(
        string $name,
        array $rows,
        int $freezeRow = 0,
        ?array $autoFilter = null,
        array $colWidths = [],
        array $merges = []
    ): self {
        $safeName = $this->sanitizeSheetName($name);
        $normalizedRows = [];
        $maxWidths = $colWidths;

        foreach ($rows as $rowIndex => $row) {
            $normalizedRow = [];
            foreach (array_values($row) as $colIndex => $cell) {
                if (is_array($cell) && array_key_exists('value', $cell)) {
                    $value = $cell['value'];
                    $type = (string) ($cell['type'] ?? (is_int($value) || is_float($value) ? 'n' : 's'));
                    $style = (int) ($cell['style'] ?? self::STYLE_DEFAULT);
                } else {
                    $value = $cell;
                    $type = (is_int($value) || is_float($value)) ? 'n' : 's';
                    $style = self::STYLE_DEFAULT;
                }

                $normalizedRow[] = [
                    'value' => $value,
                    'type' => $type,
                    'style' => $style,
                ];

                if (! array_key_exists($colIndex, $colWidths)) {
                    $len = $this->estimateCellWidth($value, $style);
                    $maxWidths[$colIndex] = max($maxWidths[$colIndex] ?? 10.0, $len);
                }
            }
            $normalizedRows[$rowIndex] = $normalizedRow;
        }

        foreach ($maxWidths as $colIdx => $width) {
            $maxWidths[$colIdx] = min(48.0, max(9.0, $width));
        }

        $this->sheets[] = [
            'name' => $safeName,
            'rows' => $normalizedRows,
            'freeze_row' => max(0, $freezeRow),
            'auto_filter' => $autoFilter,
            'col_widths' => $maxWidths,
            'merges' => $merges,
        ];

        return $this;
    }

    public function saveToFile(string $fullPath): void
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión ZipArchive de PHP no está habilitada en el servidor.');
        }

        if ($this->sheets === []) {
            throw new RuntimeException('El libro Excel debe contener al menos una hoja.');
        }

        $dir = dirname($fullPath);
        if (! is_dir($dir) && ! @mkdir($dir, 0755, true) && ! is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio para el archivo Excel: {$dir}");
        }

        if (file_exists($fullPath)) {
            @unlink($fullPath);
        }

        $zip = new ZipArchive;
        $opened = $zip->open($fullPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($opened !== true) {
            throw new RuntimeException("No se pudo crear el archivo Excel (.xlsx) en {$fullPath} (código {$opened}).");
        }

        try {
            $zip->addFromString('[Content_Types].xml', $this->buildContentTypesXml());
            $zip->addFromString('_rels/.rels', $this->buildRootRelsXml());
            $zip->addFromString('xl/workbook.xml', $this->buildWorkbookXml());
            $zip->addFromString('xl/_rels/workbook.xml.rels', $this->buildWorkbookRelsXml());
            $zip->addFromString('xl/styles.xml', $this->buildStylesXml());

            foreach ($this->sheets as $index => $sheet) {
                $sheetNumber = $index + 1;
                $zip->addFromString(
                    "xl/worksheets/sheet{$sheetNumber}.xml",
                    $this->buildWorksheetXml($sheet)
                );
            }

            $zip->close();
        } catch (\Throwable $e) {
            @$zip->close();
            if (file_exists($fullPath)) {
                @unlink($fullPath);
            }
            throw $e;
        }
    }

    public function toBinaryString(): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'glp_xlsx_');
        if ($tmpPath === false) {
            throw new RuntimeException('No se pudo crear un archivo temporal para generar el Excel.');
        }

        try {
            $this->saveToFile($tmpPath);
            $bytes = file_get_contents($tmpPath);
            if ($bytes === false) {
                throw new RuntimeException('No se pudo leer el archivo Excel temporal.');
            }

            return $bytes;
        } finally {
            if (file_exists($tmpPath)) {
                @unlink($tmpPath);
            }
        }
    }

    public static function columnLetter(int $zeroBasedIndex): string
    {
        $n = $zeroBasedIndex + 1;
        $letters = '';
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $letters = chr(65 + $mod).$letters;
            $n = intdiv($n - 1, 26);
        }

        return $letters;
    }

    private function sanitizeSheetName(string $name): string
    {
        $clean = preg_replace('/[:\\\\\/\?\*\[\]]+/', ' ', trim($name)) ?: 'Hoja';
        $clean = trim($clean, " \t\n\r\0\x0B'");
        if ($clean === '') {
            $clean = 'Hoja';
        }
        $clean = mb_substr($clean, 0, 31, 'UTF-8');

        $existing = array_map(static fn (array $s): string => mb_strtolower($s['name'], 'UTF-8'), $this->sheets);
        $candidate = $clean;
        $counter = 2;
        while (in_array(mb_strtolower($candidate, 'UTF-8'), $existing, true)) {
            $suffix = "_{$counter}";
            $candidate = mb_substr($clean, 0, 31 - strlen($suffix), 'UTF-8').$suffix;
            $counter++;
        }

        return $candidate;
    }

    private function estimateCellWidth(mixed $value, int $style): float
    {
        if ($value === null || $value === '') {
            return 10.0;
        }
        if (in_array($style, [self::STYLE_TITLE, self::STYLE_SUBTITLE, self::STYLE_SECTION], true)) {
            return 12.0;
        }
        if (in_array($style, [self::STYLE_CURRENCY, self::STYLE_TOTAL_CURRENCY, self::STYLE_ZEBRA_CURRENCY], true)) {
            return max(15.0, strlen(number_format((float) $value, 2)) + 6.0);
        }
        if (in_array($style, [self::STYLE_DECIMAL4, self::STYLE_TOTAL_DECIMAL4, self::STYLE_ZEBRA_DECIMAL4], true)) {
            return max(14.0, strlen(number_format((float) $value, 4)) + 4.0);
        }

        return (float) mb_strlen((string) $value, 'UTF-8') + 3.5;
    }

    private function sanitizeXmlText(string $text): string
    {
        // Eliminar caracteres de control prohibidos en XML 1.0
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';

        // Defensa en profundidad frente a inyección de fórmulas en hojas de cálculo
        if ($clean !== '' && in_array($clean[0], ['=', '+', '@'], true)) {
            $clean = "'".$clean;
        }

        return $clean;
    }

    private function buildContentTypesXml(): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElement('Types');
        $w->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/content-types');

        $w->startElement('Default');
        $w->writeAttribute('Extension', 'rels');
        $w->writeAttribute('ContentType', 'application/vnd.openxmlformats-package.relationships+xml');
        $w->endElement();

        $w->startElement('Default');
        $w->writeAttribute('Extension', 'xml');
        $w->writeAttribute('ContentType', 'application/xml');
        $w->endElement();

        $w->startElement('Override');
        $w->writeAttribute('PartName', '/xl/workbook.xml');
        $w->writeAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml');
        $w->endElement();

        $w->startElement('Override');
        $w->writeAttribute('PartName', '/xl/styles.xml');
        $w->writeAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml');
        $w->endElement();

        foreach ($this->sheets as $index => $_) {
            $num = $index + 1;
            $w->startElement('Override');
            $w->writeAttribute('PartName', "/xl/worksheets/sheet{$num}.xml");
            $w->writeAttribute('ContentType', 'application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml');
            $w->endElement();
        }

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    private function buildRootRelsXml(): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElement('Relationships');
        $w->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/relationships');

        $w->startElement('Relationship');
        $w->writeAttribute('Id', 'rId1');
        $w->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument');
        $w->writeAttribute('Target', 'xl/workbook.xml');
        $w->endElement();

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    private function buildWorkbookXml(): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElement('workbook');
        $w->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $w->writeAttribute('xmlns:r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $w->startElement('sheets');
        foreach ($this->sheets as $index => $sheet) {
            $num = $index + 1;
            $w->startElement('sheet');
            $w->writeAttribute('name', $sheet['name']);
            $w->writeAttribute('sheetId', (string) $num);
            $w->writeAttribute('r:id', "rId{$num}");
            $w->endElement();
        }
        $w->endElement();

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    private function buildWorkbookRelsXml(): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElement('Relationships');
        $w->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/package/2006/relationships');

        foreach ($this->sheets as $index => $_) {
            $num = $index + 1;
            $w->startElement('Relationship');
            $w->writeAttribute('Id', "rId{$num}");
            $w->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet');
            $w->writeAttribute('Target', "worksheets/sheet{$num}.xml");
            $w->endElement();
        }

        $styleRelId = count($this->sheets) + 1;
        $w->startElement('Relationship');
        $w->writeAttribute('Id', "rId{$styleRelId}");
        $w->writeAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles');
        $w->writeAttribute('Target', 'styles.xml');
        $w->endElement();

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }

    private function buildStylesXml(): string
    {
        return <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
    <numFmts count="3">
        <numFmt numFmtId="164" formatCode="&quot;RD$ &quot;#,##0.00"/>
        <numFmt numFmtId="165" formatCode="#,##0.0000"/>
        <numFmt numFmtId="166" formatCode="#,##0"/>
    </numFmts>
    <fonts count="8">
        <font><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>
        <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
        <font><b/><sz val="14"/><color rgb="FF0F172A"/><name val="Calibri"/></font>
        <font><sz val="10"/><color rgb="FF475569"/><name val="Calibri"/></font>
        <font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>
        <font><b/><sz val="10"/><color rgb="FF065F46"/><name val="Calibri"/></font>
        <font><b/><sz val="10"/><color rgb="FF991B1B"/><name val="Calibri"/></font>
        <font><b/><sz val="11"/><color rgb="FF1D4ED8"/><name val="Calibri"/></font>
    </fonts>
    <fills count="8">
        <fill><patternFill patternType="none"/></fill>
        <fill><patternFill patternType="gray125"/></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FF0F172A"/><bgColor indexed="64"/></patternFill></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFE2E8F0"/><bgColor indexed="64"/></patternFill></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFECFDF5"/><bgColor indexed="64"/></patternFill></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFFEF2F2"/><bgColor indexed="64"/></patternFill></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFEFF6FF"/><bgColor indexed="64"/></patternFill></fill>
        <fill><patternFill patternType="solid"><fgColor rgb="FFF8FAFC"/><bgColor indexed="64"/></patternFill></fill>
    </fills>
    <borders count="3">
        <border><left/><right/><top/><bottom/><diagonal/></border>
        <border>
            <left style="thin"><color rgb="FFE2E8F0"/></left>
            <right style="thin"><color rgb="FFE2E8F0"/></right>
            <top style="thin"><color rgb="FFE2E8F0"/></top>
            <bottom style="thin"><color rgb="FFE2E8F0"/></bottom>
            <diagonal/>
        </border>
        <border>
            <left style="thin"><color rgb="FFCBD5E1"/></left>
            <right style="thin"><color rgb="FFCBD5E1"/></right>
            <top style="medium"><color rgb="FF0F172A"/></top>
            <bottom style="double"><color rgb="FF0F172A"/></bottom>
            <diagonal/>
        </border>
    </borders>
    <cellStyleXfs count="1">
        <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
    </cellStyleXfs>
    <cellXfs count="19">
        <!-- 0: DEFAULT -->
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center"/></xf>
        <!-- 1: HEADER -->
        <xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>
        <!-- 2: TITLE -->
        <xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>
        <!-- 3: SUBTITLE -->
        <xf numFmtId="0" fontId="3" fillId="0" borderId="0" xfId="0" applyFont="1"><alignment vertical="center"/></xf>
        <!-- 4: CURRENCY -->
        <xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 5: DECIMAL4 -->
        <xf numFmtId="165" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 6: INTEGER -->
        <xf numFmtId="166" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 7: TOTAL_LABEL -->
        <xf numFmtId="0" fontId="4" fillId="3" borderId="2" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>
        <!-- 8: TOTAL_CURRENCY -->
        <xf numFmtId="164" fontId="4" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 9: TOTAL_DECIMAL4 -->
        <xf numFmtId="165" fontId="4" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 10: TOTAL_INTEGER -->
        <xf numFmtId="166" fontId="4" fillId="3" borderId="2" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 11: STATUS_OK -->
        <xf numFmtId="0" fontId="5" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
        <!-- 12: STATUS_VOID -->
        <xf numFmtId="0" fontId="6" fillId="5" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
        <!-- 13: SECTION -->
        <xf numFmtId="0" fontId="7" fillId="6" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>
        <!-- 14: ZEBRA -->
        <xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1"><alignment vertical="center"/></xf>
        <!-- 15: ZEBRA_CURRENCY -->
        <xf numFmtId="164" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 16: ZEBRA_DECIMAL4 -->
        <xf numFmtId="165" fontId="0" fillId="7" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>
        <!-- 17: CENTER -->
        <xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
        <!-- 18: ZEBRA_CENTER -->
        <xf numFmtId="0" fontId="0" fillId="7" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>
    </cellXfs>
</styleSheet>
XML;
    }

    /**
     * @param  array{
     *   name: string,
     *   rows: array<int, array<int, array{value: string|int|float|null, type: string, style: int}>>,
     *   freeze_row: int,
     *   auto_filter: ?array{row: int, from_col: int, to_col: int, to_row?: int},
     *   col_widths: array<int, float>,
     *   merges: array<int, string>
     * }  $sheet
     */
    private function buildWorksheetXml(array $sheet): string
    {
        $w = new XMLWriter;
        $w->openMemory();
        $w->startDocument('1.0', 'UTF-8', 'yes');
        $w->startElement('worksheet');
        $w->writeAttribute('xmlns', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        // Vista con fila de encabezado congelada
        $w->startElement('sheetViews');
        $w->startElement('sheetView');
        $w->writeAttribute('workbookViewId', '0');
        if ($sheet['freeze_row'] > 0) {
            $topRow = $sheet['freeze_row'] + 1;
            $w->startElement('pane');
            $w->writeAttribute('ySplit', (string) $sheet['freeze_row']);
            $w->writeAttribute('topLeftCell', "A{$topRow}");
            $w->writeAttribute('activePane', 'bottomLeft');
            $w->writeAttribute('state', 'frozen');
            $w->endElement();
            $w->startElement('selection');
            $w->writeAttribute('pane', 'bottomLeft');
            $w->writeAttribute('activeCell', "A{$topRow}");
            $w->writeAttribute('sqref', "A{$topRow}");
            $w->endElement();
        }
        $w->endElement();
        $w->endElement();

        // Anchos de columnas
        if ($sheet['col_widths'] !== []) {
            ksort($sheet['col_widths']);
            $w->startElement('cols');
            foreach ($sheet['col_widths'] as $colIndex => $width) {
                $colNum = $colIndex + 1;
                $w->startElement('col');
                $w->writeAttribute('min', (string) $colNum);
                $w->writeAttribute('max', (string) $colNum);
                $w->writeAttribute('width', number_format($width, 2, '.', ''));
                $w->writeAttribute('customWidth', '1');
                $w->endElement();
            }
            $w->endElement();
        }

        // Datos de filas y celdas
        $w->startElement('sheetData');
        foreach ($sheet['rows'] as $rowIdx => $cells) {
            $rowNumber = $rowIdx + 1;
            $w->startElement('row');
            $w->writeAttribute('r', (string) $rowNumber);

            $isHeaderRow = isset($cells[0]['style']) && $cells[0]['style'] === self::STYLE_HEADER;
            $isTitleRow = isset($cells[0]['style']) && $cells[0]['style'] === self::STYLE_TITLE;
            if ($isHeaderRow) {
                $w->writeAttribute('ht', '24');
                $w->writeAttribute('customHeight', '1');
            } elseif ($isTitleRow) {
                $w->writeAttribute('ht', '22');
                $w->writeAttribute('customHeight', '1');
            }

            foreach ($cells as $colIdx => $cell) {
                $ref = self::columnLetter($colIdx).$rowNumber;
                $val = $cell['value'];
                $style = $cell['style'];
                $type = $cell['type'];

                $w->startElement('c');
                $w->writeAttribute('r', $ref);
                if ($style > 0) {
                    $w->writeAttribute('s', (string) $style);
                }

                if ($val !== null && $val !== '') {
                    if ($type === 'n' && is_numeric($val)) {
                        $w->writeAttribute('t', 'n');
                        $w->writeElement('v', (string) $val);
                    } else {
                        $w->writeAttribute('t', 'inlineStr');
                        $w->startElement('is');
                        $w->startElement('t');
                        $safeText = $this->sanitizeXmlText((string) $val);
                        if (str_starts_with($safeText, ' ') || str_ends_with($safeText, ' ')) {
                            $w->writeAttribute('xml:space', 'preserve');
                        }
                        $w->text($safeText);
                        $w->endElement();
                        $w->endElement();
                    }
                }

                $w->endElement();
            }

            $w->endElement();
        }
        $w->endElement();

        // Autofiltro (ECMA-376 requiere autoFilter ANTES de mergeCells)
        if ($sheet['auto_filter'] !== null && count($sheet['rows']) >= $sheet['auto_filter']['row']) {
            $af = $sheet['auto_filter'];
            $endRow = min(count($sheet['rows']), max($af['row'], (int) ($af['to_row'] ?? count($sheet['rows']))));
            $startRef = self::columnLetter($af['from_col']).$af['row'];
            $endRef = self::columnLetter($af['to_col']).$endRow;
            $w->startElement('autoFilter');
            $w->writeAttribute('ref', "{$startRef}:{$endRef}");
            $w->endElement();
        }

        // Celdas combinadas (títulos / secciones)
        if ($sheet['merges'] !== []) {
            $w->startElement('mergeCells');
            $w->writeAttribute('count', (string) count($sheet['merges']));
            foreach ($sheet['merges'] as $mergeRange) {
                $w->startElement('mergeCell');
                $w->writeAttribute('ref', $mergeRange);
                $w->endElement();
            }
            $w->endElement();
        }

        $w->endElement();
        $w->endDocument();

        return $w->outputMemory();
    }
}
