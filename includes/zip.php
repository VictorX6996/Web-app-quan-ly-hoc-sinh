<?php
// Đọc / ghi tệp nén .zip (.xlsx cũng là tệp zip).
// Dùng ZipArchive nếu PHP bật tiện ích zip; nếu không (nhiều bản XAMPP tắt sẵn extension=zip)
// thì dùng bộ đọc / ghi viết bằng PHP thuần bên dưới (chỉ cần zlib, luôn có trong PHP).

/** Mở tệp zip để ghi. Đối tượng trả về có addFromString(), addFile(), addEmptyDir(), close(). */
function zip_writer(string $path): object
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) throw new RuntimeException('Không tạo được tệp nén.');
        return $zip;
    }
    return new ZipLiteWriter($path);
}

/** Mở tệp zip để đọc. Đối tượng trả về có statName() (mảng có 'size' hoặc false), getFromName() và close(). */
function zip_reader(string $path): object
{
    if (class_exists('ZipArchive')) {
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::RDONLY) !== true) throw new RuntimeException('Không mở được tệp nén.');
        return $zip;
    }
    return new ZipLiteReader($path);
}

// Bộ ghi zip thuần PHP: ghi lần lượt từng mục, cuối cùng ghi bảng mục lục (central directory)
final class ZipLiteWriter
{
    private $fh;
    private int $offset = 0;
    private string $central = '';
    private int $count = 0;

    public function __construct(string $path)
    {
        // Mở tệp đích để ghi
        $this->fh = @fopen($path, 'wb');
        if (!$this->fh) throw new RuntimeException('Không tạo được tệp nén.');
    }

    // Thêm thư mục rỗng
    public function addEmptyDir(string $name): bool
    {
        $this->entry(rtrim($name, '/') . '/', '', time(), true);
        return true;
    }

    // Thêm một tệp trên đĩa với tên $name trong zip
    public function addFile(string $file, string $name): bool
    {
        $data = file_get_contents($file);
        if ($data === false) return false;
        $this->entry($name, $data, (int)filemtime($file), false);
        return true;
    }

    // Thêm một tệp từ chuỗi nội dung
    public function addFromString(string $name, string $data): bool
    {
        $this->entry($name, $data, time(), false);
        return true;
    }

    public function close(): bool
    {
        if (!$this->fh) return false;
        $size = strlen($this->central);
        // Ghi bảng mục lục và phần kết thúc (số mục, kích thước, vị trí mục lục)
        fwrite($this->fh, $this->central . pack('VvvvvVVv', 0x06054b50, 0, 0, $this->count, $this->count, $size, $this->offset, 0));
        fclose($this->fh);
        $this->fh = null;
        return true;
    }

    // Ghi một mục: đầu mục + dữ liệu (nén deflate nếu nhỏ hơn bản gốc), đồng thời thêm dòng vào mục lục
    private function entry(string $name, string $data, int $mtime, bool $dir): void
    {
        // Thời gian sửa theo định dạng ngày giờ của DOS
        $d = getdate($mtime);
        $time = ($d['hours'] << 11) | ($d['minutes'] << 5) | intdiv($d['seconds'], 2);
        $date = ((max($d['year'], 1980) - 1980) << 9) | ($d['mon'] << 5) | $d['mday'];
        $crc = crc32($data);
        $packed = $dir ? '' : gzdeflate($data, 6);
        $method = !$dir && $packed !== false && strlen($packed) < strlen($data) ? 8 : 0;
        if ($method === 0) $packed = $data;
        $len = strlen($name);
        // cờ 0x0800: tên tệp mã hóa UTF-8
        $head = pack('vvvvvVVVvv', 20, 0x0800, $method, $time, $date, $crc, strlen($packed), strlen($data), $len, 0);
        fwrite($this->fh, pack('V', 0x04034b50) . $head . $name);
        fwrite($this->fh, $packed);
        $this->central .= pack('Vv', 0x02014b50, 20) . $head . pack('vvvVV', 0, 0, 0, $dir ? 0x10 : 0x20, $this->offset) . $name;
        $this->offset += 30 + $len + strlen($packed);
        $this->count++;
    }
}

// Bộ đọc zip thuần PHP: đọc bảng mục lục ở cuối tệp rồi giải nén từng mục khi cần
final class ZipLiteReader
{
    private string $data;
    private array $entries = [];

    public function __construct(string $path)
    {
        // Tìm phần kết thúc (chữ ký PK\x05\x06) để biết vị trí bảng mục lục
        $data = @file_get_contents($path);
        $eocd = $data === false ? false : strrpos($data, "PK\x05\x06");
        if ($eocd === false || strlen($data) < $eocd + 22) throw new RuntimeException('Không mở được tệp nén.');
        $e = unpack('vdisk/vcdisk/vnum/vtotal/Vsize/Voffset', substr($data, $eocd + 4, 16));
        $p = $e['offset'];
        // Đọc từng mục trong bảng mục lục: tên, cách nén, kích thước, vị trí
        for ($i = 0; $i < $e['total']; $i++) {
            if (substr($data, $p, 4) !== "PK\x01\x02") throw new RuntimeException('Tệp nén bị hỏng.');
            $c = unpack('vmade/vneed/vflag/vmethod/vtime/vdate/Vcrc/Vcsize/Vusize/vnlen/velen/vclen/vdisk/vint/Vext/Voffset', substr($data, $p + 4, 42));
            $this->entries[substr($data, $p + 46, $c['nlen'])] = $c;
            $p += 46 + $c['nlen'] + $c['elen'] + $c['clen'];
        }
        $this->data = $data;
    }

    // Thông tin một mục (kích thước sau giải nén), không có thì false
    public function statName(string $name): array|false
    {
        return isset($this->entries[$name]) ? ['name' => $name, 'size' => $this->entries[$name]['usize']] : false;
    }

    // Nội dung đã giải nén của một mục; kiểm tra kích thước và CRC, sai thì false
    public function getFromName(string $name): string|false
    {
        $c = $this->entries[$name] ?? null;
        if (!$c || substr($this->data, $c['offset'], 4) !== "PK\x03\x04") return false;
        $l = unpack('vnlen/velen', substr($this->data, $c['offset'] + 26, 4));
        $raw = substr($this->data, $c['offset'] + 30 + $l['nlen'] + $l['elen'], $c['csize']);
        $out = match ($c['method']) {
            0 => $raw,
            8 => $c['usize'] === 0 ? '' : @gzinflate($raw, $c['usize']),
            default => false,
        };
        return $out !== false && strlen($out) === $c['usize'] && crc32($out) === $c['crc'] ? $out : false;
    }

    public function close(): bool
    {
        // Giải phóng nội dung tệp đã đọc
        $this->data = '';
        return true;
    }
}
