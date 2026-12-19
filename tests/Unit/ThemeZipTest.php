<?php

namespace Tests\Unit;

use App\Services\{ThemeZip, ThemeZipException};
use PHPUnit\Framework\TestCase;
use ZipArchive;

/** Hostile and normal zips against App\Services\ThemeZip. Pure PHP: real zip files in a temp folder, no Laravel. */
class ThemeZipTest extends TestCase
{
    private string $dir;

    private string $tmp;

    private string $target;

    /** @var list<array{string, string, array}> */
    private array $logged = [];

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir().'/themezip-'.bin2hex(random_bytes(6));
        $this->tmp = $this->dir.'/tmp';
        $this->target = $this->dir.'/public/theme/demo';
        mkdir($this->dir, 0700, true);
    }

    protected function tearDown(): void
    {
        (new ThemeZip([], $this->tmp))->remove($this->dir);
    }

    private function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
    }

    /** @param array<string, string|array{0: string, 1: int}> $entries name => content (or [content, unix mode]) */
    private function zip(array $entries, string $name = 'a.zip'): string
    {
        $path = $this->dir.'/'.$name;
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($entries as $entry => $content) {
            [$body, $mode] = is_array($content) ? $content : [$content, null];
            $z->addFromString($entry, $body);
            $mode === null || $z->setExternalAttributesName($entry, ZipArchive::OPSYS_UNIX, $mode << 16);
        }
        $z->close();

        return $path;
    }

    private function extractor(array $rules = []): ThemeZip
    {
        return new ThemeZip($rules, $this->tmp, function (string $level, string $message, array $context): void {
            $this->logged[] = [$level, $message, $context];
        });
    }

    private function noTempLeft(): void
    {
        $this->assertSame([], glob($this->tmp.'/*') ?: [], 'the temp folder is empty after the job');
    }

    public function test_a_normal_theme_is_extracted_with_its_folders_and_readable_modes(): void
    {
        $zip = $this->zip(['css/app.css' => 'a{b:c}', 'img/p.png' => $this->png(), 'js/app.js' => 'var a=1;', 'fonts/f.woff2' => 'wOF2xxxxxxxx', 'icon.svg' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>', 'sub.vtt' => "WEBVTT\n\n1\n00:00 --> 00:01\nhi"]);

        $result = $this->extractor()->extract($zip, $this->target);

        $this->assertSame(6, $result['files']);
        $this->assertSame([], $result['skipped']);
        $this->assertFileExists($this->target.'/css/app.css');
        $this->assertFileExists($this->target.'/img/p.png');
        $this->assertSame('0644', substr(sprintf('%o', fileperms($this->target.'/css/app.css')), -4));
        $this->assertSame('0755', substr(sprintf('%o', fileperms($this->target.'/css')), -4));
        $this->noTempLeft();
    }

    public function test_zip_slip_refuses_the_whole_archive_or_skips_the_entry_by_setting(): void
    {
        $zip = $this->zip(['ok.css' => 'a{}', '../evil.css' => 'a{}']);
        try {
            $this->extractor()->extract($zip, $this->target);
            $this->fail('expected a refusal');
        } catch (ThemeZipException) {
            $this->assertDirectoryDoesNotExist($this->target, 'nothing was placed');
        }
        $this->assertFileDoesNotExist($this->dir.'/public/evil.css');

        $result = $this->extractor(['traversal' => 'skip'])->extract($zip, $this->target);
        $this->assertSame(1, $result['files']);
        $this->assertFileDoesNotExist($this->dir.'/public/theme/evil.css');
        $this->assertSame('../evil.css', $result['skipped'][0]['path']);
        $this->assertSame('warning', $this->logged[array_key_last($this->logged)][0]);
        $this->noTempLeft();
    }

    public function test_absolute_and_backslash_paths_count_as_traversal(): void
    {
        foreach (['/etc/x.css', 'a\\..\\b.css', 'C:/x.css'] as $name) {
            $this->assertRefused(fn () => $this->extractor()->extract($this->zip(['ok.css' => 'a{}', $name => 'a{}']), $this->target));
        }
    }

    public function test_a_symlink_entry_refuses_everything_in_both_modes(): void
    {
        $zip = $this->zip(['ok.css' => 'a{}', 'link.css' => ['/etc/passwd', 0120777]]);
        foreach (['reject', 'skip'] as $mode) {
            try {
                $this->extractor(['traversal' => $mode])->extract($zip, $this->target);
                $this->fail('a symlink must refuse the archive');
            } catch (ThemeZipException $e) {
                $this->assertStringContainsString('symlink', $e->getMessage());
            }
        }
        $this->assertDirectoryDoesNotExist($this->target);
    }

    public function test_dangerous_names_and_extensions_are_skipped_and_logged(): void
    {
        $zip = $this->zip(['ok.css' => 'a{}', 'shell.php' => '<?php echo 1;', 'a.php.jpg' => $this->png(), '.htaccess' => 'x', 'run.exe' => 'MZ', 'readme.txt' => 'hi', 'p.PHAR' => 'x', 'dir/.htaccess' => 'x']);

        $result = $this->extractor()->extract($zip, $this->target);

        $this->assertSame(1, $result['files']);
        $this->assertFileDoesNotExist($this->target.'/shell.php');
        $this->assertFileDoesNotExist($this->target.'/a.php.jpg');
        $this->assertFileDoesNotExist($this->target.'/.htaccess');
        $this->assertFileDoesNotExist($this->target.'/dir/.htaccess');
        $paths = array_column($result['skipped'], 'path');
        foreach (['shell.php', 'a.php.jpg', '.htaccess', 'run.exe', 'readme.txt', 'p.PHAR'] as $p) {
            $this->assertContains($p, $paths);
        }
    }

    public function test_settings_cannot_open_the_hard_floor(): void
    {
        $result = $this->extractor(['allowed' => 'css php htaccess', 'blocked' => ''])->extract($this->zip(['ok.css' => 'a{}', 's.php' => 'x', '.htaccess' => 'x']), $this->target);

        $this->assertSame(1, $result['files']);
    }

    public function test_the_real_format_is_checked_not_the_extension(): void
    {
        $zip = $this->zip(['fake.png' => 'this is text', 'real.png' => $this->png(), 'fake.woff2' => 'not a font', 'fake.mp4' => 'xxxxxxxxxxxx', 'bin.js' => "MZ\x90\x00", 'nul.css' => "a{}\0b", 'bad.vtt' => 'no header', 'bad.svg' => '<html></html>']);

        $result = $this->extractor()->extract($zip, $this->target);

        $this->assertSame(1, $result['files']);
        $this->assertFileExists($this->target.'/real.png');
        $this->assertCount(7, $result['skipped']);
    }

    public function test_a_polyglot_with_php_code_inside_a_valid_image_is_skipped(): void
    {
        $zip = $this->zip(['ok.css' => 'a{}', 'poly.png' => $this->png().'<?php system($_GET[1]); ?>', 'poly2.css' => 'a{} /* <?= $x ?> */']);

        $result = $this->extractor()->extract($zip, $this->target);

        $this->assertSame(1, $result['files']);
        $this->assertFileDoesNotExist($this->target.'/poly.png');
    }

    public function test_svg_is_kept_but_active_content_is_warned_and_entities_are_refused(): void
    {
        $zip = $this->zip(['clean.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>', 'active.svg' => '<svg xmlns="http://www.w3.org/2000/svg" onload="x()"><script>1</script></svg>', 'xxe.svg' => '<?xml version="1.0"?><!DOCTYPE svg [<!ENTITY a SYSTEM "file:///etc/passwd">]><svg>&a;</svg>']);

        $result = $this->extractor()->extract($zip, $this->target);

        $this->assertSame(2, $result['files']);
        $this->assertFileDoesNotExist($this->target.'/xxe.svg');
        $this->assertCount(1, $result['warnings']);
        $this->assertStringContainsString('active.svg', $result['warnings'][0]);
    }

    public function test_limits_count_size_unzipped_size_and_depth(): void
    {
        $many = $this->zip(['a.css' => 'a{}', 'b.css' => 'a{}', 'c.css' => 'a{}']);
        $this->assertRefused(fn () => $this->extractor(['max_files' => 2])->extract($many, $this->target));

        $big = $this->zip(['a.css' => str_repeat('a', 5000)]);
        $this->assertRefused(fn () => $this->extractor(['max_zip' => 100])->extract($big, $this->target));
        $this->assertRefused(fn () => $this->extractor(['max_unzipped' => 1000])->extract($big, $this->target));

        $deep = $this->zip(['a/b/c/d.css' => 'a{}']);
        $this->assertRefused(fn () => $this->extractor(['max_depth' => 2])->extract($deep, $this->target));
        $this->assertSame(1, $this->extractor(['max_depth' => 3])->extract($deep, $this->target)['files']);
    }

    public function test_a_header_that_lies_about_the_size_is_stopped_while_reading(): void
    {
        $zip = $this->zip(['a.css' => str_repeat('a', 4000)]);
        $bytes = (string) file_get_contents($zip);
        // The size is stored in the local header AND the central directory; ZipArchive reads the central one. Shrink the central copy.
        $pos = strrpos($bytes, "PK\x01\x02");
        $bytes = substr_replace($bytes, pack('V', 10), $pos + 24, 4);
        file_put_contents($zip, $bytes);

        $this->assertRefused(fn () => $this->extractor()->extract($zip, $this->target));
        $this->noTempLeft();
    }

    public function test_duplicate_names_that_differ_only_by_case_refuse_the_archive(): void
    {
        $path = $this->dir.'/d.zip';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('A.css', 'a{}');
        $z->addFromString('a.css', 'b{}');
        $z->close();

        $this->assertRefused(fn () => $this->extractor()->extract($path, $this->target));
    }

    public function test_a_file_that_is_not_a_zip_is_refused_by_signature_not_by_name(): void
    {
        file_put_contents($this->dir.'/x.zip', str_repeat('hello world ', 20));
        $this->assertRefused(fn () => $this->extractor()->extract($this->dir.'/x.zip', $this->target));
        $this->assertRefused(fn () => $this->extractor()->extract($this->dir.'/missing.zip', $this->target));
    }

    public function test_an_archive_with_nothing_allowed_changes_nothing(): void
    {
        mkdir($this->target, 0755, true);
        file_put_contents($this->target.'/keep.css', 'old');

        $this->assertRefused(fn () => $this->extractor()->extract($this->zip(['x.php' => 'x', 'y.txt' => 'y']), $this->target));

        $this->assertSame('old', file_get_contents($this->target.'/keep.css'));
        $this->noTempLeft();
    }

    public function test_add_mode_never_touches_existing_files(): void
    {
        mkdir($this->target, 0755, true);
        file_put_contents($this->target.'/same.css', 'old');

        $result = $this->extractor()->extract($this->zip(['same.css' => 'new', 'added.css' => 'new']), $this->target, 'add');

        $this->assertSame('old', file_get_contents($this->target.'/same.css'));
        $this->assertSame('new', file_get_contents($this->target.'/added.css'));
        $this->assertSame(1, $result['files']);
        $this->assertSame([['path' => 'same.css', 'reason' => 'از قبل در پوشه بود و دست نخورد']], $result['skipped']);
    }

    public function test_replace_removes_the_old_files_and_merge_keeps_them(): void
    {
        mkdir($this->target.'/old', 0755, true);
        file_put_contents($this->target.'/old/gone.css', 'old');
        file_put_contents($this->target.'/same.css', 'old');

        $this->extractor()->extract($this->zip(['same.css' => 'new', 'added.css' => 'new']), $this->target, 'merge');
        $this->assertSame('new', file_get_contents($this->target.'/same.css'));
        $this->assertFileExists($this->target.'/old/gone.css');
        $this->assertFileExists($this->target.'/added.css');

        $this->extractor()->extract($this->zip(['only.css' => 'x'], 'b.zip'), $this->target, 'replace');
        $this->assertFileDoesNotExist($this->target.'/old/gone.css');
        $this->assertFileDoesNotExist($this->target.'/same.css');
        $this->assertFileExists($this->target.'/only.css');
        $this->noTempLeft();
    }

    public function test_merge_refuses_a_symlink_already_inside_the_target(): void
    {
        mkdir($this->target, 0755, true);
        mkdir($this->dir.'/outside');
        symlink($this->dir.'/outside', $this->target.'/img');

        $this->assertRefused(fn () => $this->extractor()->extract($this->zip(['img/p.png' => $this->png()]), $this->target, 'merge'));
        $this->assertFileDoesNotExist($this->dir.'/outside/p.png');
    }

    public function test_extension_lists_are_normalised(): void
    {
        $this->assertSame(['css', 'js', 'png'], ThemeZip::list(" CSS, .js\n،png;  bad-ext  toolongextension1 "));
    }

    private function assertRefused(callable $run): void
    {
        try {
            $run();
            $this->fail('expected ThemeZipException');
        } catch (ThemeZipException $e) {
            $this->assertNotSame('', $e->getMessage());
        }
    }
}
