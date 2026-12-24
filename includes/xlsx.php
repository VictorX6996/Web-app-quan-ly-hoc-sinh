<?php
// Bộ ghi tệp Excel .xlsx tối giản, không cần thư viện ngoài (nén bằng includes/zip.php, chạy được cả khi PHP tắt tiện ích zip).
// Mỗi sheet: dòng tiêu đề in đậm + các dòng dữ liệu; số được ghi dạng số, còn lại là chuỗi.

require_once __DIR__ . '/zip.php';

final class SimpleXlsx
{
    private array $sheets = [];

    /** $rows: mảng các dòng (mảng giá trị). $widths: độ rộng cột (tùy chọn). */
    public function addSheet(string $name, array $header, array $rows, array $widths = []): void
    {
        $name = mb_substr(preg_replace('/[\[\]\*\?\/\\\\:]/u', ' ', $name), 0, 31);
        $this->sheets[] = compact('name', 'header', 'rows', 'widths');
    }

    // Ghi tệp .xlsx: các phần XML bắt buộc (kiểu nội dung, quan hệ, workbook, định dạng) + mỗi sheet một tệp XML
    public function save(string $path): void
    {
        $zip = zip_writer($path);

        $n = count($this->sheets);
        $ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
        $wbSheets = $wbRels = '';
        for ($i = 1; $i <= $n; $i++) {
            $ct .= '<Override PartName="/xl/worksheets/sheet' . $i . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . $this->x($this->sheets[$i - 1]['name']) . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $wbRels .= '<Relationship Id="rId' . $i . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $i . '.xml"/>';
        }
        $zip->addFromString('[Content_Types].xml', $ct . '</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
            . $wbSheets . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $wbRels . '<Relationship Id="rId' . ($n + 1) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>');
        // Kiểu 0: thường; kiểu 1: tiêu đề đậm, nền đỏ nhạt
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><color rgb="FF721B30"/><name val="Calibri"/></font></fonts>'
            . '<fills count="3"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill><fill><patternFill patternType="solid"><fgColor rgb="FFF7E9EC"/></patternFill></fill></fills>'
            . '<borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs>'
            . '<cellXfs count="2"><xf/><xf fontId="1" fillId="2" applyFont="1" applyFill="1"/></cellXfs></styleSheet>');

        foreach ($this->sheets as $i => $s) $zip->addFromString('xl/worksheets/sheet' . ($i + 1) . '.xml', $this->sheetXml($s));
        $zip->close();
    }

    // XML của một sheet: cố định dòng tiêu đề, độ rộng cột, dòng tiêu đề in đậm rồi các dòng dữ liệu
    private function sheetXml(array $s): string
    {
        $h = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>';
        $cols = count($s['header']);
        $h .= '<cols>';
        for ($c = 0; $c < $cols; $c++) {
            $w = $s['widths'][$c] ?? max(10, min(45, mb_strlen((string)$s['header'][$c]) + 4));
            $h .= '<col min="' . ($c + 1) . '" max="' . ($c + 1) . '" width="' . $w . '" customWidth="1"/>';
        }
        $h .= '</cols><sheetData>' . $this->row(1, $s['header'], 1);
        foreach ($s['rows'] as $r => $row) $h .= $this->row($r + 2, array_values($row), 0);
        return $h . '</sheetData></worksheet>';
    }

    // Một dòng: ô số ghi dạng số, còn lại ghi dạng chuỗi; bỏ qua ô trống
    private function row(int $r, array $vals, int $style): string
    {
        $h = '<row r="' . $r . '">';
        foreach ($vals as $c => $v) {
            $ref = $this->col($c) . $r;
            $st = $style ? ' s="' . $style . '"' : '';
            if ($v === null || $v === '') continue;
            if (!$style && (is_int($v) || is_float($v))) $h .= '<c r="' . $ref . '"' . $st . '><v>' . $v . '</v></c>';
            else $h .= '<c r="' . $ref . '"' . $st . ' t="inlineStr"><is><t xml:space="preserve">' . $this->x((string)$v) . '</t></is></c>';
        }
        return $h . '</row>';
    }

    // Chỉ số cột (0, 1, ...) sang tên cột Excel (A, B, ..., Z, AA, ...)
    private function col(int $i): string
    {
        $s = '';
        for ($i++; $i > 0; $i = intdiv($i - 1, 26)) $s = chr(65 + ($i - 1) % 26) . $s;
        return $s;
    }

    // Thoát ký tự đặc biệt của XML
    private function x(string $s): string
    {
        // Bỏ ký tự điều khiển không hợp lệ trong XML. Ô chuỗi (inlineStr) không bao giờ được Excel hiểu là công thức.
        $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $s);
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Đọc tệp .xlsx (không cần thư viện ngoài): trả về [tên sheet => các dòng], mỗi dòng là mảng chuỗi theo cột (A = 0).
 * Ô số giữ dạng số viết thường (vd 912345678, 40179); ô ngày của Excel là số ngày kể từ 1899-12-30.
 * Ném RuntimeException nếu tệp không phải gói Excel hợp lệ.
 */
function xlsx_read(string $path, int $maxRows = 2000): array
{
    try {
        $zip = zip_reader($path);
    } catch (RuntimeException) {
        throw new RuntimeException('Không mở được tệp Excel.');
    }
    $part = function (string $name) use ($zip): ?SimpleXMLElement {
        $name = ltrim($name, '/');
        $st = $zip->statName($name);
        if (!$st || $st['size'] > 30 * 1048576) return null;          // chặn tệp nén phình to bất thường
        $xml = $zip->getFromName($name);
        return $xml === false ? null : (simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET) ?: null);
    };
    $wb = $part('xl/workbook.xml');
    $rels = $part('xl/_rels/workbook.xml.rels');
    if (!$wb || !$rels) { $zip->close(); throw new RuntimeException('Tệp không phải bảng tính Excel (.xlsx) hợp lệ.'); }

    $target = [];
    foreach ($rels->Relationship as $r) $target[(string)$r['Id']] = (string)$r['Target'];
    $strings = [];
    if ($ss = $part('xl/sharedStrings.xml')) {
        foreach ($ss->si as $si) {
            $t = isset($si->t) ? (string)$si->t : '';
            foreach ($si->r as $run) $t .= (string)$run->t;               // chuỗi có định dạng nhiều đoạn
            $strings[] = $t;
        }
    }
    $colIndex = function (string $ref): int {
        $n = 0;
        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) $n = $n * 26 + (ord($ch) - 64);
        return $n - 1;
    };

    $out = [];
    foreach ($wb->sheets->sheet as $sh) {
        $rid = (string)$sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
        $t = $target[$rid] ?? '';
        $file = str_starts_with($t, '/') ? substr($t, 1) : 'xl/' . $t;
        $ws = $part($file);
        $rows = [];
        if ($ws && isset($ws->sheetData)) {
            foreach ($ws->sheetData->row as $row) {
                if (count($rows) >= $maxRows) break;
                $r = (int)$row['r'] ?: count($rows) + 1;
                $vals = [];
                $c = 0;
                foreach ($row->c as $cell) {
                    $c = isset($cell['r']) ? $colIndex((string)$cell['r']) : $c;
                    $type = (string)$cell['t'];
                    $v = match ($type) {
                        's' => $strings[(int)$cell->v] ?? '',
                        'inlineStr' => (function () use ($cell) {
                            $t = isset($cell->is->t) ? (string)$cell->is->t : '';
                            foreach ($cell->is->r as $run) $t .= (string)$run->t;
                            return $t;
                        })(),
                        'b' => (string)$cell->v === '1' ? 'TRUE' : 'FALSE',
                        default => (string)$cell->v,
                    };
                    $vals[$c] = trim($v);
                    $c++;
                }
                if ($vals) {
                    $max = max(array_keys($vals));
                    $rows[$r] = array_replace(array_fill(0, $max + 1, ''), $vals);
                }
            }
        }
        $out[(string)$sh['name']] = $rows;
    }
    $zip->close();
    return $out;
}
