<?php

declare(strict_types=1);

namespace App\Services\Media;

use GdImage;
use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\Process;
use Throwable;

final class StaticPdf
{
    /** @return non-empty-list<GdImage> */
    public function pages(UploadedFile $file): array
    {
        abort_if($file->getSize() > config('media.max_bytes'), 413);
        $name = $file->getClientOriginalPath();
        if (! $file->isValid() || strlen($name) > 255 || ! preg_match('/^[\p{L}\p{M}\p{N}_ ()+\x{2d}]+\.pdf$/iuD', $name)) {
            throw EvidenceDocument::invalid();
        }
        $bytes = $file->get();
        if (! $bytes || ! preg_match('/\A%PDF-(?:1\.[0-7]|2\.0)[\r\n]/D', $bytes)
            || ! preg_match('/%%EOF\s*\z/', $bytes) || preg_match('/<\?(?:php\b|=\s*\$)|<script\b/i', $bytes)
            || (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== 'application/pdf') {
            throw EvidenceDocument::invalid();
        }

        $count = $this->pageCount($bytes);
        $pages = [];
        for ($n = 1; $n <= $count; $n++) {
            $raster = $this->convert($bytes, [
                '/usr/bin/pdftoppm', '-singlefile', '-f', (string) $n, '-l', (string) $n,
                '-jpeg', '-jpegopt', 'quality=95', '-scale-to', '1800', 'evidence.pdf',
            ]);
            $size = @getimagesizefromstring($raster);
            if (! $size || $size[2] !== IMAGETYPE_JPEG || max($size[0], $size[1]) > 1800 || ! ($page = @imagecreatefromstring($raster))) {
                throw EvidenceDocument::invalid();
            }
            $pages[] = $page;
        }

        return $pages ?: throw EvidenceDocument::invalid();
    }

    private function pageCount(string $bytes): int
    {
        // Inspect parsed dictionaries, including compressed objects and escaped PDF names.
        $json = $this->convert($bytes, [
            '/usr/bin/qpdf', '--json=2', '--json-stream-data=none', '--json-key=qpdf', '--json-key=pages',
            '--json-key=encrypt', '--json-key=attachments', 'evidence.pdf',
        ]);
        $info = json_decode($json, true, 64);
        $pages = $info['pages'] ?? null;
        if (! is_array($pages) || count($pages) < 1 || count($pages) > 3
            || ($info['encrypt']['encrypted'] ?? true) !== false || ($info['attachments'] ?? null) !== []
            || ! is_array($info['qpdf'] ?? null)) {
            throw EvidenceDocument::invalid();
        }
        $objects = json_encode($info['qpdf'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (preg_match('~"/A":|"/(?:AA|OpenAction|Action|JavaScript|JS|Launch|AcroForm|XFA|EmbeddedFiles?|Filespec|FileAttachment|RichMedia|Movie|Sound|SubmitForm|GoToR|GoToE|URI|ImportData|Rendition)"~i', $objects) !== 0) {
            throw EvidenceDocument::invalid();
        }

        return count($pages);
    }

    /** @param non-empty-list<string> $command */
    private function convert(string $input, array $command): string
    {
        // Run without network, project files, inherited credentials or persistent output.
        foreach (['/usr/bin/bwrap', '/usr/bin/prlimit', $command[0]] as $tool) {
            abort_unless(is_executable($tool), 503);
        }
        $process = new Process([
            '/usr/bin/bwrap', '--die-with-parent', '--unshare-all', '--new-session',
            '--ro-bind', '/usr', '/usr', '--ro-bind', '/lib', '/lib', '--ro-bind-try', '/lib64', '/lib64',
            '--ro-bind', '/etc/fonts', '/etc/fonts', '--clearenv', '--setenv', 'HOME', '/tmp',
            '--setenv', 'LANG', 'C', '--dev', '/dev', '--tmpfs', '/tmp', '--file', '0', '/tmp/evidence.pdf',
            '--chdir', '/tmp', '/usr/bin/prlimit', '--as=268435456', '--cpu=2', '--fsize=8388608',
            '--nofile=64', '--', ...$command,
        ], '/', input: $input, timeout: 5);
        $output = '';
        $received = 0;
        $limit = $command[0] === '/usr/bin/qpdf' ? 2 * 1024 * 1024 : 6 * 1024 * 1024;
        try {
            $process->disableOutput()->run(static function (string $stream, string $chunk) use (&$output, &$received, $limit): void {
                $received += strlen($chunk);
                if ($stream === Process::OUT && $received <= $limit) {
                    $output .= $chunk;
                }
            });
        } catch (Throwable) {
            abort(503);
        }
        if (! $process->isSuccessful() || $received > $limit || $output === '') {
            throw EvidenceDocument::invalid();
        }

        return $output;
    }
}
