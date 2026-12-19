<?php

namespace App\Services;

use Closure;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Safe extraction of a full-HTML template's zip (images, css, js, fonts, video) into a folder under public/theme.
 * The folder is web-reachable, so the archive is treated as hostile input:
 *
 *   1. the zip itself: real zip (extension is checked by the caller; here signature + finfo), size, entry count, no encryption
 *   2. the structure (nothing written yet): no symlink/device entries, no "../", absolute or "\" paths (refuse or skip, a setting),
 *      folder depth, sane names, no duplicates, extension in the allowed list and in none of the blocked lists (EVERY dot-part of the
 *      name is checked, so "a.php.jpg" is blocked too), declared sizes within the limit
 *   3. extraction into a private temp folder (outside the web root, mode 0700) by streaming each entry to a path we computed ourselves
 *      (never ZipArchive::extractTo), counting the REAL bytes, so a lying header cannot exceed the limits
 *   4. checks on what was written: regular file, not a link, one hard link, real format (signature, not the extension), no "<?php" anywhere
 *   5. one move into the final folder, under a lock: replace (old folder swapped out, then deleted) or merge (file by file, atomic rename)
 *
 * The temp folder is always removed, also on failure; leftovers of a crashed request are swept on the next run.
 * Pure PHP (no Laravel classes) so it can be tested alone. Every blocked or failed entry goes to the logger callback.
 * Used by: App\Http\Controllers\Admin\TemplateAdminController.
 */
final class ThemeZip
{
    public const DEFAULT_ALLOWED = 'css js json woff woff2 ttf otf jpg jpeg png gif webp avif svg ico mp4 webm mp3 ogg vtt srt';

    public const DEFAULT_BLOCKED = 'php php3 php4 php5 php6 php7 php8 phtml phar pht phps pgif inc exe dll bat cmd com scr msi sh bash zsh csh cgi pl py rb jsp jspx asp aspx cfm htaccess htpasswd ini conf sql html htm xhtml shtml xml zip rar 7z gz tgz tar bz2 jar war vbs ps1 so bin dmg apk';

    /** Never extracted and never allowed, whatever the settings say: what a web server may run or what changes its behaviour. */
    public const FLOOR = ['php', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'pht', 'phtml', 'phps', 'phar', 'inc', 'htaccess', 'htpasswd', 'cgi', 'shtml', 'exe', 'dll', 'sh'];

    private const TEXT = ['css', 'js', 'json', 'svg', 'srt', 'vtt'];

    private const CHUNK = 65536;

    /** @var array{allowed: list<string>, blocked: list<string>, max_zip: int, max_unzipped: int, max_files: int, max_depth: int, traversal: string} */
    private array $rules;

    private ?Closure $log;

    /**
     * @param  array<string, mixed>  $rules  allowed, blocked (extension lists), max_zip / max_unzipped (bytes), max_files, max_depth, traversal ('reject' | 'skip')
     * @param  string  $tmpRoot  private folder (not under public/) for the temp work
     * @param  ?Closure(string, string, array): void  $log  (level, message, context)
     */
    public function __construct(array $rules, private string $tmpRoot, ?Closure $log = null)
    {
        $this->rules = [
            'allowed' => array_values(array_diff(self::list($rules['allowed'] ?? self::DEFAULT_ALLOWED), self::FLOOR)),
            'blocked' => array_values(array_unique([...self::FLOOR, ...self::list($rules['blocked'] ?? self::DEFAULT_BLOCKED)])),
            'max_zip' => max(1, (int) ($rules['max_zip'] ?? 20 * 1048576)),
            'max_unzipped' => max(1, (int) ($rules['max_unzipped'] ?? 100 * 1048576)),
            'max_files' => max(1, (int) ($rules['max_files'] ?? 500)),
            'max_depth' => max(0, (int) ($rules['max_depth'] ?? 6)),
            'traversal' => ($rules['traversal'] ?? 'reject') === 'skip' ? 'skip' : 'reject',
        ];
        $this->log = $log;
    }

    /** "css, js .PNG" => ['css', 'js', 'png']: lower case, no dots, only letters and digits. */
    public static function list(string $text): array
    {
        $items = array_map(fn ($e) => ltrim(strtolower(trim($e)), '.'), preg_split('/[\s,،;]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []);

        return array_values(array_unique(array_filter($items, fn ($e) => preg_match('/^[a-z0-9]{1,10}$/', $e) === 1)));
    }

    /**
     * @param  string  $mode  'replace' (the old folder is removed), 'merge' (same-named files are overwritten, the rest stays) or 'add' (existing files are never touched, only new ones are added)
     * @return array{files: int, bytes: int, skipped: list<array{path: string, reason: string}>, warnings: list<string>}
     *
     * @throws ThemeZipException the archive is refused as a whole; nothing was changed in $target
     */
    public function extract(string $zipFile, string $target, string $mode = 'replace'): array
    {
        is_dir($this->tmpRoot) || mkdir($this->tmpRoot, 0700, true);
        $lock = fopen($this->tmpRoot.'/.lock', 'c');
        flock($lock, LOCK_EX); // one extraction at a time: the final move is never interleaved with another one
        $zip = null;
        $work = null;
        try {
            $this->sweep();
            $zip = $this->open($zipFile);
            $skipped = [];
            $plan = $this->plan($zip, $skipped);
            $work = $this->tmpRoot.'/'.bin2hex(random_bytes(16));
            mkdir($work, 0700);
            $written = $this->unpack($zip, $plan, $work);
            $warnings = [];
            $written = $this->verify($written, $skipped, $warnings);
            if ($written === []) {
                throw new ThemeZipException('هیچ فایل مجازی در زیپ نبود؛ چیزی استخراج نشد.');
            }
            $this->modes($work);
            $kept = $this->place($work, $target, $mode);
            foreach ($kept as $rel) {
                $skipped[] = ['path' => $rel, 'reason' => 'از قبل در پوشه بود و دست نخورد'];
            }
            $placed = array_filter($written, fn ($w) => ! in_array($w['rel'], $kept, true));

            return ['files' => count($placed), 'bytes' => array_sum(array_column($placed, 'size')), 'skipped' => $skipped, 'warnings' => $warnings];
        } catch (ThemeZipException $e) {
            $this->note('warning', 'theme zip refused: '.$e->getMessage(), ['target' => $target]);
            throw $e;
        } finally {
            $zip?->close();
            $work && $this->remove($work);
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function open(string $file): ZipArchive
    {
        if (! is_file($file) || is_link($file)) {
            throw new ThemeZipException('فایل زیپ پیدا نشد.');
        }
        $size = filesize($file);
        if ($size < 22) {
            throw new ThemeZipException('فایل زیپ معتبر نیست.');
        }
        if ($size > $this->rules['max_zip']) {
            throw new ThemeZipException('حجم زیپ از سقف مجاز ('.$this->mb($this->rules['max_zip']).' مگابایت) بیشتر است.');
        }
        $head = (string) file_get_contents($file, false, null, 0, 4);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file);
        if ($head !== "PK\x03\x04" || ! in_array($mime, ['application/zip', 'application/x-zip-compressed'], true)) {
            throw new ThemeZipException('فایل، زیپ واقعی نیست (امضا یا نوع فایل نمی‌خواند).');
        }
        $zip = new ZipArchive;
        $result = $zip->open($file, ZipArchive::RDONLY | ZipArchive::CHECKCONS);
        if ($result !== true) {
            throw new ThemeZipException("زیپ خراب یا ناسازگار است (کد {$result}).");
        }

        return $zip;
    }

    /**
     * Pass 1, nothing is written: decides for every entry. Whole-archive problems throw; a single bad entry is skipped and logged.
     *
     * @param  list<array{path: string, reason: string}>  $skipped
     * @return list<array{index: int, rel: string, ext: string, size: int}>
     */
    private function plan(ZipArchive $zip, array &$skipped): array
    {
        $count = $zip->numFiles;
        if ($count === 0) {
            throw new ThemeZipException('زیپ خالی است.');
        }
        if ($count > $this->rules['max_files']) {
            throw new ThemeZipException("تعداد ورودی‌های زیپ ({$count}) از سقف مجاز ({$this->rules['max_files']}) بیشتر است.");
        }
        $plan = [];
        $seen = [];
        $declared = 0;
        for ($i = 0; $i < $count; $i++) {
            $st = $zip->statIndex($i);
            if ($st === false) {
                throw new ThemeZipException('یکی از ورودی‌های زیپ خوانده نمی‌شود.');
            }
            $name = (string) $st['name'];
            if (($st['encryption_method'] ?? 0) !== 0) {
                throw new ThemeZipException('زیپ رمزگذاری‌شده است.');
            }
            if (preg_match('/[\x00-\x1f\x7f]/', $name)) {
                throw new ThemeZipException('نام یکی از ورودی‌های زیپ کاراکتر کنترلی دارد.');
            }
            $zip->getExternalAttributesIndex($i, $os, $attr);
            if ($os === ZipArchive::OPSYS_UNIX) {
                $type = ($attr >> 16) & 0170000;
                if ($type === 0120000) {
                    throw new ThemeZipException("زیپ شامل لینک نمادین (symlink) است: {$name}");
                }
                if (! in_array($type, [0, 0100000, 0040000], true)) {
                    throw new ThemeZipException("زیپ شامل ورودی ویژه (دستگاه/سوکت/صف) است: {$name}");
                }
            }
            $bad = str_contains($name, '\\') || str_starts_with($name, '/') || preg_match('#^[A-Za-z]:#', $name) === 1;
            $segs = [];
            foreach (explode('/', $name) as $s) {
                if ($s === '' || $s === '.') {
                    continue;
                }
                $bad = $bad || $s === '..';
                $segs[] = $s;
            }
            if ($bad) {
                if ($this->rules['traversal'] === 'reject') {
                    throw new ThemeZipException("مسیر خطرناک در زیپ (../ یا مسیر مطلق): {$name}");
                }
                $this->skip($skipped, $name, 'مسیر خطرناک (../ یا مسیر مطلق)', 'warning');

                continue;
            }
            if ($segs === [] || $segs[0] === '__MACOSX') {
                continue;
            }
            $isDir = str_ends_with($name, '/');
            if (count($segs) - ($isDir ? 0 : 1) > $this->rules['max_depth']) {
                throw new ThemeZipException("عمق پوشه‌ها از سقف مجاز ({$this->rules['max_depth']}) بیشتر است: {$name}");
            }
            if ($isDir) {
                continue; // folders are created on demand
            }
            $rel = implode('/', $segs);
            $base = end($segs);
            if (str_starts_with($base, '._')) {
                continue; // macOS resource fork
            }
            foreach ($segs as $s) {
                if (preg_match('/^[\p{L}\p{N}_@+() .\-]+$/u', $s) !== 1 || mb_strlen($s) > 120 || preg_match('/[. ]$/', $s)) {
                    $this->skip($skipped, $rel, 'نام فایل یا پوشه ناامن است', 'warning');

                    continue 2;
                }
            }
            if (strlen($rel) > 240) {
                $this->skip($skipped, $rel, 'مسیر بیش از حد طولانی است', 'warning');

                continue;
            }
            $exts = array_slice(explode('.', strtolower($base)), 1);
            foreach ($exts as $e) {
                if (in_array($e, $this->rules['blocked'], true)) {
                    $this->skip($skipped, $rel, "پسوند ممنوع .{$e}", 'warning');

                    continue 2;
                }
            }
            $ext = (string) end($exts);
            if ($ext === '' || ! in_array($ext, $this->rules['allowed'], true)) {
                $this->skip($skipped, $rel, 'پسوند در فهرست مجاز نیست', 'info');

                continue;
            }
            $key = mb_strtolower($rel);
            if (isset($seen[$key])) {
                throw new ThemeZipException("ورودی تکراری در زیپ: {$rel}");
            }
            $seen[$key] = true;
            $declared += (int) $st['size'];
            if ($declared > $this->rules['max_unzipped']) {
                throw new ThemeZipException('حجم فایل‌ها پس از استخراج از سقف مجاز ('.$this->mb($this->rules['max_unzipped']).' مگابایت) بیشتر است.');
            }
            $plan[] = ['index' => $i, 'rel' => $rel, 'ext' => $ext, 'size' => (int) $st['size']];
        }

        return $plan;
    }

    /**
     * Pass 2: streams the planned entries into the private temp folder, counting the real bytes.
     *
     * @param  list<array{index: int, rel: string, ext: string, size: int}>  $plan
     * @return list<array{rel: string, ext: string, size: int, path: string}>
     */
    private function unpack(ZipArchive $zip, array $plan, string $work): array
    {
        $root = realpath($work).'/';
        $total = 0;
        $written = [];
        foreach ($plan as $item) {
            $dest = $work.'/'.$item['rel'];
            $dir = dirname($dest);
            is_dir($dir) || mkdir($dir, 0700, true);
            $real = realpath($dir);
            if ($real === false || ! str_starts_with($real.'/', $root)) {
                throw new ThemeZipException('مسیر مقصد از پوشهٔ موقت بیرون می‌زند.');
            }
            $in = $zip->getStreamIndex($item['index']);
            $out = $in ? @fopen($dest, 'xb') : false; // "x": never overwrites or follows an existing path
            if (! $in || ! $out) {
                throw new ThemeZipException("استخراج {$item['rel']} ممکن نشد.");
            }
            $bytes = 0;
            while (! feof($in)) {
                $buf = fread($in, self::CHUNK);
                if ($buf === false) {
                    break;
                }
                $bytes += strlen($buf);
                $total += strlen($buf);
                if ($bytes > $item['size'] || $total > $this->rules['max_unzipped']) {
                    fclose($in);
                    fclose($out);
                    throw new ThemeZipException("اندازهٔ واقعی {$item['rel']} بیشتر از اندازهٔ اعلام‌شده یا سقف مجاز است (احتمال zip bomb).");
                }
                fwrite($out, $buf);
            }
            fclose($in);
            fclose($out);
            $written[] = ['rel' => $item['rel'], 'ext' => $item['ext'], 'size' => $bytes, 'path' => $dest];
        }

        return $written;
    }

    /**
     * Pass 3: judges what was really written. A file that fails is deleted and logged; a link or hard link stops everything.
     *
     * @param  list<array{rel: string, ext: string, size: int, path: string}>  $written
     * @param  list<array{path: string, reason: string}>  $skipped
     * @param  list<string>  $warnings
     * @return list<array{rel: string, ext: string, size: int, path: string}>
     */
    private function verify(array $written, array &$skipped, array &$warnings): array
    {
        $kept = [];
        foreach ($written as $f) {
            clearstatcache(true, $f['path']);
            $st = lstat($f['path']);
            if ($st === false || is_link($f['path']) || ! is_file($f['path']) || $st['nlink'] > 1) {
                throw new ThemeZipException("فایل استخراج‌شده عادی نیست (لینک یا hard link): {$f['rel']}");
            }
            $problem = $this->problem($f['ext'], $f['path']);
            if ($problem === null && $this->hasPhpTag($f['path'])) {
                $problem = 'کد PHP داخل فایل پیدا شد';
            }
            if ($problem !== null) {
                unlink($f['path']);
                $this->skip($skipped, $f['rel'], $problem, 'warning');

                continue;
            }
            if ($f['ext'] === 'svg' && preg_match('/<script|\son[a-z]+\s*=|javascript:|<foreignObject|<iframe|<embed|<object/i', (string) file_get_contents($f['path']))) {
                $warnings[] = "{$f['rel']}: این svg اسکریپت یا عنصر فعال دارد؛ اگر مستقیم باز شود می‌تواند کد اجرا کند. فقط اگر مطمئن هستید نگه دارید.";
                $this->note('warning', 'svg with active content kept', ['file' => $f['rel']]);
            }
            $kept[] = $f;
        }

        return $kept;
    }

    /** Why the file is not what its extension says, or null when it is. */
    private function problem(string $ext, string $file): ?string
    {
        $head = (string) file_get_contents($file, false, null, 0, 4096);
        if (in_array($ext, self::TEXT, true)) {
            return $this->textProblem($ext, $file, $head);
        }
        $ok = match ($ext) {
            'png' => str_starts_with($head, "\x89PNG\r\n\x1a\n"),
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'gif' => str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a'),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'avif' => preg_match('/^.{4}ftyp(avif|avis)/s', $head) === 1,
            'ico' => str_starts_with($head, "\x00\x00\x01\x00"),
            'woff' => str_starts_with($head, 'wOFF'),
            'woff2' => str_starts_with($head, 'wOF2'),
            'ttf' => str_starts_with($head, "\x00\x01\x00\x00") || str_starts_with($head, 'true'),
            'otf' => str_starts_with($head, 'OTTO'),
            'mp4' => substr($head, 4, 4) === 'ftyp',
            'webm' => str_starts_with($head, "\x1A\x45\xDF\xA3"),
            'mp3' => str_starts_with($head, 'ID3') || (strlen($head) > 1 && ord($head[0]) === 0xFF && (ord($head[1]) & 0xE0) === 0xE0),
            'ogg' => str_starts_with($head, 'OggS'),
            default => null,
        };
        if ($ok === null) {
            return 'برای این پسوند بررسی محتوا تعریف نشده است';
        }
        if (! $ok) {
            return "محتوای فایل با پسوند .{$ext} نمی‌خواند";
        }
        if (in_array($ext, ['png', 'jpg', 'jpeg', 'gif', 'webp'], true) && @getimagesize($file) === false) {
            return 'تصویر خراب یا قابل خواندن نیست';
        }

        return null;
    }

    private function textProblem(string $ext, string $file, string $head): ?string
    {
        $text = str_starts_with($head, "\xEF\xBB\xBF") ? substr($head, 3) : $head;
        foreach (['MZ', "\x7fELF", 'PK', '%PDF', "\x89PNG", 'GIF8', "\xFF\xD8", '#!'] as $magic) {
            if (str_starts_with($text, $magic)) {
                return 'محتوای باینری یا اجرایی در فایل متنی';
            }
        }
        $h = fopen($file, 'rb');
        while (! feof($h)) {
            if (str_contains((string) fread($h, self::CHUNK), "\0")) {
                fclose($h);

                return 'بایت صفر در فایل متنی (باینری است)';
            }
        }
        fclose($h);
        $size = filesize($file);

        return match ($ext) {
            'vtt' => str_starts_with(ltrim($text), 'WEBVTT') ? null : 'زیرنویس vtt باید با WEBVTT شروع شود',
            'svg' => $size > 5 * 1048576 ? 'svg بیش از حد بزرگ است' : $this->svgProblem((string) file_get_contents($file)),
            'json' => $size <= 2 * 1048576 && json_decode((string) file_get_contents($file)) === null && json_last_error() !== JSON_ERROR_NONE ? 'json معتبر نیست' : null,
            default => null,
        };
    }

    private function svgProblem(string $svg): ?string
    {
        if (preg_match('/<!ENTITY/i', $svg)) {
            return 'svg با تعریف ENTITY (خطر XXE / billion laughs)';
        }

        return preg_match('/<svg[\s>]/i', substr($svg, 0, 8192)) === 1 ? null : 'svg معتبر نیست';
    }

    /** A "<?php" or "<?=" anywhere in any file (a polyglot: valid image on top, code below). Read in chunks, so a big video costs no memory. */
    private function hasPhpTag(string $file): bool
    {
        $h = fopen($file, 'rb');
        $tail = '';
        while (! feof($h)) {
            $buf = $tail.(string) fread($h, 1048576);
            if (preg_match('/<\?(?:php|=)/i', $buf)) {
                fclose($h);

                return true;
            }
            $tail = substr($buf, -6);
        }
        fclose($h);

        return false;
    }

    /** Readable by the web server: a private temp folder is 0700, the public result must be 0755 / 0644 (never executable). */
    private function modes(string $dir): void
    {
        chmod($dir, 0755);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            chmod($item->getPathname(), $item->isDir() ? 0755 : 0644);
        }
    }

    /** @return list<string> files of the zip that were not written because 'add' mode found them already there */
    private function place(string $work, string $target, string $mode): array
    {
        $parent = dirname($target);
        is_dir($parent) || mkdir($parent, 0755, true);
        if (is_link($target) || is_link($parent)) {
            throw new ThemeZipException('پوشهٔ مقصد لینک است؛ ذخیره نشد.');
        }
        if ($mode !== 'replace' && is_dir($target)) {
            return $this->copyTree($work, $target, $mode === 'merge');
        }
        $old = null;
        if (is_dir($target)) { // replace: swap the old folder out first, so a failure can put it back
            $old = $this->tmpRoot.'/old-'.bin2hex(random_bytes(8));
            if (! @rename($target, $old)) {
                throw new ThemeZipException('پوشهٔ قبلی جابه‌جا نشد؛ چیزی تغییر نکرد.');
            }
        }
        try {
            if (! @rename($work, $target)) { // another disk: copy instead
                mkdir($target, 0755);
                $this->copyTree($work, $target);
            }
        } catch (\Throwable $e) {
            $this->remove($target);
            $old && @rename($old, $target);
            throw $e instanceof ThemeZipException ? $e : new ThemeZipException('انتقال به پوشهٔ نهایی ناموفق بود؛ وضعیت قبلی برگردانده شد.', 0, $e);
        }
        $old && $this->remove($old);

        return [];
    }

    /** Copies file by file; each file is written beside its place and renamed over it (atomic), links on the way refuse the whole job. Without $overwrite existing files stay and are returned. */
    private function copyTree(string $from, string $to, bool $overwrite = true): array
    {
        $kept = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($from, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $dest = $to.'/'.substr($item->getPathname(), strlen($from) + 1);
            if (is_link($dest)) {
                throw new ThemeZipException('در پوشهٔ مقصد لینک وجود دارد؛ ادغام انجام نشد.');
            }
            if ($item->isDir()) {
                is_dir($dest) || mkdir($dest, 0755);

                continue;
            }
            if (is_dir($dest)) {
                throw new ThemeZipException('در پوشهٔ مقصد یک پوشه با نام این فایل وجود دارد؛ ادغام انجام نشد.');
            }
            if (! $overwrite && file_exists($dest)) {
                $kept[] = substr($item->getPathname(), strlen($from) + 1);

                continue;
            }
            $part = $dest.'.part-'.bin2hex(random_bytes(4));
            if (! copy($item->getPathname(), $part) || ! rename($part, $dest)) {
                @unlink($part);
                throw new ThemeZipException('نوشتن فایل در پوشهٔ مقصد ناموفق بود.');
            }
            chmod($dest, 0644);
        }

        return $kept;
    }

    /** Recursive delete that never follows a link. */
    public function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            @unlink($path);

            return;
        }
        if (! is_dir($path)) {
            return;
        }
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && ! $item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($path);
    }

    /** Temp folders a crashed request left behind (older than a day). */
    private function sweep(): void
    {
        foreach (glob($this->tmpRoot.'/*') ?: [] as $dir) {
            filemtime($dir) < time() - 86400 && $this->remove($dir);
        }
    }

    /** @param  list<array{path: string, reason: string}>  $skipped */
    private function skip(array &$skipped, string $path, string $reason, string $level): void
    {
        $skipped[] = ['path' => $path, 'reason' => $reason];
        $this->note($level, 'theme zip entry skipped', ['path' => $path, 'reason' => $reason]);
    }

    private function note(string $level, string $message, array $context): void
    {
        $this->log && ($this->log)($level, $message, $context);
    }

    private function mb(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / 1048576, 1, '.', ''), '0'), '.');
    }
}
